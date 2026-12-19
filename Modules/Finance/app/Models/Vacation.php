<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\Personnel;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Matiere;

/**
 * Vacation d'un enseignant vacataire (§8.9).
 */
class Vacation extends Model
{
    protected $table = 'vacations';

    protected $fillable = [
        'personnel_id',
        'annee_scolaire_id',
        'matiere_id',
        'classe_id',
        'periode',
        'nombre_heures',
        'taux_horaire',
        'montant',
        'statut',
        'date_paiement',
        'mode_paiement',
        'reference',
        'observation',
        'depense_id',
        'saisi_par_id',
        'valide_par_id',
    ];

    protected function casts(): array
    {
        return [
            'nombre_heures' => 'float',
            'taux_horaire' => 'integer',
            'montant' => 'integer',
            'date_paiement' => 'date',
        ];
    }

    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class, 'personnel_id');
    }

    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class, 'matiere_id');
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'classe_id');
    }

    public function depense(): BelongsTo
    {
        return $this->belongsTo(Depense::class, 'depense_id');
    }
}
