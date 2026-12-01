<?php

namespace Database\Seeders;

use App\Models\BusinessClient;
use App\Models\Inquiry;
use App\Models\InquiryCustomization;
use App\Models\Order;
use App\Models\ProductType;
use App\Models\Quotation;
use Illuminate\Database\Seeder;

class AwaitingSchedulesDemoSeeder extends Seeder
{
    public function run(): void
    {
        $clients = BusinessClient::orderBy('client_id')->get();
        if ($clients->isEmpty()) {
            $this->command?->warn('No business clients found. Please seed users/clients first.');
            return;
        }

        $productTypes = ProductType::where('is_active', true)->orderBy('product_type_id')->get();

        $samples = [
            [
                'tag'          => 'DEMO-AWAIT-01',
                'subject'      => 'AshigoPlus Coffee Mix — Starter Reorder (300 boxes)',
                'product_name' => $productTypes[0]->name ?? 'AshigoPlus Herbal Coffee',
                'quantity'     => 300,
                'total'        => 45000.00,
                'priority'     => 'rush',
                'lead_days'    => 3,
                'is_rush'      => true,
                'rush_fee'     => 3500.00,
            ],
            [
                'tag'          => 'DEMO-AWAIT-02',
                'subject'      => 'Gluta Kojic Whitening Soap — Gold Batch (500 pcs)',
                'product_name' => $productTypes[1]->name ?? 'Gluta Kojic Soap',
                'quantity'     => 500,
                'total'        => 62500.00,
                'priority'     => 'high',
                'lead_days'    => 6,
                'is_rush'      => false,
                'rush_fee'     => 0.00,
            ],
            [
                'tag'          => 'DEMO-AWAIT-03',
                'subject'      => 'Velvet Matte Lip Tint — Private Label (250 pcs)',
                'product_name' => $productTypes[2]->name ?? 'Velvet Matte Lip Tint',
                'quantity'     => 250,
                'total'        => 31250.00,
                'priority'     => 'normal',
                'lead_days'    => 12,
                'is_rush'      => false,
                'rush_fee'     => 0.00,
            ],
            [
                'tag'          => 'DEMO-AWAIT-04',
                'subject'      => 'Signature Eau de Parfum — Elite Launch (750 bottles)',
                'product_name' => $productTypes[3]->name ?? 'Signature Eau de Parfum',
                'quantity'     => 750,
                'total'        => 112500.00,
                'priority'     => 'high',
                'lead_days'    => 7,
                'is_rush'      => false,
                'rush_fee'     => 0.00,
            ],
        ];

        $created = 0;

        foreach ($samples as $idx => $sample) {
            if (Order::where('internal_tracking_number', $sample['tag'])->exists()) {
                continue;
            }

            $client = $clients[$idx % $clients->count()];

            $inquiry = Inquiry::create([
                'client_id'    => $client->client_id,
                'subject'      => $sample['subject'],
                'message'      => "Approved production order for {$sample['quantity']} units of {$sample['product_name']}.",
                'status'       => 'converted',
                'inquiry_type' => 'new',
            ]);

            InquiryCustomization::create([
                'inquiry_id'         => $inquiry->inquiry_id,
                'customization_type' => $sample['product_name'],
                'selected_package'   => $sample['quantity'] >= 500 ? 'gold' : 'starter',
                'client_notes'       => "Quantity: {$sample['quantity']} units | Private label batch ({$sample['product_name']})",
            ]);

            $downpayment = round($sample['total'] * 0.5, 2);
            $balance = round($sample['total'] - $downpayment, 2);

            $quotation = Quotation::create([
                'inquiry_id'             => $inquiry->inquiry_id,
                'total_amount'           => $sample['total'],
                'initial_payment_amount' => $downpayment,
                'balance_payment_amount' => $balance,
                'item_details'           => "{$sample['product_name']} x {$sample['quantity']} units",
                'status'                 => 'accepted',
                'is_rush'                => $sample['is_rush'],
                'rush_fee'               => $sample['rush_fee'],
                'valid_until'            => now()->addDays(14)->toDateString(),
                'payment_method'         => 'bank_transfer',
                'payment_submitted_at'   => now()->subDay(),
            ]);

            Order::create([
                'client_id'                   => $client->client_id,
                'quotation_id'                => $quotation->quotation_id,
                'internal_tracking_number'    => $sample['tag'],
                'total_amount'                => $sample['total'],
                'initial_payment_amount'      => $downpayment,
                'initial_payment_verified_at' => now()->subHours(6),
                'inventory_deducted_at'       => now()->subHours(6),
                'balance_payment_amount'      => $balance,
                'status'                      => 'approved',
                'priority'                    => $sample['priority'],
                'estimated_completion_date'   => now()->addDays($sample['lead_days'])->toDateString(),
                'estimated_delivery_date'     => now()->addDays($sample['lead_days'] + 2)->toDateString(),
            ]);

            $created++;
        }

        $this->command?->info("Seeded {$created} awaiting-schedule order(s).");
    }
}
