<?php

namespace App\Http\Controllers;

use App\Models\Batch;
use App\Models\Medicine;
use App\Models\Movement;
use App\Models\MovementLine;
use App\Models\Opname;
use App\Models\Parameter;
use App\Models\PurchaseLine;
use App\Models\Supplier;
use App\Models\Unit;
use App\Services\Audit;
use App\Services\InventoryAnalysis;
use App\Services\InventoryLabels;
use App\Services\StockLedger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(InventoryLabels::TYPES))],
            'q' => 'nullable|string|max:120',
            'medicine' => 'nullable|integer',
            'supplier_id' => 'nullable|integer',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
        ]);
        $query = Movement::with(['user', 'supplier'])->withCount('lines')->latest('id')
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->where('reference', 'like', '%'.$search.'%'))
            ->when($filters['medicine'] ?? null, fn ($query, $medicine) => $query->whereHas('lines', fn ($lines) => $lines->where('medicine_id', $medicine)))
            ->when($filters['supplier_id'] ?? null, fn ($query, $supplier) => $query->where('supplier_id', $supplier))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where('occurred_at', '>=', $date.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where('occurred_at', '<=', $date.' 23:59:59.999999'));

        return view('inventory.index', [
            'entries' => $query->paginate(15)->withQueryString(),
            'filters' => $filters,
            'medicines' => Medicine::orderBy('name')->get(['id', 'code', 'name']),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function form(): View
    {
        $medicine = Medicine::query()->where('active', true)->with(['unit', 'conversions'])->orderBy('name')->get();
        $batches = Batch::query()->where('balance', '>', 0)->orderBy('number')->get(['id', 'medicine_id', 'number', 'balance']);
        $poLines = PurchaseLine::query()->whereColumn('received', '<', 'quantity')->whereHas('purchaseOrder', fn ($query) => $query->whereIn('status', ['sent', 'partial']))
            ->with('purchaseOrder')->get();

        return view('inventory.form', [
            'medicines' => $medicine, 'batches' => $batches, 'units' => Unit::orderBy('name')->get(), 'poLines' => $poLines,
            'suppliers' => Supplier::where('active', true)->orderBy('name')->get(), 'token' => (string) Str::uuid(),
        ]);
    }

    public function draft(Request $request, StockLedger $ledger): RedirectResponse
    {
        $types = ['receipt', 'issue', 'return', 'damage', 'disposal'];
        if ($request->user()->can('approve')) {
            $types[] = 'opening';
        }
        $data = $request->validate([
            'token' => 'required|uuid', 'type' => ['required', Rule::in($types)], 'medicine_id' => 'required|exists:medicines,id',
            'unit_id' => 'required|exists:units,id', 'quantity' => 'required|integer|min:1|max:1000000000',
            'reference' => 'required|string|max:100', 'document_on' => 'nullable|date_format:Y-m-d|before_or_equal:today', 'supplier_id' => 'nullable|required_if:type,receipt,return|exists:suppliers,id',
            'batch_number' => 'nullable|required_if:type,receipt,opening|string|max:80',
            'expires_on' => 'nullable|required_if:type,receipt,opening|date_format:Y-m-d',
            'eligibility' => ['nullable', Rule::in(['eligible', 'quarantine'])],
            'purchase_line_id' => 'nullable|prohibited_unless:type,receipt|exists:purchase_lines,id',
            'batch_id' => 'nullable|required_if:type,return,damage,disposal|exists:batches,id',
            'reason' => 'nullable|required_if:type,opening,return,damage,disposal|string|max:500',
        ]);
        $existing = Movement::where('token', $data['token'])->first();
        if ($existing) {
            abort_unless($existing->user_id === $request->user()->id, 409);

            return redirect()->route('inventory.show', $existing);
        }
        $medicine = Medicine::where('active', true)->findOrFail($data['medicine_id']);
        $movement = Movement::firstOrCreate(['token' => $data['token']], [
            'type' => $data['type'], 'reference' => $data['reference'], 'supplier_id' => $data['supplier_id'] ?? null,
            'user_id' => $request->user()->id, 'reason' => $data['reason'] ?? null,
            'draft' => collect($data)->except('token')->all() + ['preview' => $ledger->preview($medicine, $data, $data['type'])],
        ]);
        abort_unless($movement->user_id === $request->user()->id, 409);
        if ($movement->wasRecentlyCreated) {
            Audit::record('movement.draft', 'movements:'.$movement->id);
        }

        return redirect()->route('inventory.show', $movement);
    }

    public function show(Movement $movement): View
    {
        $movement->load(['lines.batch', 'lines.medicine', 'lines.unit', 'supplier', 'user', 'reversal', 'original']);
        $medicine = empty($movement->draft['medicine_id']) ? null : Medicine::with('unit')->find($movement->draft['medicine_id']);

        return view('inventory.show', compact('movement', 'medicine'));
    }

    public function transition(Request $request, Movement $movement, StockLedger $ledger, InventoryAnalysis $analysis): RedirectResponse
    {
        $action = $request->validate(['action' => 'required|in:post,refresh,cancel,reverse', 'reason' => 'required_if:action,reverse|nullable|string|max:500'])['action'];
        if ($action === 'reverse') {
            Gate::authorize('approve');
            $ledger->reverse($movement, $request->user()->id, $request->string('reason')->toString());
            try {
                $analysis->run($request->user()->id, 'Perhitungan ulang setelah pembalikan '.$movement->reference);
            } catch (\Throwable $exception) {
                report($exception);

                return back()->with('warning', 'Pembalikan sudah diposting. Analisis perlu dijalankan ulang karena pembaruan snapshot belum selesai.');
            }
        } else {
            $requiresApproval = ! in_array($movement->type, ['receipt', 'issue'], true) || ($movement->draft['eligibility'] ?? null) === 'quarantine';
            Gate::authorize($action !== 'post' ? 'draft' : ($requiresApproval ? 'approve' : 'operate'));
            abort_unless($movement->user_id === $request->user()->id || $request->user()->can('approve'), 403);
            if ($action === 'post') {
                $ledger->post($movement, $request->user()->id);
            } else {
                DB::transaction(function () use ($movement, $action, $ledger): void {
                    $entry = Movement::query()->lockForUpdate()->findOrFail($movement->id);
                    abort_unless($entry->status === 'draft', 409);
                    if ($action === 'cancel') {
                        $entry->update(['status' => 'cancelled']);
                    } else {
                        $data = $entry->draft;
                        $data['preview'] = $ledger->preview(Medicine::findOrFail($data['medicine_id']), $data, $entry->type);
                        $entry->update(['draft' => $data]);
                    }
                    Audit::record('movement.'.$action, 'movements:'.$entry->id);
                }, 5);
            }
        }

        return back()->with('success', 'Dokumen transaksi diperbarui.');
    }

    public function batches(Request $request): View
    {
        $filters = $request->validate(['medicine' => 'nullable|integer', 'q' => 'nullable|string|max:100', 'status' => ['nullable', Rule::in(array_keys(InventoryLabels::BATCH))]]);
        $parameter = Parameter::current();
        $query = Batch::query()->with('medicine.unit')
            ->when($filters['medicine'] ?? null, fn ($query, $id) => $query->where('medicine_id', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->where(fn ($query) => $query->where('number', 'like', '%'.$search.'%')
                ->orWhereHas('medicine', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))));

        return view('inventory.batches', [
            'batches' => $query->orderBy('expires_on')->orderBy('id')->paginate(15)->withQueryString(),
            'parameter' => $parameter,
            'medicines' => Medicine::orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function batch(Batch $batch): View
    {
        return view('inventory.batch', [
            'batch' => $batch->load('medicine.unit'), 'events' => DB::table('batch_events')->where('batch_id', $batch->id)->latest('effective_at')->get(),
            'lines' => MovementLine::where('batch_id', $batch->id)->with('movement')->latest('id')->paginate(15),
        ]);
    }

    public function batchStatus(Request $request, Batch $batch, StockLedger $ledger): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(InventoryLabels::BATCH))], 'reason' => 'required|string|max:500']);
        $ledger->changeBatch($batch, $data['status'], $request->user()->id, $data['reason']);

        return back()->with('success', 'Kelayakan batch diperbarui.');
    }

    public function opnames(): View
    {
        return view('inventory.opnames', ['entries' => Opname::with('user')->withCount('lines')->latest('id')->paginate(15)]);
    }

    public function opnameForm(): View
    {
        return view('inventory.opname-form', ['batches' => Batch::with('medicine.unit')->orderBy('medicine_id')->orderBy('number')->get()]);
    }

    public function createOpname(Request $request): RedirectResponse
    {
        $data = $request->validate(['reason' => 'required|string|max:500', 'lines' => 'required|array|min:1|max:100',
            'lines.*.batch_id' => 'required|integer|distinct|exists:batches,id', 'lines.*.physical' => 'required|integer|min:0|max:2000000000']);
        $opname = DB::transaction(function () use ($data, $request): Opname {
            $batches = Batch::query()->whereIn('id', array_column($data['lines'], 'batch_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $opname = Opname::create([
                'number' => 'OPN-'.now()->format('ymd').'-'.Str::upper(Str::random(6)), 'user_id' => $request->user()->id,
                'cutoff' => now(), 'reason' => $data['reason'], 'status' => 'pending',
            ]);
            foreach ($data['lines'] as $line) {
                $batch = $batches[$line['batch_id']];
                $opname->lines()->create(['batch_id' => $batch->id, 'system_balance' => $batch->balance, 'physical_balance' => $line['physical'],
                    'last_line_id' => (int) MovementLine::where('batch_id', $batch->id)->max('id')]);
            }
            Audit::record('opname.submit', 'opnames:'.$opname->id);

            return $opname;
        }, 5);

        return redirect()->route('opname.show', $opname)->with('success', 'Sesi opname diajukan.');
    }

    public function showOpname(Opname $opname): View
    {
        return view('inventory.opname-show', ['opname' => $opname->load(['lines.batch.medicine.unit', 'user', 'movement'])]);
    }

    public function decideOpname(Request $request, Opname $opname, StockLedger $ledger): RedirectResponse
    {
        $data = $request->validate(['action' => 'required|in:approve,reject', 'reason' => 'required|string|max:500']);
        if ($data['action'] === 'approve') {
            $ledger->approveOpname($opname, $request->user()->id, $data['reason']);
        } else {
            DB::transaction(function () use ($opname, $data, $request): void {
                $opname = Opname::query()->lockForUpdate()->findOrFail($opname->id);
                abort_unless($opname->status === 'pending', 409);
                $opname->update(['status' => 'rejected', 'decision' => $data['reason'], 'approved_by' => $request->user()->id]);
                Audit::record('opname.reject', 'opnames:'.$opname->id, $data);
            }, 5);
        }

        return back()->with('success', 'Keputusan opname tersimpan.');
    }
}
