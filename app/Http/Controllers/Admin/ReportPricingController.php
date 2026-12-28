<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\AdminController;
use App\Models\ReportPricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportPricingController extends AdminController
{
    public function getIndex()
    {
        return view('admin.report_pricings.index');
    }

    public function getList(): JsonResponse
    {
        return datatables()->of(ReportPricing::query()->select('id', 'name', 'slug', 'price', 'status'))
            ->addColumn('action', fn (ReportPricing $row) => view('admin.report_pricings.partials.actions', compact('row'))->render())
            ->rawColumns(['action'])
            ->make(true);
    }

    public function getCreate()
    {
        return view('admin.report_pricings.create', ['pricing' => new ReportPricing(['status' => true])]);
    }

    public function postCreate(Request $request): JsonResponse
    {
        $pricing = ReportPricing::create($this->validated($request, new ReportPricing()));
        return response()->json(['message' => 'Report pricing created.', 'id' => $pricing->id], 201);
    }

    public function getUpdate(int $pricing)
    {
        $pricing = ReportPricing::findOrFail($pricing);
        return view('admin.report_pricings.update', compact('pricing'));
    }

    public function postUpdate(Request $request, int $pricing): JsonResponse
    {
        $pricing = ReportPricing::findOrFail($pricing);
        $pricing->update($this->validated($request, $pricing));
        return response()->json(['message' => 'Report pricing updated.']);
    }

    public function postDelete(int $pricing): JsonResponse
    {
        ReportPricing::findOrFail($pricing)->delete();
        return response()->json(['message' => 'Report pricing deleted.']);
    }

    private function validated(Request $request, ReportPricing $pricing): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('report_pricing', 'slug')->ignore($pricing->id)],
            'price' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'status' => ['required', 'boolean'],
        ]);
    }
}
