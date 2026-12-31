<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('documents.index', [
            'company' => Document::query()->whereNull('user_id')->with('uploader:id,name')->latest()->get(),
            'mine' => Document::query()->where('user_id', $user->id)->latest()->get(),
            'employeeDocs' => $user->isAdmin()
                ? Document::query()->whereNotNull('user_id')->with('user:id,name,avatar_path')->when($request->integer('user'), fn ($q, $id) => $q->where('user_id', $id))->latest()->paginate(15)->withQueryString()
                : null,
            'expiring' => $user->isAdmin() ? Document::query()->with('user:id,name')->whereNotNull('expires_on')->whereDate('expires_on', '<=', today()->addDays(30))->orderBy('expires_on')->get() : collect(),
            'people' => $user->isAdmin() ? User::query()->active()->orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(Document::CATEGORIES))],
            'file' => ['required', 'file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png,txt'],
            'scope' => ['required', 'in:company,mine,employee'],
            'user_id' => ['nullable', 'required_if:scope,employee', 'exists:users,id'],
            'expires_on' => ['nullable', 'date'],
        ]);

        if ($data['scope'] !== 'mine') {
            abort_unless($user->isAdmin(), 403);
        }

        $file = $request->file('file');
        $document = Document::query()->create([
            'title' => $data['title'],
            'category' => $data['category'],
            'user_id' => match ($data['scope']) {
                'company' => null,
                'mine' => $user->id,
                'employee' => $data['user_id'],
            },
            'uploaded_by' => $user->id,
            'file_path' => $file->store('documents'),
            'original_name' => $file->getClientOriginalName(),
            'size' => $file->getSize(),
            'expires_on' => $data['expires_on'] ?? null,
        ]);

        ActivityLog::record('document.uploaded', $document);

        return back()->with('success', 'Document uploaded.');
    }

    public function download(Request $request, Document $document): StreamedResponse
    {
        $user = $request->user();
        $allowed = $document->user_id === null || $document->user_id === $user->id || ($document->user && $user->canManage($document->user));
        abort_unless($allowed, 403);

        return Storage::download($document->file_path, $document->original_name);
    }

    public function destroy(Request $request, Document $document): RedirectResponse
    {
        abort_unless($request->user()->isAdmin() || $document->uploaded_by === $request->user()->id, 403);
        Storage::delete($document->file_path);
        $document->delete();

        return back()->with('success', 'Document deleted.');
    }
}
