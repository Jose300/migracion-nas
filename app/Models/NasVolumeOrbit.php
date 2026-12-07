<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NasVolumeOrbit extends Model
{
    use HasFactory;

    protected $table = 'nas_volume_orbits';

    protected $fillable = [
        'volume_name',
        'volume_path',
        'subfolder',
        'orbit_name',
        'synology_files_count',
        'synology_size_bytes',
        'exists_in_inspur',
        'inspur_files_count',
        'inspur_size_bytes',
        'inspur_path',
        'status',
        'scanned_at',
    ];

    protected $casts = [
        'synology_files_count' => 'integer',
        'synology_size_bytes' => 'integer',
        'exists_in_inspur' => 'boolean',
        'inspur_files_count' => 'integer',
        'inspur_size_bytes' => 'integer',
        'scanned_at' => 'datetime',
    ];
}
