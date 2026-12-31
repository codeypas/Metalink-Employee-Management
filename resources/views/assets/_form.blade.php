<form method="POST" :action="form.id ? '{{ url('assets') }}/' + form.id : '{{ route('assets.store') }}'" class="space-y-4">
    @csrf
    <template x-if="form.id"><input type="hidden" name="_method" value="PUT"></template>
    <div class="grid gap-3 sm:grid-cols-2">
        <div><label class="label">Name</label><input name="name" x-model="form.name" class="input" required placeholder='MacBook Pro 14"'></div>
        <div><label class="label">Asset tag</label><input name="asset_tag" x-model="form.asset_tag" class="input" required placeholder="MLV-LT-001"></div>
        <div><label class="label">Category</label><select name="category" x-model="form.category" class="input">@foreach (\App\Models\Asset::CATEGORIES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
        <div><label class="label">Serial number</label><input name="serial_number" x-model="form.serial_number" class="input"></div>
        <div><label class="label">Assigned to</label><select name="assigned_to" x-model="form.assigned_to" class="input"><option value="">Nobody (in storage)</option>@foreach ($people as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></div>
        <div><label class="label">Condition</label><select name="condition" x-model="form.condition" class="input">@foreach (['new' => 'New', 'good' => 'Good', 'fair' => 'Fair', 'poor' => 'Poor'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></div>
        <div><label class="label">Purchased</label><input type="date" name="purchased_on" x-model="form.purchased_on" class="input"></div>
        <div><label class="label">Cost</label><input type="number" step="0.01" min="0" name="cost" x-model="form.cost" class="input"></div>
        <div x-show="form.id"><label class="label">Status</label><select name="status" x-model="form.status" class="input"><option value="">Automatic</option><option value="available">Available</option><option value="assigned">Assigned</option><option value="repair">In repair</option><option value="retired">Retired</option></select></div>
    </div>
    <div><label class="label">Notes</label><textarea name="notes" x-model="form.notes" rows="2" class="input"></textarea></div>
    <div class="flex justify-end"><button class="btn-primary" x-text="form.id ? 'Save asset' : 'Add asset'"></button></div>
</form>
