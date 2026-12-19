<?php

namespace Modules\Pedagogie\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Parametre\Models\AnneeScolaire;

class Inscription extends Model
{
    protected $table = 'inscriptions';

    protected $fillable = [
        'eleve_id',
        'classe_id',
        'annee_scolaire_id',
        'date_inscription',
        'statut',
        'numero',
        'type',
    ];

    /**
     * Génération du numéro d'inscription (§6.3) à la création.
     */
    protected static function booted(): void
    {
        static::created(function (self $inscription): void {
            if ($inscription->numero) {
                return;
            }
            $annee = AnneeScolaire::query()->whereKey($inscription->annee_scolaire_id)->value('annee_debut') ?? now()->format('Y');
            $inscription->forceFill(['numero' => sprintf('INS-%s-%06d', $annee, $inscription->id)])->saveQuietly();
        });
    }

    protected function casts(): array
    {
        return [
            'date_inscription' => 'date',
        ];
    }

    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class, 'eleve_id');
    }

    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'classe_id');
    }

    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class, 'annee_scolaire_id');
    }
}
