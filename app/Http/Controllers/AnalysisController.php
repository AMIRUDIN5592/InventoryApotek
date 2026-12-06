<?php

namespace App\Http\Controllers;

use App\Models\AnalysisResult;
use App\Models\AnalysisRun;
use App\Models\AuditLog;
use App\Models\InventoryAlert;
use App\Models\Medicine;
use App\Models\Movement;
use App\Models\Parameter;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\Audit;
use App\Services\InventoryAnalysis;
use App\Services\InventoryLabels;
use App\Services\InventoryRules;
use App\Services\ServerDataTable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Controller Dashboard, Analisis Persediaan (Min-Max Stock, FSN Analysis, Rekomendasi, Uji Sensitivitas),
 * Peringatan Dini, Pengaturan Parameter Metode, dan Audit Aktivitas.
 */
class AnalysisController extends Controller
{
    /**
     * Menampilkan halaman Dashboard Persediaan dengan metrik KPI utama, grafik aktivitas mutasi 7 hari,
     * distribusi FSN, daftar prioritas tindak lanjut, dan peringatan batch mendekati kedaluwarsa.
     */
    public function dashboard(InventoryAnalysis $analysis): View
    {
        $run = $analysis->latest();
        $query = $run?->results()->whereHas('medicine', fn ($q) => $q->where('active', true));
        $counts = $query ? (clone $query)->selectRaw('stock_status, count(*) as total')->groupBy('stock_status')->pluck('total', 'stock_status') : collect();
        $distribution = $query ? (clone $query)->selectRaw('fsn, count(*) as total')->groupBy('fsn')->pluck('total', 'fsn') : collect();
        $alerts = InventoryAlert::query()->whereNull('resolved_at');
        $attention = $query ? (clone $query)->with('medicine.unit')->where('priority', '<', 4)->orderBy('priority')
            ->orderByRaw('CASE WHEN recommended IS NULL THEN 1 ELSE 0 END')->orderByDesc('recommended')->limit(6)->get() : collect();
        $activity = Movement::where('status', 'posted')->whereIn('type', ['receipt', 'issue', 'return', 'adjustment', 'reversal'])->where('occurred_at', '>=', today()->subDays(6))
            ->selectRaw('DATE(occurred_at) as day, type, count(*) as total')->groupBy('day', 'type')->get()->groupBy('day');
        $week = [];
        for ($offset = 6; $offset >= 0; $offset--) {
            $date = today()->subDays($offset);
            $rows = $activity->get($date->toDateString(), collect())->pluck('total', 'type');
            $week[] = ['day' => $date->locale('id')->translatedFormat('D'), 'in' => $rows->get('receipt', 0), 'out' => $rows->get('issue', 0), 'date' => $date->format('d/m')];
        }

        return view('dashboard', [
            'run' => $run, 'stale' => $analysis->stale($run), 'counts' => $counts, 'distribution' => $distribution, 'attention' => $attention,
            'items' => Medicine::where('active', true)->count(), 'weekly' => $week,
            'expiryCount' => (clone $alerts)->where('kind', 'expiry')->whereIn('severity', ['critical', 'high', 'early', 'expiry', 'expired'])->count(),
            'warnings' => (clone $alerts)->where('kind', 'expiry')->whereIn('severity', ['critical', 'high', 'early', 'expiry', 'expired'])->with('medicine', 'batch')
                ->orderByRaw("CASE severity WHEN 'expired' THEN 0 WHEN 'expiry' THEN 1 WHEN 'critical' THEN 2 WHEN 'high' THEN 3 ELSE 4 END")->orderBy('id')->limit(4)->get(),
            'poCount' => PurchaseOrder::whereIn('status', ['sent', 'partial'])->count(),
            'reviewCount' => (clone $alerts)->where('kind', 'quality')->count(),
        ]);
    }

    /**
     * Menampilkan tabel hasil analisis sesuai mode (`min-max`, `fsn`, atau `rekomendasi`)
     * beserta dukungan filter snapshot/status/FSN dan DataTables server-side (`dt=1`).
     */
    public function index(Request $request, string $mode, InventoryAnalysis $analysis): View|JsonResponse
    {
        abort_unless(in_array($mode, ['min-max', 'fsn', 'rekomendasi'], true), 404);
        $filters = $request->validate(['q' => 'nullable|string|max:120', 'run' => 'nullable|integer|exists:analysis_runs,id',
            'status' => ['nullable', Rule::in(array_keys(InventoryLabels::STOCK))], 'fsn' => ['nullable', Rule::in(array_keys(InventoryLabels::FSN))],
            'order' => 'nullable|in:priority,qty,name']);
        $latest = $analysis->latest();
        $run = isset($filters['run']) ? AnalysisRun::query()->whereIn('status', ['completed', 'superseded'])->findOrFail($filters['run']) : $latest;
        $isLatest = $run !== null && $latest !== null && $run->id === $latest->id;
        $baseQuery = $run ? AnalysisResult::query()->where('analysis_run_id', $run->id)
            ->when($isLatest, fn ($q) => $q->whereHas('medicine', fn ($m) => $m->where('active', true))) : null;
        $query = $run ? AnalysisResult::query()->where('analysis_run_id', $run->id)->with('medicine.unit')
            ->when($isLatest, fn ($q) => $q->whereHas('medicine', fn ($m) => $m->where('active', true)))
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->whereHas('medicine', fn ($medicine) => $medicine->where(fn ($medicine) => $medicine->where('name', 'like', '%'.$search.'%')->orWhere('code', 'like', '%'.$search.'%'))))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('stock_status', $status))
            ->when($filters['fsn'] ?? null, fn ($query, $fsn) => $query->where('fsn', $fsn)) : null;

        $applyDefaultOrder = function ($q) use ($filters): void {
            match ($filters['order'] ?? 'priority') {
                'qty' => $q->orderByDesc('recommended'),
                'name' => $q->orderBy(Medicine::select('name')->whereColumn('id', 'analysis_results.medicine_id')),
                default => $q->orderBy('priority')->orderByDesc('recommended'),
            };
            $q->orderBy('id');
        };

        if ($request->boolean('dt')) {
            $medicineOrder = fn ($q, $dir) => $q->orderBy(Medicine::select('name')->whereColumn('medicines.id', 'analysis_results.medicine_id'), $dir);
            $orderable = match ($mode) {
                'fsn' => [0 => $medicineOrder, 5 => 'fsn'],
                'rekomendasi' => [0 => $medicineOrder, 1 => 'available', 2 => 'outstanding', 3 => 'position', 7 => 'recommended', 8 => 'stock_status', 9 => 'fsn', 10 => 'priority'],
                default => [0 => $medicineOrder, 1 => 'available', 2 => 'outstanding', 3 => 'position', 7 => 'recommended', 8 => 'stock_status'],
            };

            return ServerDataTable::respond(
                $request,
                $baseQuery,
                $query,
                $orderable,
                fn ($q, string $term) => $q->whereHas('medicine', fn ($med) => $med->where('name', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%')),
                function (AnalysisResult $entry) use ($mode): array {
                    $mm = $entry->metrics['minmax'];
                    $fsn = $entry->metrics['fsn'];
                    $row = [
                        '<a href="'.e(route('analysis.show', $entry)).'"><strong>'.ServerDataTable::esc($entry->medicine->name).'</strong></a><small>'.ServerDataTable::esc($entry->medicine->code.' · '.$entry->medicine->unit->name).'</small>',
                    ];
                    if ($mode !== 'fsn') {
                        foreach ([$entry->available, $entry->outstanding, $entry->position, $mm['ss'], $mm['min'], $mm['max'], $entry->recommended] as $qty) {
                            $row[] = InventoryLabels::number($qty);
                        }
                        $status = ServerDataTable::badge($entry->stock_status);
                        if ($mode === 'min-max' && ! empty($mm['reason'])) {
                            $status .= '<small>'.ServerDataTable::esc($mm['reason']).'</small>';
                        }
                        $row[] = $status;
                    }
                    if ($mode === 'fsn') {
                        $row[] = (string) $fsn['h'];
                        $row[] = (string) $fsn['f'];
                        $row[] = $fsn['fr'] === null ? '—' : InventoryLabels::number($fsn['fr'], 2).'%';
                        $row[] = InventoryLabels::number($entry->metrics['dnm']);
                        $row[] = ServerDataTable::badge($entry->fsn);
                        $row[] = ServerDataTable::esc($fsn['reason'] ?? 'Lengkap');
                    } elseif ($mode === 'rekomendasi') {
                        $frText = $fsn['fr'] === null ? '—' : InventoryLabels::number($fsn['fr'], 2).'%';
                        $row[] = ServerDataTable::badge($entry->fsn).'<small>FR '.$frText.'</small>';
                        $row[] = '<strong>'.ServerDataTable::esc(InventoryLabels::PRIORITY[$entry->priority]).'</strong><small>'.ServerDataTable::esc($entry->metrics['decision']['reason']).'</small>';
                    }
                    $row[] = ServerDataTable::chevronLink(route('analysis.show', $entry), 'Rincian '.$entry->medicine->name);

                    return $row;
                },
                $applyDefaultOrder,
            );
        }

        if ($query !== null) {
            $applyDefaultOrder($query);
        }
        $distribution = $run?->results()->selectRaw('fsn, count(*) as total')->groupBy('fsn')->pluck('total', 'fsn') ?? collect();

        return view('analysis.index', [
            'mode' => $mode,
            'run' => $run,
            'entries' => $query ? $query->paginate(15)->withQueryString() : AnalysisResult::query()->whereRaw('1 = 0')->paginate(15),
            'totalCount' => $baseQuery ? $baseQuery->count() : 0,
            'distribution' => $distribution,
            'stale' => $analysis->stale($run) || $run?->status === 'superseded',
            'runs' => AnalysisRun::whereIn('status', ['completed', 'superseded'])->latest('id')->limit(30)->get(),
        ]);
    }

    /**
     * Menampilkan rincian kalkulasi Min-Max & FSN satu obat pada snapshot tertentu, histori harian, PO aktif, dan log tindak lanjut.
     */
    public function show(AnalysisResult $result, InventoryAnalysis $analysis): View
    {
        $result->load('medicine.unit', 'run.parameter', 'actions.user');
        abort_unless(in_array($result->run->status, ['completed', 'superseded'], true), 404);
        $orders = $analysis->activeLines($result->medicine)->with('purchaseOrder.supplier')->get();

        return view('analysis.show', ['result' => $result, 'orders' => $orders, 'current' => $analysis->isCurrent($result, $result->medicine)]);
    }

    /**
     * Memicu perhitungan ulang snapshot analisis persediaan secara manual.
     */
    public function calculate(Request $request, InventoryAnalysis $analysis): RedirectResponse
    {
        $analysis->run($request->user()->id, 'Perhitungan manual');

        return back()->with('success', 'Analisis persediaan selesai dihitung.');
    }

    /**
     * Mencatat keputusan tindak lanjut rekomendasi (`reviewed`, `deferred`, `other`) pada satu hasil analisis.
     */
    public function recommendation(Request $request, AnalysisResult $result): RedirectResponse
    {
        $data = $request->validate(['action' => 'required|in:reviewed,deferred,other', 'reason' => 'required|string|max:500']);
        abort_unless(in_array($result->run->status, ['completed', 'superseded'], true), 404);
        DB::transaction(function () use ($result, $data, $request): void {
            $result->actions()->create($data + ['user_id' => $request->user()->id]);
            Audit::record('recommendation.'.$data['action'], 'results:'.$result->id, $data);
        });

        return back()->with('success', 'Tindak lanjut rekomendasi tersimpan.');
    }

    /**
     * Menampilkan daftar peringatan dini dengan filter tab jenis, kelompok (`urgent`, `overstock`, `expiring`),
     * kondisi aktif/selesai, dan DataTables server-side (`dt=1`).
     */
    public function alerts(Request $request): View|JsonResponse
    {
        $data = $request->validate([
            'kind' => 'nullable|in:stock,expiry,quality',
            'state' => 'nullable|in:active,resolved',
            'group' => 'nullable|in:urgent,overstock,expiring',
        ]);
        $baseQuery = InventoryAlert::query();
        $alerts = InventoryAlert::with('medicine', 'batch');
        if (! empty($data['group'])) {
            match ($data['group']) {
                'urgent' => $alerts->where('kind', 'stock')->whereIn('severity', ['stockout', 'critical', 'low']),
                'overstock' => $alerts->where('kind', 'stock')->where('severity', 'overstock'),
                'expiring' => $alerts->where('kind', 'expiry')->whereIn('severity', ['critical', 'high', 'early', 'expiry', 'expired']),
            };
        } elseif (! empty($data['kind'])) {
            $alerts->where('kind', $data['kind']);
        }
        ($data['state'] ?? 'active') === 'resolved' ? $alerts->whereNotNull('resolved_at') : $alerts->whereNull('resolved_at');

        if ($request->boolean('dt')) {
            $canDraft = $request->user()?->can('draft') ?? false;
            $csrf = csrf_token();

            return ServerDataTable::respond(
                $request,
                $baseQuery,
                $alerts,
                [
                    0 => fn ($q, $dir) => $q->orderBy(Medicine::select('name')->whereColumn('medicines.id', 'inventory_alerts.medicine_id'), $dir),
                    1 => 'message',
                    2 => 'severity',
                    3 => 'updated_at',
                    4 => 'acknowledged_at',
                ],
                fn ($q, string $term) => $q->where(fn ($sub) => $sub->where('message', 'like', '%'.$term.'%')
                    ->orWhereHas('medicine', fn ($med) => $med->where('name', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%'))
                    ->orWhereHas('batch', fn ($b) => $b->where('number', 'like', '%'.$term.'%'))),
                function (InventoryAlert $alert) use ($canDraft, $csrf): array {
                    $subLink = $alert->batch
                        ? '<a href="'.e(route('batch.show', $alert->batch)).'">'.ServerDataTable::esc($alert->batch->number).'</a>'
                        : '<a href="'.e(route('analysis.index', ['mode' => 'min-max', 'q' => $alert->medicine->code])).'">'.ServerDataTable::esc($alert->medicine->code).'</a>';
                    $severityLabel = $alert->kind === 'expiry'
                        ? (InventoryLabels::DTE[$alert->severity] ?? InventoryLabels::label($alert->severity))
                        : InventoryLabels::label($alert->severity);
                    if ($alert->resolved_at) {
                        $action = ServerDataTable::badge('completed', 'Selesai');
                    } elseif ($alert->acknowledged_at) {
                        $action = ServerDataTable::badge('approved', 'Dibaca · tetap aktif');
                    } elseif ($canDraft) {
                        $action = '<form method="post" action="'.e(route('alerts.ack', $alert)).'"><input type="hidden" name="_token" value="'.e($csrf).'"><button class="button">Tandai dibaca</button></form>';
                    } else {
                        $action = 'Aktif';
                    }

                    return [
                        '<strong>'.ServerDataTable::esc($alert->medicine->name).'</strong><small>'.$subLink.'</small>',
                        ServerDataTable::esc($alert->message),
                        ServerDataTable::badge($alert->severity, $severityLabel),
                        ServerDataTable::esc($alert->updated_at->format('d/m/Y H:i')),
                        $action,
                    ];
                },
                fn ($q) => $q->latest('updated_at')->latest('id'),
            );
        }

        return view('analysis.alerts', [
            'alerts' => $alerts->latest('updated_at')->latest('id')->paginate(15)->withQueryString(),
            'totalCount' => $baseQuery->count(),
        ]);
    }

    /**
     * Menandai satu peringatan dini aktif sebagai telah dibaca (acknowledged) tanpa menyelesaikannya.
     */
    public function acknowledge(Request $request, InventoryAlert $alert): RedirectResponse
    {
        DB::transaction(function () use ($alert, $request): void {
            $alert = InventoryAlert::query()->lockForUpdate()->findOrFail($alert->id);
            if (! $alert->resolved_at && ! $alert->acknowledged_at) {
                $alert->update(['acknowledged_at' => now(), 'acknowledged_by' => $request->user()->id]);
                Audit::record('alert.acknowledge', 'alerts:'.$alert->id);
            }
        }, 5);

        return back()->with('success', 'Peringatan ditandai telah dibaca.');
    }

    /**
     * Menampilkan parameter metode aktif, formulir pengajuan versi baru, dan riwayat versi (DataTables server-side saat `dt=1`).
     */
    public function settings(Request $request): View|JsonResponse
    {
        if ($request->boolean('dt')) {
            $canApprove = $request->user()?->can('approve') ?? false;
            $csrf = csrf_token();

            return ServerDataTable::respond(
                $request,
                Parameter::query(),
                Parameter::with('approver'),
                [0 => 'id', 1 => 'reason', 2 => 'approved_at'],
                fn ($q, string $term) => $q->where('reason', 'like', '%'.$term.'%'),
                function (Parameter $version) use ($canApprove, $csrf): array {
                    $meta = $version->period.' hari · Fast '.$version->fast_threshold.'% · H '.$version->minimum_available
                        .' · LT '.($version->manual_lead ?? '—').' · R '.($version->review_days ?? 'LT')
                        .' · DTE '.$version->dte_critical.'/'.$version->dte_high.'/'.$version->dte_early;
                    $action = ($canApprove && ! $version->approved_at)
                        ? '<form method="post" action="'.e(route('settings.approve', $version)).'"><input type="hidden" name="_token" value="'.e($csrf).'"><button class="button primary">Setujui</button></form>'
                        : '';

                    return [
                        'v'.$version->id,
                        '<strong>'.ServerDataTable::esc($version->reason).'</strong><small>'.ServerDataTable::esc($meta).'</small>',
                        ServerDataTable::badge($version->approved_at ? 'approved' : 'pending').'<small>'.ServerDataTable::esc(trim(($version->approver?->name ?? '').' '.($version->effective_at?->format('d/m/Y H:i') ?? ''))).'</small>',
                        $action,
                    ];
                },
                fn ($q) => $q->latest('id'),
            );
        }

        return view('analysis.settings', [
            'parameter' => Parameter::current(),
            'versions' => Parameter::with('approver')->latest('id')->paginate(10),
            'totalVersions' => Parameter::query()->count(),
        ]);
    }

    /**
     * Menyimpan usulan versi parameter metode baru yang menunggu persetujuan sebelum berlaku aktif.
     */
    public function parameter(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'period' => 'required|integer|min:1|max:366', 'minimum_available' => 'required|integer|min:1|lte:period',
            'fast_threshold' => 'required|numeric|min:0.01|max:100|decimal:0,2', 'manual_lead' => 'nullable|numeric|min:0.001|max:365|decimal:0,3',
            'review_days' => 'nullable|numeric|min:0.001|max:365|decimal:0,3',
            'dte_critical' => 'required|integer|min:1|lt:dte_high', 'dte_high' => 'required|integer|lt:dte_early',
            'dte_early' => 'required|integer|max:730', 'reason' => 'required|string|max:500',
        ]);
        DB::transaction(function () use ($data, $request): void {
            $parameter = Parameter::create($data + ['user_id' => $request->user()->id]);
            Audit::record('parameter.propose', 'parameters:'.$parameter->id, $data);
        });

        return back()->with('success', 'Usulan parameter menunggu persetujuan apoteker.');
    }

    /**
     * Menyetujui dan mengaktifkan satu usulan versi parameter metode, lalu otomatis menghitung ulang snapshot analisis.
     */
    public function approveParameter(Request $request, Parameter $parameter, InventoryAnalysis $analysis): RedirectResponse
    {
        DB::transaction(function () use ($parameter, $request): void {
            $parameter = Parameter::query()->lockForUpdate()->findOrFail($parameter->id);
            if ($parameter->approved_at) {
                throw ValidationException::withMessages(['reason' => 'Versi parameter sudah disetujui.']);
            }
            $parameter->update(['approved_by' => $request->user()->id, 'approved_at' => now(), 'effective_at' => now()]);
            Audit::record('parameter.approve', 'parameters:'.$parameter->id, $parameter->getAttributes());
        }, 5);

        try {
            $analysis->run($request->user()->id, 'Pembaruan otomatis setelah persetujuan parameter v'.$parameter->id);
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('warning', 'Parameter aktif, tetapi pembaruan analisis otomatis tertunda. Jalankan Hitung ulang secara manual.');
        }

        return back()->with('success', 'Parameter aktif dan hasil analisis sudah diperbarui otomatis.');
    }

    /**
     * Menampilkan simulasi uji sensitivitas klasifikasi FSN pada ambang Fast 40%, 50%, dan 60% untuk snapshot terbaru.
     */
    public function sensitivity(InventoryAnalysis $analysis): View
    {
        $run = $analysis->latest();
        $thresholds = [40, 50, 60];
        $distribution = array_fill_keys($thresholds, array_fill_keys(array_keys(InventoryLabels::FSN), 0));
        $changes = [];
        if ($run) {
            foreach ($run->results()->whereHas('medicine', fn ($q) => $q->where('active', true))->with('medicine')->lazyById(100) as $result) {
                $m = $result->metrics['fsn'];
                $categories = [];
                foreach ($thresholds as $threshold) {
                    $class = InventoryRules::fsn($m['t'], $m['h'], $m['f'], $run->parameter->minimum_available,
                        $threshold, $result->metrics['quality'])['category'];
                    $distribution[$threshold][$class]++;
                    $categories[] = $class;
                }
                if (count(array_unique($categories)) > 1) {
                    $changes[] = ['medicine' => $result->medicine, 'rate' => $m['fr'], 'categories' => $categories];
                }
            }
        }

        return view('analysis.sensitivity', compact('run', 'thresholds', 'distribution', 'changes'));
    }

    /**
     * Menampilkan log audit aktivitas pengguna dengan filter jenis aksi, aktor, dan DataTables server-side (`dt=1`).
     */
    public function audit(Request $request): View|JsonResponse
    {
        $data = $request->validate(['q' => 'nullable|string|max:100', 'user_id' => 'nullable|integer']);
        $baseQuery = AuditLog::query();
        $entries = AuditLog::with('user')
            ->when($data['q'] ?? null, fn ($query, $q) => $query->where('action', 'like', '%'.$q.'%'))
            ->when($data['user_id'] ?? null, fn ($query, $userId) => $query->where('user_id', $userId));

        if ($request->boolean('dt')) {
            return ServerDataTable::respond(
                $request,
                $baseQuery,
                $entries,
                [
                    0 => 'created_at',
                    1 => fn ($q, $dir) => $q->orderBy(User::select('name')->whereColumn('users.id', 'audit_logs.user_id'), $dir),
                    2 => 'action',
                    3 => 'subject',
                ],
                fn ($q, string $term) => $q->where(fn ($sub) => $sub->where('action', 'like', '%'.$term.'%')
                    ->orWhere('subject', 'like', '%'.$term.'%')
                    ->orWhereHas('user', fn ($usr) => $usr->where('name', 'like', '%'.$term.'%'))),
                function (AuditLog $entry): array {
                    $changes = $entry->changes
                        ? '<details><summary>Rincian</summary><pre class="audit-json">'.ServerDataTable::esc(json_encode($entry->changes, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)).'</pre></details>'
                        : '—';

                    return [
                        ServerDataTable::esc($entry->created_at->format('d/m/Y H:i')),
                        ServerDataTable::esc($entry->user?->name ?? 'Sistem'),
                        ServerDataTable::esc($entry->action),
                        ServerDataTable::esc($entry->subject),
                        $changes,
                    ];
                },
                fn ($q) => $q->latest('id'),
            );
        }

        return view('analysis.audit', [
            'entries' => $entries->latest('id')->paginate(20)->withQueryString(),
            'totalCount' => $baseQuery->count(),
            'users' => User::orderBy('name')->get(['id', 'name', 'username']),
        ]);
    }
}
