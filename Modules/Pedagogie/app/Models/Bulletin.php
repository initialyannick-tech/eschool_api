<?php

namespace Modules\Pedagogie\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\User;
use Modules\Parametre\Models\AnneeScolaire;

class Bulletin extends Model
{
    protected $table = 'bulletins';

    protected $fillable = [
        'annee_scolaire_id',
        'classe_id',
        'eleve_id',
        'periode',
        'date_debut',
        'date_fin',
        'moyenne_generale',
        'rang',
        'decision',
        'appreciation',
        'donnees',
        'statut',
        'cree_par_id',
        'valide_par_id',
        'valide_le',
    ];

    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
            'moyenne_generale' => 'float',
            'rang' => 'integer',
            'donnees' => 'array',
            'valide_le' => 'datetime',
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

    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class, 'eleve_id');
    }

    public function createur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par_id');
    }

    public function validateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'valide_par_id');
    }
}
