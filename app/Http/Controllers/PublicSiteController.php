<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Services\WebsiteBuilder\WebsiteGeneratorService;
use Illuminate\View\View;

class PublicSiteController extends Controller
{
    public function show(string $slug, WebsiteGeneratorService $generator): View
    {
        $website = Website::where('slug', $slug)
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->firstOrFail();

        $siteData = $website->published_snapshot_json;
        if (! is_array($siteData) || empty($siteData['sections'])) {
            $website->load(['sections' => fn ($q) => $q->where('is_visible', true)->orderBy('sort_order')]);
            $siteData = [
                'business_name' => $website->business_name ?: 'Business',
                'city' => $website->city,
                'category' => $website->category,
                'theme' => $website->theme_json ?: $generator->defaultTheme(),
                'seo' => $website->seo_json ?: ['title' => $website->business_name, 'meta_description' => ''],
                'sections' => $website->sections->map(fn ($s) => [
                    'section_key' => $s->section_key,
                    'type' => $s->type,
                    'title' => $s->title,
                    'subtitle' => $s->subtitle,
                    'content' => $s->content_json ?? [],
                ])->all(),
            ];
        }

        $isPreview = false;

        return view('sites.public', compact('website', 'siteData', 'isPreview'));
    }
}
