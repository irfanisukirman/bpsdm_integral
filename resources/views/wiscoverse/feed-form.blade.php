<form action="{{ route('wiscoverse.feed.store') }}" method="post" enctype="multipart/form-data" class="card card-body mb-4 wis-feed-form" id="wis-feed-form">
    @csrf
    <h5 class="mb-3">Buat Feed</h5>
    <div class="mb-3">
        <label for="wis-feed-title" class="form-label">Judul <span class="text-danger">*</span></label>
        <input id="wis-feed-title" name="title" class="form-control" placeholder="Masukkan judul pengetahuan" maxlength="255" value="{{ old('title') }}" required>
    </div>
    @include('wiscoverse.rich-editor',['editorField'=>'body','editorLabel'=>'Deskripsi'])
    <div class="wis-responsibility mt-4">
        <div class="form-check mb-0">
            <input type="checkbox" class="form-check-input" id="wis-responsibility" name="responsibility" value="1" @checked(old('responsibility')) required>
            <label class="form-check-label" for="wis-responsibility">Saya bertanggung jawab terhadap tulisan yang saya buat. <span class="text-danger">*</span></label>
        </div>
    </div>
    <div class="d-flex justify-content-end mt-3">
        <button type="submit" class="btn btn-success px-4"><i class="bx bx-send me-1" aria-hidden="true"></i> Terbitkan</button>
    </div>
</form>
