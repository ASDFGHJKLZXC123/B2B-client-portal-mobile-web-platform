<?php

namespace App\Policies;

use App\Models\Report;
use App\Models\User;

class ReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(['manager', 'admin']);
    }

    public function view(User $user, Report $report): bool
    {
        return $user->hasAnyRole(['manager', 'admin']);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['manager', 'admin']);
    }

    public function download(User $user, Report $report): bool
    {
        return $user->hasAnyRole(['manager', 'admin']);
    }

    public function delete(User $user, Report $report): bool
    {
        return $user->hasRole('admin');
    }
}
