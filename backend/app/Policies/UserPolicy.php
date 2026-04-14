<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /** Admins and managers can browse the user list. */
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'manager']);
    }

    /** Admins and managers can view individual users. */
    public function view(User $user, User $model): bool
    {
        return $user->hasAnyRole(['admin', 'manager']);
    }

    /** Only admins can create new users. */
    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }

    /** Only admins can update users (roles, email, etc.). */
    public function update(User $user, User $model): bool
    {
        return $user->hasRole('admin');
    }

    /**
     * Only admins can deactivate — and never themselves.
     * Deactivating yourself would immediately lock you out.
     */
    public function deactivate(User $user, User $model): bool
    {
        return $user->hasRole('admin') && $user->id !== $model->id;
    }

    /** Only admins can reset another user's password. */
    public function resetPassword(User $user, User $model): bool
    {
        return $user->hasRole('admin');
    }
}
