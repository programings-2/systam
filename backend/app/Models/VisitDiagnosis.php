<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class VisitDiagnosis extends Model
{
    use HasUuids;
    use BelongsToTenant;

    protected $table = 'visit_diagnoses';

    protected $guarded = ['id'];

    public function visit(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function diagnosis(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Diagnosis::class);
    }

}
