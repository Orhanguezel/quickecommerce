<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\User;
use App\Services\GrowthJournal\Access;
use App\Services\GrowthJournal\Journal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class GrowthJournalController
{
    public function __construct(private Journal $journal) {}

    public function permissions(Request $request): JsonResponse
    {
        $permissions = Access::for($request->user());
        abort_unless($permissions['view'], 403);

        return response()->json($permissions + ['today' => now()->toDateString()]);
    }

    public function tasks(Request $request): JsonResponse
    {
        $this->actor($request, 'view');
        $filters = $request->validate($this->pagination() + [
            'kapali' => ['sometimes', 'boolean'], 'owner' => ['sometimes', Rule::in(Journal::OWNERS)],
        ]);

        return response()->json($this->journal->tasks($filters));
    }

    public function createTask(Request $request): JsonResponse
    {
        $actor = $this->actor($request, 'insert');

        return response()->json(['id' => $this->journal->saveTask($actor, $this->taskData($request))], 201);
    }

    public function updateTask(Request $request, int $id): JsonResponse
    {
        $actor = $this->actor($request, 'update');

        return response()->json(['id' => $this->journal->saveTask($actor, $this->taskData($request), $id)]);
    }

    public function status(Request $request, int $id): JsonResponse
    {
        $actor = $this->actor($request, 'update');
        $data = $request->validate([
            'status' => ['required', Rule::in(Journal::STATUSES)], 'note' => ['nullable', 'string', 'max:5000'],
        ]);

        return response()->json($this->journal->changeStatus($actor, $id, $data['status'], $data['note'] ?? null));
    }

    public function deleteTask(Request $request, int $id): JsonResponse
    {
        $this->actor($request, 'delete');
        abort_unless(DB::table('growth_tasks')->where('id', $id)->delete(), 404, 'Görev bulunamadı.');

        return response()->json(['id' => $id]);
    }

    public function stories(Request $request): JsonResponse
    {
        $this->actor($request, 'view');
        $filters = $request->validate($this->pagination() + [
            'kind' => ['sometimes', Rule::in([...Journal::STORY_KINDS, Journal::DEVELOPER_NOTE])],
        ]);

        return response()->json($this->journal->stories($filters));
    }

    public function createStory(Request $request): JsonResponse
    {
        $actor = $this->actor($request, 'insert');

        return response()->json(['id' => $this->journal->saveStory($actor, $this->storyData($request))], 201);
    }

    public function updateStory(Request $request, int $id): JsonResponse
    {
        $actor = $this->actor($request, 'update');

        return response()->json(['id' => $this->journal->saveStory($actor, $this->storyData($request), $id)]);
    }

    public function deleteStory(Request $request, int $id): JsonResponse
    {
        $this->actor($request, 'delete');
        $story = DB::table('growth_stories')->where('id', $id);
        $current = $story->first();
        abort_unless($current, 404, 'Hikâye bulunamadı.');
        abort_if($current->task_id !== null, 409, 'Göreve bağlı hikâye görev akışından oluşturulur.');
        $story->delete();

        return response()->json(['id' => $id]);
    }

    public function comments(Request $request, int $id): JsonResponse
    {
        $this->actor($request, 'view');

        return response()->json($this->journal->comments($id, $request->validate($this->pagination())));
    }

    public function createComment(Request $request, int $id): JsonResponse
    {
        $actor = $this->actor($request, 'insert');
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        return response()->json(['id' => $this->journal->comment($actor, $id, $data['body'])], 201);
    }

    private function actor(Request $request, string $action): User
    {
        $actor = $request->user();
        abort_unless(Access::for($actor)[$action], 403);

        return $actor;
    }

    private function pagination(): array
    {
        return [
            'q' => ['sometimes', 'string', 'max:100'], 'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }

    private function taskData(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:240'], 'detail' => ['nullable', 'string', 'max:5000'],
            'owner' => ['required', Rule::in(Journal::OWNERS)], 'dueDate' => ['nullable', 'date_format:Y-m-d'],
        ]);
    }

    private function storyData(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'min:2', 'max:240'], 'body' => ['nullable', 'string', 'max:20000'],
            'kind' => ['required', Rule::in(Journal::STORY_KINDS)], 'entryDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
    }
}
