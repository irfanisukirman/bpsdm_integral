<?php

namespace App\Services;

use App\Models\Folder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class DocumentAccessService
{
    public function permission(User $user, Folder $folder): ?string
    {
        if ($user->role === 'superadmin' || (int) $folder->user_id === (int) $user->id) return 'owner';
        if ($user->role === 'admin_bidang' && ($folder->bidang === 'Semua Bidang' || ($user->bidang && $folder->bidang === $user->bidang))) return 'contributor';

        $cursor = $folder;
        while ($cursor) {
            $permission = $cursor->permissions()->where('user_id', $user->id)->value('permission');
            if ($permission) return $permission;
            $cursor = $cursor->parent;
        }

        return $folder->bidang === 'Semua Bidang' ? 'viewer' : null;
    }

    public function visibleFolders(User $user): Builder
    {
        $folders = Folder::query();
        if ($user->role === 'superadmin') {
            return $folders;
        }

        return $folders->where(function (Builder $visible) use ($user) {
            $visible->where('user_id', $user->id)
                ->orWhere('bidang', 'Semua Bidang');

            if ($user->role === 'admin_bidang' && filled($user->bidang)) {
                $visible->orWhere('bidang', $user->bidang);
            }

            // Explicit sharing applies to descendants. A folder's own public or
            // workplace visibility applies to that folder only.
            $visible->orWhereRaw('folders.id IN (
                WITH RECURSIVE shared_folders(id) AS (
                    SELECT folder_id FROM folder_user_permissions WHERE user_id = ? AND permission IS NOT NULL AND permission <> ?
                    UNION
                    SELECT child.id FROM folders AS child JOIN shared_folders AS shared ON child.parent_id = shared.id
                )
                SELECT id FROM shared_folders
            )', [$user->id, '']);
        });
    }

    public function canView(User $user, Folder $folder): bool { return $this->permission($user, $folder) !== null; }
    public function canContribute(User $user, Folder $folder): bool { return in_array($this->permission($user, $folder), ['owner', 'contributor'], true); }
    public function canManage(User $user, Folder $folder): bool { return $user->role === 'superadmin' || (int) $folder->user_id === (int) $user->id; }
}