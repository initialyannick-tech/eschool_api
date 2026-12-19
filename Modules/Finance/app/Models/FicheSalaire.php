<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\Personnel;

/**
 * Fiche de salaire mensuelle (§8.10) : base, primes, retenues, net.
 */
class FicheSalaire extends Model
{
    protected $table = 'fiches_salaire';

    protected $fillable = [
        'personnel_id',
        'periode',
        'salaire_base',
        'primes',
        'retenues',
        'total_primes',
        'total_retenues',
        'salaire_net',
        'statut',
        'date_paiement',
        'mode_paiement',
        'reference',
        'depense_id',
        'cree_par_id',
        'valide_par_id',
    ];

    protected function casts(): array
    {
        return [
            'primes' => 'array',
            'retenues' => 'array',
            'salaire_base' => 'integer',
            'total_primes' => 'integer',
            'total_retenues' => 'integer',
            'salaire_net' => 'integer',
            'date_paiement' => 'date',
        ];
    }

    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class, 'personnel_id');
    }

    public function depense(): BelongsTo
    {
        return $this->belongsTo(Depense::class, 'depense_id');
    }
}
