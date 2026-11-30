<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Quotation;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function submitBalancePayment(Request $request, $order_id)
    {
        $client = $request->user()->businessClient;
        $order = Order::findOrFail($order_id);

        if (! $client || (int) $order->client_id !== (int) $client->client_id) {
            return response()->json(['message' => 'This order does not belong to you.'], 403);
        }
        if ($order->status !== 'ready_for_pickup') {
            return response()->json(['message' => 'The balance can only be paid once the order is ready for pickup.'], 422);
        }
        if ($order->balance_payment_verified_at) {
            return response()->json(['message' => 'The balance payment has already been verified.'], 422);
        }

        $validated = $request->validate([
            'payment_method' => 'required|in:bank_transfer',
            'proof' => 'required|image|max:5120',
        ]);

        $order->update([
            'balance_payment_method' => $validated['payment_method'],
            'balance_payment_proof_path' => $request->file('proof')->store('balance-payment-proofs', 'public'),
            'balance_payment_submitted_at' => now(),
        ]);

        \App\Services\NotificationService::sendToRoles(['sales_agent', 'admin'], 'payment', 'Balance Payment Submitted', "Balance proof was submitted for Order #{$order->order_id}.", ['order_id' => $order->order_id]);

        return response()->json(['message' => 'Balance payment proof submitted for Sales verification.', 'order' => $order->fresh()]);
    }
    public function store(Request $request)
    {
        // 1. Validate incoming approval payload
        $request->validate([
            'quotation_id' => 'required|exists:quotations,quotation_id',
            // FIXED: business_clients' primary key is client_id, not
            // business_client_id - the old rule referenced a column that
            // doesn't exist, so this validation could never pass.
            'client_id' => 'required|exists:business_clients,client_id',
            'items' => 'required|array',
            'items.*.product_id' => 'required|exists:products,product_id',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.unit_price' => 'required|numeric',
        ]);

        DB::beginTransaction();

        try {
            // 2. Fetch quotation and verify status
            $quotation = Quotation::findOrFail($request->quotation_id);

            // 3. Create the parent Order record
            $isRush = (bool) ($quotation->is_rush ?? ($quotation->product_specification['is_rush'] ?? false));
            $order = Order::create([
                // FIXED: matches Order's own $fillable ('client_id'), and
                // the real column on the orders table.
                'client_id' => $request->client_id,
                'quotation_id' => $quotation->quotation_id,
                'total_amount' => $quotation->total_amount,
                'priority' => $isRush ? 'rush' : 'normal',
                'estimated_completion_date' => $isRush ? now()->addDays(4)->toDateString() : now()->addDays(14)->toDateString(),
                // Orders begin only after payment approval, so the first
                // fulfillment stage is Approved.
                'status' => 'approved',
            ]);

            // 4. Process items and update warehouse stock
            foreach ($request->items as $item) {
                // Attach item to order
                OrderItem::create([
                    'order_id' => $order->order_id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                ]);

                // Deduct stock: Check if item is a composite finished product with BOM recipe
                $productType = \App\Models\ProductType::with('recipes.rawMaterial')->find($item['product_id']);
                if ($productType && $productType->recipes->isNotEmpty()) {
                    foreach ($productType->recipes as $recipe) {
                        $requiredQty = (float) $recipe->quantity_per_unit * (float) $item['quantity'];
                        $rawMaterial = $recipe->rawMaterial;
                        if ($rawMaterial) {
                            if ((float) $rawMaterial->stock_quantity < $requiredQty) {
                                throw new \Exception("Insufficient stock for raw material: {$rawMaterial->name}. Needed: {$requiredQty} {$rawMaterial->unit_of_measure}, Available: {$rawMaterial->stock_quantity} {$rawMaterial->unit_of_measure}");
                            }
                            $rawMaterial->decrement('stock_quantity', $requiredQty);
                        }
                    }
                } else {
                    $product = Product::find($item['product_id']);
                    if ($product) {
                        if ($product->stock_quantity < $item['quantity']) {
                            throw new \Exception("Insufficient stock for: {$product->name}");
                        }
                        $product->decrement('stock_quantity', $item['quantity']);
                    }
                }
            }

            // 5. Update quotation status
            // FIXED: 'Approved' isn't in the quotations.status enum
            // (draft, sent, accepted, rejected).
            $quotation->update(['status' => 'accepted']);

            DB::commit();

            // Automated customer email notification (consolidated into 1 email to prevent spam)
            \App\Services\CustomerEmailNotificationService::sendOrderConfirmedAndApproved($order, (float) ($order->initial_payment_amount ?? 0));

            return response()->json([
                'message' => 'Order successfully created and inventory updated.',
                'order_id' => $order->order_id
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();

            return response()->json([
                'error' => 'Order processing failed.',
                'details' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Return all orders that belong to the authenticated customer's
     * business client profile. Used by the mobile Orders screen.
     */
    public function myOrders(Request $request)
    {
        $user   = $request->user();
        $client = $user->businessClient;

        if (! $client) {
            return response()->json([]);
        }

        $orders = Order::with([
            'quotation.inquiry.customizations',
            'latestProductionSchedule',
            'deliveryBatches',
        ])
        ->where('client_id', $client->client_id)
        ->orderByDesc('created_at')
        ->get()
        ->map(function ($order) {
            $firstCust = $order->quotation?->inquiry?->customizations?->first();
            $brandName = null;
            if ($firstCust && $firstCust->client_notes) {
                if (preg_match('/Brand:\s*([^|]+)/i', $firstCust->client_notes, $matches)) {
                    $brandName = trim($matches[1]);
                }
            }

            $schedule = $order->latestProductionSchedule;

            return [
                'order_id'                     => $order->order_id,
                'brand_name'                   => $brandName,
                'status'                       => $order->status,
                'priority'                     => $order->priority ?? 'normal',
                'estimated_completion_date'    => $order->estimated_completion_date?->format('Y-m-d'),
                'estimated_delivery_date'      => $order->estimated_delivery_date?->format('Y-m-d'),
                'status_remarks'               => $order->status_remarks,
                'total_amount'                 => $order->total_amount,
                'initial_payment_amount'       => $order->initial_payment_amount,
                'initial_payment_verified_at'  => $order->initial_payment_verified_at,
                'balance_payment_amount'       => $order->balance_payment_amount,
                'balance_payment_submitted_at' => $order->balance_payment_submitted_at,
                'balance_payment_verified_at'  => $order->balance_payment_verified_at,
                'payment_method'               => $order->quotation?->payment_method,
                'payment_submitted_at'         => $order->quotation?->payment_submitted_at,
                'payment_proof_url'            => $order->quotation?->payment_proof_path
                    ? asset('storage/' . $order->quotation->payment_proof_path)
                    : null,
                'courier_name'                 => $order->courier_name,
                'courier_tracking_number'      => $order->courier_tracking_number,
                'production_schedule'          => $schedule ? [
                    'schedule_id'           => $schedule->schedule_id,
                    'batch_code'            => $schedule->batch_code,
                    'production_start_date' => $schedule->production_start_date?->format('Y-m-d'),
                    'target_end_date'       => $schedule->target_end_date?->format('Y-m-d'),
                    'actual_start_date'     => $schedule->actual_start_date?->format('Y-m-d'),
                    'actual_end_date'       => $schedule->actual_end_date?->format('Y-m-d'),
                    'planned_quantity'      => $schedule->planned_quantity,
                    'production_status'     => $schedule->production_status,
                ] : null,
                'delivery_batches'             => $order->deliveryBatches->map(fn ($b) => [
                    'batch_id'         => $b->batch_id,
                    'batch_number'     => $b->batch_number,
                    'quantity'         => $b->quantity,
                    'fulfillment_type' => $b->fulfillment_type,
                    'delivery_status'  => $b->delivery_status,
                    'scheduled_date'   => $b->scheduled_date?->format('Y-m-d'),
                    'dispatched_at'    => $b->dispatched_at,
                    'delivered_at'     => $b->delivered_at,
                    'courier_name'     => $b->courier_name,
                    'tracking_number'  => $b->tracking_number,
                    'remarks'          => $b->remarks,
                ])->values(),
                'timeline' => array_values(array_filter([
                    $order->initial_payment_verified_at ? ['label' => 'Initial payment verified', 'at' => $order->initial_payment_verified_at] : null,
                    ($order->production_started_at || in_array($order->status, ['in_production', 'packed', 'ready_for_pickup', 'for_delivery', 'delivered', 'completed'], true))
                        ? ['label' => 'In production', 'at' => $order->production_started_at ?? $order->updated_at] : null,
                    ($order->packed_at || in_array($order->status, ['packed', 'ready_for_pickup', 'for_delivery', 'delivered', 'completed'], true))
                        ? ['label' => 'Packed', 'at' => $order->packed_at ?? $order->updated_at] : null,
                    ($order->ready_for_pickup_at || in_array($order->status, ['ready_for_pickup', 'for_delivery', 'delivered', 'completed'], true))
                        ? ['label' => 'Ready for pickup', 'at' => $order->ready_for_pickup_at ?? $order->updated_at] : null,
                    $order->balance_payment_verified_at ? ['label' => 'Balance payment verified', 'at' => $order->balance_payment_verified_at] : null,
                    ($order->dispatched_at || in_array($order->status, ['for_delivery', 'delivered', 'completed'], true))
                        ? ['label' => 'Dispatched / Released', 'at' => $order->dispatched_at ?? $order->updated_at] : null,
                    ($order->completed_at || $order->status === 'completed')
                        ? ['label' => 'Completed', 'at' => $order->completed_at ?? $order->updated_at] : null,
                ])),
                'internal_tracking_number' => $order->internal_tracking_number,
                'created_at'               => $order->created_at,
                'item_details'             => $order->quotation?->item_details,
                'valid_until'              => $order->quotation?->valid_until,
                'product_specification'    => $order->quotation?->product_specification,
                'inquiry_id'               => $order->quotation?->inquiry?->inquiry_id,
                'customizations'           => $order->quotation?->inquiry?->customizations
                    ?->map(fn ($c) => [
                        'selected_package'          => $c->selected_package,
                        'packaging_type'            => $c->packaging_type,
                        'packaging_finish'          => $c->packaging_finish,
                        'serving_size'              => $c->serving_size,
                        'requested_ingredient_note' => $c->requested_ingredient_note,
                        'design_file_path'          => $c->design_file_path ? asset('storage/' . $c->design_file_path) : null,
                        'client_notes'              => $c->client_notes,
                    ])->values() ?? [],
            ];
        })->values();

        return response()->json($orders);
    }

    /**
     * Allow a client to submit or update their Brand Name, Logo/Artwork, or
     * label/customization design request AFTER paying (while order is active).
     * POST /api/orders/{order_id}/design-update
     */
    public function submitDesignUpdate(Request $request, $order_id)
    {
        $request->validate([
            'brand_name'   => ['nullable', 'string', 'max:150'],
            'design_notes' => ['nullable', 'string', 'max:2000'],
            'design'       => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        if (! $request->filled('brand_name') && ! $request->filled('design_notes') && ! $request->hasFile('design')) {
            return response()->json([
                'message' => 'Please enter a brand name, design request notes, or attach a logo image.',
            ], 422);
        }

        $client = $request->user()->businessClient;
        if (! $client) {
            return response()->json(['message' => 'Business client profile not found.'], 422);
        }

        $order = Order::with(['quotation.inquiry.customizations', 'client'])
            ->where('order_id', $order_id)
            ->where('client_id', $client->client_id)
            ->firstOrFail();

        if (in_array($order->status, ['completed', 'cancelled', 'delivered'], true)) {
            return response()->json([
                'message' => 'Design updates are no longer allowed once an order is delivered, completed, or cancelled.',
            ], 422);
        }

        $customization = $order->quotation?->inquiry?->customizations?->first();
        if (! $customization && $order->quotation?->inquiry) {
            $customization = \App\Models\InquiryCustomization::create([
                'inquiry_id'         => $order->quotation->inquiry->inquiry_id,
                'customization_type' => 'Post-Payment Brand & Design Request',
                'packaging_type'     => 'Standard',
            ]);
        }

        $designUrl = null;
        if ($customization) {
            $updates = [];

            if ($request->hasFile('design')) {
                $path = $request->file('design')->store('inquiry-designs', 'public');
                $updates['design_file_path'] = $path;
                $designUrl = asset('storage/' . $path);
            }

            $existingNotes = trim((string) ($customization->client_notes ?? ''));
            $brandName = trim((string) $request->input('brand_name', ''));
            $designNotes = trim((string) $request->input('design_notes', ''));

            if ($brandName !== '') {
                if (preg_match('/(^|\|\s*)Brand:\s*[^|]+/i', $existingNotes)) {
                    $existingNotes = preg_replace('/(^|\|\s*)Brand:\s*[^|]+/i', '$1Brand: ' . $brandName, $existingNotes, 1);
                } else {
                    $existingNotes = $existingNotes !== '' ? $existingNotes . ' | Brand: ' . $brandName : 'Brand: ' . $brandName;
                }
            }

            if ($designNotes !== '') {
                $entry = 'Post-Payment Design Request (' . now()->format('M d, Y') . '): ' . $designNotes;
                $existingNotes = $existingNotes !== '' ? $existingNotes . ' | ' . $entry : $entry;
            }

            if ($existingNotes !== '') {
                $updates['client_notes'] = $existingNotes;
            }

            if (! empty($updates)) {
                $customization->update($updates);
            }
        }

        $clientName = $client->business_name ?: $request->user()->full_name;
        $summaryParts = array_filter([
            $request->filled('brand_name') ? 'Brand: ' . trim($request->input('brand_name')) : null,
            $request->hasFile('design') ? 'Logo/Artwork uploaded' : null,
            $request->filled('design_notes') ? 'Design notes updated' : null,
        ]);

        NotificationService::sendToRoles(
            ['sales_agent', 'order_manager', 'product_controller', 'admin'],
            'order',
            "Post-Payment Design Update — Order #{$order->order_id}",
            "{$clientName} submitted brand/logo details (" . implode(', ', $summaryParts) . ").",
            [
                'order_id'   => $order->order_id,
                'inquiry_id' => $order->quotation?->inquiry?->inquiry_id,
            ]
        );

        return response()->json([
            'message'      => 'Your brand name, logo, and design request have been sent to Sales and Production.',
            'design_url'   => $designUrl ?? ($customization?->design_file_path ? asset('storage/' . $customization->design_file_path) : null),
            'brand_name'   => $request->filled('brand_name') ? trim($request->input('brand_name')) : null,
            'client_notes' => $customization?->client_notes,
        ]);
    }
}
