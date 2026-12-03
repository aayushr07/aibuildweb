<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExtractedFact extends Model
{
    use HasFactory;

    protected $fillable = [
        'website_id',
        'source_id',
        'fact_key',
        'fact_label',
        'fact_value',
        'normalized_value',
        'status',
        'confidence',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'confidence' => 'float',
            'metadata_json' => 'array',
        ];
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(WebsiteSource::class, 'source_id');
    }
}
