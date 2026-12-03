<?php

namespace App\Services\Ingestion;

use App\Models\Clarification;
use App\Models\ExtractedFact;
use App\Models\Website;

class ConflictDetectorService
{
    /**
     * Fact keys that should have a single canonical value unless the user confirms otherwise.
     *
     * @var array<string, string>
     */
    protected array $singularFactLabels = [
        'phone' => 'Phone Number',
        'email' => 'Email Address',
        'address' => 'Business Address',
        'hours' => 'Opening Hours',
    ];

    /**
     * Compare extracted facts across sources, flag conflicts, and generate clarifications
     * for disagreements and missing critical info (never invent facts!).
     */
    public function analyzeAndCreateClarifications(Website $website): void
    {
        $website->load(['facts.source', 'sources', 'clarifications']);

        // 1. Detect disagreements on singular facts across sources
        foreach ($this->singularFactLabels as $factKey => $label) {
            $facts = $website->facts
                ->where('fact_key', $factKey)
                ->whereNotIn('status', ['rejected']);

            // If user already resolved this fact_key, skip creating duplicate conflict
            $alreadyResolved = $website->clarifications
                ->where('type', 'conflict')
                ->where('fact_key', $factKey)
                ->where('status', 'resolved')
                ->isNotEmpty();

            if ($alreadyResolved) {
                continue;
            }

            $grouped = $facts->groupBy(fn (ExtractedFact $f) => $f->normalized_value ?: $f->fact_value);

            if ($grouped->count() > 1) {
                // Mark these facts as conflicting
                foreach ($facts as $fact) {
                    if ($fact->status !== 'user_provided') {
                        $fact->update(['status' => 'conflict']);
                    }
                }

                $options = $grouped->map(function ($group, $norm) {
                    /** @var ExtractedFact $first */
                    $first = $group->first();
                    $sources = $group->map(fn (ExtractedFact $f) => $f->source?->label ?? 'Source')->unique()->values()->all();

                    return [
                        'value' => $first->fact_value,
                        'normalized' => (string) $norm,
                        'sources' => $sources,
                    ];
                })->values()->all();

                Clarification::updateOrCreate(
                    [
                        'website_id' => $website->id,
                        'type' => 'conflict',
                        'fact_key' => $factKey,
                        'status' => 'pending',
                    ],
                    [
                        'question' => "Sources disagree on your {$label}. Which one should appear on your website?",
                        'context' => 'We found multiple differing values across your uploaded files and links. To avoid publishing wrong contact info, please pick the accurate one or enter the right value.',
                        'options_json' => $options,
                    ]
                );
            } elseif ($grouped->count() === 1) {
                foreach ($facts as $fact) {
                    if ($fact->status === 'extracted') {
                        $fact->update(['status' => 'verified']);
                    }
                }
            }
        }

        // 2. Check for missing essential info (only ask if not already pending/resolved/skipped)
        $hasContact = $website->facts->whereIn('fact_key', ['phone', 'email'])->whereNotIn('status', ['rejected'])->isNotEmpty();
        $hasOfferings = $website->facts->where('fact_key', 'offering')->whereNotIn('status', ['rejected'])->isNotEmpty();
        $hasAddress = $website->facts->where('fact_key', 'address')->whereNotIn('status', ['rejected'])->isNotEmpty();
        $hasHours = $website->facts->where('fact_key', 'hours')->whereNotIn('status', ['rejected'])->isNotEmpty();

        $missingPrompts = [];
        if (! $hasContact) {
            $missingPrompts[] = [
                'fact_key' => 'phone',
                'question' => 'No verified phone number or email was found in your sources. Would you like to add one?',
                'context' => 'We never invent contact details. Add a phone number or email to show in your Contact section, or skip if you prefer not to list one.',
            ];
        }
        if (! $hasAddress && filled($website->city)) {
            $missingPrompts[] = [
                'fact_key' => 'address',
                'question' => "We only have the city ({$website->city}) and no street address. Should we display a street address or service area?",
                'context' => 'Enter your street address (or service area note like "Serving greater Austin"), or skip to show only the city.',
            ];
        }
        if (! $hasHours) {
            $missingPrompts[] = [
                'fact_key' => 'hours',
                'question' => 'Opening hours were not found in your files or links. What are your business hours?',
                'context' => 'We never guess hours of operation. Enter your hours (e.g., Mon–Fri 9am–6pm) or skip to omit the hours block.',
            ];
        }
        if (! $hasOfferings) {
            $missingPrompts[] = [
                'fact_key' => 'offering',
                'question' => 'No explicit service list or menu prices were found. What are your main services or products?',
                'context' => 'List your core services/products (optionally with prices) so your website reflects what you actually offer.',
            ];
        }

        foreach ($missingPrompts as $prompt) {
            $exists = $website->clarifications
                ->where('type', 'missing_info')
                ->where('fact_key', $prompt['fact_key'])
                ->isNotEmpty();

            if (! $exists) {
                Clarification::create([
                    'website_id' => $website->id,
                    'type' => 'missing_info',
                    'fact_key' => $prompt['fact_key'],
                    'question' => $prompt['question'],
                    'context' => $prompt['context'],
                    'options_json' => null,
                    'status' => 'pending',
                ]);
            }
        }
    }
}
