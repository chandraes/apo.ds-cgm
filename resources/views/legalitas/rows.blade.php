@foreach ($data as $doc)
@php
    $expiry = $doc->tanggal_expired ? \Carbon\CarbonImmutable::parse($doc->tanggal_expired) : null;
    $warning = $expiry && $expiry->lte(today()->addDays(45));
@endphp
<tr>
    <td class="text-center">{{ $data->firstItem() + $loop->index }}</td>
    <td>
        <strong>{{ $doc->nama }}</strong>
        <div class="small text-secondary">{{ $doc->kategori?->nama ?? 'Tanpa kategori' }}</div>
    </td>
    <td>
        <span @class(['text-danger fw-semibold' => $warning])>{{ $expiry?->format('d-m-Y') ?? 'Tidak dibatasi' }}</span>
        @if ($warning)
            <div class="small text-danger">{{ $expiry->lt(today()) ? 'Kedaluwarsa' : 'Segera berakhir' }}</div>
        @endif
    </td>
    <td>
        <div class="legal-actions" data-name="{{ $doc->nama }}" data-category="{{ $doc->legalitas_kategori_id }}" data-date="{{ $expiry?->format('d-m-Y') }}">
            <a class="btn btn-sm btn-outline-primary" href="{{ \App\Services\PrivateDocument::url($doc->file) }}" target="_blank" rel="noopener"><i class="fa fa-file-pdf-o"></i> Lihat</a>
            <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#kirimWaModal" data-url="{{ route('legalitas.kirim-wa',$doc) }}"><i class="fa fa-whatsapp"></i> Kirim</button>
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#modalEdit" data-url="{{ route('legalitas.update',$doc) }}"><i class="fa fa-pencil"></i> Ubah</button>
            <form action="{{ route('legalitas.destroy',$doc) }}" method="post" data-approve="Ya, hapus" data-progress="Sedang menghapus…" data-confirm="Hapus dokumen {{ $doc->nama }}?" data-detail="Berkas PDF juga akan dihapus.">
                @csrf
                @method('delete')
                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa fa-trash"></i> Hapus</button>
            </form>
        </div>
    </td>
</tr>
@endforeach
