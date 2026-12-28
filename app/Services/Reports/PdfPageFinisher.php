<?php

namespace App\Services\Reports;

use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

final class PdfPageFinisher
{
    public function finish(string $source, array $input): string
    {
        $pdf = new Fpdi('P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        $count = $pdf->setSourceFile(StreamReader::createByString($source));
        $heading = $this->heading($input);
        $pdf->SetTitle($heading);
        $pdf->SetAuthor('ASTROTRING.COM');
        $pdf->SetCreator('ASTROTRING.COM');

        for ($page = 1; $page <= $count; ++$page) {
            $template = $pdf->importPage($page);
            $pdf->AddPage();
            $pdf->useTemplate($template, 0, 0, 210, 297);
            $this->decorate($pdf, $heading, $page, $count);
        }

        return $pdf->Output('S');
    }

    private function heading(array $input): string
    {
        $name = $input['type'] === 'marriage'
            ? ($input['boy']['name'] ?? '').' - '.($input['girl']['name'] ?? '')
            : ($input['birth']['name'] ?? '');

        $title = match ($input['type']) {
            'yearly' => 'Personalized Yearly Forecast '.($input['year'] ?? ''),
            'deep' => $input['title'] ?? 'Deep Vedic Report',
            'marriage' => 'Marriage Match',
        };

        // FPDF's built-in header font supports Latin text. The full translated
        // report title and body remain embedded by mPDF in the source pages.
        $heading = trim($name.' '.$title);
        $latin = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $heading);

        return $latin !== false && !str_contains($latin, '?') ? $latin : $title;
    }

    private function decorate(Fpdi $pdf, string $heading, int $page, int $count): void
    {
        // The decoration is written after the imported page. mPDF may create
        // overflow pages at any point, but every final page receives the frame.
        $pdf->SetDrawColor(244, 232, 207);
        $pdf->SetLineWidth(.26);
        foreach ([28, 44, 58] as $radius) {
            $previous = null;
            for ($i = 0; $i <= 96; ++$i) {
                $angle = $i * M_PI / 48;
                $point = [105 + $radius * cos($angle), 148.5 + $radius * sin($angle)];
                if ($previous !== null) {
                    $pdf->Line($previous[0], $previous[1], $point[0], $point[1]);
                }
                $previous = $point;
            }
        }
        for ($i = 0; $i < 12; ++$i) {
            $x = cos($i * M_PI / 6);
            $y = sin($i * M_PI / 6);
            $pdf->Line(105 + 44*$x, 148.5 + 44*$y, 105 + 54*$x, 148.5 + 54*$y);
        }
        $pdf->SetDrawColor(198, 163, 111);
        $pdf->SetLineWidth(.5);
        $pdf->Rect(10, 10, 190, 277);
        $pdf->SetLineWidth(.2);
        $pdf->Rect(13, 13, 184, 271);
        $pdf->Line(24, 28, 186, 28);
        $pdf->Line(24, 272, 186, 272);
        foreach ([[16,16], [194,16], [16,281], [194,281]] as [$x,$y]) {
            $pdf->Line($x, $y-2, $x+2, $y);
            $pdf->Line($x+2, $y, $x, $y+2);
            $pdf->Line($x, $y+2, $x-2, $y);
            $pdf->Line($x-2, $y, $x, $y-2);
        }

        $pdf->SetTextColor(149, 104, 49);
        $pdf->SetFont('Helvetica', 'B', 7);
        $pdf->Text(24, 24, 'ASTROTRING.COM');
        $availableWidth = 110;
        while ($heading !== '' && $pdf->GetStringWidth($heading) > $availableWidth) {
            $heading = substr($heading, 0, -1);
        }
        $pdf->Text(186 - $pdf->GetStringWidth($heading), 24, $heading);
        $footer = $page.' / '.$count;
        $pdf->Text(186 - $pdf->GetStringWidth($footer), 279, $footer);
    }
}

