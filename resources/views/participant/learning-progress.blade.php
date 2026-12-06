<div>
    <div class="d-flex justify-content-between gap-2 small mb-1">
        <span class="text-muted">Progres belajar</span>
        <strong class="text-success">{{ $percent }}%</strong>
    </div>
    <div class="progress" style="height: .45rem" role="progressbar" aria-label="Progres belajar"
        aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
        <div class="progress-bar bg-success" style="width: {{ $percent }}%"></div>
    </div>
</div>
