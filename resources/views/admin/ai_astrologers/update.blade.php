@include('admin.ai_astrologers.form', [
    'title' => 'Update AI Astrologer',
    'action' => route('admin.ai_astrologers.update', $astrologer),
    'submitLabel' => 'Update',
])
