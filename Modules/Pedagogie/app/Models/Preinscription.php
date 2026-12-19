<?php

namespace Modules\Pedagogie\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\User;
use Modules\Parametre\Models\AnneeScolaire;

/**
 * Préinscription d'un élève (§6.3) : préinscription → dépôt du dossier → vérification
 * → validation ou rejet → affectation à une classe (création de l'inscription).
 */
class Preinscription extends Model
{
    public const STATUTS = ['preinscrite', 'dossier_depose', 'verifiee', 'validee', 'rejetee', 'affectee'];

    /** Pièces du dossier, cochées lors du dépôt et de la vérification. */
    public const PIECES = [
        'acte_naissance' => 'Acte de naissance',
        'photos' => 'Photos d’identité',
        'certificat_scolarite' => 'Certificat de scolarité / exeat',
        'bulletins' => 'Bulletins de l’année précédente',
        'certificat_medical' => 'Certificat médical',
        'justificatif_domicile' => 'Justificatif de domicile',
    ];

    /** Pièces obligatoires pour la vérification. */
    public const PIECES_OBLIGATOIRES = ['acte_naissance', 'photos'];

    protected $table = 'preinscriptions';

    protected $fillable = [
        'numero',
        'eleve_id',
        'annee_scolaire_id',
        'classe_souhaitee_id',
        'niveau_souhaite_id',
        'etablissement_origine',
        'statut',
        'pieces',
        'observation',
        'motif_rejet',
        'inscription_id',
        'cree_par_id',
        'verifie_par_id',
        'verifie_le',
        'decide_par_id',
        'decide_le',
    ];

    protected function casts(): array
    {
        return [
            'pieces' => 'array',
            'verifie_le' => 'datetime',
            'decide_le' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::created(function (self $preinscription): void {
            $preinscription->forceFill([
                'numero' => sprintf('PRE-%s-%06d', now()->format('Y'), $preinscription->id),
            ])->saveQuietly();
        });
    }

    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class, 'eleve_id');
    }

    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class, 'annee_scolaire_id');
    }

    public function classeSouhaitee(): BelongsTo
    {
        return $this->belongsTo(Classe::class, 'classe_souhaitee_id');
    }

    public function niveauSouhaite(): BelongsTo
    {
        return $this->belongsTo(Niveau::class, 'niveau_souhaite_id');
    }

    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class, 'inscription_id');
    }

    public function createur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par_id');
    }

    public function verificateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verifie_par_id');
    }

    public function decideur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decide_par_id');
    }

    /**
     * @return array<int, string>
     */
    public function piecesManquantes(): array
    {
        $pieces = $this->pieces ?? [];

        return array_values(array_filter(self::PIECES_OBLIGATOIRES, fn (string $piece): bool => empty($pieces[$piece])));
    }
}
