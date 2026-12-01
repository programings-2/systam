<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class PatientAllergy extends Model
{
    use HasUuids;
    use BelongsToTenant;

    protected $table = 'patient_allergies';

    protected $guarded = ['id'];

    public function patient(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

}
