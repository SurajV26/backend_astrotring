<div class="modal-header">
    <h5 class="modal-title">{{ $title }}</h5>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>

<form id="ai-astrologer-form" class="ai-astrologer-form" method="POST" action="{{ $action }}" enctype="multipart/form-data">
    @csrf

    <div class="modal-body">
        <div class="alert alert-danger d-none" role="alert"></div>

        <div class="row g-3">
            <div class="col-md-6">
                <label for="ai-astrologer-name" class="form-label">Name <sup class="text-danger">*</sup></label>
                <input id="ai-astrologer-name" name="name" type="text" class="form-control"
                    value="{{ $astrologer->name }}" placeholder="Enter AI astrologer name" maxlength="255" required>
            </div>

            <div class="col-md-6">
                <label for="ai-astrologer-slug" class="form-label">Slug</label>
                <input id="ai-astrologer-slug" type="text" class="form-control" value="{{ $astrologer->slug }}"
                    placeholder="Auto-generated from name" readonly>
            </div>

            <div class="col-md-6">
                <label for="ai-astrologer-gender" class="form-label">Gender</label>
                <select id="ai-astrologer-gender" name="gender" class="form-select">
                    <option value="">Select gender</option>
                    <option value="male" @selected($astrologer->gender === 'male')>Male</option>
                    <option value="female" @selected($astrologer->gender === 'female')>Female</option>
                    <option value="other" @selected($astrologer->gender === 'other')>Other</option>
                </select>
            </div>

            <div class="col-md-6">
                <label for="ai-astrologer-chat-price" class="form-label">Chat Price <sup class="text-danger">*</sup></label>
                <input id="ai-astrologer-chat-price" name="chat_price" type="number" class="form-control"
                    value="{{ $astrologer->chat_price }}" placeholder="Enter chat price (e.g. 10.00)"
                    min="0" max="99999999.99" step="0.01" required>
            </div>

            <div class="col-md-6">
                <label for="ai-astrologer-experience" class="form-label">Experience</label>
                <input id="ai-astrologer-experience" name="experience" type="text" class="form-control"
                    value="{{ $astrologer->experience }}" placeholder="Enter experience (e.g. 5 years)" maxlength="255">
            </div>

            <div class="col-md-6">
                <label for="ai-astrologer-education" class="form-label">Education</label>
                <input id="ai-astrologer-education" name="education" type="text" class="form-control"
                    value="{{ $astrologer->education }}" placeholder="Enter education or qualifications" maxlength="255">
            </div>

            <div class="col-12">
                <label for="ai-astrologer-about" class="form-label">About</label>
                <textarea id="ai-astrologer-about" name="about" class="form-control" rows="3"
                    placeholder="Enter a short profile description">{{ $astrologer->about }}</textarea>
            </div>

            <div class="col-md-8">
                <label for="ai-astrologer-image" class="form-label">Image</label>
                <input id="ai-astrologer-image" name="image" type="file" class="dropify"
                    data-default-file="{{ $astrologer->imageUrl() }}" data-max-file-size="5M"
                    accept="image/jpeg,image/png,image/webp" aria-describedby="ai-astrologer-image-help">
                <small id="ai-astrologer-image-help" class="text-muted">
                    Recommended size <strong>1080 × 1080 px</strong>. JPG, PNG or WebP, up to 5 MB.
                </small>
            </div>

            <div class="col-md-4">
                <label for="ai-astrologer-status" class="form-label">Status <sup class="text-danger">*</sup></label>
                <select id="ai-astrologer-status" name="status" class="form-select" required>
                    <option value="" disabled>Select status</option>
                    <option value="1" @selected($astrologer->status)>Active</option>
                    <option value="0" @selected(!$astrologer->status)>Inactive</option>
                </select>
            </div>

            <div class="col-12">
                <div class="border-top pt-3">
                    <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                        <h6 class="mb-0">Expertises</h6>
                        <button type="button" class="btn btn-soft-info btn-sm" data-add-expertise>
                            <i class="fas fa-plus" aria-hidden="true"></i> Add Expertise
                        </button>
                    </div>

                    <datalist id="ai-astrologer-expertise-names">
                        @foreach ($expertiseNames as $name)
                            <option value="{{ $name }}"></option>
                        @endforeach
                    </datalist>

                    @php($chartOptions = config('astrology.charts', []))
                    <div class="vstack gap-2" data-expertise-rows>
                        @forelse ($astrologer->expertises as $expertise)
                            @include('admin.ai_astrologers.expertise_row', ['expertise' => $expertise, 'index' => $loop->index])
                        @empty
                            @include('admin.ai_astrologers.expertise_row', ['expertise' => null, 'index' => 0])
                        @endforelse
                    </div>

                    <template data-expertise-template>
                        @include('admin.ai_astrologers.expertise_row', ['expertise' => null, 'index' => '__index__'])
                    </template>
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
    (function () {
        const form = $('#ai-astrologer-form');
        const nameInput = form.find('[name="name"]');
        const slugInput = form.find('#ai-astrologer-slug');
        const previewUrl = @json(route('admin.ai_astrologers.slug.preview', ['astrologer' => $astrologer->getKey()]));
        const originalName = nameInput.val();
        const originalSlug = slugInput.val();
        const placeholder = slugInput.attr('placeholder');
        let timer;
        let request;

        form.find('.dropify').dropify();

        const expertiseRows = form.find('[data-expertise-rows]');
        const expertiseTemplate = form.find('[data-expertise-template]')[0];
        let nextExpertiseIndex = expertiseRows.children().length;
        initSelect2Custom(expertiseRows.find('[data-expertise-charts]'), form);

        form.on('click', '[data-add-expertise]', function () {
            const row = $(expertiseTemplate.innerHTML.replaceAll('__index__', nextExpertiseIndex++));
            row.appendTo(expertiseRows);
            initSelect2Custom(row.find('[data-expertise-charts]'), form);
            row.find('[data-expertise-name]').trigger('focus');
        });

        expertiseRows.on('click', '[data-remove-expertise]', function () {
            const row = $(this).closest('[data-expertise-row]');
            const id = row.find('[data-expertise-id]').val();
            if (id) {
                $('<input>', { type: 'hidden', name: 'removed_expertise_ids[]', value: id }).appendTo(form);
            }
            row.find('[data-expertise-charts]').select2('destroy');
            row.remove();
            form.find('[data-add-expertise]').trigger('focus');
        });

        nameInput.on('input', function () {
            clearTimeout(timer);
            request?.abort();

            const name = this.value.trim();
            slugInput.attr('placeholder', placeholder).val('');
            if (!name || name === originalName) {
                slugInput.val(name ? originalSlug : '');
                return;
            }

            timer = setTimeout(function () {
                request = $.getJSON(previewUrl, { name }).done(function (response) {
                    slugInput.val(response.slug);
                }).fail(function (_xhr, status) {
                    if (status !== 'abort') {
                        slugInput.attr('placeholder', 'Slug preview unavailable');
                    }
                });
            }, 180);
        });
    })();
</script>
