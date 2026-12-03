<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Clarification extends Model
{
    use HasFactory;

    protected $fillable = [
        'website_id',
        'source_id',
        'type',
        'fact_key',
        'question',
        'context',
        'options_json',
        'status',
        'resolution_value',
        'resolution_json',
    ];

    protected function casts(): array
    {
        return [
            'options_json' => 'array',
            'resolution_json' => 'array',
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
