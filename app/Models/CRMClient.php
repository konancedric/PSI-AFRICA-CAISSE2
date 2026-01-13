<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class CRMClient extends Model
{
    use SoftDeletes;

    protected $table = 'crm_clients';

    protected $fillable = [
        'uid', 'nom', 'prenoms', 'contact', 'email', 'media',
        'prestation', 'budget', 'statut', 'agent', 'date_creation',
        'commentaire', 'user_id'
    ];

    protected $casts = [
        'budget' => 'decimal:2',
        'date_creation' => 'date',
    ];

    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($client) {
            if (empty($client->uid)) {
                $client->uid = strtoupper(Str::random(12));
            }
            if (empty($client->date_creation)) {
                $client->date_creation = now();
            }
        });
    }

    // Relations
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function invoices()
    {
        return $this->hasMany(CRMInvoice::class, 'client_id');
    }

    public function relances()
    {
        return $this->hasMany(CRMRelance::class, 'client_id');
    }

    public function commentaires()
    {
        return $this->hasMany(CRMClientCommentaire::class, 'client_id');
    }
}