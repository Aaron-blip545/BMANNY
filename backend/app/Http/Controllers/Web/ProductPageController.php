<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\InventoryReservation;
use App\Models\Product;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ProductPageController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user('web');
        if (! $user || ! in_array($user->role, ['sales_agent', 'order_manager', 'admin', 'product_controller'])) {
            abort(403, 'Unauthorized to view raw materials inventory.');
        }

        InventoryService::releaseExpiredReservations();

        // Direct Eloquent query — eager load category relation and recipes count
        $products = Product::with('category')
            ->withCount('recipes')
            ->orderBy('name')
            ->get();

        // Attach active 48-hour hold totals & per-quote breakdown in one query
        $holdsByProduct = [];
        if (Schema::hasTable('inventory_reservations')) {
            $activeReservations = InventoryReservation::with(['quotation.inquiry.client'])
                ->where('status', 'active')
                ->whereHas('quotation', function ($q) {
                    $q->where('status', 'sent');
                })
                ->get()
                ->filter(function (InventoryReservation $res) {
                    return $res->expires_at->isFuture() || $res->quotation?->payment_submitted_at !== null;
                });

            foreach ($activeReservations as $res) {
                $pId = (int) $res->product_id;
                $holdsByProduct[$pId][] = [
                    'quotation_id'  => (int) $res->quotation_id,
                    'business_name' => $res->quotation?->inquiry?->client?->business_name ?? "Quotation #{$res->quotation_id}",
                    'quantity'      => round((float) $res->quantity, 4),
                    'expires_at'    => $res->expires_at?->toIso8601String(),
                    'payment_sent'  => $res->quotation?->payment_submitted_at !== null,
                ];
            }
        }

        $products->each(function (Product $product) use ($holdsByProduct) {
            $holds = $holdsByProduct[(int) $product->product_id] ?? [];
            $reserved = round(array_sum(array_column($holds, 'quantity')), 4);
            $onHand = round((float) $product->stock_quantity, 4);
            $product->setAttribute('reserved_quantity', $reserved);
            $product->setAttribute('available_quantity', max(0.0, round($onHand - $reserved, 4)));
            $product->setAttribute('active_holds', $holds);
        });

        $nextSequence = ((int) Product::max('product_id')) + 1;
        $nextSku = sprintf('RM-%04d', $nextSequence);
        while (Product::where('sku', $nextSku)->exists()) {
            $nextSequence++;
            $nextSku = sprintf('RM-%04d', $nextSequence);
        }

        return Inertia::render('products/index', [
            'products' => $products,
            'categories' => Category::whereRaw('LOWER(name) != ?', ['packaging types'])
                ->orderBy('name')
                ->get(['category_id', 'name']),
            'nextSku' => $nextSku,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user('web');
        if (! $user || ! in_array($user->role, ['product_controller', 'admin'])) {
            abort(403, 'Unauthorized to add raw materials.');
        }

        $data = $request->validate([
            'name'              => 'required|string|max:200',
            'batch_lot_number'  => 'nullable|string|max:80',
            'category_id'       => 'nullable|exists:categories,category_id',
            'price'             => 'required|numeric|min:0',
            'stock_quantity'    => 'required|numeric|min:0',
            'reorder_level'     => 'nullable|numeric|min:0',
            'max_stock_level'   => 'nullable|numeric|min:0',
            'unit_of_measure'   => 'nullable|string|max:20',
            'expiration_date'   => 'nullable|date',
            'restock_lead_days' => 'nullable|integer|min:1|max:365',
            'description'       => 'nullable|string',
            'product_image'     => 'nullable|string|max:255',
        ]);

        $data['reorder_level'] = $data['reorder_level'] ?? 0;
        $data['unit_of_measure'] = $data['unit_of_measure'] ?? 'kg';
        $data['restock_lead_days'] = $data['restock_lead_days'] ?? 7;

        DB::transaction(function () use ($data) {
            // SKU is system-generated from the auto-increment product_id.
            $data['sku'] = 'RM-TMP-' . Str::uuid();
            $product = Product::create($data);

            $sequence = (int) $product->product_id;
            $sku = sprintf('RM-%04d', $sequence);
            while (Product::where('sku', $sku)->where('product_id', '!=', $product->product_id)->exists()) {
                $sequence++;
                $sku = sprintf('RM-%04d', $sequence);
            }

            $product->update(['sku' => $sku]);
        });

        return back()->with('success', 'Raw material added to inventory successfully.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $user = $request->user('web');
        if (! $user || ! in_array($user->role, ['product_controller', 'admin'])) {
            abort(403, 'Unauthorized to update raw materials.');
        }

        $product = Product::findOrFail($id);

        $data = $request->validate([
            'name'              => 'required|string|max:200',
            'batch_lot_number'  => 'nullable|string|max:80',
            'category_id'       => 'nullable|exists:categories,category_id',
            'price'             => 'required|numeric|min:0',
            'stock_quantity'    => 'required|numeric|min:0',
            'reorder_level'     => 'nullable|numeric|min:0',
            'max_stock_level'   => 'nullable|numeric|min:0',
            'unit_of_measure'   => 'nullable|string|max:20',
            'expiration_date'   => 'nullable|date',
            'restock_lead_days' => 'nullable|integer|min:1|max:365',
            'description'       => 'nullable|string',
            'product_image'     => 'nullable|string|max:255',
        ]);

        $data['reorder_level'] = $data['reorder_level'] ?? 0;
        $data['unit_of_measure'] = $data['unit_of_measure'] ?? 'kg';
        $data['restock_lead_days'] = $data['restock_lead_days'] ?? 7;

        $product->update($data);

        return back()->with('success', 'Raw material updated successfully.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $user = $request->user('web');
        if (! $user || ! in_array($user->role, ['product_controller', 'admin'])) {
            abort(403, 'Unauthorized to delete raw materials.');
        }

        $product = Product::findOrFail($id);
        $product->delete();

        return back()->with('success', 'Raw material deleted successfully.');
    }
}
