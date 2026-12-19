<?php

namespace Modules\Pedagogie\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\User;
use Modules\Parametre\Models\AnneeScolaire;

/**
 * Événement du suivi disciplinaire (§6.10), toujours associé à un élève.
 */
class EvenementDisciplinaire extends Model
{
    public const TYPES = [
        'incident' => 'Incident',
        'observation' => 'Observation',
        'sanction' => 'Sanction',
        'convocation' => 'Convocation',
        'decision' => 'Décision disciplinaire',
    ];

    /** Sanctions prévues par le cahier des charges. */
    public const SANCTIONS = [
        'avertissement' => 'Avertissement',
        'mise_a_pied' => 'Mise à pied',
        'suspendu' => 'Suspension',
        'exclu' => 'Exclusion',
    ];

    public const GRAVITES = ['faible', 'moyenne', 'grave'];

    protected $table = 'evenements_disciplinaires';

    protected $fillable = [
        'eleve_id',
        'annee_scolaire_id',
        'classe_id',
        'type',
        'date_evenement',
        'titre',
        'description',
        'gravite',
        'sanction',
        'date_debut',
        'date_fin',
        'date_convocation',
        'lieu',
        'decision',
        'statut',
        'parent_notifie',
        'signale_par_id',
        'cloture_par_id',
        'cloture_le',
    ];

    protected function casts(): array
    {
        return [
            'date_evenement' => 'date',
            'date_debut' => 'date',
            'date_fin' => 'date',
            'date_convocation' => 'datetime',
            'cloture_le' => 'datetime',
            'parent_notifie' => 'boolean',
        ];
    }

    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class, 'eleve_id');
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'classe_id');
    }

    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class, 'annee_scolaire_id');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signale_par_id');
    }
}
