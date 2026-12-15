@php($user = auth()->user())
@php($links = $user->isSupplier()
    ? ['portal.orders.index'=>['My orders','clipboard']]
    : ['dashboard'=>['Dashboard','dashboard'],'products.index'=>['Products','box'],'stocks.index'=>['Stock','stock'],'suppliers.index'=>['Suppliers','truck'],'supplier-orders.index'=>['Orders','clipboard']])
<aside class="sidebar" id="sidebar" aria-label="Main navigation"><a class="brand" href="{{ route('home') }}"><img class="brand-logo" src="{{ asset('images/he-she-logo.jpg') }}" alt=""><span><strong>He &amp; She Coffee VendorSync</strong><small>{{ $user->isSupplier() ? 'Supplier portal' : 'Smart Inventory & Supplier Management' }}</small></span></a><nav class="navigation" aria-label="Modules">
@foreach ($links as $route => [$label,$icon])
@php($active = request()->routeIs($route === 'dashboard' ? 'dashboard' : preg_replace('/\.index$/', '', $route).'.*'))
<a href="{{ route($route) }}" class="{{ $active ? 'active' : '' }}" @if($active) aria-current="page" @endif><span data-icon="{{ $icon }}"></span>{{ $label }}</a>
@endforeach</nav><div class="sidebar-footer account"><span class="avatar">{{ strtoupper(mb_substr($user->name,0,1)) }}</span><div><strong>{{ $user->name }}</strong><small>{{ $user->isSupplier() ? ($user->supplier?->name ?? 'Supplier') : \App\Models\User::ROLES[$user->role] ?? 'Staff' }}</small></div><form method="POST" action="{{ route('logout') }}">@csrf<button class="icon-button" title="Sign out" aria-label="Sign out"><span data-icon="logout"></span></button></form></div></aside>
