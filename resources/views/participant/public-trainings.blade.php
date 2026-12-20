@extends('layouts.master')

@php
    $platform = $space === 'sistapraja' ? 'Sistapraja' : 'MyTalenta Jabar';
    $catalogRoute = 'participant.'.$space.($organizer ? '.collaboration.trainings' : '');
    $catalogParams = $organizer ? ['organizerSlug' => $organizer->portal_slug] : [];
@endphp
@section('title', $platform)

@push('css')
    <link rel="stylesheet" href="{{ asset('assets/css/integral-public-training.css') }}?v=20261220-registration-period">
@endpush

@section('content')
<div class="container-xxl container-p-y participant-catalog">
    @if($organizer)
        <a href="{{ route('participant.'.$space.'.collaboration') }}" class="small d-inline-block mb-3">Kembali ke Daftar Kolaborasi</a>
        <p class="text-muted mb-1">{{ $platform }} Kolaborasi</p>
    @else
        <p class="text-muted mb-1">Pelatihan Umum</p>
    @endif
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-4">
        <div>
            <h1 class="h4 fw-bold mb-1">{{ $organizer?->name ?? $platform }}</h1>
            <span class="text-muted small">{{ number_format($publicTrainings->total(), 0, ',', '.') }} pelatihan</span>
        </div>
        <form method="GET" action="{{ route($catalogRoute, $catalogParams) }}" role="search" class="participant-catalog-search">
            @if($method)<input type="hidden" name="program" value="{{ $method }}">@endif
            <label class="visually-hidden" for="participant-catalog-search">Cari pelatihan</label>
            <div class="input-group">
                <span class="input-group-text"><i class="bx bx-search" aria-hidden="true"></i></span>
                <input class="form-control" id="participant-catalog-search" type="search" name="q" maxlength="120" value="{{ $search }}" placeholder="Cari pelatihan atau penyelenggara">
                @if($search !== '')<a class="btn btn-outline-secondary" href="{{ route($catalogRoute, $catalogParams + array_filter(['program' => $method])) }}" aria-label="Hapus pencarian"><i class="bx bx-x" aria-hidden="true"></i></a>@endif
                <button type="submit" class="btn btn-primary">Cari</button>
            </div>
        </form>
    </div>
    <nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Jenis pembelajaran">
        @foreach(['' => 'Semua', ...($organizer ? [] : ['pelatihan' => 'Blended Learning']), ...\App\Models\Training::PROGRAM_SPACE_METHODS] as $key => $label)
            <a href="{{ route($catalogRoute, $catalogParams + array_filter(['program' => $key, 'q' => $search], fn ($value) => filled($value))) }}"
                class="btn btn-sm {{ ($method ?? '') === $key ? 'btn-success' : 'btn-outline-success' }}"
                @if(($method ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @include('partials.public-training-cards', ['showEnrollment' => true])
</div>
@endsection
