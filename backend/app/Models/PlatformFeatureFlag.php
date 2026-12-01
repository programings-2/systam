<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PlatformFeatureFlag extends Model
{
    use HasUuids;

    protected $table = 'platform_feature_flags';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'metadata' => 'array'];
    }
}
