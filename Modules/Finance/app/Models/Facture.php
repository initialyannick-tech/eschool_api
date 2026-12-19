<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Admin\Models\User;
use Modules\Parametre\Models\AnneeScolaire;
use Modules\Pedagogie\Models\Eleve;
use Modules\Pedagogie\Models\ParentModel;

class Facture extends Model
{
    protected $table = 'factures';

    protected $fillable = [
        'numero',
        'eleve_id',
        'parent_id',
        'annee_scolaire_id',
        'date_facture',
        'date_echeance',
        'montant_total',
        'montant_paye',
        'statut',
        'cree_par_id',
        'observation',
    ];

    protected function casts(): array
    {
        return [
            'date_facture' => 'date',
            'date_echeance' => 'date',
            'montant_total' => 'integer',
            'montant_paye' => 'integer',
        ];
    }

    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class, 'eleve_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(ParentModel::class, 'parent_id');
    }

    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class, 'annee_scolaire_id');
    }

    public function createur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par_id');
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(FactureLigne::class, 'facture_id');
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class, 'facture_id');
    }

    public function echeances(): HasMany
    {
        return $this->hasMany(Echeance::class, 'facture_id');
    }

    public function montantRestant(): int
    {
        return max(0, $this->montant_total - $this->montant_paye);
    }
}
