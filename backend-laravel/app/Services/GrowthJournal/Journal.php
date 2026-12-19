<?php

namespace App\Services\GrowthJournal;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class Journal
{
    public const OWNERS = ['ekip', 'codex', 'yazilimci'];

    public const STATUSES = ['acik', 'yapildi', 'iptal'];

    public const STORY_KINDS = ['yapildi', 'gozlem', 'karar', 'olcum'];

    public const DEVELOPER_NOTE = 'yazilimci_notu';

    public function tasks(array $filters): array
    {
        $closed = (bool) ($filters['kapali'] ?? false);
        $query = DB::table('growth_tasks as t')
            ->leftJoin('users as author', 'author.id', '=', 't.created_by')
            ->leftJoin('users as closer', 'closer.id', '=', 't.closed_by')
            ->select('t.id', 't.title', 't.detail', 't.owner', 't.status', 't.due_date as dueDate',
                't.done_date as doneDate', 't.done_note as doneNote', 't.created_at as createdAt',
                'author.first_name as createdFirstName', 'author.last_name as createdLastName',
                'closer.first_name as closedFirstName', 'closer.last_name as closedLastName')
            ->where('t.status', $closed ? '!=' : '=', 'acik')
            ->when(isset($filters['owner']), fn ($q) => $q->where('t.owner', $filters['owner']));
        $this->search($query, $filters['q'] ?? '', 't.title', 't.detail');
        if ($closed) {
            $query->orderByDesc('t.done_date');
        } else {
            $query->orderByRaw('t.due_date IS NULL')->orderBy('t.due_date');
        }

        return $this->page($query->orderByDesc('t.id'), $filters);
    }

    public function stories(array $filters): array
    {
        $query = DB::table('growth_stories as s')
            ->leftJoin('users as author', 'author.id', '=', 's.created_by')
            ->select('s.id', 's.entry_date as entryDate', 's.kind', 's.title', 's.body', 's.task_id as taskId',
                'author.first_name as createdFirstName', 'author.last_name as createdLastName')
            ->selectSub(DB::table('growth_story_comments')->selectRaw('count(*)')->whereColumn('story_id', 's.id'), 'commentCount')
            ->when(isset($filters['kind']), fn ($q) => $q->where('s.kind', $filters['kind']));
        $this->search($query, $filters['q'] ?? '', 's.title', 's.body');

        return $this->page($query->orderByDesc('s.entry_date')->orderByDesc('s.id'), $filters);
    }

    public function saveTask(User $actor, array $data, ?int $id = null): int
    {
        $values = [
            'title' => $data['title'], 'detail' => $data['detail'] ?? '', 'owner' => $data['owner'],
            'due_date' => $data['dueDate'] ?? null, 'updated_at' => now(),
        ];
        if ($id === null) {
            return DB::table('growth_tasks')->insertGetId($values + ['created_by' => $actor->id, 'created_at' => now()]);
        }
        $query = DB::table('growth_tasks')->where('id', $id);
        abort_unless($query->exists(), 404, 'Görev bulunamadı.');
        $query->update($values);

        return $id;
    }

    public function saveStory(User $actor, array $data, ?int $id = null): int
    {
        $values = [
            'title' => $data['title'], 'body' => $data['body'] ?? '', 'kind' => $data['kind'],
            'entry_date' => $data['entryDate'], 'updated_at' => now(),
        ];
        if ($id === null) {
            return DB::table('growth_stories')->insertGetId($values + ['created_by' => $actor->id, 'created_at' => now()]);
        }
        $story = DB::table('growth_stories')->where('id', $id);
        $current = $story->first();
        abort_unless($current, 404, 'Hikâye bulunamadı.');
        abort_if($current->task_id !== null, 409, 'Göreve bağlı hikâye görev akışından oluşturulur.');
        $story->update($values);

        return $id;
    }

    public function changeStatus(User $actor, int $id, string $status, ?string $note): array
    {
        return DB::transaction(function () use ($actor, $id, $status, $note): array {
            $task = DB::table('growth_tasks')->where('id', $id);
            $current = $task->lockForUpdate()->first();
            abort_unless($current, 404, 'Görev bulunamadı.');
            $completion = DB::table('growth_stories')->where('task_id', $id)->where('kind', 'yapildi');
            if ($current->status === $status) {
                return ['id' => $id, 'storyId' => $completion->value('id')];
            }

            $date = now()->toDateString();
            $open = $status === 'acik';
            $task->update([
                'status' => $status, 'done_date' => $open ? null : $date, 'done_note' => $open ? null : $note,
                'closed_by' => $open ? null : $actor->id, 'updated_at' => now(),
            ]);
            // Preserve a prior completion once it has been discussed.
            (clone $completion)->whereExists(fn ($q) => $q->selectRaw('1')->from('growth_story_comments')
                ->whereColumn('growth_story_comments.story_id', 'growth_stories.id'))->update(['task_id' => null]);
            $completion->delete();

            $storyId = $status === 'yapildi' ? $this->linkedStory($actor, $id, 'yapildi', $current->title, $note ?? '') : null;

            return ['id' => $id, 'storyId' => $storyId];
        }, 3);
    }

    public function comments(int $id, array $filters): array
    {
        abort_unless(DB::table('growth_stories')->where('id', $id)->exists(), 404, 'Hikâye bulunamadı.');
        $query = DB::table('growth_story_comments as c')->where('c.story_id', $id)
            ->leftJoin('users as author', 'author.id', '=', 'c.created_by')
            ->select('c.id', 'c.body', 'c.created_at as createdAt',
                'author.first_name as createdFirstName', 'author.last_name as createdLastName')
            ->orderByDesc('c.id');

        return $this->page($query, $filters);
    }

    public function comment(User $actor, int $id, string $body): int
    {
        return DB::transaction(function () use ($actor, $id, $body): int {
            $story = DB::table('growth_stories')->where('id', $id)->lockForUpdate()->first(['id']);
            abort_unless($story, 404, 'Hikâye bulunamadı.');

            return DB::table('growth_story_comments')->insertGetId([
                'story_id' => $id, 'body' => $body, 'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
    }

    public function developerNote(User $actor, string $title, string $note, ?string $dueDate): array
    {
        $key = hash('sha256', json_encode([$actor->id, $title, $note, $dueDate], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $title, $note, $dueDate, $key): array {
            DB::table('users')->where('id', $actor->id)->lockForUpdate()->first(['id']);
            $existing = DB::table('growth_tasks')->where('mcp_key', $key)->value('id');
            if ($existing !== null) {
                return ['id' => (int) $existing, 'storyId' => DB::table('growth_stories')->where('task_id', $existing)
                    ->where('kind', self::DEVELOPER_NOTE)->value('id'), 'created' => false];
            }

            $id = DB::table('growth_tasks')->insertGetId([
                'title' => $title, 'detail' => $note, 'due_date' => $dueDate, 'owner' => 'yazilimci', 'mcp_key' => $key,
                'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
            ]);

            return ['id' => $id, 'storyId' => $this->linkedStory($actor, $id, self::DEVELOPER_NOTE, $title, $note), 'created' => true];
        }, 3);
    }

    private function linkedStory(User $actor, int $taskId, string $kind, string $title, string $body): int
    {
        return DB::table('growth_stories')->insertGetId([
            'entry_date' => now()->toDateString(), 'kind' => $kind, 'title' => $title, 'body' => $body,
            'task_id' => $taskId, 'created_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function page(Builder $query, array $filters): array
    {
        $page = $query->paginate($filters['limit'] ?? 20, page: $filters['page'] ?? 1);

        return ['items' => $page->items(), 'total' => $page->total(), 'lastPage' => $page->lastPage()];
    }

    private function search(Builder $query, string $value, string $title, string $body): void
    {
        if ($value !== '') {
            $query->where(fn ($q) => $q->whereLike($title, "%{$value}%")->orWhereLike($body, "%{$value}%"));
        }
    }
}
