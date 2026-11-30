<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ClientPackagingBalance;
use App\Models\Inquiry;
use App\Models\InquiryFollowup;
use App\Models\ConversationArchive;
use App\Models\Order;
use App\Models\Quotation;
use App\Models\ProductPackage;
use App\Services\NotificationService;
use App\Services\FollowUpReminderService;
use App\Services\QuotationSpecificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SalesAgentController extends Controller
{
    /**
     * Show the inquiries list page.
     * Visible to: sales_agent, admin.
     */
    public function inquiries(Request $request): Response
    {
        app(FollowUpReminderService::class)->sendDueReminders();
        Quotation::expireOverdue();

        $archiveQuery = ConversationArchive::where('user_id', $request->user('web')->user_id);
        $archivedCustomerIds = (clone $archiveQuery)
            ->whereNotNull('customer_user_id')
            ->pluck('customer_user_id');
        $legacyArchivedInquiryIds = (clone $archiveQuery)
            ->whereNull('customer_user_id')
            ->pluck('inquiry_id');

        $inquiries = Inquiry::with([
            'client.user',       // business name + contact info
            'customizations',    // packaging specs
            'quotation.order',   // quotation & order details
            'packagingBalance.inquiries' => fn ($query) => $query
                ->with('quotation.order')
                ->whereIn('inquiry_type', ['reorder_batch', 'packaging_replenishment'])
                ->orderByDesc('created_at'),
            'productRequestReview.suggestedVariant.productType',
            'productRequestReview.suggestedPackaging',
            'followUps.creator',
            'statusLogs.actor',
        ])
        ->whereNotIn('inquiry_id', $legacyArchivedInquiryIds)
        ->when($archivedCustomerIds->isNotEmpty(), fn ($query) => $query->whereHas(
            'client',
            fn ($clientQuery) => $clientQuery->whereNotIn('user_id', $archivedCustomerIds)
        ))
        ->orderByDesc('created_at')
        ->get();

        return Inertia::render('sales/inquiries', [
            'inquiries' => $inquiries,
        ]);
    }

    /** Schedule and record the next action for an active lead. */
    public function storeFollowUp(Request $request, int $inquiryId)
    {
        $data = $request->validate([
            'follow_up_date' => ['required', 'date', 'after_or_equal:now'],
            'note' => ['required', 'string', 'max:2000'],
        ]);

        $inquiry = Inquiry::findOrFail($inquiryId);
        if (in_array($inquiry->status, ['converted', 'cancelled', 'lost'], true) || $inquiry->cancelled_at) {
            return back()->withErrors(['follow_up' => 'Follow-ups can only be scheduled for active leads.']);
        }

        $prevStatus = $inquiry->status;

        InquiryFollowup::create([
            'inquiry_id'     => $inquiry->inquiry_id,
            'created_by'     => $request->user('web')->user_id,
            'follow_up_date' => $data['follow_up_date'],
            'note'           => $data['note'],
        ]);

        if ($prevStatus !== 'follow_up') {
            $inquiry->update([
                'status'         => 'follow_up',
                'status_remarks' => $data['note'],
            ]);
            $inquiry->recordStatusChange($prevStatus, 'follow_up', 'Follow-up Scheduled', $data['note'], $request->user('web')->user_id);
        }

        return back()->with('success', 'Follow-up scheduled and lead moved to Follow-up.');
    }

    /**
     * Allow Sales Agent / Admin to update lead status, cancel a lead, or mark a lead as Lost
     * with structured lost reasons and remarks.
     * PATCH /inquiries/{inquiry_id}/status
     */
    public function updateLeadStatus(Request $request, int $inquiryId)
    {
        $validated = $request->validate([
            'status'  => ['required', 'in:new,in_review,for_quotation,follow_up,quotation_sent,lost,cancelled'],
            'reason'  => ['nullable', 'string', 'max:120'],
            'remarks' => ['required', 'string', 'max:2000'],
        ]);

        $inquiry = Inquiry::with(['client.user', 'quotation'])->findOrFail($inquiryId);

        if ($inquiry->status === 'converted') {
            return back()->withErrors(['status' => 'Converted leads that already have an order cannot be modified here.']);
        }

        if ($inquiry->cancelled_at || $inquiry->status === 'cancelled') {
            return back()->withErrors(['status' => 'Cancelled inquiries are locked and cannot be modified.']);
        }

        $targetStatus = $validated['status'];
        $reasonText = trim((string) ($validated['reason'] ?? ''));

        $prevStatus = $inquiry->cancelled_at ? 'cancelled' : $inquiry->status;
        $actorId = $request->user('web')->user_id;

        $updates = [
            'status'         => $targetStatus,
            'status_remarks' => $validated['remarks'],
        ];

        if ($targetStatus === 'cancelled') {
            $updates['cancelled_at'] = now();
            $updates['cancellation_reason'] = $reasonText !== ''
                ? $reasonText . ($validated['remarks'] ? " — {$validated['remarks']}" : '')
                : $validated['remarks'];
            $updates['cancelled_by'] = $actorId;
        } elseif ($targetStatus === 'lost') {
            $updates['lost_at'] = now();
            $updates['lost_reason'] = $reasonText !== '' ? $reasonText : mb_substr($validated['remarks'], 0, 100);
            $updates['cancellation_reason'] = $reasonText !== ''
                ? $reasonText . ($validated['remarks'] ? " — {$validated['remarks']}" : '')
                : $validated['remarks'];
            $updates['cancelled_by'] = $actorId;
        } else {
            // Re-opening a lead clears cancellation/lost timestamps
            $updates['cancelled_at'] = null;
            $updates['lost_at'] = null;
        }

        $inquiry->update($updates);
        $inquiry->recordStatusChange($prevStatus, $targetStatus, $reasonText !== '' ? $reasonText : null, $validated['remarks'], $actorId);

        if (in_array($targetStatus, ['cancelled', 'lost'], true)) {
            if ($inquiry->quotation && $inquiry->quotation->status === 'sent') {
                $inquiry->quotation->update(['status' => 'rejected']);
                \App\Services\InventoryService::releaseQuotationReservations(
                    $inquiry->quotation,
                    'released',
                    "Inquiry marked {$targetStatus}"
                );
            }
            if ($inquiry->client_id) {
                \App\Services\ClientRiskService::evaluateClient((int) $inquiry->client_id);
            }
        }

        if ($targetStatus === 'cancelled' && $inquiry->client?->user) {
            NotificationService::send(
                $inquiry->client->user->user_id,
                'inquiry',
                "Inquiry #{$inquiry->inquiry_id} Cancelled",
                "Your inquiry was cancelled by Sales. Remarks: {$validated['remarks']}",
                ['inquiry_id' => $inquiry->inquiry_id]
            );
        } elseif ($targetStatus === 'in_review' && $inquiry->client?->user) {
            NotificationService::send(
                $inquiry->client->user->user_id,
                'inquiry',
                "Inquiry #{$inquiry->inquiry_id} is In Review",
                'Our Sales team is currently reviewing your inquiry details.',
                ['inquiry_id' => $inquiry->inquiry_id]
            );
        }

        return back()->with('success', "Lead #{$inquiry->inquiry_id} updated to " . ucwords(str_replace('_', ' ', $targetStatus)) . '.');
    }

    /**
     * Manually flag or unflag a business client as a nuisance / high-risk client.
     * POST /clients/{client_id}/toggle-nuisance
     */
    public function toggleNuisanceClient(Request $request, int $clientId)
    {
        $validated = $request->validate([
            'is_flagged' => ['required', 'boolean'],
            'reason'     => ['nullable', 'string', 'max:500'],
        ]);

        $client = \App\Models\BusinessClient::findOrFail($clientId);

        if ($validated['is_flagged']) {
            $reason = trim((string) ($validated['reason'] ?? '')) ?: 'Flagged by Sales for repeated cancellations / nuisance inquiries.';
            $client->update([
                'is_flagged_nuisance' => true,
                'nuisance_reason'     => $reason,
                'nuisance_flagged_at' => now(),
                'nuisance_flagged_by' => $request->user('web')?->user_id,
            ]);
            return back()->with('success', "{$client->business_name} has been flagged as a Nuisance Client.");
        }

        $client->update([
            'is_flagged_nuisance' => false,
            'nuisance_reason'     => null,
            'nuisance_flagged_at' => null,
            'nuisance_flagged_by' => null,
        ]);

        return back()->with('success', "Nuisance flag removed for {$client->business_name}.");
    }

    /** Return JSON breakdown of a client's nuisance flag reason and strike incidents. */
    public function clientRiskDetails(int $clientId)
    {
        $details = \App\Services\ClientRiskService::detailedBreakdown($clientId);
        if (! $details) {
            abort(404);
        }

        return response()->json($details);
    }

    /** Keep a completed follow-up in the lead history. */
    public function completeFollowUp(Request $request, int $followUpId)
    {
        $data = $request->validate([
            'completion_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $followUp = InquiryFollowup::findOrFail($followUpId);
        if ($followUp->completed_at) {
            return back()->with('success', 'Follow-up was already completed.');
        }

        $followUp->update([
            'completed_at' => now(),
            'completion_note' => $data['completion_note'] ?? null,
        ]);

        // The next status comes from the workflow, not a manual selection.
        // If a quote exists, Sales is waiting on the customer's response;
        // otherwise the lead is ready for quotation.
        $inquiry = $followUp->inquiry;
        if ($inquiry?->status === 'follow_up') {
            $nextStatus = $inquiry->quotation()->exists() ? 'quotation_sent' : 'for_quotation';
            $inquiry->update([
                'status'         => $nextStatus,
                'status_remarks' => $data['completion_note'] ?? 'Follow-up completed.',
            ]);
            $inquiry->recordStatusChange('follow_up', $nextStatus, 'Follow-up Completed', $data['completion_note'] ?? null, $request->user('web')->user_id);
        }

        return back()->with('success', 'Follow-up marked complete.');
    }

    public function archivedChats(Request $request): Response
    {
        $archives = ConversationArchive::with(['customer.businessClient', 'inquiry.client.user', 'inquiry.customizations'])
            ->where('user_id', $request->user('web')->user_id)
            ->latest('archived_at')
            ->get();

        $archives->each(function (ConversationArchive $archive) {
            $clientId = $archive->inquiry?->client_id;
            $archive->setAttribute('inquiry_count', $clientId ? Inquiry::where('client_id', $clientId)->count() : 0);
        });

        return Inertia::render('sales/archived-chats', ['archives' => $archives]);
    }

    /**
     * Show the quotation creation form.
     * Pre-selects the inquiry if ?inquiry_id= is in the URL.
     */
    public function createQuotation(Request $request): Response
    {
        // Pass leads ready for quotation that have been reviewed by the Product Controller
        // and do not yet have a quotation, so the sales agent can pick one from a dropdown.
        $pendingInquiries = Inquiry::with(['client.user', 'customizations', 'packagingBalance', 'productRequestReview.suggestedVariant.productType', 'productRequestReview.suggestedVariant.currentMoq', 'productRequestReview.suggestedPackaging'])
            ->whereIn('status', ['new', 'for_quotation', 'follow_up'])
            ->whereDoesntHave('quotation')
            ->whereHas('productRequestReview', function ($query) {
                $query->whereIn('status', ['available', 'alternative']);
            })
            ->orderByDesc('created_at')
            ->get();

        return Inertia::render('sales/quotations/create', [
            'pendingInquiries'    => $pendingInquiries,
            'selectedInquiryId'   => $request->integer('inquiry_id') ?: null,
            'packageCatalog'      => ProductPackage::where('is_active', true)->orderBy('product_type_id')->orderBy('name')->get(),
        ]);
    }

    /**
     * Store a new quotation and mark the linked lead as quotation sent.
     */
    public function storeQuotation(Request $request)
    {
        $validated = $request->validate([
            'inquiry_id'             => 'required|exists:inquiries,inquiry_id',
            'total_amount'           => 'required|numeric|min:0',
            'initial_payment_amount' => 'nullable|numeric|min:0',
            'balance_payment_amount' => 'nullable|numeric|min:0',
            'valid_until'            => 'nullable|date|after_or_equal:today',
            'item_details'           => 'nullable|string',
            'is_rush'                => 'nullable|boolean',
            'rush_fee'               => 'nullable|numeric|min:0',
            'hold_stock'             => 'nullable|boolean',
        ]);

        $inquiry = Inquiry::with(['client.user', 'customizations', 'packagingBalance', 'productRequestReview'])->findOrFail($validated['inquiry_id']);

        if (!$inquiry->productRequestReview || !in_array($inquiry->productRequestReview->status, ['available', 'alternative'], true)) {
            return back()->withErrors(['inquiry_id' => 'The inquiry must be reviewed by the Product Controller before a quotation can be created.']);
        }

        $totalAmount = round((float) $validated['total_amount'], 2);
        $initialAmount = isset($validated['initial_payment_amount']) && $validated['initial_payment_amount'] !== ''
            ? round((float) $validated['initial_payment_amount'], 2)
            : null;
        $balanceAmount = isset($validated['balance_payment_amount']) && $validated['balance_payment_amount'] !== ''
            ? round((float) $validated['balance_payment_amount'], 2)
            : null;

        if ($initialAmount === null || $balanceAmount === null) {
            if ($inquiry->inquiry_type === 'reorder_batch') {
                // Repeat-batch reorder: production cost only, 100% before production, ₱0 before pickup.
                $initialAmount = $initialAmount ?? $totalAmount;
                $balanceAmount = $balanceAmount ?? round(max(0, $totalAmount - $initialAmount), 2);
            } elseif ($inquiry->inquiry_type === 'packaging_replenishment' && $inquiry->packagingBalance) {
                // Packaging replenishment: packaging cost (excluding cylinder) before production, production cost before pickup.
                $packCost = $inquiry->packagingBalance->packagingReplenishmentCost();
                $initialAmount = $initialAmount ?? min($packCost, $totalAmount);
                $balanceAmount = $balanceAmount ?? round(max(0, $totalAmount - $initialAmount), 2);
            } else {
                $selectedSlug = $inquiry->customizations->first()?->selected_package;
                $package = $selectedSlug
                    ? ProductPackage::where('slug', $selectedSlug)->where('is_active', true)->first()
                    : null;

                if ($package && strtolower((string) $package->slug) === 'starter') {
                    // Starter Package supports selectable MOQ (100–500 pouches) at 50% before production / 50% before pickup.
                    $initialAmount = $initialAmount ?? round($totalAmount / 2, 2);
                    $balanceAmount = $balanceAmount ?? round(max(0, $totalAmount - $initialAmount), 2);
                } elseif ($package && $package->before_production_amount !== null) {
                    $defaultInitial = round((float) $package->before_production_amount, 2);
                    $initialAmount = $initialAmount ?? min($defaultInitial, $totalAmount);
                    $balanceAmount = $balanceAmount ?? round(max(0, $totalAmount - $initialAmount), 2);
                } else {
                    $initialAmount = $initialAmount ?? round($totalAmount / 2, 2);
                    $balanceAmount = $balanceAmount ?? round($totalAmount - $initialAmount, 2);
                }
            }
        }

        if (abs(($initialAmount + $balanceAmount) - $totalAmount) > 0.01) {
            return back()->withErrors([
                'initial_payment_amount' => 'Before production and before pickup amounts must add up to the total amount.',
            ]);
        }

        $isRush = $request->boolean('is_rush');
        $rushFee = $isRush ? round((float) ($request->input('rush_fee') ?: 0), 2) : 0.0;
        $holdStock = $request->has('hold_stock') ? $request->boolean('hold_stock') : true;
        $spec = QuotationSpecificationService::forInquiry($inquiry);
        $spec['is_rush'] = $isRush;
        $spec['rush_fee'] = $rushFee;

        $quotation = null;
        $holdResult = ['reserved' => false, 'items' => [], 'expires_at' => null];

        try {
            DB::transaction(function () use ($validated, $totalAmount, $initialAmount, $balanceAmount, $isRush, $rushFee, $holdStock, $spec, $inquiry, $request, &$quotation, &$holdResult) {
                $quotation = Quotation::create([
                    'inquiry_id'             => $validated['inquiry_id'],
                    'total_amount'           => $totalAmount,
                    'initial_payment_amount' => $initialAmount,
                    'balance_payment_amount' => $balanceAmount,
                    'is_rush'                => $isRush,
                    'rush_fee'               => $rushFee,
                    'valid_until'            => $validated['valid_until'] ?? ($isRush ? now()->addDays(3)->toDateString() : now()->addDays(7)->toDateString()),
                    'item_details'           => $validated['item_details'] ?? null,
                    'product_specification'  => $spec,
                    'status'                 => 'sent',
                ]);

                if ($holdStock) {
                    $holdResult = \App\Services\InventoryService::reserveForQuotation($quotation, 48);
                }

                // Mark the lead as quotation sent once the client can review it.
                if ($inquiry) {
                    $prevStatus = $inquiry->status;
                    $inquiry->update(['status' => 'quotation_sent']);
                    $inquiry->recordStatusChange($prevStatus, 'quotation_sent', 'Quotation Prepared', "Quotation #{$quotation->quotation_id} sent (₱" . number_format($quotation->total_amount, 2) . ").", $request->user('web')?->user_id);
                }
            });
        } catch (\Throwable $e) {
            return back()
                ->withInput()
                ->with('error', $e->getMessage())
                ->withErrors(['hold_stock' => $e->getMessage()]);
        }

        if ($inquiry && $inquiry->client && $inquiry->client->user && $quotation) {
            NotificationService::send(
                $inquiry->client->user->user_id,
                'quotation',
                'New Quotation Received',
                "A quotation of ₱" . number_format($quotation->total_amount, 2) . " has been prepared for your inquiry.",
                [
                    'quotation_id' => $quotation->quotation_id,
                    'inquiry_id'   => $inquiry->inquiry_id,
                ]
            );
        }

        $holdNote = $holdResult['reserved']
            ? ' Required ingredients are held for 48 hours.'
            : '';

        return redirect()->route('inquiries.index')
            ->with('success', 'Quotation sent to client.' . $holdNote);
    }

    /**
     * List every quotation, with its inquiry/client info, so the Sales Agent
     * can see what's pending and act on it.
     */
    public function quotations(): Response
    {
        Quotation::expireOverdue();

        $quotations = Quotation::with([
            'inquiry.client.user',
            'inquiry.customizations',
            'inquiry.packagingBalance',
            'inquiry.productRequestReview.suggestedVariant.productType',
            'order',
            'inventoryReservations.product',
        ])
            ->orderByDesc('created_at')
            ->get()
            ->each(function (Quotation $q) {
                if ($q->status === 'sent') {
                    $q->setAttribute('accept_readiness', \App\Services\InventoryService::checkQuotationAcceptability($q));
                }
            });

        return Inertia::render('sales/quotations/index', [
            'quotations' => $quotations,
        ]);
    }

    public function verifyBalancePayment($id)
    {
        $order = Order::with('client.user')->findOrFail($id);
        if ($order->status !== 'ready_for_pickup' || ! $order->balance_payment_submitted_at) {
            return back()->withErrors(['status' => 'A submitted balance payment is required while the order is ready for pickup.']);
        }

        $order->update(['balance_payment_verified_at' => now()]);

        // Automated customer email for balance payment confirmation
        \App\Services\CustomerEmailNotificationService::sendPaymentReceived($order, 'balance', (float) ($order->balance_payment_amount ?? 0));

        if ($order->client?->user) {
            NotificationService::send($order->client->user->user_id, 'payment', 'Balance Payment Verified', "Your balance for Order #{$order->order_id} was verified. Your order is cleared for pickup or dispatch.", ['order_id' => $order->order_id]);
        }
        return redirect()->route('quotations.index')->with('success', "Balance payment for Order #{$order->order_id} verified. Pickup is now cleared.");
    }

    /**
     * Accept a quotation and create the matching Order — this is the
     * "Record Confirmed Order Details / Forward to Order Manager" step
     * from Figure 6.1.
     */
    public function acceptQuotation($id)
    {
        $quotation = Quotation::with(['inquiry.client.user', 'inquiry.customizations', 'inquiry.packagingBalance'])->findOrFail($id);

        if ($quotation->is_expired) {
            if ($quotation->status === 'sent') {
                $quotation->update(['status' => 'expired']);
                \App\Services\InventoryService::releaseQuotationReservations($quotation, 'expired', 'Quotation expired');
            }
            return back()->withErrors(['status' => 'This quotation has expired and cannot be accepted.']);
        }

        if ($quotation->status !== 'sent') {
            return back()->withErrors(['status' => 'Only a sent quotation can be accepted.']);
        }

        // The client must have submitted proof of payment before we create
        // an Order - this is what actually gates "Accept". Without this
        // check, a sales agent could accept (and forward to the Order
        // Manager) a quotation nobody has paid for yet.
        if (! $quotation->payment_submitted_at) {
            return back()->withErrors(['status' => 'The client has not submitted payment for this quotation yet.']);
        }

        $order = null;
        $deductedMaterials = [];

        try {
            DB::transaction(function () use ($quotation, &$order, &$deductedMaterials) {
                $totalAmount = round((float) $quotation->total_amount, 2);
                $initialAmount = $quotation->initial_payment_amount !== null
                    ? round((float) $quotation->initial_payment_amount, 2)
                    : round($totalAmount / 2, 2);
                $balanceAmount = $quotation->balance_payment_amount !== null
                    ? round((float) $quotation->balance_payment_amount, 2)
                    : round(max(0, $totalAmount - $initialAmount), 2);

                $isRush = (bool) ($quotation->is_rush ?? ($quotation->product_specification['is_rush'] ?? false));

                $order = Order::create([
                    'client_id'                   => $quotation->inquiry->client->client_id,
                    'quotation_id'                => $quotation->quotation_id,
                    'total_amount'                => $totalAmount,
                    'initial_payment_amount'      => $initialAmount,
                    'initial_payment_verified_at' => now(),
                    'balance_payment_amount'      => $balanceAmount,
                    'balance_payment_verified_at' => $balanceAmount <= 0 ? now() : null,
                    'priority'                    => $isRush ? 'rush' : 'normal',
                    'estimated_completion_date'   => $isRush ? now()->addDays(4)->toDateString() : now()->addDays(14)->toDateString(),
                    'status'                      => 'approved', // matches Figure 6.3's first order stage
                ]);

                // Automatically deduct raw-material stock based on the product's BOM upon payment confirmation
                $deductedMaterials = \App\Services\InventoryService::deductOrderMaterials($order);

                $quotation->status = 'accepted';
                $quotation->save();
                $prevStatus = $quotation->inquiry->status;
                $quotation->inquiry->update(['status' => 'converted']);
                $quotation->inquiry->recordStatusChange($prevStatus, 'converted', 'Payment Verified', "Converted to Order #{$order->order_id}.", auth('web')->id());

                // Update or initialize per-client Gold/Elite stored packaging MOQ tracker
                $inquiry = $quotation->inquiry;
                if ($inquiry->inquiry_type === 'reorder_batch' && $inquiry->packagingBalance) {
                    $batchQty = (int) ($inquiry->reorder_batch_quantity ?: $inquiry->packagingBalance->batch_min_quantity);
                    $inquiry->packagingBalance->deductBatch($batchQty);
                } elseif ($inquiry->inquiry_type === 'packaging_replenishment' && $inquiry->packagingBalance) {
                    $batchQty = (int) ($inquiry->reorder_batch_quantity ?: $inquiry->packagingBalance->batch_min_quantity);
                    $inquiry->packagingBalance->replenish($batchQty, $order->order_id);
                } else {
                    $firstCust = $inquiry->customizations->first();
                    $selectedSlug = $firstCust?->selected_package;
                    $rules = ClientPackagingBalance::rulesForSlug($selectedSlug);
                    if ($rules) {
                        $brandName = $inquiry->client->business_name ?? 'Client Brand';
                        if ($firstCust?->client_notes && preg_match('/Brand:\s*([^|]+)/i', $firstCust->client_notes, $matches)) {
                            $brandName = trim($matches[1]);
                        }
                        $usedFirstBatch = $rules['batch_min_quantity'];
                        ClientPackagingBalance::create([
                            'client_id'            => $inquiry->client->client_id,
                            'source_order_id'      => $order->order_id,
                            'brand_name'           => $brandName,
                            'package_slug'         => strtolower($selectedSlug),
                            'total_pouches'        => $rules['total_pouches'],
                            'used_pouches'         => $usedFirstBatch,
                            'remaining_pouches'    => max(0, $rules['total_pouches'] - $usedFirstBatch),
                            'production_unit_cost' => $rules['production_unit_cost'],
                            'packaging_unit_cost'  => $rules['packaging_unit_cost'],
                            'batch_min_quantity'   => $rules['batch_min_quantity'],
                            'cylinder_paid'        => true,
                            'expires_at'           => now()->addYears(2),
                            'status'               => 'active',
                        ]);
                    }
                }
            });
        } catch (\Throwable $e) {
            return back()
                ->with('error', $e->getMessage())
                ->withErrors(['inventory' => $e->getMessage()]);
        }

        // Automated customer email notification (consolidated into 1 email to prevent spam)
        if ($order) {
            \App\Services\CustomerEmailNotificationService::sendOrderConfirmedAndApproved($order, (float) ($order->initial_payment_amount ?? 0));
        }

        // Notify client that payment was accepted and order created
        if ($quotation->inquiry?->client?->user) {
            NotificationService::send(
                $quotation->inquiry->client->user->user_id,
                'order',
                'Payment Verified & Order Created',
                "Your payment for Quotation #{$quotation->quotation_id} was confirmed. Order #{$order->order_id} is now approved!",
                [
                    'order_id'     => $order->order_id,
                    'quotation_id' => $quotation->quotation_id,
                ]
            );
        }

        // Notify order managers and admin about the new approved order
        NotificationService::sendToRoles(
            ['order_manager', 'admin'],
            'order',
            'New Confirmed Order',
            "Order #{$order->order_id} from " . ($quotation->inquiry->client->business_name ?? 'Client') . " is confirmed and ready for production.",
            [
                'order_id' => $order->order_id,
            ]
        );

        $deductNote = ! empty($deductedMaterials)
            ? ' BOM raw materials were automatically deducted from inventory.'
            : '';

        return redirect()->route('quotations.index')
            ->with('success', 'Order created and forwarded to Order Manager.' . $deductNote);
    }

    /**
     * Reject a submitted payment proof (e.g. it's blurry, wrong amount,
     * doesn't match records, etc). Clears the payment fields so the
     * quotation goes back to "awaiting payment" and the client can
     * resubmit from the mobile app.
     */
    public function rejectPayment($id)
    {
        $quotation = Quotation::with(['inquiry.client.user', 'inquiry.customizations', 'inquiry.packagingBalance'])->findOrFail($id);

        if (! $quotation->payment_submitted_at) {
            return back()->withErrors(['status' => 'This quotation has no payment submission to reject.']);
        }

        $quotation->update([
            'payment_method'       => null,
            'payment_proof_path'   => null,
            'payment_submitted_at' => null,
        ]);

        \App\Services\InventoryService::releaseExpiredReservations();

        // Notify client that payment proof was rejected
        if ($quotation->inquiry?->client?->user) {
            NotificationService::send(
                $quotation->inquiry->client->user->user_id,
                'quotation',
                'Payment Proof Rejected',
                "Your payment proof for Quotation #{$quotation->quotation_id} could not be verified. Please check and re-upload.",
                [
                    'quotation_id' => $quotation->quotation_id,
                    'inquiry_id'   => $quotation->inquiry_id,
                ]
            );
        }

        return redirect()->route('quotations.index')
            ->with('success', 'Payment rejected. The client can resubmit proof of payment.');
    }

    /**
     * Manually release an active 48-hour ingredient hold back to available inventory.
     */
    public function releaseQuotationHold($id)
    {
        $quotation = Quotation::findOrFail($id);

        if ($quotation->status !== 'sent') {
            return back()->withErrors(['status' => 'Only sent quotations can have their ingredient hold released.']);
        }

        $released = \App\Services\InventoryService::releaseQuotationReservations(
            $quotation,
            'released',
            'Manually released by ' . (auth('web')->user()?->full_name ?? 'Staff')
        );

        if ($released === 0 && $quotation->reservation_status !== 'held') {
            return redirect()->route('quotations.index')
                ->with('success', "Quotation #{$quotation->quotation_id} has no active ingredient hold.");
        }

        return redirect()->route('quotations.index')
            ->with('success', "Ingredient hold released for Quotation #{$quotation->quotation_id}. Stock is back in the available pool.");
    }

    /**
     * Place or renew a 48-hour ingredient hold for a sent, non-expired quotation.
     */
    public function reserveQuotationHold($id)
    {
        $quotation = Quotation::with([
            'inquiry.customizations',
            'inquiry.packagingBalance',
            'inquiry.productRequestReview.suggestedVariant.productType',
        ])->findOrFail($id);

        if ($quotation->status !== 'sent' || $quotation->is_expired) {
            return back()->withErrors(['status' => 'Only active sent quotations can hold ingredients.']);
        }

        try {
            $result = \App\Services\InventoryService::reserveForQuotation($quotation, 48);
        } catch (\Throwable $e) {
            return back()
                ->with('error', $e->getMessage())
                ->withErrors(['inventory' => $e->getMessage()]);
        }

        if (! $result['reserved']) {
            return redirect()->route('quotations.index')
                ->with('success', "Quotation #{$quotation->quotation_id} has no BOM raw materials linked to hold.");
        }

        return redirect()->route('quotations.index')
            ->with('success', "Ingredients held for 48 hours for Quotation #{$quotation->quotation_id}.");
    }
}
