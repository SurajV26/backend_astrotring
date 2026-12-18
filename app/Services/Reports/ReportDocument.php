<?php

namespace App\Services\Reports;

use Mpdf\Mpdf;

final class ReportDocument extends Mpdf
{
    // Draw underneath content, including pages added by mPDF during pagination.
    public function Header($content = '')
    {
        $this->SetDrawColor(244, 232, 207);
        $this->SetLineWidth(.35);
        foreach ([28, 44, 58] as $radius) {
            $this->Circle(105, 148.5, $radius);
        }
        for ($i = 0; $i < 12; ++$i) {
            $x = cos($i * M_PI / 6);
            $y = sin($i * M_PI / 6);
            $this->Line(105 + 44*$x, 148.5 + 44*$y, 105 + 54*$x, 148.5 + 54*$y);
            $this->Circle(105 + 34*$x, 148.5 + 34*$y, .7);
        }
        foreach ([[105,148.5,16],[105,148.5,8],[31,114.5,4],[179,180.5,4]] as [$x,$y,$s]) {
            $this->Line($x, $y-$s, $x+$s, $y);
            $this->Line($x+$s, $y, $x, $y+$s);
            $this->Line($x, $y+$s, $x-$s, $y);
            $this->Line($x-$s, $y, $x, $y-$s);
        }
        $this->SetDrawColor(198, 163, 111);
        $this->SetLineWidth(.5);
        $this->Rect(10, 10, 190, 277);
        $this->SetLineWidth(.2);
        $this->Rect(13, 13, 184, 271);
        $this->Line(24, 28, 186, 28);
        $this->Line(24, 272, 186, 272);
        parent::Header($content);
    }
}
