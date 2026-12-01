<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class TenantUsageCounter extends Model
{
    use HasUuids;

    protected $table = 'tenant_usage_counters';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'usage_count' => 'integer',
        ];
    }

    public function tenant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

}
