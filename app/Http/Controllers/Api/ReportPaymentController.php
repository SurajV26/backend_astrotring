<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{MarriageMatch, UserReport, DeepVedicReport, ReportPricing};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Razorpay\Api\Api;

class ReportPaymentController extends Controller
{
    public const TYPES = [
        'marriage-matches' => [MarriageMatch::class, 'marriage-match'],
        'yearly-reports' => [UserReport::class, 'personalized-yearly-forecast'],
        'deep-vedic-reports' => [DeepVedicReport::class, 'deep-vedic-report'],
    ];

    protected function gateway() {
        $key = config('services.razorpay.key') ?: env('RAZORPAY_KEY');
        $secret = config('services.razorpay.secret') ?: env('RAZORPAY_SECRET');
        abort_unless($key && $secret, 503, 'Payments are temporarily unavailable.');
        return new Api($key, $secret);
    }

    private function owner(Request $request, string $type, int $id): array {
        abort_unless(isset(self::TYPES[$type]), 404);
        [$model, $slug] = self::TYPES[$type];
        $model::where('user_id', $request->user()->id)->findOrFail($id);
        return ['user_id'=>$request->user()->id, 'report_type'=>$type, 'report_id'=>$id];
    }

    public static function requirePaid(Request $request, string $type, int $id): void {
        abort_unless(DB::table('report_purchases')->where([
            'user_id'=>$request->user()->id, 'report_type'=>$type, 'report_id'=>$id,
        ])->whereNotNull('paid_at')->exists(), 402, 'Payment is required to open this PDF.');
    }

    private function reconcile(object $purchase): bool {
        if ($purchase->paid_at) return true;
        if (!$purchase->order_id) return false;
        $payments = $this->gateway()->order->fetch($purchase->order_id)->payments();
        foreach ($payments['items'] ?? [] as $payment) {
            if ($payment['status'] === 'captured'
                && $payment['order_id'] === $purchase->order_id
                && (int) $payment['amount'] === (int) $purchase->amount
                && $payment['currency'] === $purchase->currency
                && (int) ($payment['amount_refunded'] ?? 0) === 0) {
                DB::table('report_purchases')->where('id', $purchase->id)->update([
                    'payment_id'=>$payment['id'], 'paid_at'=>now(), 'updated_at'=>now(),
                ]);
                return true;
            }
        }
        return false;
    }

    public function order(Request $request, string $type, int $id) {
        $owner = $this->owner($request, $type, $id);
        $existing = DB::table('report_purchases')->where($owner)->first();
        if ($existing && $this->reconcile($existing)) return response()->json(['paid'=>true]);
        $price = ReportPricing::where('slug', self::TYPES[$type][1])->where('status', 1)->firstOrFail();
        $amount = (int) round((float) $price->price * 100);
        abort_unless($amount >= 100, 422, 'Report pricing is unavailable.');
        DB::table('report_purchases')->insertOrIgnore($owner + [
            'amount'=>$amount, 'currency'=>'INR', 'created_at'=>now(), 'updated_at'=>now(),
        ]);
        return DB::transaction(function () use ($owner, $price) {
            $purchase = DB::table('report_purchases')->where($owner)->lockForUpdate()->first();
            if ($purchase->paid_at) return response()->json(['paid'=>true]);
            if (!$purchase->order_id) {
                $order = $this->gateway()->order->create([
                    'amount'=>$purchase->amount, 'currency'=>$purchase->currency,
                    'receipt'=>'report_'.$purchase->id,
                    'notes'=>['purpose'=>'report_pdf', 'purchase_id'=>(string)$purchase->id],
                ]);
                DB::table('report_purchases')->where('id', $purchase->id)->update([
                    'order_id'=>$order['id'], 'updated_at'=>now(),
                ]);
                $purchase->order_id = $order['id'];
            }
            return response()->json([
                'paid'=>false, 'order_id'=>$purchase->order_id, 'amount'=>(int)$purchase->amount,
                'currency'=>$purchase->currency, 'name'=>$price->name,
                'key'=>config('services.razorpay.key') ?: env('RAZORPAY_KEY'),
            ]);
        });
    }

    public function verify(Request $request, string $type, int $id) {
        $owner = $this->owner($request, $type, $id);
        $data = $request->validate([
            'razorpay_order_id'=>'required|string|max:255',
            'razorpay_payment_id'=>'required|string|max:255',
            'razorpay_signature'=>'required|string|max:255',
        ]);
        $purchase = DB::table('report_purchases')->where($owner)->where('order_id', $data['razorpay_order_id'])->first();
        abort_unless($purchase, 404);
        try {
            $this->gateway()->utility->verifyPaymentSignature($data);
        } catch (\Razorpay\Api\Errors\SignatureVerificationError $e) {
            abort(422, 'Payment verification failed.');
        }
        abort_unless($this->reconcile($purchase), 409, 'Payment is awaiting confirmation. Please retry opening the PDF shortly.');
        return response()->json(['paid'=>true]);
    }
}
