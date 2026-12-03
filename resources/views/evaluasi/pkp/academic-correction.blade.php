@extends('layouts.master')
@section('title', 'Koreksi Akademik PKP')
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route('trainings.execution-notes.index', [$training, 'tab' => 'penilaian-pkp']) }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Catatan dan Penilaian</a>
    <h4 class="mt-2 mb-1">Koreksi Akademik</h4>
    <p class="text-muted">{{ $participant->name }} &middot; {{ $training->nama_pelatihan }}</p>
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form class="card card-body" style="max-width: 40rem" method="POST" action="{{ route('evall2.pkp.academic.correction.save', [$training, $participant]) }}">
        @csrf @method('PUT')
        <fieldset @disabled(!empty($training->pkp_level2['meeting']))>
            <label class="mb-3 d-block"><span class="form-label">Komponen</span>
                <select name="component" class="form-select" required>
                    <option value="">Pilih komponen</option>
                    @foreach($fields as $key => [$label])
                        <option value="{{ $key }}" @selected(old('component') === $key)>{{ $label }} &middot; {{ $scores[$key] ?? 'Belum ada nilai' }}{{ isset($overrides[$key]) ? ' (Koreksi)' : '' }}</option>
                    @endforeach
                </select>
            </label>
            <label class="mb-3 d-block"><span class="form-label">Skor Koreksi (0&ndash;100)</span>
                <input type="number" class="form-control" name="score" min="0" max="100" step="0.01" value="{{ old('score') }}">
                <small class="form-text">Kosongkan untuk kembali memakai nilai dari Ruang Belajar.</small>
            </label>
            <label class="mb-3 d-block"><span class="form-label">Alasan Koreksi</span>
                <textarea class="form-control" name="reason" rows="2" maxlength="1000" required>{{ old('reason') }}</textarea>
            </label>
            <button class="btn btn-primary">Simpan Koreksi</button>
        </fieldset>
    </form>
</div>
@endsection
