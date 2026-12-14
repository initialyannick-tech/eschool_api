<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\User;

class Paiement extends Model
{
    protected $table = 'paiements';

    protected $fillable = [
        'numero',
        'facture_id',
        'montant',
        'date_paiement',
        'mode_paiement',
        'reference',
        'payeur',
        'solde_apres',
        'utilisateur_id',
        'observation',
        'statut',
    ];

    protected function casts(): array
    {
        return [
            'montant' => 'integer',
            'solde_apres' => 'integer',
            'date_paiement' => 'date',
        ];
    }

    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class, 'facture_id');
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'utilisateur_id');
    }
}
