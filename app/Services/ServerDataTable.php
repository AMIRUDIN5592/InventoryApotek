<?php

namespace App\Services;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Layanan pembantu DataTables 2 Server-Side untuk menghasilkan respons JSON standar
 * (`draw`, `recordsTotal`, `recordsFiltered`, `data`) beserta helper rendering HTML yang aman dari XSS.
 */
class ServerDataTable
{
    /**
     * Memproses parameter paginasi, pencarian, dan pengurutan dari request DataTables server-side
     * menggunakan daftar kolom urutan tervalidasi (allowlist) agar aman dari SQL injection.
     *
     * @param  array<int, string|Closure(Builder, string): void|null>  $orderable
     * @param  Closure(Builder, string): void|null  $searchable
     * @param  Closure(mixed): array<int, string>  $rowMapper
     * @param  Closure(Builder): void|null  $defaultOrder
     */
    public static function respond(
        Request $request,
        Builder|Relation|null $baseQuery,
        Builder|Relation|null $filteredQuery,
        array $orderable,
        ?Closure $searchable,
        Closure $rowMapper,
        ?Closure $defaultOrder = null,
    ): JsonResponse {
        $draw = max(1, $request->integer('draw', 1));
        if ($baseQuery === null || $filteredQuery === null) {
            return response()->json([
                'draw' => $draw,
                'recordsTotal' => 0,
                'recordsFiltered' => 0,
                'data' => [],
            ]);
        }

        $start = max(0, $request->integer('start', 0));
        $length = $request->integer('length', 15);
        $length = $length <= 0 ? 15 : min($length, 200);

        $recordsTotal = (clone $baseQuery)->toBase()->getCountForPagination();

        $search = self::searchTerm($request);
        if ($search !== '' && $searchable !== null) {
            $searchable($filteredQuery, $search);
        }

        $recordsFiltered = (clone $filteredQuery)->toBase()->getCountForPagination();

        $orderColumnIndex = data_get($request->input('order'), '0.column');
        $orderDir = strtolower((string) data_get($request->input('order'), '0.dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $ordered = false;

        if ($orderColumnIndex !== null && array_key_exists((int) $orderColumnIndex, $orderable)) {
            $spec = $orderable[(int) $orderColumnIndex];
            if ($spec instanceof Closure) {
                $filteredQuery->reorder();
                $spec($filteredQuery, $orderDir);
                $ordered = true;
            } elseif (is_string($spec) && $spec !== '') {
                $filteredQuery->reorder($spec, $orderDir);
                $ordered = true;
            }
        }

        if (! $ordered && $defaultOrder !== null) {
            $defaultOrder($filteredQuery);
        }

        $rows = $filteredQuery->offset($start)->limit($length)->get();

        return response()->json([
            'draw' => $draw,
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows->map($rowMapper)->values()->all(),
        ]);
    }

    public static function searchTerm(Request $request): string
    {
        $value = $request->input('search.value');

        return is_string($value) ? trim($value) : '';
    }

    /**
     * Merender komponen HTML badge status yang identik dengan Blade `<x-badge>`.
     */
    public static function badge(?string $value, ?string $label = null): string
    {
        $slug = e($value ?? 'muted');
        $text = e($label ?? InventoryLabels::label($value));

        return '<span class="badge badge-'.$slug.'"><i aria-hidden="true"></i>'.$text.'</span>';
    }

    /**
     * Meng-escape nilai menjadi teks HTML yang aman dari serangan XSS.
     */
    public static function esc(mixed $value): string
    {
        return e((string) ($value ?? ''));
    }

    /**
     * Merender tombol tautan ikon panah kanan (chevron) menuju halaman rincian baris.
     */
    public static function chevronLink(string $url, string $ariaLabel): string
    {
        return '<a class="icon-button" href="'.e($url).'" aria-label="'.e($ariaLabel).'"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></a>';
    }
}
