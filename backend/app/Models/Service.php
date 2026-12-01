<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class Service extends Model
{
    use HasUuids;
    use BelongsToTenant;

    protected $table = 'services';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'default_price' => 'decimal:2',
            'default_duration_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

}
