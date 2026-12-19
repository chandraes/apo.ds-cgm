<?php

namespace App\Http\Controllers;

use App\Models\GroupWa;
use App\Models\PesanWa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        $query = $this->query();
        if ($request->filled('before')) {
            $query->where('id', '<', $request->integer('before'));
        }
        if ($request->filled('search')) {
            $query->where('pesan', 'like', '%'.$request->input('search').'%');
        }
        $state = $request->input('state');
        $query->where(function (Builder $query) use ($request, $state): void {
            if (! $request->filled('channel') || $request->input('channel') === 'whatsapp') {
                $query->orWhere(fn (Builder $query) => $query->where('tujuan', '!=', '')
                    ->when($state, fn (Builder $query) => $query->where('status', $state === 'sent')));
            }
            if (! $request->filled('channel') || $request->input('channel') === 'telegram') {
                $query->orWhere(fn (Builder $query) => $state
                    ? $query->where('telegram_status', $state === 'sent')
                    : $query->whereNotNull('telegram_status'));
            }
        });
        $records = $query->limit(26)->get();
        $page = $records->take(25);

        return response()->json([
            'rows' => $page->map(fn (PesanWa $item): array => $this->row($item))->values(),
            'before' => $records->count() > 25 ? $page->last()->id : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function resend(Request $request, PesanWa $pesanWa): JsonResponse
    {
        $channel = $request->validate(['channel' => ['required', Rule::in(array_keys(PesanWa::CHANNELS))]])['channel'];
        abort_unless($pesanWa->state($channel) === 'failed', 409, 'Pesan sudah terkirim atau kanal tidak digunakan. Muat ulang histori.');
        $sent = $channel === 'whatsapp' ? $pesanWa->deliverWhatsApp() : $pesanWa->deliverTelegram();

        return response()->json(['success' => $sent, 'row' => $this->row($this->query()->findOrFail($pesanWa->id))]);
    }

    public function delete_sended(): JsonResponse
    {
        $count = PesanWa::where('status', 1)
            ->where(fn (Builder $query) => $query->whereNull('telegram_status')->orWhere('telegram_status', true))
            ->where(fn (Builder $query) => $query->where('tujuan', '!=', '')->orWhereNotNull('telegram_status'))
            ->delete();

        return response()->json(['count' => $count]);
    }

    private function query(): Builder
    {
        return PesanWa::select('pesan_was.*')->addSelect([
            'whatsapp_title' => GroupWa::select('group_id')->whereColumn('nama_group', 'pesan_was.tujuan')->limit(1),
            'whatsapp_category' => GroupWa::select('untuk')->whereColumn('nama_group', 'pesan_was.tujuan')->limit(1),
            'telegram_title' => GroupWa::select('telegram_title')->whereColumn('group_was.telegram_chat_id', 'pesan_was.telegram_chat_id')->limit(1),
            'telegram_category' => GroupWa::select('untuk')->whereColumn('group_was.telegram_chat_id', 'pesan_was.telegram_chat_id')->limit(1),
        ])->orderByDesc('id');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(PesanWa $item): array
    {
        $category = $item->whatsapp_category ?? $item->telegram_category;
        $row = [
            'id' => $item->id,
            'time' => $item->created_at?->format('d/m/Y H:i:s'),
            'category' => $category ? ucwords(str_replace('-', ' ', $category)) : null,
            'text' => $item->pesan,
            'url' => route('histori.resend', $item),
        ];
        foreach (PesanWa::CHANNELS as $channel => $label) {
            $state = $item->state($channel);
            $row[$channel] = $state ? [
                'state' => $state,
                'at' => $item->updated_at?->format('d/m/Y H:i:s'),
                'title' => $item->{$channel.'_title'},
                'target' => (string) ($channel === 'whatsapp' ? $item->tujuan : $item->telegram_chat_id),
                'retry' => $state === 'failed',
            ] : null;
        }

        return $row;
    }
}
