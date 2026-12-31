@php $department ??= null; @endphp
<form method="POST" action="{{ $department ? route('departments.update', $department) : route('departments.store') }}" class="space-y-4">
    @csrf
    @if ($department) @method('PUT') @endif
    <x-input label="Name" name="name" :value="$department?->name" required />
    <div class="grid grid-cols-[auto_1fr] items-end gap-3">
        <div><label class="label" for="color">Colour</label><input type="color" id="color" name="color" value="{{ old('color', $department?->color ?? '#16C7D9') }}" class="h-10 w-14 cursor-pointer rounded-lg border border-brand-200"></div>
        <x-select label="Department manager" name="head_user_id" :options="$people" :selected="$department?->head_user_id" placeholder="Not set" />
    </div>
    <x-textarea label="Description" name="description" :value="$department?->description" rows="2" />
    <div class="flex justify-end"><button class="btn-primary">{{ $department ? 'Save' : 'Create department' }}</button></div>
</form>
