@if($locked)
    <i class="bx bxs-lock text-muted" role="img" aria-label="Terkunci" title="Terkunci"></i>
@elseif($activity->completionMode() !== 'none')
    @php($checked = $activity->isChecked($entry, $certificate ?? null))
    @php($automatic = $activity->completionMode() === 'auto')
    @php($label = ($checked ? 'Selesai' : 'Belum selesai') . ($automatic ? ' (otomatis)' : ' (manual)'))
    <span @class(['learning-check', 'learning-check-auto' => $automatic, 'text-success' => $checked, 'text-muted' => !$checked])
          role="img" aria-label="{{ $label }}" title="{{ $label }}">
        @if($checked)<i class="bx bx-check" aria-hidden="true"></i>@endif
    </span>
@endif
