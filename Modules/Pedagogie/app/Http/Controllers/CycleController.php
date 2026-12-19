<?php

namespace Modules\Pedagogie\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Core\Http\Controllers\CoreController;
use Modules\Pedagogie\Http\Requests\CycleRequest;
use Modules\Pedagogie\Repositories\CycleRepository;
use Modules\Pedagogie\Transformers\CycleResource;

class CycleController extends CoreController
{
    protected CycleRepository $repository;

    public function __construct(CycleRepository $repository)
    {
        $this->repository = $repository;
    }

    /**
     * Liste sans pagination.
     */
    public function list(): AnonymousResourceCollection
    {
        return $this->repository->index();
    }

    /**
     * Liste paginée.
     */
    public function paginate(): AnonymousResourceCollection
    {
        return $this->repository->paginate();
    }

    public function show(int $id): JsonResponse
    {
        $cycle = $this->repository->show($id);
        if (! $cycle) {
            return $this->returnError('Cycle introuvable');
        }

        return $this->returnSuccess('Cycle récupéré(e)', new CycleResource($cycle));
    }

    public function store(CycleRequest $request): JsonResponse
    {
        $cycle = $this->repository->store($request->validated());

        return $this->returnSuccess('Cycle créé(e) avec succès', new CycleResource($cycle));
    }

    public function update(CycleRequest $request, int $id): JsonResponse
    {
        $cycle = $this->repository->show($id);
        if (! $cycle) {
            return $this->returnError('Cycle introuvable');
        }

        return $this->returnSuccess('Cycle mis(e) à jour avec succès', new CycleResource($this->repository->update($cycle, $request->validated())));
    }

    public function destroy(int $id): JsonResponse
    {
        $cycle = $this->repository->show($id);
        if (! $cycle) {
            return $this->returnError('Cycle introuvable');
        }
        if ($this->repository->isUsed($cycle)) {
            return $this->returnError('Le cycle est utilisé(e) par des classes. Désactivez-le/la plutôt que de le/la supprimer.');
        }
        $this->repository->destroy($cycle);

        return $this->returnSuccess('Cycle supprimé(e) avec succès');
    }
}
