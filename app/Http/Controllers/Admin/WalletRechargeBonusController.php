<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\AdminController;
use App\Models\WalletRechargeBonus;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class WalletRechargeBonusController extends AdminController
{
    public function __construct()
    {
        parent::__construct();

        $this->middleware(function (Request $request, $next) {
            $user = $request->user();
            abort_unless($user->isSuperAdmin() || $user->isEmployee(), 403);

            return $next($request);
        });
    }

    public function getIndex()
    {
        return view('admin.wallet_recharge_bonuses.index');
    }

    public function getList(Request $request): JsonResponse
    {
        $status = $request->input('is_active');
        $bonuses = WalletRechargeBonus::query()
            ->select('id', 'amount', 'bonus_percent', 'is_active')
            ->when(in_array($status, ['0', '1'], true), fn ($query) => $query->where('is_active', $status));

        return \DataTables::of($bonuses)
            ->addColumn('bonus_amount', fn (WalletRechargeBonus $bonus) => $bonus->bonusSubunits() / 100)
            ->make(true);
    }

    public function getCreate()
    {
        return view('admin.wallet_recharge_bonuses.create', [
            'bonus' => new WalletRechargeBonus(['is_active' => true]),
        ]);
    }

    public function postCreate(Request $request): JsonResponse
    {
        $this->saveBonus($request, new WalletRechargeBonus());

        return response()->json(['message' => 'Wallet recharge bonus created.'], 201);
    }

    public function getUpdate(WalletRechargeBonus $bonus)
    {
        return view('admin.wallet_recharge_bonuses.update', compact('bonus'));
    }

    public function postUpdate(Request $request, WalletRechargeBonus $bonus): JsonResponse
    {
        $this->saveBonus($request, $bonus);

        return response()->json(['message' => 'Wallet recharge bonus updated.']);
    }

    private function saveBonus(Request $request, WalletRechargeBonus $bonus): void
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:500000'],
            'bonus_percent' => ['required', 'integer', 'between:0,100'],
            'is_active' => ['required', 'boolean'],
        ]);

        try {
            $bonus->fill([
                'amount' => $data['amount'],
                'bonus_percent' => $data['bonus_percent'],
                'is_active' => $data['is_active'],
            ])->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['amount' => 'A bonus rule already exists for this recharge amount.']);
        }
    }
}
