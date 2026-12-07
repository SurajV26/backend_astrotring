<div class="modal-header">
    <h5 class="modal-title">{{ $title }}</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>

<form id="wallet-recharge-bonus-form" class="wallet-bonus-form" method="POST" action="{{ $action }}">
    @csrf

    <div class="modal-body">
        <div class="alert alert-danger d-none" role="alert"></div>

        <div class="row g-3">
            <div class="col-md-4">
                <label for="recharge-bonus-amount" class="form-label">Recharge Amount (₹)</label>
                <input type="number" id="recharge-bonus-amount" name="amount" class="form-control"
                    value="{{ $bonus->amount }}"
                    placeholder="e.g. 200.00" min="1" max="500000" step="0.01" inputmode="decimal"
                    aria-describedby="recharge-bonus-amount-error" required>
                <div class="invalid-feedback" id="recharge-bonus-amount-error"></div>
            </div>
            <div class="col-md-4">
                <label for="recharge-bonus-percent" class="form-label">Bonus (%)</label>
                <input type="number" id="recharge-bonus-percent" name="bonus_percent" class="form-control"
                    value="{{ $bonus->bonus_percent }}" placeholder="e.g. 10" min="0" max="100" step="1"
                    aria-describedby="recharge-bonus-percent-error" required>
                <div class="invalid-feedback" id="recharge-bonus-percent-error"></div>
            </div>
            <div class="col-md-4">
                <label for="recharge-bonus-status" class="form-label">Status</label>
                <select id="recharge-bonus-status" name="is_active" class="form-select"
                    aria-describedby="recharge-bonus-status-error" required>
                    <option value="1" @selected($bonus->is_active ?? true)>Active</option>
                    <option value="0" @selected(!($bonus->is_active ?? true))>Inactive</option>
                </select>
                <div class="invalid-feedback" id="recharge-bonus-status-error"></div>
            </div>
        </div>

        <div class="border rounded bg-light p-3 mt-3">
            <div class="fw-semibold mb-2">Wallet Credit Preview</div>
            <div class="row g-2">
                <div class="col-6">
                    <div class="text-muted small">Bonus Credit</div>
                    <output id="recharge-bonus-preview" for="recharge-bonus-amount recharge-bonus-percent recharge-bonus-status"
                        class="d-block fw-semibold">—</output>
                </div>
                <div class="col-6">
                    <div class="text-muted small">Total Wallet Credit</div>
                    <output id="recharge-credit-preview" for="recharge-bonus-amount recharge-bonus-percent recharge-bonus-status"
                        class="d-block fw-semibold">—</output>
                </div>
            </div>
        </div>
    </div>

    <div class="modal-footer">
        <button type="submit" class="btn btn-success">{{ $submitLabel }}</button>
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
    </div>
</form>

<script>
    (() => {
        const form = document.getElementById('wallet-recharge-bonus-form');
        const amount = form.elements.namedItem('amount');
        const percent = form.elements.namedItem('bonus_percent');
        const status = form.elements.namedItem('is_active');
        const bonusPreview = form.querySelector('#recharge-bonus-preview');
        const totalPreview = form.querySelector('#recharge-credit-preview');
        const currency = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' });

        function renderPreview() {
            const active = status.value === '1';

            if (!amount.validity.valid || (active && !percent.validity.valid)) {
                bonusPreview.textContent = '—';
                totalPreview.textContent = '—';
                return;
            }

            const amountSubunits = Math.round(amount.valueAsNumber * 100);
            const bonusSubunits = active ? Math.floor(amountSubunits * percent.valueAsNumber / 100) : 0;

            bonusPreview.textContent = currency.format(bonusSubunits / 100);
            totalPreview.textContent = currency.format((amountSubunits + bonusSubunits) / 100);
        }

        amount.addEventListener('input', renderPreview);
        percent.addEventListener('input', renderPreview);
        status.addEventListener('change', renderPreview);
        renderPreview();
    })();
</script>
