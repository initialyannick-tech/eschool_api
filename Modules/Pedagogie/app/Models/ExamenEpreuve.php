<?php

namespace Modules\Pedagogie\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Admin\Models\User;

/**
 * Épreuve d'un examen : matière, date, horaire, coefficient, barème et surveillants.
 */
class ExamenEpreuve extends Model
{
    protected $table = 'examen_epreuves';

    protected $fillable = [
        'examen_id',
        'matiere_id',
        'date_epreuve',
        'heure_debut',
        'heure_fin',
        'coefficient',
        'bareme',
    ];

    protected function casts(): array
    {
        return [
            'date_epreuve' => 'date',
            'coefficient' => 'float',
            'bareme' => 'float',
        ];
    }

    public function examen(): BelongsTo
    {
        return $this->belongsTo(Examen::class, 'examen_id');
    }

    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class, 'matiere_id');
    }

    public function surveillants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'examen_surveillants', 'epreuve_id', 'user_id')->withPivot('salle_id')->withTimestamps();
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ExamenNote::class, 'epreuve_id');
    }
}
