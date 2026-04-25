<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['account_id', 'stripe_payment_intent_id', 'amount', 'status', 'description', 'type'])]
class Transaction extends Model
{
    /**
     * Get the account that owns the transaction.
     */
    public function account()
    {
        return $this->belongsTo(Account::class);
    }
}
