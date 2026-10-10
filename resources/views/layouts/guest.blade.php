<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | VendorSync</title>
    <link rel="stylesheet" href="{{ asset('css/vendorsync.css') }}">
</head>
<body class="simple-auth">
    <main class="simple-auth-main">
        <a class="simple-auth-brand" href="{{ route('home') }}">
            <span class="simple-auth-mark" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m12 3 9 5v9l-9 5-9-5V8zM3 8l9 5 9-5M12 13v9M7 5.8l9 5"/></svg></span>
            <span>VendorSync<small>Stock &amp; Supplier Management</small></span>
        </a>
        <section class="simple-auth-card" aria-label="@yield('title')">
            @include('partials.messages')
            @yield('content')
        </section>
    </main>
</body>
</html>
