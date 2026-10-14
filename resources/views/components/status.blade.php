@props(['value'])
@php($labels = ['in-stock'=>'In Stock','out'=>'Out of Stock','low'=>'Low Stock','requested'=>'Awaiting supplier','ordered'=>'Accepted · awaiting delivery','partially_received'=>'Partly delivered','received'=>'Delivered','draft'=>'Draft'])
<span class="badge {{ in_array($value,['low','requested','draft','partially_received']) ? 'low' : (in_array($value,['out','inactive','cancelled']) ? 'out' : ($value === 'ordered' ? 'info' : '')) }}">{{ $labels[$value] ?? ucfirst($value) }}</span>
