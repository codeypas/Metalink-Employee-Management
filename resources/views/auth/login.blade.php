<x-layouts.guest title="Sign in">
    <h1 class="font-display text-2xl font-semibold text-brand-900">Welcome back</h1>
    <p class="mt-1 text-sm text-brand-500">Sign in to MetaLink People with your work email.</p>

    <form method="POST" action="{{ route('login.store') }}" class="mt-8 space-y-5">
        @csrf
        <x-input label="Work email" name="email" type="email" autocomplete="email" required autofocus placeholder="you@metalink.vision" />
        <x-input label="Password" name="password" type="password" autocomplete="current-password" required />
        <label class="flex items-center gap-2 text-sm text-brand-600">
            <input type="checkbox" name="remember" class="size-4 rounded border-brand-300 text-rust-500 focus:ring-aqua-400"> Keep me signed in
        </label>
        <button class="btn-primary w-full py-2.5">Sign in <x-icon name="arrow-right" class="size-4" /></button>
    </form>

    <p class="mt-8 text-xs text-brand-400">Forgot your password? Ask HR to reset it from the People page.</p>
</x-layouts.guest>
