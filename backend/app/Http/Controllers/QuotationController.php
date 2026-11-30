<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Quotation;
use App\Models\Inquiry;
use App\Services\NotificationService;
use App\Services\QuotationSpecificationService;

class QuotationController extends Controller
{
    // 1. Admin generates the formal quote (Web Portal)
    public function store(Request $request)
    {
        $validated = $request->validate([
            'inquiry_id'   => 'required|exists:inquiries,inquiry_id',
            'total_amount' => 'required|numeric|min:0',
            'valid_until'  => 'nullable|date|after_or_equal:today',
            'item_details' => 'nullable|string',
        ]);
        $inquiry = Inquiry::with(['client.user', 'productRequestReview', 'quotation'])->findOrFail($validated['inquiry_id']);

        if ($inquiry->quotation && in_array($inquiry->quotation->status, ['sent', 'accepted'], true)) {
            return response()->json([
                'message' => 'This inquiry already has an active quotation.',
            ], 422);
        }

        if (!$inquiry->productRequestReview || !in_array($inquiry->productRequestReview->status, ['available', 'alternative'], true)) {
            return response()->json([
                'message' => 'The inquiry must be reviewed by the Product Controller before generating a quotation.',
            ], 422);
        }

        // Create the quotation
        $quotation = Quotation::create([
            'inquiry_id' => $validated['inquiry_id'],
            'total_amount' => $validated['total_amount'],
            'valid_until' => $validated['valid_until'] ?? null,
            'item_details' => $validated['item_details'] ?? null,
            'product_specification' => QuotationSpecificationService::forInquiry($inquiry),
            // FIXED: 'Pending Approval' isn't in the quotations.status enum
            // (draft, sent, accepted, rejected). 'sent' matches the actual
            // meaning here: the quote has just gone out to the client.
            'status' => 'sent'
        ]);

        // Automatically update the parent inquiry status to show it has been quoted
        // FIXED: 'Quoted' isn't in the inquiries.status enum (pending,
        // reviewed, responded, closed). 'responded' is the closest valid
        // match - the sales agent has now responded with a price.
        if ($inquiry) {
            $inquiry->update(['status' => 'quotation_sent']);

            if ($inquiry->client && $inquiry->client->user) {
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
        }

        return response()->json([
            'message' => 'Quotation successfully generated and sent to client.',
            'quotation' => $quotation
        ], 201);
    }

    /**
     * 2. Client fetches their own quotations (Mobile App).
     *
     * FIXED: this used to take a `$client_id` route parameter, but the
     * route (`GET /quotations/my-quotes`) never passed one - calling this
     * endpoint would throw a "Too few arguments" error every time. It now
     * derives the client from the authenticated user, the same way
     * InquiryController::myInquiries() does.
     */
    public function myQuotes(Request $request)
    {
        $client = $request->user()->businessClient;

        if (! $client) {
            return response()->json([]);
        }

        $quotations = Quotation::whereHas('inquiry', function ($query) use ($client) {
            $query->where('client_id', $client->client_id);
        })
            ->with('inquiry.customizations')
            ->orderByDesc('created_at')
            ->get();

        return response()->json($quotations);
    }

    /**
     * 3. Client submits proof of payment for a quotation that was sent to
     * them. This only records the payment as "submitted" - it does NOT
     * create the Order. The Sales Agent still has to review the proof and
     * explicitly accept the quotation (see
     * Web\SalesAgentController::acceptQuotation) before an Order exists.
     */
    public function submitPayment(Request $request, $quotation_id)
    {
        $client = $request->user()->businessClient;

        if (! $client) {
            return response()->json(['message' => 'No business client profile found.'], 422);
        }

        $quotation = Quotation::with('inquiry.client')->findOrFail($quotation_id);

        if (! $quotation->inquiry || (int) $quotation->inquiry->client_id !== (int) $client->client_id) {
            return response()->json(['message' => 'This quotation does not belong to you.'], 403);
        }

        if ($quotation->is_expired) {
            if ($quotation->status === 'sent') {
                $quotation->update(['status' => 'expired']);
                \App\Services\InventoryService::releaseQuotationReservations($quotation, 'expired', 'Quotation expired');
            }
            return response()->json(['message' => 'This quotation has expired. Please request a revised quotation from Sales.'], 422);
        }

        if ($quotation->status !== 'sent') {
            return response()->json(['message' => 'This quotation is not awaiting payment.'], 422);
        }

        // Prevent Day 3–7 payment trap: if the 48h hold expired and another order took the stock,
        // stop payment submission before the client sends money.
        $stockCheck = \App\Services\InventoryService::checkQuotationStockForPayment($quotation);
        if (! $stockCheck['available']) {
            $shortNames = array_map(fn ($s) => $s['name'], $stockCheck['shortages']);
            return response()->json([
                'message'   => 'Ingredients for this quotation are currently unavailable (' . implode(', ', array_slice($shortNames, 0, 3)) . ') because the 48-hour stock hold expired. Please contact Sales before sending payment.',
                'shortages' => $stockCheck['shortages'],
            ], 422);
        }

        $validated = $request->validate([
            'payment_method' => 'required|in:gcash,bank_transfer,card,cod',
            // Cash on Delivery doesn't need a proof screenshot - every
            // other method does.
            'proof' => 'required_unless:payment_method,cod|image|max:5120',
        ]);

        $path = $request->hasFile('proof')
            ? $request->file('proof')->store('payment-proofs', 'public')
            : null;

        // If the 48h hold had expired (or wasn't active) but stock is still free, re-lock it
        // now so nobody can claim the ingredients while Sales verifies the payment proof.
        if ($quotation->reservation_status !== 'held') {
            try {
                \App\Services\InventoryService::reserveForQuotation($quotation, 48);
            } catch (\Throwable $e) {
                return response()->json([
                    'message' => 'Ingredients became unavailable while submitting payment. Please contact Sales before paying.',
                ], 422);
            }
        }

        $quotation->update([
            'payment_method' => $validated['payment_method'],
            'payment_proof_path' => $path,
            'payment_submitted_at' => now(),
        ]);

        // Notify sales agents and admin about payment proof submission
        $businessName = $client->business_name ?? $request->user()->full_name;
        NotificationService::sendToRoles(
            ['sales_agent', 'admin'],
            'quotation',
            'Payment Proof Submitted',
            "{$businessName} submitted payment for Quotation #{$quotation->quotation_id}",
            [
                'quotation_id' => $quotation->quotation_id,
                'inquiry_id'   => $quotation->inquiry_id,
            ]
        );

        return response()->json([
            'message' => 'Payment submitted. Our sales team will confirm it shortly.',
            'quotation' => $quotation->fresh('inquiry.customizations'),
        ]);
    }
}

