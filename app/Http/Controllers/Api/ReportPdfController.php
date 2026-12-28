<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeepVedicReport;
use App\Models\MarriageMatch;
use App\Models\UserReport;
use App\Services\Reports\MarriagePdfData;
use App\Services\Reports\PdfWorker;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ReportPdfController extends Controller
{
    public function __construct(private PdfWorker $worker, private MarriagePdfData $matches) {}

    public function yearly(Request $request, int $id): Response
    {
        ReportPaymentController::requirePaid($request, 'yearly-reports', $id);
        $language = $this->language($request);
        $column = $language === 'hi' ? 'content_hi' : 'content';
        $report = UserReport::where('user_id', $request->user()->id)
            ->findOrFail($id, ['year', 'birth_snapshot', 'chart_snapshot', 'transit_snapshots', $column]);
        $content = $report->$column;
        abort_unless(count($content['months'] ?? []) === 12, 409, 'This forecast is not ready in the selected language.');
        return $this->send('yearly', $language, [
            'birth'=>$report->birth_snapshot, 'chart'=>$report->chart_snapshot,
            'transits'=>$report->transit_snapshots, 'year'=>$report->year, 'content'=>$content,
        ]);
    }

    public function deep(Request $request, int $id): Response
    {
        ReportPaymentController::requirePaid($request, 'deep-vedic-reports', $id);
        $language = $this->language($request);
        $column = $language === 'hi' ? 'content_hi' : 'content';
        $report = DeepVedicReport::where('user_id', $request->user()->id)
            ->findOrFail($id, ['title','slug','birth_snapshot','chart_snapshot','status','hindi_status',$column]);
        $content = $report->$column;
        abort_unless($report->status === 'ready' && ($language !== 'hi' || $report->hindi_status === 'ready')
            && count($content['chapters'] ?? []) === 10, 409, 'This reading is not ready in the selected language.');
        return $this->send('deep', $language, [
            'birth'=>$report->birth_snapshot, 'chart'=>array_intersect_key($report->chart_snapshot,
                array_flip(['ascendant','moon_sign','sun_sign','nakshatra','nakshatra_pada'])),
            'title'=>$report->title, 'slug'=>$report->slug, 'content'=>$content,
        ]);
    }

    public function marriage(Request $request, int $id): Response
    {
        ReportPaymentController::requirePaid($request, 'marriage-matches', $id);
        $match = MarriageMatch::where('user_id', $request->user()->id)->findOrFail($id);
        return $this->matchResponse($this->language($request),
            $this->matches->account($match->boy_birth, $match->girl_birth, $match->result));
    }

    public function guest(Request $request): Response
    {
        abort(401, 'Please sign in and save your match before purchasing its PDF.');
        abort_if(strlen($request->getContent()) > 65536, 413);
        $data = $request->validate(['summary'=>['required','array']]);
        return $this->matchResponse($this->language($request), $this->matches->guest($data['summary']));
    }

    private function matchResponse(string $language, array $summary): Response
    {
        return $this->send('marriage', $language, ['result'=>$summary, 'boy'=>$summary['partners'][0], 'girl'=>$summary['partners'][1]]);
    }

    private function language(Request $request): string
    {
        return $request->validate(['language'=>['required','in:en,hi']])['language'];
    }

    private function send(string $type, string $language, array $data): Response
    {
        try {
            $pdf = $this->worker->run(compact('type', 'language') + $data);
        } catch (\RuntimeException $e) {
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) throw $e;
            report($e);
            abort(500, 'Could not prepare the PDF. Please try again.');
        }
        return response($pdf, 200, [
            'Content-Type'=>'application/pdf', 'Content-Length'=>strlen($pdf),
            'Content-Disposition'=>"inline; filename=\"astrotring-$type-$language.pdf\"",
            'Cache-Control'=>'private, no-store, max-age=0', 'X-Content-Type-Options'=>'nosniff',
        ]);
    }
}
