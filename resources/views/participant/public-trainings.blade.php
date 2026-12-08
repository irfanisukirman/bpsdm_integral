@extends('layouts.master')

@php
    $platform = $space === 'sistapraja' ? 'Sistapraja' : 'MyTalenta Jabar';
    $catalogRoute = 'participant.'.$space.($organizer ? '.collaboration.trainings' : '');
    $catalogParams = $organizer ? ['organizerSlug' => $organizer->portal_slug] : [];
@endphp
@section('title', $platform)

@push('css')
    <link rel="stylesheet" href="{{ asset('assets/css/integral-public-training.css') }}">
@endpush

@section('content')
<div class="container-xxl container-p-y">
    @if($organizer)
        <a href="{{ route('participant.'.$space.'.collaboration') }}" class="small d-inline-block mb-3">Kembali ke Daftar Kolaborasi</a>
        <p class="text-muted mb-1">{{ $platform }} Kolaborasi</p>
    @else
        <p class="text-muted mb-1">Pelatihan Umum</p>
    @endif
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-4">
        <h1 class="h4 fw-bold mb-0">{{ $organizer?->name ?? $platform }}</h1>
        <span class="text-muted">{{ number_format($publicTrainings->total(), 0, ',', '.') }} pelatihan</span>
    </div>
    <nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Jenis pembelajaran">
        @foreach(['' => 'Semua', ...\App\Models\Training::PROGRAM_SPACE_METHODS] as $key => $label)
            <a href="{{ route($catalogRoute, $catalogParams + ($key !== '' ? ['program' => $key] : [])) }}"
                class="btn btn-sm {{ ($method ?? '') === $key ? 'btn-success' : 'btn-outline-success' }}"
                @if(($method ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @include('partials.public-training-cards', ['showEnrollment' => true, 'showOrganizer' => true])
</div>
@endsection
