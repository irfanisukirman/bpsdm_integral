@php($participantTrainingSpace = Auth::user()->publicTrainingSpace())
@if($participantTrainingSpace || !$trainingAdminMenu)
    <li class="menu-header small text-uppercase"><span class="menu-header-text text-wrap">Pelatihan dan Manajemen Pengetahuan</span></li>
@endif
@if($participantTrainingSpace)
    <li class="menu-item {{ request()->routeIs('participant.'.$participantTrainingSpace) || (request()->routeIs('public.training.overview') && request('from') === 'participant') ? 'active' : '' }}">
        <a href="{{ route('participant.'.$participantTrainingSpace) }}" class="menu-link">
            <img class="menu-icon flex-shrink-0" src="{{ asset('assets/img/icons/'.$participantTrainingSpace.'.png') }}" alt="" width="22" height="22" style="object-fit: contain;">
            <div>{{ $participantTrainingSpace === 'sistapraja' ? 'Sistapraja' : 'MyTalenta Jabar' }}</div>
        </a>
    </li>
@endif
@unless($trainingAdminMenu)
    @include('wiscoverse.menu')
@endunless
@if($participantTrainingSpace)
    <li class="menu-item {{ request()->routeIs('participant.'.$participantTrainingSpace.'.collaboration*') || (request()->routeIs('public.training.overview') && request('from') === 'collaboration') ? 'active' : '' }}">
        <a href="{{ route('participant.'.$participantTrainingSpace.'.collaboration') }}" class="menu-link">
            <i class="menu-icon bx bx-buildings" aria-hidden="true"></i>
            <div>{{ $participantTrainingSpace === 'sistapraja' ? 'Sistapraja Kolaborasi' : 'MyTalenta Kolaborasi' }}</div>
        </a>
    </li>
@endif

