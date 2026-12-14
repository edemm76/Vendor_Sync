<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | VendorSync</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/vendorsync-logo.svg') }}">
    <link rel="stylesheet" href="{{ asset('css/vendorsync.css') }}">
</head>
<body class="simple-auth">
    <main class="simple-auth-main">
        <a class="simple-auth-brand" href="{{ route('home') }}">
            <img class="simple-auth-logo" src="{{ asset('images/vendorsync-logo.svg') }}" alt="VendorSync logo">
            <span>VendorSync<small>Smart Inventory &amp; Supplier Management</small></span>
        </a>
        <section class="simple-auth-card" aria-label="@yield('title')">
            @include('partials.messages')
            @yield('content')
        </section>
    </main>
</body>
</html>
