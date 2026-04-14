<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\User;

class AccountPolicy
{
    /**
     * Any authenticated user may view their own account.
     * Managers and admins may view any account — clients may not cross ownership boundaries.
     */
    public function view(User $user, Account $account): bool
    {
        return $account->user_id === $user->id
            || $user->hasAnyRole(['manager', 'admin']);
    }
}
