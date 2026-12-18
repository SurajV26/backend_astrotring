<?php

namespace App\Services\Reports;

use Mpdf\HTMLParserMode;

final class ReportRenderer
{
    private ReportDocument $pdf;
    private array $copy;
    private bool $hi;

    public function render(array $input): string
    {
        $this->hi = $input['language'] === 'hi';
        $dir = dirname(__DIR__, 3).'/resources/reports';
        $this->copy = json_decode(file_get_contents("$dir/reading.json"), true, 512, JSON_THROW_ON_ERROR);
        $this->pdf = new ReportDocument([
            'format' => 'A4', 'margin_top' => 35, 'margin_bottom' => 33,
            'margin_left' => 24, 'margin_right' => 24, 'margin_header' => 20, 'margin_footer' => 17,
            'tempDir' => sys_get_temp_dir().'/astrotring-'.substr(hash('sha256', $dir), 0, 12),
            'default_font' => 'dejavusans', 'default_font_size' => 10.5,
            'autoScriptToLang' => true, 'autoLangToFont' => true,
            'allow_output_buffering' => true,
        ]);
        $this->pdf->SetAuthor('ASTROTRING.COM');
        $this->pdf->WriteHTML('
            body { background-color:#fff9ec; color:#27223a; line-height:1.45; }
            h1,h2,h3 { color:#3e2947; margin:0 0 3mm; line-height:1.25; }
            h1 {font-size:21pt;} h2 {font-size:13pt;} h3 {font-size:11pt;}
            p {margin:0 0 3.5mm;}
            .gold { color:#956831; font-weight:bold; }
            .small {font-size:9pt;}
            .band {background-color:#faebcc; padding:2.6mm 3mm; font-size:11pt; color:#3e2947; font-weight:bold; margin-bottom:2.4mm;}
            .group {page-break-inside:avoid; margin-bottom:3mm;}
            .center {text-align:center;}
            table {width:100%; border-collapse:separate; border-spacing:2.5mm; }
            td {vertical-align:top; padding:3.2mm; font-size:9.5pt; line-height:1.35; border:0.2mm solid #e9d9bc; background:#fffdf8;}
            .label {font-weight:bold; color:#3e2947; font-size:10pt;}
        ', HTMLParserMode::HEADER_CSS);
        $lang = $input['language'];
        $title = match ($input['type']) {
            'yearly' => $this->copy['languages'][$lang]['title'].' '.$input['year'],
            'deep' => $this->hi ? $this->copy['hindiTitles'][$input['slug']] : $input['title'],
            'marriage' => $this->t('Marriage Match', 'कुंडली मिलान'),
        };
        $match = $input['type'] === 'marriage';
        $name = $match ? $input['boy']['name'].' - '.$input['girl']['name'] : $input['birth']['name'];
        $this->pdf->SetTitle($name.' '.$title);
        $header = $match ? $title : $name.' · '.$title;
        $this->pdf->SetHTMLHeader('<table style="border-spacing:0;color:#956831;font-weight:bold"><tr>'
            .'<td style="width:32%;padding:0;border:none;background:transparent;font-size:8pt">ASTROTRING.COM</td>'
            .'<td style="padding:0;border:none;background:transparent;text-align:right;font-size:8pt">'.$this->e(mb_strimwidth($header, 0, 68, '…')).'</td></tr></table>');
        $this->pdf->SetHTMLFooter('<div style="text-align:right;font-size:8pt;color:#956831">{PAGENO} / {nbpg}</div>');
        $this->pdf->AddPage();
        $size = $match ? 50 : 68;
        $this->pdf->Image("$dir/ganesh.svg", (210-$size)/2, $match ? 35 : 41, $size, $size, 'svg');
        $this->pdf->SetY($match ? 89 : 115);
        $this->html('<div class="center"><div class="gold" style="font-size:18pt">'.$this->e($name).'</div>'
            .'<h1 style="margin:4mm 0;font-size:24pt">'.$this->e($title).'</h1></div>');
        match ($input['type']) {
            'yearly' => $this->yearly($input, $this->copy['languages'][$lang]),
            'deep' => $this->deep($input, $this->copy['labels'][$lang]),
            'marriage' => $this->marriage($input['result']),
        };
        return $this->pdf->OutputBinaryData();
    }

    private function t(string $english, string $hindi): string
    {
        return $this->hi ? $hindi : $english;
    }

    private function term($word): string
    {
        $word = (string) ($word ?? '—');
        return $this->hi ? ($this->copy['hindiAstrology'][$word] ?? $this->copy['words'][$word] ?? $word) : $word;
    }

    private function e($value): string
    {
        return nl2br(htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
    }

    private function html(string $value): void
    {
        $this->pdf->WriteHTML($value, HTMLParserMode::HTML_BODY);
    }

    private function page(string $title): void
    {
        $this->pdf->AddPage();
        $this->html('<h1>'.$this->e($title).'</h1>');
    }
    private function group(string $title, array $paragraphs): void
    {
        $html = '<div class="group"><div class="band">'.$this->e($title).'</div>';
        foreach ($paragraphs as $text) {
            if ($text !== null && $text !== '') {
                $html .= '<p>'.$this->e($text).'</p>';
            }
        }
        $this->html($html.'</div>');
    }

    private function chart(array $data, array $labels, string $title): void
    {
        $b = $data['birth'];
        $facts = [];
        foreach ($labels as $key => $label) {
            $value = $data['chart'][$key] ?? null;
            if ($value !== null && $value !== '') $facts[] = $label.' · '.$this->term($value);
        }
        $this->group($title, [implode('  |  ', [$b['name'], $b['date'], $b['time'], $b['place']]), implode('    /    ', $facts)]);
    }

    private function deep(array $data, array $labels): void
    {
        $chapters = $data['content']['chapters'];
        $clean = static fn ($value) => preg_replace('/\bsaved\s+(?=(?:birth )?chart\b)|\s+(?:in|from) your account\b/i', '', $value);
        $this->html('<p class="center gold">'.$this->t('Personalized Deep Vedic Report', 'व्यक्तिगत वैदिक रिपोर्ट').'</p>'
            .'<h3 class="center">'.$labels['contents'].'</h3>');
        $columns = ['', ''];
        foreach ($chapters as $i => $chapter) {
            $columns[intdiv($i, 5)] .= '<p>'.sprintf('%02d', $i + 1).' · '.$this->e($clean($chapter['title'])).'</p>';
        }
        $this->html('<table><tr><td width="50%">'.$columns[0].'</td><td>'.$columns[1].'</td></tr></table>');
        $this->page($labels['overview']);
        $this->chart($data, $this->copy['languages'][$data['language']]['chartLabels'], $this->copy['languages'][$data['language']]['birth']);
        $this->group($labels['personal'], [$this->t(
            'Each chapter connects the positions in your birth chart with a practical question. Start with the chapter closest to your current decision.',
            'हर अध्याय आपकी जन्म कुंडली के संकेतों को एक व्यावहारिक प्रश्न से जोड़ता है। उस अध्याय से शुरुआत करें जो आपके वर्तमान निर्णय से जुड़ा है।'
        )]);
        foreach ($chapters as $i => $chapter) {
            $this->page(sprintf('%02d', $i + 1).'  '.$clean($chapter['title']));
            $this->group($labels['evidence'], array_map(fn ($v) => '•  '.$clean($v), $chapter['evidence']));
            $this->html('<h2>'.$labels['reading'].'</h2><p>'.$this->e($clean($chapter['reading'])).'</p>');
            $this->group($labels['steps'], array_map(fn ($v) => '•  '.$clean($v), $chapter['guidance']));
        }
    }

    private function yearly(array $data, array $labels): void
    {
        $content = $data['content'];
        $this->html('<h3 class="center">'.$labels['contents'].'</h3><p class="center">'
            .implode('  ·  ', [$labels['chart'], $labels['themesTitle'], $labels['months'], $labels['remedies']]).'</p>');
        $this->page($labels['overview']);
        $this->chart($data, $labels['chartLabels'] + ['nakshatra_lord' => $this->t('Nakshatra lord', 'नक्षत्र स्वामी')], $labels['birth']);
        $this->html('<p>'.$this->e($content['overview']).'</p>');
        foreach ($labels['themes'] as $key => $title) {
            $this->group($title, [$content['themes'][$key]]);
        }
        $months = explode(' ', $this->t('January February March April May June July August September October November December',
            'जनवरी फरवरी मार्च अप्रैल मई जून जुलाई अगस्त सितंबर अक्टूबर नवंबर दिसंबर'));
        $transits = array_column($data['transits'], null, 'month');
        foreach ($content['months'] as $month) {
            $n = $month['month'];
            $this->page($months[$n-1].'  ·  '.$data['year']);
            $this->html('<h3 class="gold">'.$this->e($month['title'] ?? '').'</h3><p>'.$this->e($month['text']).'</p>');
            $transit = $transits[$n] ?? [];
            $events = [];
            foreach (array_slice($transit['events'] ?? [], 0, 4) as $event) {
                $sign = $this->term($event['sign']);
                $change = $event['from'] !== $event['sign'] ? $this->term($event['from']).' - '.$sign
                    : (!empty($event['retrograde']) ? $this->t('retrograde','वक्री') : $this->t('direct','मार्गी'));
                $events[] = substr($event['date'], -2).'  '.$this->term($event['planet']).' · '.$change;
            }
            $subtitle = $this->t('Key transit changes', 'गोचर में प्रमुख बदलाव');
            if (!$events) {
                $subtitle = $labels['transit'].' · '.($transit['date'] ?? '');
                foreach ($transit['planets'] ?? [] as $planet) {
                    if (in_array($planet['planet'], ['Jupiter','Saturn','Rahu','Ketu'], true)) {
                        $events[] = $this->term($planet['planet']).' · '.$this->term($planet['sign']);
                    }
                }
            }
            if ($events) $this->html('<p class="small"><span class="gold">'.$this->e($subtitle).'</span><br>'.$this->e(implode('   /   ', $events)).'</p>');
            if (empty($month['career']) && !empty($month['action'])) $this->html('<p>'.$this->e($month['action']).'</p>');
            $readings = $this->monthly($month, $transit, $content['remedies'] ?? []);
            $cards = $labels['monthly'] + ['action' => $this->t('Vedic Remedies', 'वैदिक उपाय')];
            $rows = '';
            foreach (array_chunk($cards, 2, true) as $pair) {
                $rows .= '<tr>';
                foreach ($pair as $key => $title) {
                    $color = match ($key) { 'action' => '#faebcc', 'opportunity' => '#eaf3ec', default => '#fffdf8' };
                    $rows .= '<td width="50%" style="background:'.$color.'"><span class="label">'.$title.'</span><br>'
                        .$this->e($readings[$key] ?? '—').'</td>';
                }
                $rows .= '</tr>';
            }
            $this->html('<table autosize="1.12" style="page-break-inside:avoid">'.$rows.'</table>');
        }
        if (!empty($content['remedies'])) {
            $this->page($labels['remedies']);
            foreach ($content['remedies'] as $remedy) {
                $this->group($remedy['title'], [$remedy['practice'], $remedy['reason']]);
            }
        }
    }

    // Older reports predate the eight monthly topics. Keep their original observations.
    private function monthly(array $month, array $transit, array $remedies): array
    {
        $result = $month;
        $planets = array_column($transit['planets'] ?? [], null, 'planet');
        $lang = (int) $this->hi;
        foreach ($this->copy['subjects'] as $key => [$planet, $en, $hi]) {
            $p = $planets[$planet] ?? [];
            $house = $p['house_from_moon'] ?? 0;
            $theme = $this->copy['houses'][$house-1][$lang] ?? '';
            $context = '';
            if ($theme && !empty($p['sign'])) {
                $sign = $this->term($p['sign']);
                $context = $this->t("$planet in $sign, house $house from your Moon",
                    $this->term($planet)." $sign में, चंद्रमा से भाव $house")." · $theme\n";
            }
            $result[$key] = $context.($month[$key] ?? $this->t($en, $hi).' '.($this->copy['focusByHouse'][$house-1][$lang] ?? ''));
        }
        foreach (['opportunity' => true, 'caution' => false] as $key => $good) {
            if (!empty($result[$key])) continue;
            $note = $good ? $this->t('Revisit a proposal that has been waiting for a response.', 'रुके हुए प्रस्ताव पर दोबारा बात करें।')
                : $this->t('Double-check deadlines and terms before confirming plans.', 'समय सीमा और शर्तें दोबारा जाँचें।');
            $observation = $this->t('No exact date in this reading.', 'सटीक दिन उपलब्ध नहीं है।');
            foreach (array_merge($transit['events'] ?? [], array_values($planets)) as $p) {
                if (($p['effective_favourable'] ?? null) !== $good) continue;
                $date = $p['date'] ?? $transit['date'] ?? null;
                if (!$date) continue;
                $observation = $date.' · '.$this->term($p['planet']).' / '.$this->term($p['sign']);
                if (empty($p['date'])) $observation .= $this->t(' · Mid-month observation only.', ' · मध्य माह का गोचर।');
                break;
            }
            $result[$key] = $observation."\n".$note;
        }
        if (empty($month['career'])) {
            $result['action'] = $remedies ? $remedies[($month['month']-1) % count($remedies)]['practice']
                : $this->t('Sit quietly at sunrise and reflect on one intention for the day.', 'सुबह कुछ समय शांत बैठकर अपने संकल्प पर ध्यान दें।');
        }
        return $result;
    }

    private function marriage(array $data): void
    {
        $total = $data['score'];
        $maximum = $data['maximum'];
        $percent = $data['percentage'] ?? round(100*$total / max(1, $maximum), 1);
        $this->html('<div class="band center">'.$this->t('Ashtakoota Guna Points','अष्टकूट गुण मिलान')
            .'<div style="font-size:25pt">'.$this->e("$total / $maximum").'</div>'
            .$this->e($percent.'%  ·  '.$this->term($data['rating'] ?? '')).'</div>');
        $this->html('<p>'.$this->t('The eight scores below add up to your Guna points. Use the lower scores to start a conversation about what matters to you both.',
            'आठ कूटों के अलग-अलग अंक जोड़कर कुल गुण बनते हैं। कम अंक वाले विषयों पर शांति से बात करें।').'</p>');
        $buckets = [];
        foreach ($data['kootas'] as [$name, $score]) {
            [$points,$max] = array_map('floatval', explode('/', $score));
            $level = $points === $max ? 0 : ($points > 0 ? 1 : 2);
            $buckets[$level][] = ($this->hi ? ($this->copy['factors'][$name][0] ?? $name) : $name)." ($score)";
        }
        foreach ([$this->t('Full points','पूरे अंक'), $this->t('Partial match','आंशिक मेल'), $this->t('Areas to explore together','ध्यान देने योग्य विषय')] as $i => $heading) {
            if (!empty($buckets[$i])) $this->html('<p><span class="gold">'.$heading.'</span><br>'.$this->e(implode('  ·  ', $buckets[$i])).'</p>');
        }
        $south = $data['south'] ?? [];
        $summary = '';
        if (isset($south['matched_count'])) {
            $summary = $south['matched_count'].' / '.($south['total_porutham'] ?? 10);
            if (isset($south['percentage'])) $summary .= '  ·  '.$south['percentage'].'%';
            if (!empty($south['rating'])) $summary .= '  ·  '.$this->term($south['rating']);
            $this->group($this->t('South Indian match','दक्षिण भारतीय मिलान'), [$summary,
                $this->t('Porutham counts the checks that match. It is separate from the Guna score.', 'पोरुतम की गिनती अलग होती है। इसे गुणों में नहीं जोड़ा जाता।')]);
        }

        $this->page($this->t('Your birth charts','दोनों जन्म कुंडलियाँ'));
        $this->html('<p>'.$this->t('Rashi is the Moon sign at birth. A Nakshatra is one of 27 divisions of the sky. Its four parts are called Padas. These numbers describe positions, not points.',
            'राशि जन्म के समय चंद्रमा की स्थिति बताती है। नक्षत्र आकाश के 27 भागों में से एक है। हर नक्षत्र के चार चरण होते हैं। ये क्रमांक हैं, मिलान के अंक नहीं।').'</p>');
        foreach ($data['partners'] as $i => $partner) {
            $facts = [];
            foreach ($partner['details'] as [$key,$value]) {
                $v = in_array($key, ['Nakshatra','Rashi']) ? $this->term($value) : ($value ?? '—');
                if ($key === 'Rashi' && !empty($partner['signNumber'])) $v .= ' ('.$partner['signNumber'].'/12)';
                if ($key === 'Nakshatra' && !empty($partner['starNumber'])) $v .= ' ('.$partner['starNumber'].'/27)';
                $facts[] = $this->term($key).'   ·   '.$v;
            }
            $this->group($this->term($i ? 'Bride' : 'Groom').'  ·  '.$partner['name'], $facts);
        }
        if (!empty($data['beeja']) || !empty($data['kshetra'])) {
            $this->group($this->t('Beeja Rashi and Kshetra Rashi','बीज राशि और क्षेत्र राशि'), [
                $this->term($data['beeja'] ?? null).'   /   '.$this->term($data['kshetra'] ?? null),
                $this->t('These traditional signs concern family life. They cannot predict health or fertility.', 'परंपरा में ये परिवार और संतान से जुड़े दो अलग संकेत हैं। इनसे गर्भधारण या स्वास्थ्य का निष्कर्ष नहीं निकाला जा सकता।')]);
        }

        $this->page($this->t('Understanding the Dosha scores','ग्रह दोष की तुलना'));
        $scores = [];
        foreach ($data['partners'] as $i => $partner) {
            $scores[$i] = array_column($partner['dosha'], 1, 0);
            $facts = [];
            foreach ($scores[$i] as $key => $points) $facts[] = $this->term($key).' '.($points ?? '—');
            $values = array_filter(array_slice($scores[$i], 0, 4, true), 'is_numeric');
            $note = $this->t('Some planet scores are unavailable.', 'सभी ग्रहों के अंक उपलब्ध नहीं हैं।');
            if (count($values) === 4) {
                $peak = max($values);
                $names = implode(', ', array_map($this->term(...), array_keys($values, $peak)));
                $note = $peak > 0 ? $this->t("Highest score · $names ($peak)", "सबसे अधिक अंक · $names ($peak)")
                    : $this->t('All four scores are zero.', 'चारों के अंक शून्य हैं।');
            }
            $this->group($partner['name'], [implode('  /  ', $facts), $note]);
        }
        foreach ($this->copy['planetNotes'] as [$planet,$en,$hi]) {
            $this->group($this->term($planet).'   ·   '.$this->term('Groom').' '.($scores[0][$planet] ?? '—').'   /   '.$this->term('Bride').' '.($scores[1][$planet] ?? '—'), [$this->t($en,$hi)]);
        }
        $this->html('<p>'.$this->t('Dosha points describe each chart separately. They are not deducted from your Guna score.', 'दोष अंक दोनों कुंडलियों के लिए अलग हैं। इन्हें गुणों में से घटाया नहीं जाता।').'</p>');

        foreach (['kootas' => $this->t('The eight areas of your match','आठ कूटों का अर्थ'),
            'additional' => $this->t('Four additional checks','अन्य चार पहलू'),
            'porutham' => $this->t('The ten Porutham checks','दस पोरुतम')] as $key => $heading) {
            if (empty($data[$key])) continue;
            $this->page($heading);
            if ($key === 'additional') $this->html('<p>'.$this->t('These checks sit outside the 36 Guna points. Some also appear in Porutham, so count them only once.', 'ये चार जाँच 36 गुणों से अलग हैं। पोरुतम में भी इनके नाम आते हैं। इन्हें दो बार न जोड़ें।').'</p>');
            if ($key === 'porutham') {
                $this->html('<p class="gold">'.$this->e($summary).'</p><p>'.$this->t('Each Koota has a different weight. Porutham counts how many checks match, so the percentages may differ.', 'अष्टकूट में हर कूट का भार अलग है। पोरुतम में सफल जाँचों की गिनती होती है। इसलिए दोनों के प्रतिशत अलग हो सकते हैं।').'</p>');
                if (is_bool($south['minimum_porutham_satisfied'] ?? null)) {
                    $this->html('<p>'.($south['minimum_porutham_satisfied'] ? $this->t('The minimum Porutham condition is met.', 'न्यूनतम पोरुतम शर्त पूरी हुई।')
                        : $this->t('The minimum Porutham condition is not met. This is separate from the match count.', 'न्यूनतम पोरुतम शर्त पूरी नहीं हुई। यह कुल संख्या से अलग जाँच है।')).'</p>');
                }
            }
            foreach ($data[$key] as $i => [$name, $score, $facts]) {
                if ($this->hi) {
                    $facts = implode('  /  ', array_map(fn ($pair) => implode(' · ', array_map($this->term(...), explode(' · ', $pair))), explode('  /  ', (string) $facts)));
                }
                $factor = $this->copy['factors'][$name] ?? [];
                $english = array_column($this->copy['meanings'], null, 0)[$name] ?? [];
                $title = $this->hi ? ($factor[0] ?? $name) : $name;
                $lines = [$this->hi ? ($factor[1] ?? '') : ($english[1] ?? ''), $facts];
                if ($key === 'kootas') {
                    [$points, $max] = array_map('floatval', explode('/', $score));
                    $lines[] = $this->t("This area carries $max of the $maximum possible points. It adds $points to your total of $total.",
                        "इस कूट में $max में से $points गुण मिले। कुल $maximum गुणों में इसका हिस्सा $max है।");
                    $lines[] = $this->hi ? ($points && $points < $max ? 'इस पहलू में कुछ समानताएँ और कुछ अंतर हैं।' : ($factor[$points === $max ? 2 : 3] ?? ''))
                        : ($this->copy['readings'][$name][$points === $max ? 0 : 1] ?? '');
                    $lines[] = $this->hi ? ($factor[4] ?? '') : ($english[2] ?? '');
                    $score .= $this->t(' points', ' अंक');
                } else {
                    $lines[] = $this->copy['checks'][$name][(int) $this->hi] ?? '';
                }
                $this->group(($i+1).'.   '.$title.'     ·     '.$this->term($score), array_map(fn ($v) => '•  '.$v, array_filter($lines)));
            }
        }
    }
}
