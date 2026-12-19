<?php

namespace Modules\Pedagogie\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Core\Http\Controllers\CoreController;
use Modules\Pedagogie\Http\Requests\SerieRequest;
use Modules\Pedagogie\Repositories\SerieRepository;
use Modules\Pedagogie\Transformers\SerieResource;

class SerieController extends CoreController
{
    protected SerieRepository $repository;

    public function __construct(SerieRepository $repository)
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
        $serie = $this->repository->show($id);
        if (! $serie) {
            return $this->returnError('Série introuvable');
        }

        return $this->returnSuccess('Série récupéré(e)', new SerieResource($serie));
    }

    public function store(SerieRequest $request): JsonResponse
    {
        $serie = $this->repository->store($request->validated());

        return $this->returnSuccess('Série créé(e) avec succès', new SerieResource($serie));
    }

    public function update(SerieRequest $request, int $id): JsonResponse
    {
        $serie = $this->repository->show($id);
        if (! $serie) {
            return $this->returnError('Série introuvable');
        }

        return $this->returnSuccess('Série mis(e) à jour avec succès', new SerieResource($this->repository->update($serie, $request->validated())));
    }

    public function destroy(int $id): JsonResponse
    {
        $serie = $this->repository->show($id);
        if (! $serie) {
            return $this->returnError('Série introuvable');
        }
        if ($this->repository->isUsed($serie)) {
            return $this->returnError('La série est utilisé(e) par des classes. Désactivez-le/la plutôt que de le/la supprimer.');
        }
        $this->repository->destroy($serie);

        return $this->returnSuccess('Série supprimé(e) avec succès');
    }
}
