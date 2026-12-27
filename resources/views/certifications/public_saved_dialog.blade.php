@if($saved = session('certification_saved'))
    <dialog id="certificationSaved" class="border-0 rounded-3 shadow-lg p-4 text-center"
            style="width:min(420px,calc(100% - 2rem));background:#fff" aria-labelledby="certificationSavedTitle"
            aria-describedby="certificationSavedMessage">
        <i class="bx bx-check-circle text-success fs-1 mb-2" aria-hidden="true"></i>
        <h2 id="certificationSavedTitle" class="h4 fw-bold mb-2">Data sudah tersimpan</h2>
        <p id="certificationSavedMessage" class="text-muted mb-3">{{ $saved['message'] }}</p>
        <div class="d-flex flex-wrap justify-content-center gap-2">
            @if($saved['file_id'])
                <a href="{{ route('documents.file.download', $saved['file_id']) }}" class="btn btn-outline-success">{{ $saved['download_label'] }}</a>
            @endif
            <form method="dialog"><button class="btn btn-success px-4" autofocus>OK</button></form>
        </div>
    </dialog>
    <style>#certificationSaved::backdrop { background:rgba(19,34,28,.5); }</style>
    <noscript><p class="alert alert-success text-center">{{ $saved['message'] }}</p></noscript>
    <script>
        (() => {
            const dialog = document.getElementById('certificationSaved');
            dialog.addEventListener('close', () => document.querySelector('input[name="nip_nik"], input[name="nip"]')?.focus());
            dialog.showModal();
        })();
    </script>
@endif
