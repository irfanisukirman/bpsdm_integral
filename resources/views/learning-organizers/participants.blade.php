@extends('layouts.master')

@section('title', 'Kelola User')

@section('content')
<div class="container-xxl container-p-y">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h1 class="h4 fw-bold mb-1">Kelola User</h1>
            <p class="text-muted mb-0">{{ $organizer->name }}</p>
        </div>
        @if($organizer->directoryScopeName())
            <span class="badge bg-label-success">{{ $organizer->directoryScopeName() }}</span>
        @endif
    </div>
    @include('users.navigation', ['recapActive' => false, 'usersIndexRoute' => 'organizer.participants'])
    @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
    @if(!$organizer->directoryScope())
        <div class="alert alert-info" role="status">
            Lingkup peserta belum ditetapkan. Superadmin dapat memilih perangkat daerah atau kabupaten/kota di Kelola Penyelenggara.
        </div>
    @else
        <section class="card border-0 shadow-sm">
            <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div>
                    <h2 class="h6 fw-bold mb-1">Daftar Peserta ASN</h2>
                    <span class="small text-muted">{{ number_format($participants->total(), 0, ',', '.') }} peserta</span>
                </div>
                <form method="GET" action="{{ route('organizer.participants') }}" class="d-flex gap-2">
                    <input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="Cari nama, NIP, atau instansi" aria-label="Cari nama, NIP, atau instansi">
                    <button class="btn btn-outline-primary">Cari</button>
                    @if($search !== '')<a href="{{ route('organizer.participants') }}" class="btn btn-outline-secondary">Reset</a>@endif
                </form>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th scope="col">Nama Peserta</th><th scope="col">NIP</th><th scope="col">Instansi</th><th scope="col">Status Kepegawaian</th><th scope="col">Aksi</th></tr></thead>
                    <tbody>
                        @forelse($participants as $participant)
                            <tr>
                                <th scope="row">{{ $participant->name }}</th>
                                <td>{{ $participant->nip ?: '-' }}</td>
                                <td>{{ $participant->instansi ?: '-' }}</td>
                                <td>{{ $participant->employmentStatus?->name ?? ($participant->status_kepegawaian ?: '-') }}</td>
                                <td>
                                    @if($participant->primaryRole() === 'participant')
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal"
                                            data-bs-target="#editParticipant{{ $participant->id }}">Edit</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">Belum ada peserta yang cocok dalam lingkup ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($participants->hasPages())<div class="card-footer">{{ $participants->links() }}</div>@endif
        </section>
    @endif
    @foreach($participants as $participant)
        @if($participant->primaryRole() === 'participant')
            @include('learning-organizers.edit-participant', ['user' => $participant])
        @endif
    @endforeach
</div>
@endsection

@if($errors->participantEdit->any())
    @push('js')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const dialog = document.getElementById(@json('editParticipant'.(int) old('editing_participant')));
                if (dialog) bootstrap.Modal.getOrCreateInstance(dialog).show();
            });
        </script>
    @endpush
@endif
