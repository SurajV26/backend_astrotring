<?php
namespace Tests\Feature;

use App\Http\Controllers\Api\ReportPaymentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ReportPaymentAccessTest extends TestCase
{
    protected function setUp(): void {
        parent::setUp();
        config(['database.default'=>'report_testing', 'database.connections.report_testing'=>[
            'driver'=>'sqlite', 'database'=>':memory:', 'foreign_key_constraints'=>true,
        ]]);
        
        (require database_path('migrations/2026_12_28_000001_create_report_purchases_table.php'))->up();
    }

    private function requestFor(int $id): Request {
        $request = Request::create('/');
        $request->setUserResolver(fn() => (object)['id'=>$id]);
        return $request;
    }

    public function test_unpaid_and_wrong_owner_type_or_report_cannot_open_pdf(): void {
        DB::table('report_purchases')->insert([
            'user_id'=>1, 'report_type'=>'yearly-reports', 'report_id'=>8,
            'amount'=>10000, 'order_id'=>'order_test', 'paid_at'=>now(),
        ]);
        foreach ([[2,'yearly-reports',8],[1,'deep-vedic-reports',8],[1,'yearly-reports',9]] as [$user,$type,$id]) {
            try {
                ReportPaymentController::requirePaid($this->requestFor($user),$type,$id);
                $this->fail('Unpaid access was permitted');
            } catch (HttpException $error) { $this->assertSame(402,$error->getStatusCode()); }
        }
        ReportPaymentController::requirePaid($this->requestFor(1),'yearly-reports',8);
        $this->assertTrue(true);
        DB::table('report_purchases')->update(['paid_at'=>null]);
        $this->expectException(HttpException::class);
        ReportPaymentController::requirePaid($this->requestFor(1),'yearly-reports',8);
    }


    public function test_order_uses_database_price_and_reuses_pending_order(): void {
        Schema::create('user_report', function ($t) { $t->id(); $t->unsignedBigInteger('user_id'); });
        Schema::create('report_pricing', function ($t) {
            $t->id(); $t->string('slug'); $t->string('name'); $t->decimal('price',10,2); $t->integer('status');
        });
        DB::table('user_report')->insert(['id'=>8,'user_id'=>1]);
        DB::table('report_pricing')->insert(['slug'=>'personalized-yearly-forecast','name'=>'Yearly','price'=>199,'status'=>1]);
        config(['services.razorpay.key'=>'test_public']);
        $gateway = new \stdClass;
        $orders = \Mockery::mock();
        $gateway->order = $orders;
        $orders->shouldReceive('create')->once()->with(\Mockery::on(fn($data) =>
            $data['amount'] === 19900 && $data['currency'] === 'INR'
        ))->andReturn(['id'=>'order_report']);
        $orders->shouldReceive('fetch')->with('order_report')->andReturnSelf();
        $orders->shouldReceive('payments')->andReturn(['items'=>[]]);
        $controller = \Mockery::mock(ReportPaymentController::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $controller->shouldReceive('gateway')->andReturn($gateway);
        $request = $this->requestFor(1);
        $request->merge(['amount'=>1]);
        $first = $controller->order($request,'yearly-reports',8)->getData(true);
        $second = $controller->order($request,'yearly-reports',8)->getData(true);
        $this->assertSame(19900,$first['amount']);
        $this->assertSame($first['order_id'],$second['order_id']);
        $this->assertFalse($first['paid']);
    }

    public function test_guest_pdf_is_locked(): void {
        $this->postJson('/api/astrology/marriage-match/pdf', ['language'=>'en','summary'=>[]])->assertUnauthorized();
    }
}
