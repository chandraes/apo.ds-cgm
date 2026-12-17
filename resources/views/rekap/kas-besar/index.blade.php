@extends('layouts.app')
@section('content')
<div class="container-fluid">
    <div class="row justify-content-center">
        <div class="col-md-12 text-center">
            <h1><u>REKAP KAS BESAR</u></h1>
            <h1>{{$stringBulanNow}} {{$tahun}}</h1>
        </div>
    </div>

    <div class="flex-row justify-content-between mt-3">
        <div class="col-md-6">
            <table class="table table-bordered">
                <tr class="text-center">
                    <td><a href="{{route('home')}}"><img src="{{asset('images/dashboard.svg')}}" alt="dashboard"
                                width="30"> Dashboard</a></td>
                    <td><a href="{{route('rekap')}}"><img src="{{asset('images/rekap.svg')}}" alt="dokumen"
                                width="30"> REKAP</a></td>
                    <td>
                        <a href="{{route('rekap.kas-besar.print', ['bulan' => $bulan, 'tahun' => $tahun])}}" target="_blank"><img src="{{asset('images/print.svg')}}" alt="dokumen"
                            width="30"> PRINT PDF</a>
                    </td>
                </tr>
            </table>
        </div>
    </div>
</div>
<div class="container-fluid mt-5">
    <form action="{{route('rekap.kas-besar')}}" method="get">
        <div class="row">
            <div class="col-md-3 mb-3">
                <label for="bulan" class="form-label">Bulan</label>
                <select class="form-select" name="bulan" id="bulan">
                    <option value="1" {{$bulan=='01' ? 'selected' : '' }}>Januari</option>
                    <option value="2" {{$bulan=='02' ? 'selected' : '' }}>Februari</option>
                    <option value="3" {{$bulan=='03' ? 'selected' : '' }}>Maret</option>
                    <option value="4" {{$bulan=='04' ? 'selected' : '' }}>April</option>
                    <option value="5" {{$bulan=='05' ? 'selected' : '' }}>Mei</option>
                    <option value="6" {{$bulan=='06' ? 'selected' : '' }}>Juni</option>
                    <option value="7" {{$bulan=='07' ? 'selected' : '' }}>Juli</option>
                    <option value="8" {{$bulan=='08' ? 'selected' : '' }}>Agustus</option>
                    <option value="9" {{$bulan=='09' ? 'selected' : '' }}>September</option>
                    <option value="10" {{$bulan=='10' ? 'selected' : '' }}>Oktober</option>
                    <option value="11" {{$bulan=='11' ? 'selected' : '' }}>November</option>
                    <option value="12" {{$bulan=='12' ? 'selected' : '' }}>Desember</option>
                </select>
            </div>
            <div class="col-md-3 mb-3">
                <label for="tahun" class="form-label">Tahun</label>
                <select class="form-select" name="tahun" id="tahun">
                    @foreach ($years as $year)
                    <option value="{{$year}}" {{$year == $tahun ? 'selected' : ''}}>{{$year}}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3 mb-3">
                <label for="tahun" class="form-label">&nbsp;</label>
                <button type="submit" class="btn btn-primary form-control" id="btn-cari">Tampilkan</button>
            </div>
            {{-- <div class="col-md-3 mb-3">
                <label for="showPrint" class="form-label">&nbsp;</label>
                <a href="{{route('rekap.kas-besar.preview', ['bulan' => $bulan, 'tahun' => $tahun])}}" target="_blank" class="btn btn-secondary form-control" id="btn-cari">Print Preview</a>
            </div> --}}
        </div>
    </form>
</div>
<div class="container-fluid table-responsive ml-3">
    <div class="row mt-3">
        @include('rekap.kas-besar.table')
        <div id="cashLoading" class="text-center py-2" role="status" hidden>Memuat transaksi…</div>
        <button type="button" class="btn btn-outline-danger" id="cashRetry" hidden>Coba lagi</button>
    </div>
</div>
@endsection
@push('css')
<link rel="stylesheet" href="{{asset('assets/css/select2.css')}}">
<link rel="stylesheet" href="{{asset('assets/css/dt.min.css')}}">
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
