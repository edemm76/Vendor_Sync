<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | He &amp; She Coffee VendorSync</title>
    <link rel="icon" href="{{ asset('images/he-she-logo.jpg') }}">
    <link rel="stylesheet" href="{{ asset('css/vendorsync.css') }}">
</head>
<body class="simple-auth">
    <main class="simple-auth-main">
        <a class="simple-auth-brand" href="{{ route('home') }}">
            <img class="simple-auth-logo" src="{{ asset('images/he-she-logo.jpg') }}" alt="He &amp; She Coffee logo">
            <span>He &amp; She Coffee VendorSync<small>Precious moment in a cup</small></span>
        </a>
        <section class="simple-auth-card" aria-label="@yield('title')">
            @include('partials.messages')
            @yield('content')
        </section>
    </main>
</body>
</html>
