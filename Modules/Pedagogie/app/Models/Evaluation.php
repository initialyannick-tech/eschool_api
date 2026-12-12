<?php

namespace Modules\Pedagogie\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Admin\Models\User;
use Modules\Parametre\Models\AnneeScolaire;

class Evaluation extends Model
{
    protected $table = 'evaluations';

    protected $fillable = [
        'annee_scolaire_id',
        'classe_id',
        'matiere_id',
        'cree_par_id',
        'libelle',
        'type',
        'periode',
        'date_evaluation',
        'bareme',
        'coefficient',
    ];

    protected function casts(): array
    {
        return [
            'date_evaluation' => 'date',
            'bareme' => 'float',
            'coefficient' => 'float',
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

    public function createur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class, 'evaluation_id');
    }
}
