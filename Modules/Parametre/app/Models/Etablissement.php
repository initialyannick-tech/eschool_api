<?php

namespace Modules\Parametre\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Établissement configuré une seule fois dans l'application (§4.1).
 */
class Etablissement extends Model
{
    public const STATUTS = ['public', 'prive_reconnu', 'prive_non_reconnu'];

    public const MODES_SEUIL_PAIEMENT = ['aucun', 'paiement_partiel', 'pourcentage', 'montant', 'integralite'];

    protected $table = 'etablissements';

    protected $fillable = [
        'nom',
        'sigle',
        'logo_chemin',
        'adresse',
        'ville',
        'pays',
        'telephone',
        'email',
        'site_web',
        'directeur',
        'devise',
        'monnaie',
        'statut',
        'informations_administratives',
        'informations_contact',
        'mode_seuil_paiement',
        'valeur_seuil_paiement',
        'expiration_session_minutes',
    ];

    protected function casts(): array
    {
        return [
            'valeur_seuil_paiement' => 'integer',
            'expiration_session_minutes' => 'integer',
        ];
    }

    /**
     * Retourne l'établissement configuré, ou un établissement par défaut non enregistré.
     */
    public static function courant(): self
    {
        return self::query()->first() ?? new self([
            'nom' => config('app.name', 'eSchool'),
            'pays' => 'Gabon',
            'monnaie' => 'FCFA',
            'statut' => 'prive_reconnu',
            'mode_seuil_paiement' => 'aucun',
            'valeur_seuil_paiement' => 0,
            'expiration_session_minutes' => 120,
        ]);
    }

    /**
     * Logo encodé en data URI, prêt à être intégré dans les documents imprimables.
     */
    public function logoDataUri(): ?string
    {
        if (! $this->logo_chemin || ! Storage::disk('local')->exists($this->logo_chemin)) {
            return null;
        }
        $mime = Storage::disk('local')->mimeType($this->logo_chemin) ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode(Storage::disk('local')->get($this->logo_chemin));
    }

    /**
     * Données exposées aux documents générés (cartes, attestations, bulletins, reçus).
     *
     * @return array<string, mixed>
     */
    public function documentData(): array
    {
        return [
            'nom' => $this->nom,
            'sigle' => $this->sigle,
            'adresse' => $this->adresse,
            'ville' => $this->ville,
            'pays' => $this->pays,
            'telephone' => $this->telephone,
            'email' => $this->email,
            'site_web' => $this->site_web,
            'directeur' => $this->directeur,
            'devise' => $this->devise,
            'monnaie' => $this->monnaie ?? 'FCFA',
            'statut' => $this->statut,
            'informations_administratives' => $this->informations_administratives,
            'informations_contact' => $this->informations_contact,
            'logo' => $this->logoDataUri(),
        ];
    }
}
