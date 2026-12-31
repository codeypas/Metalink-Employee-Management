<x-layouts.app title="My profile">
    <x-page-header title="My profile" subtitle="Keep your contact details up to date." />

    <div class="grid gap-6 xl:grid-cols-3">
        <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="card xl:col-span-2" x-data="{ preview: null }">
            @csrf @method('PUT')
            <div class="flex items-center gap-5 border-b border-brand-100 p-6">
                <template x-if="preview"><img :src="preview" class="size-20 rounded-full object-cover ring-2 ring-white"></template>
                <template x-if="!preview"><x-avatar :user="$user" size="xl" /></template>
                <div>
                    <p class="font-display text-xl font-semibold text-brand-900">{{ $user->name }}</p>
                    <p class="text-sm text-brand-600">{{ $user->job_title }} · {{ $user->department?->name ?? 'No department' }}</p>
                    <label class="btn-secondary btn-sm mt-2 cursor-pointer"><x-icon name="pencil" class="size-4" /> Change photo<input type="file" name="avatar" accept="image/*" class="sr-only" x-on:change="preview = URL.createObjectURL($event.target.files[0])"></label>
                    @error('avatar')<p class="mt-1 text-xs font-medium text-rust-600">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="grid gap-5 p-6 sm:grid-cols-2">
                <div><label class="label">Email</label><input class="input bg-brand-50" value="{{ $user->email }}" disabled></div>
                <div><label class="label">Employee ID</label><input class="input bg-brand-50" value="{{ $user->employee_code }}" disabled></div>
                <x-input label="Phone" name="phone" :value="$user->phone" />
                <x-input label="Emergency contact" name="emergency_contact" :value="$user->emergency_contact" placeholder="Name and phone" />
                <x-textarea label="Address" name="address" :value="$user->address" rows="2" class="sm:col-span-2" />
            </div>
            <div class="flex items-center justify-between border-t border-brand-100 px-6 py-4">
                <p class="text-xs text-brand-500">Name, email and job details are managed by HR.</p>
                <button class="btn-primary">Save profile</button>
            </div>
        </form>

        <form method="POST" action="{{ route('profile.password') }}" class="card self-start">
            @csrf @method('PUT')
            <div class="card-header"><h3 class="card-title">Change password</h3></div>
            <div class="space-y-4 p-6">
                <x-input label="Current password" name="current_password" type="password" autocomplete="current-password" required />
                <x-input label="New password" name="password" type="password" autocomplete="new-password" required hint="At least 10 characters, with letters and numbers" />
                <x-input label="Confirm new password" name="password_confirmation" type="password" autocomplete="new-password" required />
            </div>
            <div class="flex justify-end border-t border-brand-100 px-6 py-4"><button class="btn-teal">Update password</button></div>
        </form>
    </div>
</x-layouts.app>
