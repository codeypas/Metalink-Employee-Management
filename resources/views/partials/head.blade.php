{{-- Shared <head> for every layout. The app is private, so pages are kept out of search engines. --}}
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title }} · {{ config('app.name') }}</title>
<meta name="description" content="{{ $description ?? 'MetaLink People: attendance, rotas, time off, tasks and performance for MetaLink Vision teams.' }}">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#063F46">
<meta name="application-name" content="{{ config('app.name') }}">
<meta property="og:title" content="{{ $title }} · {{ config('app.name') }}">
<meta property="og:site_name" content="MetaLink Vision">
<meta property="og:type" content="website">
<link rel="icon" type="image/png" href="{{ asset('images/brand/favicon.png') }}">
<link rel="apple-touch-icon" href="{{ asset('images/brand/favicon-180.png') }}">
@vite(['resources/css/app.css', 'resources/js/app.js'])
