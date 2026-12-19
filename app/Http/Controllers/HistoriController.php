<?php

namespace App\Http\Controllers;

use App\Models\PesanWa;
use App\Services\NotificationDelivery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HistoriController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('histori.index', ['channels' => PesanWa::CHANNELS, 'states' => PesanWa::STATES]);
        }

        $request->validate([
            'before' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
            'channel' => ['nullable', 'string', Rule::in(array_keys(PesanWa::CHANNELS))],
            'state' => ['nullable', 'string', Rule::in(array_keys(PesanWa::STATES))],
        ]);
        $query = PesanWa::with('group')->orderByDesc('id');
        if ($request->filled('before')) {
            $query->where('id', '<', $request->integer('before'));
        }
        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';
            $query->where(function (Builder $query) use ($term): void {
                foreach (['pesan', 'category', 'tujuan', 'whatsapp_title', 'telegram_title', 'telegram_chat_id'] as $field) {
                    $query->orWhere($field, 'like', $term);
                }
            });
        }
        $columns = $request->filled('channel') ? [$request->input('channel')] : array_keys(PesanWa::CHANNELS);
        $query->where(function (Builder $query) use ($request, $columns): void {
            foreach ($columns as $channel) {
                if ($request->filled('state')) {
                    $query->orWhere($channel.'_state', $request->input('state'));
                } else {
                    $query->orWhereNotNull($channel.'_state');
                }
            }
        });
        $records = $query->limit(26)->get();
        $page = $records->take(25);

        return response()->json([
            'rows' => $page->map(fn (PesanWa $item): array => $this->row($item)),
            'before' => $records->count() > 25 ? $page->last()->id : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    /** @return array<string, mixed> */
    private function row(PesanWa $item): array
    {
        $row = [
            'id' => $item->id,
            'time' => $item->created_at?->format('d/m/Y H:i:s'),
            'category' => $item->category ? ucwords(str_replace('-', ' ', $item->category)) : null,
            'text' => $item->pesan,
            'attempts_url' => route('histori.attempts', $item),
            'url' => route('histori.resend', $item),
        ];
        foreach (PesanWa::CHANNELS as $channel => $label) {
            $state = $item->{$channel.'_state'};
            $row[$channel] = $state ? [
                'state' => $state,
                'at' => $item->{$channel.'_at'}?->format('d/m/Y H:i:s'),
                'next' => $item->{$channel.'_next_at'}?->format('d/m/Y H:i:s'),
                'reason' => $item->{$channel.'_reason'},
                'part' => $channel === 'telegram' && $item->telegram_parts > 1 ? $item->telegram_part.'/'.$item->telegram_parts : null,
                'attempts' => (int) $item->{$channel.'_attempts'},
                'title' => $item->{$channel.'_title'} ?? ($channel === 'whatsapp' && $item->group?->nama_group === $item->tujuan ? $item->group->group_id : null),
                'target' => (string) ($channel === 'whatsapp' ? $item->tujuan : $item->telegram_chat_id),
                'review' => $item->canReview($channel),
                'resend_unknown' => $item->canReview($channel) && $item->destinationActive($channel),
                'retry' => $item->retryAllowed($channel),
                'message_id' => $channel === 'telegram' ? $item->telegram_message_id : null,
            ] : null;
        }

        return $row;
    }

    public function attempts(PesanWa $pesanWa): JsonResponse
    {
        return response()->json(DB::table('notification_attempts')->where('pesan_wa_id', $pesanWa->id)
            ->orderByDesc('id')->get(['channel', 'attempt', 'part', 'outcome', 'attempted_at', 'reason', 'http_status', 'curl_errno', 'duration_ms', 'decision', 'operator_id', 'reviewed_at']))
            ->header('Cache-Control', 'private, no-store');
    }

    public function resend(Request $request, PesanWa $pesanWa, NotificationDelivery $delivery): JsonResponse
    {
        $data = $request->validate([
            'channel' => ['required', 'string', Rule::in(array_keys(PesanWa::CHANNELS))],
            'decision' => ['sometimes', 'string', Rule::in(['retry', 'missing', 'received'])],
            'confirmed' => ['exclude_unless:decision,missing,received', 'required', 'accepted'],
            'attempt' => ['required', 'integer', 'min:1'],
        ]);
        $success = $delivery->retry($pesanWa, $data['channel'], (int) $data['attempt'], $data['decision'] ?? 'retry', (int) $request->user()->getAuthIdentifier());

        return response()->json(['success' => $success, 'row' => $this->row($pesanWa->refresh())]);
    }

    public function delete_sended(): JsonResponse
    {
        $query = PesanWa::query();
        foreach (PesanWa::CHANNELS as $channel => $label) {
            $query->where(fn (Builder $q): Builder => $q->whereNull($channel.'_state')->orWhere($channel.'_state', 'sent'));
        }
        $count = $query->where(fn (Builder $q): Builder => $q->where('whatsapp_state', 'sent')->orWhere('telegram_state', 'sent'))->delete();

        return response()->json(['count' => $count]);
    }
}
