@php
    $items = [
        ['key' => 'total_training', 'label' => 'Total Pelatihan', 'icon' => 'bx-collection', 'suffix' => ''],
        ['key' => 'active_training', 'label' => 'Pelatihan Aktif Hari Ini', 'icon' => 'bx-play-circle', 'suffix' => ''],
        ['key' => 'unique_alumni', 'label' => 'Alumni Unik', 'icon' => 'bx-user-check', 'suffix' => ''],
        ['key' => 'total_participations', 'label' => 'Total Keikutsertaan', 'icon' => 'bx-group', 'suffix' => ''],
        ['key' => 'satisfaction_rate', 'label' => 'Indeks Kepuasan L1', 'icon' => 'bx-smile', 'suffix' => '%'],
        ['key' => 'level2_score', 'label' => 'Rerata Hasil Belajar L2', 'icon' => 'bx-book-open', 'suffix' => '/100'],
        ['key' => 'level3_score', 'label' => 'Skor Perubahan Perilaku L3', 'icon' => 'bx-user-voice', 'suffix' => '/100'],
        ['key' => 'impact_score', 'label' => 'Skor Dampak L4', 'icon' => 'bx-trending-up', 'suffix' => '/100'],
    ];
@endphp
<div class="text-center mb-4">
    <h2 class="text-white fw-bold mb-2">Capaian dalam Angka</h2>
    <p class="text-white opacity-75 mb-0">Ringkasan pelatihan, partisipasi, dan hasil evaluasi Level 1 hingga Level 4.</p>
</div>
<div class="row g-3 text-center">
    @foreach($items as $item)
        <div class="col-6 col-lg-3">
            <div class="welcome-stat h-100 rounded-4 p-3 p-lg-4">
                <div class="icon-box-white mx-auto mb-3"><i class="bx {{ $item['icon'] }}" aria-hidden="true"></i></div>
                <h2 class="text-white fw-bold mb-1">
                    @php($value = $stats[$item['key']] ?? null)
                    {{ $value === null ? '-' : number_format($value, floor($value) === (float) $value ? 0 : 1, ',', '.') }}
                    @if($value !== null && $item['suffix'])<small class="fs-5">{{ $item['suffix'] }}</small>@endif
                </h2>
                <p class="text-white small fw-semibold mb-0">{{ $item['label'] }}</p>
            </div>
        </div>
    @endforeach
</div>
