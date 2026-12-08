<div class="vstack gap-2">
    @forelse ($expertises as $expertise)
        <div>
            <div class="fw-semibold">{{ $expertise->name }}</div>
            <small class="text-muted">Charts: {{ implode(', ', (array) $expertise->relevant_chart) ?: '—' }}</small>
        </div>
    @empty
        <span class="text-muted">—</span>
    @endforelse
</div>
