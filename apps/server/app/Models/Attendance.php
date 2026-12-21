<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Guarded([])]
class Attendance extends Model
{
    use HasUuids;

    protected $appends = ['face_image_url', 'checkout_face_image_url'];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'is_late' => 'boolean',
            'late_minutes' => 'integer',
            'work_duration_minutes' => 'integer',
            'shortage_minutes' => 'integer',
            'overtime_minutes' => 'integer',
            'overtime_hours' => 'integer',
            'face_match_score' => 'float',
            'checkout_face_match_score' => 'float',
            'liveness_verified' => 'boolean',
            'checkout_liveness_verified' => 'boolean',
            'liveness_metadata' => 'array',
            'gps_accuracy' => 'float',
            'checkout_gps_accuracy' => 'float',
            'location_security_flags' => 'array',
        ];
    }

    public static function formatMinutes(int $minutes): string
    {
        if ($minutes <= 0) {
            return '0m';
        }

        $hours = intdiv($minutes, 60);
        $rem = $minutes % 60;

        if ($hours > 0 && $rem > 0) {
            return "{$hours}j {$rem}m";
        }
        if ($hours > 0) {
            return "{$hours}j";
        }

        return "{$rem}m";
    }

    public function getFaceImageUrlAttribute(): ?string
    {
        return $this->face_image_path
            ? url('storage/'.ltrim($this->face_image_path, '/'))
            : null;
    }

    public function getCheckoutFaceImageUrlAttribute(): ?string
    {
        return $this->checkout_face_image_path
            ? url('storage/'.ltrim($this->checkout_face_image_path, '/'))
            : null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
