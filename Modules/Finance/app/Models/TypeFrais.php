<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TypeFrais extends Model
{
    protected $table = 'types_frais';

    protected $fillable = ['libelle', 'description', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    public function tarifs(): HasMany
    {
        return $this->hasMany(Tarif::class, 'type_frais_id');
    }
}
