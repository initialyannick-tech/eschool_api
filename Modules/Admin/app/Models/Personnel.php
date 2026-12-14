<?php

namespace Modules\Admin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Personnel extends Model
{
    protected $table = 'personnels';

    protected $fillable = [
        'utilisateur_id',
        'type',
        'matricule',
        'nom',
        'prenom',
        'email',
        'telephone',
        'adresse',
        'fonction',
        'service',
        'statut',
        'specialite',
        'date_embauche',
        'informations_contrat',
        'actif',
    ];

    protected function casts(): array
    {
        return [
            'date_embauche' => 'date',
            'actif' => 'boolean',
        ];
    }

    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'utilisateur_id');
    }
}
