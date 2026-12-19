<?php

namespace Modules\Pedagogie\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamenNote extends Model
{
    protected $table = 'examen_notes';

    protected $fillable = [
        'epreuve_id',
        'candidat_id',
        'note',
        'absent',
        'saisi_par_id',
    ];

    protected function casts(): array
    {
        return [
            'note' => 'float',
            'absent' => 'boolean',
        ];
    }

    public function epreuve(): BelongsTo
    {
        return $this->belongsTo(ExamenEpreuve::class, 'epreuve_id');
    }

    public function candidat(): BelongsTo
    {
        return $this->belongsTo(ExamenCandidat::class, 'candidat_id');
    }
}
