@php
    $wisUser = auth()->user();
    $wisTab = $tab ?? '';
    $management = ['mine'=>['bx-folder','Pengetahuan Saya']];
    if (\App\Models\WiscoverseKnowledge::isReviewer($wisUser)) {
        $management['review'] = ['bx-check-shield','Persetujuan Pengetahuan'];
    }
    if ($wisUser->role === 'superadmin') {
        $management['manage'] = ['bx-collection','Kelola Pengetahuan'];
        $management['settings'] = ['bx-category','Pengaturan Kategori'];
    }
    $managementActive = array_key_exists($wisTab,$management);
@endphp
<header class="wis-hero wis-header mb-3">
    <a href="{{ route('wiscoverse.index') }}" class="wis-header-brand" aria-label="Wiscoverse">
        <img src="{{ asset('assets/img/icons/wiscoverse.png') }}?v=928d067c519e" alt="">
        <div><h2>Wiscoverse</h2><p>Berbagi pengetahuan, bertumbuh bersama.</p></div>
    </a>
    <div class="wis-header-actions">
        @unless(request()->routeIs('wiscoverse.create','wiscoverse.edit','wiscoverse.feed.create'))
            <a href="{{ route($wisTab === 'feed' ? 'wiscoverse.feed.create' : 'wiscoverse.create') }}" class="wis-header-create">
                <i class="bx bx-plus" aria-hidden="true"></i><span>{{ $wisTab === 'feed' ? 'Buat Feed' : 'Buat Pengetahuan' }}</span>
            </a>
        @endunless
        <a href="{{ route('wiscoverse.index',['tab'=>'saved']) }}" class="wis-header-icon wis-header-bookmark nav-link {{ $wisTab==='saved' ? 'is-active' : '' }}" title="Koleksi Tersimpan" aria-label="Koleksi Tersimpan" @if($wisTab==='saved') aria-current="page" @endif>
            <i class="bx {{ $wisTab==='saved' ? 'bxs-bookmark' : 'bx-bookmark' }}" aria-hidden="true"></i>
        </a>
        <div class="dropdown">
            <button type="button" class="wis-header-icon wis-header-menu {{ $managementActive ? 'is-active' : '' }}" data-bs-toggle="dropdown" aria-expanded="false" title="Pengelolaan Wiscoverse" aria-label="Pengelolaan Wiscoverse">
                <i class="bx bx-cog" aria-hidden="true"></i><i class="bx bx-chevron-down wis-menu-chevron" aria-hidden="true"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end wis-tools-menu">
                @foreach($management as $key=>[$icon,$label])
                    <li>
                        <a class="dropdown-item {{ $wisTab===$key?'active':'' }}" href="{{ route('wiscoverse.index',['tab'=>$key]) }}" @if($wisTab===$key) aria-current="page" @endif>
                            <i class="bx {{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span>
                            @if($wisTab===$key)<i class="bx bx-check ms-auto" aria-hidden="true"></i>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</header>