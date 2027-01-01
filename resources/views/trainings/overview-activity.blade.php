<div class="overview-activity d-flex align-items-center gap-3 px-3 py-2">
    @include('learning.activity-icon', ['iconActivity' => $activity, 'iconClass' => 'overview-icon'])
    <div class="flex-grow-1 text-break">
        <div class="fw-semibold">{{ $activity->title }}</div>
        <small class="text-muted">{{ \App\Models\LearningActivity::TYPES[$activity->type] ?? 'Aktivitas' }}</small>
    </div>
</div>
