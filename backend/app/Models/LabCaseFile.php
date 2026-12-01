<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class LabCaseFile extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $table = 'lab_case_files';
    protected $guarded = ['id'];

    public function fileObject()
    {
        return $this->belongsTo(FileObject::class);
    }

    public function uploadedBy()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
