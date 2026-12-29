<a href="{{ $cardUrl }}" class="collab-card">
    <div class="collab-card-top">
        <span class="collab-card-type"><i class="bx {{ $organizer->type==='internal'?'bx-building-house':'bx-network-chart' }} me-1" aria-hidden="true"></i>{{ $organizer->type==='internal'?'Internal':'Eksternal' }}</span>
        <img class="collab-card-logo" src="{{ $organizer->logo_url }}" alt="Logo {{ $organizer->name }}" loading="lazy">
    </div>
    <div class="collab-card-body">
        <h3 class="collab-card-title">{{ $organizer->name }}</h3>
        @if(filled($organizer->description))<p class="collab-card-description">{{ $organizer->description }}</p>@endif
        <div class="collab-card-metrics">
            <div class="collab-card-metric"><i class="bx bx-book-open" aria-hidden="true"></i><strong>{{ number_format($trainingCount,0,',','.') }}</strong><small>Pelatihan tersedia</small></div>
        </div>
    </div>
    <div class="collab-card-footer"><span>{{ $cardAction }}</span><i class="bx bx-right-arrow-alt" aria-hidden="true"></i></div>
</a>
