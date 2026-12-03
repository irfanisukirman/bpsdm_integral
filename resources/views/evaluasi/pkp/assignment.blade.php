@extends('layouts.master')
@section('title', 'Coach dan NDH PKP')
@section('content')
<div class="container-xxl container-p-y">
    <a href="{{ route('trainings.execution-notes.index', [$training, 'tab' => 'penilaian-pkp']) }}" class="small"><i class="bx bx-arrow-back me-1" aria-hidden="true"></i>Catatan dan Penilaian</a>
    <h4 class="mt-2 mb-1">Coach dan NDH</h4>
    <p class="text-muted">{{ $participant->name }} &middot; {{ $training->nama_pelatihan }}</p>
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    <form class="card card-body" style="max-width: 38rem" method="POST" action="{{ route('evall2.pkp.assignment.save', [$training, $participant]) }}">
        @csrf @method('PUT')
        <label class="mb-3 d-block"><span class="form-label">NDH</span>
            <input class="form-control" name="ndh" maxlength="30" value="{{ old('ndh', $assessment?->ndh) }}">
        </label>
        <label class="mb-3 d-block"><span class="form-label">Coach</span>
            <select name="coach_user_id" class="form-select">
                <option value="">Belum ditetapkan</option>
                @foreach($coaches as $coach)
                    <option value="{{ $coach->id }}" @selected((string) old('coach_user_id', $assessment?->coach_user_id) === (string) $coach->id)>{{ $coach->name }}</option>
                @endforeach
            </select>
        </label>
        <div><button class="btn btn-primary">Simpan</button></div>
    </form>
</div>
@endsection
