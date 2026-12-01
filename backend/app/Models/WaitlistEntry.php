<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class WaitlistEntry extends Model
{
    use HasUuids;
    use BelongsToTenant;

    protected $table = 'waitlist_entries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'preferred_date' => 'date',
        ];
    }

    public function branch(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function patient(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function preferredDoctor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'preferred_doctor_id');
    }

}
