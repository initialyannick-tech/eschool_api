<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Cycle;
use Modules\Pedagogie\Models\Serie;

class Tarif extends Model
{
    protected $table = 'tarifs';

    protected $fillable = [
        'type_frais_id',
        'annee_scolaire_id',
        'classe_id',
        'cycle_id',
        'serie_id',
        'montant',
        'actif',
        'date_debut',
        'date_fin',
    ];

    protected function casts(): array
    {
        return [
            'montant' => 'integer',
            'actif' => 'boolean',
            'date_debut' => 'date',
            'date_fin' => 'date',
        ];
    }

    public function typeFrais(): BelongsTo
    {
        return $this->belongsTo(TypeFrais::class, 'type_frais_id');
    }

    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class, 'annee_scolaire_id');
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'classe_id');
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(Cycle::class, 'cycle_id');
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class, 'serie_id');
    }

    public function lignesFacture(): HasMany
    {
        return $this->hasMany(FactureLigne::class, 'tarif_id');
    }
}
