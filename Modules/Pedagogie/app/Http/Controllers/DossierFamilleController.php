<?php

namespace Modules\Pedagogie\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Core\Http\Controllers\CoreController;
use Modules\Pedagogie\Http\Requests\ParentDossierRequest;
use Modules\Pedagogie\Services\CompteFamilleService;
use Modules\Pedagogie\Transformers\EleveResource;

/**
 * Création en une seule opération d'un parent, de son premier enfant et des comptes associés.
 */
class DossierFamilleController extends CoreController
{
    public function __construct(private readonly CompteFamilleService $familles) {}

    public function store(ParentDossierRequest $request): JsonResponse
    {
        $data = $request->validated();
        $dossier = $this->familles->createFamilyDossier($data['parent'], $data['eleve']);

        return $this->returnSuccess('Dossier parent et élève créé avec succès', [
            'parent' => $this->familles->parentData($dossier['parent']),
            'eleve' => (new EleveResource($dossier['eleve']))->resolve() + [
                'user_id' => $dossier['eleve']->user_id,
                'compte' => $dossier['eleve']->user ? ['email' => $dossier['eleve']->user->email] : null,
            ],
        ]);
    }
}
