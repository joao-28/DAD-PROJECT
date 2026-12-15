<?php

namespace App\Policies;

use App\Models\BugReport;
use App\Models\User;

class BugReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === 'admin';
    }

    public function view(User $user, BugReport $bugReport): bool
    {
        return $user->role === 'admin' || (int) $bugReport->user_id === (int) $user->id;
    }

    public function update(User $user, BugReport $bugReport): bool
    {
        return $user->role === 'admin';
    }
}
