<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Carbon\Carbon;

class CRMInvoice extends Model
{
    use SoftDeletes;

    protected $table = 'crm_invoices';

    protected $fillable = [
        'number', 'client_id', 'client_name', 'service', 'amount',
        'paid_amount', 'status', 'issue_date', 'due_date', 'agent',
        'notes', 'reminders_count', 'last_reminder_at', 'user_id'
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'issue_date' => 'date',
        'due_date' => 'date',
        'last_reminder_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($invoice) {
            if (empty($invoice->number)) {
                $invoice->number = self::generateInvoiceNumber();
            }
            if (empty($invoice->issue_date)) {
                $invoice->issue_date = now();
            }
        });

        static::saving(function ($invoice) {
            $invoice->updateStatus();
        });
    }

    public static function generateInvoiceNumber()
    {
        $year = date('Y');
        $lastInvoice = self::whereYear('created_at', $year)
            ->orderBy('id', 'desc')
            ->first();
        
        $number = $lastInvoice ? intval(substr($lastInvoice->number, -4)) + 1 : 1;
        
        return 'PSI-' . $year . '-' . str_pad($number, 4, '0', STR_PAD_LEFT);
    }

    public function updateStatus()
    {
        if ($this->paid_amount >= $this->amount) {
            $this->status = 'paid';
        } elseif ($this->paid_amount > 0) {
            $this->status = 'partial';
        } elseif (Carbon::parse($this->due_date)->isPast()) {
            $this->status = 'overdue';
        } else {
            $this->status = 'pending';
        }
    }

    public function getRemainingAttribute()
    {
        return $this->amount - $this->paid_amount;
    }

    public function getDaysOverdueAttribute()
    {
        if ($this->status === 'paid') {
            return 0;
        }
        
        $dueDate = Carbon::parse($this->due_date);
        return max(0, now()->diffInDays($dueDate, false) * -1);
    }

    // Relations
    public function client()
    {
        return $this->belongsTo(CRMClient::class, 'client_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function payments()
    {
        return $this->hasMany(CRMPayment::class, 'invoice_id');
    }

    public function reminderLogs()
    {
        return $this->hasMany(CRMReminderLog::class, 'invoice_id');
    }
}