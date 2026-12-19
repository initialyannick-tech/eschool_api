<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Parametre\Models\AnneeScolaire;

/**
 * Programme de bourse (§8.8) : critères, avantage et bénéficiaires.
 */
class Bourse extends Model
{
    protected $table = 'bourses';

    protected $fillable = [
        'annee_scolaire_id',
        'libelle',
        'description',
        'type_avantage',
        'valeur',
        'criteres',
        'nombre_places',
        'statut',
        'cree_par_id',
    ];

    protected function casts(): array
    {
        return [
            'criteres' => 'array',
            'valeur' => 'integer',
            'nombre_places' => 'integer',
        ];
    }

    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class, 'annee_scolaire_id');
    }

    public function beneficiaires(): HasMany
    {
        return $this->hasMany(BourseBeneficiaire::class, 'bourse_id');
    }
}
