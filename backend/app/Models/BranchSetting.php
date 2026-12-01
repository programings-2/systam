<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class BranchSetting extends Model
{

    protected $table = 'branch_settings';

    protected $primaryKey = 'branch_id';
    public $incrementing = false;
    protected $keyType = 'string';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'working_hours' => 'array',
            'holiday_settings' => 'array',
            'updated_at' => 'datetime',
        ];
    }

    public function branch(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

}
