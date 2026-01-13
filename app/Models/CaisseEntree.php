<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class CaisseEntree extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'caisse_entrees';

    protected $fillable = [
        'uuid',
        'date',
        'ref',
        'nom',
        'prenoms',
        'categorie',
        'nature',
        'montant',
        'mode_paiement',
        'detail_prestations',
        'tiers_nom',
        'montant_verse_tiers',
        'created_by_user_id',
        'created_by_username'
    ];

    protected $casts = [
        'date' => 'date',
        'montant' => 'decimal:2',
        'montant_verse_tiers' => 'decimal:2',
        'detail_prestations' => 'array'
    ];

    /**
     * Relation avec l'utilisateur créateur
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
