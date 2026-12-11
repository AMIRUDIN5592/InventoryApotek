<?php

namespace App\Http\Controllers;

use App\Models\AnalysisResult;
use App\Models\AnalysisRun;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\MovementLine;
use App\Models\OpnameLine;
use App\Models\Parameter;
use App\Models\PurchaseLine;
use App\Services\Audit;
use App\Services\InventoryAnalysis;
use App\Services\InventoryLabels;
use App\Services\InventoryRules;
use App\Services\ServerDataTable;
use App\Services\StockHistory;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Controller pelaporan persediaan (8 jenis laporan operasional & analisis) beserta fitur ekspor CSV streaming.
 */
class ReportController extends Controller
{
    /** @var array<string, string> Daftar jenis laporan yang tersedia dan label tampilannya */
    public const REPORTS = ['stock' => 'Stok per tanggal', 'movement' => 'Mutasi dan kartu stok', 'opname' => 'Stock opname',
        'po' => 'Outstanding PO', 'minmax' => 'Min-Max Stock', 'fsn' => 'FSN Analysis', 'recommendation' => 'Rekomendasi', 'expiry' => 'Masa berlaku batch'];

    /**
     * Menampilkan halaman laporan persediaan sesuai jenis & filter aktif,
     * serta melayani respons JSON DataTables server-side saat `dt=1`.
     */
    public function index(Request $request, InventoryAnalysis $analysis): View|JsonResponse
    {
        [$type, $data, $query, $run] = $this->dataset($request, $analysis);

        if ($request->boolean('dt')) {
            return ServerDataTable::respond(
                $request,
                $query ? clone $query : null,
                $query,
                $this->orderable($type),
                $this->searchable($type),
                fn ($record): array => array_map(
                    fn ($cell): string => ServerDataTable::esc(is_float($cell) ? InventoryLabels::number($cell, 2) : ($cell ?? '—')),
                    $this->row($type, $record, $data),
                ),
            );
        }

        $totalCount = $query ? (clone $query)->toBase()->getCountForPagination() : 0;
        $page = $query?->paginate(20)->withQueryString();

        return view('reports.index', [
            'report' => $type, 'filters' => $data, 'rows' => $page?->map(fn ($row) => $this->row($type, $row, $data)) ?? collect(),
            'page' => $page, 'totalCount' => $totalCount, 'headers' => $this->headers($type), 'medicines' => Medicine::orderBy('name')->get(['id', 'code', 'name', 'coverage_from', 'coverage_source']),
            'run' => $run, 'stale' => $run ? $analysis->stale($run) : false,
        ]);
    }

    /**
     * Mengekspor dataset laporan aktif ke berkas CSV UTF-8 (dengan BOM & sanitasi formula injection) secara streaming.
     */
    public function export(Request $request, InventoryAnalysis $analysis): StreamedResponse
    {
        [$type, $data, $query, $run] = $this->dataset($request, $analysis);
        $search = ServerDataTable::searchTerm($request);
        if ($query && $search !== '') {
            $this->searchable($type)($query, $search);
            $data['search'] = $search;
        }
        Audit::record('report.export', 'reports:'.$type, $data);

        return response()->streamDownload(function () use ($type, $data, $query, $run): void {
            $out = fopen('php://output', 'wb');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Laporan', self::REPORTS[$type]], escape: '');
            fputcsv($out, ['Sumber', $run ? 'Snapshot '.$run->id : 'Ledger dan dokumen persediaan'], escape: '');
            fputcsv($out, ['Periode', $run ? $run->start_on->toDateString().' hingga '.$run->end_on->toDateString() : ($data['as_of'] ?? (($data['from'] ?? null) || ($data['to'] ?? null) ? ($data['from'] ?? 'Awal histori').' hingga '.($data['to'] ?? 'Tanggal terakhir') : 'Sesuai jenis laporan'))], escape: '');
            fputcsv($out, ['Diperbarui', $run ? $run->completed_at->toDateTimeString() : now()->toDateTimeString()], escape: '');
            fputcsv($out, ['Filter', json_encode($data, JSON_UNESCAPED_UNICODE)], escape: '');
            fputcsv($out, ['Data', config('inventory.simulation') ? 'SIMULASI' : 'Operasional'], escape: '');
            fputcsv($out, $this->headers($type), escape: '');
            foreach ($query?->lazy(100) ?? [] as $record) {
                $values = array_map(fn ($value) => is_string($value) && preg_match('/^[\s]*[=+@\-]/u', $value) ? "'".$value : $value, $this->row($type, $record, $data));
                fputcsv($out, $values, escape: '');
            }
            fclose($out);
        }, 'persediaan-'.$type.'-'.today()->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Memvalidasi filter permintaan dan membangun query dasar beserta metadata snapshot sesuai jenis laporan.
     *
     * @return array{0: string, 1: array<string, mixed>, 2: Builder|null, 3: AnalysisRun|null}
     */
    private function dataset(Request $request, InventoryAnalysis $analysis): array
    {
        $data = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(self::REPORTS))], 'medicine' => 'nullable|integer|exists:medicines,id',
            'as_of' => 'nullable|date_format:Y-m-d|before_or_equal:today', 'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
        ]);
        $type = $data['type'] ?? 'stock';
        $run = null;
        if (in_array($type, ['minmax', 'fsn', 'recommendation'], true)) {
            $run = $analysis->latest();
            $query = $run
                ? AnalysisResult::query()->where('analysis_run_id', $run->id)->whereHas('medicine', fn ($q) => $q->where('active', true))->with('medicine.unit')->when($data['medicine'] ?? null, fn ($query, $id) => $query->where('medicine_id', $id))->orderBy('id')
                : null;

            return [$type, $data, $query, $run];
        }
        if ($type === 'stock' && ($data['as_of'] ?? today()->toDateString()) !== today()->toDateString() && empty($data['medicine'])) {
            throw ValidationException::withMessages(['medicine' => 'Pilih satu obat untuk menelusuri saldo historis.']);
        }
        $filter = fn (Builder $query) => $query->when($data['medicine'] ?? null, fn ($query, $id) => $query->where('medicine_id', $id));
        $query = match ($type) {
            'stock' => Medicine::query()->with('unit')->withSum('batches as physical', 'balance')
                ->withSum(['batches as available' => fn ($query) => $query->where('status', 'eligible')->where('expires_on', '>=', today()->addDay()->toDateString())], 'balance')
                ->when($data['medicine'] ?? null, fn ($query, $id) => $query->whereKey($id))->orderBy('name')->orderBy('id'),
            'movement' => $filter(MovementLine::query())->with('medicine.unit', 'batch', 'movement.user', 'unit')->whereHas('movement', function ($query) use ($data): void {
                $query->where('status', 'posted')
                    ->when($data['from'] ?? null, fn ($query, $day) => $query->where('occurred_at', '>=', $day.' 00:00:00'))
                    ->when($data['to'] ?? null, fn ($query, $day) => $query->where('occurred_at', '<=', $day.' 23:59:59.999999'));
            })->latest('id'),
            'opname' => OpnameLine::query()->with('opname', 'batch.medicine.unit')
                ->when($data['medicine'] ?? null, fn ($query, $id) => $query->whereHas('batch', fn ($query) => $query->where('medicine_id', $id)))
                ->whereHas('opname', fn ($query) => $query->when($data['from'] ?? null, fn ($query, $day) => $query->where('cutoff', '>=', $day.' 00:00:00'))
                    ->when($data['to'] ?? null, fn ($query, $day) => $query->where('cutoff', '<=', $day.' 23:59:59.999999')))->latest('id'),
            'po' => $filter(PurchaseLine::query())->with('medicine.unit', 'purchaseOrder.supplier')->whereColumn('received', '<', 'quantity')
                ->whereHas('purchaseOrder', fn ($query) => $query->whereIn('status', ['sent', 'partial']))->latest('id'),
            'expiry' => $filter(Batch::query())->with('medicine.unit')->where('balance', '>', 0)->orderBy('expires_on')->orderBy('id'),
        };

        return [$type, $data, $query, null];
    }

    /**
     * Mengembalikan daftar judul kolom tabel & CSV sesuai jenis laporan.
     *
     * @return array<int, string>
     */
    private function headers(string $type): array
    {
        return match ($type) {
            'stock' => ['Kode', 'Obat', 'Fisik', 'Tersedia', 'Satuan dasar', 'Cakupan mulai'],
            'movement' => ['Waktu', 'Dokumen', 'Jenis', 'Obat / batch', 'Sebelum', 'Mutasi', 'Sesudah', 'Satuan dasar', 'Unit input / faktor', 'Aktor'],
            'opname' => ['Cutoff', 'Dokumen', 'Obat / batch', 'Sistem', 'Fisik', 'Selisih', 'Satuan dasar', 'Status'],
            'po' => ['Pesanan', 'Distributor', 'Obat', 'Dipesan', 'Diterima', 'Sisa', 'Satuan dasar', 'ETA', 'Status'],
            'minmax' => ['Obat', 'Satuan dasar', 'AS', 'OO', 'IP', 'SS', 'MIN', 'MAX', 'Q', 'Status'],
            'fsn' => ['Obat', 'H', 'F', 'T', 'FR (%)', 'Kategori', 'DNM', 'Alasan'],
            'recommendation' => ['Obat', 'Satuan dasar', 'Q', 'Status', 'Kategori FSN', 'Prioritas', 'Tindak lanjut'],
            'expiry' => ['Obat', 'Batch', 'Fisik', 'Satuan dasar', 'Kedaluwarsa', 'DTE', 'Peringatan', 'Kelayakan'],
        };
    }

    /**
     * Memetakan satu entitas model hasil query menjadi larik nilai sel tabel/CSV sesuai jenis laporan.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, mixed>
     */
    private function row(string $type, mixed $row, array $data): array
    {
        $label = InventoryLabels::label(...);

        return match ($type) {
            'stock' => $this->stockRow($row, $data['as_of'] ?? today()->toDateString()),
            'movement' => [$row->movement->occurred_at->format('d/m/Y H:i'), $row->movement->reference, $label($row->movement->type),
                $row->medicine->name.' / '.$row->batch->number, $row->balance_before, $row->delta, $row->balance_after, $row->medicine->unit->name,
                $row->unit->name.' × '.$row->factor, $row->movement->user->name],
            'opname' => [$row->opname->cutoff->format('d/m/Y H:i'), $row->opname->number, $row->batch->medicine->name.' / '.$row->batch->number,
                $row->system_balance, $row->physical_balance, $row->physical_balance - $row->system_balance, $row->batch->medicine->unit->name, $label($row->opname->status)],
            'po' => [$row->purchaseOrder->number, $row->purchaseOrder->supplier->name, $row->medicine->name, $row->quantity, $row->received,
                $row->quantity - $row->received, $row->medicine->unit->name, $row->purchaseOrder->eta?->format('d/m/Y'), $label($row->purchaseOrder->status)],
            'minmax' => [$row->medicine->name, $row->medicine->unit->name, $row->available, $row->outstanding, $row->position, $row->metrics['minmax']['ss'],
                $row->metrics['minmax']['min'], $row->metrics['minmax']['max'], $row->recommended, $label($row->stock_status)],
            'fsn' => [$row->medicine->name, $row->metrics['fsn']['h'], $row->metrics['fsn']['f'], $row->metrics['fsn']['t'], $row->metrics['fsn']['fr'],
                $label($row->fsn), $row->metrics['dnm'], $row->metrics['fsn']['reason']],
            'recommendation' => [$row->medicine->name, $row->medicine->unit->name, $row->recommended, $label($row->stock_status),
                $label($row->fsn), InventoryLabels::PRIORITY[$row->priority], $row->metrics['decision']['reason']],
            'expiry' => $this->expiryRow($row),
        };
    }

    /**
     * Menyusun baris laporan saldo stok (fisik & layak tersedia) pada tanggal hari ini atau tanggal historis tertentu.
     *
     * @return array<int, mixed>
     */
    private function stockRow(Medicine $medicine, string $date): array
    {
        $physical = $medicine->physical ?? 0;
        $mismatch = Batch::query()->where('medicine_id', $medicine->id)->whereRaw('balance <> (select coalesce(sum(delta), 0) from movement_lines where movement_lines.batch_id = batches.id)')->exists();
        $available = $medicine->coverage_from && ! $mismatch ? ($medicine->available ?? 0) : null;
        if ($date !== today()->toDateString()) {
            $day = CarbonImmutable::parse($date);
            $history = app(StockHistory::class)->collect($medicine, $day, $day);
            $physical = $history['complete'] ? $history['days'][$date]['physical'] : null;
            $available = $history['complete'] ? $history['days'][$date]['closing'] : null;
        }

        return [$medicine->code, $medicine->name, $physical, $available, $medicine->unit->name, $medicine->coverage_from?->format('d/m/Y')];
    }

    /**
     * Menyusun baris laporan masa berlaku batch termasuk perhitungan DTE dan kategori peringatannya.
     *
     * @return array<int, mixed>
     */
    private function expiryRow(Batch $batch): array
    {
        static $parameter;
        $parameter ??= Parameter::current();
        $dte = (int) today()->diffInDays($batch->expires_on, false);

        return [$batch->medicine->name, $batch->number, $batch->balance, $batch->medicine->unit->name, $batch->expires_on->format('d/m/Y'),
            $dte, InventoryLabels::DTE[InventoryRules::dte($dte, $parameter->dte_critical, $parameter->dte_high, $parameter->dte_early)], InventoryLabels::label($batch->status)];
    }

    /**
     * Memetakan indeks kolom yang dapat diurutkan pada DataTables server-side untuk setiap jenis laporan.
     *
     * @return array<int, string|\Closure(Builder, string): void|null>
     */
    private function orderable(string $type): array
    {
        return match ($type) {
            'stock' => [0 => 'code', 1 => 'name', 2 => 'physical', 3 => 'available', 5 => 'coverage_from'],
            'movement' => [0 => 'id', 4 => 'balance_before', 5 => 'delta', 6 => 'balance_after'],
            'opname' => [0 => 'id', 3 => 'system_balance', 4 => 'physical_balance'],
            'po' => [3 => 'quantity', 4 => 'received'],
            'minmax' => [2 => 'available', 3 => 'outstanding', 4 => 'position', 8 => 'recommended', 9 => 'stock_status'],
            'fsn' => [5 => 'fsn'],
            'recommendation' => [2 => 'recommended', 3 => 'stock_status', 4 => 'fsn', 5 => 'priority'],
            'expiry' => [1 => 'number', 2 => 'balance', 4 => 'expires_on', 5 => 'expires_on', 7 => 'status'],
            default => [],
        };
    }

    /**
     * Menghasilkan closure pencarian cepat DataTables server-side sesuai jenis laporan aktif.
     */
    private function searchable(string $type): \Closure
    {
        return function (Builder $query, string $term) use ($type): void {
            match ($type) {
                'stock' => $query->where(fn ($sub) => $sub->where('name', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%')),
                'movement' => $query->where(fn ($sub) => $sub->whereHas('medicine', fn ($m) => $m->where('name', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%'))
                    ->orWhereHas('batch', fn ($b) => $b->where('number', 'like', '%'.$term.'%'))
                    ->orWhereHas('movement', fn ($m) => $m->where('reference', 'like', '%'.$term.'%'))),
                'opname' => $query->where(fn ($sub) => $sub->whereHas('opname', fn ($o) => $o->where('number', 'like', '%'.$term.'%'))
                    ->orWhereHas('batch', fn ($b) => $b->where('number', 'like', '%'.$term.'%')->orWhereHas('medicine', fn ($m) => $m->where('name', 'like', '%'.$term.'%')))),
                'po' => $query->where(fn ($sub) => $sub->whereHas('medicine', fn ($m) => $m->where('name', 'like', '%'.$term.'%'))
                    ->orWhereHas('purchaseOrder', fn ($po) => $po->where('number', 'like', '%'.$term.'%')->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', '%'.$term.'%')))),
                'minmax', 'fsn', 'recommendation' => $query->whereHas('medicine', fn ($m) => $m->where('name', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%')),
                'expiry' => $query->where(fn ($sub) => $sub->where('number', 'like', '%'.$term.'%')
                    ->orWhereHas('medicine', fn ($m) => $m->where('name', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%'))),
                default => null,
            };
        };
    }
}
