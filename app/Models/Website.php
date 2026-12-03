<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Website extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'business_name',
        'city',
        'category',
        'user_notes',
        'status',
        'theme_json',
        'seo_json',
        'ai_summary',
        'published_snapshot_json',
        'published_at',
    ];

    protected function casts(): array
    {
        return [
            'theme_json' => 'array',
            'seo_json' => 'array',
            'published_snapshot_json' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function sources(): HasMany
    {
        return $this->hasMany(WebsiteSource::class);
    }

    public function facts(): HasMany
    {
        return $this->hasMany(ExtractedFact::class);
    }

    public function clarifications(): HasMany
    {
        return $this->hasMany(Clarification::class);
    }

    public function pendingClarifications(): HasMany
    {
        return $this->hasMany(Clarification::class)->where('status', 'pending');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(WebsiteSection::class)->orderBy('sort_order');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(WebsiteRevision::class)->latest();
    }

    public static function generateUniqueSlug(?string $businessName, ?string $city = null): string
    {
        $base = Str::slug(trim(($businessName ?: 'business') . ' ' . ($city ?? '')));
        if ($base === '') {
            $base = 'site-' . Str::lower(Str::random(6));
        }

        $slug = $base;
        $counter = 2;
        while (static::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    public function isPublished(): bool
    {
        return $this->status === 'published' && $this->published_at !== null;
    }

    public function publicUrl(): string
    {
        return route('sites.public', ['slug' => $this->slug]);
    }

    public function verifiedFactsMap(): array
    {
        return $this->facts()
            ->whereIn('status', ['verified', 'user_provided', 'extracted'])
            ->get()
            ->groupBy('fact_key')
            ->map(fn ($group) => $group->pluck('fact_value')->unique()->values()->all())
            ->all();
    }

    public function photoSources()
    {
        return $this->sources()
            ->where('type', 'photo')
            ->where('status', 'processed')
            ->get();
    }
}
