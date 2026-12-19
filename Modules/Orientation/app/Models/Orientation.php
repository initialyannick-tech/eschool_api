<?php

namespace Modules\Orientation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Admin\Models\User;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Eleve;

/**
 * Dossier d'orientation d'un élève : résultats, choix, proposition, avis et décision finale.
 */
class Orientation extends Model
{
    protected $table = 'orientations';

    protected $fillable = [
        'campagne_id',
        'eleve_id',
        'classe_id',
        'moyenne_annuelle',
        'resultats',
        'proposition',
        'avis_conseil',
        'motivation_conseil',
        'avis_famille',
        'commentaire_famille',
        'decision_finale',
        'decide_par_id',
        'decide_le',
        'statut',
        'observations',
    ];

    protected function casts(): array
    {
        return [
            'moyenne_annuelle' => 'float',
            'resultats' => 'array',
            'decide_le' => 'datetime',
        ];
    }

    public function campagne(): BelongsTo
    {
        return $this->belongsTo(OrientationCampagne::class, 'campagne_id');
    }

    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class, 'eleve_id');
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'classe_id');
    }

    public function choix(): HasMany
    {
        return $this->hasMany(OrientationChoix::class, 'orientation_id')->orderBy('rang');
    }

    public function decideur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decide_par_id');
    }
}
