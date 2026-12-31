<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The search box in the top bar: tasks, projects, documents and (for managers) people the user may open.
 */
class SearchController extends Controller
{
    private const LIMIT = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);
        $user = $request->user();
        $term = '%'.$data['q'].'%';

        $tasks = Task::query()
            ->when(
                $user->isManager(),
                fn ($query) => $query->whereIn('assignee_id', User::query()->managedBy($user)->select('id')),
                fn ($query) => $query->where('assignee_id', $user->id),
            )
            ->where('title', 'like', $term)->latest()->limit(self::LIMIT)->get(['id', 'title'])
            ->map(fn (Task $task) => $this->result('Task', $task->title, route('tasks.show', $task)));

        $projects = Project::query()->visibleTo($user)
            ->where('name', 'like', $term)->orderBy('name')->limit(self::LIMIT)->get(['id', 'name'])
            ->map(fn (Project $project) => $this->result('Project', $project->name, route('projects.show', $project)));

        $documents = Document::query()
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $user->id))
            ->where('title', 'like', $term)->latest()->limit(self::LIMIT)->get(['id', 'title'])
            ->map(fn (Document $document) => $this->result('Document', $document->title, route('documents.download', $document)));

        $people = $user->isManager()
            ? User::query()->active()->where('name', 'like', $term)->orderBy('name')->limit(self::LIMIT)->get(['id', 'name'])
                ->map(fn (User $person) => $this->result('Person', $person->name, route('people.show', $person)))
            : collect();

        return response()->json(['results' => collect([...$people, ...$tasks, ...$projects, ...$documents])]);
    }

    /**
     * @return array{type: string, title: string, url: string}
     */
    private function result(string $type, string $title, string $url): array
    {
        return ['type' => $type, 'title' => $title, 'url' => $url];
    }
}
