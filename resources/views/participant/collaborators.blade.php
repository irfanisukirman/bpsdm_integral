@extends('layouts.master')

@php($title = $space === 'sistapraja' ? 'Sistapraja Kolaborasi' : 'MyTalenta Kolaborasi')
@section('title', $title)

@section('content')
<div class="container-xxl container-p-y">
    <h1 class="h4 fw-bold mb-3">{{ $title }}</h1>
    <div class="row g-3">
        @forelse($organizers as $organizer)
            <div class="col-12 col-sm-6 col-lg-4">
                <a href="{{ route('participant.'.$space.'.collaboration.trainings', $organizer->portal_slug) }}"
                    class="card h-100 border-0 shadow-sm text-decoration-none">
                    <div class="card-body d-flex align-items-center gap-3">
                        <img src="{{ $organizer->logo_url }}" alt="" loading="lazy" width="56" height="56"
                            class="rounded border p-1 flex-shrink-0" style="object-fit: contain">
                        <strong class="text-break">{{ $organizer->name }}</strong>
                        <i class="bx bx-chevron-right ms-auto fs-4" aria-hidden="true"></i>
                    </div>
                </a>
            </div>
        @empty
            <p class="text-muted">Belum ada penyelenggara kolaborasi yang ditampilkan.</p>
        @endforelse
    </div>
    @if($organizers->hasPages())<div class="mt-4">{{ $organizers->links() }}</div>@endif
</div>
@endsection
