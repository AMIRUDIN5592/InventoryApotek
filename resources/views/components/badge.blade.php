@props(['value', 'label' => null])
<span {{ $attributes->class(['badge', 'badge-'.($value ?? 'muted')]) }}><i aria-hidden="true"></i>{{ $label ?? \App\Services\InventoryLabels::label($value) }}</span>
