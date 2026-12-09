<div class="d-flex align-items-start gap-2 border rounded p-2" data-expertise-row>
    <div class="flex-grow-1">
        @if ($expertise)
            <input type="hidden" name="expertises[{{ $index }}][id]" value="{{ $expertise->id }}" data-expertise-id>
        @endif
        <input type="hidden" name="expertises[{{ $index }}][charts_present]" value="1">
        <div class="row g-2">
            <div class="col-md-5">
                <label for="ai-astrologer-expertise-{{ $index }}" class="form-label">Expertise Name</label>
                <input id="ai-astrologer-expertise-{{ $index }}" name="expertises[{{ $index }}][name]" type="text"
                    class="form-control" value="{{ $expertise?->name }}" placeholder="Enter or choose an expertise name"
                    list="ai-astrologer-expertise-names" maxlength="255" data-expertise-name
                    @if ($expertise) required @endif>
            </div>
            <div class="col-md-7">
                <label for="ai-astrologer-expertise-charts-{{ $index }}" class="form-label">Relevant Charts</label>
                <select id="ai-astrologer-expertise-charts-{{ $index }}" name="expertises[{{ $index }}][relevant_chart][]"
                    class="form-control" data-placeholder="Select relevant charts" data-expertise-charts multiple>
                    @foreach ($chartOptions as $code => $chart)
                        <option value="{{ $code }}" @selected(in_array($code, (array) $expertise?->relevant_chart, true))>
                            {{ $chart['name'] }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>
    <button type="button" class="btn btn-soft-danger mt-4" aria-label="Remove expertise"
        title="{{ $expertise ? 'Remove expertise on save' : 'Remove unsaved expertise' }}" data-remove-expertise>
        <i class="bx bx-trash" aria-hidden="true"></i>
    </button>
</div>
