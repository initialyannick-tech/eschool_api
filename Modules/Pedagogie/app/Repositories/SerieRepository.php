<?php

namespace Modules\Pedagogie\Repositories;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Serie;
use Modules\Pedagogie\Transformers\SerieResource;

class SerieRepository
{
    /**
     * Liste sans pagination.
     */
    public function index(): AnonymousResourceCollection
    {
        $series = Serie::orderBy('id', 'desc')->get();

        return SerieResource::collection($series);
    }

    /**
     * Liste paginée.
     */
    public function paginate(): AnonymousResourceCollection
    {
        $series = Serie::orderBy('id', 'desc')->paginate(10);

        return SerieResource::collection($series);
    }

    public function show(int $id): ?Serie
    {
        return Serie::find($id);
    }

    public function store(array $data): Serie
    {
        return Serie::create($data);
    }

    public function update(Serie $serie, array $data): Serie
    {
        $serie->update($data);

        return $serie->fresh();
    }

    public function destroy(Serie $serie): bool
    {
        return (bool) $serie->delete();
    }

    public function isUsed(Serie $serie): bool
    {
        return Classe::query()->where('serie_id', $serie->id)->exists();
    }
}
