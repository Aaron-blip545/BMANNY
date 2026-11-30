<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\BusinessClient;
use App\Models\Inquiry;
use App\Models\InquiryCustomization;
use App\Models\Order;
use App\Models\Quotation;
use App\Services\AnalyticsService;
use Inertia\Inertia;
use Inertia\Response;

class SalesDashboardController extends Controller
{
    public function index(AnalyticsService $analytics): Response
    {
        // Keep overdue quotations synced before computing pipeline & lost values
        Quotation::expireOverdue();

        $totalInquiries = Inquiry::count();
        $pendingReview = Inquiry::whereIn('status', ['new', 'pending'])->whereNull('cancelled_at')->count();
        $wonCount = Inquiry::where('status', 'converted')->whereNull('cancelled_at')->count();
        $lostCount = Inquiry::where(function ($q) {
            $q->whereIn('status', ['lost', 'cancelled'])
                ->orWhereNotNull('cancelled_at');
        })->count();

        $wonValue = (float) Order::where('status', '!=', 'cancelled')->sum('total_amount');

        $openQuotesQuery = Quotation::where('status', 'sent');
        $openQuotesCount = (clone $openQuotesQuery)->count();
        $potentialValue = (float) (clone $openQuotesQuery)->sum('total_amount');

        // Value of quotations tied to rejected, expired, or cancelled/lost inquiries
        $lostValue = (float) Quotation::where(function ($q) {
            $q->whereIn('status', ['rejected', 'expired', 'cancelled'])
                ->orWhereHas('inquiry', function ($iq) {
                    $iq->whereIn('status', ['lost', 'cancelled'])
                        ->orWhereNotNull('cancelled_at');
                });
        })->sum('total_amount');

        $closedTotal = $wonCount + $lostCount;
        $winRate = $closedTotal > 0 ? round(($wonCount / $closedTotal) * 100, 1) : 0.0;

        $lostLeadsData = $analytics->lostLeadsAnalytics();
        $productDemand = $analytics->productDemandAnalytics();

        // Unoffered / New Product Requests grouped by proposed product name (for demand tracking)
        $allNewRequests = InquiryCustomization::with('inquiry.client')
            ->where('customization_type', 'like', 'New Product Request%')
            ->orderByDesc('created_at')
            ->get();

        $newProductRequests = $allNewRequests
            ->groupBy(function ($c) {
                $label = trim(preg_replace('/^New Product Request\s*[—-]\s*/u', '', (string) $c->customization_type));
                return mb_strtolower($label !== '' ? $label : 'custom product request');
            })
            ->map(function ($group) {
                $latest = $group->first();
                $label = trim(preg_replace('/^New Product Request\s*[—-]\s*/u', '', (string) $latest->customization_type));
                $count = $group->count();

                return [
                    'inquiry_id'     => $latest->inquiry_id,
                    'product_name'   => $label !== '' ? $label : 'Custom Product Request',
                    'business_name'  => $latest->inquiry?->client?->business_name ?? 'Customer Lead',
                    'request_count'  => $count,
                    'is_high_demand' => $count >= 3,
                    'status'         => $latest->inquiry?->cancelled_at ? 'cancelled' : ($latest->inquiry?->status ?? 'new'),
                    'created_at'     => $latest->created_at?->toIso8601String(),
                ];
            })
            ->sortByDesc('request_count')
            ->take(6)
            ->values();

        return Inertia::render('sales/dashboard', [
            'stats' => [
                'inquiries'          => $totalInquiries,
                'pendingReview'      => $pendingReview,
                'quotations'         => Quotation::count(),
                'openQuotations'     => $openQuotesCount,
                'businessClients'    => BusinessClient::count(),
                'wonCount'           => $wonCount,
                'wonValue'           => $wonValue,
                'winRate'            => $winRate,
                'lostCount'          => $lostCount,
                'lostValue'          => $lostValue,
                'potentialValue'     => $potentialValue,
                'newProductRequests' => InquiryCustomization::where('customization_type', 'like', 'New Product Request%')->count(),
            ],
            'lostReasons'        => array_slice($lostLeadsData['reasons'] ?? [], 0, 5),
            'packageDemand'      => $productDemand['package_demand'] ?? [],
            'newProductRequests' => $newProductRequests,
            'recentInquiries'    => Inquiry::with('client')
                ->orderByDesc('created_at')
                ->limit(8)
                ->get()
                ->map(fn ($i) => [
                    'inquiry_id' => $i->inquiry_id,
                    'status'     => $i->cancelled_at ? 'cancelled' : $i->status,
                    'created_at' => $i->created_at,
                    'client'     => $i->client ? ['business_name' => $i->client->business_name] : null,
                ]),
        ]);
    }
}
