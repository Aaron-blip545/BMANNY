import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { cn } from '@/lib/utils';
import {
    Award,
    Building2,
    Calendar,
    Loader2,
    Mail,
    Package,
    Phone,
    Repeat,
    ShoppingBag,
    Sparkles,
} from 'lucide-react';
import { useEffect, useState } from 'react';

interface ClientHistoryData {
    client: {
        client_id: number;
        business_name: string;
        contact_person: string | null;
        contact_number: string | null;
        email: string | null;
        address: string | null;
        is_flagged_nuisance: boolean;
        member_since: string | null;
    };
    summary: {
        total_spent: number;
        total_paid: number;
        outstanding_balance: number;
        total_orders: number;
        active_orders: number;
        completed_orders: number;
        cancelled_orders: number;
        total_inquiries: number;
        avg_order_value: number;
        last_order_date: string | null;
    };
    most_ordered: Array<{
        name: string;
        order_count: number;
        total_units: number;
        total_spent: number;
        last_ordered_at: string | null;
    }>;
    orders: Array<{
        order_id: number;
        product_summary: string;
        package: string | null;
        quantity: number;
        total_amount: number;
        status: string;
        priority: string;
        payment_status: string;
        batch_code: string | null;
        created_at: string | null;
        estimated_completion_date: string | null;
        completed_at: string | null;
    }>;
    inquiries: Array<{
        inquiry_id: number;
        subject: string;
        status: string;
        inquiry_type: string;
        quoted_amount: number | null;
        created_at: string | null;
    }>;
    packaging_balances: Array<{
        balance_id: number;
        brand_name: string;
        package_slug: string;
        remaining_pouches: number;
        total_pouches: number;
        status: string;
        expires_at: string | null;
    }>;
}

interface ClientHistoryModalProps {
    clientId: number | null;
    onClose: () => void;
}

const peso = (val: number) =>
    new Intl.NumberFormat('en-PH', { style: 'currency', currency: 'PHP', minimumFractionDigits: 2 }).format(val || 0);

function statusPillClass(status: string) {
    switch (status) {
        case 'completed':
        case 'converted':
            return 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300';
        case 'in_production':
        case 'quotation_sent':
            return 'bg-purple-500/15 text-purple-700 dark:text-purple-300';
        case 'ready_for_pickup':
        case 'for_delivery':
        case 'follow_up':
            return 'bg-amber-500/15 text-amber-800 dark:text-amber-300';
        case 'cancelled':
        case 'lost':
            return 'bg-rose-500/15 text-rose-700 dark:text-rose-300';
        default:
            return 'bg-blue-500/15 text-blue-700 dark:text-blue-300';
    }
}

export function ClientHistoryModal({ clientId, onClose }: ClientHistoryModalProps) {
    const [data, setData] = useState<ClientHistoryData | null>(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [tab, setTab] = useState<'orders' | 'inquiries' | 'packaging'>('orders');

    useEffect(() => {
        if (!clientId) {
            setData(null);
            setError(null);
            return;
        }

        let cancelled = false;
        setLoading(true);
        setError(null);
        setTab('orders');

        fetch(`/clients/${clientId}/history`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        })
            .then(async (res) => {
                if (!res.ok) throw new Error('Unable to load business history.');
                return (await res.json()) as ClientHistoryData;
            })
            .then((json) => {
                if (!cancelled) setData(json);
            })
            .catch((err) => {
                if (!cancelled) setError(err instanceof Error ? err.message : 'Failed to load history.');
            })
            .finally(() => {
                if (!cancelled) setLoading(false);
            });

        return () => {
            cancelled = true;
        };
    }, [clientId]);

    const maxProductOrders = data?.most_ordered?.[0]?.order_count || 1;

    return (
        <Dialog open={clientId !== null} onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-w-3xl max-h-[88vh] flex flex-col overflow-hidden p-0">
                <DialogHeader className="border-b border-border/70 px-6 py-4">
                    <div className="flex items-start justify-between gap-3">
                        <div className="flex items-center gap-3 min-w-0">
                            <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-400">
                                <Building2 className="size-5" />
                            </div>
                            <div className="min-w-0">
                                <DialogTitle className="text-lg font-bold truncate">
                                    {data?.client.business_name ?? 'Business History'}
                                </DialogTitle>
                                <DialogDescription className="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs">
                                    {data?.client.contact_person && <span>{data.client.contact_person}</span>}
                                    {data?.client.email && (
                                        <span className="inline-flex items-center gap-1">
                                            <Mail className="size-3" /> {data.client.email}
                                        </span>
                                    )}
                                    {data?.client.contact_number && (
                                        <span className="inline-flex items-center gap-1">
                                            <Phone className="size-3" /> {data.client.contact_number}
                                        </span>
                                    )}
                                    {data?.client.member_since && (
                                        <span className="inline-flex items-center gap-1">
                                            <Calendar className="size-3" /> Since {data.client.member_since}
                                        </span>
                                    )}
                                </DialogDescription>
                            </div>
                        </div>
                    </div>
                </DialogHeader>

                <div className="flex-1 overflow-y-auto px-6 py-4 space-y-5">
                    {loading && (
                        <div className="flex items-center justify-center gap-2 py-14 text-sm text-muted-foreground">
                            <Loader2 className="size-4 animate-spin" /> Loading business history...
                        </div>
                    )}

                    {error && (
                        <div className="rounded-lg border border-rose-500/30 bg-rose-500/10 px-4 py-3 text-xs text-rose-700 dark:text-rose-300">
                            {error}
                        </div>
                    )}

                    {!loading && data && (
                        <>
                            {/* Summary KPIs */}
                            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                <div className="rounded-xl border border-border/60 bg-muted/20 p-3">
                                    <p className="text-[11px] font-semibold text-muted-foreground">Total Spent</p>
                                    <p className="mt-1 text-base font-black text-foreground">
                                        {peso(data.summary.total_spent)}
                                    </p>
                                    <p className="text-[10px] text-muted-foreground">
                                        Avg: {peso(data.summary.avg_order_value)}
                                    </p>
                                </div>
                                <div className="rounded-xl border border-border/60 bg-muted/20 p-3">
                                    <p className="text-[11px] font-semibold text-muted-foreground">Total Orders</p>
                                    <p className="mt-1 text-base font-black text-foreground">
                                        {data.summary.total_orders}
                                    </p>
                                    <p className="text-[10px] text-muted-foreground">
                                        {data.summary.active_orders} active · {data.summary.completed_orders} done
                                    </p>
                                </div>
                                <div className="rounded-xl border border-emerald-500/30 bg-emerald-500/5 p-3">
                                    <p className="text-[11px] font-semibold text-emerald-700 dark:text-emerald-300">
                                        Verified Paid
                                    </p>
                                    <p className="mt-1 text-base font-black text-emerald-700 dark:text-emerald-300">
                                        {peso(data.summary.total_paid)}
                                    </p>
                                    <p className="text-[10px] text-muted-foreground">
                                        Bal: {peso(data.summary.outstanding_balance)}
                                    </p>
                                </div>
                                <div className="rounded-xl border border-border/60 bg-muted/20 p-3">
                                    <p className="text-[11px] font-semibold text-muted-foreground">Inquiries</p>
                                    <p className="mt-1 text-base font-black text-foreground">
                                        {data.summary.total_inquiries}
                                    </p>
                                    <p className="text-[10px] text-muted-foreground">
                                        Last order: {data.summary.last_order_date ?? '—'}
                                    </p>
                                </div>
                            </div>

                            {/* Most Ordered Products */}
                            <div className="rounded-xl border border-border/70 bg-muted/15 p-4 space-y-3">
                                <div className="flex items-center justify-between">
                                    <span className="inline-flex items-center gap-1.5 text-xs font-bold text-foreground">
                                        <Award className="size-4 text-amber-500" />
                                        Most Ordered Products
                                    </span>
                                    {data.most_ordered[0] && (
                                        <span className="inline-flex items-center gap-1 rounded-full bg-amber-500/15 px-2.5 py-0.5 text-[10px] font-bold text-amber-700 dark:text-amber-300">
                                            <Sparkles className="size-3" /> Top Pick: {data.most_ordered[0].name}
                                        </span>
                                    )}
                                </div>

                                {data.most_ordered.length === 0 ? (
                                    <p className="text-xs text-muted-foreground">No completed or active product orders yet.</p>
                                ) : (
                                    <div className="space-y-2.5">
                                        {data.most_ordered.map((item, idx) => {
                                            const widthPct = Math.max(
                                                12,
                                                Math.round((item.order_count / maxProductOrders) * 100),
                                            );
                                            return (
                                                <div key={`${item.name}-${idx}`} className="space-y-1 text-xs">
                                                    <div className="flex items-center justify-between gap-2">
                                                        <div className="flex items-center gap-2 min-w-0">
                                                            <span className="font-mono text-[11px] font-bold text-muted-foreground">
                                                                #{idx + 1}
                                                            </span>
                                                            <span className="font-semibold text-foreground truncate">
                                                                {item.name}
                                                            </span>
                                                        </div>
                                                        <div className="flex items-center gap-2.5 shrink-0 font-mono text-[11px]">
                                                            <span className="font-bold text-blue-600 dark:text-blue-400">
                                                                {item.order_count} {item.order_count === 1 ? 'order' : 'orders'}
                                                            </span>
                                                            <span className="text-muted-foreground">
                                                                {item.total_units.toLocaleString()} units
                                                            </span>
                                                            <span className="font-bold text-foreground">
                                                                {peso(item.total_spent)}
                                                            </span>
                                                        </div>
                                                    </div>
                                                    <div className="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                                                        <div
                                                            className={cn(
                                                                'h-full rounded-full',
                                                                idx === 0 ? 'bg-amber-500' : 'bg-blue-500/80',
                                                            )}
                                                            style={{ width: `${widthPct}%` }}
                                                        />
                                                    </div>
                                                </div>
                                            );
                                        })}
                                    </div>
                                )}
                            </div>

                            {/* Detailed History Tabs */}
                            <div className="space-y-3">
                                <div className="inline-flex rounded-xl border border-border/70 bg-muted/25 p-1 text-xs font-semibold">
                                    <button
                                        type="button"
                                        onClick={() => setTab('orders')}
                                        className={cn(
                                            'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 transition-colors',
                                            tab === 'orders'
                                                ? 'bg-background text-foreground shadow-2xs'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        <ShoppingBag className="size-3.5" />
                                        Order History ({data.orders.length})
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setTab('inquiries')}
                                        className={cn(
                                            'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 transition-colors',
                                            tab === 'inquiries'
                                                ? 'bg-background text-foreground shadow-2xs'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        <Package className="size-3.5" />
                                        Inquiries ({data.inquiries.length})
                                    </button>
                                    {data.packaging_balances.length > 0 && (
                                        <button
                                            type="button"
                                            onClick={() => setTab('packaging')}
                                            className={cn(
                                                'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 transition-colors',
                                                tab === 'packaging'
                                                    ? 'bg-background text-foreground shadow-2xs'
                                                    : 'text-muted-foreground hover:text-foreground',
                                            )}
                                        >
                                            <Repeat className="size-3.5" />
                                            Stored Packaging ({data.packaging_balances.length})
                                        </button>
                                    )}
                                </div>

                                {tab === 'orders' && (
                                    <div className="space-y-2">
                                        {data.orders.length === 0 ? (
                                            <p className="py-6 text-center text-xs text-muted-foreground">No orders found.</p>
                                        ) : (
                                            data.orders.map((ord) => (
                                                <div
                                                    key={ord.order_id}
                                                    className="rounded-xl border border-border/70 bg-card p-3.5 text-xs space-y-2"
                                                >
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <div className="flex flex-wrap items-center gap-2 min-w-0">
                                                            <span className="font-mono font-bold text-blue-600 dark:text-blue-400">
                                                                Order #{ord.order_id}
                                                            </span>
                                                            {ord.batch_code && (
                                                                <span className="rounded bg-muted px-1.5 py-0.5 font-mono text-[10px] font-semibold text-muted-foreground">
                                                                    {ord.batch_code}
                                                                </span>
                                                            )}
                                                            <span
                                                                className={cn(
                                                                    'rounded-full px-2 py-0.5 text-[10px] font-bold uppercase',
                                                                    statusPillClass(ord.status),
                                                                )}
                                                            >
                                                                {ord.status.replace(/_/g, ' ')}
                                                            </span>
                                                            {ord.priority !== 'normal' && (
                                                                <span
                                                                    className={cn(
                                                                        'rounded-full px-2 py-0.5 text-[10px] font-bold uppercase',
                                                                        ord.priority === 'rush'
                                                                            ? 'bg-rose-500/15 text-rose-700 dark:text-rose-300'
                                                                            : 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
                                                                    )}
                                                                >
                                                                    {ord.priority}
                                                                </span>
                                                            )}
                                                        </div>
                                                        <span className="font-mono text-sm font-bold text-foreground">
                                                            {peso(ord.total_amount)}
                                                        </span>
                                                    </div>

                                                    <p className="font-semibold text-foreground">{ord.product_summary}</p>

                                                    <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-[11px] text-muted-foreground">
                                                        <span>
                                                            Qty: <strong className="text-foreground">{ord.quantity.toLocaleString()} units</strong>
                                                        </span>
                                                        {ord.package && (
                                                            <span>
                                                                Package: <strong className="text-foreground">{ord.package}</strong>
                                                            </span>
                                                        )}
                                                        <span>
                                                            Payment: <strong className="text-foreground">{ord.payment_status}</strong>
                                                        </span>
                                                        <span>Ordered: {ord.created_at ?? '—'}</span>
                                                        {ord.completed_at ? (
                                                            <span>Completed: {ord.completed_at}</span>
                                                        ) : ord.estimated_completion_date ? (
                                                            <span>Target: {ord.estimated_completion_date}</span>
                                                        ) : null}
                                                    </div>
                                                </div>
                                            ))
                                        )}
                                    </div>
                                )}

                                {tab === 'inquiries' && (
                                    <div className="space-y-2">
                                        {data.inquiries.length === 0 ? (
                                            <p className="py-6 text-center text-xs text-muted-foreground">No inquiries found.</p>
                                        ) : (
                                            data.inquiries.map((inq) => (
                                                <div
                                                    key={inq.inquiry_id}
                                                    className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-border/70 bg-card px-3.5 py-2.5 text-xs"
                                                >
                                                    <div className="min-w-0">
                                                        <div className="flex items-center gap-2">
                                                            <span className="font-mono font-bold text-muted-foreground">
                                                                #{inq.inquiry_id}
                                                            </span>
                                                            <span className="font-semibold text-foreground truncate">
                                                                {inq.subject}
                                                            </span>
                                                        </div>
                                                        <p className="mt-0.5 text-[11px] text-muted-foreground">
                                                            {inq.inquiry_type.replace(/_/g, ' ')} · {inq.created_at ?? '—'}
                                                        </p>
                                                    </div>
                                                    <div className="flex items-center gap-2 shrink-0">
                                                        {inq.quoted_amount !== null && (
                                                            <span className="font-mono font-bold text-foreground">
                                                                {peso(inq.quoted_amount)}
                                                            </span>
                                                        )}
                                                        <span
                                                            className={cn(
                                                                'rounded-full px-2 py-0.5 text-[10px] font-bold uppercase',
                                                                statusPillClass(inq.status),
                                                            )}
                                                        >
                                                            {inq.status.replace(/_/g, ' ')}
                                                        </span>
                                                    </div>
                                                </div>
                                            ))
                                        )}
                                    </div>
                                )}

                                {tab === 'packaging' && (
                                    <div className="space-y-2">
                                        {data.packaging_balances.map((bal) => (
                                            <div
                                                key={bal.balance_id}
                                                className="flex items-center justify-between gap-3 rounded-xl border border-border/70 bg-card px-3.5 py-2.5 text-xs"
                                            >
                                                <div>
                                                    <p className="font-bold text-foreground">
                                                        {bal.brand_name}{' '}
                                                        <span className="font-normal text-muted-foreground">
                                                            ({bal.package_slug})
                                                        </span>
                                                    </p>
                                                    <p className="text-[11px] text-muted-foreground">
                                                        Status: {bal.status} {bal.expires_at ? `· Expires ${bal.expires_at}` : ''}
                                                    </p>
                                                </div>
                                                <span className="font-mono font-bold text-blue-600 dark:text-blue-400">
                                                    {bal.remaining_pouches.toLocaleString()} / {bal.total_pouches.toLocaleString()} pouches
                                                </span>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </>
                    )}
                </div>
            </DialogContent>
        </Dialog>
    );
}
