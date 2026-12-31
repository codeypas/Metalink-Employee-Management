<x-layouts.app :title="$person->exists ? 'Edit '.$person->name : 'Add employee'">
    <x-page-header :title="$person->exists ? 'Edit '.$person->name : 'Add employee'" :subtitle="$person->exists ? null : 'An employee ID is generated automatically if you leave it empty.'">
        <a href="{{ $person->exists ? route('people.show', $person) : route('people.index') }}" class="btn-ghost"><x-icon name="chevron-left" class="size-4" /> Back</a>
    </x-page-header>

    <form method="POST" action="{{ $person->exists ? route('people.update', $person) : route('people.store') }}" class="space-y-6">
        @csrf
        @if ($person->exists) @method('PUT') @endif

        <div class="card">
            <div class="card-header"><h3 class="card-title">Personal details</h3></div>
            <div class="grid gap-5 p-6 sm:grid-cols-2 lg:grid-cols-3">
                <x-input label="Full name" name="name" :value="$person->name" required />
                <x-input label="Work email" name="email" type="email" :value="$person->email" required />
                <x-input label="Phone" name="phone" :value="$person->phone" />
                <x-input label="Date of birth" name="birth_date" type="date" :value="$person->birth_date?->toDateString()" />
                <x-input label="Emergency contact" name="emergency_contact" :value="$person->emergency_contact" placeholder="Name and phone" class="lg:col-span-2" />
                <x-textarea label="Address" name="address" :value="$person->address" rows="2" class="sm:col-span-2 lg:col-span-3" />
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Job and access</h3></div>
            <div class="grid gap-5 p-6 sm:grid-cols-2 lg:grid-cols-3">
                <x-input label="Employee ID" name="employee_code" :value="$person->employee_code" placeholder="Auto, e.g. MLV-1001" />
                <x-input label="Job title" name="job_title" :value="$person->job_title" />
                <x-select label="Department" name="department_id" :options="$departments" :selected="$person->department_id" placeholder="No department" />
                <x-select label="Reports to" name="manager_id" :options="$managers->except($person->id)" :selected="$person->manager_id" placeholder="No manager" />
                <div x-data="{ role: @js(old('role', $person->role?->value ?? 'employee')), notes: @js(collect($roles)->mapWithKeys(fn ($label, $value) => [$value => \App\Enums\Role::from($value)->description()])) }">
                    <x-select label="Post (role)" name="role" :options="$roles" :selected="$person->role?->value" x-model="role" />
                    <p class="mt-1 text-xs text-brand-500" x-text="notes[role]"></p>
                </div>
                <x-select label="Status" name="status" :options="['active' => 'Active', 'inactive' => 'Inactive (cannot sign in)']" :selected="$person->status" />
                <x-input label="Join date" name="join_date" type="date" :value="$person->join_date?->toDateString() ?? today()->toDateString()" />
                <x-select label="Employment type" name="employment_type" :options="['full_time' => 'Full time', 'part_time' => 'Part time', 'contract' => 'Contract', 'intern' => 'Intern']" :selected="$person->employment_type" />
                <div class="grid grid-cols-2 gap-3">
                    <x-input label="Hours / week" name="contract_hours" type="number" min="1" max="80" :value="$person->contract_hours" />
                    <x-input label="Hourly rate" name="hourly_rate" type="number" step="0.01" min="0" :value="$person->hourly_rate" />
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Sign-in</h3></div>
            <div class="grid gap-5 p-6 sm:grid-cols-2">
                <x-input label="{{ $person->exists ? 'New password' : 'Password' }}" name="password" type="password" autocomplete="new-password" :hint="$person->exists ? 'Leave empty to keep the current password.' : 'Leave empty to generate a temporary password, shown once after saving.'" />
                @unless ($person->exists)
                    <label class="flex items-center gap-3 self-end rounded-xl border border-brand-100 px-4 py-3 text-sm text-brand-700">
                        <input type="checkbox" name="assign_onboarding" value="1" checked class="rounded border-brand-300 text-rust-500">
                        Assign the standard onboarding checklist
                    </label>
                @endunless
            </div>
        </div>

        <div class="flex justify-end gap-3">
            <a href="{{ $person->exists ? route('people.show', $person) : route('people.index') }}" class="btn-ghost">Cancel</a>
            <button class="btn-primary">{{ $person->exists ? 'Save changes' : 'Create employee' }}</button>
        </div>
    </form>
</x-layouts.app>
