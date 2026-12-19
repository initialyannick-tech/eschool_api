<?php

namespace Modules\Pedagogie\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Admin\Models\User;

class Note extends Model
{
    protected $table = 'notes';

    protected $fillable = [
        'evaluation_id',
        'eleve_id',
        'valeur',
        'observation',
        'saisi_par_id',
        'statut',
        'valide_par_id',
        'valide_le',
    ];

    protected function casts(): array
    {
        return [
            'valeur' => 'float',
            'valide_le' => 'datetime',
        ];
    }

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class, 'evaluation_id');
    }

    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class, 'eleve_id');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'saisi_par_id');
    }

    public function validateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'valide_par_id');
    }

    public function historique(): HasMany
    {
        return $this->hasMany(HistoriqueNote::class, 'note_id');
    }
}
