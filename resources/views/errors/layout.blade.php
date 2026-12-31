{{-- Self-contained error page: no session, database or build assets needed, so it renders even when those fail. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="/images/brand/favicon.png">
    <style>
        *{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f1f7f8;color:#063f46;font:16px/1.5 Inter,ui-sans-serif,system-ui,sans-serif;padding:24px}
        main{max-width:440px;text-align:center}img{height:48px;margin-bottom:28px}
        .code{font:600 14px/1 ui-monospace,monospace;letter-spacing:.2em;color:#c2412c}
        h1{font:600 28px/1.25 Poppins,ui-sans-serif,system-ui,sans-serif;margin:12px 0 8px}p{margin:0 0 28px;color:#38656b}
        a{display:inline-block;background:#c2412c;color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:10px 18px;border-radius:8px}a:hover{background:#a93623}
    </style>
</head>
<body>
    <main>
        <img src="/images/brand/logo-mark.png" alt="MetaLink Vision">
        <div class="code">ERROR @yield('code')</div>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <a href="{{ url('/') }}">Back to dashboard</a>
    </main>
</body>
</html>
