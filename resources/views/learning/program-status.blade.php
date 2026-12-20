@if($training->isPublicProgram())
    <span class="badge bg-label-{{ $training->learning_published ? 'success' : 'warning' }}">
        <i class="bx {{ $training->learning_published ? 'bx-check-circle' : 'bx-flag' }} me-1" aria-hidden="true"></i>
        {{ $training->learning_published ? 'Aktif' : 'Nonaktif' }}
    </span>
@endif
