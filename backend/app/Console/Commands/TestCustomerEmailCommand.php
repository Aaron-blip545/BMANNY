<?php

namespace App\Console\Commands;

use App\Mail\CustomerInquirySentMail;
use App\Mail\CustomerOrderApprovedMail;
use App\Mail\CustomerOrderCancelledMail;
use App\Mail\CustomerOrderCompletedMail;
use App\Mail\CustomerOrderConfirmedMail;
use App\Mail\CustomerOrderInProductionMail;
use App\Mail\CustomerOrderPlacedMail;
use App\Mail\CustomerOrderReadyMail;
use App\Mail\CustomerPaymentReceivedMail;
use App\Models\BusinessClient;
use App\Models\CustomerEmailLog;
use App\Models\Inquiry;
use App\Models\Order;
use App\Models\User;
use App\Services\CustomerEmailNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class TestCustomerEmailCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'bmanny:test-email 
                            {--to= : Recipient email address to test} 
                            {--type=all : Email type to test (all, inquiry_sent, order_placed, order_approved, payment_initial, payment_balance, in_production, ready_pickup, completed, cancelled)}
                            {--order= : Specific Order ID to use}
                            {--inquiry= : Specific Inquiry ID to use}
                            {--force : Force send even if duplicate event was logged}';

    /**
     * The console command description.
     */
    protected $description = 'Test automated customer emails using configured mailer (Gmail SMTP or log)';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info("=== BMANNY Customer Automated Email Testing ===");
        $this->line("Mailer: " . config('mail.default'));
        $this->line("Host:   " . config('mail.mailers.smtp.host') . ":" . config('mail.mailers.smtp.port'));
        $this->line("From:   " . config('mail.from.name') . " <" . config('mail.from.address') . ">");

        $recipient = $this->option('to');
        if (! $recipient) {
            $customerUser = User::where('role', 'customer')->first();
            $recipient = $customerUser?->email ?? 'customer@example.com';
        }

        $type = strtolower((string) $this->option('type'));
        $this->line("Recipient: {$recipient}");
        $this->newLine();

        // Resolve or create mock inquiry & order
        $inquiry = $this->resolveInquiry();
        $order = $this->resolveOrder();

        $types = [
            'inquiry_sent'    => fn () => $this->testInquirySent($inquiry, $recipient),
            'order_confirmed' => fn () => $this->testOrderConfirmed($order, $recipient),
            'order_placed'    => fn () => $this->testOrderPlaced($order, $recipient),
            'order_approved'  => fn () => $this->testOrderApproved($order, $recipient),
            'payment_initial' => fn () => $this->testPaymentReceived($order, $recipient, 'initial', 71199.94),
            'payment_balance' => fn () => $this->testPaymentReceived($order, $recipient, 'balance', 71199.93),
            'in_production'   => fn () => $this->testInProduction($order, $recipient),
            'ready_pickup'    => fn () => $this->testReadyPickup($order, $recipient),
            'completed'       => fn () => $this->testCompleted($order, $recipient),
            'cancelled'       => fn () => $this->testCancelled($order, $recipient),
        ];

        if ($type === 'all') {
            foreach ($types as $key => $callback) {
                $this->runTestType($key, $callback);
            }
        } elseif (isset($types[$type])) {
            $this->runTestType($type, $types[$type]);
        } else {
            $this->error("Unknown test type: '{$type}'. Available types: all, " . implode(', ', array_keys($types)));
            return 1;
        }

        $this->newLine();
        $this->info("Test run completed. Check your inbox or storage/logs/laravel.log.");
        return 0;
    }

    protected function runTestType(string $name, callable $callback): void
    {
        $this->output->write("Testing [{$name}] ... ");
        try {
            $result = $callback();
            if ($result) {
                $this->line("<info>SENT / SUCCESS</info>");
            } else {
                $this->line("<comment>SKIPPED / LOGGED</comment>");
            }
        } catch (\Throwable $e) {
            $this->line("<error>FAILED: {$e->getMessage()}</error>");
        }
    }

    protected function testInquirySent(Inquiry $inquiry, string $recipient): bool
    {
        $mailable = new CustomerInquirySentMail(
            inquiry: $inquiry,
            customerName: 'Test Customer',
            packageType: 'Starter Package',
            packagingFormat: 'Stand-up Pouch, 12 × 20 cm',
            requestedQuantity: 100,
            inquirySummary: "Finished Product: AshigoPlus Coffee Drink Mix (FP-0001)\nPackaging Finish: Matte with Gold Foil\nMOQ: 100 pouches",
        );

        Mail::to($recipient)->send($mailable);
        return true;
    }

    protected function testOrderConfirmed(Order $order, string $recipient): bool
    {
        $mailable = new CustomerOrderConfirmedMail(
            order: $order,
            customerName: 'Test Customer',
            productName: CustomerEmailNotificationService::resolveOrderProductName($order),
            quantity: CustomerEmailNotificationService::resolveOrderQuantity($order),
            initialPaymentAmount: 71199.94,
            remainingBalance: 71199.93,
            estimatedCompletion: now()->addDays(14)->format('M d, Y'),
        );

        Mail::to($recipient)->send($mailable);
        return true;
    }

    protected function testOrderPlaced(Order $order, string $recipient): bool
    {
        $mailable = new CustomerOrderPlacedMail(
            order: $order,
            customerName: 'Test Customer',
            productName: CustomerEmailNotificationService::resolveOrderProductName($order),
            quantity: CustomerEmailNotificationService::resolveOrderQuantity($order),
        );

        Mail::to($recipient)->send($mailable);
        return true;
    }

    protected function testOrderApproved(Order $order, string $recipient): bool
    {
        $mailable = new CustomerOrderApprovedMail(
            order: $order,
            customerName: 'Test Customer',
            productName: CustomerEmailNotificationService::resolveOrderProductName($order),
            quantity: CustomerEmailNotificationService::resolveOrderQuantity($order),
            estimatedCompletion: now()->addDays(14)->format('M d, Y'),
        );

        Mail::to($recipient)->send($mailable);
        return true;
    }

    protected function testPaymentReceived(Order $order, string $recipient, string $milestone, float $amount): bool
    {
        $mailable = new CustomerPaymentReceivedMail(
            order: $order,
            customerName: 'Test Customer',
            paymentType: $milestone,
            amount: $amount,
            remainingBalance: $milestone === 'balance' ? 0.0 : $amount,
        );

        Mail::to($recipient)->send($mailable);
        return true;
    }

    protected function testInProduction(Order $order, string $recipient): bool
    {
        $mailable = new CustomerOrderInProductionMail(
            order: $order,
            customerName: 'Test Customer',
            productName: CustomerEmailNotificationService::resolveOrderProductName($order),
            quantity: CustomerEmailNotificationService::resolveOrderQuantity($order),
            targetCompletion: now()->addDays(10)->format('M d, Y'),
            remarks: "Batch #1 blending active. Raw materials passed moisture quality inspection.",
        );

        Mail::to($recipient)->send($mailable);
        return true;
    }

    protected function testReadyPickup(Order $order, string $recipient): bool
    {
        $mailable = new CustomerOrderReadyMail(
            order: $order,
            customerName: 'Test Customer',
            productName: CustomerEmailNotificationService::resolveOrderProductName($order),
            quantity: CustomerEmailNotificationService::resolveOrderQuantity($order),
            instructions: "Your order is staged at Bay 2. Please coordinate pickup within 5 business days (Mon–Fri, 9:00 AM–5:00 PM).",
            courierName: null,
            trackingNumber: null,
        );

        Mail::to($recipient)->send($mailable);
        return true;
    }

    protected function testCompleted(Order $order, string $recipient): bool
    {
        $mailable = new CustomerOrderCompletedMail(
            order: $order,
            customerName: 'Test Customer',
            productName: CustomerEmailNotificationService::resolveOrderProductName($order),
            quantity: CustomerEmailNotificationService::resolveOrderQuantity($order),
            remarks: "Full order picked up and signed off by client representative.",
        );

        Mail::to($recipient)->send($mailable);
        return true;
    }

    protected function testCancelled(Order $order, string $recipient): bool
    {
        $mailable = new CustomerOrderCancelledMail(
            order: $order,
            customerName: 'Test Customer',
            productName: CustomerEmailNotificationService::resolveOrderProductName($order),
            cancellationReason: "Cancelled upon customer request due to packaging redesign.",
        );

        Mail::to($recipient)->send($mailable);
        return true;
    }

    protected function resolveInquiry(): Inquiry
    {
        $id = $this->option('inquiry');
        if ($id && ($found = Inquiry::with('client.user', 'customizations')->find($id))) {
            return $found;
        }

        $existing = Inquiry::with('client.user', 'customizations')->latest()->first();
        if ($existing) {
            return $existing;
        }

        $mock = new Inquiry();
        $mock->inquiry_id = 1;
        $mock->status = 'new';
        $mock->created_at = now();
        return $mock;
    }

    protected function resolveOrder(): Order
    {
        $id = $this->option('order');
        if ($id && ($found = Order::with('client.user', 'items.product')->find($id))) {
            return $found;
        }

        $existing = Order::with('client.user', 'items.product', 'quotation.inquiry.customizations')->latest()->first();
        if ($existing) {
            return $existing;
        }

        $mock = new Order();
        $mock->order_id = 1;
        $mock->status = 'approved';
        $mock->total_amount = 142399.87;
        $mock->initial_payment_amount = 71199.94;
        $mock->balance_payment_amount = 71199.93;
        $mock->created_at = now();
        return $mock;
    }
}
