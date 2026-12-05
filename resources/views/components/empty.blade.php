@props(['title' => 'Belum ada data', 'description' => null, 'icon' => 'box'])
<div class="empty"><span class="metric-icon"><x-icon :name="$icon" /></span><strong>{{ $title }}</strong>@if($description)<p>{{ $description }}</p>@endif{{ $slot }}</div>
