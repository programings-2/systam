<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class CommissionEntry extends Model
{
    use HasUuids;
    use BelongsToTenant;

    protected $table = 'commission_entries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'basis_amount' => 'decimal:2',
            'commission_amount' => 'decimal:2',
        ];
    }

    public function doctor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'doctor_user_id');
    }

    public function invoiceItem(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }

}
