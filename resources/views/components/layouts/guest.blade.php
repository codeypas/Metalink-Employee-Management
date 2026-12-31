@props(['title' => 'Sign in'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · MetaLink People</title>
    <link rel="icon" type="image/png" href="{{ asset('images/brand/favicon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white">
    <div class="grid min-h-screen lg:grid-cols-2">
        <div class="relative hidden overflow-hidden bg-gradient-to-br from-brand-800 via-brand-900 to-brand-950 lg:flex lg:flex-col lg:justify-between lg:p-12">
            <div class="pointer-events-none absolute -top-32 -right-32 size-[28rem] rounded-full bg-aqua-400/20 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-40 -left-24 size-[26rem] rounded-full bg-rust-500/20 blur-3xl"></div>
            <x-brand class="relative" />
            <div class="relative max-w-md">
                <h2 class="font-display text-4xl leading-tight font-semibold text-white">Your whole team, <span class="text-aqua-400">in one clear view.</span></h2>
                <p class="mt-4 text-brand-100">Time clock, schedules, time off, tasks and performance, connected to MetaLink Vision CRM.</p>
                <div class="mt-8 grid grid-cols-3 gap-3">
                    @foreach (['Clock in & breaks', 'Leave approvals', 'Live analytics'] as $feature)
                        <div class="rounded-xl border border-white/10 bg-white/5 px-3 py-3 text-xs font-medium text-brand-100">{{ $feature }}</div>
                    @endforeach
                </div>
            </div>
            <p class="relative text-xs text-brand-300">Smarter CRM. Clearer vision.</p>
        </div>
        <div class="flex items-center justify-center px-6 py-12">
            <div class="w-full max-w-sm">
                <x-brand :dark="false" class="mb-10 lg:hidden" />
                {{ $slot }}
            </div>
        </div>
    </div>
</body>
</html>
