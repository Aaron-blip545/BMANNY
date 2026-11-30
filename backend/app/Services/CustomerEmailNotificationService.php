<?php

namespace App\Services;

use App\Mail\CustomerInquirySentMail;
use App\Mail\CustomerOrderApprovedMail;
use App\Mail\CustomerOrderCancelledMail;
use App\Mail\CustomerOrderCompletedMail;
use App\Mail\CustomerOrderConfirmedMail;
use App\Mail\CustomerOrderInProductionMail;
use App\Mail\CustomerOrderPlacedMail;
use App\Mail\CustomerOrderReadyMail;
use App\Mail\CustomerPaymentReceivedMail;
use App\Models\CustomerEmailLog;
use App\Models\Inquiry;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class CustomerEmailNotificationService
{
    /**
     * Send confirmation email to customer after submitting an inquiry.
     */
    public static function sendInquirySent(Inquiry $inquiry): bool
    {
        $inquiry->loadMissing(['client.user', 'customizations']);

        $customerUser = $inquiry->client?->user;
        if (! self::isEligibleCustomer($customerUser)) {
            Log::info("Skipping customer inquiry email: User #{$customerUser?->user_id} is not an eligible customer.");
            return false;
        }

        $eventType = 'inquiry_sent';
        if (CustomerEmailLog::hasBeenSent('inquiry', $inquiry->inquiry_id, $eventType)) {
            Log::info("Customer email already sent for inquiry #{$inquiry->inquiry_id} [{$eventType}]. Skipping duplicate.");
            return false;
        }

        $firstCust = $inquiry->customizations?->first();
        $packageType = $firstCust?->selected_package ? ucfirst($firstCust->selected_package) . ' Package' : null;
        $packagingFormat = $firstCust?->packaging_type;
        $requestedQty = $firstCust ? InventoryService::parseQuantity($firstCust->serving_size, $firstCust->client_notes, $firstCust->formulation_notes) : null;
        
        $summaryParts = array_filter([
            $firstCust?->client_notes ? "Client Specs: " . $firstCust->client_notes : null,
            $firstCust?->formulation_notes ? "Formulation: " . $firstCust->formulation_notes : null,
            $firstCust?->requested_ingredient_note ? "Custom Ingredients: " . $firstCust->requested_ingredient_note : null,
        ]);
        $summary = ! empty($summaryParts) ? implode("\n", $summaryParts) : ($inquiry->message ?: 'Standard OEM Rebranding Formulation Request');

        $customerName = self::resolveCustomerName($customerUser, $inquiry->client);
        $mailable = new CustomerInquirySentMail(
            inquiry: $inquiry,
            customerName: $customerName,
            packageType: $packageType,
            packagingFormat: $packagingFormat,
            requestedQuantity: $requestedQty,
            inquirySummary: $summary,
        );

        return self::safelyDeliver(
            recipientEmail: $customerUser->email,
            mailable: $mailable,
            entityType: 'inquiry',
            entityId: $inquiry->inquiry_id,
            eventType: $eventType,
            subject: "BMANNY — Inquiry Confirmation [#INQ-" . str_pad((string)$inquiry->inquiry_id, 4, '0', STR_PAD_LEFT) . "]"
        );
    }

    /**
     * Send consolidated confirmation email when an Order is created, initial 50% payment is verified,
     * and the order is approved for production — sending ONE combined email instead of spamming 3 separate ones.
     */
    public static function sendOrderConfirmedAndApproved(Order $order, float $initialPayment = 0.0): bool
    {
        $order->loadMissing(['client.user', 'items.product', 'latestProductionSchedule', 'quotation.inquiry.customizations']);

        $customerUser = $order->client?->user;
        if (! self::isEligibleCustomer($customerUser)) {
            return false;
        }

        $eventType = 'order_confirmed_approved';
        if (CustomerEmailLog::hasBeenSent('order', $order->order_id, $eventType)
            || CustomerEmailLog::hasBeenSent('order', $order->order_id, 'order_approved')) {
            return false;
        }

        $customerName = self::resolveCustomerName($customerUser, $order->client);
        $productName = self::resolveOrderProductName($order);
        $quantity = self::resolveOrderQuantity($order);

        $initialAmount = $initialPayment > 0
            ? $initialPayment
            : (float) ($order->initial_payment_amount ?? ((float)$order->total_amount * 0.5));

        $remainingBalance = max(0.0, (float)($order->total_amount ?? 0) - $initialAmount);

        $targetDate = $order->latestProductionSchedule?->target_end_date?->format('M d, Y')
            ?? $order->estimated_completion_date?->format('M d, Y');

        $mailable = new CustomerOrderConfirmedMail(
            order: $order,
            customerName: $customerName,
            productName: $productName,
            quantity: $quantity,
            initialPaymentAmount: $initialAmount,
            remainingBalance: $remainingBalance,
            estimatedCompletion: $targetDate,
        );

        $delivered = self::safelyDeliver(
            recipientEmail: $customerUser->email,
            mailable: $mailable,
            entityType: 'order',
            entityId: $order->order_id,
            eventType: $eventType,
            subject: "BMANNY — Order Confirmed & Approved [#ORD-" . str_pad((string)$order->order_id, 4, '0', STR_PAD_LEFT) . "]"
        );

        if ($delivered) {
            // Mark individual events as logged so they never fire separately and spam the customer
            foreach (['order_placed', 'order_approved', 'payment_received_initial'] as $subEvent) {
                CustomerEmailLog::firstOrCreate(
                    [
                        'entity_type' => 'order',
                        'entity_id'   => $order->order_id,
                        'event_type'  => $subEvent,
                    ],
                    [
                        'recipient_email' => $customerUser->email,
                        'subject'         => 'Consolidated into Order Confirmed & Approved',
                        'status'          => 'sent',
                        'sent_at'         => now(),
                    ]
                );
            }
        }

        return $delivered;
    }

    /**
     * Send confirmation email when an Order is created / placed.
     */
    public static function sendOrderPlaced(Order $order): bool
    {
        $order->loadMissing(['client.user', 'items.product', 'quotation.inquiry.customizations']);

        $customerUser = $order->client?->user;
        if (! self::isEligibleCustomer($customerUser)) {
            return false;
        }

        $eventType = 'order_placed';
        if (CustomerEmailLog::hasBeenSent('order', $order->order_id, $eventType)) {
            return false;
        }

        $customerName = self::resolveCustomerName($customerUser, $order->client);
        $productName = self::resolveOrderProductName($order);
        $quantity = self::resolveOrderQuantity($order);

        $mailable = new CustomerOrderPlacedMail(
            order: $order,
            customerName: $customerName,
            productName: $productName,
            quantity: $quantity,
        );

        return self::safelyDeliver(
            recipientEmail: $customerUser->email,
            mailable: $mailable,
            entityType: 'order',
            entityId: $order->order_id,
            eventType: $eventType,
            subject: "BMANNY — Order Placed Confirmation [#ORD-" . str_pad((string)$order->order_id, 4, '0', STR_PAD_LEFT) . "]"
        );
    }

    /**
     * Send email notification when an Order is Approved.
     */
    public static function sendOrderApproved(Order $order): bool
    {
        $order->loadMissing(['client.user', 'items.product', 'latestProductionSchedule']);

        $customerUser = $order->client?->user;
        if (! self::isEligibleCustomer($customerUser)) {
            return false;
        }

        $eventType = 'order_approved';
        if (CustomerEmailLog::hasBeenSent('order', $order->order_id, $eventType)) {
            return false;
        }

        $customerName = self::resolveCustomerName($customerUser, $order->client);
        $productName = self::resolveOrderProductName($order);
        $quantity = self::resolveOrderQuantity($order);

        $targetDate = $order->latestProductionSchedule?->target_end_date?->format('M d, Y')
            ?? $order->estimated_completion_date?->format('M d, Y');

        $mailable = new CustomerOrderApprovedMail(
            order: $order,
            customerName: $customerName,
            productName: $productName,
            quantity: $quantity,
            estimatedCompletion: $targetDate,
        );

        return self::safelyDeliver(
            recipientEmail: $customerUser->email,
            mailable: $mailable,
            entityType: 'order',
            entityId: $order->order_id,
            eventType: $eventType,
            subject: "BMANNY — Your Order has been Approved [#ORD-" . str_pad((string)$order->order_id, 4, '0', STR_PAD_LEFT) . "]"
        );
    }

    /**
     * Send payment confirmation email when a payment is verified (initial 50% or balance 50%).
     */
    public static function sendPaymentReceived(Order $order, string $paymentType, float $amount): bool
    {
        $order->loadMissing(['client.user']);

        $customerUser = $order->client?->user;
        if (! self::isEligibleCustomer($customerUser)) {
            return false;
        }

        $eventType = $paymentType === 'balance' ? 'payment_received_balance' : 'payment_received_initial';
        if (CustomerEmailLog::hasBeenSent('order', $order->order_id, $eventType)) {
            return false;
        }

        $customerName = self::resolveCustomerName($customerUser, $order->client);
        $remainingBalance = max(0.0, (float)($order->total_amount ?? 0) - (float)($order->initial_payment_amount ?? 0));
        if ($paymentType === 'balance') {
            $remainingBalance = 0.0;
        }

        $mailable = new CustomerPaymentReceivedMail(
            order: $order,
            customerName: $customerName,
            paymentType: $paymentType,
            amount: $amount,
            remainingBalance: $remainingBalance,
        );

        $milestone = $paymentType === 'balance' ? 'Final Balance Payment' : 'Initial Down Payment';

        return self::safelyDeliver(
            recipientEmail: $customerUser->email,
            mailable: $mailable,
            entityType: 'order',
            entityId: $order->order_id,
            eventType: $eventType,
            subject: "BMANNY — Payment Confirmed for Order [#ORD-" . str_pad((string)$order->order_id, 4, '0', STR_PAD_LEFT) . "]: {$milestone}"
        );
    }

    /**
     * Send notification when an order enters the In Production stage.
     */
    public static function sendInProduction(Order $order, ?string $remarks = null): bool
    {
        $order->loadMissing(['client.user', 'items.product', 'latestProductionSchedule']);

        $customerUser = $order->client?->user;
        if (! self::isEligibleCustomer($customerUser)) {
            return false;
        }

        $eventType = 'in_production';
        if (CustomerEmailLog::hasBeenSent('order', $order->order_id, $eventType)) {
            return false;
        }

        $customerName = self::resolveCustomerName($customerUser, $order->client);
        $productName = self::resolveOrderProductName($order);
        $quantity = self::resolveOrderQuantity($order);

        $targetDate = $order->latestProductionSchedule?->target_end_date?->format('M d, Y')
            ?? $order->estimated_completion_date?->format('M d, Y');

        $mailable = new CustomerOrderInProductionMail(
            order: $order,
            customerName: $customerName,
            productName: $productName,
            quantity: $quantity,
            targetCompletion: $targetDate,
            remarks: $remarks ?: $order->status_remarks,
        );

        return self::safelyDeliver(
            recipientEmail: $customerUser->email,
            mailable: $mailable,
            entityType: 'order',
            entityId: $order->order_id,
            eventType: $eventType,
            subject: "BMANNY — Your Order is In Production [#ORD-" . str_pad((string)$order->order_id, 4, '0', STR_PAD_LEFT) . "]"
        );
    }

    /**
     * Send notification when an order is Ready for Pickup or Dispatched for Delivery.
     */
    public static function sendReadyForPickupOrDelivery(Order $order, ?string $instructions = null): bool
    {
        $order->loadMissing(['client.user', 'items.product', 'deliveryBatches']);

        $customerUser = $order->client?->user;
        if (! self::isEligibleCustomer($customerUser)) {
            return false;
        }

        $eventType = $order->status === 'for_delivery' ? 'for_delivery' : 'ready_for_pickup';
        if (CustomerEmailLog::hasBeenSent('order', $order->order_id, $eventType)) {
            return false;
        }

        $customerName = self::resolveCustomerName($customerUser, $order->client);
        $productName = self::resolveOrderProductName($order);
        $quantity = self::resolveOrderQuantity($order);

        $latestBatch = $order->deliveryBatches?->sortByDesc('batch_id')->first();
        $courierName = $latestBatch?->courier_name ?? $order->courier_name;
        $trackingNumber = $latestBatch?->tracking_number ?? $order->internal_tracking_number;

        $mailable = new CustomerOrderReadyMail(
            order: $order,
            customerName: $customerName,
            productName: $productName,
            quantity: $quantity,
            instructions: $instructions ?: $order->status_remarks,
            courierName: $courierName,
            trackingNumber: $trackingNumber,
        );

        return self::safelyDeliver(
            recipientEmail: $customerUser->email,
            mailable: $mailable,
            entityType: 'order',
            entityId: $order->order_id,
            eventType: $eventType,
            subject: "BMANNY — Your Order is Ready for Pickup / Delivery [#ORD-" . str_pad((string)$order->order_id, 4, '0', STR_PAD_LEFT) . "]"
        );
    }

    /**
     * Send notification when an order is Completed.
     */
    public static function sendOrderCompleted(Order $order, ?string $remarks = null): bool
    {
        $order->loadMissing(['client.user', 'items.product']);

        $customerUser = $order->client?->user;
        if (! self::isEligibleCustomer($customerUser)) {
            return false;
        }

        $eventType = 'completed';
        if (CustomerEmailLog::hasBeenSent('order', $order->order_id, $eventType)) {
            return false;
        }

        $customerName = self::resolveCustomerName($customerUser, $order->client);
        $productName = self::resolveOrderProductName($order);
        $quantity = self::resolveOrderQuantity($order);

        $mailable = new CustomerOrderCompletedMail(
            order: $order,
            customerName: $customerName,
            productName: $productName,
            quantity: $quantity,
            remarks: $remarks ?: $order->status_remarks,
        );

        return self::safelyDeliver(
            recipientEmail: $customerUser->email,
            mailable: $mailable,
            entityType: 'order',
            entityId: $order->order_id,
            eventType: $eventType,
            subject: "BMANNY — Order Completed [#ORD-" . str_pad((string)$order->order_id, 4, '0', STR_PAD_LEFT) . "]"
        );
    }

    /**
     * Send notification when an order is Cancelled.
     */
    public static function sendOrderCancelled(Order $order, ?string $reason = null): bool
    {
        $order->loadMissing(['client.user', 'items.product']);

        $customerUser = $order->client?->user;
        if (! self::isEligibleCustomer($customerUser)) {
            return false;
        }

        $eventType = 'cancelled';
        if (CustomerEmailLog::hasBeenSent('order', $order->order_id, $eventType)) {
            return false;
        }

        $customerName = self::resolveCustomerName($customerUser, $order->client);
        $productName = self::resolveOrderProductName($order);

        $mailable = new CustomerOrderCancelledMail(
            order: $order,
            customerName: $customerName,
            productName: $productName,
            cancellationReason: $reason ?: ($order->status_remarks ?: 'Cancelled by Order Management.'),
        );

        return self::safelyDeliver(
            recipientEmail: $customerUser->email,
            mailable: $mailable,
            entityType: 'order',
            entityId: $order->order_id,
            eventType: $eventType,
            subject: "BMANNY — Order Cancellation Notice [#ORD-" . str_pad((string)$order->order_id, 4, '0', STR_PAD_LEFT) . "]"
        );
    }

    /**
     * Safely deliver an email using Laravel Mail / Gmail SMTP, logging to DB and catching all exceptions.
     */
    protected static function safelyDeliver(
        string $recipientEmail,
        $mailable,
        string $entityType,
        int $entityId,
        string $eventType,
        string $subject
    ): bool {
        try {
            Mail::to($recipientEmail)->send($mailable);

            CustomerEmailLog::updateOrCreate(
                [
                    'entity_type' => $entityType,
                    'entity_id'   => $entityId,
                    'event_type'  => $eventType,
                ],
                [
                    'recipient_email' => $recipientEmail,
                    'subject'         => $subject,
                    'status'          => 'sent',
                    'error_message'   => null,
                    'sent_at'         => now(),
                ]
            );

            Log::info("Automated customer email sent successfully: [{$eventType}] for {$entityType} #{$entityId} to {$recipientEmail}");
            return true;
        } catch (\Throwable $e) {
            Log::error("Failed to deliver customer email [{$eventType}] for {$entityType} #{$entityId} to {$recipientEmail}: " . $e->getMessage(), [
                'exception' => $e,
            ]);

            try {
                CustomerEmailLog::updateOrCreate(
                    [
                        'entity_type' => $entityType,
                        'entity_id'   => $entityId,
                        'event_type'  => $eventType,
                    ],
                    [
                        'recipient_email' => $recipientEmail,
                        'subject'         => $subject,
                        'status'          => 'failed',
                        'error_message'   => substr($e->getMessage(), 0, 1000),
                        'sent_at'         => null,
                    ]
                );
            } catch (\Throwable $logEx) {
                Log::warning("Could not persist failed email log: " . $logEx->getMessage());
            }

            // Return false gracefully — NEVER throw exception or corrupt transaction
            return false;
        }
    }

    /**
     * Verify recipient is an external customer, NEVER an administrator or employee.
     */
    public static function isEligibleCustomer(?User $user): bool
    {
        if (! $user || empty($user->email)) {
            return false;
        }

        // Strict customer check: role must be 'customer' (never admin, sales_agent, order_manager, product_controller)
        return $user->role === 'customer';
    }

    /**
     * Format a friendly, professional customer name.
     */
    public static function resolveCustomerName(?User $user, $client = null): string
    {
        if (! empty($user?->full_name)) {
            return trim($user->full_name);
        }

        if (! empty($client?->contact_person)) {
            return trim($client->contact_person);
        }

        if (! empty($client?->business_name)) {
            return trim($client->business_name);
        }

        return 'Valued Customer';
    }

    /**
     * Resolve the readable product name for an order.
     */
    public static function resolveOrderProductName(Order $order): string
    {
        $resolvedType = InventoryService::resolveOrderProductType($order);
        if ($resolvedType && ! empty($resolvedType->name)) {
            return $resolvedType->name;
        }

        $firstItem = $order->items?->first();
        if ($firstItem && $firstItem->product && ! empty($firstItem->product->name)) {
            return $firstItem->product->name;
        }

        $firstCust = $order->quotation?->inquiry?->customizations?->first();
        if ($firstCust) {
            if ($firstCust->client_notes && preg_match('/Finished Product:\s*([^|]+)/i', $firstCust->client_notes, $matches)) {
                return trim($matches[1]);
            }
            if ($firstCust->selected_package) {
                return ucfirst($firstCust->selected_package) . ' Package Custom Rebrand';
            }
        }

        return 'Custom OEM Formulation';
    }

    /**
     * Resolve order unit quantity.
     */
    public static function resolveOrderQuantity(Order $order): int
    {
        $qty = InventoryService::parseOrderQuantity($order);
        if ($qty > 0) {
            return $qty;
        }

        $itemSum = (int) $order->items?->sum('quantity');
        return $itemSum > 0 ? $itemSum : 100;
    }
}
