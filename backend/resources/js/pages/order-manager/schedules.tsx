import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Calendar,
    CalendarClock,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock,
    Flame,
    Gauge,
    GripVertical,
    Layers,
    PackageCheck,
    Pencil,
    Plus,
    Search,
    X,
} from 'lucide-react';
import { useMemo, useRef, useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Orders', href: '/orders' },
    { title: 'Production Schedules', href: '/production-schedules' },
];

interface ShortageItem {
    product_id: number;
    name: string;
    unit: string;
    required: number;
    available: number;
    shortage: number;
    restock_lead_days: number;
}

interface PlanningEstimate {
    ordered_quantity: number;
    daily_capacity_units: number;
    priority: 'normal' | 'high' | 'rush';
    production_days: number;
    queue_delay_days: number;
    restock_delay_days: number;
    recommended_start_date: string;
    estimated_completion_date: string;
    estimated_delivery_date: string;
    inventory_ready: boolean;
    shortages: ShortageItem[];
    expiry_risks: Array<{ name: string; expiration_date: string; expiry_status: string }>;
}

interface UnscheduledOrder {
    order_id: number;
    status: string;
    priority: 'normal' | 'high' | 'rush';
    total_amount: string;
    created_at: string;
    client: { business_name: string; contact_person: string } | null;
    planning: PlanningEstimate;
}

interface ScheduleItem {
    schedule_id: number;
    order_id: number;
    batch_code: string | null;
    production_start_date: string;
    target_end_date: string;
    actual_start_date: string | null;
    actual_end_date: string | null;
    planned_quantity: number;
    daily_capacity_units: number;
    priority: 'normal' | 'high' | 'rush';
    production_status: 'scheduled' | 'in_progress' | 'completed' | 'delayed' | 'cancelled';
    production_notes: string | null;
    is_overdue: boolean;
    order?: {
        order_id: number;
        status: string;
        client?: { business_name: string } | null;
        delivery_batches?: Array<{ batch_id: number; delivery_status: string; quantity: number }>;
    } | null;
}

interface CapacityOverview {
    daily_capacity_units: number;
    active_schedules: number;
    total_queued_units: number;
    backlog_days: number;
    delayed_schedules: number;
    priority_schedules: number;
}

interface Props {
    schedules: ScheduleItem[];
    unscheduledOrders: UnscheduledOrder[];
    capacityOverview: CapacityOverview;
    canEditCapacity?: boolean;
}

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as const;
const MONTH_NAMES = [
    'January',
    'February',
    'March',
    'April',
    'May',
    'June',
    'July',
    'August',
    'September',
    'October',
    'November',
    'December',
] as const;

function toYmd(date: Date): string {
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function addDaysYmd(ymd: string, days: number): string {
    const dt = new Date(`${ymd}T00:00:00`);
    dt.setDate(dt.getDate() + Math.max(0, days));
    return toYmd(dt);
}

function diffDaysYmd(startYmd: string, endYmd: string): number {
    const a = new Date(`${startYmd}T00:00:00`).getTime();
    const b = new Date(`${endYmd}T00:00:00`).getTime();
    return Math.max(0, Math.round((b - a) / 86400000));
}

function formatReadableDate(ymd: string): string {
    const dt = new Date(`${ymd}T00:00:00`);
    return dt.toLocaleDateString('en-PH', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
}

function priorityBadge(priority: string) {
    switch (priority) {
        case 'rush':
            return 'bg-rose-100 text-rose-700 border border-rose-300 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800';
        case 'high':
            return 'bg-amber-100 text-amber-800 border border-amber-300 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-800';
        default:
            return 'bg-slate-100 text-slate-700 border border-slate-200 dark:bg-slate-800/60 dark:text-slate-300 dark:border-slate-700';
    }
}

function scheduleStatusBadge(status: string, isOverdue: boolean) {
    if (isOverdue && status !== 'completed' && status !== 'cancelled') {
        return 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300';
    }
    switch (status) {
        case 'scheduled':
            return 'bg-blue-50 text-blue-700 dark:bg-blue-950/40 dark:text-blue-300';
        case 'in_progress':
            return 'bg-purple-50 text-purple-700 dark:bg-purple-950/40 dark:text-purple-300';
        case 'completed':
            return 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300';
        case 'delayed':
            return 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300';
        default:
            return 'bg-slate-100 text-slate-700 dark:bg-slate-800/40 dark:text-slate-300';
    }
}

function calendarPillClass(sched: ScheduleItem) {
    const priorityBorder =
        sched.priority === 'rush'
            ? 'border-l-[3px] border-l-rose-500'
            : sched.priority === 'high'
              ? 'border-l-[3px] border-l-amber-500'
              : 'border-l-[3px] border-l-slate-400/60';

    if ((sched.is_overdue && sched.production_status !== 'completed' && sched.production_status !== 'cancelled') || sched.production_status === 'delayed') {
        return cn(priorityBorder, 'bg-rose-500/15 text-rose-800 hover:bg-rose-500/25 dark:text-rose-200');
    }
    switch (sched.production_status) {
        case 'in_progress':
            return cn(priorityBorder, 'bg-purple-500/15 text-purple-800 hover:bg-purple-500/25 dark:text-purple-200');
        case 'completed':
            return cn(priorityBorder, 'bg-emerald-500/15 text-emerald-800 hover:bg-emerald-500/25 dark:text-emerald-200');
        case 'scheduled':
            return cn(priorityBorder, 'bg-blue-500/15 text-blue-800 hover:bg-blue-500/25 dark:text-blue-200');
        default:
            return cn(priorityBorder, 'bg-muted text-muted-foreground');
    }
}

export default function ProductionSchedulesPage({
    schedules,
    unscheduledOrders,
    capacityOverview,
    canEditCapacity = false,
}: Props) {
    const { flash, auth } = usePage().props as any;
    const isAdmin = Boolean(canEditCapacity || auth?.user?.role === 'admin');
    const todayYmd = useMemo(() => toYmd(new Date()), []);
    const dateFilterInputRef = useRef<HTMLInputElement | null>(null);

    // Admin inline editor for Daily Plant Capacity
    const [editingCapacity, setEditingCapacity] = useState(false);
    const capacityForm = useForm({
        daily_capacity_units: capacityOverview.daily_capacity_units || 500,
    });

    const submitDailyCapacity = (e: React.FormEvent) => {
        e.preventDefault();
        capacityForm.patch('/production-schedules/daily-capacity', {
            preserveScroll: true,
            onSuccess: () => setEditingCapacity(false),
        });
    };

    // Calendar navigation & selection
    const [calendarCursor, setCalendarCursor] = useState<Date>(() => {
        const now = new Date();
        return new Date(now.getFullYear(), now.getMonth(), 1);
    });
    const [selectedDate, setSelectedDate] = useState<string | null>(null);
    const [dayDetailDate, setDayDetailDate] = useState<string | null>(null);
    const [dragOverDate, setDragOverDate] = useState<string | null>(null);

    const yearOptions = useMemo(() => {
        const base = new Date().getFullYear();
        const years: number[] = [];
        for (let y = base - 2; y <= base + 4; y++) years.push(y);
        return years;
    }, []);

    // Bottom table filters (default to Finished Batches as requested, with toggle for All)
    const [search, setSearch] = useState('');
    const [statusFilter, setStatusFilter] = useState('completed');

    // Modals: create new schedule vs. edit existing schedule
    const [schedulingOrder, setSchedulingOrder] = useState<UnscheduledOrder | null>(null);
    const [editingSchedule, setEditingSchedule] = useState<ScheduleItem | null>(null);

    const scheduleForm = useForm({
        production_start_date: '',
        target_end_date: '',
        planned_quantity: 100,
        daily_capacity_units: capacityOverview.daily_capacity_units || 500,
        priority: 'normal' as 'normal' | 'high' | 'rush',
        production_notes: '',
    });

    const editForm = useForm({
        production_start_date: '',
        target_end_date: '',
        planned_quantity: 100,
        daily_capacity_units: capacityOverview.daily_capacity_units || 500,
        priority: 'normal' as 'normal' | 'high' | 'rush',
        production_status: 'scheduled' as ScheduleItem['production_status'],
        production_notes: '',
    });

    const openScheduleModal = (order: UnscheduledOrder, droppedStartDate?: string) => {
        const startDate = droppedStartDate || order.planning.recommended_start_date;
        const durationDays = Math.max(1, order.planning.production_days || 1);
        const endDate = droppedStartDate
            ? addDaysYmd(droppedStartDate, durationDays)
            : order.planning.estimated_completion_date;

        setSchedulingOrder(order);
        scheduleForm.setData({
            production_start_date: startDate,
            target_end_date: endDate,
            planned_quantity: order.planning.ordered_quantity,
            daily_capacity_units: order.planning.daily_capacity_units,
            priority: order.priority || 'normal',
            production_notes: order.planning.inventory_ready
                ? ''
                : `Restock buffer (${order.planning.restock_delay_days}d) included for material shortages.`,
        });
    };

    const openEditModal = (sched: ScheduleItem, newStartDate?: string) => {
        const span = diffDaysYmd(sched.production_start_date, sched.target_end_date);
        const startDate = newStartDate || sched.production_start_date;
        const endDate = newStartDate ? addDaysYmd(newStartDate, span) : sched.target_end_date;

        setEditingSchedule(sched);
        editForm.setData({
            production_start_date: startDate,
            target_end_date: endDate,
            planned_quantity: sched.planned_quantity,
            daily_capacity_units: sched.daily_capacity_units,
            priority: sched.priority,
            production_status: sched.production_status,
            production_notes: sched.production_notes ?? '',
        });
    };

    const submitSchedule = (e: React.FormEvent) => {
        e.preventDefault();
        if (!schedulingOrder) return;
        scheduleForm.post(route('orders.schedule.store', schedulingOrder.order_id), {
            preserveScroll: true,
            onSuccess: () => {
                setSchedulingOrder(null);
                scheduleForm.reset();
            },
        });
    };

    const submitEdit = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editingSchedule) return;
        editForm.patch(route('production-schedules.update', editingSchedule.schedule_id), {
            preserveScroll: true,
            onSuccess: () => {
                setEditingSchedule(null);
            },
        });
    };

    const updateScheduleStatus = (scheduleId: number, production_status: string) => {
        router.patch(
            route('production-schedules.update', scheduleId),
            { production_status },
            { preserveScroll: true },
        );
    };

    // Build 42-cell (6-week) calendar grid for current month
    const calendarDays = useMemo(() => {
        const year = calendarCursor.getFullYear();
        const month = calendarCursor.getMonth();
        const firstDay = new Date(year, month, 1);
        const startOffset = firstDay.getDay();
        const gridStart = new Date(year, month, 1 - startOffset);

        const cells: Array<{ date: Date; ymd: string; inMonth: boolean }> = [];
        for (let i = 0; i < 42; i++) {
            const d = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + i);
            cells.push({
                date: d,
                ymd: toYmd(d),
                inMonth: d.getMonth() === month,
            });
        }
        return cells;
    }, [calendarCursor]);

    // Map each calendar date -> active schedules & daily unit load
    const schedulesByDate = useMemo(() => {
        const map: Record<string, { items: ScheduleItem[]; dailyUnits: number }> = {};
        const visibleSchedules = schedules.filter((s) => s.production_status !== 'cancelled');

        for (const cell of calendarDays) {
            const active = visibleSchedules.filter(
                (s) => s.production_start_date <= cell.ymd && cell.ymd <= s.target_end_date,
            );
            const dailyUnits = active.reduce((sum, s) => {
                if (s.production_status === 'completed') return sum;
                const spanDays = Math.max(1, diffDaysYmd(s.production_start_date, s.target_end_date) + 1);
                return sum + Math.ceil(s.planned_quantity / spanDays);
            }, 0);
            map[cell.ymd] = { items: active, dailyUnits };
        }
        return map;
    }, [calendarDays, schedules]);

    // Drag-and-drop handlers for calendar cells
    const handleDropOnDate = (e: React.DragEvent, targetYmd: string) => {
        e.preventDefault();
        setDragOverDate(null);

        const raw = e.dataTransfer.getData('application/json');
        if (!raw) return;

        try {
            const payload = JSON.parse(raw) as { kind: 'order' | 'schedule'; id: number };
            if (payload.kind === 'order') {
                const order = unscheduledOrders.find((o) => o.order_id === payload.id);
                if (order) openScheduleModal(order, targetYmd);
            } else if (payload.kind === 'schedule') {
                const sched = schedules.find((s) => s.schedule_id === payload.id);
                if (sched) openEditModal(sched, targetYmd);
            }
        } catch {
            // ignore invalid drag payload
        }
    };

    const filteredSchedules = useMemo(() => {
        const term = search.trim().toLowerCase();
        return schedules.filter((s) => {
            if (selectedDate) {
                if (!(s.production_start_date <= selectedDate && selectedDate <= s.target_end_date)) {
                    return false;
                }
            }
            if (statusFilter !== 'all' && s.production_status !== statusFilter) return false;
            if (!term) return true;
            return (
                String(s.order_id).includes(term) ||
                (s.batch_code?.toLowerCase().includes(term) ?? false) ||
                (s.order?.client?.business_name?.toLowerCase().includes(term) ?? false)
            );
        });
    }, [schedules, search, statusFilter, selectedDate]);

    const monthLabel = calendarCursor.toLocaleDateString('en-PH', { month: 'long', year: 'numeric' });
    const plantDailyCap = capacityOverview.daily_capacity_units || 500;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Production Schedules" />
            <div className="min-h-[calc(100vh-4rem)] bg-background p-4 sm:p-6 lg:p-8">
                <div className="mx-auto max-w-[1600px] space-y-6">
                    {/* Header */}
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <div className="border-l-2 border-amber-500 pl-3.5">
                            <p className="text-[11px] font-semibold uppercase tracking-[0.18em] text-muted-foreground">
                                Order Management &amp; Capacity Planning
                            </p>
                            <h1 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                                PRODUCTION SCHEDULES
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Drag awaiting orders onto any date to schedule, click any batch to edit, or select a date to inspect its queue.
                            </p>
                        </div>
                        <Button asChild variant="outline" className="h-9 text-xs font-semibold">
                            <Link href="/orders">Back to Orders</Link>
                        </Button>
                    </div>

                    {flash?.success && (
                        <div className="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-800 dark:text-emerald-200">
                            {flash.success}
                        </div>
                    )}

                    {/* Capacity Overview KPIs */}
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        {/* Daily Plant Capacity (Admin-Editable) */}
                        <div className="rounded-xl border border-border/70 bg-card p-4 shadow-sm">
                            <div className="flex items-center justify-between gap-2">
                                <p className="text-xs font-semibold text-foreground">Daily Plant Capacity</p>
                                <div className="flex items-center gap-1.5">
                                    {isAdmin && !editingCapacity && (
                                        <button
                                            type="button"
                                            onClick={() => {
                                                capacityForm.setData('daily_capacity_units', plantDailyCap);
                                                setEditingCapacity(true);
                                            }}
                                            className="inline-flex items-center gap-1 rounded-md border border-border/70 bg-muted/40 px-2 py-0.5 text-[10px] font-semibold text-foreground transition-colors hover:border-blue-500/60 hover:text-blue-600 dark:hover:text-blue-400"
                                            title="Edit Daily Plant Capacity (Admin)"
                                        >
                                            <Pencil className="size-2.5" /> Edit
                                        </button>
                                    )}
                                    <Gauge className="size-4 text-muted-foreground/70" />
                                </div>
                            </div>

                            {editingCapacity && isAdmin ? (
                                <form onSubmit={submitDailyCapacity} className="mt-2 space-y-2">
                                    <div className="flex items-center gap-1.5">
                                        <Input
                                            type="number"
                                            min={10}
                                            max={100000}
                                            required
                                            value={capacityForm.data.daily_capacity_units}
                                            onChange={(e) =>
                                                capacityForm.setData('daily_capacity_units', Number(e.target.value))
                                            }
                                            className="h-8 text-sm font-bold"
                                            aria-label="Daily plant capacity units"
                                        />
                                        <span className="text-[11px] font-medium text-muted-foreground shrink-0">u/day</span>
                                    </div>
                                    {capacityForm.errors.daily_capacity_units && (
                                        <p className="text-[10px] text-rose-500">
                                            {capacityForm.errors.daily_capacity_units}
                                        </p>
                                    )}
                                    <div className="flex items-center gap-1.5">
                                        <Button
                                            type="submit"
                                            size="sm"
                                            disabled={capacityForm.processing}
                                            className="h-7 flex-1 bg-blue-600 px-2.5 text-[11px] font-semibold text-white hover:bg-blue-700"
                                        >
                                            {capacityForm.processing ? 'Saving...' : 'Save'}
                                        </Button>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            className="h-7 px-2.5 text-[11px]"
                                            onClick={() => setEditingCapacity(false)}
                                        >
                                            Cancel
                                        </Button>
                                    </div>
                                </form>
                            ) : (
                                <>
                                    <p className="mt-1.5 text-xl font-bold tracking-tight text-foreground">
                                        {plantDailyCap.toLocaleString()} u/day
                                    </p>
                                    <p className="mt-0.5 text-[11px] text-muted-foreground">
                                        {capacityOverview.active_schedules} active batches
                                    </p>
                                </>
                            )}
                        </div>

                        {[
                            {
                                label: 'Queued Production Load',
                                value: `${capacityOverview.total_queued_units.toLocaleString()} units`,
                                desc: `Est. ${capacityOverview.backlog_days} day(s) backlog`,
                                icon: Layers,
                            },
                            {
                                label: 'Delayed / Overdue',
                                value: capacityOverview.delayed_schedules,
                                desc: 'Past target completion date',
                                icon: AlertTriangle,
                            },
                            {
                                label: 'High / Rush Priority',
                                value: capacityOverview.priority_schedules,
                                desc: 'Lead-time escalated batches',
                                icon: Flame,
                            },
                        ].map((card) => (
                            <div key={card.label} className="rounded-xl border border-border/70 bg-card p-4 shadow-sm">
                                <div className="flex items-center justify-between">
                                    <p className="text-xs font-semibold text-foreground">{card.label}</p>
                                    <card.icon className="size-4 text-muted-foreground/70" />
                                </div>
                                <p className="mt-1.5 text-xl font-bold tracking-tight text-foreground">{card.value}</p>
                                <p className="mt-0.5 text-[11px] text-muted-foreground">{card.desc}</p>
                            </div>
                        ))}
                    </div>

                    {/* MAIN 2-COLUMN WORKSPACE: BIG CALENDAR (LEFT) + AWAITING SCHEDULES (RIGHT CORNER) */}
                    <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_340px] items-start">
                        {/* BIG INTERACTIVE PRODUCTION CALENDAR */}
                        <section className="relative overflow-hidden rounded-2xl border border-border/70 bg-card p-4 shadow-sm sm:p-5 space-y-4">
                            {/* Calendar Toolbar */}
                            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border/60 pb-4">
                                <div className="flex items-center gap-3">
                                    <div className="flex size-10 items-center justify-center rounded-xl bg-blue-500/10 text-blue-600 dark:text-blue-400">
                                        <Calendar className="size-5" />
                                    </div>
                                    <div>
                                        <h2 className="text-lg font-bold tracking-tight text-foreground">{monthLabel}</h2>
                                        <p className="text-xs text-muted-foreground">
                                            Click any date for full production details · Drag orders onto a date to schedule
                                        </p>
                                    </div>
                                </div>

                                {/* Clean Accessible Month & Year Date Picker Bar */}
                                <div className="flex flex-wrap items-center gap-1.5 rounded-xl border border-border/70 bg-muted/25 p-1">
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="h-8 w-8 p-0 rounded-lg hover:bg-background"
                                        onClick={() =>
                                            setCalendarCursor(
                                                (prev) => new Date(prev.getFullYear(), prev.getMonth() - 1, 1),
                                            )
                                        }
                                        aria-label="Previous month"
                                    >
                                        <ChevronLeft className="size-4" />
                                    </Button>

                                    <select
                                        aria-label="Select month"
                                        value={calendarCursor.getMonth()}
                                        onChange={(e) =>
                                            setCalendarCursor(
                                                (prev) => new Date(prev.getFullYear(), Number(e.target.value), 1),
                                            )
                                        }
                                        className="h-8 rounded-lg border border-transparent bg-background px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:border-border focus:border-primary focus:outline-none cursor-pointer"
                                    >
                                        {MONTH_NAMES.map((m, idx) => (
                                            <option key={m} value={idx}>
                                                {m}
                                            </option>
                                        ))}
                                    </select>

                                    <select
                                        aria-label="Select year"
                                        value={calendarCursor.getFullYear()}
                                        onChange={(e) =>
                                            setCalendarCursor(
                                                (prev) => new Date(Number(e.target.value), prev.getMonth(), 1),
                                            )
                                        }
                                        className="h-8 rounded-lg border border-transparent bg-background px-2.5 text-xs font-semibold text-foreground shadow-2xs transition-colors hover:border-border focus:border-primary focus:outline-none cursor-pointer"
                                    >
                                        {yearOptions.map((y) => (
                                            <option key={y} value={y}>
                                                {y}
                                            </option>
                                        ))}
                                    </select>

                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="h-8 w-8 p-0 rounded-lg hover:bg-background"
                                        onClick={() =>
                                            setCalendarCursor(
                                                (prev) => new Date(prev.getFullYear(), prev.getMonth() + 1, 1),
                                            )
                                        }
                                        aria-label="Next month"
                                    >
                                        <ChevronRight className="size-4" />
                                    </Button>

                                    <div className="mx-0.5 h-5 w-px bg-border/70" />

                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        className="h-8 rounded-lg px-3 text-xs font-semibold text-blue-600 hover:bg-blue-500/10 dark:text-blue-400"
                                        onClick={() => {
                                            const now = new Date();
                                            setCalendarCursor(new Date(now.getFullYear(), now.getMonth(), 1));
                                            setSelectedDate(todayYmd);
                                        }}
                                    >
                                        Today
                                    </Button>
                                </div>
                            </div>

                            {/* Legend Bar */}
                            <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border/60 bg-muted/25 px-3.5 py-2 text-[11px]">
                                <div className="flex flex-wrap items-center gap-3">
                                    <span className="font-bold uppercase tracking-wider text-muted-foreground text-[10px]">
                                        Legend:
                                    </span>
                                    <span className="inline-flex items-center gap-1.5 font-medium text-foreground">
                                        <span className="size-2.5 rounded-full bg-blue-500" /> Scheduled
                                    </span>
                                    <span className="inline-flex items-center gap-1.5 font-medium text-foreground">
                                        <span className="size-2.5 rounded-full bg-purple-500" /> In Progress
                                    </span>
                                    <span className="inline-flex items-center gap-1.5 font-medium text-foreground">
                                        <span className="size-2.5 rounded-full bg-rose-500" /> Delayed / Overdue
                                    </span>
                                    <span className="inline-flex items-center gap-1.5 font-medium text-foreground">
                                        <span className="size-2.5 rounded-full bg-emerald-500" /> Completed
                                    </span>
                                </div>
                                <div className="flex flex-wrap items-center gap-3">
                                    <span className="inline-flex items-center gap-1.5 font-medium text-muted-foreground">
                                        <span className="h-3 w-1 rounded-full bg-rose-500" /> Rush
                                    </span>
                                    <span className="inline-flex items-center gap-1.5 font-medium text-muted-foreground">
                                        <span className="h-3 w-1 rounded-full bg-amber-500" /> High
                                    </span>
                                    <span className="inline-flex items-center gap-1 font-medium text-amber-700 dark:text-amber-300">
                                        <AlertTriangle className="size-3" /> Over Cap ({plantDailyCap}/d)
                                    </span>
                                </div>
                            </div>

                            {/* Weekday Header */}
                            <div className="grid grid-cols-7 gap-1.5 text-center text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                                {WEEKDAYS.map((day) => (
                                    <div key={day} className="py-1">
                                        {day}
                                    </div>
                                ))}
                            </div>

                            {/* 6-Week Calendar Grid */}
                            <div className="grid grid-cols-7 gap-1.5">
                                {calendarDays.map((cell) => {
                                    const dayInfo = schedulesByDate[cell.ymd] ?? { items: [], dailyUnits: 0 };
                                    const isToday = cell.ymd === todayYmd;
                                    const isSelected = cell.ymd === selectedDate;
                                    const isDragOver = cell.ymd === dragOverDate;
                                    const isOverCap = dayInfo.dailyUnits > plantDailyCap;

                                    return (
                                        <div
                                            key={cell.ymd}
                                            onClick={() => {
                                                setSelectedDate(cell.ymd);
                                                setDayDetailDate(cell.ymd);
                                            }}
                                            onDragOver={(e) => {
                                                e.preventDefault();
                                                if (dragOverDate !== cell.ymd) setDragOverDate(cell.ymd);
                                            }}
                                            onDragLeave={() => {
                                                if (dragOverDate === cell.ymd) setDragOverDate(null);
                                            }}
                                            onDrop={(e) => handleDropOnDate(e, cell.ymd)}
                                            className={cn(
                                                'min-h-[104px] rounded-xl border p-2 transition-all cursor-pointer flex flex-col gap-1.5',
                                                cell.inMonth
                                                    ? 'bg-background/90 border-border/50 hover:border-blue-400/70 hover:bg-muted/20'
                                                    : 'bg-muted/15 border-border/30 opacity-45',
                                                isOverCap &&
                                                    cell.inMonth &&
                                                    'bg-amber-500/5 border-amber-500/40',
                                                isSelected &&
                                                    'ring-2 ring-blue-500/80 border-blue-500 bg-blue-500/5',
                                                isDragOver &&
                                                    'ring-2 ring-dashed ring-blue-500 bg-blue-500/15 scale-[1.01]',
                                            )}
                                        >
                                            {/* Date Number & Capacity Pill */}
                                            <div className="flex items-center justify-between gap-1">
                                                <span
                                                    className={cn(
                                                        'inline-flex size-6 items-center justify-center rounded-full text-xs font-semibold',
                                                        isToday
                                                            ? 'bg-blue-600 text-white font-bold shadow-xs'
                                                            : cell.inMonth
                                                              ? 'text-foreground'
                                                              : 'text-muted-foreground',
                                                    )}
                                                >
                                                    {cell.date.getDate()}
                                                </span>
                                                {dayInfo.dailyUnits > 0 && (
                                                    <span
                                                        title={`Estimated daily load: ${dayInfo.dailyUnits.toLocaleString()} / ${plantDailyCap.toLocaleString()} units`}
                                                        className={cn(
                                                            'rounded-md px-1.5 py-0.5 font-mono text-[9.5px] font-bold',
                                                            isOverCap
                                                                ? 'bg-rose-500/15 text-rose-700 dark:text-rose-300'
                                                                : 'bg-muted/70 text-muted-foreground',
                                                        )}
                                                    >
                                                        {dayInfo.dailyUnits.toLocaleString()}u
                                                    </span>
                                                )}
                                            </div>

                                            {/* Clean Scheduled Batch Pills */}
                                            <div className="flex-1 space-y-1 overflow-hidden">
                                                {dayInfo.items.slice(0, 2).map((sched) => {
                                                    const canDrag = !['completed', 'cancelled'].includes(
                                                        sched.production_status,
                                                    );
                                                    return (
                                                        <button
                                                            key={`${cell.ymd}-${sched.schedule_id}`}
                                                            type="button"
                                                            draggable={canDrag}
                                                            onDragStart={(e) => {
                                                                e.stopPropagation();
                                                                e.dataTransfer.setData(
                                                                    'application/json',
                                                                    JSON.stringify({
                                                                        kind: 'schedule',
                                                                        id: sched.schedule_id,
                                                                    }),
                                                                );
                                                                e.dataTransfer.effectAllowed = 'move';
                                                            }}
                                                            onClick={(e) => {
                                                                e.stopPropagation();
                                                                setSelectedDate(cell.ymd);
                                                                setDayDetailDate(cell.ymd);
                                                            }}
                                                            title={`${sched.batch_code ?? `Order #${sched.order_id}`} · ${sched.order?.client?.business_name ?? ''} (${sched.planned_quantity} units)`}
                                                            className={cn(
                                                                'w-full rounded-md px-1.5 py-1 text-left text-[10px] font-semibold truncate transition-colors',
                                                                calendarPillClass(sched),
                                                            )}
                                                        >
                                                            {sched.batch_code ?? `#${sched.order_id}`}
                                                        </button>
                                                    );
                                                })}
                                                {dayInfo.items.length > 2 && (
                                                    <p className="px-1 text-[10px] font-semibold text-blue-600 dark:text-blue-400">
                                                        +{dayInfo.items.length - 2} more
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>

                            {/* INLINE DAY DETAIL OVERLAY (overlaps ONLY the calendar while keeping Awaiting Schedules visible on the right) */}
                            {dayDetailDate && (() => {
                                const dayItems = schedules.filter(
                                    (s) =>
                                        s.production_status !== 'cancelled' &&
                                        s.production_start_date <= dayDetailDate &&
                                        dayDetailDate <= s.target_end_date,
                                );
                                const dayUnits = dayItems.reduce((sum, s) => {
                                    if (s.production_status === 'completed') return sum;
                                    const spanDays = Math.max(1, diffDaysYmd(s.production_start_date, s.target_end_date) + 1);
                                    return sum + Math.ceil(s.planned_quantity / spanDays);
                                }, 0);
                                const capPct = Math.min(100, Math.round((dayUnits / plantDailyCap) * 100));
                                const overCap = dayUnits > plantDailyCap;
                                const isDroppingHere = dragOverDate === dayDetailDate;

                                const shiftDay = (delta: number) => {
                                    const dt = new Date(`${dayDetailDate}T00:00:00`);
                                    dt.setDate(dt.getDate() + delta);
                                    const nextYmd = toYmd(dt);
                                    setDayDetailDate(nextYmd);
                                    setSelectedDate(nextYmd);
                                    setCalendarCursor(new Date(dt.getFullYear(), dt.getMonth(), 1));
                                };

                                return (
                                    <div
                                        onDragOver={(e) => {
                                            e.preventDefault();
                                            if (dragOverDate !== dayDetailDate) setDragOverDate(dayDetailDate);
                                        }}
                                        onDragLeave={() => {
                                            if (dragOverDate === dayDetailDate) setDragOverDate(null);
                                        }}
                                        onDrop={(e) => handleDropOnDate(e, dayDetailDate)}
                                        className={cn(
                                            'absolute inset-0 z-20 flex flex-col bg-card/95 backdrop-blur-md p-4 sm:p-6 transition-all',
                                            isDroppingHere && 'ring-2 ring-inset ring-blue-500 bg-blue-500/10',
                                        )}
                                    >
                                        {/* Overlay Header */}
                                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border/70 pb-3.5">
                                            <div className="flex items-center gap-2.5">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-8 gap-1 rounded-lg px-2.5 text-xs font-semibold"
                                                    onClick={() => setDayDetailDate(null)}
                                                >
                                                    <ChevronLeft className="size-4" /> Calendar
                                                </Button>
                                                <div>
                                                    <h3 className="text-base font-bold text-foreground">
                                                        {formatReadableDate(dayDetailDate)}
                                                    </h3>
                                                    <p className="text-[11px] text-muted-foreground">
                                                        {dayItems.length} production {dayItems.length === 1 ? 'batch' : 'batches'} · Drop an awaiting order here to schedule on this date
                                                    </p>
                                                </div>
                                            </div>

                                            <div className="flex items-center gap-1.5">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-8 w-8 p-0 rounded-lg"
                                                    onClick={() => shiftDay(-1)}
                                                    aria-label="Previous day"
                                                >
                                                    <ChevronLeft className="size-4" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-8 w-8 p-0 rounded-lg"
                                                    onClick={() => shiftDay(1)}
                                                    aria-label="Next day"
                                                >
                                                    <ChevronRight className="size-4" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    className="h-8 w-8 p-0 rounded-lg"
                                                    onClick={() => setDayDetailDate(null)}
                                                    aria-label="Close day detail"
                                                >
                                                    <X className="size-4" />
                                                </Button>
                                            </div>
                                        </div>

                                        {/* Daily Capacity Bar */}
                                        <div className="mt-3.5 rounded-xl border border-border/70 bg-muted/25 p-3 space-y-1.5">
                                            <div className="flex items-center justify-between text-xs">
                                                <span className="font-semibold text-foreground">Daily Capacity Utilization</span>
                                                <span
                                                    className={cn(
                                                        'font-mono font-bold',
                                                        overCap ? 'text-rose-600 dark:text-rose-400' : 'text-foreground',
                                                    )}
                                                >
                                                    {dayUnits.toLocaleString()} / {plantDailyCap.toLocaleString()} units ({Math.round((dayUnits / plantDailyCap) * 100)}%)
                                                </span>
                                            </div>
                                            <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                                                <div
                                                    className={cn(
                                                        'h-full rounded-full transition-all',
                                                        overCap ? 'bg-rose-500' : capPct >= 80 ? 'bg-amber-500' : 'bg-blue-500',
                                                    )}
                                                    style={{ width: `${capPct}%` }}
                                                />
                                            </div>
                                        </div>

                                        {/* Scrollable Batch Cards */}
                                        <div className="mt-3.5 flex-1 space-y-3 overflow-y-auto pr-1">
                                            {dayItems.length === 0 ? (
                                                <div className="flex h-full min-h-[220px] flex-col items-center justify-center rounded-xl border border-dashed border-border p-6 text-center text-muted-foreground">
                                                    <Clock className="mb-2 size-8 opacity-45" />
                                                    <p className="text-sm font-semibold text-foreground">No productions scheduled on this day</p>
                                                    <p className="mt-1 text-xs">
                                                        Drag any card from Awaiting Schedules on the right and drop it right here.
                                                    </p>
                                                </div>
                                            ) : (
                                                dayItems.map((sched) => (
                                                    <div
                                                        key={sched.schedule_id}
                                                        className="rounded-xl border border-border/70 bg-background p-4 shadow-2xs space-y-3"
                                                    >
                                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                                            <div>
                                                                <div className="flex flex-wrap items-center gap-2">
                                                                    <span className="font-mono text-xs font-bold text-primary">
                                                                        {sched.batch_code ?? `SCHED-${sched.schedule_id}`}
                                                                    </span>
                                                                    <span className="text-xs text-muted-foreground">
                                                                        Order #{sched.order_id}
                                                                    </span>
                                                                    <span
                                                                        className={cn(
                                                                            'inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold uppercase',
                                                                            priorityBadge(sched.priority),
                                                                        )}
                                                                    >
                                                                        {sched.priority}
                                                                    </span>
                                                                    <span
                                                                        className={cn(
                                                                            'inline-flex rounded-full px-2 py-0.5 text-[10px] font-bold capitalize',
                                                                            scheduleStatusBadge(sched.production_status, sched.is_overdue),
                                                                        )}
                                                                    >
                                                                        {sched.production_status.replace('_', ' ')}
                                                                    </span>
                                                                </div>
                                                                <p className="mt-1 text-sm font-bold text-foreground">
                                                                    {sched.order?.client?.business_name ?? 'Client'}
                                                                </p>
                                                            </div>

                                                            {!['completed', 'cancelled'].includes(sched.production_status) && (
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="outline"
                                                                    className="h-7 gap-1 px-2.5 text-xs font-semibold"
                                                                    onClick={() => openEditModal(sched)}
                                                                >
                                                                    <Pencil className="size-3" /> Edit
                                                                </Button>
                                                            )}
                                                        </div>

                                                        <div className="grid grid-cols-2 gap-2.5 rounded-lg bg-muted/25 p-2.5 text-xs sm:grid-cols-3">
                                                            <div>
                                                                <p className="text-[10px] font-bold uppercase text-muted-foreground">Window</p>
                                                                <p className="mt-0.5 font-mono font-semibold text-foreground">
                                                                    {sched.production_start_date} → {sched.target_end_date}
                                                                </p>
                                                            </div>
                                                            <div>
                                                                <p className="text-[10px] font-bold uppercase text-muted-foreground">Planned Qty</p>
                                                                <p className="mt-0.5 font-mono font-semibold text-foreground">
                                                                    {sched.planned_quantity.toLocaleString()} units ({sched.daily_capacity_units}/d)
                                                                </p>
                                                            </div>
                                                            <div>
                                                                <p className="text-[10px] font-bold uppercase text-muted-foreground">Actual Dates</p>
                                                                <p className="mt-0.5 font-mono font-semibold text-foreground">
                                                                    {sched.actual_start_date
                                                                        ? `${sched.actual_start_date} → ${sched.actual_end_date ?? 'Running'}`
                                                                        : 'Not started'}
                                                                </p>
                                                            </div>
                                                        </div>

                                                        {sched.production_notes && (
                                                            <p className="text-xs text-muted-foreground">
                                                                <span className="font-semibold text-foreground">Notes: </span>
                                                                {sched.production_notes}
                                                            </p>
                                                        )}

                                                        {!['completed', 'cancelled'].includes(sched.production_status) && (
                                                            <div className="flex flex-wrap items-center gap-2 pt-0.5">
                                                                {sched.production_status === 'scheduled' && (
                                                                    <>
                                                                        <Button
                                                                            type="button"
                                                                            size="sm"
                                                                            className="h-7 bg-blue-600 px-3 text-xs font-bold text-white hover:bg-blue-700"
                                                                            onClick={() => updateScheduleStatus(sched.schedule_id, 'in_progress')}
                                                                        >
                                                                            Start Production
                                                                        </Button>
                                                                        <Button
                                                                            type="button"
                                                                            size="sm"
                                                                            variant="outline"
                                                                            className="h-7 border-amber-500/40 px-2.5 text-xs font-semibold text-amber-700 hover:bg-amber-500/10 dark:text-amber-300"
                                                                            onClick={() => updateScheduleStatus(sched.schedule_id, 'delayed')}
                                                                        >
                                                                            Mark Delayed
                                                                        </Button>
                                                                    </>
                                                                )}
                                                                {sched.production_status === 'in_progress' && (
                                                                    <>
                                                                        <Button
                                                                            type="button"
                                                                            size="sm"
                                                                            className="h-7 bg-emerald-600 px-3 text-xs font-bold text-white hover:bg-emerald-700"
                                                                            onClick={() => updateScheduleStatus(sched.schedule_id, 'completed')}
                                                                        >
                                                                            Complete Batch
                                                                        </Button>
                                                                        <Button
                                                                            type="button"
                                                                            size="sm"
                                                                            variant="outline"
                                                                            className="h-7 border-amber-500/40 px-2.5 text-xs font-semibold text-amber-700 hover:bg-amber-500/10 dark:text-amber-300"
                                                                            onClick={() => updateScheduleStatus(sched.schedule_id, 'delayed')}
                                                                        >
                                                                            Mark Delayed
                                                                        </Button>
                                                                    </>
                                                                )}
                                                                {sched.production_status === 'delayed' && (
                                                                    <>
                                                                        <Button
                                                                            type="button"
                                                                            size="sm"
                                                                            className="h-7 bg-blue-600 px-3 text-xs font-bold text-white hover:bg-blue-700"
                                                                            onClick={() => updateScheduleStatus(sched.schedule_id, 'in_progress')}
                                                                        >
                                                                            Resume Production
                                                                        </Button>
                                                                        <Button
                                                                            type="button"
                                                                            size="sm"
                                                                            className="h-7 bg-emerald-600 px-3 text-xs font-bold text-white hover:bg-emerald-700"
                                                                            onClick={() => updateScheduleStatus(sched.schedule_id, 'completed')}
                                                                        >
                                                                            Complete Batch
                                                                        </Button>
                                                                    </>
                                                                )}
                                                            </div>
                                                        )}
                                                    </div>
                                                ))
                                            )}
                                        </div>
                                    </div>
                                );
                            })()}
                        </section>

                        {/* RIGHT CORNER: DRAGGABLE AWAITING SCHEDULES QUEUE */}
                        <aside className="rounded-2xl border border-amber-500/30 bg-card p-4 shadow-sm sm:p-5 space-y-3 xl:sticky xl:top-6">
                            <div className="flex items-center justify-between border-b border-border/70 pb-3">
                                <div className="flex items-center gap-2">
                                    <CalendarClock className="size-4 text-amber-600" />
                                    <div>
                                        <h2 className="text-sm font-bold text-foreground">
                                            Awaiting Schedules ({unscheduledOrders.length})
                                        </h2>
                                        <p className="text-[11px] text-muted-foreground">
                                            Drag any card onto a calendar date
                                        </p>
                                    </div>
                                </div>
                            </div>

                            {unscheduledOrders.length === 0 ? (
                                <div className="flex flex-col items-center justify-center rounded-xl border border-dashed border-border py-10 text-center text-muted-foreground">
                                    <CheckCircle2 className="size-7 text-emerald-500/80 mb-2" />
                                    <p className="text-xs font-semibold text-foreground">All caught up!</p>
                                    <p className="mt-0.5 text-[11px] text-muted-foreground">
                                        Every approved order has been scheduled.
                                    </p>
                                </div>
                            ) : (
                                <div className="max-h-[600px] space-y-2.5 overflow-y-auto pr-0.5">
                                    {unscheduledOrders.map((order) => (
                                        <div
                                            key={order.order_id}
                                            draggable
                                            onDragStart={(e) => {
                                                e.dataTransfer.setData(
                                                    'application/json',
                                                    JSON.stringify({ kind: 'order', id: order.order_id }),
                                                );
                                                e.dataTransfer.effectAllowed = 'copyMove';
                                            }}
                                            className="group rounded-xl border border-border/80 bg-muted/20 p-3 shadow-xs transition-all hover:border-blue-500/60 hover:bg-muted/40 cursor-grab active:cursor-grabbing space-y-2"
                                        >
                                            <div className="flex items-start justify-between gap-2">
                                                <div className="flex items-start gap-2 min-w-0">
                                                    <GripVertical className="mt-0.5 size-4 shrink-0 text-muted-foreground/60 group-hover:text-blue-500" />
                                                    <div className="min-w-0">
                                                        <p className="text-xs font-bold text-foreground truncate">
                                                            Order #{order.order_id} · {order.client?.business_name ?? 'Client'}
                                                        </p>
                                                        <p className="text-[11px] text-muted-foreground">
                                                            {order.planning.ordered_quantity.toLocaleString()} units ·{' '}
                                                            {order.planning.production_days}d run
                                                        </p>
                                                    </div>
                                                </div>
                                                <span
                                                    className={cn(
                                                        'shrink-0 rounded-full px-2 py-0.5 text-[10px] font-bold uppercase',
                                                        priorityBadge(order.priority),
                                                    )}
                                                >
                                                    {order.priority}
                                                </span>
                                            </div>

                                            <div className="flex flex-wrap items-center justify-between gap-1.5 text-[11px]">
                                                <span
                                                    className={cn(
                                                        'inline-flex items-center gap-1 rounded-full px-2 py-0.5 font-semibold',
                                                        order.planning.inventory_ready
                                                            ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                                            : 'bg-rose-500/15 text-rose-700 dark:text-rose-300',
                                                    )}
                                                >
                                                    {order.planning.inventory_ready ? (
                                                        <>
                                                            <PackageCheck className="size-3" /> Stock OK
                                                        </>
                                                    ) : (
                                                        <>
                                                            <AlertTriangle className="size-3" />{' '}
                                                            {order.planning.shortages.length} Shortage(s)
                                                        </>
                                                    )}
                                                </span>
                                                <span className="font-mono text-[10px] text-muted-foreground">
                                                    Rec: {order.planning.recommended_start_date}
                                                </span>
                                            </div>

                                            <Button
                                                type="button"
                                                size="sm"
                                                className="h-7 w-full bg-blue-600 text-[11px] font-semibold text-white hover:bg-blue-700"
                                                onClick={() => openScheduleModal(order)}
                                            >
                                                <Plus className="mr-1 size-3.5" /> Schedule Order
                                            </Button>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </aside>
                    </div>

                    {/* BOTTOM CONTAINER: FINISHED BATCHES & BATCH SCHEDULES */}
                    <section className="rounded-2xl border border-border/70 bg-card p-5 shadow-sm sm:p-6 space-y-4">
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-border/70 pb-3.5">
                            <div className="flex flex-wrap items-center gap-2.5">
                                <div className="inline-flex rounded-xl border border-border/70 bg-muted/25 p-1 text-xs font-semibold">
                                    <button
                                        type="button"
                                        onClick={() => setStatusFilter('completed')}
                                        className={cn(
                                            'rounded-lg px-3 py-1.5 transition-colors',
                                            statusFilter === 'completed'
                                                ? 'bg-emerald-600 text-white shadow-2xs'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        Finished Batches ({schedules.filter((s) => s.production_status === 'completed').length})
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setStatusFilter('all')}
                                        className={cn(
                                            'rounded-lg px-3 py-1.5 transition-colors',
                                            statusFilter !== 'completed'
                                                ? 'bg-background text-foreground shadow-2xs'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        All Batches ({schedules.length})
                                    </button>
                                </div>
                                {/* Interactive Date Picker Pill */}
                                <div
                                    className={cn(
                                        'relative inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold transition-colors',
                                        selectedDate
                                            ? 'border-blue-500/40 bg-blue-500/15 text-blue-700 dark:text-blue-300'
                                            : 'border-border/70 bg-muted/25 text-muted-foreground hover:border-blue-500/40 hover:text-foreground',
                                    )}
                                >
                                    <button
                                        type="button"
                                        onClick={() => {
                                            const el = dateFilterInputRef.current;
                                            if (!el) return;
                                            if (typeof el.showPicker === 'function') {
                                                el.showPicker();
                                            } else {
                                                el.focus();
                                                el.click();
                                            }
                                        }}
                                        className="inline-flex items-center gap-1.5 cursor-pointer"
                                        title="Pick a date to filter batches"
                                    >
                                        <Calendar className="size-3.5 shrink-0" />
                                        <span>{selectedDate ? formatReadableDate(selectedDate) : 'Pick a date'}</span>
                                    </button>
                                    <input
                                        ref={dateFilterInputRef}
                                        type="date"
                                        aria-label="Filter batches by date"
                                        value={selectedDate ?? ''}
                                        onChange={(e) => {
                                            const val = e.target.value;
                                            if (!val) {
                                                setSelectedDate(null);
                                                return;
                                            }
                                            setSelectedDate(val);
                                            const dt = new Date(`${val}T00:00:00`);
                                            if (!Number.isNaN(dt.getTime())) {
                                                setCalendarCursor(new Date(dt.getFullYear(), dt.getMonth(), 1));
                                            }
                                        }}
                                        className="pointer-events-none absolute inset-0 h-full w-full opacity-0"
                                        tabIndex={-1}
                                    />
                                    {selectedDate && (
                                        <button
                                            type="button"
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                setSelectedDate(null);
                                            }}
                                            className="ml-0.5 rounded-full p-0.5 hover:bg-blue-500/20"
                                            aria-label="Clear selected date"
                                        >
                                            <X className="size-3" />
                                        </button>
                                    )}
                                </div>
                            </div>
                            <div className="flex flex-wrap items-center gap-2">
                                <div className="relative">
                                    <Search className="pointer-events-none absolute left-3 top-1/2 size-3.5 -translate-y-1/2 text-muted-foreground" />
                                    <input
                                        type="text"
                                        placeholder="Search batch, order #, client..."
                                        value={search}
                                        onChange={(e) => setSearch(e.target.value)}
                                        className="h-9 w-56 rounded-lg border border-input/80 bg-background pl-8 pr-3 text-xs text-foreground placeholder:text-muted-foreground focus:outline-none focus:ring-1 focus:ring-primary"
                                    />
                                </div>
                                <select
                                    value={statusFilter}
                                    onChange={(e) => setStatusFilter(e.target.value)}
                                    className="h-9 rounded-lg border border-input/80 bg-background px-3 text-xs font-semibold text-foreground focus:outline-none focus:ring-1 focus:ring-primary"
                                >
                                    <option value="all">All Statuses</option>
                                    <option value="scheduled">Scheduled</option>
                                    <option value="in_progress">In Progress</option>
                                    <option value="delayed">Delayed</option>
                                    <option value="completed">Completed</option>
                                </select>
                            </div>
                        </div>

                        {filteredSchedules.length === 0 ? (
                            <div className="flex flex-col items-center justify-center py-12 text-center text-muted-foreground">
                                <Clock className="size-8 mb-2 opacity-50" />
                                <p className="text-sm font-medium text-foreground">
                                    {selectedDate
                                        ? `No production batches scheduled on ${formatReadableDate(selectedDate)}`
                                        : 'No production schedules found'}
                                </p>
                                <p className="text-xs mt-1">
                                    {selectedDate
                                        ? 'Drag an awaiting order onto this date in the calendar above, or clear the date filter.'
                                        : 'Drag an awaiting order onto the calendar above to create your first batch schedule.'}
                                </p>
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full border-separate border-spacing-y-2.5 text-left text-sm">
                                    <thead>
                                        <tr className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                                            <th className="px-4 py-1.5">Batch / Order</th>
                                            <th className="px-4 py-1.5">Client</th>
                                            <th className="px-4 py-1.5">Priority (Lead Time)</th>
                                            <th className="px-4 py-1.5">Qty</th>
                                            <th className="px-4 py-1.5">Scheduled Window</th>
                                            <th className="px-4 py-1.5">Actual Dates</th>
                                            <th className="px-4 py-1.5">Status &amp; Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {filteredSchedules.map((sched) => (
                                            <tr key={sched.schedule_id} className="bg-muted/15 shadow-xs">
                                                <td className="rounded-l-xl border-y border-l border-border/70 p-4">
                                                    <p className="font-mono text-xs font-bold text-primary">
                                                        {sched.batch_code ?? `SCHED-${sched.schedule_id}`}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        Order #{sched.order_id}
                                                    </p>
                                                </td>
                                                <td className="border-y border-border/70 p-4">
                                                    <p className="text-sm font-bold text-foreground">
                                                        {sched.order?.client?.business_name ?? '—'}
                                                    </p>
                                                    {sched.production_notes && (
                                                        <p className="mt-0.5 text-[11px] text-muted-foreground line-clamp-1">
                                                            {sched.production_notes}
                                                        </p>
                                                    )}
                                                </td>
                                                <td className="border-y border-border/70 p-4">
                                                    <span
                                                        className={cn(
                                                            'inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase',
                                                            priorityBadge(sched.priority),
                                                        )}
                                                    >
                                                        {sched.priority}
                                                    </span>
                                                    {(() => {
                                                        if (['completed', 'cancelled'].includes(sched.production_status)) return null;
                                                        const today = new Date();
                                                        today.setHours(0, 0, 0, 0);
                                                        const target = new Date(`${sched.target_end_date}T00:00:00`);
                                                        const daysLeft = Math.round((target.getTime() - today.getTime()) / 86400000);
                                                        const label =
                                                            daysLeft < 0
                                                                ? `${Math.abs(daysLeft)}d overdue · Auto-Rush`
                                                                : daysLeft === 0
                                                                  ? 'Due today · Auto-Rush'
                                                                  : daysLeft <= 3
                                                                    ? `${daysLeft}d left · Auto-Rush`
                                                                    : daysLeft <= 7
                                                                      ? `${daysLeft}d left · Auto-High`
                                                                      : `${daysLeft}d left`;
                                                        return (
                                                            <span className="mt-1 block text-[10px] font-medium text-muted-foreground">
                                                                {label}
                                                            </span>
                                                        );
                                                    })()}
                                                </td>
                                                <td className="border-y border-border/70 p-4 font-mono text-xs font-semibold text-foreground">
                                                    {sched.planned_quantity.toLocaleString()} units
                                                    <span className="block text-[10px] text-muted-foreground">
                                                        {sched.daily_capacity_units}/day cap
                                                    </span>
                                                </td>
                                                <td className="border-y border-border/70 p-4 font-mono text-xs text-foreground">
                                                    <span className="inline-flex items-center gap-1">
                                                        <Calendar className="size-3 text-muted-foreground" />
                                                        {sched.production_start_date} → {sched.target_end_date}
                                                    </span>
                                                    {sched.is_overdue && (
                                                        <span className="mt-1 inline-flex items-center gap-1 rounded bg-rose-100 px-1.5 py-0.5 text-[10px] font-bold text-rose-700 dark:bg-rose-950/60 dark:text-rose-300">
                                                            <AlertTriangle className="size-2.5" /> Overdue
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="border-y border-border/70 p-4 font-mono text-xs text-muted-foreground">
                                                    {sched.actual_start_date
                                                        ? `${sched.actual_start_date} → ${sched.actual_end_date ?? 'In progress'}`
                                                        : 'Not started'}
                                                </td>
                                                <td className="rounded-r-xl border-y border-r border-border/70 p-4">
                                                    <div className="flex flex-col items-start gap-2">
                                                        <div className="flex items-center gap-2">
                                                            <span
                                                                className={cn(
                                                                    'inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold capitalize',
                                                                    scheduleStatusBadge(sched.production_status, sched.is_overdue),
                                                                )}
                                                            >
                                                                {sched.production_status.replace('_', ' ')}
                                                            </span>
                                                            {!['completed', 'cancelled'].includes(sched.production_status) && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => openEditModal(sched)}
                                                                    className="inline-flex items-center gap-1 rounded-md border border-border/70 bg-background px-2 py-0.5 text-[11px] font-semibold text-foreground hover:bg-muted"
                                                                >
                                                                    <Pencil className="size-3" /> Edit
                                                                </button>
                                                            )}
                                                        </div>

                                                        {sched.production_status === 'scheduled' && (
                                                            <div className="flex flex-wrap items-center gap-1.5">
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    className="h-7 rounded-md bg-blue-600 px-2.5 text-[11px] font-bold text-white hover:bg-blue-700"
                                                                    onClick={() => updateScheduleStatus(sched.schedule_id, 'in_progress')}
                                                                >
                                                                    Start Production
                                                                </Button>
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="outline"
                                                                    className="h-7 rounded-md border-amber-500/40 px-2 text-[11px] font-semibold text-amber-700 hover:bg-amber-500/10 dark:text-amber-300"
                                                                    onClick={() => updateScheduleStatus(sched.schedule_id, 'delayed')}
                                                                >
                                                                    Delay
                                                                </Button>
                                                            </div>
                                                        )}

                                                        {sched.production_status === 'in_progress' && (
                                                            <div className="flex flex-wrap items-center gap-1.5">
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    className="h-7 rounded-md bg-emerald-600 px-2.5 text-[11px] font-bold text-white hover:bg-emerald-700"
                                                                    onClick={() => updateScheduleStatus(sched.schedule_id, 'completed')}
                                                                >
                                                                    Complete Batch
                                                                </Button>
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    variant="outline"
                                                                    className="h-7 rounded-md border-amber-500/40 px-2 text-[11px] font-semibold text-amber-700 hover:bg-amber-500/10 dark:text-amber-300"
                                                                    onClick={() => updateScheduleStatus(sched.schedule_id, 'delayed')}
                                                                >
                                                                    Mark Delayed
                                                                </Button>
                                                            </div>
                                                        )}

                                                        {sched.production_status === 'delayed' && (
                                                            <div className="flex flex-wrap items-center gap-1.5">
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    className="h-7 rounded-md bg-blue-600 px-2.5 text-[11px] font-bold text-white hover:bg-blue-700"
                                                                    onClick={() => updateScheduleStatus(sched.schedule_id, 'in_progress')}
                                                                >
                                                                    Resume Production
                                                                </Button>
                                                                <Button
                                                                    type="button"
                                                                    size="sm"
                                                                    className="h-7 rounded-md bg-emerald-600 px-2.5 text-[11px] font-bold text-white hover:bg-emerald-700"
                                                                    onClick={() => updateScheduleStatus(sched.schedule_id, 'completed')}
                                                                >
                                                                    Complete Batch
                                                                </Button>
                                                            </div>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </section>
                </div>
            </div>

            {/* CREATE SCHEDULE MODAL (from Drag & Drop or Schedule button) */}
            <Dialog open={Boolean(schedulingOrder)} onOpenChange={(open) => !open && setSchedulingOrder(null)}>
                <DialogContent className="max-w-lg rounded-xl bg-card p-6 text-card-foreground border-border">
                    <DialogHeader>
                        <DialogTitle className="text-lg font-bold text-foreground">
                            Schedule Production — Order #{schedulingOrder?.order_id}
                        </DialogTitle>
                        <DialogDescription className="text-xs text-muted-foreground">
                            Pre-filled with your selected date, MOQ quantity, and factory capacity load. Adjust any field before confirming.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitSchedule} className="space-y-4 py-2">
                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Production Start Date</Label>
                                <Input
                                    type="date"
                                    value={scheduleForm.data.production_start_date}
                                    onChange={(e) => scheduleForm.setData('production_start_date', e.target.value)}
                                    required
                                />
                            </div>
                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Target Completion Date</Label>
                                <Input
                                    type="date"
                                    value={scheduleForm.data.target_end_date}
                                    onChange={(e) => scheduleForm.setData('target_end_date', e.target.value)}
                                    required
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-3 gap-3">
                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Planned Qty</Label>
                                <Input
                                    type="number"
                                    min={1}
                                    value={scheduleForm.data.planned_quantity}
                                    onChange={(e) => scheduleForm.setData('planned_quantity', Number(e.target.value))}
                                    required
                                />
                            </div>
                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Daily Capacity</Label>
                                <Input
                                    type="number"
                                    min={1}
                                    value={scheduleForm.data.daily_capacity_units}
                                    onChange={(e) => scheduleForm.setData('daily_capacity_units', Number(e.target.value))}
                                    required
                                />
                            </div>
                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Priority</Label>
                                <select
                                    value={scheduleForm.data.priority}
                                    onChange={(e) =>
                                        scheduleForm.setData('priority', e.target.value as 'normal' | 'high' | 'rush')
                                    }
                                    className="h-9 w-full rounded-md border border-input bg-background px-2.5 text-xs font-semibold"
                                >
                                    <option value="normal">Normal</option>
                                    <option value="high">High</option>
                                    <option value="rush">Rush</option>
                                </select>
                            </div>
                        </div>

                        <div className="space-y-1">
                            <Label className="text-xs font-semibold">Production Notes</Label>
                            <Input
                                value={scheduleForm.data.production_notes}
                                onChange={(e) => scheduleForm.setData('production_notes', e.target.value)}
                                placeholder="Machine assignment, special packaging instructions, or restock notes..."
                            />
                        </div>

                        <div className="flex justify-end gap-2 pt-2">
                            <Button type="button" variant="outline" onClick={() => setSchedulingOrder(null)}>
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={scheduleForm.processing}
                                className="bg-blue-600 text-white hover:bg-blue-700"
                            >
                                {scheduleForm.processing ? 'Saving…' : 'Confirm Schedule'}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>

            {/* EDIT EXISTING SCHEDULE MODAL (from clicking a batch pill, drag-to-reschedule, or Edit button) */}
            <Dialog open={Boolean(editingSchedule)} onOpenChange={(open) => !open && setEditingSchedule(null)}>
                <DialogContent className="max-w-lg rounded-xl bg-card p-6 text-card-foreground border-border">
                    <DialogHeader>
                        <DialogTitle className="text-lg font-bold text-foreground">
                            Edit Batch — {editingSchedule?.batch_code ?? `Order #${editingSchedule?.order_id}`}
                        </DialogTitle>
                        <DialogDescription className="text-xs text-muted-foreground">
                            {editingSchedule?.order?.client?.business_name ?? 'Client'} · Adjust dates, capacity, priority, or notes.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitEdit} className="space-y-4 py-2">
                        <div className="grid grid-cols-2 gap-3">
                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Production Start Date</Label>
                                <Input
                                    type="date"
                                    value={editForm.data.production_start_date}
                                    onChange={(e) => editForm.setData('production_start_date', e.target.value)}
                                    required
                                />
                            </div>
                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Target Completion Date</Label>
                                <Input
                                    type="date"
                                    value={editForm.data.target_end_date}
                                    onChange={(e) => editForm.setData('target_end_date', e.target.value)}
                                    required
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-3 gap-3">
                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Planned Qty</Label>
                                <Input
                                    type="number"
                                    min={1}
                                    value={editForm.data.planned_quantity}
                                    onChange={(e) => editForm.setData('planned_quantity', Number(e.target.value))}
                                    required
                                />
                            </div>
                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Daily Capacity</Label>
                                <Input
                                    type="number"
                                    min={1}
                                    value={editForm.data.daily_capacity_units}
                                    onChange={(e) => editForm.setData('daily_capacity_units', Number(e.target.value))}
                                    required
                                />
                            </div>
                            <div className="space-y-1">
                                <Label className="text-xs font-semibold">Priority</Label>
                                <select
                                    value={editForm.data.priority}
                                    onChange={(e) =>
                                        editForm.setData('priority', e.target.value as 'normal' | 'high' | 'rush')
                                    }
                                    className="h-9 w-full rounded-md border border-input bg-background px-2.5 text-xs font-semibold"
                                >
                                    <option value="normal">Normal</option>
                                    <option value="high">High</option>
                                    <option value="rush">Rush</option>
                                </select>
                            </div>
                        </div>

                        <div className="space-y-1">
                            <Label className="text-xs font-semibold">Production Notes</Label>
                            <Input
                                value={editForm.data.production_notes}
                                onChange={(e) => editForm.setData('production_notes', e.target.value)}
                                placeholder="Machine assignment, shift notes, or delay reason..."
                            />
                        </div>

                        <div className="flex justify-end gap-2 pt-2">
                            <Button type="button" variant="outline" onClick={() => setEditingSchedule(null)}>
                                Cancel
                            </Button>
                            <Button
                                type="submit"
                                disabled={editForm.processing}
                                className="bg-blue-600 text-white hover:bg-blue-700"
                            >
                                {editForm.processing ? 'Saving…' : 'Save Changes'}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
