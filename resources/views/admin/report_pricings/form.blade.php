<div class="modal-header">
    <h5 class="modal-title">{{ $title }}</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>
<form class="report-pricing-form" method="POST" action="{{ $action }}">
    @csrf
    <div class="modal-body">
        <div class="alert alert-danger d-none" role="alert"></div>
        <div class="row g-3">
            <div class="col-md-6">
                <label for="report-pricing-name" class="form-label">Report Name <span class="text-danger">*</span></label>
                <input id="report-pricing-name" type="text" name="name" class="form-control"
                    value="{{ $pricing->name }}" maxlength="255" placeholder="Marriage Match" required>
                <div class="invalid-feedback" data-error-for="name"></div>
            </div>
            <div class="col-md-6">
                <label for="report-pricing-slug" class="form-label">Slug <span class="text-danger">*</span></label>
                <input id="report-pricing-slug" type="text" name="slug" class="form-control"
                    value="{{ $pricing->slug }}" maxlength="255" pattern="[a-z0-9]+(-[a-z0-9]+)*"
                    placeholder="marriage-match" required>
                <div class="invalid-feedback" data-error-for="slug"></div>
            </div>
            <div class="col-md-6">
                <label for="report-pricing-price" class="form-label">Price (INR) <span class="text-danger">*</span></label>
                <input id="report-pricing-price" type="number" name="price" class="form-control"
                    value="{{ $pricing->price }}" min="0" max="99999999.99" step="0.01" inputmode="decimal" required>
                <div class="invalid-feedback" data-error-for="price"></div>
            </div>
            <div class="col-md-6">
                <label for="report-pricing-status" class="form-label">Status</label>
                <select id="report-pricing-status" name="status" class="form-select" required>
                    <option value="1" @selected($pricing->status ?? true)>Active</option>
                    <option value="0" @selected(!($pricing->status ?? true))>Inactive</option>
                </select>
                <div class="invalid-feedback" data-error-for="status"></div>
            </div>
        </div>
    </div>
    <div class="modal-footer">
        <button type="submit" class="btn btn-success">{{ $submitLabel }}</button>
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
    </div>
</form>
