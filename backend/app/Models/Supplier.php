<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class Supplier extends Model
{
    use HasUuids;
    use BelongsToTenant;

    protected $table = 'suppliers';

    protected $guarded = ['id'];

}
