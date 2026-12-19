<?php

namespace Modules\Pedagogie\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Niveau d'études (6e, 5e, 3e, Terminale...) regroupant des classes.
 * Le palier d'orientation identifie les niveaux concernés par l'orientation (§11).
 */
class Niveau extends Model
{
    public const PALIERS = ['5e', '3e', 'terminale'];

    protected $table = 'niveaux';

    protected $fillable = [
        'code',
        'libelle',
        'ordre',
        'cycle_id',
        'palier_orientation',
        'actif',
    ];

    protected function casts(): array
    {
        return [
            'ordre' => 'integer',
            'actif' => 'boolean',
        ];
    }

    public function cycle(): BelongsTo
    {
        return $this->belongsTo(Cycle::class, 'cycle_id');
    }

    public function classes(): HasMany
    {
        return $this->hasMany(Classe::class, 'niveau_id');
    }
}
