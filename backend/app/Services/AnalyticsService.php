<?php

namespace App\Services;

use App\Models\ClientPackagingBalance;
use App\Models\DeliveryBatch;
use App\Models\Inquiry;
use App\Models\InquiryCustomization;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductionSchedule;
use App\Models\ProductRequestReview;
use App\Models\Quotation;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AnalyticsService
{
    /**
     * Return a ranked leaderboard of top-buying clients, including a
     * "likely to order next" forecast flag.
     */
    public function topBuyers(int $limit = 8, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $now = now();

        $orderStatsQuery = Order::where('status', '!=', 'cancelled');
        $inquiryCountsQuery = Inquiry::query();
        if ($from && $to) {
            $orderStatsQuery->whereBetween('created_at', [$from, $to]);
            $inquiryCountsQuery->whereBetween('created_at', [$from, $to]);
        }

        $orderStats = $orderStatsQuery
            ->selectRaw('client_id, COUNT(*) as order_count, SUM(total_amount) as total_spent, MAX(created_at) as last_order_at')
            ->groupBy('client_id')
            ->get()
            ->keyBy('client_id');

        $inquiryCounts = $inquiryCountsQuery
            ->selectRaw('client_id, COUNT(*) as inquiry_count')
            ->groupBy('client_id')
            ->get()
            ->keyBy('client_id');

        $clientsWithOpenInquiries = Inquiry::whereIn('status', ['new', 'for_quotation', 'follow_up', 'quotation_sent'])
            ->whereNull('cancelled_at')
            ->whereDoesntHave('quotation', fn ($q) => $q->whereHas('order'))
            ->pluck('client_id')
            ->unique()
            ->flip();

        $clientIds = $orderStats->keys()->merge($inquiryCounts->keys())->unique();

        $scored = $clientIds->map(function ($clientId) use ($orderStats, $inquiryCounts, $clientsWithOpenInquiries, $now) {
            $orders = $orderStats->get($clientId);
            $inquiries = $inquiryCounts->get($clientId);

            $orderCount = $orders?->order_count ?? 0;
            $totalSpent = (float) ($orders?->total_spent ?? 0);
            $inquiryCount = $inquiries?->inquiry_count ?? 0;
            $lastOrderAt = $orders?->last_order_at ? Carbon::parse($orders->last_order_at) : null;

            $recencyBonus = 0;
            if ($lastOrderAt) {
                $daysSince = $lastOrderAt->diffInDays($now);
                if ($daysSince <= 30) {
                    $recencyBonus = 30;
                } elseif ($daysSince <= 60) {
                    $recencyBonus = 15;
                }
            }

            $score = ($totalSpent * 0.5) + ($orderCount * 20) + ($inquiryCount * 10) + $recencyBonus;

            return [
                'client_id'        => $clientId,
                'order_count'      => $orderCount,
                'total_spent'      => $totalSpent,
                'inquiry_count'    => $inquiryCount,
                'last_order_at'    => $lastOrderAt?->toISOString(),
                'score'            => round($score, 2),
                'has_open_inquiry' => isset($clientsWithOpenInquiries[$clientId]),
            ];
        })
        ->filter(fn ($row) => $row['order_count'] > 0 || $row['inquiry_count'] > 0)
        ->sortByDesc('score')
        ->values()
        ->take($limit);

        $scores = $scored->pluck('score');
        $topThreshold = $scores->count() > 0
            ? $scores->sortDesc()->values()->get((int) floor($scores->count() * 0.25)) ?? $scores->first()
            : 0;

        $clientModels = \App\Models\BusinessClient::whereIn('client_id', $scored->pluck('client_id'))
            ->get(['client_id', 'business_name'])
            ->keyBy('client_id');

        $maxScore = $scored->max('score') ?: 1;

        return $scored->map(function ($row) use ($clientModels, $topThreshold, $maxScore) {
            $client = $clientModels->get($row['client_id']);
            return [
                'client_id'      => $row['client_id'],
                'business_name'  => $client?->business_name ?? "Client #{$row['client_id']}",
                'order_count'    => $row['order_count'],
                'total_spent'    => $row['total_spent'],
                'inquiry_count'  => $row['inquiry_count'],
                'last_order_at'  => $row['last_order_at'],
                'score'          => $row['score'],
                'score_pct'      => round(($row['score'] / $maxScore) * 100),
                'is_likely_next' => $row['has_open_inquiry'] && $row['score'] >= $topThreshold,
            ];
        })->values()->all();
    }

    /** Return real, consistently scoped data for every analytics period. */
    public function periods(): array
    {
        $definitions = [
            'daily'   => [collect(range(6, 0))->map(fn (int $offset) => now()->startOfDay()->subDays($offset)), 'Y-m-d', 'D'],
            'weekly'  => [collect(range(7, 0))->map(fn (int $offset) => now()->startOfWeek()->subWeeks($offset)), 'o-W', 'M j'],
            'monthly' => [collect(range(5, 0))->map(fn (int $offset) => now()->startOfMonth()->subMonths($offset)), 'Y-m', 'M'],
            'yearly'  => [collect(range(4, 0))->map(fn (int $offset) => now()->startOfYear()->subYears($offset)), 'Y', 'Y'],
        ];

        return collect($definitions)->map(function (array $definition) {
            [$buckets, $keyFormat, $labelFormat] = $definition;
            $from = $buckets->first()->copy()->startOfDay();
            $to = now()->endOfDay();

            $inquiryIds = Inquiry::whereBetween('created_at', [$from, $to])->pluck('inquiry_id');
            $inquiriesCount = $inquiryIds->count();
            $quotedCount = $inquiryIds->isNotEmpty()
                ? Quotation::whereIn('inquiry_id', $inquiryIds)->distinct('inquiry_id')->count('inquiry_id')
                : 0;
            $paidCount = $inquiryIds->isNotEmpty()
                ? Quotation::whereIn('inquiry_id', $inquiryIds)->whereNotNull('payment_submitted_at')->distinct('inquiry_id')->count('inquiry_id')
                : 0;
            $convertedCount = $inquiryIds->isNotEmpty()
                ? Order::whereHas('quotation', fn ($q) => $q->whereIn('inquiry_id', $inquiryIds))
                    ->where('status', '!=', 'cancelled')
                    ->count()
                : 0;

            $activeOrders = Order::whereBetween('created_at', [$from, $to])
                ->where('status', '!=', 'cancelled');

            return [
                'context'         => $this->rangeLabel($from, $to),
                'activity'        => $this->activityBuckets($buckets, $keyFormat, $labelFormat),
                'statusBreakdown' => $this->orderStatusBreakdown($from, $to),
                'funnel'          => [
                    ['label' => 'Inquiries', 'value' => $inquiriesCount],
                    ['label' => 'Quotes Sent', 'value' => $quotedCount],
                    ['label' => 'Payment Proofs', 'value' => $paidCount],
                    ['label' => 'Converted Orders', 'value' => $convertedCount],
                ],
                'conversionRate'  => $inquiriesCount > 0 ? round(($convertedCount / $inquiriesCount) * 100, 1) : 0.0,
                'activeOrders'    => (clone $activeOrders)->count(),
                'totalRevenue'    => (float) (clone $activeOrders)->sum('total_amount'),
            ];
        })->all();
    }

    /** Return real, consistently scoped data for a custom [from, to] date range. */
    public function customPeriod(Carbon $from, Carbon $to): array
    {
        $start = $from->copy()->startOfDay();
        $end = $to->copy()->endOfDay();
        $spanDays = max(1, (int) $start->diffInDays($end) + 1);

        if ($spanDays <= 31) {
            $buckets = collect(range(0, $spanDays - 1))
                ->map(fn (int $offset) => $start->copy()->addDays($offset));
            $keyFormat = 'Y-m-d';
            $labelFormat = $spanDays <= 10 ? 'M j' : 'j';
        } elseif ($spanDays <= 180) {
            $buckets = collect();
            $cursor = $start->copy()->startOfWeek();
            while ($cursor->lte($end)) {
                $buckets->push($cursor->copy());
                $cursor->addWeek();
            }
            $keyFormat = 'o-W';
            $labelFormat = 'M j';
        } else {
            $buckets = collect();
            $cursor = $start->copy()->startOfMonth();
            while ($cursor->lte($end)) {
                $buckets->push($cursor->copy());
                $cursor->addMonth();
            }
            $keyFormat = 'Y-m';
            $labelFormat = 'M Y';
        }

        $inquiryIds = Inquiry::whereBetween('created_at', [$start, $end])->pluck('inquiry_id');
        $inquiriesCount = $inquiryIds->count();
        $quotedCount = $inquiryIds->isNotEmpty()
            ? Quotation::whereIn('inquiry_id', $inquiryIds)->distinct('inquiry_id')->count('inquiry_id')
            : 0;
        $paidCount = $inquiryIds->isNotEmpty()
            ? Quotation::whereIn('inquiry_id', $inquiryIds)->whereNotNull('payment_submitted_at')->distinct('inquiry_id')->count('inquiry_id')
            : 0;
        $convertedCount = $inquiryIds->isNotEmpty()
            ? Order::whereHas('quotation', fn ($q) => $q->whereIn('inquiry_id', $inquiryIds))
                ->where('status', '!=', 'cancelled')
                ->count()
            : 0;

        $activeOrders = Order::whereBetween('created_at', [$start, $end])
            ->where('status', '!=', 'cancelled');

        $inquiries = Inquiry::whereBetween('created_at', [$start, $end])->get(['created_at']);
        $orders = Order::whereBetween('created_at', [$start, $end])
            ->where('status', '!=', 'cancelled')
            ->get(['created_at']);

        $activity = $buckets->map(fn (Carbon $bucket) => [
            'label'     => $bucket->format($labelFormat),
            'inquiries' => $inquiries->filter(fn ($item) => $item->created_at->format($keyFormat) === $bucket->format($keyFormat))->count(),
            'orders'    => $orders->filter(fn ($item) => $item->created_at->format($keyFormat) === $bucket->format($keyFormat))->count(),
        ])->values()->all();

        return [
            'context'         => $this->rangeLabel($start, $end),
            'activity'        => $activity,
            'statusBreakdown' => $this->orderStatusBreakdown($start, $end),
            'funnel'          => [
                ['label' => 'Inquiries', 'value' => $inquiriesCount],
                ['label' => 'Quotes Sent', 'value' => $quotedCount],
                ['label' => 'Payment Proofs', 'value' => $paidCount],
                ['label' => 'Converted Orders', 'value' => $convertedCount],
            ],
            'conversionRate'  => $inquiriesCount > 0 ? round(($convertedCount / $inquiriesCount) * 100, 1) : 0.0,
            'activeOrders'    => (clone $activeOrders)->count(),
            'totalRevenue'    => (float) (clone $activeOrders)->sum('total_amount'),
        ];
    }

    /**
     * Sales performance, quotation win rate, payment collections, and repeat-order opportunities.
     */
    public function salesPerformance(?Carbon $from = null, ?Carbon $to = null): array
    {
        $quotesBase = Quotation::query();
        $activeOrders = Order::where('status', '!=', 'cancelled');

        if ($from && $to) {
            $quotesBase->whereBetween('created_at', [$from, $to]);
            $activeOrders->whereBetween('created_at', [$from, $to]);
        }

        $totalQuotes = (clone $quotesBase)->count();
        $acceptedQuotes = (clone $quotesBase)->where('status', 'accepted')->count();
        $rejectedQuotes = (clone $quotesBase)->where('status', 'rejected')->count();
        $pendingQuotes = (clone $quotesBase)->where('status', 'sent')->count();

        $activeCount = (clone $activeOrders)->count();
        $totalContractValue = (float) (clone $activeOrders)->sum('total_amount');
        $avgOrderValue = $activeCount > 0 ? round($totalContractValue / $activeCount, 2) : 0.0;

        $initialCollected = (float) (clone $activeOrders)
            ->whereNotNull('initial_payment_verified_at')
            ->sum('initial_payment_amount');
        $balanceCollected = (float) (clone $activeOrders)
            ->whereNotNull('balance_payment_verified_at')
            ->sum('balance_payment_amount');
        $outstandingBalance = (float) (clone $activeOrders)
            ->whereNull('balance_payment_verified_at')
            ->sum('balance_payment_amount');

        $repeatOpportunities = ClientPackagingBalance::with('client')
            ->where('status', 'active')
            ->orderByDesc('remaining_pouches')
            ->limit(6)
            ->get()
            ->map(fn ($b) => [
                'balance_id'        => $b->balance_id,
                'business_name'     => $b->client?->business_name ?? "Client #{$b->client_id}",
                'brand_name'        => $b->brand_name,
                'package_slug'      => $b->package_slug,
                'remaining_pouches' => $b->remaining_pouches,
                'total_pouches'     => $b->total_pouches,
                'expires_at'        => $b->expires_at?->format('Y-m-d'),
                'est_reorder_value' => round($b->remaining_pouches * (float) $b->production_unit_cost, 2),
            ])
            ->values()
            ->all();

        return [
            'total_quotations'     => $totalQuotes,
            'accepted_quotations'  => $acceptedQuotes,
            'rejected_quotations'  => $rejectedQuotes,
            'pending_quotations'   => $pendingQuotes,
            'quote_win_rate'       => $totalQuotes > 0 ? round(($acceptedQuotes / $totalQuotes) * 100, 1) : 0.0,
            'total_contract_value' => $totalContractValue,
            'average_order_value'  => $avgOrderValue,
            'total_collected'      => round($initialCollected + $balanceCollected, 2),
            'outstanding_balance'  => round($outstandingBalance, 2),
            'repeat_opportunities' => $repeatOpportunities,
        ];
    }

    /**
     * Lost & cancelled inquiries and cancelled orders analytics with most-common reason breakdown.
     */
    public function lostLeadsAnalytics(?Carbon $from = null, ?Carbon $to = null): array
    {
        $totalInquiriesQuery = Inquiry::query();
        $lostInquiriesQuery = Inquiry::with('client')
            ->where(function ($q) {
                $q->whereNotNull('cancelled_at')
                    ->orWhereIn('status', ['cancelled', 'lost']);
            });

        $totalOrdersQuery = Order::query();
        $cancelledOrdersQuery = Order::with(['client', 'quotation.inquiry'])
            ->where('status', 'cancelled');

        if ($from && $to) {
            $totalInquiriesQuery->whereBetween('created_at', [$from, $to]);
            $lostInquiriesQuery->whereBetween('created_at', [$from, $to]);
            $totalOrdersQuery->whereBetween('created_at', [$from, $to]);
            $cancelledOrdersQuery->whereBetween('created_at', [$from, $to]);
        }

        $totalInquiries = $totalInquiriesQuery->count();
        $lostInquiries = $lostInquiriesQuery->orderByDesc('updated_at')->get();
        $lostCount = $lostInquiries->count();

        $reasons = $lostInquiries
            ->groupBy(function ($inq) {
                $r = trim((string) ($inq->cancellation_reason ?? ''));
                return $r !== '' ? $r : 'No reason specified';
            })
            ->map(fn ($group, $reason) => [
                'reason'     => $reason,
                'count'      => $group->count(),
                'percentage' => $lostCount > 0 ? round(($group->count() / $lostCount) * 100, 1) : 0.0,
            ])
            ->sortByDesc('count')
            ->values()
            ->all();

        $totalOrders = $totalOrdersQuery->count();
        $cancelledOrders = $cancelledOrdersQuery->orderByDesc('updated_at')->get();
        $cancelledOrdersCount = $cancelledOrders->count();

        $orderReasons = $cancelledOrders
            ->groupBy(function ($order) {
                $r = trim((string) ($order->quotation?->inquiry?->cancellation_reason ?? ''));
                return $r !== '' ? $r : 'Cancelled during order processing';
            })
            ->map(fn ($group, $reason) => [
                'reason'     => $reason,
                'count'      => $group->count(),
                'percentage' => $cancelledOrdersCount > 0 ? round(($group->count() / $cancelledOrdersCount) * 100, 1) : 0.0,
            ])
            ->sortByDesc('count')
            ->values()
            ->all();

        // Combined frequency across both inquiries and orders
        $combinedMap = [];
        foreach ($reasons as $row) {
            $key = strtolower($row['reason']);
            $combinedMap[$key] = [
                'reason'        => $row['reason'],
                'inquiry_count' => $row['count'],
                'order_count'   => 0,
                'total'         => $row['count'],
            ];
        }
        foreach ($orderReasons as $row) {
            $key = strtolower($row['reason']);
            if (! isset($combinedMap[$key])) {
                $combinedMap[$key] = [
                    'reason'        => $row['reason'],
                    'inquiry_count' => 0,
                    'order_count'   => $row['count'],
                    'total'         => $row['count'],
                ];
            } else {
                $combinedMap[$key]['order_count'] += $row['count'];
                $combinedMap[$key]['total'] += $row['count'];
            }
        }

        $totalCancelledCombined = $lostCount + $cancelledOrdersCount;
        $combinedReasons = collect($combinedMap)
            ->map(fn ($row) => [
                ...$row,
                'percentage' => $totalCancelledCombined > 0
                    ? round(($row['total'] / $totalCancelledCombined) * 100, 1)
                    : 0.0,
            ])
            ->sortByDesc('total')
            ->values()
            ->all();

        $pickTopReason = static function (array $list, string $countKey = 'count'): ?array {
            if (empty($list)) {
                return null;
            }
            foreach ($list as $item) {
                $lower = strtolower((string) ($item['reason'] ?? ''));
                if ($lower !== 'no reason specified' && $lower !== 'cancelled during order processing') {
                    return $item;
                }
            }
            return $list[0];
        };

        $unavailableReviews = ProductRequestReview::where('status', 'unavailable')->count();

        $flaggedClients = \App\Models\BusinessClient::where('is_flagged_nuisance', true)
            ->orderByDesc('nuisance_flagged_at')
            ->limit(8)
            ->get()
            ->map(fn ($c) => [
                'client_id'     => $c->client_id,
                'business_name' => $c->business_name,
                'strikes'       => (int) $c->nuisance_strikes,
                'reason'        => $c->nuisance_reason ?: 'Flagged as nuisance client',
                'flagged_at'    => $c->nuisance_flagged_at?->format('Y-m-d'),
            ])
            ->values()
            ->all();

        return [
            'total_inquiries'            => $totalInquiries,
            'lost_count'                 => $lostCount,
            'lost_rate'                  => $totalInquiries > 0 ? round(($lostCount / $totalInquiries) * 100, 1) : 0.0,
            'total_orders'               => $totalOrders,
            'cancelled_orders_count'     => $cancelledOrdersCount,
            'cancelled_orders_rate'      => $totalOrders > 0 ? round(($cancelledOrdersCount / $totalOrders) * 100, 1) : 0.0,
            'most_common_inquiry_reason' => $pickTopReason($reasons),
            'most_common_order_reason'   => $pickTopReason($orderReasons),
            'most_common_overall'        => $pickTopReason($combinedReasons, 'total'),
            'unavailable_reviews'        => $unavailableReviews,
            'reasons'                    => $reasons,
            'order_cancellation_reasons' => $orderReasons,
            'combined_reasons'           => $combinedReasons,
            'flagged_clients'            => $flaggedClients,
            'recent_lost'                => $lostInquiries->take(6)->map(fn ($i) => [
                'inquiry_id'    => $i->inquiry_id,
                'business_name' => $i->client?->business_name ?? 'Client',
                'reason'        => $i->cancellation_reason ?: 'No reason specified',
                'date'          => ($i->cancelled_at ?? $i->updated_at)?->format('Y-m-d'),
            ])->values()->all(),
        ];
    }

    /**
     * Product demand, requested packages/packaging, and Product Control review analytics.
     */
    public function productDemandAnalytics(): array
    {
        $packageDemand = InquiryCustomization::selectRaw("COALESCE(NULLIF(selected_package, ''), NULLIF(packaging_type, ''), 'Standard') as label, COUNT(*) as total")
            ->groupBy('label')
            ->orderByDesc('total')
            ->limit(6)
            ->get()
            ->map(fn ($r) => ['label' => ucfirst((string) $r->label), 'count' => (int) $r->total])
            ->values()
            ->all();

        $packagingDemand = InquiryCustomization::whereNotNull('packaging_type')
            ->where('packaging_type', '!=', '')
            ->selectRaw('packaging_type as label, COUNT(*) as total')
            ->groupBy('packaging_type')
            ->orderByDesc('total')
            ->limit(6)
            ->get()
            ->map(fn ($r) => ['label' => (string) $r->label, 'count' => (int) $r->total])
            ->values()
            ->all();

        $reviewCounts = ProductRequestReview::selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $totalReviews = (int) $reviewCounts->sum();
        $approvedReviews = (int) (($reviewCounts['available'] ?? 0) + ($reviewCounts['alternative'] ?? 0));

        return [
            'package_demand'   => $packageDemand,
            'packaging_demand' => $packagingDemand,
            'reviews'          => [
                'total'       => $totalReviews,
                'pending'     => (int) ($reviewCounts['pending'] ?? 0),
                'available'   => (int) ($reviewCounts['available'] ?? 0),
                'alternative' => (int) ($reviewCounts['alternative'] ?? 0),
                'unavailable' => (int) ($reviewCounts['unavailable'] ?? 0),
                'approval_rate' => $totalReviews > 0 ? round(($approvedReviews / $totalReviews) * 100, 1) : 0.0,
            ],
        ];
    }

    /**
     * Production schedules, priority orders, and delivery batch analytics.
     */
    public function productionAndOrderAnalytics(?Carbon $from = null, ?Carbon $to = null): array
    {
        $schedulesQuery = ProductionSchedule::with('order.client');
        $ordersQuery = Order::with('client');
        $batchesQuery = DeliveryBatch::with('order.client');

        if ($from && $to) {
            $schedulesQuery->whereBetween('created_at', [$from, $to]);
            $ordersQuery->whereBetween('created_at', [$from, $to]);
            $batchesQuery->whereBetween('created_at', [$from, $to]);
        }

        $schedules = $schedulesQuery->orderByDesc('production_start_date')->get();
        $completedSchedules = $schedules->where('production_status', 'completed');
        $inProgressSchedules = $schedules->where('production_status', 'in_progress');
        $scheduledOnly = $schedules->where('production_status', 'scheduled');
        $delayedSchedules = $schedules->filter(
            fn ($s) => $s->production_status === 'delayed' || ($s->is_overdue && ! in_array($s->production_status, ['completed', 'cancelled'], true))
        );

        $onTimeCount = $completedSchedules->filter(function ($s) {
            if (! $s->actual_end_date || ! $s->target_end_date) {
                return true;
            }
            return Carbon::parse($s->actual_end_date)->lte(Carbon::parse($s->target_end_date));
        })->count();

        $allOrders = $ordersQuery->get();
        $activeOrders = $allOrders->whereNotIn('status', ['completed', 'cancelled']);
        $priorityCounts = $activeOrders->groupBy(fn ($o) => $o->priority ?: 'normal')->map->count();

        $scheduledOrderIds = ProductionSchedule::whereNotIn('production_status', ['cancelled'])
            ->pluck('order_id')
            ->unique()
            ->all();
        $awaitingScheduleCount = $allOrders
            ->whereIn('status', ['approved', 'in_production'])
            ->whereNotIn('order_id', $scheduledOrderIds)
            ->count();

        // Delivery Batches: count explicit DeliveryBatch records PLUS any order that is ready for pickup /
        // for delivery / delivered / completed without explicit split delivery batches so total available
        // delivery batches (X in delivered/X) accurately reflects real fulfillment availability.
        $batches = $batchesQuery->get();
        $ordersWithExplicitBatches = $batches->pluck('order_id')->unique()->all();

        $implicitDeliverableOrders = $allOrders->filter(
            fn ($o) => ! in_array($o->order_id, $ordersWithExplicitBatches, true)
                && in_array($o->status, ['packed', 'ready_for_pickup', 'for_delivery', 'delivered', 'completed'], true)
        );

        $deliveredCount = $batches->where('delivery_status', 'delivered')->count()
            + $implicitDeliverableOrders->whereIn('status', ['delivered', 'completed'])->count();
        $inTransitCount = $batches->where('delivery_status', 'for_delivery')->count()
            + $implicitDeliverableOrders->where('status', 'for_delivery')->count();
        $readyForPickupCount = $batches->where('delivery_status', 'ready_for_pickup')->count()
            + $implicitDeliverableOrders->where('status', 'ready_for_pickup')->count();
        $scheduledDeliveryCount = $batches->whereIn('delivery_status', ['scheduled', 'packed'])->count()
            + $implicitDeliverableOrders->where('status', 'packed')->count();

        $totalAvailableDeliveryBatches = $batches->count() + $implicitDeliverableOrders->count();

        $completedOrders = $allOrders->filter(fn ($o) => $o->status === 'completed' && $o->completed_at);
        $avgTurnaroundDays = $completedOrders->count() > 0
            ? round($completedOrders->avg(fn ($o) => $o->created_at->diffInDays($o->completed_at)), 1)
            : null;

        // Recent batch details for visibility in the Production & Delivery Performance card
        $recentBatches = $schedules->take(6)->map(fn ($s) => [
            'schedule_id'       => $s->schedule_id,
            'order_id'          => $s->order_id,
            'batch_code'        => $s->batch_code ?? "Order #{$s->order_id}",
            'client_name'       => $s->order?->client?->business_name ?? "Order #{$s->order_id}",
            'planned_quantity'  => (int) $s->planned_quantity,
            'priority'          => $s->priority ?? 'normal',
            'production_status' => $s->production_status,
            'target_end_date'   => $s->target_end_date?->format('Y-m-d'),
            'is_overdue'        => (bool) $s->is_overdue,
        ])->values()->all();

        return [
            'capacity'            => ProductionPlanningService::getCapacityOverview(),
            'total_schedules'     => $schedules->count(),
            'completed_schedules' => $completedSchedules->count(),
            'in_progress_count'   => $inProgressSchedules->count(),
            'scheduled_count'     => $scheduledOnly->count(),
            'delayed_count'       => $delayedSchedules->count(),
            'awaiting_schedule'   => $awaitingScheduleCount,
            'total_planned_units' => (int) $schedules->where('production_status', '!=', 'cancelled')->sum('planned_quantity'),
            'completed_units'     => (int) $completedSchedules->sum('planned_quantity'),
            'on_time_rate'        => $completedSchedules->count() > 0
                ? round(($onTimeCount / $completedSchedules->count()) * 100, 1)
                : 100.0,
            'priority_breakdown'  => [
                'rush'   => (int) ($priorityCounts['rush'] ?? 0),
                'high'   => (int) ($priorityCounts['high'] ?? 0),
                'normal' => (int) ($priorityCounts['normal'] ?? 0),
            ],
            'delivery_batches'    => [
                'total'            => $totalAvailableDeliveryBatches,
                'delivered'        => $deliveredCount,
                'in_transit'       => $inTransitCount,
                'ready_for_pickup' => $readyForPickupCount,
                'scheduled'        => $scheduledDeliveryCount,
            ],
            'avg_turnaround_days' => $avgTurnaroundDays,
            'recent_batches'      => $recentBatches,
        ];
    }

    /**
     * Raw materials inventory health, valuation, overstock, and expiration risks.
     */
    public function inventoryRiskAnalytics(): array
    {
        $products = Product::with('category')->get();

        $totalValue = $products->sum(fn ($p) => (float) $p->stock_quantity * (float) $p->price);
        $outOfStock = $products->filter(fn ($p) => (float) $p->stock_quantity <= 0);
        $reorder = $products->filter(fn ($p) => $p->stock_status === 'reorder');
        $overstock = $products->filter(fn ($p) => $p->stock_status === 'overstock');
        $expiringSoon = $products->filter(fn ($p) => $p->expiry_status === 'expiring_soon');
        $expired = $products->filter(fn ($p) => $p->expiry_status === 'expired');

        $criticalItems = $products
            ->filter(fn ($p) => in_array($p->stock_status, ['out_of_stock', 'reorder', 'overstock'], true)
                || in_array($p->expiry_status, ['expired', 'expiring_soon'], true))
            ->take(8)
            ->map(fn ($p) => [
                'product_id'      => $p->product_id,
                'name'            => $p->name,
                'sku'             => $p->sku,
                'stock_quantity'  => (float) $p->stock_quantity,
                'unit_of_measure' => $p->unit_of_measure,
                'stock_status'    => $p->stock_status,
                'expiry_status'   => $p->expiry_status,
                'expiration_date' => $p->expiration_date?->format('Y-m-d'),
            ])
            ->values()
            ->all();

        return [
            'total_materials'  => $products->count(),
            'total_valuation'  => round($totalValue, 2),
            'out_of_stock'     => $outOfStock->count(),
            'reorder_alert'    => $reorder->count(),
            'overstock'        => $overstock->count(),
            'expiring_soon'    => $expiringSoon->count(),
            'expired'          => $expired->count(),
            'critical_items'   => $criticalItems,
        ];
    }

    private function activityBuckets(Collection $buckets, string $keyFormat, string $labelFormat): array
    {
        $from = $buckets->first();
        $inquiries = Inquiry::where('created_at', '>=', $from)->get(['created_at']);
        $orders = Order::where('created_at', '>=', $from)
            ->where('status', '!=', 'cancelled')
            ->get(['created_at']);

        return $buckets->map(fn (Carbon $bucket) => [
            'label'     => $bucket->format($labelFormat),
            'inquiries' => $inquiries->filter(fn ($item) => $item->created_at->format($keyFormat) === $bucket->format($keyFormat))->count(),
            'orders'    => $orders->filter(fn ($item) => $item->created_at->format($keyFormat) === $bucket->format($keyFormat))->count(),
        ])->values()->all();
    }

    private function orderStatusBreakdown(Carbon $from, Carbon $to): array
    {
        $counts = Order::whereBetween('created_at', [$from, $to])
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return collect([
            ['label' => 'Approved', 'status' => 'approved', 'color' => '#2563eb'],
            ['label' => 'In production', 'status' => 'in_production', 'color' => '#9333ea'],
            ['label' => 'Ready / For delivery', 'status' => 'ready_for_pickup', 'color' => '#d97706'],
            ['label' => 'Completed', 'status' => 'completed', 'color' => '#059669'],
            ['label' => 'Cancelled', 'status' => 'cancelled', 'color' => '#e11d48'],
        ])->map(fn (array $item) => [
            'label' => $item['label'],
            'color' => $item['color'],
            'value' => (int) match ($item['status']) {
                'in_production'    => ($counts['in_production'] ?? 0) + ($counts['packed'] ?? 0),
                'ready_for_pickup' => ($counts['ready_for_pickup'] ?? 0) + ($counts['for_delivery'] ?? 0),
                'completed'        => ($counts['completed'] ?? 0) + ($counts['delivered'] ?? 0),
                default            => ($counts[$item['status']] ?? 0),
            },
        ])->all();
    }

    private function rangeLabel(Carbon $from, Carbon $to): string
    {
        return $from->isSameYear($to)
            ? $from->format('M j') . ' – ' . $to->format('M j, Y')
            : $from->format('M j, Y') . ' – ' . $to->format('M j, Y');
    }

    /**
     * Full business history for a client: spend summary, most-ordered products,
     * detailed order history, inquiries, and stored packaging balances.
     */
    public function clientHistory(int $clientId): array
    {
        $client = \App\Models\BusinessClient::with('user')->findOrFail($clientId);

        $orders = Order::with([
            'quotation.inquiry.customizations',
            'items.product',
            'latestProductionSchedule',
        ])
            ->where('client_id', $clientId)
            ->orderByDesc('created_at')
            ->get();

        $inquiries = Inquiry::with(['customizations', 'quotation'])
            ->where('client_id', $clientId)
            ->orderByDesc('created_at')
            ->get();

        $balances = ClientPackagingBalance::where('client_id', $clientId)
            ->orderByDesc('remaining_pouches')
            ->get();

        $nonCancelledOrders = $orders->where('status', '!=', 'cancelled');
        $totalSpent = (float) $nonCancelledOrders->sum('total_amount');
        $activeOrdersCount = $nonCancelledOrders->whereNotIn('status', ['completed'])->count();
        $completedOrdersCount = $nonCancelledOrders->where('status', 'completed')->count();
        $cancelledOrdersCount = $orders->where('status', 'cancelled')->count();

        $totalPaid = (float) $nonCancelledOrders->sum(function ($o) {
            $paid = 0.0;
            if ($o->initial_payment_verified_at) {
                $paid += (float) ($o->initial_payment_amount ?? 0);
            }
            if ($o->balance_payment_verified_at) {
                $paid += (float) ($o->balance_payment_amount ?? 0);
            }
            return $paid;
        });

        $outstandingBalance = (float) $nonCancelledOrders
            ->whereNull('balance_payment_verified_at')
            ->sum('balance_payment_amount');

        // Aggregate Most Ordered Products / Customizations across non-cancelled orders
        $productAgg = [];
        $orderRows = [];

        foreach ($orders as $order) {
            $qty = InventoryService::parseOrderQuantity($order);
            $firstCustom = $order->quotation?->inquiry?->customizations?->first();
            $firstItem = $order->items->first();

            $productName = trim((string) (
                $firstCustom?->customization_type
                ?: $firstItem?->product?->name
                ?: $order->quotation?->item_details
                ?: $order->quotation?->inquiry?->subject
                ?: "Order #{$order->order_id}"
            ));
            // Trim trailing " x 300 units" style suffixes for cleaner grouping
            $groupName = trim((string) preg_replace('/\s*(?:x\s*\d[\d,]*\s*(?:units?|pcs?|boxes?|bottles?)?|\(\d[\d,]*\s*(?:units?|pcs?|boxes?|bottles?)\))\s*$/i', '', $productName));
            if ($groupName === '') {
                $groupName = $productName;
            }

            if ($order->status !== 'cancelled') {
                $key = strtolower($groupName);
                if (! isset($productAgg[$key])) {
                    $productAgg[$key] = [
                        'name'            => $groupName,
                        'order_count'     => 0,
                        'total_units'     => 0,
                        'total_spent'     => 0.0,
                        'last_ordered_at' => $order->created_at?->format('Y-m-d'),
                    ];
                }
                $productAgg[$key]['order_count']++;
                $productAgg[$key]['total_units'] += $qty;
                $productAgg[$key]['total_spent'] = round($productAgg[$key]['total_spent'] + (float) $order->total_amount, 2);
            }

            $paymentStatus = 'Pending';
            if ($order->initial_payment_verified_at && ($order->balance_payment_verified_at || (float) ($order->balance_payment_amount ?? 0) <= 0)) {
                $paymentStatus = 'Fully Paid';
            } elseif ($order->initial_payment_verified_at) {
                $paymentStatus = '50% Down Verified';
            }

            $orderRows[] = [
                'order_id'                  => $order->order_id,
                'product_summary'           => $productName,
                'package'                   => $firstCustom?->selected_package ? ucfirst($firstCustom->selected_package) : null,
                'quantity'                  => $qty,
                'total_amount'              => (float) $order->total_amount,
                'status'                    => $order->status,
                'priority'                  => $order->priority ?? 'normal',
                'payment_status'            => $paymentStatus,
                'batch_code'                => $order->latestProductionSchedule?->batch_code,
                'created_at'                => $order->created_at?->format('Y-m-d'),
                'estimated_completion_date' => $order->estimated_completion_date?->format('Y-m-d'),
                'completed_at'              => $order->completed_at?->format('Y-m-d'),
            ];
        }

        $mostOrdered = collect($productAgg)
            ->sortByDesc(fn ($row) => [$row['order_count'], $row['total_units'], $row['total_spent']])
            ->values()
            ->all();

        $inquiryRows = $inquiries->map(fn ($inq) => [
            'inquiry_id'    => $inq->inquiry_id,
            'subject'       => $inq->subject ?: 'Product Inquiry',
            'status'        => $inq->cancelled_at ? 'cancelled' : $inq->status,
            'inquiry_type'  => $inq->inquiry_type ?? 'new',
            'quoted_amount' => $inq->quotation ? (float) $inq->quotation->total_amount : null,
            'created_at'    => $inq->created_at?->format('Y-m-d'),
        ])->values()->all();

        $balanceRows = $balances->map(fn ($b) => [
            'balance_id'        => $b->balance_id,
            'brand_name'        => $b->brand_name,
            'package_slug'      => $b->package_slug,
            'remaining_pouches' => (int) $b->remaining_pouches,
            'total_pouches'     => (int) $b->total_pouches,
            'status'            => $b->status,
            'expires_at'        => $b->expires_at?->format('Y-m-d'),
        ])->values()->all();

        return [
            'client' => [
                'client_id'           => $client->client_id,
                'business_name'       => $client->business_name,
                'contact_person'      => $client->contact_person,
                'contact_number'      => $client->contact_number,
                'email'               => $client->user?->email,
                'address'             => $client->address,
                'is_flagged_nuisance' => (bool) $client->is_flagged_nuisance,
                'member_since'        => $client->created_at?->format('M Y'),
            ],
            'summary' => [
                'total_spent'         => round($totalSpent, 2),
                'total_paid'          => round($totalPaid, 2),
                'outstanding_balance' => round($outstandingBalance, 2),
                'total_orders'        => $nonCancelledOrders->count(),
                'active_orders'       => $activeOrdersCount,
                'completed_orders'    => $completedOrdersCount,
                'cancelled_orders'    => $cancelledOrdersCount,
                'total_inquiries'     => $inquiries->count(),
                'avg_order_value'     => $nonCancelledOrders->count() > 0
                    ? round($totalSpent / $nonCancelledOrders->count(), 2)
                    : 0.0,
                'last_order_date'     => $nonCancelledOrders->first()?->created_at?->format('Y-m-d'),
            ],
            'most_ordered'       => $mostOrdered,
            'orders'             => $orderRows,
            'inquiries'          => $inquiryRows,
            'packaging_balances' => $balanceRows,
        ];
    }
}
