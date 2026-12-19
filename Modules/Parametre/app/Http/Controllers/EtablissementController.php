<?php

namespace Modules\Parametre\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Modules\Core\Concerns\ChecksPermissions;
use Modules\Core\Services\AuditLogger;
use Modules\Parametre\Models\Etablissement;

class EtablissementController
{
    use ChecksPermissions;

    private const MANAGE = ['etablissement.management', 'setting.management'];

    /**
     * Informations de l'établissement, lisibles par tout utilisateur connecté
     * car elles alimentent les documents générés.
     */
    public function show(Request $request): JsonResponse
    {
        $etablissement = Etablissement::courant();

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $etablissement->id,
                'configure' => $etablissement->exists,
                ...$etablissement->documentData(),
                ...$this->workflowSettings($etablissement),
                'peut_modifier' => $this->hasAnyPermission($request->user(), self::MANAGE),
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::MANAGE);
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:180'],
            'sigle' => ['nullable', 'string', 'max:40'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'ville' => ['nullable', 'string', 'max:120'],
            'pays' => ['nullable', 'string', 'max:120'],
            'telephone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'site_web' => ['nullable', 'string', 'max:255'],
            'directeur' => ['nullable', 'string', 'max:180'],
            'devise' => ['nullable', 'string', 'max:180'],
            'monnaie' => ['nullable', 'string', 'max:10'],
            'statut' => ['required', Rule::in(Etablissement::STATUTS)],
            'informations_administratives' => ['nullable', 'string', 'max:5000'],
            'informations_contact' => ['nullable', 'string', 'max:5000'],
            'mode_seuil_paiement' => ['sometimes', 'required', Rule::in(Etablissement::MODES_SEUIL_PAIEMENT)],
            'valeur_seuil_paiement' => [
                'required_if:mode_seuil_paiement,pourcentage,montant',
                'nullable',
                'integer',
                'min:'.(in_array($request->input('mode_seuil_paiement'), ['pourcentage', 'montant'], true) ? 1 : 0),
                'max:'.($request->input('mode_seuil_paiement') === 'pourcentage' ? 100 : 1000000000),
            ],
            'expiration_session_minutes' => ['sometimes', 'required', 'integer', 'min:5', 'max:43200'],
        ]);
        if (in_array($data['mode_seuil_paiement'], ['aucun', 'paiement_partiel', 'integralite'], true)) {
            $data['valeur_seuil_paiement'] = 0;
        }

        $etablissement = Etablissement::query()->first();
        if ($etablissement) {
            $etablissement->update($data);
            AuditLogger::logChanges('Paramètres', $etablissement, 'Mise à jour des informations de l’établissement', $etablissement->nom);
        } else {
            $etablissement = Etablissement::query()->create($data);
            AuditLogger::log('creation', 'Paramètres', 'Configuration initiale de l’établissement', $etablissement, [], $data, $etablissement->nom);
        }

        return response()->json([
            'success' => true,
            'message' => 'Informations de l’établissement enregistrées.',
            'data' => [
                ...$etablissement->fresh()->documentData(),
                ...$this->workflowSettings($etablissement->fresh()),
                'id' => $etablissement->id,
                'configure' => true,
                'peut_modifier' => true,
            ],
        ]);
    }

    public function uploadLogo(Request $request): JsonResponse
    {
        $this->authorizeAny($request->user(), self::MANAGE);
        $request->validate([
            'logo' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        $etablissement = Etablissement::query()->first();
        abort_unless($etablissement, 422, 'Enregistrez d’abord les informations de l’établissement.');

        $path = $request->file('logo')->store('etablissement', 'local');
        $ancien = $etablissement->logo_chemin;
        $etablissement->update(['logo_chemin' => $path]);
        if ($ancien && $ancien !== $path) {
            Storage::disk('local')->delete($ancien);
        }
        AuditLogger::log('modification', 'Paramètres', 'Logo de l’établissement mis à jour', $etablissement, [], [], $etablissement->nom);

        return response()->json([
            'success' => true,
            'message' => 'Logo mis à jour.',
            'data' => ['logo' => $etablissement->logoDataUri()],
        ]);
    }

    /**
     * @return array{mode_seuil_paiement: string, valeur_seuil_paiement: int, expiration_session_minutes: int}
     */
    private function workflowSettings(Etablissement $etablissement): array
    {
        return [
            'mode_seuil_paiement' => $etablissement->mode_seuil_paiement ?? 'aucun',
            'valeur_seuil_paiement' => (int) ($etablissement->valeur_seuil_paiement ?? 0),
            'expiration_session_minutes' => (int) ($etablissement->expiration_session_minutes ?? 120),
        ];
    }
}
