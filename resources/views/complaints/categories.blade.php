@extends('layouts.master')

@section('title', 'Kategori Pengaduan')

@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0">Kategori Pengaduan</h1>
    <a href="{{ route('complaints.inbox') }}" class="btn btn-outline-secondary">
        <i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kembali ke Kotak Masuk
    </a>
</div>

@include('complaints.feedback')

<div class="card mb-3">
    <div class="card-body">
        <form method="POST" action="{{ route('complaints.categories.store') }}" class="d-flex flex-wrap align-items-end gap-2">
            @csrf
            <div class="flex-grow-1">
                <label for="new-category-name" class="form-label">Nama kategori baru</label>
                <input id="new-category-name" name="new_name" value="{{ old('new_name') }}" class="form-control" maxlength="100" required>
            </div>
            <button type="submit" class="btn btn-primary"><i class="bx bx-plus me-1" aria-hidden="true"></i>Tambah Kategori</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h2 class="h6 mb-1">Kategori Aktif</h2>
        <p class="text-muted small mb-0">Kategori ini tersedia di formulir Ajukan Pengaduan pada widget Bantuan Integral.</p>
    </div>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th scope="col">Nama Kategori</th><th scope="col">Aksi</th></tr></thead>
            <tbody>
                @forelse($categories as $category)
                    <tr>
                        <td>
                            <form id="category-{{ $category->id }}" method="POST" action="{{ route('complaints.categories.update', $category) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="editing_id" value="{{ $category->id }}">
                                <input name="name" value="{{ (int) old('editing_id') === $category->id ? old('name') : $category->name }}"
                                    aria-label="Nama kategori {{ $category->name }}" class="form-control" maxlength="100" required>
                            </form>
                        </td>
                        <td>
                            <div class="d-flex gap-2">
                                <button type="submit" form="category-{{ $category->id }}" class="btn btn-sm btn-outline-primary">Simpan</button>
                                <form method="POST" action="{{ route('complaints.categories.destroy', $category) }}"
                                    onsubmit="return confirm('Hapus kategori dari pilihan pengaduan baru? Riwayat tiket tetap tersimpan.')">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger" type="submit">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="2" class="text-center text-muted py-4">Belum ada kategori aktif.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
