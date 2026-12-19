<?php

namespace Modules\Orientation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Parametre\Models\AnneeScolaire;

/**
 * Campagne d'orientation d'un palier (5e, 3e, terminale) pour une année scolaire.
 */
class OrientationCampagne extends Model
{
    public const PALIERS = ['5e' => 'Orientation de 5e', '3e' => 'Orientation de 3e', 'terminale' => 'Orientation de Terminale'];

    protected $table = 'orientation_campagnes';

    protected $fillable = [
        'annee_scolaire_id',
        'palier',
        'libelle',
        'date_ouverture',
        'date_cloture',
        'filieres',
        'nombre_choix',
        'description',
        'statut',
        'cree_par_id',
    ];

    protected function casts(): array
    {
        return [
            'date_ouverture' => 'date',
            'date_cloture' => 'date',
            'filieres' => 'array',
            'nombre_choix' => 'integer',
        ];
    }

    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class, 'annee_scolaire_id');
    }

    public function orientations(): HasMany
    {
        return $this->hasMany(Orientation::class, 'campagne_id');
    }
}
