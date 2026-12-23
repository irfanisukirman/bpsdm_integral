@include('wiscoverse.hero')
@php
    $currentTab = $tab ?? 'home';
    $feedActive = $currentTab === 'feed';
    $knowledgeCount = \App\Models\WiscoverseKnowledge::publishedFor(auth()->user())->count();
    $feedCount = \App\Models\WiscoversePost::count();
@endphp
<nav class="wis-nav wis-main-tabs mb-4" aria-label="Navigasi Wiscoverse">
    <a class="wis-tab nav-link {{ !$feedActive ? 'active' : '' }}" href="{{ route('wiscoverse.index') }}" @if(!$feedActive) aria-current="page" @endif>
        <i class="bx bx-book-open" aria-hidden="true"></i><span>Pengetahuan</span><span class="wis-tab-count">{{ number_format($knowledgeCount,0,',','.') }}</span>
    </a>
    <a class="wis-tab nav-link {{ $feedActive ? 'active' : '' }}" href="{{ route('wiscoverse.index',['tab'=>'feed']) }}" @if($feedActive) aria-current="page" @endif>
        <i class="bx bx-conversation" aria-hidden="true"></i><span>Feed</span><span class="wis-tab-count">{{ number_format($feedCount,0,',','.') }}</span>
    </a>
</nav>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif