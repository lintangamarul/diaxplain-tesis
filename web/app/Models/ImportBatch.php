<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    use HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id',
        'user_id',
        'batch_name',
        'original_filename',
        'file_type',
        'audience',
        'total_rows',
        'success_rows',
        'failed_rows',
        'summary_stats',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'summary_stats' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function screenings(): HasMany
    {
        return $this->hasMany(Screening::class, 'import_batch_id');
    }
}
