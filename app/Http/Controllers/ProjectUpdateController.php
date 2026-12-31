<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\ProjectUpdate;
use App\Notifications\HrNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Project members post what they did today and, optionally, move the project's progress and status.
 * One entry per person per project per day; it can be edited until the day ends.
 */
class ProjectUpdateController extends Controller
{
    public function store(Request $request, Project $project): RedirectResponse
    {
        $user = $request->user();
        $project->load('members:id');
        abort_unless($project->canBeUpdatedBy($user), 403, 'Only people on this project can post updates.');

        $data = $request->validate([
            'summary' => ['required', 'string', 'max:2000'],
            'hours' => ['nullable', 'numeric', 'between:0,24'],
            'progress' => ['nullable', 'integer', 'between:0,100'],
            'status' => ['nullable', Rule::in(Project::STATUSES)],
            'blockers' => ['nullable', 'string', 'max:1000'],
        ], [], ['summary' => 'what you did today']);

        if (($data['status'] ?? null) === 'completed') {
            $data['progress'] = 100;
        }

        $update = DB::transaction(function () use ($project, $user, $data) {
            $update = ProjectUpdate::query()
                ->where('project_id', $project->id)
                ->where('user_id', $user->id)
                ->whereDate('update_date', today())
                ->lockForUpdate()
                ->first() ?? new ProjectUpdate(['project_id' => $project->id, 'user_id' => $user->id, 'update_date' => today()]);

            $update->fill($data)->save();

            $project->update(array_filter([
                'reported_progress' => $data['progress'] ?? null,
                'status' => $data['status'] ?? null,
            ], fn ($value) => $value !== null));

            return $update;
        });

        ActivityLog::record('project.update_posted', $project, ['progress' => $data['progress'] ?? null, 'status' => $data['status'] ?? null]);

        if ($project->owner && ! $project->owner->is($user)) {
            $project->owner->notify(new HrNotification(
                ! empty($data['blockers']) ? "Blocker on {$project->name}" : "Update on {$project->name}",
                "{$user->name}: ".str($data['summary'])->limit(120),
                route('projects.show', $project).'#updates',
                ! empty($data['blockers']) ? 'warning' : 'folder',
            ));
        }

        return redirect()->to(route('projects.show', $project).'#updates')
            ->with('success', $update->wasRecentlyCreated ? 'Today\'s update posted.' : 'Today\'s update saved.');
    }
}
