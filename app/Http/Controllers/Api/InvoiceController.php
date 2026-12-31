<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInvoiceRequest;
use App\Http\Requests\UpdateInvoiceRequest;
use App\Http\Resources\InvoiceResource;
use App\Models\Invoice;
use App\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class InvoiceController extends Controller
{
    //Here is the complete app/Http/Controllers/Api/InvoiceController.php aligned with your api/v1/invoices endpoints, InvoiceService, StoreInvoiceRequest, UpdateInvoiceRequest, and InvoiceResource:


    public function __construct(private readonly InvoiceService $invoiceService) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Invoice::query()
            ->where('user_id', $request->user()->id)
            ->with(['client', 'items.product', 'taxes']);

        if ($request->filled('status')) {
            $query->where('status', (string) $request->string('status'));
        }

        if ($request->filled('search')) {
            $escaped = addcslashes((string) $request->string('search'), '%_\\');
            $term = '%'.$escaped.'%';
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', $term)
                    ->orWhere('notes', 'like', $term)
                    ->orWhereHas('client', fn ($cq) => $cq->where('name', 'like', $term));
            });
        }

        $sortBy = in_array($request->get('sort'), ['date', 'due_date', 'created_at', 'id'], true)
            ? $request->get('sort')
            : 'date';
        $direction = $request->get('direction') === 'asc' ? 'asc' : 'desc';

        $invoices = $query->orderBy($sortBy, $direction)->paginate($request->integer('per_page', 15));

        $invoices->getCollection()->transform(
            fn (Invoice $invoice) => $this->invoiceService->hydrateRelations($invoice)
        );

        return InvoiceResource::collection($invoices);
    }

    public function store(StoreInvoiceRequest $request): JsonResponse
    {
        $invoice = $this->invoiceService->create($request->user(), $request->validated());

        return (new InvoiceResource($invoice))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Request $request, Invoice $invoice): InvoiceResource
    {
        abort_unless((int) $invoice->user_id === (int) $request->user()->id, Response::HTTP_FORBIDDEN);

        $this->invoiceService->hydrateRelations($invoice);

        return new InvoiceResource($invoice);
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice): InvoiceResource
    {
        abort_unless((int) $invoice->user_id === (int) $request->user()->id, Response::HTTP_FORBIDDEN);

        $updated = $this->invoiceService->update($invoice, $request->validated());

        return new InvoiceResource($updated);
    }

    public function destroy(Request $request, Invoice $invoice): Response
    {
        abort_unless((int) $invoice->user_id === (int) $request->user()->id, Response::HTTP_FORBIDDEN);

        $this->invoiceService->delete($invoice);

        return response()->noContent();
    }
}