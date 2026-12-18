<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\Validator;

final class MarriagePdfData
{
    // Browser-only guest matches already hold a compact summary, even for older matches.
    // Only take the chart fields, never markup or free-form interpretations.
    public function guest(array $summary): array
    {
        $rules = [
            'score' => 'required|numeric|min:0|max:36', 'maximum' => 'required|numeric|in:36',
            'percentage' => 'nullable|numeric|between:0,100', 'rating' => 'nullable|string|max:40',
            'beeja' => 'nullable|string|max:50', 'kshetra' => 'nullable|string|max:50',
            'south' => 'nullable|array', 'south.matched_count' => 'sometimes|integer|between:0,10',
            'south.total_porutham' => 'sometimes|integer|in:10', 'south.percentage' => 'nullable|numeric|between:0,100',
            'south.rating' => 'nullable|string|max:40', 'south.minimum_porutham_satisfied' => 'nullable|boolean',
            'partners' => 'required|array|size:2', 'partners.*.name' => 'required|string|max:150',
            'partners.*.starNumber' => 'nullable|integer|between:1,27', 'partners.*.signNumber' => 'nullable|integer|between:1,12',
            'partners.*.details' => 'required|array|max:6', 'partners.*.details.*' => 'array|size:2',
            'partners.*.details.*.0' => 'required|string|in:Date of birth,Time of birth,Birthplace,Nakshatra,Pada,Rashi',
            'partners.*.details.*.1' => 'nullable|string|max:250',
            'partners.*.dosha' => 'required|array|size:5', 'partners.*.dosha.*' => 'array|size:2',
            'partners.*.dosha.*.0' => 'required|string|in:Sun,Mars,Saturn,Rahu–Ketu,Total',
            'partners.*.dosha.*.1' => 'nullable|numeric|between:0,10000',
        ];
        foreach (['kootas'=>8, 'additional'=>4, 'porutham'=>10] as $key => $max) {
            $rules[$key] = "present|array|max:$max";
            $rules["$key.*"] = 'array|size:3';
            $rules["$key.*.0"] = 'required|string|max:48';
            $rules["$key.*.1"] = $key === 'kootas' ? ['required','regex:~^\d{1,2}(\.\d+)?\s*/\s*\d{1,2}$~','string','max:24'] : 'required|string|max:50';
            $rules["$key.*.2"] = 'nullable|string|max:350';
        }
        $valid = Validator::make($summary, $rules)->validate();
        foreach (['partners','kootas','additional','porutham'] as $key) {
            abort_unless(array_is_list($valid[$key]), 422);
        }
        foreach ($valid['partners'] as $partner) {
            foreach (['dosha', 'details'] as $field) {
                foreach ($partner[$field] as $pair) abort_unless(array_is_list($pair), 422);
            }
        }
        foreach (['kootas','additional','porutham'] as $key) {
            foreach ($valid[$key] as $row) abort_unless(array_is_list($row), 422);
        }
        return $valid;
    }

    public function account(array $boy, array $girl, array $result): array
    {
        $score = $result['north_indian']['overall_compatibility'];
        $data = [
            'score' => $score['total_score'], 'maximum' => $score['max_possible_score'] ?? 36,
            'rating' => $score['rating'] ?? null, 'percentage' => $score['percentage'] ?? null,
            'beeja' => $result['beeja_rasi'] ?? null, 'kshetra' => $result['kshetra_rasi'] ?? null,
            'south' => $result['south_indian']['overall_compatibility'] ?? [],
        ];
        foreach (['boy'=>$boy, 'girl'=>$girl] as $key => $birth) {
            $chart = $result[$key] ?? [];
            $dosha = $result[$key.'_dosha_data'] ?? [];
            $details = [['Date of birth',$birth['date']], ['Time of birth',$birth['time']],
                ['Birthplace',$birth['place']], ['Nakshatra',$chart['nakshatra_name'] ?? null]];
            if (!empty($chart['pada_number'])) $details[] = ['Pada',$chart['pada_number']];
            $details[] = ['Rashi',$chart['raasi_name'] ?? null];
            $data['partners'][] = ['name'=>$birth['name'], 'details'=>$details,
                'signNumber'=>$chart['raasi_number'] ?? null, 'starNumber'=>$chart['nakshatra_number'] ?? null,
                'dosha'=>[['Sun',$dosha['sun_dosha'] ?? null], ['Mars',$dosha['mars_dosha'] ?? null],
                    ['Saturn',$dosha['saturn_dosha'] ?? null], ['Rahu–Ketu',$dosha['rahu_ketu_dosha'] ?? null],
                    ['Total',$dosha['total_dosha'] ?? null]]];
        }
        $names = json_decode(file_get_contents(resource_path('reports/reading.json')), true, 512, JSON_THROW_ON_ERROR)['meanings'];
        foreach (['kootas'=>'north_indian.eight_koota_porutham', 'additional'=>'north_indian.four_additional_porutham',
            'porutham'=>'south_indian.ten_porutham'] as $group=>$path) {
            $data[$group] = [];
            foreach (data_get($result, $path) ?? [] as $key=>$factor) {
                $id = preg_replace('/_porutham$/', '', $key);
                $matched = is_bool($factor) ? $factor : ($factor['result'] ?? null);
                $value = $factor['quality'] ?? (is_bool($matched) ? ($matched ? 'Matched' : 'Not matched') : '—');
                $facts = [];
                if ($group === 'kootas') {
                    $value = $factor['score'].' / '.$factor['max_score'];
                    $facts[] = $factor['score'] == $factor['max_score'] ? 'Full points' : ($factor['score'] > 0 ? 'Partial match' : 'No points');
                }
                foreach ((array) $factor as $field=>$fact) {
                    if (!is_scalar($fact)) continue;
                    if (str_starts_with($field, 'boy_')) $facts[] = 'Groom · '.$fact;
                    elseif (str_starts_with($field, 'girl_')) $facts[] = 'Bride · '.$fact;
                    elseif (in_array($field, ['quality','tara_category'], true)) $facts[] = $fact;
                }
                $data[$group][] = [$names[$id][0] ?? str_replace('_',' ',$id), $value, implode('  /  ', $facts)];
            }
        }
        return $data;
    }
}
