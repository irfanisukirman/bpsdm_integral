@php
    $sections = array_diff_key(config('pkp-level2'), ['academic' => true]);
    $locked = !empty($training->pkp_level2['meeting']);
@endphp
<section class="card shadow-sm">
    <div class="card-header border-bottom d-flex flex-wrap justify-content-between gap-2">
        <div>
            <h5 class="mb-1">Penilaian Peserta PKP</h5>
            <p class="text-muted small mb-0">Atur coach, NDH, dan komponen penilaian setiap peserta.</p>
        </div>
        <a class="btn btn-sm btn-outline-primary align-self-start" href="{{ route('evall2.pkp.index', $training) }}">Buka Rekap Level 2</a>
    </div>
    @if($locked)<div class="alert alert-info m-3 mb-0">Hasil rapat sudah ditetapkan. Buka kembali hasil rapat untuk mengoreksi penilaian.</div>@endif
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light"><tr>
                <th scope="col">Peserta</th><th scope="col">NDH</th><th scope="col">Coach</th><th scope="col">Penilaian Terkirim</th>
                @unless($locked)<th scope="col">Kelola Peserta</th>@endunless
            </tr></thead>
            <tbody>
                @forelse($participants as $participant)
                    @php($assessment = $participant->pkpLevel2Assessment)
                    @php($sent = count(array_intersect(array_keys($sections), $assessment?->submitted_sections ?? [])))
                    <tr>
                        <th scope="row" style="min-width: 11rem">{{ $participant->name }}
                            <small class="text-muted fw-normal d-block">{{ $participant->nip_nik ?? '-' }}</small>
                        </th>
                        <td>{{ $assessment?->ndh ?? '-' }}</td>
                        <td>{{ $assessment?->coach?->name ?? '-' }}</td>
                        <td><span class="badge {{ $sent === count($sections) ? 'bg-label-success' : 'bg-label-secondary' }}">{{ $sent }} / {{ count($sections) }}</span></td>
                        @unless($locked)
                            <td>
                                <details>
                                    <summary class="text-primary text-nowrap">Kelola Peserta</summary>
                                    <div class="d-flex flex-column gap-2 mt-2" style="min-width: 12rem">
                                        <a href="{{ route('evall2.pkp.assignment', [$training, $participant]) }}">Coach dan NDH</a>
                                        <a href="{{ route('evall2.pkp.academic.correction', [$training, $participant]) }}">Koreksi Akademik</a>
                                        @foreach($sections as $section => $definition)
                                            <a href="{{ route('evall2.pkp.scores', [$training, $participant, $section]) }}">{{ $definition['label'] }}</a>
                                        @endforeach
                                    </div>
                                </details>
                            </td>
                        @endunless
                    </tr>
                @empty
                    <tr><td colspan="{{ $locked ? 4 : 5 }}" class="text-center text-muted py-4">Belum ada peserta yang disetujui.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($participants->hasPages())<div class="card-footer">{{ $participants->links() }}</div>@endif
</section>
