<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\User;

class Depense extends Model
{
    protected $table = 'depenses';

    protected $fillable = [
        'numero',
        'categorie_depense_id',
        'beneficiaire',
        'montant',
        'date_depense',
        'mode_paiement',
        'motif',
        'justificatif_chemin',
        'justificatif_nom',
        'utilisateur_id',
        'statut',
    ];

    protected function casts(): array
    {
        return [
            'montant' => 'integer',
            'date_depense' => 'date',
        ];
    }

    public function categorie(): BelongsTo
    {
        return $this->belongsTo(CategorieDepense::class, 'categorie_depense_id');
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'utilisateur_id');
    }
}
