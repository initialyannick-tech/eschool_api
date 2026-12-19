<?php

namespace Modules\Pedagogie\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExamenCandidat extends Model
{
    protected $table = 'examen_candidats';

    protected $fillable = [
        'examen_id',
        'eleve_id',
        'classe_id',
        'salle_id',
        'numero',
        'moyenne',
        'rang',
        'decision',
        'mention',
    ];

    protected function casts(): array
    {
        return [
            'moyenne' => 'float',
            'rang' => 'integer',
        ];
    }

    public function examen(): BelongsTo
    {
        return $this->belongsTo(Examen::class, 'examen_id');
    }

    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class, 'eleve_id');
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'classe_id');
    }

    public function salle(): BelongsTo
    {
        return $this->belongsTo(Salle::class, 'salle_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(ExamenNote::class, 'candidat_id');
    }
}
