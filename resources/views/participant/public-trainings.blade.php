@extends('layouts.master')

@php $platform = $space === 'sistapraja' ? 'Sistapraja' : 'MyTalenta Jabar'; @endphp
@section('title', $platform)

@push('css')
    <link rel="stylesheet" href="{{ asset('assets/css/integral-public-training.css') }}">
@endpush

@section('content')
<div class="container-xxl container-p-y">
    <p class="text-muted mb-1">Pelatihan Umum</p>
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-4">
        <h1 class="h4 fw-bold mb-0">{{ $platform }}</h1>
        <span class="text-muted">{{ number_format($publicTrainings->total(), 0, ',', '.') }} pelatihan</span>
    </div>
    <nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Jenis pembelajaran">
        @foreach(['' => 'Semua', ...\App\Models\Training::PROGRAM_SPACE_METHODS] as $key => $label)
            <a href="{{ route('participant.'.$space, $key !== '' ? ['program' => $key] : []) }}"
                class="btn btn-sm {{ ($method ?? '') === $key ? 'btn-success' : 'btn-outline-success' }}"
                @if(($method ?? '') === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @include('partials.public-training-cards', ['showEnrollment' => true])
</div>
@endsection
