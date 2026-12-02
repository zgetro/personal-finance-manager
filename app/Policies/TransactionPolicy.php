<?php

namespace App\Policies;

use App\Models\Transaction;
use App\Models\User;

class TransactionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->household() !== null;
    }

    public function view(User $user, Transaction $transaction): bool
    {
        if (! $user->belongsToHousehold($transaction->household)) {
            return false;
        }

        return $user->canViewFinancesOf($transaction->member);
    }

    public function create(User $user): bool
    {
        return $user->household() !== null;
    }

    public function update(User $user, Transaction $transaction): bool
    {
        return $this->view($user, $transaction);
    }

    public function delete(User $user, Transaction $transaction): bool
    {
        return $this->view($user, $transaction);
    }
}
