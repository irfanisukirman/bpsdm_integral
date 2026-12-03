@extends('layouts.master')
@section('title', 'Penilaian Level 2 PKP')
@section('content')
@php
    $returnUrl = $asCoach ? route('pengajar.pkp.index') : route('trainings.execution-notes.index', [$training, 'tab' => 'penilaian-pkp']);
    $submitted = in_array($section, $assessment?->submitted_sections ?? [], true);
    $locked = !empty($training->pkp_level2['meeting']);
@endphp
<div class="container-xxl container-p-y">
    <a href="{{ $returnUrl }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>{{ $asCoach ? 'Penilaian Coach PKP' : 'Catatan dan Penilaian' }}</a>
    <h4 class="mt-2 mb-1">{{ $definition['label'] }}</h4>
    <p class="text-muted">{{ $participant->name }} &middot; {{ $training->nama_pelatihan }}</p>
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    @if($locked)<div class="alert alert-info">Hasil rapat sudah ditetapkan.</div>@endif
    <form class="card card-body" method="POST" action="{{ route($asCoach ? 'pengajar.pkp.scores.save' : 'evall2.pkp.scores.save', [$training, $participant, $section]) }}">
        @csrf @method('PUT')
        <fieldset @disabled($locked)>
            <div class="row g-3">
                @foreach($definition['fields'] as $key => [$label, $weight])
                    <label class="col-md-6">
                        <span class="form-label">{{ $label }} ({{ $weight }}%)</span>
                        <input class="form-control" type="number" name="scores[{{ $key }}]" min="0" max="100" step="0.01"
                               placeholder="0 - 100" value="{{ old('scores.'.$key, $assessment?->scores[$key] ?? '') }}">
                    </label>
                @endforeach
                @if($section === 'behavior')
                    <label class="col-md-6"><span class="form-label">Rank Sosiometri</span>
                        <input class="form-control" type="number" name="sociometry_rank" min="0.000001" max="999999" step="0.000001" value="{{ old('sociometry_rank', $assessment?->sociometry_rank) }}">
                        <small class="form-text">Peringkat lebih kecil didahulukan jika nilai akhir sama.</small>
                    </label>
                @endif
                @if($submitted)
                    <label class="col-12"><span class="form-label">Alasan Koreksi</span>
                        <textarea class="form-control" name="reason" rows="2" maxlength="1000">{{ old('reason') }}</textarea>
                    </label>
                @endif
            </div>
            <div class="d-flex flex-wrap gap-2 mt-4">
                <button class="btn btn-outline-primary" name="intent" value="draft">Simpan Draf</button>
                <button class="btn btn-primary" name="intent" value="submit">Kirim Penilaian</button>
            </div>
        </fieldset>
    </form>
</div>
@endsection
