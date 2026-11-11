<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdmissionApplicationDocument extends Model
{
    protected $fillable = [
        'school_id', 'admission_application_id', 'category', 'original_name', 'storage_disk', 'storage_path',
        'mime_type', 'file_size', 'sha256', 'version', 'uploaded_by',
    ];

    public function application() { return $this->belongsTo(AdmissionApplication::class, 'admission_application_id'); }
    public function school() { return $this->belongsTo(School::class); }
}
