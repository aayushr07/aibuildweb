<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Models\WebsiteSection;
use App\Services\WebsiteBuilder\WebsiteGeneratorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class SectionController extends Controller
{
    public function update(
        Request $request,
        Website $website,
        WebsiteSection $section,
        WebsiteGeneratorService $generator
    ): RedirectResponse {
        abort_unless($section->website_id === $website->id, 404);

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:250'],
            'subtitle' => ['nullable', 'string', 'max:500'],
            'is_visible' => ['nullable', 'boolean'],
            'content_json_raw' => ['nullable', 'string'],
            'content' => ['nullable', 'array'],
        ]);

        $content = $section->content_json ?? [];
        if (filled($validated['content_json_raw'] ?? null)) {
            $decoded = json_decode((string) $validated['content_json_raw'], true);
            if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
                return back()->withErrors(['section_' . $section->id => 'Invalid JSON format in advanced section editor.']);
            }
            $content = $decoded;
        } elseif (is_array($validated['content'] ?? null)) {
            $content = array_merge($content, $validated['content']);
            // Clean array fields if submitted as newline-separated text
            if (isset($content['highlights_text'])) {
                $content['highlights'] = array_values(array_filter(array_map('trim', preg_split('/\R+/', (string) $content['highlights_text']) ?: [])));
                unset($content['highlights_text']);
            }
            if (isset($content['key_points_text'])) {
                $content['key_points'] = array_values(array_filter(array_map('trim', preg_split('/\R+/', (string) $content['key_points_text']) ?: [])));
                unset($content['key_points_text']);
            }
            if (isset($content['hours_text'])) {
                $content['hours'] = array_values(array_filter(array_map('trim', preg_split('/\R+/', (string) $content['hours_text']) ?: [])));
                unset($content['hours_text']);
            }
            if (isset($content['items_json']) && is_string($content['items_json'])) {
                $decodedItems = json_decode($content['items_json'], true);
                if (is_array($decodedItems)) {
                    $content['items'] = $decodedItems;
                }
                unset($content['items_json']);
            }
        }

        $section->update([
            'title' => $validated['title'] ?? $section->title,
            'subtitle' => $validated['subtitle'] ?? '',
            'is_visible' => $request->boolean('is_visible', true),
            'content_json' => $content,
        ]);

        $generator->recordRevision($website, 'edited', "Edited '{$section->section_key}' section.");

        return redirect()
            ->route('websites.show', ['website' => $website, 'tab' => 'editor'])
            ->with('status', "Saved changes to '{$section->title}'.");
    }

    public function regenerate(
        Request $request,
        Website $website,
        WebsiteSection $section,
        WebsiteGeneratorService $generator
    ): RedirectResponse {
        abort_unless($section->website_id === $website->id, 404);

        $validated = $request->validate([
            'instruction' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $result = $generator->regenerateSection(
                $website,
                $section,
                $validated['instruction'] ?? null,
                session('gemini_api_key')
            );

            $msg = "Regenerated '{$result['section']->title}' strictly from verified facts.";
            if (! empty($result['warnings'])) {
                $msg .= ' ' . implode(' ', $result['warnings']);
            }

            return redirect()
                ->route('websites.show', ['website' => $website, 'tab' => 'editor'])
                ->with('status', $msg);
        } catch (Throwable $e) {
            return redirect()
                ->route('websites.show', ['website' => $website, 'tab' => 'editor'])
                ->withErrors(['ai' => $e->getMessage()]);
        }
    }

    public function move(Request $request, Website $website, WebsiteSection $section): RedirectResponse
    {
        abort_unless($section->website_id === $website->id, 404);

        $direction = $request->input('direction', 'up');
        $sections = $website->sections()->orderBy('sort_order')->get()->values();
        $idx = $sections->search(fn (WebsiteSection $s) => $s->id === $section->id);

        if ($idx !== false) {
            $swapIdx = $direction === 'up' ? $idx - 1 : $idx + 1;
            if (isset($sections[$swapIdx])) {
                $other = $sections[$swapIdx];
                $tmpOrder = $section->sort_order;
                $section->update(['sort_order' => $other->sort_order]);
                $other->update(['sort_order' => $tmpOrder]);
            }
        }

        return redirect()->route('websites.show', ['website' => $website, 'tab' => 'editor']);
    }
}
