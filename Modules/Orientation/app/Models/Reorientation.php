<?php

namespace Modules\Orientation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\User;
use Modules\Pedagogie\Models\Eleve;

/**
 * Réorientation (§11.4) : orientation initiale, nouvelle orientation, motif, date,
 * décision, responsable et observations.
 */
class Reorientation extends Model
{
    protected $table = 'reorientations';

    protected $fillable = [
        'eleve_id',
        'orientation_id',
        'orientation_initiale',
        'nouvelle_orientation',
        'motif',
        'date_reorientation',
        'decision',
        'responsable_id',
        'observations',
    ];

    protected function casts(): array
    {
        return [
            'date_reorientation' => 'date',
        ];
    }

    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class, 'eleve_id');
    }

    public function orientation(): BelongsTo
    {
        return $this->belongsTo(Orientation::class, 'orientation_id');
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }
}
