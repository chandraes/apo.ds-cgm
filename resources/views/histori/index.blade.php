@extends('layouts.app')

@section('content')
<div class="container py-4" id="history">
    @include('swal')
    <nav aria-label="Lokasi halaman" class="small mb-2">
        <a href="{{ route('home') }}">Dashboard</a>
        <span aria-hidden="true" class="mx-1 text-muted">/</span>
        <a href="{{ route('pengaturan') }}">Pengaturan</a>
    </nav>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
        <h1 class="h4 fw-bold mb-0">Histori notifikasi</h1>
        <a href="{{ route('pengaturan.wa') }}" class="btn btn-sm btn-outline-secondary">
            <i class="fa fa-sliders me-1" aria-hidden="true"></i> Atur kanal
        </a>
    </div>
    <form id="filters" class="row g-2 align-items-end mb-3">
        <div class="col-12 col-md-4">
            <label for="search" class="form-label">Cari notifikasi</label>
            <input id="search" class="form-control" type="search" maxlength="100" placeholder="Pesan, kategori, atau tujuan">
        </div>
        <div class="col-6 col-md-3">
            <label for="channel" class="form-label">Kanal</label>
            <select id="channel" class="form-select">
                <option value="">Semua kanal</option>
                @foreach ($channels as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-3">
            <label for="state" class="form-label">Status</label>
            <select id="state" class="form-select">
                <option value="">Semua status</option>
                @foreach ($states as $key => $label)
                    <option value="{{ $key }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-2">
            <button class="btn btn-outline-secondary w-100" title="Muat ulang histori" aria-label="Muat ulang histori">
                <i class="fa fa-refresh me-1" aria-hidden="true"></i> Muat ulang
            </button>
        </div>
    </form>
    <table id="messages" class="table table-bordered align-middle bg-white mb-0">
        <thead class="table-success">
            <tr>
                <th scope="col">No.</th>
                <th scope="col">Waktu</th>
                <th scope="col">Pesan</th>
                @foreach ($channels as $key => $label)
                    <th scope="col"><i class="fa fa-{{ $key }} me-1" aria-hidden="true"></i> {{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody></tbody>
    </table>
    <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mt-2">
        <div class="small text-muted" role="status">
            <span id="progress">Memuat histori…</span>
            <button type="button" id="retry-load" class="btn btn-sm btn-outline-secondary" hidden>Coba lagi</button>
        </div>
        <button type="button" id="cleanup" class="btn btn-sm btn-outline-danger">
            <i class="fa fa-trash me-1" aria-hidden="true"></i> Bersihkan yang terkirim
        </button>
    </div>
    <p class="small text-muted mt-3">Terkirim berarti penyedia menerima pesan. Tanda — berarti kanal tidak digunakan. Periksa pesan dengan hasil yang belum pasti langsung di tujuan.</p>
</div>
@endsection

@push('css')
<link href="{{ asset('assets/css/dt.min.css') }}" rel="stylesheet">
<link rel="stylesheet" href="{{ asset('assets/css/select2.css') }}?v=2">
<style>
    #history .table { border-color: #bec9c4; }
    #history .table td, #history .table th { padding: .75rem; white-space: normal; vertical-align: middle; }
    #history .table th { white-space: nowrap; }
    #history .destination, #history .summary { overflow-wrap: anywhere; min-width: 9rem; max-width: 24rem; }
    #history .summary { min-width: 13rem; }
    #history .select2-selection--single { height: 38px; border-color: #adb5bd; }
    #history .select2-selection__rendered { line-height: 36px; }
    #history .select2-selection__arrow { height: 36px; }
    #history .history-action { background: none; border: 0; color: #125f94; font-size: .875rem; padding: .35rem 0; }
    #history .history-action:hover { text-decoration: underline; }
    .history-message { white-space: pre-wrap; overflow-wrap: anywhere; max-height: 42vh; overflow: auto; }
    @media(max-width: 767px) {
        #history .history-action { min-height: 44px; }
        #history .compact-status { display: grid; grid-template-columns: 1fr 1fr; gap: .65rem; border-top: 1px solid #d4dcda; padding-top: .5rem; }
        #history .compact-status .destination { min-width: 0; }
        #history .summary { min-width: 0; max-width: none; }
        #history .table td, #history .table th { padding: .55rem; }
    }
</style>
@endpush

@push('js')
<script src="{{ asset('assets/js/dt5.min.js') }}"></script>
<script src="{{ asset('assets/plugins/select2/select2.full.min.js') }}"></script>
<script src="{{ asset('assets/js/incremental-data-table.js') }}"></script>
<script>
(() => {
    const channels = @js($channels);
    const states = @js($states);
    const colors = {unlinked: 'text-muted', queued: 'text-muted', retry: 'text-primary', cancelled: 'text-muted', sent: 'text-success', failed: 'text-danger', unknown: 'text-dark', sending: 'text-muted'};
    const escape = value => $('<div>').text(String(value ?? '')).html();
    const progress = document.getElementById('progress');
    const again = document.getElementById('retry-load');
    const filters = $('#filters select').select2({width: '100%', minimumResultsForSearch: Infinity});
    let before = null, exhausted = false, loading = null, blocked = false, timer, pendingReset = false;
    const options = () => ({search: $('#search').val().trim(), state: $('#state').val(), channel: $('#channel').val()});

    function renderChannel(key, row) {
        const entry = row[key];
        if (!entry) return '—';
        const retry = entry.retry
            ? '<button class="history-action" data-retry="' + key + '" aria-label="Kirim ulang ' + channels[key] + ' nomor ' + row.id + '"><i class="fa fa-repeat me-1" aria-hidden="true"></i>Kirim ulang</button>'
            : entry.state === 'failed' ? '<small class="text-muted">Periksa pemetaan kanal</small>' : '';
        const review = entry.review ? '<div class="d-flex flex-wrap gap-2 mt-1">' +
            '<button class="history-action" data-received="' + key + '">Tandai diterima</button>' +
            (entry.resend_unknown ? '<button class="history-action" data-missing="' + key + '">Kirim ulang</button>' : '') + '</div>' : '';
        const timing = entry.next ? '<div class="small text-muted">Jadwal ' + escape(entry.next) + '</div>' : '';
        const part = entry.part ? ' · Bagian ' + escape(entry.part) : '';
        return '<div class="destination"><strong class="' + colors[entry.state] + '">' + escape(states[entry.state]) + part +
            '</strong><div class="small">' + escape(entry.title || entry.target) + '</div>' + timing + retry + review + '</div>';
    }

    const compact = window.matchMedia('(max-width: 767.98px)');
    function summary(row) {
        const text = Array.from(row.text);
        const preview = escape(text.slice(0, 96).join('')) + (text.length > 96 ? '…' : '');
        const time = compact.matches ? '<div class="small text-muted">' + escape(row.time) + '</div>' : '';
        const status = compact.matches ? '<div class="compact-status">' + Object.entries(channels).map(([key, label]) =>
            '<div><div class="small text-muted">' + label + '</div>' + renderChannel(key, row) + '</div>').join('') + '</div>' : '';
        return '<div class="summary">' + time + '<strong>' + escape(row.category || 'WhatsApp') +
            '</strong><div>' + preview + '</div><button class="history-action" data-detail>Detail #' + row.id + '</button>' + status + '</div>';
    }

    const table = createIncrementalDataTable('#messages', {
        language: {emptyTable: 'Tidak ada notifikasi yang sesuai.'},
        columns: [
            {data: 'number', width: '5%'},
            {data: 'time', visible: !compact.matches, width: '15%', render: time => escape(time || '—').replace(' ', '<br>')},
            {data: null, width: '38%', render: summary},
            ...Object.keys(channels).map(key => ({data: null, visible: !compact.matches, width: '21%', render: row => renderChannel(key, row)}))
        ]
    });
    const {grid, body} = table;
    compact.addEventListener('change', () => {
        const top = body.scrollTop;
        grid.columns([1, 3, 4]).visible(!compact.matches, false);
        grid.rows().invalidate().draw(false);
        grid.columns.adjust();
        body.scrollTop = top;
    });
    const count = () => grid.rows().count();
    const next = () => { if (table.nearEnd() && again.hidden) load(); };
    function updateProgress() {
        progress.textContent = count() + ' notifikasi' + (exhausted ? '' : ' · Gulir tabel untuk melihat lainnya');
    }
    async function load() {
        if (loading || exhausted || blocked) return;
        again.hidden = true;
        progress.textContent = 'Memuat histori…';
        const request = $.getJSON(@js(route('histori-pesan')), {...options(), before});
        loading = request;
        try {
            const response = await request;
            if (loading !== request) return;
            const start = count();
            table.add(response.rows.map((row, index) => ({...row, number: start + index + 1})));
            before = response.before;
            exhausted = before === null;
            updateProgress();
        } catch (error) {
            if (loading !== request) return;
            progress.textContent = 'Histori gagal dimuat.';
            again.hidden = false;
        } finally {
            if (loading === request) {
                loading = null;
                requestAnimationFrame(next);
            }
        }
    }
    function reset() {
        clearTimeout(timer);
        if (blocked) {
            pendingReset = true;
            return;
        }
        pendingReset = false;
        loading?.abort();
        loading = null;
        before = null;
        exhausted = false;
        grid.clear().draw();
        body.scrollTop = 0;
        load();
    }
    table.watch(next);
    again.onclick = load;
    filters.on('change', reset);
    $('#filters').on('submit', event => { event.preventDefault(); reset(); });
    $('#search').on('input', () => { clearTimeout(timer); timer = setTimeout(reset, 300); });

    function detail(row) {
        const content = document.createElement('div');
        content.className = 'text-start fs-6';
        for (const [key, label] of Object.entries(channels)) {
            const entry = row[key];
            if (!entry) continue;
            const line = document.createElement('p');
            const target = entry.title ? entry.title + ' (' + entry.target + ')' : entry.target;
            line.textContent = [label, target, states[entry.state], entry.at, entry.attempts ? entry.attempts + ' percobaan' : 'Histori lama',
                entry.part ? 'Bagian ' + entry.part : null, entry.reason, entry.next ? 'Jadwal ' + entry.next : null,
                entry.message_id ? 'ID pesan ' + entry.message_id : null].filter(Boolean).join(' · ');
            content.append(line);
        }
        if (row.attempts_url) {
            const log = document.createElement('div');
            log.className = 'border-top py-2 small';
            content.append(log);
            const loadAttempts = async () => {
                log.textContent = 'Memuat riwayat percobaan…';
                try {
                    const attempts = await $.getJSON(row.attempts_url);
                    log.textContent = attempts.length ? 'Riwayat percobaan' : 'Belum ada rincian percobaan untuk notifikasi ini.';
                    const decisions = {received: 'Dikonfirmasi diterima', missing: 'Dikonfirmasi belum diterima dan diminta kirim ulang', retry: 'Diminta kirim ulang'};
                    for (const item of attempts) {
                        const line = document.createElement('div');
                        line.className = 'my-2';
                        line.textContent = [channels[item.channel] + ' #' + item.attempt, item.attempted_at,
                            item.part ? 'Bagian ' + item.part : null, states[item.outcome], item.reason,
                            item.http_status ? 'HTTP ' + item.http_status : null, item.curl_errno ? 'cURL ' + item.curl_errno : null,
                            item.duration_ms != null ? item.duration_ms + ' ms' : null,
                            item.decision ? decisions[item.decision] + ' oleh operator #' + item.operator_id + ' pada ' + item.reviewed_at : null
                        ].filter(Boolean).join(' · ');
                        log.append(line);
                    }
                } catch {
                    log.textContent = 'Riwayat gagal dimuat. ';
                    const retry = document.createElement('button');
                    retry.className = 'history-action';
                    retry.textContent = 'Coba lagi';
                    retry.onclick = loadAttempts;
                    log.append(retry);
                }
            };
            loadAttempts();
        }
        const message = document.createElement('div');
        message.className = 'history-message border-top pt-3';
        message.textContent = row.text;
        content.append(message);
        Swal.fire({titleText: 'Notifikasi #' + row.id, html: content, confirmButtonText: 'Tutup', width: '40rem'});
    }

    async function change(titleText, text, button, execute) {
        if (blocked) return;
        blocked = true;
        try {
            const result = await Swal.fire({titleText, text, showCancelButton: true, cancelButtonText: 'Batal', confirmButtonText: button});
            if (!result.isConfirmed) return;
            Swal.fire({titleText: 'Memproses…', showConfirmButton: false, allowOutsideClick: false, allowEscapeKey: false});
            Swal.showLoading();
            await execute();
        } catch (error) {
            const message = error.status === 409 ? 'Status atau tujuan sudah berubah. Muat ulang histori.' :
                'Hasil belum terkonfirmasi. Muat ulang histori dan periksa tujuan sebelum mencoba lagi.';
            await Swal.fire({icon: 'error', titleText: 'Permintaan gagal', text: message});
        } finally {
            blocked = false;
            if (pendingReset) reset();
            else requestAnimationFrame(next);
        }
    }
    const headers = {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'), Accept: 'application/json'};
    $('#messages').on('click', 'button', function () {
        const selected = grid.row(this.closest('tr'));
        const row = selected.data();
        if (this.hasAttribute('data-detail')) return detail(row);
        const key = this.dataset.retry || this.dataset.received || this.dataset.missing;
        const entry = row[key];
        if (!entry?.retry && !entry?.review) return;
        const received = this.hasAttribute('data-received');
        const button = received ? 'Tandai diterima' : 'Kirim ulang';
        const title = received ? 'Pesan ' + channels[key] + ' sudah diterima?' : 'Kirim ulang via ' + channels[key] + '?';
        const data = {channel: key, attempt: entry.attempts};
        let notice = 'Hanya kanal ini yang akan dikirim ulang.';
        if (entry.review) {
            data.decision = received ? 'received' : 'missing';
            data.confirmed = 1;
            notice = received ? 'Konfirmasikan hanya jika pesan sudah terlihat di tujuan. Bagian ini tidak akan dikirim ulang.' :
                'Pastikan Anda sudah memeriksa grup dan pesan belum diterima. Pesan bisa terkirim dua kali jika pengiriman sebelumnya terlambat.';
            if (received && entry.part && entry.part.split('/')[0] !== entry.part.split('/')[1]) notice += ' Bagian berikutnya akan masuk antrean.';
        }
        const identity = 'Notifikasi #' + row.id + ' ke ' + (entry.title || entry.target) + (entry.part ? ' · Bagian ' + entry.part : '');
        change(title, identity + '. ' + notice, button, async () => {
            const result = await $.ajax({method: 'POST', url: row.url, headers, data});
            const top = body.scrollTop, left = body.scrollLeft;
            const updated = result.row;
            const filter = options();
            const matches = Object.keys(channels).some(channel => (!filter.channel || filter.channel === channel)
                && updated[channel] && (!filter.state || filter.state === updated[channel].state));
            if (matches) {
                selected.data({...updated, number: row.number}).draw(false);
            } else {
                selected.remove();
                grid.rows().every(function (index, loop, position) { this.data().number = position + 1; });
                grid.rows().invalidate().draw(false);
            }
            body.scrollTop = top;
            body.scrollLeft = left;
            updateProgress();
            await Swal.fire({icon: updated[key].state === 'queued' ? 'info' : (result.success ? 'success' : 'warning'), titleText: channels[key] + ' · ' + states[updated[key].state],
                text: 'Notifikasi #' + row.id + ' · ' + (entry.title || entry.target)});
        });
    });
    document.getElementById('cleanup').onclick = () => change('Bersihkan histori terkirim?',
        'Hapus permanen semua notifikasi yang berhasil di seluruh kanal tujuan, termasuk di luar filter. Pesan gagal atau belum pasti tetap disimpan.', 'Hapus', async () => {
            const result = await $.ajax({method: 'DELETE', url: @js(route('histori.delete-sended')), headers});
            await Swal.fire({icon: 'success', titleText: result.count + ' notifikasi dihapus'});
            pendingReset = true;
        });
    reset();
})();
</script>
@endpush
