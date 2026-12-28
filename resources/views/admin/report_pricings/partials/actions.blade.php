<div class="d-flex justify-content-center gap-2">
    <a href="{{ route('admin.report_pricings.update.index', ['pricing' => $row]) }}"
        data-href="{{ route('admin.report_pricings.update.index', ['pricing' => $row]) }}"
        data-target="#lgRemoteModal"
        class="btn btn-soft-info btn-sm open-remote-modal" title="Edit" aria-label="Edit report pricing">
        <i class="bx bx-pencil font-size-16" aria-hidden="true"></i>
    </a>
    <button type="button" class="btn btn-soft-danger btn-sm delete-report-pricing"
        data-href="{{ route('admin.report_pricings.delete', ['pricing' => $row]) }}"
        data-name="{{ $row->name }}" title="Delete" aria-label="Delete report pricing">
        <i class="bx bx-trash font-size-16" aria-hidden="true"></i>
    </button>
</div>
