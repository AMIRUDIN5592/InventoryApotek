<?php

namespace App\Http\Controllers;

use App\Models\AnalysisResult;
use App\Models\Medicine;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Services\Audit;
use App\Services\InventoryAnalysis;
use App\Services\InventoryLabels;
use App\Services\ServerDataTable;
use App\Services\StockLedger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Controller pengelolaan Purchase Order (PO): daftar pesanan, pembuatan draft (manual atau dari rekomendasi analisis),
 * detail progres penerimaan baris, serta transisi status (approve, send, cancel).
 */
class PurchaseController extends Controller
{
    /**
     * Menampilkan daftar Purchase Order dengan filter distributor/status dan dukungan DataTables server-side (`dt=1`).
     */
    public function index(Request $request): View|JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', Rule::in(array_keys(InventoryLabels::ORDER))],
            'supplier_id' => 'nullable|integer',
            'q' => 'nullable|string|max:100',
        ]);
        $baseQuery = PurchaseOrder::query();
        $orders = PurchaseOrder::query()->with('supplier')->withCount('lines')
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($data['supplier_id'] ?? null, fn ($query, $supplier) => $query->where('supplier_id', $supplier))
            ->when($data['q'] ?? null, fn ($query, $search) => $query->where('number', 'like', '%'.$search.'%'));

        if ($request->boolean('dt')) {
            return ServerDataTable::respond(
                $request,
                $baseQuery,
                $orders,
                [
                    0 => 'number',
                    1 => fn ($q, $dir) => $q->orderBy(Supplier::select('name')->whereColumn('suppliers.id', 'purchase_orders.supplier_id'), $dir),
                    2 => 'eta',
                    3 => 'lines_count',
                    4 => 'status',
                ],
                fn ($q, string $term) => $q->where(fn ($sub) => $sub->where('number', 'like', '%'.$term.'%')
                    ->orWhereHas('supplier', fn ($sup) => $sup->where('name', 'like', '%'.$term.'%'))),
                function (PurchaseOrder $order): array {
                    $eta = ServerDataTable::esc($order->eta?->format('d/m/Y') ?? '—');
                    if ($order->eta?->isBefore(today()) && in_array($order->status, ['sent', 'partial'], true)) {
                        $eta .= ' <small>'.ServerDataTable::badge('critical', 'Terlambat').'</small>';
                    }

                    return [
                        '<a href="'.e(route('purchase.show', $order)).'"><strong>'.ServerDataTable::esc($order->number).'</strong></a>',
                        ServerDataTable::esc($order->supplier->name),
                        $eta,
                        (string) $order->lines_count,
                        ServerDataTable::badge($order->status),
                    ];
                },
                fn ($q) => $q->latest('id'),
            );
        }

        return view('purchase.index', [
            'orders' => $orders->latest('id')->paginate(15)->withQueryString(),
            'totalCount' => $baseQuery->count(),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Menampilkan formulir pembuatan draft Purchase Order baru (opsional terhubung ke satu hasil rekomendasi analisis).
     */
    public function form(Request $request): View
    {
        $result = $request->filled('result') ? AnalysisResult::with('medicine.unit', 'medicine.conversions', 'medicine.supplier')->findOrFail($request->integer('result')) : null;
        if ($result !== null) {
            Gate::authorize('approve');
        }

        return view('purchase.form', [
            'result' => $result,
            'medicines' => Medicine::where('active', true)->with(['unit', 'suppliers:id', 'conversions'])->orderBy('name')->get(),
            'suppliers' => Supplier::where('active', true)->orderBy('name')->get(),
        ]);
    }

    /**
     * Memvalidasi dan menyimpan draft Purchase Order beserta baris obatnya dalam transaksi database.
     */
    public function store(Request $request, InventoryAnalysis $analysis): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id', 'eta' => 'nullable|date_format:Y-m-d|after_or_equal:today',
            'reason' => 'required|string|max:500', 'result_id' => 'nullable|exists:analysis_results,id',
            'lines' => 'required|array|min:1|max:100', 'lines.*.medicine_id' => 'required|integer|distinct|exists:medicines,id',
            'lines.*.quantity' => 'required|integer|min:1|max:1000000000',
        ]);
        if (isset($data['result_id'])) {
            Gate::authorize('approve');
        }
        $order = DB::transaction(function () use ($data, $analysis, $request): PurchaseOrder {
            $medicines = Medicine::query()->whereIn('id', array_column($data['lines'], 'medicine_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $result = isset($data['result_id']) ? AnalysisResult::findOrFail($data['result_id']) : null;
            if ($result) {
                $medicine = $medicines->get($result->medicine_id);
                if (count($data['lines']) !== 1 || ! $medicine || ! $analysis->isCurrent($result, $medicine) || $result->recommended <= 0) {
                    throw ValidationException::withMessages(['result_id' => 'Rekomendasi berubah atau tidak memiliki Q positif. Jalankan analisis dan tinjau ulang.']);
                }
            }
            if (! Supplier::findOrFail($data['supplier_id'])->active) {
                throw ValidationException::withMessages(['supplier_id' => 'Distributor tidak aktif.']);
            }
            $order = PurchaseOrder::create(collect($data)->only(['supplier_id', 'eta', 'reason'])->all() + [
                'number' => 'PO-'.now()->format('ymd').'-'.Str::upper(Str::random(6)), 'user_id' => $request->user()->id,
            ]);
            foreach ($data['lines'] as $line) {
                $medicine = $medicines[$line['medicine_id']];
                if (! $medicine->active || ! $medicine->suppliers()->where('suppliers.id', $order->supplier_id)->exists()) {
                    throw ValidationException::withMessages(['lines' => 'Obat '.$medicine->name.' harus aktif dan terhubung ke distributor yang dipilih.']);
                }
                $order->lines()->create($line + [
                    'analysis_result_id' => $result?->id,
                    'recommended_at_draft' => $result?->recommended,
                ]);
            }
            Audit::record('po.draft', 'purchase_orders:'.$order->id, ['analysis_result_id' => $result?->id]);
            if ($result) {
                $result->actions()->create(['user_id' => $request->user()->id, 'action' => 'draft', 'reason' => $data['reason'].' ('.$order->number.')']);
            }

            return $order;
        }, 5);

        return redirect()->route('purchase.show', $order)->with('success', 'Draft pesanan tersimpan.');
    }

    /**
     * Menampilkan rincian Purchase Order, sisa kuantitas per baris obat, serta tombol transisi status.
     */
    public function show(PurchaseOrder $order): View
    {
        return view('purchase.show', ['order' => $order->load('supplier', 'lines.medicine.unit', 'lines.analysisResult', 'user')]);
    }

    /**
     * Menjalankan transisi status Purchase Order (`approve`, `send`, `approve_and_send`, atau `cancel`),
     * memperbarui revisi obat terdampak, menyegarkan peringatan dini, dan mencatat log audit.
     */
    public function transition(Request $request, PurchaseOrder $order, InventoryAnalysis $analysis, StockLedger $ledger): RedirectResponse
    {
        $data = $request->validate(['action' => 'required|in:approve,send,approve_and_send,cancel', 'reason' => 'required_if:action,cancel|nullable|string|max:500']);
        $action = $data['action'];
        if ($action === 'approve_and_send') {
            Gate::authorize('approve');
            Gate::authorize('operate');
        } elseif ($action !== 'send' || ! $request->user()->can('operate')) {
            Gate::authorize('approve');
        }
        $medicineIds = $order->lines()->pluck('medicine_id');
        DB::transaction(function () use ($order, $medicineIds, $action, $analysis, $ledger, $request, $data): void {
            $medicines = Medicine::query()->whereIn('id', $medicineIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $order = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
            $next = match (true) {
                $action === 'approve' && $order->status === 'draft' => 'approved',
                $action === 'approve_and_send' && $order->status === 'draft' => 'sent',
                $action === 'send' && $order->status === 'approved' => 'sent',
                $action === 'cancel' && in_array($order->status, ['draft', 'approved', 'sent', 'partial'], true) => 'cancelled',
                default => null,
            };
            if (! $next) {
                throw ValidationException::withMessages(['action' => 'Perubahan status tidak valid untuk pesanan ini.']);
            }
            $wasActive = in_array($order->status, ['sent', 'partial'], true);
            if ($action !== 'cancel') {
                if (! $order->supplier->active || $medicines->contains(fn (Medicine $medicine): bool => ! $medicine->active)) {
                    throw ValidationException::withMessages(['action' => 'Obat dan distributor harus aktif.']);
                }
                foreach ($order->lines()->with('analysisResult.run')->get() as $line) {
                    if (! $line->analysisResult) {
                        continue;
                    }
                    $result = $line->analysisResult;
                    $previousRecommendation = $line->recommended_at_draft ?? $line->quantity;
                    if (! $analysis->isCurrent($result, $medicines[$line->medicine_id])
                        || $result->recommended <= 0 || $result->recommended < $previousRecommendation) {
                        throw ValidationException::withMessages(['action' => 'Kebutuhan dari rekomendasi sudah berubah. Tinjau analisis terbaru sebelum melanjutkan pesanan.']);
                    }
                }
            }
            $order->update(['status' => $next] + match ($action) {
                'approve' => ['approved_by' => $request->user()->id],
                'approve_and_send' => ['approved_by' => $request->user()->id, 'sent_at' => now()],
                'send' => ['sent_at' => now()],
                default => [],
            });
            Audit::record('po.'.$action, 'purchase_orders:'.$order->id, $data);
            if ($wasActive || $next === 'sent') {
                foreach ($medicines as $medicine) {
                    $ledger->changed($medicine, 'inventory.position', 'purchase_orders:'.$order->id, ['status' => $next], $request->user()->id);
                }
            }
        }, 5);

        return back()->with('success', $action === 'approve_and_send' ? 'Pesanan disetujui dan langsung ditandai dikirim.' : 'Status pesanan diperbarui.');
    }
}
