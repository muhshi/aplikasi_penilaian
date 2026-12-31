<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\CkpKipapp;
use Illuminate\Auth\Access\HandlesAuthorization;

class CkpKipappPolicy
{
    use HandlesAuthorization;

    protected function isGlobalReviewer(AuthUser $authUser): bool
    {
        return method_exists($authUser, 'hasAnyRole')
            && $authUser->hasAnyRole(['super_admin', 'ketua_tim', 'viewer']);
    }

    protected function isGlobalManager(AuthUser $authUser): bool
    {
        return method_exists($authUser, 'hasAnyRole')
            && $authUser->hasAnyRole(['super_admin', 'ketua_tim']);
    }

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:CkpKipapp');
    }

    public function view(AuthUser $authUser, CkpKipapp $ckpKipapp): bool
    {
        if (! $authUser->can('View:CkpKipapp')) {
            return false;
        }

        return $this->isGlobalReviewer($authUser)
            || (int) $ckpKipapp->user_id === (int) $authUser->getAuthIdentifier();
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:CkpKipapp');
    }

    public function update(AuthUser $authUser, CkpKipapp $ckpKipapp): bool
    {
        if (! $authUser->can('Update:CkpKipapp')) {
            return false;
        }

        return $this->isGlobalManager($authUser)
            || (int) $ckpKipapp->user_id === (int) $authUser->getAuthIdentifier();
    }

    public function delete(AuthUser $authUser, CkpKipapp $ckpKipapp): bool
    {
        if (! $authUser->can('Delete:CkpKipapp')) {
            return false;
        }

        return $this->isGlobalManager($authUser)
            || (int) $ckpKipapp->user_id === (int) $authUser->getAuthIdentifier();
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:CkpKipapp')
            || (method_exists($authUser, 'hasRole') && $authUser->hasRole('super_admin'));
    }

    public function restore(AuthUser $authUser, CkpKipapp $ckpKipapp): bool
    {
        return $authUser->can('Restore:CkpKipapp');
    }

    public function forceDelete(AuthUser $authUser, CkpKipapp $ckpKipapp): bool
    {
        return $authUser->can('ForceDelete:CkpKipapp');
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('ForceDeleteAny:CkpKipapp');
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $authUser->can('RestoreAny:CkpKipapp');
    }

    public function replicate(AuthUser $authUser, CkpKipapp $ckpKipapp): bool
    {
        return $authUser->can('Replicate:CkpKipapp');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:CkpKipapp');
    }

}