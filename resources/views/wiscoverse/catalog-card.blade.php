<a class="wis-catalog-card" href="{{ $link }}">
                <div class="wis-catalog-cover wis-cover-{{ $presentation['tone'] }}">
                    <div class="wis-cover-fallback" aria-hidden="true">
                        <i class="bx {{ $presentation['icon'] }}"></i><span>{{ $presentation['type'] }}</span>
                    </div>
                    @if($presentation['thumbnail'])
                        <img src="{{ $presentation['thumbnail'] }}" alt="" loading="lazy" onerror="this.hidden=true">
                    @endif
                    <span class="wis-catalog-type"><i class="bx {{ $presentation['icon'] }}"></i>{{ $presentation['type'] }}</span>
                    @if($category)<span class="wis-catalog-category">{{ $category }}</span>@endif
                </div>
                <div class="wis-catalog-body">
                    <h5>{{ $title }}</h5>
                    <p>{{ $summary }}</p>
                    <div class="wis-catalog-meta">
                        <span title="Jumlah dibaca"><i class="bx bx-show"></i>{{ number_format($entry->view_count, 0, ',', '.') }}</span>
                        <span title="{{ $isKnowledge?'Disimpan':'Disukai' }}"><i class="bx {{ $isKnowledge?'bx-bookmark':'bx-like' }}"></i>{{ number_format($isKnowledge ? $entry->favorites_count : $entry->likes_count, 0, ',', '.') }}</span>
                        <span class="wis-catalog-author" title="{{ $author?->instansi ?: $author?->name }}">{{ $author?->instansi ?: $author?->name }}</span>
                    </div>
                </div>
            </a>