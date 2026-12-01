<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class VisitAmendment extends Model
{
    use HasUuids;
    use BelongsToTenant;

    protected $table = 'visit_amendments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'original_content' => 'array',
            'amended_content' => 'array',
            'amended_at' => 'datetime',
        ];
    }

    public function visit(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function amendedBy(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'amended_by');
    }

}
