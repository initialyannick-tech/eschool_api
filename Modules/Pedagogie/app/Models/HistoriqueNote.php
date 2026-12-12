<?php

namespace Modules\Pedagogie\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\User;

class HistoriqueNote extends Model
{
    protected $table = 'historique_notes';

    protected $fillable = [
        'note_id',
        'valeur_ancienne',
        'valeur_nouvelle',
        'motif',
        'modifie_par_id',
    ];

    protected function casts(): array
    {
        return [
            'valeur_ancienne' => 'float',
            'valeur_nouvelle' => 'float',
        ];
    }

    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class, 'note_id');
    }

    public function modificateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'modifie_par_id');
    }
}
