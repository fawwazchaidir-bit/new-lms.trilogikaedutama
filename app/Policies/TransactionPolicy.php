<?php

namespace App\Policies;

use App\Models\Transaction;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TransactionPolicy
{
    /**
     * Hanya pemilik atau admin. Menolak dengan 404 (bukan 403) supaya orang lain
     * tidak bisa memastikan sebuah kode transaksi itu ada.
     */
    public function view(User $user, Transaction $transaction): Response
    {
        return ($transaction->user_id === $user->id || $user->hasRole('admin'))
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
