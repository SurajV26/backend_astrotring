<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ReportPricing;

class ReportPricingApiController extends Controller
{
    /**
     * Get all active report pricings.
     */
    public function index()
    {
        $reportPricings = ReportPricing::where('status', 1)
            ->select('id', 'name', 'slug', 'price')
            ->orderBy('id', 'ASC')
            ->get()
            ->map(function ($report) {
                return [
                    'id'       => $report->id,
                    'name'     => $report->name,
                    'slug'     => $report->slug,
                    'price'    => (float) $report->price,
                    'currency' => 'INR',
                ];
            });

        return response()->json([
            'status'  => true,
            'message' => 'Report pricings fetched successfully.',
            'data'    => $reportPricings,
        ], 200);
    }

    /**
     * Get a single active report pricing by slug.
     */
    public function show($slug)
    {
        $report = ReportPricing::where('slug', $slug)
            ->where('status', 1)
            ->first(['id', 'name', 'slug', 'price']);

        if (!$report) {
            return response()->json([
                'status'  => false,
                'message' => 'Report pricing not found.',
                'data'    => null,
            ], 404);
        }

        return response()->json([
            'status'  => true,
            'message' => 'Report pricing fetched successfully.',
            'data'    => [
                'id'       => $report->id,
                'name'     => $report->name,
                'slug'     => $report->slug,
                'price'    => (float) $report->price,
                'currency' => 'INR',
            ],
        ], 200);
    }
}