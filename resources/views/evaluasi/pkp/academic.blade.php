@extends('layouts.master')
@section('title', 'Pemetaan Akademik PKP')
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route('evall2.pkp.index', $training) }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Rekap Level 2 PKP</a>
    <h4 class="mt-2 mb-1">Pemetaan Akademik</h4>
    <p class="text-muted">{{ $training->nama_pelatihan }} &middot; Akademik 15%</p>
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form class="card card-body" method="POST" action="{{ route('evall2.pkp.academic.save', $training) }}">
        @csrf @method('PUT')
        <p class="small text-muted">Pilih aktivitas untuk setiap komponen. Nilai diambil dari kuis atau penugasan yang dipilih.</p>
        @foreach($fields as $key => [$label, $weight, $type])
            <label class="mb-3 d-block">
                <span class="form-label">{{ $label }} ({{ $weight }}%)</span>
                <select class="form-select" name="mapping[{{ $key }}]">
                    <option value="">Belum dipetakan</option>
                    @foreach($activities->where('type', $type) as $activity)
                        <option value="{{ $activity->id }}" @selected((string) old('mapping.'.$key, $mapping[$key] ?? '') === (string) $activity->id)>{{ $activity->title }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-primary">Simpan Pemetaan</button>
            <a class="btn btn-outline-primary" href="{{ route($training->classroomRoute('manage'), $training) }}">Kelola Ruang Belajar</a>
        </div>
    </form>
</div>
@endsection
