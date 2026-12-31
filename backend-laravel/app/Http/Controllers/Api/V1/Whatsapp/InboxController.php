<?php

namespace App\Http\Controllers\Api\V1\Whatsapp;

use App\Http\Controllers\Api\V1\Controller;
use App\Models\WhatsappConnection;
use App\Models\WhatsappMessage;
use App\Services\Whatsapp\WhatsappAiReply;
use App\Services\Whatsapp\WhatsappConsentService;
use App\Services\Whatsapp\WhatsappFollowup;
use App\Services\Whatsapp\WhatsappMessageRecorder;
use App\Services\Whatsapp\WhatsappPhone;
use App\Services\Whatsapp\WhatsappSender;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class InboxController extends Controller
{
    public function status()
    {
        $connection = WhatsappConnection::current();

        return response()->json([
            'configured' => $connection !== null,
            'connected' => (bool) ($connection?->subscribed && ($connection->health['connected'] ?? false)),
            'ready' => (bool) (config('whatsapp.enabled') && $connection?->subscribed
                && ($connection->health['connected'] ?? false)
                && ($connection->health['messaging_status'] ?? null) === 'AVAILABLE'
                && $connection->checked_at?->gte(now()->subMinutes(config('whatsapp.health_ttl_minutes')))),
            'phone' => $connection->health['display_phone_number'] ?? null,
            'ai_replies_enabled' => (bool) ($connection?->enabled && WhatsappAiReply::enabled()),
        ]);
    }

    public function index(Request $request)
    {
        $data = $request->validate([
            'view' => 'sometimes|in:all,unread,inbound,outbound',
            'search' => 'sometimes|string|max:80',
            'page' => 'sometimes|integer|min:1',
        ]);
        $connection = $this->connection();
        $threads = WhatsappMessage::query()->where('connection_id', $connection->id)->where('recipient', '<>', '')
            ->select(['id', 'recipient'])
            ->selectRaw("ROW_NUMBER() OVER (PARTITION BY recipient ORDER BY created_at DESC, id DESC) AS row_position")
            ->selectRaw("SUM(CASE WHEN direction = 'inbound' AND read_at IS NULL THEN 1 ELSE 0 END) OVER (PARTITION BY recipient) AS unread_count")
            ->selectRaw("MAX(CASE WHEN direction = 'inbound' THEN 1 ELSE 0 END) OVER (PARTITION BY recipient) AS has_inbound")
            ->selectRaw("MAX(CASE WHEN direction = 'outbound' THEN 1 ELSE 0 END) OVER (PARTITION BY recipient) AS has_outbound")
            ->selectRaw('MIN(customer_id) OVER (PARTITION BY recipient) AS first_customer, MAX(customer_id) OVER (PARTITION BY recipient) AS last_customer');

        $query = WhatsappMessage::query()
            ->joinSub($threads, 'threads', 'threads.id', '=', 'whatsapp_messages.id')
            ->leftJoin('customers', function ($join) {
                $join->on('customers.id', '=', 'threads.first_customer')
                    ->on('threads.first_customer', '=', 'threads.last_customer');
            })
            ->where('threads.row_position', 1);

        $search = trim($data['search'] ?? '');
        if ($search !== '') {
            $digits = preg_replace('/\D/', '', $search);
            if ($digits !== '' && preg_match('/^[+\d\s().-]+$/D', $search)) {
                $query->where('threads.recipient', 'like', '%'.$digits.'%');
            } else {
                foreach (preg_split('/\s+/u', $search, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                    $word = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($word));
                    $query->where(fn ($names) => $names
                        ->whereRaw("LOWER(customers.first_name) LIKE ? ESCAPE '!'", ['%'.$word.'%'])
                        ->orWhereRaw("LOWER(customers.last_name) LIKE ? ESCAPE '!'", ['%'.$word.'%']));
                }
            }
        }

        $counts = (clone $query)->toBase()->selectRaw(
            'COUNT(*) AS total, SUM(CASE WHEN threads.unread_count > 0 THEN 1 ELSE 0 END) AS unread, SUM(threads.has_inbound) AS inbound, SUM(threads.has_outbound) AS outbound'
        )->first();

        match ($data['view'] ?? 'all') {
            'unread' => $query->where('threads.unread_count', '>', 0),
            'inbound' => $query->where('threads.has_inbound', 1),
            'outbound' => $query->where('threads.has_outbound', 1),
            default => null,
        };

        $page = $query->select('whatsapp_messages.*', 'threads.unread_count', 'customers.first_name', 'customers.last_name')
            ->latest('whatsapp_messages.created_at')->orderByDesc('whatsapp_messages.id')->paginate(30);

        return response()->json([
            'data' => $page->getCollection()->map(fn (WhatsappMessage $message) => [
                'key' => hash_hmac('sha256', $connection->id.':'.$message->recipient, config('app.key')),
                'id' => $message->id,
                'name' => trim($message->first_name.' '.$message->last_name) ?: null,
                'phone' => WhatsappPhone::mask($message->recipient),
                'unread' => (int) $message->unread_count,
                'direction' => $message->direction,
                'status' => $message->status,
                'preview' => Str::limit($this->body($message), 128),
                'created_at' => $message->created_at,
            ]),
            'last_page' => $page->lastPage(),
            'counts' => [
                'all' => (int) $counts->total,
                'unread' => (int) $counts->unread,
                'inbound' => (int) $counts->inbound,
                'outbound' => (int) $counts->outbound,
            ],
        ]);
    }

    public function show(Request $request, string $id, WhatsappFollowup $followup, WhatsappConsentService $consents)
    {
        $data = $request->validate(['before' => 'sometimes|uuid']);
        $connection = $this->connection();
        $anchor = $this->anchor($connection, $id);
        $recipient = $anchor->recipient;
        $thread = $this->thread($anchor);
        $timeline = clone $thread;
        if (isset($data['before'])) {
            $cursor = (clone $thread)->findOrFail($data['before']);
            $this->before($timeline, $cursor);
        }
        $messages = $timeline->latest()->orderByDesc('id')->limit(51)->get();
        $latest = $messages->take(50);
        $incoming = $followup->latestInbound($connection, $recipient);
        $optedOut = $consents->blocked($recipient);
        $pause = app(WhatsappAiReply::class)->pause($anchor);
        if ($pause) {
            $pause['can_resume'] = !$optedOut && $connection->enabled && WhatsappAiReply::enabled()
                && $request->user()?->can('whatsapp.send');
        }
        $existing = $incoming && (clone $thread)->where('event_key', $followup->key($incoming))->exists();
        $template = $incoming && ! $optedOut && $request->user()->can('whatsapp.send')
            && (! $connection->pilot_mode || in_array($recipient, $connection->pilot_numbers ?? [], true))
            ? $followup->template($connection) : null;

        return response()->json([
            'data' => $latest->map(fn (WhatsappMessage $message) => [
                'id' => $message->id,
                'direction' => $message->direction,
                'status' => $message->status,
                'reason' => $message->reason,
                'created_at' => $message->provider_at ?? $message->created_at,
                'body' => $this->body($message),
                'attachment' => $this->attachment($message),
                'order_master_id' => $message->order_master_id,
                'unread' => $message->direction === 'inbound' && $message->read_at === null,
            ]),
            'before' => $messages->count() > 50 ? $latest->last()->id : null,
            'reply_to' => $incoming ? ['id' => $incoming->id, 'expires_at' => $incoming->provider_at->copy()->addHours(24)] : null,
            'opted_out' => $optedOut,
            'ai_pause' => $pause,
            'followup' => $template ? ['body' => $followup->body($template), 'queued' => $existing] : null,
        ]);
    }

    public function resumeAi(Request $request, string $id, WhatsappAiReply $ai)
    {
        $data = $request->validate(['version' => 'required|string|size:64']);
        $ai->resume($this->anchor($this->connection(), $id), $data['version'], 'user:'.$request->user()->id);

        return response()->noContent();
    }

    public function markSeen(Request $request, string $id)
    {
        $data = $request->validate(['ids' => 'required|array|max:50', 'ids.*' => 'required|uuid']);
        $this->thread($this->anchor($this->connection(), $id))->where('direction', 'inbound')
            ->whereNull('read_at')->whereIn('id', $data['ids'])->update(['read_at' => now()]);

        return response()->noContent();
    }

    public function sendFollowup(string $id, Request $request, WhatsappFollowup $followup, WhatsappSender $sender, WhatsappMessageRecorder $recorder)
    {
        $request->validate(['confirmed' => 'required|accepted']);
        $connection = $this->connection();
        $message = DB::transaction(function () use ($id, $request, $connection, $followup, $sender) {
            $current = WhatsappConnection::query()->lockForUpdate()->findOrFail($connection->id);
            $recipient = $this->anchor($current, $id)->recipient;
            $incoming = $followup->latestInbound($current, $recipient);
            abort_unless($incoming && $incoming->provider_at->lte(now()->subHours(24)), 422, 'Şablon için kapanmış bir müşteri yanıt penceresi gerekir.');
            $key = $followup->key($incoming);
            if ($existing = WhatsappMessage::where('event_key', $key)->first()) {
                return $existing;
            }
            $template = $followup->template($current);
            abort_unless($template, 422, 'Meta onaylı destek şablonu güncel değil veya bulunamadı.');
            $message = new WhatsappMessage([
                'id' => (string) Str::uuid(), 'connection_id' => $current->id, 'connection_version' => $current->version,
                'event_key' => $key, 'event_type' => WhatsappFollowup::EVENT, 'recipient' => $recipient,
                'template_name' => $template->name, 'payload' => ['parameters' => [], 'template_hash' => $template->content_hash, 'body' => $followup->body($template)],
                'status' => 'pending', 'expires_at' => now()->addMinutes(15), 'next_attempt_at' => now(),
                'actor_id' => $request->user()->id,
            ]);
            abort_if($sender->gate($message, $current) !== null, 422, 'Bağlantı veya alıcının gönderim koşulları uygun değil.');
            $message->save();

            return $message;
        });
        if ($message->wasRecentlyCreated) {
            $recorder->queue($message->id);
        }

        return response()->json(['existing' => ! $message->wasRecentlyCreated], 202);
    }

    private function connection(): WhatsappConnection
    {
        return WhatsappConnection::current() ?? abort(422, 'Önce WhatsApp hesabını bağlayın.');
    }

    private function anchor(WhatsappConnection $connection, string $id): WhatsappMessage
    {
        return WhatsappMessage::where('connection_id', $connection->id)->where('recipient', '<>', '')->findOrFail($id);
    }

    private function thread(WhatsappMessage $anchor): Builder
    {
        return WhatsappMessage::where('connection_id', $anchor->connection_id)->where('recipient', $anchor->recipient);
    }

    private function before(Builder $query, WhatsappMessage $cursor): void
    {
        $query->where(fn ($q) => $q->where('created_at', '<', $cursor->created_at)
            ->orWhere(fn ($same) => $same->where('created_at', $cursor->created_at)->where('id', '<', $cursor->id)));
    }

    private function body(WhatsappMessage $message): string
    {
        $payload = $message->payload;

        return data_get($payload, 'text.body') ?? $payload['body'] ?? $payload['caption']
            ?? data_get($payload, 'image.caption') ?? data_get($payload, 'document.caption')
            ?? $message->template_name ?? ($this->attachment($message) ? 'Dosya eki' : 'WhatsApp mesajı');
    }

    private function attachment(WhatsappMessage $message): ?string
    {
        $payload = $message->payload;
        $type = $payload['type'] ?? $payload['media_type'] ?? null;

        return in_array($type, ['image', 'document'], true)
            ? ($payload['filename'] ?? data_get($payload, 'document.filename') ?? ($type === 'image' ? 'Görsel' : 'Belge'))
            : null;
    }
}
