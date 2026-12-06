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
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class MasterController extends Controller
{
    public function index(Request $request): View
    {
        $section = $request->query('section', 'medicines');
        abort_unless(in_array($section, ['medicines', 'categories', 'units', 'suppliers'], true), 404);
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

        return view('master.index', [
            'section' => $section,
            'entries' => $query->orderBy('name')->orderBy('id')->paginate(15)->withQueryString(),
            'categories' => $section === 'medicines' ? Category::orderBy('name')->get(['id', 'name']) : collect(),
            'suppliers' => $section === 'medicines' ? Supplier::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function form(string $section, ?int $id = null): View
    {
        $model = $this->model($section);

        return view('master.form', [
            'section' => $section, 'entry' => $id ? $model::query()->findOrFail($id) : new $model,
            'categories' => Category::orderBy('name')->get(), 'units' => Unit::orderBy('name')->get(), 'suppliers' => Supplier::orderBy('name')->get(),
        ]);
    }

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

    public function users(): View
    {
        return view('master.users', ['users' => User::orderBy('name')->paginate(15), 'entry' => request('edit') ? User::findOrFail(request()->integer('edit')) : new User]);
    }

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

    private function model(string $section): string
    {
        return match ($section) {
            'medicines' => Medicine::class, 'categories' => Category::class, 'units' => Unit::class, 'suppliers' => Supplier::class,
            default => abort(404),
        };
    }
}
