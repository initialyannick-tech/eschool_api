<?php

namespace Modules\Pedagogie\Repositories;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Pedagogie\Models\Classe;
use Modules\Pedagogie\Models\Cycle;
use Modules\Pedagogie\Transformers\CycleResource;

class CycleRepository
{
    /**
     * Liste des cycle sans pagination.
     */
    public function index(): AnonymousResourceCollection
    {
        $cycles = Cycle::orderBy('id', 'desc')->get();

        return CycleResource::collection($cycles);
    }

    /**
     * Liste paginée des cycles.
     */
    public function paginate(): AnonymousResourceCollection
    {
        $cycles = Cycle::orderBy('id', 'desc')->paginate(10);

        return CycleResource::collection($cycles);
    }

    public function show(int $id): ?Cycle
    {
        return Cycle::find($id);
    }

    public function store(array $data): Cycle
    {
        return Cycle::create($data);
    }

    public function update(Cycle $cycle, array $data): Cycle
    {
        $cycle->update($data);

        return $cycle->fresh();
    }

    public function destroy(Cycle $cycle): bool
    {
        return (bool) $cycle->delete();
    }

    public function isUsed(Cycle $cycle): bool
    {
        return Classe::query()->where('cycle_id', $cycle->id)->exists();
    }
}
