<a class="btn btn-sm btn-outline-primary" href="{{ route($training->classroomRoute('edit'), [$training, $item]) }}">Edit</a>
@php($deleteMessage = $item->type === 'section'
    ? 'Hapus bagian ini?'
    : 'Hapus aktivitas ini secara permanen? Semua ceklis, jawaban, berkas kiriman, dan nilai peserta pada aktivitas ini juga akan terhapus.')
<form method="POST" action="{{ route($training->classroomRoute('delete'), [$training, $item]) }}" onsubmit="return confirm('{{ $deleteMessage }}')">
    @csrf @method('DELETE')
    <button class="btn btn-sm btn-outline-danger" aria-label="Hapus {{ $item->title }}">Hapus</button>
</form>
