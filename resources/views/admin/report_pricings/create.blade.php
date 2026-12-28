@include('admin.report_pricings.form', [
    'title' => 'Add Report Pricing',
    'action' => route('admin.report_pricings.create'),
    'submitLabel' => 'Create Pricing',
])
