<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Fret\Claim;
use App\Models\Fret\Quote;
use App\Models\Fret\QuoteRequest;
use App\Services\Fret\FreightQuotes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * App mobile - FRET : demandes de devis, devis (accepter / refuser),
 * commandes et reclamations. Le devis est calcule d'apres la demande.
 */
class FreightQuoteController extends Controller
{
    public function __construct(private FreightQuotes $quotes) {}

    public function requests(Request $request): JsonResponse
    {
        $items = QuoteRequest::query()->where('user_id', $request->user()->id)->withCount('quotes')->latest()->paginate(20);

        return response()->json($items);
    }

    public function createRequest(Request $request): JsonResponse
    {
        $data = $request->validate(FreightQuotes::rules(), FreightQuotes::messages());
        $r = $this->quotes->createRequest($request->user(), $data);

        return response()->json($this->quotes->requestJson($r), 201);
    }

    public function showRequest(Request $request, QuoteRequest $quoteRequest): JsonResponse
    {
        abort_unless($quoteRequest->user_id === $request->user()->id, 404);

        return response()->json($this->quotes->requestJson($quoteRequest));
    }

    public function accept(Request $request, Quote $quote): JsonResponse
    {
        $quote = $this->quotes->accept($request->user(), $quote);

        return response()->json(['order' => $this->quotes->orderJson($quote), 'booking_id' => $quote->booking_id]);
    }

    public function refuse(Request $request, Quote $quote): JsonResponse
    {
        return response()->json($this->quotes->quoteJson($this->quotes->refuse($request->user(), $quote)));
    }

    public function orders(Request $request): JsonResponse
    {
        $orders = Quote::query()->whereNotNull('order_reference')
            ->whereHas('request', fn ($q) => $q->where('user_id', $request->user()->id))
            ->latest('accepted_at')->limit(100)->get()
            ->map(fn (Quote $q) => $this->quotes->orderJson($q));

        return response()->json(['data' => $orders]);
    }

    public function showOrder(Request $request, string $reference): JsonResponse
    {
        return response()->json($this->quotes->orderJson($this->order($request, $reference)));
    }

    public function cancelOrder(Request $request, string $reference): JsonResponse
    {
        return response()->json($this->quotes->orderJson($this->quotes->cancelOrder($request->user(), $this->order($request, $reference))));
    }

    public function claims(Request $request): JsonResponse
    {
        return response()->json(['data' => Claim::query()->where('user_id', $request->user()->id)->latest()->get()]);
    }

    public function openClaim(Request $request): JsonResponse
    {
        $data = $request->validate([
            'order_reference' => ['required', 'string'],
            'reason' => ['required', 'in:'.implode(',', array_keys(Claim::REASONS))],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
        $claim = $this->quotes->openClaim($request->user(), $this->order($request, $data['order_reference']), $data);

        return response()->json($claim, 201);
    }

    private function order(Request $request, string $reference): Quote
    {
        $quote = Quote::query()->where('order_reference', $reference)->with('request')->firstOrFail();
        abort_unless($quote->request->user_id === $request->user()->id, 404);

        return $quote;
    }
}
