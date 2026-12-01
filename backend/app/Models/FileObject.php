<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class FileObject extends Model
{
    use HasUuids;

    protected $table = 'file_objects';

    protected $guarded = ['id'];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'is_private' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

}
