<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Asset;
use App\Models\User;
use App\Notifications\HrNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AssetController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('assets.index', [
            'assets' => $user->isAdmin()
                ? Asset::query()->with('holder:id,name,avatar_path')
                    ->when($request->input('status'), fn ($q, $status) => $q->where('status', $status))
                    ->when($request->input('category'), fn ($q, $category) => $q->where('category', $category))
                    ->when($request->input('q'), fn ($q, $term) => $q->where(fn ($inner) => $inner->where('name', 'like', "%{$term}%")->orWhere('asset_tag', 'like', "%{$term}%")->orWhere('serial_number', 'like', "%{$term}%")))
                    ->orderBy('asset_tag')->paginate(20)->withQueryString()
                : null,
            'mine' => Asset::query()->where('assigned_to', $user->id)->orderBy('name')->get(),
            'people' => User::query()->active()->orderBy('name')->pluck('name', 'id'),
            'summary' => $user->isAdmin() ? Asset::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status') : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $asset = Asset::query()->create($this->validated($request));
        $this->notifyHolder($asset);
        ActivityLog::record('asset.created', $asset);

        return back()->with('success', 'Asset added.');
    }

    public function update(Request $request, Asset $asset): RedirectResponse
    {
        $previousHolder = $asset->assigned_to;
        $asset->update($this->validated($request, $asset));

        if ($asset->assigned_to && $asset->assigned_to !== $previousHolder) {
            $this->notifyHolder($asset);
        }

        ActivityLog::record('asset.updated', $asset);

        return back()->with('success', 'Asset updated.');
    }

    public function destroy(Asset $asset): RedirectResponse
    {
        $asset->delete();

        return back()->with('success', 'Asset removed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Asset $asset = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'asset_tag' => ['required', 'string', 'max:50', Rule::unique('assets')->ignore($asset)],
            'category' => ['required', Rule::in(array_keys(Asset::CATEGORIES))],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'assigned_to' => ['nullable', 'exists:users,id'],
            'purchased_on' => ['nullable', 'date'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'condition' => ['required', 'in:new,good,fair,poor'],
            'status' => ['nullable', 'in:available,assigned,repair,retired'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! empty($data['assigned_to'])) {
            $data['status'] = 'assigned';
            $data['assigned_on'] = $asset?->assigned_to == $data['assigned_to'] ? $asset->assigned_on : today();
        } else {
            $data['status'] = in_array($data['status'] ?? null, ['repair', 'retired'], true) ? $data['status'] : 'available';
            $data['assigned_on'] = null;
        }

        return $data;
    }

    private function notifyHolder(Asset $asset): void
    {
        $asset->holder?->notify(new HrNotification('Asset assigned to you', "{$asset->name} ({$asset->asset_tag})", route('assets.index'), 'computer'));
    }
}
