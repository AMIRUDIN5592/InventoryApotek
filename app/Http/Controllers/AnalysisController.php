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
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AnalysisController extends Controller
{
    public function dashboard(InventoryAnalysis $analysis): View
    {
        $run = $analysis->latest();
        $query = $run?->results();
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

    public function index(Request $request, string $mode, InventoryAnalysis $analysis): View
    {
        abort_unless(in_array($mode, ['min-max', 'fsn', 'rekomendasi'], true), 404);
        $filters = $request->validate(['q' => 'nullable|string|max:120', 'run' => 'nullable|integer|exists:analysis_runs,id',
            'status' => ['nullable', Rule::in(array_keys(InventoryLabels::STOCK))], 'fsn' => ['nullable', Rule::in(array_keys(InventoryLabels::FSN))],
            'order' => 'nullable|in:priority,qty,name']);
        $latest = $analysis->latest();
        $run = isset($filters['run']) ? AnalysisRun::query()->whereIn('status', ['completed', 'superseded'])->findOrFail($filters['run']) : $latest;
        $query = AnalysisResult::query()->where('analysis_run_id', $run?->id)->with('medicine.unit')
            ->when($filters['q'] ?? null, fn ($query, $search) => $query->whereHas('medicine', fn ($medicine) => $medicine->where(fn ($medicine) => $medicine->where('name', 'like', '%'.$search.'%')->orWhere('code', 'like', '%'.$search.'%'))))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('stock_status', $status))
            ->when($filters['fsn'] ?? null, fn ($query, $fsn) => $query->where('fsn', $fsn));
        match ($filters['order'] ?? 'priority') {
            'qty' => $query->orderByDesc('recommended'),
            'name' => $query->orderBy(Medicine::select('name')->whereColumn('id', 'analysis_results.medicine_id')),
            default => $query->orderBy('priority')->orderByDesc('recommended'),
        };
        $distribution = $run?->results()->selectRaw('fsn, count(*) as total')->groupBy('fsn')->pluck('total', 'fsn') ?? collect();

        return view('analysis.index', ['mode' => $mode, 'run' => $run, 'entries' => $query->orderBy('id')->paginate(15)->withQueryString(),
            'distribution' => $distribution, 'stale' => $analysis->stale($run) || $run?->status === 'superseded',
            'runs' => AnalysisRun::whereIn('status', ['completed', 'superseded'])->latest('id')->limit(30)->get(),
        ]);
    }

    public function show(AnalysisResult $result, InventoryAnalysis $analysis): View
    {
        $result->load('medicine.unit', 'run.parameter', 'actions.user');
        abort_unless(in_array($result->run->status, ['completed', 'superseded'], true), 404);
        $orders = $analysis->activeLines($result->medicine)->with('purchaseOrder.supplier')->get();

        return view('analysis.show', ['result' => $result, 'orders' => $orders, 'current' => $analysis->isCurrent($result, $result->medicine)]);
    }

    public function calculate(Request $request, InventoryAnalysis $analysis): RedirectResponse
    {
        $analysis->run($request->user()->id, 'Perhitungan manual');

        return back()->with('success', 'Analisis persediaan selesai dihitung.');
    }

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

    public function alerts(Request $request): View
    {
        $data = $request->validate(['kind' => 'nullable|in:stock,expiry,quality', 'state' => 'nullable|in:active,resolved']);
        $alerts = InventoryAlert::with('medicine', 'batch')->latest('updated_at')->latest('id')
            ->when($data['kind'] ?? null, fn ($query, $kind) => $query->where('kind', $kind));
        ($data['state'] ?? 'active') === 'resolved' ? $alerts->whereNotNull('resolved_at') : $alerts->whereNull('resolved_at');

        return view('analysis.alerts', ['alerts' => $alerts->paginate(15)->withQueryString()]);
    }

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

    public function settings(): View
    {
        return view('analysis.settings', ['parameter' => Parameter::current(), 'versions' => Parameter::with('approver')->latest('id')->paginate(10)]);
    }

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

    public function approveParameter(Request $request, Parameter $parameter): RedirectResponse
    {
        DB::transaction(function () use ($parameter, $request): void {
            $parameter = Parameter::query()->lockForUpdate()->findOrFail($parameter->id);
            if ($parameter->approved_at) {
                throw ValidationException::withMessages(['reason' => 'Versi parameter sudah disetujui.']);
            }
            $parameter->update(['approved_by' => $request->user()->id, 'approved_at' => now(), 'effective_at' => now()]);
            Audit::record('parameter.approve', 'parameters:'.$parameter->id, $parameter->getAttributes());
        }, 5);

        return back()->with('success', 'Parameter aktif. Jalankan analisis untuk memperbarui hasil.');
    }

    public function sensitivity(InventoryAnalysis $analysis): View
    {
        $run = $analysis->latest();
        $thresholds = [40, 50, 60];
        $distribution = array_fill_keys($thresholds, array_fill_keys(array_keys(InventoryLabels::FSN), 0));
        $changes = [];
        if ($run) {
            foreach ($run->results()->with('medicine')->lazyById(100) as $result) {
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

    public function audit(Request $request): View
    {
        $data = $request->validate(['q' => 'nullable|string|max:100', 'user_id' => 'nullable|integer']);
        $entries = AuditLog::with('user')->latest('id')
            ->when($data['q'] ?? null, fn ($query, $q) => $query->where('action', 'like', '%'.$q.'%'))
            ->when($data['user_id'] ?? null, fn ($query, $userId) => $query->where('user_id', $userId));

        return view('analysis.audit', [
            'entries' => $entries->paginate(20)->withQueryString(),
            'users' => User::orderBy('name')->get(['id', 'name', 'username']),
        ]);
    }
}
