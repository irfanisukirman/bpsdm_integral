<div class="modal fade" id="chooseSigner" tabindex="-1" aria-labelledby="chooseSignerTitle">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 id="chooseSignerTitle" class="modal-title">Tambah Penandatangan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <h6>Dari Daftar User</h6>
                <form id="searchSignerUser" data-url="{{ route('electronic-signatures.accounts.candidates') }}">
                    <label class="form-label" for="signerUserSearch">Cari nama atau NIK</label>
                    <div class="input-group">
                        <input id="signerUserSearch" type="search" class="form-control" minlength="2" maxlength="100" required>
                        <button class="btn btn-outline-primary">Cari</button>
                    </div>
                </form>
                <form method="POST" action="{{ route('electronic-signatures.accounts.attach') }}" class="mt-3">
                    @csrf
                    <label class="form-label" for="signerUserId">Pilih pengguna</label>
                    <select id="signerUserId" name="user_id" class="form-select" required disabled>
                        <option value="">Pilih pengguna</option>
                    </select>
                    <div id="signerSearchStatus" class="form-text" role="status">Hanya akun dengan NIK yang dapat dipilih.</div>
                    <div class="d-flex justify-content-end mt-3">
                        <button id="assignSigner" class="btn btn-primary" disabled>Tambahkan Peran</button>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#addSigner">Buat Akun Baru</button>
            </div>
        </div>
    </div>
</div>
<script>
(() => {
    const form = document.getElementById('searchSignerUser');
    const search = document.getElementById('signerUserSearch');
    const select = document.getElementById('signerUserId');
    const assign = document.getElementById('assignSigner');
    const status = document.getElementById('signerSearchStatus');
    let activeSearch;

    form.addEventListener('submit', async event => {
        event.preventDefault();
        activeSearch?.abort();
        select.replaceChildren(new Option('Pilih pengguna', ''));
        select.disabled = true;
        assign.disabled = true;

        const term = search.value.trim();
        if (term.length < 2) {
            status.textContent = 'Masukkan minimal dua karakter.';
            return;
        }

        const controller = new AbortController();
        activeSearch = controller;
        status.textContent = 'Mencari pengguna...';
        const url = new URL(form.dataset.url, window.location.href);
        url.searchParams.set('q', term);

        try {
            const response = await fetch(url, {signal: controller.signal, headers: {Accept: 'application/json'}});
            if (!response.ok) throw new Error('Gagal mencari pengguna');
            const users = await response.json();
            if (controller.signal.aborted) return;

            for (const user of users) {
                select.add(new Option(user.name + ' - ' + user.nik, user.id));
            }
            select.disabled = users.length === 0;
            status.textContent = users.length ? 'Pilih akun yang akan diberi peran Penandatangan.' : 'Pengguna yang cocok belum ditemukan.';
        } catch (error) {
            if (!controller.signal.aborted) status.textContent = 'Pencarian gagal. Silakan coba lagi.';
        }
    });

    select.addEventListener('change', () => { assign.disabled = !select.value; });
})();
</script>
