@extends('layouts.master')
@section('title', 'Pengaturan Rekap Level 2 Teknis')
@section('content')
<div class="container-xxl container-p-y">
    <a class="small" href="{{ route($training->classroomRoute('manage'), $training) }}"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Kelola Ruang Belajar</a>
    <h4 class="mt-2 mb-1">Pengaturan Rekap Level 2 Teknis</h4>
    <p class="text-muted">{{ $training->nama_pelatihan }}</p>
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <section class="card card-body">
        <form method="POST" action="{{ route('evall2.technical-recap.save', $training) }}">
            @csrf @method('PUT')
            <p class="small text-muted">Total bobot harus 100%. Pretest tampil sebagai pembanding.</p>
            <div class="row g-3">
                @foreach($components as $key => $label)
                    <label class="col-sm-6 col-lg-3">
                        <span class="form-label text-break">{{ $label }} (%)</span>
                        <input class="form-control" type="number" name="weights[{{ $key }}]" min="0" max="100" step="1"
                               value="{{ old('weights.'.$key, $weights[$key] ?? 0) }}" required>
                    </label>
                @endforeach
                <label class="col-sm-6 col-lg-3">
                    <span class="form-label">Standar Kelulusan (0&ndash;100)</span>
                    <input class="form-control" type="number" name="pass_score" min="0" max="100" step="1" required
                           value="{{ old('pass_score', $passScore ?? $training->finalQuiz?->pass_score ?? '') }}">
                </label>
            </div>
            <button class="btn btn-primary mt-3">Simpan Pengaturan</button>
        </form>
    </section>
</div>
@endsection
