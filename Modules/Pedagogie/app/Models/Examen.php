<?php

namespace Modules\Pedagogie\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Parametre\Models\AnneeScolaire;

/**
 * Examen (§7.10) : épreuves (sessions), candidats, salles, surveillants, résultats et décisions.
 */
class Examen extends Model
{
    public const TYPES = [
        'examen_blanc' => 'Examen blanc',
        'composition' => 'Composition',
        'examen_passage' => 'Examen de passage',
        'examen_officiel' => 'Examen officiel (BEPC, BAC…)',
        'concours' => 'Concours d’entrée',
    ];

    public const STATUTS = ['planifie', 'en_cours', 'termine', 'publie'];

    protected $table = 'examens';

    protected $fillable = [
        'annee_scolaire_id',
        'niveau_id',
        'libelle',
        'type',
        'date_debut',
        'date_fin',
        'moyenne_admission',
        'statut',
        'description',
        'cree_par_id',
        'publie_le',
    ];

    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
            'moyenne_admission' => 'float',
            'publie_le' => 'datetime',
        ];
    }

    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class, 'annee_scolaire_id');
    }

    public function niveau(): BelongsTo
    {
        return $this->belongsTo(Niveau::class, 'niveau_id');
    }

    public function epreuves(): HasMany
    {
        return $this->hasMany(ExamenEpreuve::class, 'examen_id');
    }

    public function candidats(): HasMany
    {
        return $this->hasMany(ExamenCandidat::class, 'examen_id');
    }
}
