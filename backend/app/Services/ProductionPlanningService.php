<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ProductionSchedule;
use App\Models\SystemSetting;
use Carbon\Carbon;

class ProductionPlanningService
{
    public const DEFAULT_DAILY_CAPACITY = 500;

    public const RUSH_DAYS_THRESHOLD = 3;
    public const HIGH_DAYS_THRESHOLD = 7;

    /**
     * Resolve the configured daily plant capacity (units/day) from system_settings,
     * falling back to DEFAULT_DAILY_CAPACITY.
     */
    public static function getDailyCapacity(): int
    {
        $configured = (int) SystemSetting::getValue('daily_plant_capacity', self::DEFAULT_DAILY_CAPACITY);

        return max(1, $configured ?: self::DEFAULT_DAILY_CAPACITY);
    }

    private const PRIORITY_RANK = [
        'rush'   => 3,
        'high'   => 2,
        'normal' => 1,
    ];

    /**
     * Compute the automatic priority tier from a target completion / lead-time deadline:
     *  - <= 3 days left (or overdue) => rush
     *  - 4 to 7 days left            => high
     *  - > 7 days left               => normal
     */
    public static function computeLeadTimePriority(?Carbon $targetDate): array
    {
        if (! $targetDate) {
            return ['priority' => 'normal', 'days_remaining' => null, 'label' => 'Standard lead time'];
        }

        $daysRemaining = (int) Carbon::today()->diffInDays($targetDate->copy()->startOfDay(), false);

        if ($daysRemaining <= self::RUSH_DAYS_THRESHOLD) {
            return [
                'priority'       => 'rush',
                'days_remaining' => $daysRemaining,
                'label'          => $daysRemaining < 0
                    ? 'Overdue by ' . abs($daysRemaining) . 'd · Auto-Rush'
                    : ($daysRemaining === 0 ? 'Due today · Auto-Rush' : "{$daysRemaining}d left · Auto-Rush"),
            ];
        }

        if ($daysRemaining <= self::HIGH_DAYS_THRESHOLD) {
            return [
                'priority'       => 'high',
                'days_remaining' => $daysRemaining,
                'label'          => "{$daysRemaining}d left · Auto-High",
            ];
        }

        return [
            'priority'       => 'normal',
            'days_remaining' => $daysRemaining,
            'label'          => "{$daysRemaining}d left",
        ];
    }

    /**
     * Return the higher priority between a current/manual priority and a lead-time priority.
     */
    public static function escalatePriority(string $current, string $computed): string
    {
        $currRank = self::PRIORITY_RANK[$current] ?? 1;
        $compRank = self::PRIORITY_RANK[$computed] ?? 1;

        return $compRank > $currRank ? $computed : $current;
    }

    /**
     * Automatically escalate active production schedules and orders whose remaining
     * lead time has entered the High (<=7d) or Rush (<=3d) window.
     */
    public static function syncLeadTimePriorities(): int
    {
        $updated = 0;

        $activeSchedules = ProductionSchedule::with('order')
            ->whereIn('production_status', ['scheduled', 'in_progress', 'delayed'])
            ->whereNotNull('target_end_date')
            ->get();

        foreach ($activeSchedules as $schedule) {
            $calc = self::computeLeadTimePriority(Carbon::parse($schedule->target_end_date));
            $nextPriority = self::escalatePriority($schedule->priority ?? 'normal', $calc['priority']);

            if ($nextPriority !== $schedule->priority) {
                $schedule->update(['priority' => $nextPriority]);
                $updated++;
            }

            if ($schedule->order && ! in_array($schedule->order->status, ['completed', 'cancelled'], true)) {
                $nextOrderPriority = self::escalatePriority($schedule->order->priority ?? 'normal', $nextPriority);
                if ($nextOrderPriority !== $schedule->order->priority) {
                    $schedule->order->update(['priority' => $nextOrderPriority]);
                }
            }
        }

        // Also escalate active unscheduled orders approaching their lead-time deadline
        $scheduledOrderIds = $activeSchedules->pluck('order_id')->unique()->all();
        $unscheduledOrders = Order::with(['quotation.inquiry.customizations', 'quotation.inquiry.productRequestReview.suggestedVariant.productType'])
            ->whereIn('status', ['approved', 'in_production'])
            ->whereNotIn('order_id', $scheduledOrderIds)
            ->get();

        foreach ($unscheduledOrders as $order) {
            $target = $order->estimated_completion_date
                ? Carbon::parse($order->estimated_completion_date)
                : ($order->created_at
                    ? $order->created_at->copy()->addDays((int) (InventoryService::resolveOrderProductType($order)?->lead_time_days ?? 14))
                    : null);

            $calc = self::computeLeadTimePriority($target);
            $nextPriority = self::escalatePriority($order->priority ?? 'normal', $calc['priority']);
            if ($nextPriority !== $order->priority) {
                $order->update(['priority' => $nextPriority]);
                $updated++;
            }
        }

        return $updated;
    }

    /**
     * Estimate production start, completion, and delivery/pickup dates for an order
     * using BOM raw material availability, MOQ/ordered quantity, priority, and active queue load.
     */
    public static function estimateOrderTimeline(Order $order, ?string $priority = null, ?int $dailyCapacity = null): array
    {
        $priority = $priority ?: ($order->priority ?: 'normal');
        $dailyCapacity = max(1, (int) ($dailyCapacity ?: self::getDailyCapacity()));

        $orderedQty = InventoryService::parseOrderQuantity($order);
        $productType = InventoryService::resolveOrderProductType($order);
        $availability = InventoryService::checkInventoryAvailability($order);

        $baseLeadDays = (int) ($productType?->lead_time_days ?? 14);
        if ($priority === 'rush') {
            $baseLeadDays = max(3, (int) ceil($baseLeadDays * 0.65));
        } elseif ($priority === 'high') {
            $baseLeadDays = max(5, (int) ceil($baseLeadDays * 0.85));
        }

        $productionDays = max(1, (int) ceil($orderedQty / $dailyCapacity));

        // Calculate queue backlog from active schedules ahead of or equal to this order's priority
        $myRank = self::PRIORITY_RANK[$priority] ?? 1;
        $activeSchedules = ProductionSchedule::whereIn('production_status', ['scheduled', 'in_progress', 'delayed'])
            ->where('order_id', '!=', $order->order_id)
            ->get();

        $queuedUnitsAhead = 0;
        foreach ($activeSchedules as $sched) {
            $schedRank = self::PRIORITY_RANK[$sched->priority ?? 'normal'] ?? 1;
            if ($sched->production_status === 'in_progress' || $schedRank >= $myRank) {
                $queuedUnitsAhead += max(0, (int) $sched->planned_quantity);
            }
        }
        $queueDelayDays = (int) ceil($queuedUnitsAhead / $dailyCapacity);

        // If raw materials are short, add the longest restock lead time
        $restockDelayDays = 0;
        if (! $availability['can_fulfill'] && ! empty($availability['shortages'])) {
            $restockDelayDays = max(array_map(fn ($s) => (int) ($s['restock_lead_days'] ?? 7), $availability['shortages']));
        }

        $today = Carbon::today();
        $recommendedStart = $today->copy()->addDays($queueDelayDays + $restockDelayDays);
        $effectiveDuration = max($productionDays, min($baseLeadDays, $productionDays + 4));
        $estimatedCompletion = $recommendedStart->copy()->addDays($effectiveDuration);
        $estimatedDelivery = $estimatedCompletion->copy()->addDays(2);

        return [
            'ordered_quantity'          => $orderedQty,
            'daily_capacity_units'      => $dailyCapacity,
            'priority'                  => $priority,
            'base_lead_days'            => $baseLeadDays,
            'production_days'           => $productionDays,
            'queue_units_ahead'         => $queuedUnitsAhead,
            'queue_delay_days'          => $queueDelayDays,
            'restock_delay_days'        => $restockDelayDays,
            'recommended_start_date'    => $recommendedStart->format('Y-m-d'),
            'estimated_completion_date' => $estimatedCompletion->format('Y-m-d'),
            'estimated_delivery_date'   => $estimatedDelivery->format('Y-m-d'),
            'inventory_ready'           => $availability['can_fulfill'],
            'shortages'                 => $availability['shortages'],
            'expiry_risks'              => $availability['expiry_risks'],
        ];
    }

    /**
     * Summary metrics for the Order Manager dashboard and schedule view.
     */
    public static function getCapacityOverview(): array
    {
        $activeSchedules = ProductionSchedule::whereIn('production_status', ['scheduled', 'in_progress', 'delayed'])->get();
        $totalQueuedUnits = (int) $activeSchedules->sum('planned_quantity');
        $delayedCount = $activeSchedules->filter(fn ($s) => $s->production_status === 'delayed' || $s->is_overdue)->count();
        $priorityCount = $activeSchedules->filter(fn ($s) => in_array($s->priority, ['high', 'rush'], true))->count();

        $dailyCapacity = self::getDailyCapacity();

        return [
            'daily_capacity_units' => $dailyCapacity,
            'active_schedules'     => $activeSchedules->count(),
            'total_queued_units'   => $totalQueuedUnits,
            'backlog_days'         => (int) ceil($totalQueuedUnits / $dailyCapacity),
            'delayed_schedules'    => $delayedCount,
            'priority_schedules'   => $priorityCount,
        ];
    }
}
