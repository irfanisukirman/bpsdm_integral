@extends('layouts.public-catalog')
@section('title', 'Wiscoverse')

@push('css')
    <link rel="stylesheet" href="{{ asset('assets/css/wiscoverse.css') }}">
@endpush

@section('content')
<div class="wis-library">
    <div class="public-catalog-hero wis-library-hero">
        <img src="{{ asset('assets/img/icons/wiscoverse.png') }}" width="190" height="190" alt="">
        <h1>Wiscoverse</h1>
        <p>Pengetahuan untuk ASN dan masyarakat</p>
    </div>
    @include('wiscoverse.public-catalog', ['standalone' => true])
</div>
@endsection
