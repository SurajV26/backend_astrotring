@include('admin.report_pricings.form', [
    'title' => 'Edit Report Pricing',
    'action' => route('admin.report_pricings.update', ['pricing' => $pricing]),
    'submitLabel' => 'Save Changes',
])
