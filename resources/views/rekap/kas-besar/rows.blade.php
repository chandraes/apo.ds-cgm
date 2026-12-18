@foreach ($data as $d)
<tr>
    <td class="text-center align-middle">{{$d->id_tanggal}}</td>
    <td class="text-center align-middle">
        @if ($d->invoice_tagihan_id)
        <a href="{{route('rekap.kas-besar.detail-tagihan', ['invoice' => $d->invoice_tagihan_id])}}">{{$d->uraian}}</a>
        @elseif($d->invoice_bayar_id)
        <a href="{{route('rekap.kas-besar.detail-bayar', ['invoice' => $d->invoice_bayar_id])}}">{{$d->uraian}}</a>
        @else
        {{$d->uraian}}
        @endif

    </td>
    <td class="text-center align-middle">
        {{$d->nomor_deposit != 00 ? $d->kode_deposit.$d->nomor_deposit : ''}}
    </td>
    <td class="text-center align-middle">
        {{$d->nomor_titipan != 00 ? $d->kode_titipan.$d->nomor_titipan : ''}}
    </td>
    <td class="text-center align-middle">
        {{$d->nomor_tagihan != 00 ? $d->kode_tagihan.$d->nomor_tagihan : ''}}
    </td>
    <td class="text-center align-middle">
        {{$d->nomor_bayar != 00 ? $d->kode_bayar.$d->nomor_bayar : ''}}
    </td>
    <td class="text-center align-middle">{{$d->jenis === 1 ?
        number_format($d->nominal_transaksi, 0, ',', '.') : ''}}
    </td>
    <td class="text-center align-middle text-danger">{{$d->jenis === 0 ?
        number_format($d->nominal_transaksi, 0, ',', '.') : ''}}
    </td>
    <td class="text-center align-middle">{{number_format($d->running_balance, 0,',','.')}}</td>
    <td class="text-center align-middle">{{$d->nama_rek}}</td>
    <td class="text-center align-middle">{{$d->bank}}</td>
    <td class="text-center align-middle">{{number_format($d->modal_investor, 0, ',', '.')}}</td>
</tr>
@endforeach
