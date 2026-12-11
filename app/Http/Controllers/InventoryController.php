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
use App\Models\User;
use App\Services\Audit;
use App\Services\InventoryAnalysis;
use App\Services\InventoryLabels;
use App\Services\InventoryRules;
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
 * Controller operasional persediaan: pencatatan mutasi stok (draft, pratinjau FEFO, posting, pembalikan),
 * pemantauan batch & kedaluwarsa, perubahan kelayakan batch, serta sesi stock opname.
 */
class InventoryController extends Controller
{
    /**
     * Menampilkan daftar dokumen mutasi stok dengan filter jenis/obat/distributor/tanggal
     * dan dukungan DataTables server-side (`dt=1`).
     */
    public function index(Request $request): View|JsonResponse
    {
        $filters = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(InventoryLabels::TYPES))],
            'q' => 'nullable|string|max:120',
            'medicine' => 'nullable|integer',
            'supplier_id' => 'nullable|integer',
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d',
        ]);
        $baseQuery = Movement::query();
        $query = Movement::with(['user', 'supplier'])->withCount('lines')
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->where('reference', 'like', '%'.$search.'%'))
            ->when($filters['medicine'] ?? null, fn ($query, $medicine) => $query->whereHas('lines', fn ($lines) => $lines->where('medicine_id', $medicine)))
            ->when($filters['supplier_id'] ?? null, fn ($query, $supplier) => $query->where('supplier_id', $supplier))
            ->when($filters['from'] ?? null, fn ($query, $date) => $query->where('occurred_at', '>=', $date.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($query, $date) => $query->where('occurred_at', '<=', $date.' 23:59:59.999999'));

        if ($request->boolean('dt')) {
            return ServerDataTable::respond(
                $request,
                $baseQuery,
                $query,
                [
                    0 => 'reference',
                    1 => 'type',
                    2 => 'occurred_at',
                    3 => fn ($q, $dir) => $q->orderBy(Supplier::select('name')->whereColumn('suppliers.id', 'movements.supplier_id'), $dir),
                    4 => fn ($q, $dir) => $q->orderBy(User::select('name')->whereColumn('users.id', 'movements.user_id'), $dir),
                    5 => 'status',
                    6 => 'lines_count',
                ],
                fn ($q, string $term) => $q->where(fn ($sub) => $sub->where('reference', 'like', '%'.$term.'%')
                    ->orWhereHas('supplier', fn ($sup) => $sup->where('name', 'like', '%'.$term.'%'))
                    ->orWhereHas('user', fn ($usr) => $usr->where('name', 'like', '%'.$term.'%'))),
                fn (Movement $entry): array => [
                    '<a href="'.e(route('inventory.show', $entry)).'"><strong>'.ServerDataTable::esc($entry->reference).'</strong></a>',
                    ServerDataTable::esc(InventoryLabels::label($entry->type)),
                    ServerDataTable::esc($entry->occurred_at?->format('d/m/Y H:i') ?? '—'),
                    ServerDataTable::esc($entry->supplier?->name ?? '—'),
                    ServerDataTable::esc($entry->user->name),
                    ServerDataTable::badge($entry->status),
                    (string) $entry->lines_count,
                ],
                fn ($q) => $q->latest('id'),
            );
        }

        return view('inventory.index', [
            'entries' => $query->latest('id')->paginate(15)->withQueryString(),
            'totalCount' => $baseQuery->count(),
            'filters' => $filters,
            'medicines' => Medicine::orderBy('name')->get(['id', 'code', 'name']),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Menampilkan formulir pembuatan draft mutasi stok baru dengan daftar obat (termasuk stok layak & konversi),
     * batch aktif, satuan, distributor, baris PO aktif, serta praisi otomatis bila berasal dari PO atau draft yang diedit.
     */
    public function form(Request $request): View
    {
        $editing = null;
        if ($request->filled('from_draft')) {
            $editing = Movement::query()->where('status', 'draft')->findOrFail($request->integer('from_draft'));
            abort_unless($editing->user_id === $request->user()->id || $request->user()->can('approve'), 403);
        }

        $medicines = Medicine::query()
            ->where('active', true)
            ->with(['unit', 'conversions'])
            ->withSum(['batches as available_stock' => fn ($q) => $q->where('status', 'eligible')->where('expires_on', '>=', today()->addDay()->toDateString())], 'balance')
            ->orderBy('name')
            ->get();
        $batches = Batch::query()->where('balance', '>', 0)->orderBy('number')->get(['id', 'medicine_id', 'number', 'balance', 'expires_on']);
        $poLines = PurchaseLine::query()
            ->whereColumn('received', '<', 'quantity')
            ->whereHas('purchaseOrder', fn ($query) => $query->whereIn('status', ['sent', 'partial']))
            ->with(['purchaseOrder.supplier', 'medicine.unit'])
            ->get();

        $prefill = $editing?->draft ?? [];
        if (! $editing && $request->filled('line')) {
            $selectedLine = $poLines->firstWhere('id', $request->integer('line'));
            if ($selectedLine) {
                $prefill = [
                    'type' => 'receipt',
                    'medicine_id' => $selectedLine->medicine_id,
                    'supplier_id' => $selectedLine->purchaseOrder->supplier_id,
                    'purchase_line_id' => $selectedLine->id,
                    'unit_id' => $request->integer('unit') ?: $selectedLine->medicine->unit_id,
                    'quantity' => $selectedLine->quantity - $selectedLine->received,
                ];
            }
        }

        return view('inventory.form', [
            'medicines' => $medicines,
            'batches' => $batches,
            'units' => Unit::orderBy('name')->get(),
            'poLines' => $poLines,
            'suppliers' => Supplier::where('active', true)->orderBy('name')->get(),
            'token' => (string) Str::uuid(),
            'prefill' => $prefill,
            'editing' => $editing,
        ]);
    }

    /**
     * Memvalidasi input transaksi (termasuk sisa PO, saldo batch, dan kelayakan tanggal kedaluwarsa sejak tahap input),
     * menghitung pratinjau alokasi FEFO / konversi satuan secara idempoten, dan opsional langsung memposting bila `post_now=1`.
     */
    public function draft(Request $request, StockLedger $ledger): RedirectResponse
    {
        return $this->saveDraft($request, $ledger);
    }

    public function updateDraft(Request $request, Movement $movement, StockLedger $ledger): RedirectResponse
    {
        abort_unless($movement->user_id === $request->user()->id || $request->user()->can('approve'), 403);

        return $this->saveDraft($request, $ledger, $movement);
    }

    private function saveDraft(Request $request, StockLedger $ledger, ?Movement $editing = null): RedirectResponse
    {
        $types = ['receipt', 'issue', 'return', 'damage', 'disposal'];
        if ($request->user()->can('approve')) {
            $types[] = 'opening';
        }
        $data = $request->validate([
            'type' => ['required', Rule::in($types)], 'medicine_id' => 'required|exists:medicines,id',
            'unit_id' => 'required|exists:units,id', 'quantity' => 'required|integer|min:1|max:1000000000',
            'reference' => 'required|string|max:100', 'document_on' => 'nullable|date_format:Y-m-d|before_or_equal:today', 'supplier_id' => 'nullable|required_if:type,receipt,return|exists:suppliers,id',
            'batch_number' => 'nullable|required_if:type,receipt,opening|string|max:80',
            'expires_on' => 'nullable|required_if:type,receipt,opening|date_format:Y-m-d',
            'eligibility' => ['nullable', Rule::in(['eligible', 'quarantine'])],
            'purchase_line_id' => 'nullable|prohibited_unless:type,receipt|exists:purchase_lines,id',
            'batch_id' => 'nullable|required_if:type,return,damage,disposal|exists:batches,id',
            'reason' => 'nullable|required_if:type,opening,return,damage,disposal|string|max:500',
        ] + ($editing ? ['draft_version' => 'required|uuid'] : ['token' => 'required|uuid']));
        if (! $editing) {
            $existing = Movement::where('token', $data['token'])->first();
            if ($existing) {
                abort_unless($existing->user_id === $request->user()->id, 409);

                return redirect()->route('inventory.show', $existing);
            }
        }
        $medicine = Medicine::with('unit')->where('active', true)->findOrFail($data['medicine_id']);
        $preview = $ledger->preview($medicine, $data, $data['type']);
        $inputUnitName = Unit::whereKey($data['unit_id'])->value('name') ?? $medicine->unit->name;

        // Validasi awal sebelum draft disimpan agar kesalahan jumlah/PO/ED langsung terlihat di form.
        if (in_array($data['type'], ['receipt', 'opening'], true)) {
            $status = $data['eligibility'] ?? 'eligible';
            if ($status === 'eligible' && ($data['expires_on'] ?? '') <= today()->toDateString()) {
                throw ValidationException::withMessages([
                    'expires_on' => 'Batch dengan tanggal kedaluwarsa hari ini atau sudah lewat wajib menggunakan kelayakan Karantina.',
                ]);
            }
        }
        if ($data['type'] === 'receipt' && ! empty($data['purchase_line_id'])) {
            $poLine = PurchaseLine::with('purchaseOrder')->findOrFail($data['purchase_line_id']);
            $order = $poLine->purchaseOrder;
            $remaining = $poLine->quantity - $poLine->received;
            if ($poLine->medicine_id !== $medicine->id || (int) $data['supplier_id'] !== $order->supplier_id || ! in_array($order->status, ['sent', 'partial'], true)) {
                throw ValidationException::withMessages([
                    'purchase_line_id' => 'Baris PO, obat, atau distributor tidak sesuai dengan pesanan aktif.',
                ]);
            }
            if ($preview['quantity'] > $remaining) {
                throw ValidationException::withMessages([
                    'quantity' => 'Jumlah '.InventoryLabels::number($preview['quantity']).' '.$medicine->unit->name
                        .' ('.InventoryLabels::number($data['quantity']).' '.$inputUnitName.' × '.$preview['factor'].')'
                        .' melebihi sisa pesanan '.$order->number.' sebesar '.InventoryLabels::number($remaining).' '.$medicine->unit->name.'.',
                ]);
            }
        }
        if (in_array($data['type'], ['return', 'damage', 'disposal'], true) && ! empty($data['batch_id'])) {
            $batch = $medicine->batches()->find($data['batch_id']);
            if (! $batch) {
                throw ValidationException::withMessages([
                    'batch_id' => 'Batch tidak sesuai dengan obat yang dipilih.',
                ]);
            }
            if ($preview['quantity'] > $batch->balance) {
                throw ValidationException::withMessages([
                    'quantity' => 'Jumlah '.InventoryLabels::number($preview['quantity']).' '.$medicine->unit->name
                        .' melebihi saldo batch '.$batch->number.' ('.InventoryLabels::number($batch->balance).' '.$medicine->unit->name.').',
                ]);
            }
        }

        $attributes = [
            'type' => $data['type'], 'reference' => $data['reference'], 'supplier_id' => $data['supplier_id'] ?? null,
            'reason' => $data['reason'] ?? null,
            'draft' => collect($data)->except('token', 'draft_version')->all() + ['preview' => $preview],
        ];

        if ($editing) {
            $movement = DB::transaction(function () use ($request, $ledger, $editing, $data, $attributes): Movement {
                $movement = Movement::query()->lockForUpdate()->findOrFail($editing->id);
                $this->requireDraftVersion($movement, $data['draft_version']);
                $previousDraft = $movement->draft;
                $attributes['draft']['version'] = (string) Str::uuid();
                $movement->update($attributes);
                Audit::record('movement.edit', 'movements:'.$movement->id, [
                    'before' => $previousDraft,
                    'after' => $movement->draft,
                ]);
                if ($request->boolean('post_now')) {
                    $this->authorizePosting($movement);
                    $ledger->post($movement, $request->user()->id);
                }

                return $movement;
            }, 5);
        } else {
            $movement = Movement::firstOrCreate(['token' => $data['token']], $attributes + ['user_id' => $request->user()->id]);
            abort_unless($movement->user_id === $request->user()->id, 409);
            if (! $movement->wasRecentlyCreated) {
                return redirect()->route('inventory.show', $movement);
            }
            Audit::record('movement.draft', 'movements:'.$movement->id);
            if ($request->boolean('post_now')) {
                $this->authorizePosting($movement);
                $ledger->post($movement, $request->user()->id);
            }
        }

        $response = redirect()->route('inventory.show', $movement);

        return $request->boolean('post_now') ? $response->with('success', 'Mutasi berhasil diposting dan saldo stok diperbarui.') : $response;
    }

    private function requireDraftVersion(Movement $movement, string $version): void
    {
        if ($movement->status !== 'draft' || $version !== ($movement->draft['version'] ?? $movement->token)) {
            throw ValidationException::withMessages(['movement' => 'Draft sudah berubah. Buka kembali detail mutasi sebelum melanjutkan.']);
        }
    }

    private function authorizePosting(Movement $movement): void
    {
        $requiresApproval = ! in_array($movement->type, ['receipt', 'issue'], true) || ($movement->draft['eligibility'] ?? null) === 'quarantine';
        Gate::authorize($requiresApproval ? 'approve' : 'operate');
    }

    /**
     * Menampilkan rincian dokumen mutasi stok beserta baris ledger, informasi PO terkait, atau pratinjau alokasi FEFO (jika masih draft).
     */
    public function show(Movement $movement): View
    {
        $movement->load(['lines.batch', 'lines.medicine', 'lines.unit', 'supplier', 'user', 'reversal', 'original']);
        $medicine = empty($movement->draft['medicine_id']) ? null : Medicine::with('unit')->find($movement->draft['medicine_id']);
        $poLine = empty($movement->draft['purchase_line_id']) ? null : PurchaseLine::with('purchaseOrder')->find($movement->draft['purchase_line_id']);

        return view('inventory.show', compact('movement', 'medicine', 'poLine'));
    }

    /**
     * Memproses transisi dokumen mutasi: `post` (posting ke ledger), `refresh` (perbarui pratinjau FEFO),
     * `cancel` (batalkan draft), atau `reverse` (pembalikan dokumen terposting).
     */
    public function transition(Request $request, Movement $movement, StockLedger $ledger, InventoryAnalysis $analysis): RedirectResponse
    {
        $data = $request->validate([
            'action' => 'required|in:post,refresh,cancel,reverse',
            'reason' => 'required_if:action,reverse|nullable|string|max:500',
            'draft_version' => 'nullable|uuid',
        ]);
        $action = $data['action'];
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
            abort_unless($movement->user_id === $request->user()->id || $request->user()->can('approve'), 403);
            DB::transaction(function () use ($movement, $action, $ledger, $request, $data): void {
                $entry = Movement::query()->lockForUpdate()->findOrFail($movement->id);
                if ($action === 'post') {
                    $this->authorizePosting($entry);
                } else {
                    Gate::authorize('draft');
                }
                if ($entry->status === 'draft' && (isset($data['draft_version']) || isset($entry->draft['version']))) {
                    $this->requireDraftVersion($entry, $data['draft_version'] ?? '');
                }
                if ($action === 'post') {
                    $ledger->post($entry, $request->user()->id);

                    return;
                }

                abort_unless($entry->status === 'draft', 409);
                if ($action === 'cancel') {
                    $entry->update(['status' => 'cancelled']);
                } else {
                    $draft = $entry->draft;
                    $draft['preview'] = $ledger->preview(Medicine::findOrFail($draft['medicine_id']), $draft, $entry->type);
                    $draft['version'] = (string) Str::uuid();
                    $entry->update(['draft' => $draft]);
                }
                Audit::record('movement.'.$action, 'movements:'.$entry->id);
            }, 5);
        }

        return back()->with('success', 'Dokumen transaksi diperbarui.');
    }

    /**
     * Menampilkan daftar batch obat beserta DTE, saldo fisik, kelayakan, dan dukungan DataTables server-side (`dt=1`).
     */
    public function batches(Request $request): View|JsonResponse
    {
        $filters = $request->validate(['medicine' => 'nullable|integer', 'q' => 'nullable|string|max:100', 'status' => ['nullable', Rule::in(array_keys(InventoryLabels::BATCH))]]);
        $parameter = Parameter::current();
        $baseQuery = Batch::query();
        $query = Batch::query()->with('medicine.unit')
            ->when($filters['medicine'] ?? null, fn ($query, $id) => $query->where('medicine_id', $id))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->where(fn ($query) => $query->where('number', 'like', '%'.$search.'%')
                ->orWhereHas('medicine', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))));

        if ($request->boolean('dt')) {
            return ServerDataTable::respond(
                $request,
                $baseQuery,
                $query,
                [
                    0 => 'number',
                    1 => fn ($q, $dir) => $q->orderBy(Medicine::select('name')->whereColumn('medicines.id', 'batches.medicine_id'), $dir),
                    2 => 'expires_on',
                    3 => 'expires_on',
                    4 => 'balance',
                    5 => 'status',
                    6 => 'expires_on',
                ],
                fn ($q, string $term) => $q->where(fn ($sub) => $sub->where('number', 'like', '%'.$term.'%')
                    ->orWhereHas('medicine', fn ($med) => $med->where('name', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%'))),
                function (Batch $batch) use ($parameter): array {
                    $dte = (int) today()->diffInDays($batch->expires_on, false);
                    $severity = InventoryRules::dte($dte, $parameter->dte_critical, $parameter->dte_high, $parameter->dte_early);

                    return [
                        '<a href="'.e(route('batch.show', $batch)).'"><strong>'.ServerDataTable::esc($batch->number).'</strong></a>',
                        ServerDataTable::esc($batch->medicine->name).'<small>'.ServerDataTable::esc($batch->medicine->code).'</small>',
                        ServerDataTable::esc($batch->expires_on->format('d/m/Y')),
                        $dte.' hari',
                        InventoryLabels::number($batch->balance).'<small>'.ServerDataTable::esc($batch->medicine->unit->name).'</small>',
                        ServerDataTable::badge($batch->status),
                        ServerDataTable::badge($severity, InventoryLabels::DTE[$severity]),
                    ];
                },
                fn ($q) => $q->orderBy('expires_on')->orderBy('id'),
            );
        }

        return view('inventory.batches', [
            'batches' => $query->orderBy('expires_on')->orderBy('id')->paginate(15)->withQueryString(),
            'totalCount' => $baseQuery->count(),
            'parameter' => $parameter,
            'medicines' => Medicine::orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    /**
     * Menampilkan kartu stok satu batch (dengan riwayat mutasi DataTables server-side saat `dt=1`) dan histori kelayakan.
     */
    public function batch(Request $request, Batch $batch): View|JsonResponse
    {
        $baseQuery = MovementLine::where('batch_id', $batch->id);
        $query = MovementLine::where('batch_id', $batch->id)->with('movement');

        if ($request->boolean('dt')) {
            return ServerDataTable::respond(
                $request,
                $baseQuery,
                $query,
                [0 => 'id', 2 => 'balance_before', 3 => 'delta', 4 => 'balance_after'],
                fn ($q, string $term) => $q->whereHas('movement', fn ($mov) => $mov->where('reference', 'like', '%'.$term.'%')),
                fn (MovementLine $line): array => [
                    '<a href="'.e(route('inventory.show', $line->movement)).'"><strong>'.ServerDataTable::esc($line->movement->reference).'</strong></a><small>'.ServerDataTable::esc($line->movement->occurred_at->format('d/m/Y H:i')).'</small>',
                    ServerDataTable::esc(InventoryLabels::label($line->movement->type)),
                    InventoryLabels::number($line->balance_before),
                    InventoryLabels::number($line->delta),
                    InventoryLabels::number($line->balance_after),
                ],
                fn ($q) => $q->latest('id'),
            );
        }

        return view('inventory.batch', [
            'batch' => $batch->load('medicine.unit'), 'events' => DB::table('batch_events')->where('batch_id', $batch->id)->latest('effective_at')->get(),
            'lines' => $query->latest('id')->paginate(15),
            'totalLines' => $baseQuery->count(),
        ]);
    }

    /**
     * Mengubah status kelayakan satu batch (`eligible`, `quarantine`, `damaged`, `blocked`) melalui `StockLedger`.
     */
    public function batchStatus(Request $request, Batch $batch, StockLedger $ledger): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(InventoryLabels::BATCH))], 'reason' => 'required|string|max:500']);
        $ledger->changeBatch($batch, $data['status'], $request->user()->id, $data['reason']);

        return back()->with('success', 'Kelayakan batch diperbarui.');
    }

    /**
     * Menampilkan daftar sesi stock opname dengan dukungan DataTables server-side (`dt=1`).
     */
    public function opnames(Request $request): View|JsonResponse
    {
        $baseQuery = Opname::query();
        $query = Opname::with('user')->withCount('lines');

        if ($request->boolean('dt')) {
            return ServerDataTable::respond(
                $request,
                $baseQuery,
                $query,
                [
                    0 => 'number',
                    1 => 'cutoff',
                    2 => fn ($q, $dir) => $q->orderBy(User::select('name')->whereColumn('users.id', 'opnames.user_id'), $dir),
                    3 => 'reason',
                    4 => 'lines_count',
                    5 => 'status',
                ],
                fn ($q, string $term) => $q->where(fn ($sub) => $sub->where('number', 'like', '%'.$term.'%')
                    ->orWhere('reason', 'like', '%'.$term.'%')
                    ->orWhereHas('user', fn ($usr) => $usr->where('name', 'like', '%'.$term.'%'))),
                fn (Opname $entry): array => [
                    '<a href="'.e(route('opname.show', $entry)).'"><strong>'.ServerDataTable::esc($entry->number).'</strong></a>',
                    ServerDataTable::esc($entry->cutoff->format('d/m/Y H:i')),
                    ServerDataTable::esc($entry->user->name),
                    ServerDataTable::esc($entry->reason),
                    (string) $entry->lines_count,
                    ServerDataTable::badge($entry->status),
                ],
                fn ($q) => $q->latest('id'),
            );
        }

        return view('inventory.opnames', [
            'entries' => $query->latest('id')->paginate(15),
            'totalCount' => $baseQuery->count(),
        ]);
    }

    /**
     * Menampilkan formulir pengajuan sesi stock opname baru.
     */
    public function opnameForm(): View
    {
        return view('inventory.opname-form', ['batches' => Batch::with('medicine.unit')->orderBy('medicine_id')->orderBy('number')->get()]);
    }

    /**
     * Menyimpan sesi stock opname baru beserta snapshot saldo sistem & ID mutasi terakhir per batch pada waktu cutoff.
     */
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

    /**
     * Menampilkan detail perbandingan saldo sistem vs fisik per batch untuk satu sesi stock opname.
     */
    public function showOpname(Opname $opname): View
    {
        return view('inventory.opname-show', ['opname' => $opname->load(['lines.batch.medicine.unit', 'user', 'movement'])]);
    }

    /**
     * Memutuskan sesi stock opname (`approve` untuk memposting mutasi penyesuaian, atau `reject` untuk menolak sesi).
     */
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
