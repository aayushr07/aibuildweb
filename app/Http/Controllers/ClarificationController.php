<?php

namespace App\Http\Controllers;

use App\Models\Clarification;
use App\Models\Website;
use App\Services\Ingestion\IngestionOrchestrator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ClarificationController extends Controller
{
    public function resolve(
        Request $request,
        Website $website,
        Clarification $clarification,
        IngestionOrchestrator $orchestrator
    ): RedirectResponse {
        abort_unless($clarification->website_id === $website->id, 404);

        $validated = $request->validate([
            'action' => ['required', 'in:resolve,skip'],
            'value' => ['nullable', 'string', 'max:5000'],
            'selected_option' => ['nullable', 'integer', 'min:0'],
        ]);

        if ($validated['action'] === 'resolve' && ! filled($validated['value'] ?? null) && $request->input('selected_option') === null) {
            return back()->withErrors(['clarification_' . $clarification->id => 'Please choose an option, enter a value, or click Skip.']);
        }

        $orchestrator->resolveClarification($clarification, $validated);

        return redirect()
            ->route('websites.show', $website)
            ->with('status', $validated['action'] === 'skip'
                ? 'Question skipped — this detail will not be invented or shown.'
                : 'Confirmed fact saved to MySQL!');
    }
}
