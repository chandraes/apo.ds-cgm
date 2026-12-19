@extends('layouts.app')

@section('content')
@php
    $telegramReady = filled(config('services.telegram.token'));
    $channels = \App\Models\PesanWa::CHANNELS;
@endphp
<div class="container py-4 notification-settings">
    @include('swal')
    <nav aria-label="Lokasi halaman" class="small mb-2">
        <a href="{{ route('home') }}">Dashboard</a>
        <span aria-hidden="true" class="mx-1 text-muted">/</span>
        <a href="{{ route('pengaturan') }}">Pengaturan</a>
    </nav>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h4 fw-bold mb-0">Pengaturan notifikasi</h1>
        <button type="button" id="sync-groups" class="btn btn-outline-secondary btn-sm" @disabled(!$telegramReady)>
            <i class="fa fa-refresh me-1" aria-hidden="true"></i> Sinkronkan grup Telegram
        </button>
    </div>
    <section id="queue-monitor" class="border rounded bg-white px-3 py-2 mb-3" aria-labelledby="queue-title"
        data-url="{{ route('pengaturan.wa.monitor') }}">
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
            <h2 class="h6 fw-bold mb-0" id="queue-title">Antrean pengiriman</h2>
            <a class="group-action" href="{{ route('histori-pesan') }}">Lihat histori</a>
        </div>
        <div id="queue-status" class="small text-muted" role="status">Memuat status worker…</div>
        <button type="button" class="group-action" id="queue-refresh" hidden>Coba lagi</button>
        <div id="telegram-listener" class="border-top mt-2 pt-2 small" hidden>
            <strong>Listener grup Telegram</strong>
            <span data-health></span>
            <span class="text-muted" data-pulse></span>
        </div>
        <div id="queue-summary" hidden>
            @foreach ($channels as $key => $channel)
                <div class="worker-line border-top mt-2 pt-2 small" data-worker="{{ $key }}">
                    <div>
                        <strong>{{ $channel }}</strong>
                        <span data-health></span>
                        <div class="text-muted" data-pulse></div>
                    </div>
                    @foreach (['pending' => 'Antrean', 'delayed' => 'Terjadwal', 'oldest_ready' => 'Tunggu terlama',
                        'failed_today' => 'Gagal hari ini', 'unknown' => 'Perlu diperiksa'] as $metric => $label)
                        <div><span class="d-block text-muted">{{ $label }}</span><strong data-value="{{ $metric }}"></strong></div>
                    @endforeach
                    <div class="text-danger fw-semibold" data-alert hidden></div>
                </div>
            @endforeach
        </div>
    </section>
    @unless ($telegramReady)
        <p class="small text-muted">Token bot Telegram belum diatur. Hubungi administrator untuk menghubungkan grup.</p>
    @endunless

    <table class="table table-bordered align-middle bg-white mb-2">
        <thead class="table-success">
            <tr>
                <th scope="col" class="text-center" style="width: 3.5rem">No.</th>
                <th scope="col" style="width: 19%">Kategori</th>
                @foreach ($channels as $key => $channel)
                    <th scope="col"><i class="fa fa-{{ $key }} me-1" aria-hidden="true"></i> {{ $channel }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($data as $d)
                @php
                    $category = ucwords(str_replace('-', ' ', $d->untuk));
                @endphp
                <tr data-mode="{{ $d->notification_mode }}" data-url="{{ route('pengaturan.wa.mode', $d->id) }}"
                    data-category="{{ $category }}" data-wa="{{ $d->nama_group }}" data-chat="{{ $d->telegram_chat_id }}"
                    data-wa-update="{{ route('pengaturan.wa.update', $d->id) }}"
                    data-update="{{ route('pengaturan.telegram.update', $d->id) }}"
                    data-test="{{ route('pengaturan.telegram.test', $d->id) }}">
                    <td class="text-center text-muted">{{ $loop->iteration }}</td>
                    <th scope="row">{{ $category }}</th>
                    @foreach ($channels as $key => $channel)
                        @php
                            $isWa = $key === 'whatsapp';
                            $active = $isWa ? $d->usesWhatsApp() : $d->usesTelegram();
                            $available = $isWa ? filled($d->nama_group) : ($telegramReady && filled($d->telegram_chat_id));
                        @endphp
                        <td>
                            <div class="channel-line">
                                <div>
                                    <div class="channel-name">{{ $channel }}</div>
                                    @if ($isWa)
                                        <div data-wa-title>{{ $d->group_id ?: ($d->nama_group ?: 'Belum diatur') }}</div>
                                        <button type="button" class="group-action" data-wa-map>Atur grup</button>
                                    @else
                                        <div data-title>{{ $d->telegram_title ?: 'Belum diatur' }}</div>
                                        <small class="text-muted" data-id>{{ $d->telegram_chat_id }}</small>
                                        <div class="d-flex flex-wrap gap-3">
                                            <button type="button" class="group-action" data-map @disabled(!$telegramReady)>Atur grup</button>
                                            <button type="button" class="group-action" data-send @disabled(!$available)>Tes kirim</button>
                                        </div>
                                    @endif
                                </div>
                                <label class="form-check form-switch channel-switch">
                                    <input type="checkbox" role="switch" class="form-check-input" data-channel="{{ $key }}"
                                        aria-label="{{ $channel }} untuk {{ $category }}" @checked($active) @disabled(!$active && !$available)>
                                    <span aria-hidden="true">{{ $active ? 'Aktif' : 'Nonaktif' }}</span>
                                </label>
                            </div>
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="4" class="text-center py-4 text-muted">Belum ada kategori notifikasi.</td></tr>
            @endforelse
        </tbody>
    </table>
    <p class="small text-muted">Matikan kedua kanal untuk menghentikan notifikasi otomatis kategori tersebut.</p>
</div>
@endsection

@push('css')
<link rel="stylesheet" href="{{ asset('assets/css/select2.css') }}?v=2">
<style>
    #queue-monitor .worker-line { display: grid; grid-template-columns: 1.65fr repeat(5, minmax(0, 1fr)); gap: .5rem; }
    #queue-monitor [data-alert] { grid-column: 1 / -1; }
    #queue-monitor [hidden] { display: none; }
    @media (max-width: 991.98px) {
        #queue-monitor .worker-line { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        #queue-monitor .worker-line > div:first-child { grid-column: 1 / -1; }
    }
    @media (max-width: 420px) {
        #queue-monitor .worker-line { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    .notification-settings table { table-layout: fixed; border-color: #c6cfd0; }
    .notification-settings :is(th, td) { padding: .7rem 1rem; overflow-wrap: anywhere; }
    .notification-settings tr > :first-child { padding-inline: .5rem; white-space: nowrap; }
    .notification-settings .channel-line { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .75rem; align-items: center; }
    .notification-settings .channel-name { display: none; }
    .notification-settings .group-action { display: inline-flex; align-items: center; min-height: 2rem; padding: 0; border: 0; background: none; color: #13619b; font-size: .875rem; text-decoration: none; }
    .notification-settings .group-action:hover { text-decoration: underline; }
    .notification-settings .group-action:disabled { color: #68747e; text-decoration: none; }
    .notification-settings .channel-switch { display: grid; justify-items: center; align-content: center; gap: .2rem; margin: 0; padding: 0; min-width: 4rem; min-height: 3rem; cursor: pointer; color: #52606b; font-size: .8rem; }
    .notification-settings .channel-switch input { float: none; margin: 0; width: 2.75rem; height: 1.5rem; border-color: #87949c; cursor: pointer; }
    .notification-settings .channel-switch input:checked { background-color: #14734f; border-color: #14734f; }
    .notification-settings .channel-switch input:checked + span { color: #126242; font-weight: 700; }
    .notification-settings .channel-switch input:disabled { cursor: not-allowed; }
    @media (max-width: 767.98px) {
        .notification-settings :is(table, tbody, tr, td, th) { display: block; }
        .notification-settings thead, .notification-settings tr[data-mode] > td:first-child { display: none; }
        .notification-settings tr { margin-bottom: 1rem; border: 1px solid #c6cfd0; }
        .notification-settings :is(td, th) { border: 0; }
        .notification-settings th { background: #d1e7dd; }
        .notification-settings td + td { border-top: 1px solid #c6cfd0; }
        .notification-settings .channel-name { display: block; font-weight: 700; }
        .notification-settings .group-action, .notification-settings #sync-groups { min-height: 44px; }
    }
    .swal2-popup .select2-container { text-align: left; }
    .swal2-popup .select2-selection--single { min-height: 42px; padding: 6px; }
    .swal2-popup .select2-selection__arrow { margin-top: 6px; }
    .swal2-popup .select2-results__option { overflow-wrap: anywhere; }
</style>
@endpush

@push('js')
<script src="{{ asset('assets/plugins/select2/select2.full.min.js') }}"></script>
<script>
(() => {
    const monitor = document.getElementById('queue-monitor');
    const status = document.getElementById('queue-status');
    const refresh = document.getElementById('queue-refresh');
    const summary = document.getElementById('queue-summary');
    const listener = document.getElementById('telegram-listener');
    let checking = false, timer;
    const elapsed = seconds => seconds == null ? '—' : seconds < 60 ? seconds + ' dtk' :
        seconds < 3600 ? Math.floor(seconds / 60) + ' mnt' : Math.floor(seconds / 3600) + ' jam';

    async function checkWorkers() {
        if (checking || document.hidden) return;
        checking = true;
        clearTimeout(timer);
        refresh.hidden = true;
        if (summary.hidden) status.textContent = 'Memuat status worker…';
        try {
            const result = await $.ajax({url: monitor.dataset.url, dataType: 'json', timeout: 10000});
            const states = {active: 'Aktif', unknown: 'Belum terdeteksi', stale: 'Tidak merespons',
                error: 'Sinkronisasi gagal', unconfigured: 'Token belum diatur'};
            const pulse = result.listener;
            const badge = listener.querySelector('[data-health]');
            badge.textContent = states[pulse.state];
            badge.className = pulse.state === 'active' ? 'text-success' : 'text-danger';
            listener.querySelector('[data-pulse]').textContent = pulse.heartbeat_age == null ? '' :
                ' · Sinyal terakhir ' + elapsed(pulse.heartbeat_age) + ' lalu';
            listener.hidden = false;
            for (const row of monitor.querySelectorAll('[data-worker]')) {
                const info = result.channels[row.dataset.worker];
                const health = row.querySelector('[data-health]');
                health.textContent = info.active ? 'Aktif' : info.heartbeat_age == null ? 'Belum terdeteksi' : 'Tidak merespons';
                health.className = info.active ? 'text-success' : 'text-danger';
                row.querySelector('[data-pulse]').textContent = info.heartbeat_age == null ?
                    'Belum ada sinyal worker' : 'Sinyal worker ' + elapsed(info.heartbeat_age) + ' lalu';
                for (const field of row.querySelectorAll('[data-value]')) {
                    const name = field.dataset.value;
                    field.textContent = name === 'oldest_ready' ? elapsed(info[name]) : info[name];
                    field.classList.toggle('text-danger', ['failed_today','unknown'].includes(name) && info[name] > 0);
                }
                const warnings = [];
                if (info.stalled) warnings.push(info.stalled + ' pengiriman belum selesai setelah 90 detik.');
                if (info.oldest_ready >= 60) warnings.push('Ada tugas siap kirim yang menunggu setidaknya satu menit.');
                if (!info.active && info.pending) warnings.push('Periksa worker sebelum mengirim ulang.');
                const alert = row.querySelector('[data-alert]');
                alert.textContent = warnings.join(' ');
                alert.hidden = !warnings.length;
            }
            summary.hidden = !result.enabled && !Object.values(result.channels).some(info => info.pending || info.stalled);
            status.textContent = (result.enabled ? 'Tugas terjadwal termasuk dalam antrean.' : 'Pengiriman langsung aktif.') +
                ' Diperbarui pukul ' + result.checked_at + '.';
            timer = setTimeout(checkWorkers, 15000);
        } catch {
            status.textContent = 'Status worker gagal dimuat. Periksa koneksi dan sesi Anda.';
            listener.hidden = true;
            summary.hidden = true;
            refresh.hidden = false;
        } finally {
            checking = false;
        }
    }
    refresh.addEventListener('click', checkWorkers);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) clearTimeout(timer);
        else if (refresh.hidden) checkWorkers();
    });
    checkWorkers();

    const modes = @js($modes);
    const channels = @js($channels);
    let groups = @js($telegramGroups);
    const cancel = {showCancelButton: true, cancelButtonText: 'Batal'};
    let busy = false;

    async function action(callback) {
        if (busy) return;
        busy = true;
        try {
            await callback();
        } catch (error) {
            const message = [409, 422].includes(error.status) ? error.responseJSON?.message :
                error.status === 429 ? 'Terlalu banyak permintaan. Coba lagi nanti.' : null;
            await Swal.fire({icon: 'error', titleText: 'Permintaan gagal', text: message || 'Periksa koneksi dan sesi Anda. Periksa grup sebelum mencoba lagi.'});
        } finally {
            busy = false;
        }
    }

    async function confirmRequest(titleText, text, button, url, data, method = 'PATCH') {
        const result = await Swal.fire({...cancel, titleText, text, confirmButtonText: button});
        if (!result.isConfirmed) return;
        Swal.fire({
            titleText: 'Memproses…', allowOutsideClick: false, allowEscapeKey: false,
            showConfirmButton: false
        });
        Swal.showLoading();
        return $.ajax({
            url, method, headers: {Accept: 'application/json'}, dataType: 'json', timeout: 16000,
            data: {...data, _token: document.querySelector('meta[name="csrf-token"]').content}
        });
    }

    document.getElementById('sync-groups').onclick = () => action(async () => {
        const result = await confirmRequest('Sinkronkan grup Telegram?', 'Tambahkan grup dari aktivitas terbaru bot ke daftar pilihan. Tujuan notifikasi tidak berubah.',
            'Sinkronkan', @js(route('pengaturan.telegram.sync')), {}, 'POST');
        if (!result) return;
        groups = result.groups;
        await Swal.fire({icon: 'success', titleText: 'Daftar diperbarui',
            text: result.count + ' grup terdeteksi dari aktivitas terbaru. ' + groups.length + ' grup tersedia di Atur grup.'});
    });

    async function chooseGroup(group) {
        const form = document.createElement('div');
        form.innerHTML = '<label class="form-label" for="group-choice">Cari nama grup atau Chat ID</label>' +
            '<select id="group-choice" class="w-100"></select>' +
            '<p class="small text-muted mt-2">Grup belum muncul? Kirim /test&#64;username_bot dengan username bot Anda di grup, lalu sinkronkan grup Telegram.</p>' +
            '<div class="mt-3"><label for="manual-id">Chat ID manual</label>' +
            '<input id="manual-id" type="text" class="form-control mt-1" placeholder="-1001234567890"></div>';
        const select = form.querySelector('select');
        const manual = form.querySelector('input');
        select.add(new Option('Masukkan Chat ID manual', ''));
        groups.forEach(item => select.add(new Option(item.title + ' (' + item.id + ')', item.id)));
        select.value = group.chat;
        const toggle = () => { manual.parentElement.hidden = !!select.value; };
        const input = await Swal.fire({
            ...cancel, titleText: 'Telegram · ' + group.category, html: form, confirmButtonText: 'Lanjut',
            didOpen: () => {
                $(select).select2({width: '100%', dropdownParent: $(Swal.getPopup())}).on('change', toggle)
                    .on('select2:open', () => Swal.getPopup().querySelector('.select2-search__field')?.focus());
                toggle();
            },
            willClose: () => $(select).select2('destroy'),
            preConfirm: () => {
                const id = select.value || manual.value.trim();
                if (/^-[1-9][0-9]{0,15}$/.test(id)) return id;
                Swal.showValidationMessage('Pilih grup atau masukkan Chat ID negatif yang valid.');
                return false;
            }
        });
        return input.isConfirmed ? input.value : null;
    }

    document.querySelectorAll('tr[data-mode]').forEach(cell => {
        const title = cell.querySelector('[data-title]');
        const send = cell.querySelector('[data-send]');
        const group = cell.dataset;
        const switches = [...cell.querySelectorAll('[data-channel]')];
        function renderSwitches() {
            for (const input of switches) {
                input.checked = group.mode === 'both' || group.mode === input.dataset.channel;
                input.disabled = !input.checked && (input.dataset.channel === 'whatsapp' ? !group.wa : !group.chat || send?.disabled);
                input.nextElementSibling.textContent = input.checked ? 'Aktif' : 'Nonaktif';
            }
        }
        renderSwitches();
        const waTitle = cell.querySelector('[data-wa-title]');
        cell.querySelector('[data-wa-map]').onclick = () => action(async () => {
            Swal.fire({titleText: 'Memuat grup WhatsApp…', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false});
            Swal.showLoading();
            const list = await $.ajax({url: @js(route('pengaturan.wa.get-group-wa')), headers: {Accept: 'application/json'}, dataType: 'json', timeout: 20000});
            const form = document.createElement('div');
            form.innerHTML = '<label class="form-label" for="wa-choice">Cari nama grup WhatsApp</label><select id="wa-choice" class="w-100"></select>';
            const select = form.querySelector('select');
            select.add(new Option('Pilih grup', ''));
            list.forEach(item => select.add(new Option(item.name, item.id)));
            select.value = group.wa;
            const chosen = await Swal.fire({
                ...cancel, titleText: 'WhatsApp · ' + group.category, html: form, confirmButtonText: 'Lanjut',
                didOpen: () => $(select).select2({width: '100%', dropdownParent: $(Swal.getPopup())})
                    .on('select2:open', () => Swal.getPopup().querySelector('.select2-search__field')?.focus()),
                willClose: () => $(select).select2('destroy'),
                preConfirm: () => select.value || (Swal.showValidationMessage('Pilih grup WhatsApp.'), false)
            });
            if (!chosen.isConfirmed) return;
            const name = list.find(item => item.id === chosen.value)?.name || chosen.value;
            const result = await confirmRequest('Simpan grup WhatsApp?',
                'Gunakan ' + name + ' untuk ' + group.category + (group.wa ? ' menggantikan ' + waTitle.textContent : '') + '? Kanal aktif tetap sama.',
                'Simpan', group.waUpdate, {nama_group: chosen.value, group_id: name});
            if (!result) return;
            waTitle.textContent = result.group_id;
            group.wa = result.nama_group;
            renderSwitches();
            await Swal.fire({icon: 'success', titleText: 'Grup tersimpan', text: result.group_id});
        });
        if (send) {
            cell.querySelector('[data-map]').onclick = () => action(async () => {
                const id = await chooseGroup(group);
                if (!id) return;
                const name = groups.find(item => item.id === id)?.title || '';
                const result = await confirmRequest('Simpan grup Telegram?',
                    'Gunakan ' + name + ' (' + id + ') untuk ' + group.category + (group.chat ? ' menggantikan ' + title.textContent : '') + '? Kanal aktif tetap sama.',
                    'Simpan', group.update, {chat_id: id});
                if (!result) return;
                title.textContent = result.title;
                cell.querySelector('[data-id]').textContent = group.chat = result.chat_id;
                groups = [...groups.filter(item => item.id !== id), {id, title: result.title}];
                send.disabled = false;
                renderSwitches();
                await Swal.fire({icon: 'success', titleText: 'Grup tersimpan', text: result.title});
            });
            send.onclick = () => action(async () => {
                const result = await confirmRequest('Kirim pesan uji?', 'Kirim pesan uji ' + group.category + ' ke ' + title.textContent + ' (' + group.chat + ')?',
                    'Kirim', group.test, {chat_id: group.chat}, 'POST');
                if (result) await Swal.fire({icon: 'success', titleText: 'Pesan uji terkirim', text: title.textContent});
            });
        }
        for (const input of switches) {
            input.addEventListener('change', () => {
                const enabled = input.checked;
                const selected = switches.filter(item => item.checked);
                const mode = selected.length === 2 ? 'both' : (selected[0]?.dataset.channel ?? 'off');
                renderSwitches();
                action(async () => {
                    const verb = enabled ? 'Aktifkan' : 'Nonaktifkan';
                    const result = await confirmRequest(verb + ' ' + channels[input.dataset.channel] + '?',
                        group.category + ' · ' + (mode === 'off' ? 'Semua notifikasi otomatis untuk kategori ini akan berhenti.' : 'Kanal setelah perubahan — ' + modes[mode] + '.'),
                        verb, group.url, {mode, version: group.version, previous: group.mode, wa_id: group.wa, chat_id: group.chat});
                    if (!result) return;
                    group.mode = result.mode;
                    if (result.version !== undefined) group.version = result.version;
                    renderSwitches();
                    await Swal.fire({icon: 'success', titleText: group.category + ' · ' + modes[result.mode],
                        timer: 1300, showConfirmButton: false});
                });
            });
        }
    });
})();
</script>
@endpush
