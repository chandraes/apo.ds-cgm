@extends('layouts.app')

@section('content')
<div class="container py-4 notification-settings">
    @include('swal')
    <nav aria-label="Lokasi halaman" class="small mb-2">
        <a href="{{ route('home') }}">Dashboard</a>
        <span aria-hidden="true" class="mx-1 text-muted">/</span>
        <a href="{{ route('pengaturan') }}">Pengaturan</a>
    </nav>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h4 fw-bold mb-0">Pengaturan notifikasi</h1>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('histori-pesan') }}" class="btn btn-outline-secondary btn-sm">
                <i class="fa fa-history me-1" aria-hidden="true"></i> Histori notifikasi
            </a>
            <button type="button" id="sync-groups" class="btn btn-outline-secondary btn-sm" @disabled(!$telegramReady)>
                <i class="fa fa-refresh me-1" aria-hidden="true"></i> Sinkronkan grup Telegram
            </button>
        </div>
    </div>
    @unless ($telegramReady)
        <p class="small text-muted">Token bot Telegram belum diatur. Isi TELEGRAM_BOT_TOKEN di konfigurasi server untuk menghubungkan grup.</p>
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
                    data-update="{{ route('pengaturan.wa.telegram', $d->id) }}"
                    data-test="{{ route('pengaturan.wa.telegram-test', $d->id) }}">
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
            await Swal.fire({icon: 'error', titleText: 'Permintaan gagal', text: message || 'Periksa koneksi dan sesi Anda, lalu coba lagi.'});
        } finally {
            busy = false;
        }
    }

    async function confirmRequest(titleText, text, button, url, data, method = 'PATCH') {
        const result = await Swal.fire({...cancel, titleText, text, confirmButtonText: button});
        if (!result.isConfirmed) return;
        Swal.fire({titleText: 'Memproses…', allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false});
        Swal.showLoading();
        return $.ajax({
            url, method, headers: {Accept: 'application/json'}, dataType: 'json', timeout: 16000,
            data: {...data, _token: document.querySelector('meta[name="csrf-token"]').content}
        });
    }

    function loading(titleText) {
        Swal.fire({titleText, allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false});
        Swal.showLoading();
    }

    document.getElementById('sync-groups').onclick = () => action(async () => {
        loading('Mencari grup…');
        const result = await $.ajax({url: @js(route('pengaturan.wa.telegram-groups')), headers: {Accept: 'application/json'}, dataType: 'json', timeout: 16000});
        groups = [...groups, ...result.groups.filter(item => !groups.some(known => known.id === item.id))];
        await Swal.fire({icon: 'success', titleText: 'Daftar diperbarui',
            text: result.groups.length + ' grup terdeteksi dari aktivitas 24 jam terakhir. ' + groups.length + ' grup tersedia di Atur grup.'});
    });

    async function choose(titleText, options, current, manual) {
        const form = document.createElement('div');
        form.innerHTML = '<label class="form-label" for="group-choice">Cari nama grup' + (manual ? ' atau Chat ID' : '') + '</label>' +
            '<select id="group-choice" class="w-100"></select>' +
            (manual ? '<p class="small text-muted mt-2">Grup belum muncul? Masukkan bot ke grup, kirim satu pesan di grup, lalu sinkronkan grup Telegram.</p>' +
            '<div class="mt-3"><label for="manual-id">Chat ID manual</label>' +
            '<input id="manual-id" type="text" inputmode="numeric" class="form-control mt-1" placeholder="-1001234567890"></div>' : '');
        const select = form.querySelector('select');
        const input = form.querySelector('input');
        select.add(new Option(manual ? 'Masukkan Chat ID manual' : 'Pilih grup', ''));
        options.forEach(item => select.add(new Option(item.title + (manual ? ' (' + item.id + ')' : ''), item.id)));
        select.value = current || '';
        const toggle = () => { if (input) input.parentElement.hidden = !!select.value; };
        const result = await Swal.fire({
            ...cancel, titleText, html: form, confirmButtonText: 'Lanjut',
            didOpen: () => {
                $(select).select2({width: '100%', dropdownParent: $(Swal.getPopup())}).on('change', toggle)
                    .on('select2:open', () => Swal.getPopup().querySelector('.select2-search__field')?.focus());
                toggle();
            },
            willClose: () => $(select).select2('destroy'),
            preConfirm: () => {
                const id = select.value || input?.value.trim() || '';
                if (manual ? /^-[1-9][0-9]{0,15}$/.test(id) : id) return id;
                Swal.showValidationMessage(manual ? 'Pilih grup atau masukkan Chat ID negatif yang valid.' : 'Pilih grup WhatsApp.');
                return false;
            }
        });
        return result.isConfirmed ? result.value : null;
    }

    document.querySelectorAll('tr[data-mode]').forEach(cell => {
        const group = cell.dataset;
        const title = cell.querySelector('[data-title]');
        const waTitle = cell.querySelector('[data-wa-title]');
        const send = cell.querySelector('[data-send]');
        const switches = [...cell.querySelectorAll('[data-channel]')];
        function renderSwitches() {
            for (const input of switches) {
                input.checked = group.mode === 'both' || group.mode === input.dataset.channel;
                input.disabled = !input.checked && (input.dataset.channel === 'whatsapp' ? !group.wa : !group.chat || send.disabled);
                input.nextElementSibling.textContent = input.checked ? 'Aktif' : 'Nonaktif';
            }
        }
        renderSwitches();

        cell.querySelector('[data-wa-map]').onclick = () => action(async () => {
            loading('Memuat grup WhatsApp…');
            const list = await $.ajax({url: @js(route('pengaturan.wa.get-group-wa')), headers: {Accept: 'application/json'}, dataType: 'json', timeout: 20000});
            const id = await choose('WhatsApp · ' + group.category, list.map(item => ({id: item.id, title: item.name})), group.wa, false);
            if (!id) return;
            const name = list.find(item => item.id === id)?.name || id;
            const result = await confirmRequest('Simpan grup WhatsApp?',
                'Gunakan ' + name + ' untuk ' + group.category + (group.wa ? ' menggantikan ' + waTitle.textContent : '') + '? Kanal aktif tetap sama.',
                'Simpan', group.waUpdate, {nama_group: id, group_id: name});
            if (!result) return;
            waTitle.textContent = result.group_id;
            group.wa = result.nama_group;
            renderSwitches();
            await Swal.fire({icon: 'success', titleText: 'Grup tersimpan', text: result.group_id});
        });

        cell.querySelector('[data-map]').onclick = () => action(async () => {
            const id = await choose('Telegram · ' + group.category, groups, group.chat, true);
            if (!id) return;
            const name = groups.find(item => item.id === id)?.title || 'grup';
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
            const result = await confirmRequest('Kirim pesan uji?', 'Kirim pesan uji ' + group.category + ' ke ' + title.textContent + ' (' + group.chat + ')? Pesan tidak berisi data transaksi.',
                'Kirim', group.test, {chat_id: group.chat}, 'POST');
            if (result) await Swal.fire({icon: 'success', titleText: 'Pesan uji terkirim', text: title.textContent});
        });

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
                        verb, group.url, {mode, previous: group.mode});
                    if (!result) return;
                    group.mode = result.mode;
                    renderSwitches();
                    await Swal.fire({icon: 'success', titleText: group.category + ' · ' + modes[result.mode], timer: 1300, showConfirmButton: false});
                });
            });
        }
    });
})();
</script>
@endpush
