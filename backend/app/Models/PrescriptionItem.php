<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class PrescriptionItem extends Model
{
    use HasUuids;
    use BelongsToTenant;

    protected $table = 'prescription_items';

    protected $guarded = ['id'];

    public function prescription(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Prescription::class);
    }

}
