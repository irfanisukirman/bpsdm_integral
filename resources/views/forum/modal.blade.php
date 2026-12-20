@if($training->forum_enabled)
    <div class="modal fade training-forum-modal" id="learningForumModal" tabindex="-1" aria-labelledby="learningForumTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-fullscreen-sm-down">
            <div class="modal-content rounded-3 overflow-hidden">
                <div class="modal-header forum-modal-heading">
                    <div class="d-flex align-items-center gap-3 min-w-0">
                        <span class="forum-header-icon"><i class="bx bx-conversation" aria-hidden="true"></i></span>
                        <div class="min-w-0">
                            <h5 class="modal-title mb-1" id="learningForumTitle">Forum Pelatihan</h5>
                            <div class="small forum-training-name">{{ $training->nama_pelatihan }}</div>
                        </div>
                    </div>
                    <button type="button" class="forum-modal-close" data-bs-dismiss="modal" aria-label="Tutup forum" title="Tutup forum"><i class="bx bx-x" aria-hidden="true"></i></button>
                </div>
                @include('forum.conversation')
            </div>
        </div>
    </div>
@endif
