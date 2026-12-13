<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\PlatformActivity;
use App\Models\ProductRequest;
use App\Support\Products;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Customers' requests to add or drop a Short product, in the staff console. Any staff member can view; operations
 * staff with billing rights record or end the agreement on the company's page, then mark the request handled here.
 */
class ProductRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', Rule::in([ProductRequest::OPEN, ProductRequest::HANDLED, ProductRequest::WITHDRAWN, 'all'])]]);
        $status = $data['status'] ?? ProductRequest::OPEN;

        $requests = ProductRequest::query()->with(['company:id,name', 'requester:id,name', 'handler:id,name'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->orderByDesc('created_at')->limit(200)->get();

        return response()->json([
            'data' => $requests->map(fn (ProductRequest $productRequest): array => [
                ...$productRequest->summary(),
                'company_id' => $productRequest->company_id,
                'company' => $productRequest->company?->name,
            ])->values(),
            'open_count' => ProductRequest::query()->open()->count(),
            'products' => Products::ALL,
            'can_manage' => auth()->user()->canManageBilling(),
        ]);
    }

    public function handle(Request $request, ProductRequest $productRequest): JsonResponse
    {
        abort_unless($productRequest->status === ProductRequest::OPEN, 422, 'Only open requests can be marked handled.');
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        $productRequest->forceFill([
            'status' => ProductRequest::HANDLED, 'handled_by' => $request->user()->id, 'handled_at' => now(), 'handled_note' => $data['note'] ?? null,
        ])->save();

        $company = $productRequest->company;
        $name = Products::ALL[$productRequest->product];
        PlatformActivity::record('product.request_handled', "{$company->name}: request to {$productRequest->action} {$name} handled", $company->id, properties: [
            'request_id' => $productRequest->id, 'note' => $data['note'] ?? null,
        ]);
        // The company sees in its own history that Short Teams dealt with the request.
        ActivityLog::query()->create([
            'company_id' => $company->id,
            'actor_user_id' => $request->user()->id,
            'action' => 'product.request_handled',
            'subject_type' => 'product_request',
            'subject_id' => $productRequest->id,
            'description' => "Short Teams handled the request to {$productRequest->action} {$name}",
            'properties' => ['product' => $productRequest->product],
        ]);

        return response()->json(['message' => 'Request marked handled.', 'request' => $productRequest->load(['requester:id,name', 'handler:id,name'])->summary()]);
    }
}
