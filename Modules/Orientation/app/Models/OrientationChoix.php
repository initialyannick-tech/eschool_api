<?php

namespace Modules\Orientation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrientationChoix extends Model
{
    protected $table = 'orientation_choix';

    protected $fillable = [
        'orientation_id',
        'rang',
        'filiere',
        'parcours',
        'saisi_par_id',
    ];

    public function orientation(): BelongsTo
    {
        return $this->belongsTo(Orientation::class, 'orientation_id');
    }
}
