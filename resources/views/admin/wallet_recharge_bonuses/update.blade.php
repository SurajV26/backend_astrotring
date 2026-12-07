@include('admin.wallet_recharge_bonuses.form', [
    'title' => 'Edit Wallet Recharge Bonus',
    'action' => route('admin.wallet_recharge_bonuses.update', ['bonus' => $bonus]),
    'submitLabel' => 'Save Changes',
])
