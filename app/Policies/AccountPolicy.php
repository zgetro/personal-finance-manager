<?php

namespace App\Policies;

use App\Models\Account;
use App\Models\User;

class AccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->household() !== null;
    }

    public function view(User $user, Account $account): bool
    {
        if (! $user->belongsToHousehold($account->household)) {
            return false;
        }

        return $user->canViewFinancesOf($account->member);
    }

    public function create(User $user): bool
    {
        return $user->household() !== null;
    }

    public function update(User $user, Account $account): bool
    {
        return $this->view($user, $account);
    }

    public function delete(User $user, Account $account): bool
    {
        return $this->view($user, $account);
    }
}
