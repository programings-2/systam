<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class DentalLab extends Model
{
    use HasUuids;
    use BelongsToTenant;

    protected $table = 'dental_labs';

    protected $guarded = ['id'];

}
