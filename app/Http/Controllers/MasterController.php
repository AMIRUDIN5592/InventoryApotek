<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Medicine;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\Audit;
use App\Services\InventoryAnalysis;
use App\Services\InventoryLabels;
use App\Services\ServerDataTable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Controller manajemen Master Data (Obat, Kategori, Satuan, Distributor),
 * konfirmasi cakupan histori obat, dan manajemen akun pengguna.
 */
class MasterController extends Controller
{
    /**
     * Menampilkan daftar master data per tab (`medicines`, `categories`, `units`, `suppliers`)
     * serta melayani respons JSON DataTables server-side saat parameter `dt=1` dikirim.
     */
    public function index(Request $request): View|JsonResponse
    {
        $section = $request->query('section', 'medicines');
        abort_unless(in_array($section, ['medicines', 'categories', 'units', 'suppliers'], true), 404);
        $baseQuery = $this->model($section)::query();
        $query = $this->model($section)::query();
        if ($section === 'medicines') {
            $query->with(['category', 'unit', 'supplier'])->withSum('batches as physical', 'balance');
            if ($request->filled('category_id')) {
                $query->where('category_id', $request->integer('category_id'));
            }
            if ($request->filled('supplier_id')) {
                $query->where('supplier_id', $request->integer('supplier_id'));
            }
        }
        if ($search = trim($request->string('q')->limit(120)->toString())) {
            $query->where(fn ($query) => $query->where('name', 'like', '%'.$search.'%')->orWhere('code', 'like', '%'.$search.'%'));
        }
        if (in_array($request->query('active'), ['0', '1'], true)) {
            $query->where('active', $request->boolean('active'));
        }

        if ($request->boolean('dt')) {
            $canMaster = $request->user()?->can('master') ?? false;
            $orderable = match ($section) {
                'medicines' => [
                    0 => 'code',
                    1 => 'name',
                    2 => fn ($q, $dir) => $q->orderBy(Category::select('name')->whereColumn('categories.id', 'medicines.category_id'), $dir),
                    3 => fn ($q, $dir) => $q->orderBy(Supplier::select('name')->whereColumn('suppliers.id', 'medicines.supplier_id'), $dir),
                    4 => 'physical',
                    5 => 'coverage_from',
                    6 => 'active',
                ],
                'suppliers' => [0 => 'code', 1 => 'name', 2 => 'contact', 3 => 'active'],
                default => [0 => 'code', 1 => 'name', 2 => 'active'],
            };

            return ServerDataTable::respond(
                $request,
                $baseQuery,
                $query,
                $orderable,
                function ($q, string $term) use ($section): void {
                    $q->where(function ($sub) use ($term, $section): void {
                        $sub->where('name', 'like', '%'.$term.'%')
                            ->orWhere('code', 'like', '%'.$term.'%');
                        if ($section === 'medicines') {
                            $sub->orWhere('strength', 'like', '%'.$term.'%')
                                ->orWhereHas('category', fn ($cat) => $cat->where('name', 'like', '%'.$term.'%'))
                                ->orWhereHas('supplier', fn ($sup) => $sup->where('name', 'like', '%'.$term.'%'));
                        } elseif ($section === 'suppliers') {
                            $sub->orWhere('contact', 'like', '%'.$term.'%');
                        }
                    });
                },
                function ($entry) use ($section, $canMaster): array {
                    $nameHtml = '<strong>'.ServerDataTable::esc($entry->name).'</strong>';
                    if ($section === 'medicines') {
                        $meta = collect([$entry->strength, $entry->form])->filter()->join(' · ');
                        if ($meta !== '') {
                            $nameHtml .= '<small>'.ServerDataTable::esc($meta).'</small>';
                        }
                    }
                    $actions = [];
                    if ($canMaster) {
                        $actions[] = '<a class="text-link" href="'.e(route('master.form', [$section, $entry->id])).'">Ubah</a>';
                    }
                    if ($section === 'medicines') {
                        $actions[] = '<a class="text-link" href="'.e(route('reports', ['medicine' => $entry->id])).'">Stok</a>';
                    }
                    $statusHtml = ServerDataTable::badge($entry->active ? 'eligible' : 'muted', $entry->active ? 'Aktif' : 'Nonaktif');
                    $actionHtml = implode(' ', $actions);

                    if ($section === 'medicines') {
                        return [
                            ServerDataTable::esc($entry->code),
                            $nameHtml,
                            ServerDataTable::esc($entry->category?->name ?? '—'),
                            ServerDataTable::esc($entry->supplier?->name ?? '—'),
                            InventoryLabels::number($entry->physical ?? 0).' <small>'.ServerDataTable::esc($entry->unit?->name ?? '').'</small>',
                            ServerDataTable::esc($entry->coverage_from?->format('d/m/Y') ?? 'Belum dikonfirmasi'),
                            $statusHtml,
                            $actionHtml,
                        ];
                    }
                    if ($section === 'suppliers') {
                        return [
                            ServerDataTable::esc($entry->code),
                            $nameHtml,
                            ServerDataTable::esc($entry->contact ?? '—'),
                            $statusHtml,
                            $actionHtml,
                        ];
                    }

                    return [
                        ServerDataTable::esc($entry->code),
                        $nameHtml,
                        $statusHtml,
                        $actionHtml,
                    ];
                },
                fn ($q) => $q->orderBy('name')->orderBy('id'),
            );
        }

        $totalCount = (clone $baseQuery)->toBase()->getCountForPagination();

        return view('master.index', [
            'section' => $section,
            'entries' => $query->orderBy('name')->orderBy('id')->paginate(15)->withQueryString(),
            'totalCount' => $totalCount,
            'categories' => $section === 'medicines' ? Category::orderBy('name')->get(['id', 'name']) : collect(),
            'suppliers' => $section === 'medicines' ? Supplier::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    /**
     * Menampilkan formulir tambah atau ubah data master sesuai section yang dipilih.
     */
    public function form(string $section, ?int $id = null): View
    {
        $model = $this->model($section);

        return view('master.form', [
            'section' => $section, 'entry' => $id ? $model::query()->findOrFail($id) : new $model,
            'categories' => Category::orderBy('name')->get(), 'units' => Unit::orderBy('name')->get(), 'suppliers' => Supplier::orderBy('name')->get(),
        ]);
    }

    /**
     * Memvalidasi dan menyimpan data master (termasuk sinkronisasi konversi satuan & distributor obat),
     * menaikkan nomor revisi obat, menyegarkan peringatan dini, serta mencatat log audit.
     */
    public function store(Request $request, string $section, ?int $id = null): RedirectResponse
    {
        $model = $this->model($section);
        $request->merge(['code' => Str::upper(trim($request->string('code')->toString()))]);
        $data = $request->validate([
            'code' => ['required', 'alpha_dash:ascii', 'max:40', Rule::unique((new $model)->getTable(), 'code')->ignore($id)],
            'name' => 'required|string|max:120', 'active' => 'required|boolean',
        ] + match ($section) {
            'medicines' => [
                'strength' => 'nullable|string|max:60', 'form' => 'required|string|max:60',
                'category_id' => 'required|exists:categories,id', 'unit_id' => 'required|exists:units,id', 'supplier_id' => 'nullable|exists:suppliers,id',
                'suppliers' => 'nullable|array|max:50', 'suppliers.*' => 'integer|distinct|exists:suppliers,id',
                'conversions' => 'nullable|array|max:100', 'conversions.*' => 'nullable|integer|min:1|max:1000000',
            ],
            'suppliers' => ['contact' => 'nullable|string|max:180'],
            default => [],
        });
        DB::transaction(function () use ($model, $id, $section, $data): void {
            $entry = $id ? $model::query()->lockForUpdate()->findOrFail($id) : new $model;
            $before = $entry->getAttributes();
            if ($section === 'medicines') {
                $conversions = array_filter($data['conversions'] ?? [], fn ($factor): bool => $factor !== null);
                $units = Unit::query()->whereIn('id', array_keys($conversions))->pluck('id')->all();
                if (count($units) !== count($conversions) || isset($conversions[$data['unit_id']])) {
                    throw ValidationException::withMessages(['conversions' => 'Pilih satuan konversi yang valid dan berbeda dari satuan dasar.']);
                }
                if ($entry->exists && (int) $data['unit_id'] !== $entry->unit_id && ($entry->batches()->exists()
                    || DB::table('purchase_lines')->where('medicine_id', $entry->id)->exists() || $entry->coverage_from)) {
                    throw ValidationException::withMessages(['unit_id' => 'Satuan dasar sudah digunakan pada histori item ini.']);
                }
                $suppliers = array_unique(array_filter([...($data['suppliers'] ?? []), $data['supplier_id'] ?? null]));
                $before['conversions'] = $entry->exists ? $entry->conversions()->pluck('medicine_units.factor', 'units.id')->all() : [];
                $before['suppliers'] = $entry->exists ? $entry->suppliers()->pluck('suppliers.id')->all() : [];
                $entry->fill(collect($data)->except(['conversions', 'suppliers'])->all())->save();
                $entry->conversions()->sync(array_map(fn ($factor) => ['factor' => $factor], $conversions));
                $entry->suppliers()->sync($suppliers);
                $entry->increment('revision');
                app(InventoryAnalysis::class)->refreshAlerts($entry);
            } else {
                $entry->fill($data)->save();
            }
            Audit::record('master.save', $section.':'.$entry->id, ['before' => $before, 'after' => $data]);
        }, 5);

        return redirect()->route('master.index', ['section' => $section])->with('success', 'Data master tersimpan.');
    }

    /**
     * Mengonfirmasi cakupan histori prospektif obat atau mencatat/menutup tanggal kekosongan histori (`history_gaps`).
     */
    public function coverage(Request $request, Medicine $medicine): RedirectResponse
    {
        $data = $request->validate(['source' => 'required|string|max:500', 'gap' => 'nullable|date_format:Y-m-d|before:today']);
        DB::transaction(function () use ($data, $medicine, $request): void {
            $medicine = Medicine::query()->lockForUpdate()->findOrFail($medicine->id);
            if (! empty($data['gap'])) {
                if ($request->boolean('resolve')) {
                    DB::table('history_gaps')->where(['medicine_id' => $medicine->id, 'day' => $data['gap']])->delete();
                } else {
                    DB::table('history_gaps')->updateOrInsert(['medicine_id' => $medicine->id, 'day' => $data['gap']], ['reason' => $data['source']]);
                }
                $medicine->increment('revision');
                Audit::record($request->boolean('resolve') ? 'history.gap_resolved' : 'history.gap', 'medicines:'.$medicine->id, $data);
            } else {
                if ($medicine->coverage_from) {
                    throw ValidationException::withMessages(['source' => 'Cakupan prospektif sudah ditetapkan.']);
                }
                $medicine->update(['coverage_from' => today()->addDay(), 'coverage_source' => $data['source']]);
                $medicine->increment('revision');
                Audit::record('history.coverage', 'medicines:'.$medicine->id, $data);
            }
            app(InventoryAnalysis::class)->refreshAlerts($medicine);
        }, 5);

        return back()->with('success', 'Status cakupan histori tersimpan.');
    }

    /**
     * Menampilkan daftar akun pengguna beserta formulir tambah/ubah akun,
     * dan melayani respons JSON DataTables server-side saat `dt=1`.
     */
    public function users(Request $request): View|JsonResponse
    {
        if ($request->boolean('dt')) {
            return ServerDataTable::respond(
                $request,
                User::query(),
                User::query(),
                [0 => 'name', 2 => 'active'],
                fn ($q, string $term) => $q->where(fn ($sub) => $sub->where('name', 'like', '%'.$term.'%')
                    ->orWhere('username', 'like', '%'.$term.'%')
                    ->orWhere('email', 'like', '%'.$term.'%')),
                fn (User $user): array => [
                    '<strong>'.ServerDataTable::esc($user->name).'</strong><small>'.ServerDataTable::esc($user->email).'</small>',
                    ServerDataTable::esc(collect($user->roles)->map(fn ($r) => InventoryLabels::label($r))->join(', ')),
                    ServerDataTable::badge($user->active ? 'eligible' : 'muted', $user->active ? 'Aktif' : 'Nonaktif'),
                    '<a class="text-link" href="'.e(route('users', ['edit' => $user->id])).'">Ubah</a>',
                ],
                fn ($q) => $q->orderBy('name')->orderBy('id'),
            );
        }

        return view('master.users', [
            'users' => User::orderBy('name')->orderBy('id')->paginate(15),
            'totalCount' => User::query()->count(),
            'entry' => $request->filled('edit') ? User::findOrFail($request->integer('edit')) : new User,
        ]);
    }

    /**
     * Menyimpan akun pengguna baru atau perubahan peran/kata sandi/status aktif,
     * sekaligus memutus sesi aktif jika akun dinonaktifkan atau kata sandi direset.
     */
    public function saveUser(Request $request): RedirectResponse
    {
        $id = $request->integer('id') ?: null;
        $request->merge(['username' => Str::lower($request->string('username')), 'email' => Str::lower($request->string('email'))]);
        $data = $request->validate([
            'name' => 'required|string|max:120', 'username' => ['required', 'alpha_dash:ascii', 'max:60', Rule::unique('users')->ignore($id)],
            'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($id)],
            'roles' => 'required|array|min:1|max:3', 'roles.*' => ['distinct', Rule::in(array_keys(InventoryLabels::ROLES))],
            'active' => 'required|boolean', 'password' => [$id ? 'nullable' : 'required', 'max:200', 'confirmed', Password::min(12)],
        ]);
        DB::transaction(function () use ($id, $request, $data): void {
            $user = $id ? User::query()->lockForUpdate()->findOrFail($id) : new User;
            if ($id === $request->user()->id && (! $data['active'] || ! in_array('admin', $data['roles'], true))) {
                throw ValidationException::withMessages(['roles' => 'Akun Anda perlu tetap aktif dengan peran admin.']);
            }
            $user->fill(collect($data)->except('password')->all());
            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }
            $user->save();
            if (! $user->active || ! empty($data['password'])) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
            Audit::record('users.save', 'users:'.$user->id, ['active' => $user->active, 'roles' => $user->roles, 'password_reset' => ! empty($data['password'])]);
        }, 5);

        return redirect()->route('users')->with('success', 'Akun tersimpan.');
    }

    /**
     * Memetakan nama section URL ke nama kelas model Eloquent terkait.
     *
     * @return class-string<Category|Medicine|Supplier|Unit>
     */
    private function model(string $section): string
    {
        return match ($section) {
            'medicines' => Medicine::class, 'categories' => Category::class, 'units' => Unit::class, 'suppliers' => Supplier::class,
            default => abort(404),
        };
    }
}
