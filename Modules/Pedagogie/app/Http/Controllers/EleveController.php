<?php

namespace Modules\Pedagogie\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Modules\Core\Http\Controllers\CoreController;
use Modules\Pedagogie\Http\Requests\EleveRequest;
use Modules\Pedagogie\Models\ParentModel;
use Modules\Pedagogie\Repositories\EleveRepository;
use Modules\Pedagogie\Services\CompteFamilleService;
use Modules\Pedagogie\Transformers\EleveResource;

class EleveController extends CoreController
{
    protected EleveRepository $repository;

    public function __construct(EleveRepository $repository)
    {
        $this->repository = $repository;
    }

    /**
     * Liste élèves sans pagination
     *
     * @return void
     */
    public function list()
    {
        return $this->repository->index();
    }

    /**
     * Liste des élèves
     */
    public function index(): AnonymousResourceCollection
    {
        return $this->repository->paginate();
    }

    /**
     * Création d'un élève
     */
    public function store(EleveRequest $request): JsonResponse
    {
        $data = $request->validated();
        $lien = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:parents,id'],
            'relation' => ['nullable', 'string', 'max:50'],
            'responsable_principal' => ['sometimes', 'boolean'],
            'responsable_financier' => ['sometimes', 'boolean'],
        ]);
        $familles = app(CompteFamilleService::class);
        $eleve = DB::transaction(function () use ($data, $lien, $familles) {
            $eleve = $this->repository->store($data);
            if ($eleve) {
                // Compte de connexion élève et rattachement éventuel à un parent existant.
                $familles->linkStudentAccount($eleve);
                if (! empty($lien['parent_id'])) {
                    $familles->attachParent($eleve, ParentModel::query()->findOrFail($lien['parent_id']), $lien);
                }
            }

            return $eleve;
        });
        if (! $eleve) {
            return $this->returnError('Une erreur est survenue lors de la création d\'un élève');
        } else {
            $eleve->refresh()->load('user:id,email');

            return $this->returnSuccess('Elève créé avec succès', $eleve->toArray() + [
                'compte' => $eleve->user ? ['id' => $eleve->user->id, 'email' => $eleve->user->email] : null,
            ]);
        }
    }

    /**
     * Afficher un élève
     *
     * @param [type] $code
     * @return EleveResource
     */
    public function show($code)
    {
        return $this->repository->show($code);
    }

    /**
     * Rechercher un élève
     *
     * @param [type] $keyword
     */
    public function search($keyword): AnonymousResourceCollection
    {
        return $this->repository->search($keyword);
    }

    /**
     * Mise à jour d'un élève
     *
     * @param [type] $id
     */
    public function update(EleveRequest $request, $id): JsonResponse
    {
        $data = $request->validated();
        $eleve = $this->repository->update($id, $data);
        if (! $eleve) {
            return $this->returnError('Une erreur est survenue lors de la mise à jour de l\'élève');
        } else {
            return $this->returnSuccess('Elève mis à jour avec succès', $eleve);
        }
    }

    /**
     * Suppression d'un élève
     *
     * @param [type] $id
     */
    public function destroy($id): JsonResponse
    {
        $res = $this->repository->delete($id);
        if (! $res) {
            return $this->returnError('Une erreur est survenue lors de la suppression de l\'élève');
        } else {
            return $this->returnSuccess('Elève supprimé avec succès');
        }
    }
}
