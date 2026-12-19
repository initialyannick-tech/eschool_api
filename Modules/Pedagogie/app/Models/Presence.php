<?php

namespace Modules\Pedagogie\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\User;
use Modules\Parametre\Models\AnneeScolaire;

class Presence extends Model
{
    protected $table = 'presences';

    protected $fillable = [
        'emploi_du_temps_id',
        'annee_scolaire_id',
        'classe_id',
        'matiere_id',
        'eleve_id',
        'date',
        'statut',
        'minutes_retard',
        'motif',
        'heure',
        'justification',
        'observation',
        'saisi_par_id',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'minutes_retard' => 'integer',
        ];
    }

    public function emploiDuTemps(): BelongsTo
    {
        return $this->belongsTo(EmploiDuTemps::class, 'emploi_du_temps_id');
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

    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class, 'eleve_id');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisi_par_id');
    }
}
