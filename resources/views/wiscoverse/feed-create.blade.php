@extends('layouts.master')
@section('title','Buat Feed')
@push('css')
<link rel="stylesheet" href="{{ asset('assets/css/wiscoverse.css') }}?v=20261223-bookmark">
@endpush
@section('content')
<div class="container-xxl flex-grow-1 wiscoverse">
    @include('wiscoverse.nav')
    <a href="{{ route('wiscoverse.index',['tab'=>'feed']) }}" class="btn btn-outline-success mb-3"><i class="bx bx-arrow-back me-1"></i>Kembali ke Feed</a>
    @include('wiscoverse.feed-form')
</div>
@endsection