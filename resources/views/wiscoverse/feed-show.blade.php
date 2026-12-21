@extends('layouts.master')
@section('title',$post->title ?: 'Pengetahuan Wiscoverse')
@push('css')
<link rel="stylesheet" href="{{ asset('assets/css/wiscoverse.css') }}">
@endpush
@section('content')
<div class="container-xxl flex-grow-1 wiscoverse">
    <div class="wis-reader">
        <a href="{{ route('wiscoverse.index', ['q'=>request('q') ?: null,'page'=>request('page',1)]) }}" class="btn btn-outline-success mb-3"><i class="bx bx-arrow-back me-1"></i>Kembali ke Beranda</a>
        @include('wiscoverse.feed-card', ['detail'=>true])
    </div>
</div>
@endsection