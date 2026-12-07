<div class="modal-header">
    <h5 class="modal-title">AI Chat Settings</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>

<form class="ai-astrologer-form" method="POST" action="{{ route('admin.ai_astrologers.chat_settings.update') }}">
    @csrf

    <div class="modal-body">
        <div class="alert alert-danger d-none" role="alert"></div>
        <p class="text-muted">These settings apply to all AI astrologers.</p>

        <div class="row g-3">
            <div class="col-md-4">
                <label for="chat-free-messages" class="form-label">Free Questions per User</label>
                <input id="chat-free-messages" name="free_messages" type="number" class="form-control"
                    value="{{ $settings->free_messages }}" placeholder="e.g. 1"
                    min="0" max="4294967295" step="1" required>
            </div>

            <div class="col-md-4">
                <label for="chat-start-balance" class="form-label">Minimum Start Balance (₹)</label>
                <input id="chat-start-balance" name="minimum_start_balance" type="number" class="form-control"
                    value="{{ $settings->minimum_start_balance }}" placeholder="e.g. 50.00"
                    min="0" max="9999999999.99" step="0.01" required>
            </div>

            <div class="col-md-4">
                <label for="chat-idle-timeout" class="form-label">Idle Timeout (seconds)</label>
                <input id="chat-idle-timeout" name="idle_timeout_seconds" type="number" class="form-control"
                    value="{{ $settings->idle_timeout_seconds }}" placeholder="e.g. 180"
                    min="1" max="4294967295" step="1" required>
            </div>
        </div>
    </div>

    <div class="modal-footer">
        <button type="submit" class="btn btn-success">Save Settings</button>
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
    </div>
</form>
