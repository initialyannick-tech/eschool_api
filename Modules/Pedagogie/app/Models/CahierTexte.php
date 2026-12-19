<?php

namespace Modules\Pedagogie\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\User;
use Modules\Parametre\Models\AnneeScolaire;

/**
 * Séance du cahier de textes (§7.4), renseignée par l'enseignant et visée par la direction.
 */
class CahierTexte extends Model
{
    protected $table = 'cahier_textes';

    protected $fillable = [
        'annee_scolaire_id',
        'classe_id',
        'matiere_id',
        'enseignant_id',
        'emploi_du_temps_id',
        'date_seance',
        'heure_debut',
        'heure_fin',
        'chapitre',
        'theme',
        'contenu',
        'objectifs',
        'devoirs',
        'date_remise_devoirs',
        'exercices',
        'observations',
        'vise_par_id',
        'vise_le',
        'commentaire_direction',
    ];

    protected function casts(): array
    {
        return [
            'date_seance' => 'date',
            'date_remise_devoirs' => 'date',
            'vise_le' => 'datetime',
        ];
    }

    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class, 'annee_scolaire_id');
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'classe_id');
    }

    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class, 'matiere_id');
    }

    public function enseignant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enseignant_id');
    }

    public function viseur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vise_par_id');
    }
}
