<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Fret\Quote;
use App\Models\Fret\QuoteRequest;
use App\Services\Fret\FreightQuotes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Admin > Fret > Devis : demandes recues, devis automatique, revision (prix ferme). */
class FreightQuoteController extends Controller
{
    public function __construct(private FreightQuotes $quotes) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Admin/Fret/Devis/Index', [
            'requests' => QuoteRequest::query()
                ->with(['user:id,name,email', 'currentQuote'])
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
                ->when($request->filled('search'), fn ($q) => $q->where(fn ($w) => $w->where('reference', 'like', '%'.$request->string('search').'%')
                    ->orWhere('origin_city', 'like', '%'.$request->string('search').'%')
                    ->orWhere('destination_city', 'like', '%'.$request->string('search').'%')))
                ->latest()->paginate(25)->withQueryString(),
            'filters' => $request->only('status', 'search'),
            'statuses' => QuoteRequest::STATUSES,
        ]);
    }

    public function show(QuoteRequest $quoteRequest): Response
    {
        return Inertia::render('Admin/Fret/Devis/Show', [
            'request' => $this->quotes->requestJson($quoteRequest) + ['user' => $quoteRequest->user->only(['name', 'email', 'phone'])],
            'services' => QuoteRequest::SERVICES,
            'kinds' => Quote::LINE_KINDS,
        ]);
    }

    public function revise(Request $request, QuoteRequest $quoteRequest): RedirectResponse
    {
        $data = $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:30'],
            'lines.*.label' => ['required', 'string', 'max:255'],
            'lines.*.kind' => ['required', 'in:'.implode(',', array_keys(Quote::LINE_KINDS))],
            'lines.*.amount' => ['nullable', 'numeric', 'min:0'],
            'is_firm' => ['boolean'],
            'transit_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:today'],
            'conditions' => ['nullable', 'string', 'max:2000'],
            'exclusions' => ['nullable', 'string', 'max:1000'],
        ]);
        $quote = $this->quotes->revise($request->user(), $quoteRequest, $data);

        return back()->with('success', "Devis {$quote->reference} (version {$quote->version}) envoye au client.");
    }
}
