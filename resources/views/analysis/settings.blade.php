<x-layout title="Parameter metode" section="Pengaturan">
    <x-page-heading title="Parameter metode" description="Kelola periode analisis, ambang FSN, lead time, dan tingkat peringatan DTE."/>
    <div class="split">
        <div class="stack">
            <section class="panel">
                <div class="panel-heading"><div><h2>Parameter aktif · v{{ $parameter->id }}</h2><p>Efektif {{ $parameter->effective_at->format('d/m/Y H:i') }} WIB</p></div><x-badge value="approved" label="Aktif"/></div>
                <div class="panel-body"><dl class="summary-grid">
                    @foreach(['Periode' => $parameter->period.' hari', 'Fast' => '≥ '.$parameter->fast_threshold.'%', 'H minimum' => $parameter->minimum_available.' hari', 'LT manual' => $parameter->manual_lead ? $parameter->manual_lead.' hari' : 'Belum ada', 'Cakupan R' => $parameter->review_days ?: 'LT', 'DTE kritis / tinggi / dini' => $parameter->dte_critical.' / '.$parameter->dte_high.' / '.$parameter->dte_early.' hari'] as $label=>$value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl></div>
            </section>
            <section class="panel"><div class="panel-heading"><h2>Riwayat versi</h2></div>
                <div class="table-wrap"><table data-dt-server="{{ route('settings') }}" data-dt-total="{{ $totalVersions }}" data-dt-filtered="{{ $versions->total() }}" data-dt-length="10"><thead><tr><th>Versi</th><th>Perubahan</th><th>Persetujuan</th><th data-orderable="false">Aksi</th></tr></thead><tbody>
                @foreach($versions as $version)
                    <tr><td>v{{ $version->id }}</td><td><strong>{{ $version->reason }}</strong><small>{{ $version->period }} hari · Fast {{ $version->fast_threshold }}% · H {{ $version->minimum_available }} · LT {{ $version->manual_lead ?? '—' }} · R {{ $version->review_days ?? 'LT' }} · DTE {{ $version->dte_critical }}/{{ $version->dte_high }}/{{ $version->dte_early }}</small></td>
                        <td><x-badge :value="$version->approved_at ? 'approved' : 'pending'"/><small>{{ $version->approver?->name }} {{ $version->effective_at?->format('d/m/Y H:i') }}</small></td><td>
                        @can('approve')@if(!$version->approved_at)<form method="post" action="{{ route('settings.approve', $version) }}">@csrf <button class="button primary">Setujui</button></form>@endif @endcan
                    </td></tr>
                @endforeach
                </tbody></table></div><div class="dt-laravel-pagination">{{ $versions->links() }}</div>
            </section>
        </div>
        @can('configure')
            <section class="panel panel-form"><div class="panel-heading"><div><h2>Ajukan versi baru</h2><p>Versi baru berlaku setelah persetujuan apoteker.</p></div></div>
                <form class="panel-body" method="post" action="{{ route('settings.store') }}" data-parameter-form data-busy>@csrf
                    <div class="live-hint" data-parameter-hint hidden></div>
                    <div class="form-grid">
                        @foreach(['period'=>['Periode (hari)',1,366,1], 'fast_threshold'=>['Ambang Fast (%)',0.01,100,0.01], 'minimum_available'=>['H minimum (hari)',1,366,1], 'manual_lead'=>['LT manual (hari)',0.001,365,0.001], 'review_days'=>['Cakupan R (hari)',0.001,365,0.001], 'dte_critical'=>['DTE kritis',1,730,1], 'dte_high'=>['DTE tinggi',1,730,1], 'dte_early'=>['DTE dini',1,730,1]] as $key => [$label,$min,$max,$step])
                            <label>{{ $label }}<input name="{{ $key }}" type="number" min="{{ $min }}" max="{{ $max }}" step="{{ $step }}" value="{{ old($key, $parameter->$key) }}" @required(!in_array($key, ['manual_lead','review_days']))></label>
                        @endforeach
                        <label class="full">Alasan usulan<textarea name="reason" maxlength="500" required>{{ old('reason') }}</textarea></label>
                    </div>
                    <div class="buttons"><button class="button primary">Ajukan parameter</button></div>
                </form>
            </section>
        @endcan
    </div>
</x-layout>
