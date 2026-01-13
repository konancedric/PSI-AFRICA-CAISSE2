<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CRMPayment extends Model
{
    protected $table = 'crm_payments';
    
    protected $fillable = [
        'invoice_id',
        'amount',
        'payment_date',
        'payment_method',
        'user_id'
    ];

    protected $casts = [
        'payment_date' => 'datetime',
        'amount' => 'decimal:2'
    ];

    public function invoice()
    {
        return $this->belongsTo(CRMInvoice::class, 'invoice_id');
    }

    public function user()
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }
}