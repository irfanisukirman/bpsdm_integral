<div class="wis-nav mb-4">
    @php
        $tabs = ['home'=>['bx-home','Beranda'],'repository'=>['bx-library','Repository'],'feed'=>['bx-conversation','Feed'],'mine'=>['bx-folder','Pengetahuan Saya'],'saved'=>['bx-bookmark','Tersimpan']];
        if (\App\Models\WiscoverseKnowledge::isReviewer(auth()->user())) $tabs['review'] = ['bx-check-shield','Persetujuan'];
        if (auth()->user()->role==='superadmin') { $tabs['manage'] = ['bx-collection','Kelola Pengetahuan']; $tabs['settings'] = ['bx-cog','Pengaturan']; }
    @endphp
    @foreach($tabs as $key=>[$icon,$label])
        <a class="{{ ($tab ?? '')===$key?'active':'' }}" href="{{ route('wiscoverse.index',['tab'=>$key]) }}"><i class="bx {{ $icon }}"></i> {{ $label }}</a>
    @endforeach
</div>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
