<?php

namespace Modules\Pedagogie\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\User;
use Modules\Parametre\Models\AnneeScolaire;

/**
 * Document du dossier élève (§6.5 / §6.11).
 */
class DocumentEleve extends Model
{
    public const CATEGORIES = [
        'acte_naissance' => 'Acte de naissance',
        'certificat' => 'Certificat',
        'photo' => 'Photo',
        'justificatif' => 'Justificatif',
        'administratif' => 'Document administratif',
        'scolaire' => 'Document scolaire',
        'autre' => 'Autre',
    ];

    protected $table = 'documents_eleves';

    protected $fillable = [
        'eleve_id',
        'annee_scolaire_id',
        'categorie',
        'libelle',
        'fichier_chemin',
        'fichier_nom',
        'mime',
        'taille',
        'archive',
        'archive_le',
        'depose_par_id',
    ];

    protected function casts(): array
    {
        return [
            'archive' => 'boolean',
            'archive_le' => 'datetime',
            'taille' => 'integer',
        ];
    }

    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class, 'eleve_id');
    }

    public function anneeScolaire(): BelongsTo
    {
        return $this->belongsTo(AnneeScolaire::class, 'annee_scolaire_id');
    }

    public function deposant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'depose_par_id');
    }
}
