<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Échéance d'un échéancier de facture (§8.4). Les paiements de la facture sont imputés aux échéances par ordre chronologique.
 */
class Echeance extends Model
{
    protected $table = 'echeances';

    protected $fillable = [
        'facture_id',
        'ordre',
        'libelle',
        'date_echeance',
        'montant',
        'derniere_relance_le',
    ];

    protected function casts(): array
    {
        return [
            'date_echeance' => 'date',
            'montant' => 'integer',
            'derniere_relance_le' => 'datetime',
        ];
    }

    public function facture(): BelongsTo
    {
        return $this->belongsTo(Facture::class, 'facture_id');
    }
}
