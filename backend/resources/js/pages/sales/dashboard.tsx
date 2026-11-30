import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    ArrowUpRight,
    BarChart3,
    CheckCircle2,
    CircleDollarSign,
    CircleHelp,
    FileText,
    Lightbulb,
    PackageMinus,
    Sparkles,
    TrendingDown,
    Trophy,
    Users,
} from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/sales/dashboard' },
];

interface Props {
    stats?: {
        inquiries: number;
        pendingReview: number;
        quotations: number;
        openQuotations?: number;
        businessClients: number;
        wonCount?: number;
        wonValue?: number;
        winRate?: number;
        lostCount?: number;
        lostValue?: number;
        potentialValue?: number;
        newProductRequests?: number;
    };
    lostReasons?: Array<{ reason: string; count: number; percentage?: number }>;
    packageDemand?: Array<{ label: string; count: number }>;
    newProductRequests?: Array<{
        inquiry_id: number;
        product_name: string;
        business_name: string;
        request_count?: number;
        is_high_demand?: boolean;
        status: string;
        created_at: string | null;
    }>;
    recentInquiries?: Array<{ inquiry_id: number; status: string; created_at: string; client: { business_name: string } | null }>;
}

function formatPeso(amount?: number) {
    return `₱${Number(amount ?? 0).toLocaleString('en-PH', { minimumFractionDigits: 0, maximumFractionDigits: 0 })}`;
}

function getStatusConfig(status: string) {
    switch (status) {
        case 'new':
        case 'pending':
            return { label: 'New', pill: 'bg-blue-100 text-blue-900 dark:bg-blue-500/20 dark:text-blue-300' };
        case 'in_review':
        case 'contacted':
            return { label: status.replace('_', ' '), pill: 'bg-sky-100 text-sky-900 dark:bg-sky-500/20 dark:text-sky-300' };
        case 'follow_up':
            return { label: 'Follow-Up', pill: 'bg-orange-100 text-orange-900 dark:bg-orange-500/20 dark:text-orange-300' };
        case 'for_quotation':
            return { label: 'For Quotation', pill: 'bg-purple-100 text-purple-900 dark:bg-purple-500/20 dark:text-purple-300' };
        case 'quotation_sent':
            return { label: 'Quotation Sent', pill: 'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-300' };
        case 'converted':
            return { label: 'Won / Converted', pill: 'bg-emerald-100 text-emerald-900 dark:bg-emerald-500/20 dark:text-emerald-300' };
        case 'lost':
        case 'cancelled':
            return { label: status === 'lost' ? 'Lost' : 'Cancelled', pill: 'bg-rose-100 text-rose-900 dark:bg-rose-500/20 dark:text-rose-300' };
        default:
            return { label: status.replace('_', ' '), pill: 'bg-muted text-foreground' };
    }
}

export default function SalesDashboard({
    stats = {
        inquiries: 0,
        pendingReview: 0,
        quotations: 0,
        openQuotations: 0,
        businessClients: 0,
        wonCount: 0,
        wonValue: 0,
        winRate: 0,
        lostCount: 0,
        lostValue: 0,
        potentialValue: 0,
        newProductRequests: 0,
    },
    lostReasons = [],
    packageDemand = [],
    newProductRequests = [],
    recentInquiries = [],
}: Props) {
    const maxLostReason = Math.max(1, ...lostReasons.map((r) => r.count));

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Sales Agent Dashboard" />

            <div className="bmanny-page">
                {/* Header Banner */}
                <header className="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div className="border-l-4 border-amber-400 pl-3.5">
                        <p className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">Sales Workspace</p>
                        <h1 className="text-2xl font-black uppercase tracking-tight text-foreground sm:text-3xl">DASHBOARD</h1>
                        <p className="text-xs text-muted-foreground sm:text-sm">
                            Lead pipeline, wins &amp; losses value, potential revenue, and new product opportunities
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <Link href="/analytics">
                                <BarChart3 className="mr-1.5 size-4" />
                                Full Analytics
                            </Link>
                        </Button>
                        <Button size="sm" asChild>
                            <Link href="/reports">
                                <FileText className="mr-1.5 size-4" />
                                Reports
                            </Link>
                        </Button>
                    </div>
                </header>

                {/* Primary Sales Performance KPIs (Wins, Losses, Potential & Lost Value) */}
                <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="rounded-xl border border-border/70 bg-card p-5 shadow-sm transition-shadow hover:shadow-md">
                        <div className="flex items-center justify-between">
                            <p className="text-sm font-semibold text-foreground">Incoming Inquiries</p>
                            <Sparkles className="h-5 w-5 text-blue-500" />
                        </div>
                        <p className="mt-2 text-2xl font-bold tracking-tight text-foreground sm:text-3xl">{stats.inquiries}</p>
                        <p className="mt-3 text-xs text-muted-foreground">
                            <span className="font-semibold text-blue-600 dark:text-blue-400">{stats.pendingReview} new</span> awaiting review · {stats.businessClients} clients
                        </p>
                    </div>

                    <div className="rounded-xl border border-emerald-500/30 bg-card p-5 shadow-sm transition-shadow hover:shadow-md">
                        <div className="flex items-center justify-between">
                            <p className="text-sm font-semibold text-foreground">Wins (Converted)</p>
                            <Trophy className="h-5 w-5 text-emerald-500" />
                        </div>
                        <p className="mt-2 text-2xl font-bold tracking-tight text-emerald-600 dark:text-emerald-400 sm:text-3xl">
                            {formatPeso(stats.wonValue)}
                        </p>
                        <p className="mt-3 text-xs text-muted-foreground">
                            <span className="font-semibold text-foreground">{stats.wonCount ?? 0} won</span> · {stats.winRate ?? 0}% win rate
                        </p>
                    </div>

                    <div className="rounded-xl border border-amber-500/30 bg-card p-5 shadow-sm transition-shadow hover:shadow-md">
                        <div className="flex items-center justify-between">
                            <p className="text-sm font-semibold text-foreground">Potential to Close</p>
                            <CircleDollarSign className="h-5 w-5 text-amber-500" />
                        </div>
                        <p className="mt-2 text-2xl font-bold tracking-tight text-amber-600 dark:text-amber-400 sm:text-3xl">
                            {formatPeso(stats.potentialValue)}
                        </p>
                        <p className="mt-3 text-xs text-muted-foreground">
                            <span className="font-semibold text-foreground">{stats.openQuotations ?? 0} open quotes</span> ({stats.quotations} total sent)
                        </p>
                    </div>

                    <div className="rounded-xl border border-rose-500/30 bg-card p-5 shadow-sm transition-shadow hover:shadow-md">
                        <div className="flex items-center justify-between">
                            <p className="text-sm font-semibold text-foreground">Lost / Cancelled</p>
                            <TrendingDown className="h-5 w-5 text-rose-500" />
                        </div>
                        <p className="mt-2 text-2xl font-bold tracking-tight text-rose-600 dark:text-rose-400 sm:text-3xl">
                            {formatPeso(stats.lostValue)}
                        </p>
                        <p className="mt-3 text-xs text-muted-foreground">
                            <span className="font-semibold text-foreground">{stats.lostCount ?? 0} lost leads</span> · {stats.newProductRequests ?? 0} unoffered requests
                        </p>
                    </div>
                </div>

                {/* Insights Row: Lost Lead Reasons & New Product Opportunities */}
                <div className="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                    {/* Lost Lead Reasons */}
                    <div className="rounded-xl border border-border/70 bg-card p-5 shadow-sm">
                        <div className="flex items-center justify-between border-b border-border/70 pb-3.5">
                            <div>
                                <h2 className="text-base font-bold text-foreground">Why Leads Are Lost</h2>
                                <p className="text-xs text-muted-foreground">Top recorded cancellation &amp; lost-lead reasons</p>
                            </div>
                            <Link href="/analytics" className="text-xs font-semibold text-primary hover:underline">
                                View breakdown
                            </Link>
                        </div>

                        <div className="mt-4 space-y-3">
                            {lostReasons.length === 0 ? (
                                <div className="rounded-lg border border-dashed border-border/80 p-6 text-center text-xs text-muted-foreground">
                                    <CheckCircle2 className="mx-auto mb-1.5 size-5 text-emerald-500/70" />
                                    No lost-lead reasons recorded yet.
                                </div>
                            ) : (
                                lostReasons.map((item) => (
                                    <div key={item.reason} className="space-y-1">
                                        <div className="flex items-center justify-between text-xs">
                                            <span className="font-medium text-foreground">{item.reason}</span>
                                            <span className="font-mono font-bold text-rose-600 dark:text-rose-400">
                                                {item.count} {item.percentage !== undefined ? `(${item.percentage}%)` : ''}
                                            </span>
                                        </div>
                                        <div className="h-2 w-full overflow-hidden rounded-full bg-muted">
                                            <div
                                                className="h-full rounded-full bg-rose-500"
                                                style={{ width: `${Math.max(8, Math.round((item.count / maxLostReason) * 100))}%` }}
                                            />
                                        </div>
                                    </div>
                                ))
                            )}
                        </div>
                    </div>

                    {/* New Product Opportunities & Most Inquired Packages */}
                    <div className="rounded-xl border border-border/70 bg-card p-5 shadow-sm">
                        <div className="flex items-center justify-between border-b border-border/70 pb-3.5">
                            <div>
                                <h2 className="text-base font-bold text-foreground">Product Demand &amp; New Requests</h2>
                                <p className="text-xs text-muted-foreground">Most inquired packages &amp; unoffered products requested by clients</p>
                            </div>
                            <Lightbulb className="size-4 text-amber-500" />
                        </div>

                        {packageDemand.length > 0 && (
                            <div className="mt-3.5 flex flex-wrap gap-2">
                                {packageDemand.map((pkg) => (
                                    <span
                                        key={pkg.label}
                                        className="inline-flex items-center gap-1.5 rounded-full border border-border/70 bg-muted/40 px-3 py-1 text-xs font-semibold text-foreground"
                                    >
                                        {pkg.label}
                                        <span className="rounded-full bg-primary/15 px-1.5 py-0.5 font-mono text-[10px] font-bold text-primary">
                                            {pkg.count}
                                        </span>
                                    </span>
                                ))}
                            </div>
                        )}

                        <div className="mt-4 space-y-2">
                            <p className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground">
                                Unoffered Product Requests ({stats.newProductRequests ?? 0})
                            </p>
                            {newProductRequests.length === 0 ? (
                                <div className="rounded-lg border border-dashed border-border/80 p-5 text-center text-xs text-muted-foreground">
                                    No unoffered product requests yet. When clients request a product BMANNY doesn&apos;t list, it appears here as a business opportunity.
                                </div>
                            ) : (
                                newProductRequests.slice(0, 4).map((req) => (
                                    <Link
                                        key={`${req.inquiry_id}-${req.product_name}`}
                                        href="/inquiries"
                                        className="flex items-center justify-between rounded-lg border border-border/60 bg-muted/20 px-3 py-2 text-xs transition-colors hover:bg-muted/50"
                                    >
                                        <div>
                                            <p className="font-bold text-foreground">{req.product_name}</p>
                                            <p className="text-[11px] text-muted-foreground">
                                                {req.business_name} · Inquiry #{req.inquiry_id}
                                            </p>
                                        </div>
                                        <span
                                            className={`rounded-full px-2.5 py-0.5 text-[10px] font-bold ${
                                                req.is_high_demand
                                                    ? 'bg-rose-100 text-rose-800 dark:bg-rose-500/20 dark:text-rose-300'
                                                    : 'bg-amber-100 text-amber-900 dark:bg-amber-500/20 dark:text-amber-300'
                                            }`}
                                        >
                                            {req.is_high_demand
                                                ? `High Demand · ${req.request_count ?? 1} requests`
                                                : `Opportunity · ${req.request_count ?? 1} ${(req.request_count ?? 1) === 1 ? 'request' : 'requests'}`}
                                        </span>
                                    </Link>
                                ))
                            )}
                        </div>
                    </div>
                </div>

                {/* Main Content Grid */}
                <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-3">
                    {/* Recent Inquiry Activity */}
                    <div className="rounded-xl border border-border/70 bg-card p-5 shadow-sm lg:col-span-2">
                        <div className="flex items-center justify-between border-b border-border/70 pb-4">
                            <div>
                                <h2 className="text-base font-bold text-foreground sm:text-lg">Recent Inquiry Activity</h2>
                                <p className="text-xs text-muted-foreground">Latest leads and customer inquiries</p>
                            </div>
                            <Button
                                variant="ghost"
                                size="sm"
                                className="h-8 text-xs font-semibold text-primary hover:bg-muted hover:text-primary"
                                asChild
                            >
                                <Link href="/inquiries">
                                    See all
                                    <ArrowRight className="ml-1 h-3.5 w-3.5" />
                                </Link>
                            </Button>
                        </div>

                        <div className="mt-4 space-y-3">
                            {recentInquiries.length === 0 ? (
                                <div className="rounded-xl border border-dashed border-border/80 p-8 text-center text-sm text-muted-foreground">
                                    <Sparkles className="mx-auto mb-2 h-6 w-6 text-muted-foreground/60" />
                                    No recent inquiry activity recorded.
                                </div>
                            ) : (
                                recentInquiries.slice(0, 5).map((inquiry) => {
                                    const statusConfig = getStatusConfig(inquiry.status);
                                    return (
                                        <div
                                            key={inquiry.inquiry_id}
                                            className="group flex flex-col gap-3 rounded-xl border border-border/70 bg-card p-4 shadow-xs transition-shadow hover:shadow-md sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <div className="flex items-center gap-3">
                                                <div className="flex size-9 shrink-0 items-center justify-center text-muted-foreground">
                                                    <Users className="size-5" />
                                                </div>
                                                <div>
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <p className="text-base font-bold text-foreground">
                                                            {inquiry.client?.business_name ?? 'Customer Lead'}
                                                        </p>
                                                        <span className="rounded-md border border-border/80 bg-muted/80 px-2 py-0.5 font-mono text-xs font-bold text-foreground">
                                                            #{inquiry.inquiry_id}
                                                        </span>
                                                    </div>
                                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                                        {new Date(inquiry.created_at).toLocaleString('en-PH', {
                                                            year: 'numeric',
                                                            month: 'short',
                                                            day: 'numeric',
                                                            hour: '2-digit',
                                                            minute: '2-digit',
                                                        })}
                                                    </p>
                                                </div>
                                            </div>
                                            <div className="flex items-center gap-2.5 self-end sm:self-center">
                                                <span
                                                    className={`inline-flex items-center rounded-full px-3 py-1 text-xs font-bold capitalize ${statusConfig.pill}`}
                                                >
                                                    {statusConfig.label}
                                                </span>
                                                <Button
                                                    variant="secondary"
                                                    size="sm"
                                                    className="h-8 rounded-md bg-muted/60 px-3 text-xs font-semibold text-foreground hover:bg-muted"
                                                    asChild
                                                >
                                                    <Link href="/inquiries">View</Link>
                                                </Button>
                                            </div>
                                        </div>
                                    );
                                })
                            )}
                        </div>
                    </div>

                    {/* Quick Access */}
                    <div className="rounded-xl border border-border/70 bg-card p-5 shadow-sm">
                        <h2 className="text-base font-bold text-foreground sm:text-lg">Quick Access</h2>
                        <p className="mt-0.5 text-xs text-muted-foreground">Jump directly to your sales workspaces</p>

                        <div className="mt-4 space-y-2.5">
                            {[
                                {
                                    title: 'Inquiries',
                                    href: '/inquiries',
                                    description: 'Lead intake & follow-ups',
                                    icon: CircleHelp,
                                },
                                {
                                    title: 'Quotations',
                                    href: '/quotations',
                                    description: 'Price estimates & orders',
                                    icon: FileText,
                                },
                                {
                                    title: 'Analytics & Reports',
                                    href: '/analytics',
                                    description: 'Sales performance & PDF reports',
                                    icon: BarChart3,
                                },
                                {
                                    title: 'Inventory',
                                    href: '/products',
                                    description: 'Raw materials & BOMs',
                                    icon: PackageMinus,
                                },
                            ].map((item) => (
                                <Link
                                    key={item.title}
                                    href={item.href}
                                    className="group flex items-center justify-between rounded-xl border border-border/60 bg-muted/20 p-3.5 transition-all hover:border-border hover:bg-muted/50 hover:shadow-xs"
                                >
                                    <div className="flex items-center gap-3">
                                        <div className="flex size-9 items-center justify-center rounded-lg border border-border/70 bg-card text-muted-foreground shadow-xs group-hover:text-primary">
                                            <item.icon className="size-4" />
                                        </div>
                                        <div>
                                            <p className="text-sm font-bold text-foreground transition-colors group-hover:text-primary">
                                                {item.title}
                                            </p>
                                            <p className="text-xs text-muted-foreground">{item.description}</p>
                                        </div>
                                    </div>
                                    <ArrowUpRight className="size-4 text-muted-foreground transition-transform group-hover:translate-x-0.5 group-hover:-translate-y-0.5 group-hover:text-foreground" />
                                </Link>
                            ))}
                        </div>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
