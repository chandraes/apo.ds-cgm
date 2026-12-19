@extends('layouts.app')
@section('content')
<div class="container-fluid">
    <h1 class="text-center">
        <u>REKAP KAS BESAR</u>
        <span class="d-block mt-2">{{ $stringBulanNow }} {{ $tahun }}</span>
    </h1>
    <nav class="col-md-6 d-flex border-bottom mt-3 mb-4 mb-md-5 text-center" aria-label="Navigasi rekap">
        <a class="flex-fill p-2" href="{{ route('home') }}">
            <img src="{{ asset('images/dashboard.svg') }}" width="30" alt=""> Dashboard
        </a>
        <a class="flex-fill p-2" href="{{ route('rekap') }}">
            <img src="{{ asset('images/rekap.svg') }}" width="30" alt=""> REKAP
        </a>
        <a class="flex-fill p-2" href="{{ route('rekap.kas-besar.print', ['bulan' => $bulan, 'tahun' => $tahun]) }}" target="_blank" rel="noopener">
            <img src="{{ asset('images/print.svg') }}" width="30" alt=""> PRINT PDF
        </a>
    </nav>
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
            <div class="col-5 col-md-3">
                <label for="tahun" class="form-label">Tahun</label>
                <select class="form-select" name="tahun" id="tahun">
                    @foreach ($years as $year)
                    <option value="{{$year}}" {{$year == $tahun ? 'selected' : ''}}>{{$year}}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-3">
                <button type="submit" class="btn btn-primary w-100">Tampilkan</button>
            </div>
        </div>
    </form>
    <div class="cash-report mt-4">
        @include('rekap.kas-besar.table', ['interactive' => true])
        <div id="cashLoading" class="text-center py-2" role="status" hidden>Memuat transaksi…</div>
        <button type="button" class="btn btn-outline-danger" id="cashRetry" hidden>Coba lagi</button>
    </div>
</div>
@endsection
@push('css')
<link rel="stylesheet" href="{{asset('assets/css/select2.css') }}?v=2">
<link rel="stylesheet" href="{{asset('assets/css/dt.min.css')}}">
<style>
.cash-report .dataTables_wrapper, .cash-report .dt-container { width: 100%; min-width: 0; }
.cash-report table { width: 100%; font-variant-numeric: tabular-nums; }
.cash-report table th, .cash-report table td { vertical-align: middle; border-color: #b6c8be; }
.cash-report :is(td:nth-child(1),td:nth-child(7),td:nth-child(8),td:nth-child(9),td:nth-child(12)) { white-space: nowrap; }
.cash-report thead th, .cash-report tfoot th { text-align: center; }
.select2-container .select2-selection--single { min-height: 38px; padding: 4px; }
.select2-container--default .select2-selection--single .select2-selection__arrow { top: 6px; }
</style>
@endpush
@push('js')
@include('partials.scroll-rows')
<script src="{{asset('assets/js/dt5.min.js')}}"></script>
<script src="{{asset('assets/plugins/select2/select2.full.min.js')}}"></script>
<script>
$(function () {
    $('#bulan,#tahun').select2({width: '100%'});
    const table = $('#rekapTable').DataTable({
        paging: false, ordering: false, searching: false, info: false,
        scrollY: '52vh', scrollX: true, language: {emptyTable: 'Tidak ada transaksi pada periode ini.'}
    });
    scrollRows(table, 'cash', @js(route('rekap.kas-besar')), {bulan: {{ $bulan }}, tahun: {{ $tahun }}, through: {{ $through }}}, @json($data->hasMorePages()));
});
</script>
@endpush
