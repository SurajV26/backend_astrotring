@include('admin.wallet_recharge_bonuses.form', [
    'title' => 'Create Wallet Recharge Bonus',
    'action' => route('admin.wallet_recharge_bonuses.create'),
    'submitLabel' => 'Save Rule',
])
