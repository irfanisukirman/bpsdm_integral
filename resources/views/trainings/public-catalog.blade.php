@extends('layouts.public-catalog')
@section('title', $title)

@push('css')
    <link rel="stylesheet" href="{{ asset('assets/css/integral-public-training.css') }}?v=20261223-overview">
@endpush

@section('content')
<div class="public-training-standalone">
    <div class="public-catalog-hero">
        <img src="{{ asset('assets/img/icons/'.$logo) }}" width="190" height="190" alt="">
        <h1 class="fw-bold">{{ $title }}</h1>
        <p>{{ $description }}</p>
    </div>
    @include('partials.public-training-list')
</div>
@endsection
