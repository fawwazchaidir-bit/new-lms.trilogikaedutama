<?php

namespace App\Livewire\Payment;

use Livewire\Component;
use App\Models\Transaction;
use Illuminate\Support\Carbon;

class Show extends Component
{
    public Transaction $transaction;
    public $expiryTime;

    public function mount(Transaction $transaction)
    {
        $this->transaction = $transaction;
        // Set expiry time to 24 hours after transaction creation
        $this->expiryTime = $transaction->created_at->addHours(24);
    }

    public function render()
    {
        return view('livewire.payment.show');
    }
}
