@props(['value'])
<span class="badge {{ in_array($value,['low','draft','ordered','partially_received']) ? 'low' : (in_array($value,['out','inactive','cancelled']) ? 'out' : '') }}">{{ ['in-stock'=>'In Stock','out'=>'Out of Stock','low'=>'Low Stock','draft'=>'Pending','ordered'=>'Pending','received'=>'Delivered','partially_received'=>'Pending (part received)'][$value] ?? ucfirst($value) }}</span>
