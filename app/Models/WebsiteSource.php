<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class WebsiteSource extends Model
{
    use HasFactory;

    protected $fillable = [
        'website_id',
        'type',
        'label',
        'url',
        'file_path',
        'original_filename',
        'mime_type',
        'status',
        'blocked_reason',
        'raw_text',
        'structured_data_json',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'structured_data_json' => 'array',
            'metadata_json' => 'array',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function facts(): HasMany
    {
        return $this->hasMany(ExtractedFact::class, 'source_id');
    }

    public function publicAssetUrl(): ?string
    {
        if (! $this->file_path) {
            return null;
        }

        return Storage::disk('public')->url($this->file_path);
    }
}
