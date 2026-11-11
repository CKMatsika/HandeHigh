<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdmissionApplicationEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'school_id', 'admission_application_id', 'actor_id', 'event', 'from_status', 'to_status', 'note', 'metadata', 'created_at',
    ];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'created_at' => 'datetime'];
    }

    public function application() { return $this->belongsTo(AdmissionApplication::class, 'admission_application_id'); }
    public function actor() { return $this->belongsTo(User::class, 'actor_id'); }
}
