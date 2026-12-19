<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\User;
use Modules\Pedagogie\Models\Eleve;

/**
 * Élève proposé ou retenu pour une bourse.
 */
class BourseBeneficiaire extends Model
{
    protected $table = 'bourse_beneficiaires';

    protected $fillable = [
        'bourse_id',
        'eleve_id',
        'moyenne_reference',
        'critere_social',
        'statut',
        'montant_accorde',
        'motif',
        'valide_par_id',
        'valide_le',
    ];

    protected function casts(): array
    {
        return [
            'moyenne_reference' => 'float',
            'montant_accorde' => 'integer',
            'valide_le' => 'datetime',
        ];
    }

    public function bourse(): BelongsTo
    {
        return $this->belongsTo(Bourse::class, 'bourse_id');
    }

    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class, 'eleve_id');
    }

    public function validateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'valide_par_id');
    }
}
