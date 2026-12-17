@if($difference !== 0)
<div class="alert alert-warning" role="alert">
    <strong>Selisih saldo • {{ $stringBulanNow }} {{ $tahun }}</strong>
    <div>Saldo hasil perhitungan berbeda dari catatan kas. Hubungi admin untuk pemeriksaan.</div>
    @if(auth()->user()?->role === 'admin')
        <div>Saldo tersimpan Rp{{ number_format($stored, 0, ',', '.') }} · Selisih Rp{{ number_format($difference, 0, ',', '.') }}</div>
    @endif
</div>
@endif
        <table class="table table-hover table-bordered table-sm text-pdf table-pdf" id="rekapTable" style="width:100%">
            <thead class="table-success">
            <tr>
                <th class="text-center align-middle">Tanggal</th>
                <th class="text-center align-middle">Uraian</th>
                <th class="text-center align-middle">Deposit</th>
                <th class="text-center align-middle">Titipan</th>
                <th class="text-center align-middle">Tagihan</th>
                <th class="text-center align-middle">Bayar</th>
                <th class="text-center align-middle">Masuk</th>
                <th class="text-center align-middle">Keluar</th>
                <th class="text-center align-middle">Saldo</th>
                <th class="text-center align-middle">Transfer Ke Rekening</th>
                <th class="text-center align-middle">Bank</th>
                <th class="text-center align-middle">Modal Investor</th>
            </tr>
<tr class="table-success">
    <th colspan="8">Saldo awal</th>
    <th>{{ number_format($opening, 0, ',', '.') }}</th><th></th><th></th>
    <th>{{ number_format($openingCapital, 0, ',', '.') }}</th>
</tr>
</thead>
<tbody>@include('rekap.kas-besar.rows')</tbody>
<tfoot class="table-success">
    <tr>
        <th colspan="6">Total bulan ini</th>
        @foreach([$incoming, $outgoing, $closing] as $amount)
            <th>{{ number_format($amount, 0, ',', '.') }}</th>
        @endforeach
        <th></th><th></th>
        <th>{{ number_format($capital, 0, ',', '.') }}</th>
    </tr>
</tfoot>
</table>
