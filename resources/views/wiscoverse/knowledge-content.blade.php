<div class="wis-comment mb-4"><h6>Rangkuman</h6><div class="wis-article-content">{!! $knowledge->summaryMarkup(request()->routeIs('public.wiscoverse.*')) !!}</div></div>
            @if(!empty($contents['text']))<h5>Tulisan</h5><div class="wis-text mb-4">{{ $contents['text'] }}</div>@endif
            @if(!empty($contents['video']))<h5>Video</h5>@if($embed = $knowledge->youtubeEmbedUrl())<div class="ratio ratio-16x9 mb-3"><iframe src="{{ $embed }}" title="Video pengetahuan" loading="lazy" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe></div>@else<a class="btn btn-outline-success align-self-start mb-4" href="{{ $contents['video'] }}" target="_blank" rel="noopener noreferrer"><i class="bx bx-play-circle"></i> Buka video</a>@endif @endif
            @if(!empty($contents['article']))<h5>Artikel</h5><a class="text-break mb-4" href="{{ $contents['article'] }}" target="_blank" rel="noopener noreferrer">{{ $contents['article'] }}</a>@endif
            @if(!empty($contents['pp_number']))<h5>Peraturan Pemerintah</h5><div class="border rounded p-3 mb-4"><strong>PP Nomor {{ $contents['pp_number'] }} Tahun {{ $contents['pp_year'] }}</strong><p>{{ $contents['pp_subject'] }}</p>@if(!empty($contents['pp_reference']))<div>Referensi: {{ $contents['pp_reference'] }}</div>@endif @if(!empty($contents['pp_derivative']))<div>Turunan: {{ $contents['pp_derivative'] }}</div>@endif</div>@endif
            @foreach($contents['materials'] ?? [] as $material)<div class="border rounded p-3 mb-3"><h6>{{ $material['title'] }}</h6><small class="text-muted">{{ $material['training'] }}</small><div class="wis-text">{{ $material['text'] }}</div>@if(!empty($material['url']) && in_array(parse_url($material['url'], PHP_URL_SCHEME),['http','https']))<a href="{{ $material['url'] }}" target="_blank" rel="noopener noreferrer">Buka materi</a>@endif</div>@endforeach
@if(!empty($contents['files']))
    <h5>Dokumen dan lampiran</h5>
    @foreach($contents['files'] as $index=>$file)
        @php
            $extension = strtolower(pathinfo($file['path'],PATHINFO_EXTENSION));
            $previewUrl = route($previewRoute ?? 'wiscoverse.preview',[$knowledge,$index]);
            $downloadUrl = route($downloadRoute ?? 'wiscoverse.download',[$knowledge,$index]);
            $fileType = ['documents'=>'Dokumen','video_file'=>'Video','innovation'=>'File Inovasi','innovation_proof'=>'Bukti Inovasi','material'=>'Materi Pelatihan'][$file['kind']] ?? 'Lampiran';
        @endphp
        <div class="wis-attachment-reader mb-4">
            <a class="wis-file mb-2" href="{{ $downloadUrl }}" title="Unduh {{ $file['name'] }}">
                <i class="bx {{ $extension === 'pdf' ? 'bxs-file-pdf' : 'bx-file' }} fs-3" aria-hidden="true"></i>
                <div class="flex-grow-1 text-break">{{ $file['name'] }}<small class="d-block text-muted">{{ $fileType }}</small></div>
                <i class="bx bx-download fs-4" aria-hidden="true"></i>
            </a>
            @if($extension === 'pdf')
                <iframe class="wis-pdf-reader" src="{{ $previewUrl }}#view=FitH" title="Dokumen {{ $file['name'] }}"></iframe>
            @elseif(in_array($extension,['jpg','jpeg','png','webp'],true))
                <img src="{{ $previewUrl }}" class="wis-feed-img mb-2" alt="{{ $file['name'] }}" loading="lazy">
            @elseif(in_array($extension,['mp4','webm'],true))
                <video controls preload="metadata" class="w-100 rounded mb-2" src="{{ $previewUrl }}"></video>
            @endif
        </div>
    @endforeach
@endif
