<x-layout title="Detail pesanan" section="Purchase order">
    <x-page-heading :title="$order->number" :description="$order->supplier->name.' · Dibuat oleh '.$order->user->name"><x-badge :value="$order->status"/><a class="button" href="{{ route('purchase.index') }}">Kembali</a></x-page-heading>
    <div class="stack">
        <section class="panel"><div class="panel-heading"><h2>Rincian pesanan</h2></div>
            <div class="panel-body"><dl class="summary-grid"><div><dt>ETA</dt><dd>{{ $order->eta?->format('d/m/Y') ?? '—' }}</dd></div><div><dt>Tanggal kirim</dt><dd>{{ $order->sent_at?->format('d/m/Y H:i') ?? '—' }}</dd></div><div><dt>Alasan</dt><dd>{{ $order->reason }}</dd></div></dl></div>
            <div class="table-wrap"><table data-dt-client="full" data-dt-length="15"><thead><tr><th>Obat</th><th class="numeric">Q snapshot</th><th class="numeric">Dipesan</th><th class="numeric">Diterima</th><th class="numeric">Sisa</th><th class="numeric">OO aktif</th><th>Penerimaan pertama / lengkap</th><th data-orderable="false">Aksi</th></tr></thead><tbody>
            @foreach($order->lines as $line)
                @php $active = in_array($order->status, ['sent', 'partial'], true); $remaining = $line->quantity - $line->received; @endphp
                <tr><td><strong>{{ $line->medicine->name }}</strong><small>{{ $line->medicine->unit->name }}</small></td>
                    <td class="numeric">@if($line->analysisResult)<a href="{{ route('analysis.show', $line->analysisResult) }}">{{ $line->analysisResult->recommended }}</a>@else — @endif</td>
                    <td class="numeric">{{ $line->quantity }}</td><td class="numeric">{{ $line->received }}</td><td class="numeric">{{ $remaining }}</td><td class="numeric">{{ $active ? $remaining : 0 }}</td>
                    <td>{{ $line->first_received_at?->format('d/m/Y') ?? '—' }} / {{ $line->completed_at?->format('d/m/Y') ?? '—' }}</td><td>
                    @can('operate')@if($active && $remaining > 0)<a class="text-link" href="{{ route('inventory.form', ['type' => 'receipt', 'medicine' => $line->medicine_id, 'supplier' => $order->supplier_id, 'line' => $line->id, 'unit' => $line->medicine->unit_id]) }}">Catat penerimaan</a>@endif @endcan
                    </td>
                </tr>
            @endforeach
            </tbody></table></div>
        </section>
        @if(($order->status === 'approved' && auth()->user()->can('draft')) || (in_array($order->status, ['draft','approved','sent','partial'], true) && auth()->user()->can('approve')))
            <section class="panel panel-form"><div class="panel-heading"><h2>Tindakan pesanan</h2></div>
                <form class="panel-body" method="post" action="{{ route('purchase.transition', $order) }}" data-busy>@csrf
                    @can('approve')<label class="field">Alasan pembatalan<textarea name="reason" maxlength="500" placeholder="Isi bila membatalkan sisa pesanan.">{{ old('reason') }}</textarea></label>@endcan
                    <div class="buttons">
                        @if($order->status === 'draft')
                            @if(auth()->user()->can('approve') && auth()->user()->can('operate'))
                                <button class="button primary" name="action" value="approve_and_send"><x-icon name="check" :size="16"/> Setujui &amp; kirim sekarang</button>
                                <button class="button" name="action" value="approve">Setujui saja</button>
                            @elseif(auth()->user()->can('approve'))
                                <button class="button primary" name="action" value="approve">Setujui pesanan</button>
                            @endif
                        @endif
                        @if($order->status === 'approved')<button class="button primary" name="action" value="send">Tandai sudah dikirim</button>@endif
                        @can('approve')<button class="button danger" name="action" value="cancel" data-confirm="Batalkan pesanan ini?">Batalkan {{ in_array($order->status, ['sent','partial'], true) ? 'sisa pesanan' : 'pesanan' }}</button>@endcan
                    </div>
                </form>
            </section>
        @endif
    </div>
</x-layout>
