@extends('layouts.app')
@section('content')
<div class="container-fluid px-md-4">
    <div class="d-flex flex-wrap justify-content-between gap-3 align-items-end mb-3">
        <div>
            <nav class="d-flex gap-2 small mb-2" aria-label="Navigasi rekap">
                <a href="{{route('home')}}">Dashboard</a><span>/</span><a href="{{route('rekap')}}">Rekap</a>
            </nav>
            <h1 class="h3 fw-bold mb-1">Rekap kas besar</h1>
            <p class="mb-0 text-secondary">{{$stringBulanNow}} {{$tahun}}</p>
        </div>
        <a class="btn btn-outline-secondary" href="{{route('rekap.kas-besar.print', ['bulan' => $bulan, 'tahun' => $tahun])}}" target="_blank" rel="noopener">
            <i class="fa fa-print me-1" aria-hidden="true"></i> Cetak PDF
        </a>
    </div>
    <form class="mb-3" action="{{route('rekap.kas-besar')}}" method="get">
        <div class="row g-2 align-items-end">
            <div class="col-7 col-md-3">
                <label for="bulan" class="form-label">Bulan</label>
                <select class="form-select" name="bulan" id="bulan">
                    @foreach(range(1,12) as $number)
                        <option value="{{ $number }}" @selected($bulan === $number)>{{ \Carbon\Carbon::create(2000,$number,1)->locale('id')->monthName }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-5 col-md-2">
                <label for="tahun" class="form-label">Tahun</label>
                <select class="form-select" name="tahun" id="tahun">
                    @foreach ($years as $year)
                    <option value="{{$year}}" {{$year == $tahun ? 'selected' : ''}}>{{$year}}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-auto">
                <button type="submit" class="btn btn-success w-100">Tampilkan</button>
            </div>
        </div>
    </form>
    <div class="cash-report">
        @include('rekap.kas-besar.table')
        <div id="cashLoading" class="text-center py-2" role="status" hidden>Memuat transaksi…</div>
        <button type="button" class="btn btn-outline-danger" id="cashRetry" hidden>Coba lagi</button>
    </div>
</div>
@endsection
@push('css')
<link rel="stylesheet" href="{{asset('assets/css/select2.css')}}">
<link rel="stylesheet" href="{{asset('assets/css/dt.min.css')}}">
<style>
.cash-report .dataTables_wrapper, .cash-report .dt-container { width: 100%; min-width: 0; }
.cash-report table { width: 100%; font-variant-numeric: tabular-nums; }
.cash-report table th, .cash-report table td { vertical-align: middle; border-color: #b6c8be; }
.cash-report :is(td:nth-child(1),td:nth-child(7),td:nth-child(8),td:nth-child(9),td:nth-child(12)) { white-space: nowrap; }
.cash-report thead, .cash-report tfoot { text-align: center; }
.select2-container .select2-selection--single { min-height: 38px; padding: 4px; }
.select2-container--default .select2-selection--single .select2-selection__arrow { top: 6px; }
</style>
@endpush
@push('js')
<script src="{{asset('assets/js/dt5.min.js')}}"></script>
<script src="{{asset('assets/plugins/select2/select2.full.min.js')}}"></script>
<script>
$(function () {
    $('#bulan,#tahun').select2({width: '100%'});
    const table = $('#rekapTable').DataTable({
        paging: false, ordering: false, searching: false, info: false,
        scrollY: '52vh', scrollX: true, language: {emptyTable: 'Tidak ada transaksi pada periode ini.'}
    });
    const body = $(table.table().container()).find('.dataTables_scrollBody,.dt-scroll-body')[0];
    const retry = document.getElementById('cashRetry'), loading = document.getElementById('cashLoading');
    let busy = false, more = @json($data->hasMorePages()), page = 1;
    async function load() {
        if (!body || busy || !more || !retry.hidden || body.scrollHeight - body.scrollTop - body.clientHeight > 150) return;
        busy = true;
        loading.hidden = false;
        try {
            const url = new URL(@js(route('rekap.kas-besar')));
            url.search = new URLSearchParams({bulan: {{ $bulan }}, tahun: {{ $tahun }}, through: {{ $through }}, page: page + 1});
            const response = await fetch(url, {headers:{Accept:'application/json'}});
            if (!response.ok) throw new Error();
            const result = await response.json();
            const top = body.scrollTop;
            table.rows.add($(result.rows).filter('tr')).draw(false);
            body.scrollTop = top;
            more = result.more;
            page++;
        } catch {
            retry.hidden = false;
        } finally {
            busy = false;
            loading.hidden = true;
            if (more && retry.hidden) requestAnimationFrame(load);
        }
    }
    body?.addEventListener('scroll', load);
    retry.onclick = () => { retry.hidden = true; load(); };
    load();
});
</script>
@endpush
