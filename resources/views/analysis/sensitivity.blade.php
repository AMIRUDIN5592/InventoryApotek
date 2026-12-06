@php use App\Services\InventoryLabels as L; @endphp
<x-layout title="Sensitivitas FSN" section="Analisis">
    <x-page-heading title="Sensitivitas FSN" description="Bandingkan kategori pada ambang 40%, 50%, dan 60% dengan histori yang sama.">
        <a class="button" href="{{ route('analysis.index', ['mode' => 'fsn']) }}">Kembali ke FSN</a>
    </x-page-heading>
    @if(!$run)<section class="panel"><x-empty title="Belum ada snapshot analisis" icon="layers"/></section>
    @else
        <div class="snapshot-bar"><span>Snapshot #{{ $run->id }}</span><span>{{ $run->start_on->format('d/m/Y') }}–{{ $run->end_on->format('d/m/Y') }} · Parameter v{{ $run->parameter_id }}</span></div>
        <div class="stack">
            <section class="panel"><div class="panel-heading"><div><h2>Distribusi per ambang</h2><p>Persentase Fast, Slow, dan Non-Moving dihitung dari item terklasifikasi.</p></div></div>
                <div class="table-wrap"><table data-dt-client="compact"><thead><tr><th>Ambang</th>@foreach(L::FSN as $name)<th class="numeric">{{ $name }}</th>@endforeach</tr></thead><tbody>
                @foreach($distribution as $threshold => $row)
                    @php $classified = $row['fast'] + $row['slow'] + $row['nonmoving']; @endphp
                    <tr><td>{{ $threshold }}%</td>@foreach($row as $key=>$count)<td class="numeric">{{ $count }}@if($key !== 'unclassified' && $classified)<small>{{ L::number($count / $classified * 100, 1) }}%</small>@endif</td>@endforeach</tr>
                @endforeach
                </tbody></table></div>
            </section>
            <section class="panel"><div class="panel-heading"><h2>Item yang berubah kategori</h2></div>
                @if(!$changes)<x-empty title="Tidak ada kategori yang berubah"/>
                @else<div class="table-wrap"><table data-dt-client="full" data-dt-length="15"><thead><tr><th>Obat</th><th class="numeric">FR</th>@foreach($thresholds as $threshold)<th>{{ $threshold }}%</th>@endforeach</tr></thead><tbody>
                @foreach($changes as $change)<tr><td>{{ $change['medicine']->name }}<small>{{ $change['medicine']->code }}</small></td><td class="numeric">{{ L::number($change['rate'], 2) }}%</td>@foreach($change['categories'] as $category)<td><x-badge :value="$category"/></td>@endforeach</tr>@endforeach
                </tbody></table></div>@endif
            </section>
        </div>
    @endif
</x-layout>
