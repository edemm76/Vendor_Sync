<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>@yield('title', 'Dashboard') | VendorSync</title><link rel="icon" type="image/svg+xml" href="{{ asset('images/vendorsync-logo.svg') }}"><link rel="stylesheet" href="{{ asset('css/vendorsync.css') }}"><script src="{{ asset('js/vendorsync.js') }}" defer></script></head>
<body><a class="skip-link" href="#main">Skip to content</a>@include('layouts.sidebar')<div class="workspace">@include('layouts.navbar')<main id="main" tabindex="-1">@include('partials.messages')@yield('content')</main></div><dialog id="module-form-dialog" class="order-dialog module-form-dialog" aria-labelledby="module-form-title">
<div class="dialog-heading"><h2 id="module-form-title">Edit details</h2><button type="button" class="icon-button" data-close-dialog aria-label="Close">×</button></div>
<div id="module-form-content" aria-live="polite"></div>
</dialog></body></html>
