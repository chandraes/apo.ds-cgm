@extends('layouts.app')
@section('content')
<section class="container legal">
    <a href="{{ route('home') }}" class="small text-decoration-none"><i class="fa fa-angle-left"></i> Dashboard</a>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3 mt-2">
        <h1 class="h3 fw-bold mb-0">Legalitas</h1>
        <div class="d-flex gap-2 flex-wrap">
            <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#jabatan"><i class="fa fa-folder-open-o"></i> Kategori</button>
            <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#modalCreate"><i class="fa fa-plus"></i> Tambah dokumen</button>
        </div>
    </div>
    <form class="row g-2 mb-3" action="{{ route('legalitas') }}" method="get">
        <div class="col-12 col-md-6">
            <input type="search" name="q" maxlength="100" value="{{ request('q') }}" class="form-control" aria-label="Cari dokumen atau kategori" placeholder="Cari dokumen atau kategori">
        </div>
        <div class="col-8 col-md-4">
            <select id="filterCategory" class="form-select" name="category" aria-label="Kategori">
                <option value="">Semua kategori</option>
                @foreach ($kategori as $item)
                    <option value="{{ $item->id }}" @selected(request('category') == $item->id)>{{ $item->nama }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-4 col-md-2"><button class="btn btn-dark w-100" type="submit"><i class="fa fa-search"></i> Cari</button></div>
    </form>
    <div class="legal-list">
        <table class="table table-bordered align-middle table-hover w-100" id="documents">
            <thead class="table-success"><tr>
                <th>No</th><th>Dokumen dan kategori</th><th>Berlaku hingga</th><th>Aksi</th>
            </tr></thead>
            <tbody>@include('legalitas.rows')</tbody>
        </table>
    </div>
    <div id="legalLoading" role="status" hidden>Memuat dokumen…</div>
    <button id="legalRetry" class="btn btn-outline-danger" hidden>Gagal memuat. Coba lagi</button>
</section>
@include('legalitas.kategori')
@include('legalitas.create')
@include('legalitas.edit')
@include('legalitas.kirim-wa')
@endsection

@push('css')
<link rel="stylesheet" href="{{ asset('assets/css/dt.min.css') }}">
<link rel="stylesheet" href="{{ asset('assets/css/select2.css') }}?v=2">
<link rel="stylesheet" href="{{ asset('assets/js/flatpickr/flatpickr.min.css') }}">
<style>
.legal-list table.table { table-layout:fixed; --bs-table-border-color:#becdc7; font-size:.93rem; margin:0!important }
.legal-list :is(td,th) { overflow-wrap:anywhere; vertical-align:middle }
.legal-list th:first-child { width:6% }
.legal-list th:nth-child(3) { width:19% }
.legal-list th:last-child { width:39% }
.legal-list .dt-scroll-headInner,.legal-list .dt-scroll-headInner table { width:100%!important }
.legal-actions {display:flex; align-items:center; flex-wrap:wrap; gap:.5rem}
.legal-actions .btn {white-space:nowrap; min-height:36px}
.legal .select2-selection--single,.modal .select2-selection--single {min-height:38px; padding:4px}
.legal-list .dt-scroll-body {overscroll-behavior:contain}
@media(max-width:767px) {
    .legal-list .dt-scroll-head { display:none }
    .legal-list table,.legal-list tbody,.legal-list tr,.legal-list td {display:block; width:100%!important}
    .legal-list colgroup,.legal-list thead,.legal-list tfoot {display:none}
    .legal-list tbody tr {display:grid;grid-template-columns:2rem minmax(0,1fr);border:1px solid #aec9bb;border-radius:12px;background:white;margin-bottom:.65rem;padding:.75rem;gap:.45rem}
    .legal-list tbody td {border:0!important; padding:0!important;box-shadow:none!important}
    .legal-list td:first-child {background:#d1e7dd;border-radius:6px;align-self:start}
    .legal-list td:nth-child(3) {grid-column:2;font-size:.88rem}
    .legal-list td:nth-child(3)::before {content:'Berlaku hingga ';color:#55615e}
    .legal-list td:last-child {grid-column:1/-1}
    .legal-list td.dt-empty {background:white}
    .legal-actions {display:grid;grid-template-columns:1fr 1fr;gap:.4rem}
    .legal-actions .btn {width:100%;min-height:40px;align-content:center}
}
</style>
@endpush
@push('js')
<script src="{{ asset('assets/js/dt5.min.js') }}"></script>
<script src="{{ asset('assets/plugins/select2/select2.full.min.js') }}"></script>
<script src="{{ asset('assets/js/flatpickr/flatpickr.js') }}"></script>
<script src="{{ asset('assets/js/cleave.min.js') }}"></script>
@include('partials.scroll-rows')
<script>
function toggleNamaJabatan(id) {
    const input = document.getElementById('nama_jabatan-'+id);
    input.readOnly = !input.readOnly;
    if (input.readOnly) input.value = input.defaultValue;
    else input.focus();
    document.getElementById('buttonJabatan-'+id).hidden = input.readOnly;
}
$(function () {
    const table = $('#documents').DataTable({
        paging:false,ordering:false,searching:false,info:false,autoWidth:false,
        scrollY:'54vh',language:{emptyTable:'Tidak ada dokumen yang cocok.'}
    });
    scrollRows(table,'legal',@js(route('legalitas')), @js(array_merge(array_filter(request()->only('category','q'), 'filled'),['through'=>$through])), @json($data->hasMorePages()),true);
    $('#filterCategory').select2({width:'100%'});
    for (const prefix of ['', 'edit_']) {
        const select = $('#'+prefix+'legalitas_kategori_id');
        select.select2({dropdownParent:select.closest('.modal'),width:'100%'});
        const input = document.getElementById(prefix+'tanggal_expired');
        flatpickr(input,{dateFormat:'d-m-Y'});
        $('#'+prefix+'apa_expired').on('change',function(){
            $('#'+prefix+'tgl_ex').toggle(this.checked);
            input.disabled = !this.checked;
            if (!this.checked) input._flatpickr.clear();
        }).trigger('change');
    }
    new Cleave('#tujuan',{delimiter:'-',blocks:[4,4,8],numericOnly:true});
    for (const id of ['modalEdit','kirimWaModal']) {
        document.getElementById(id).addEventListener('show.bs.modal',event=>{
            const button = event.relatedTarget;
            const row = button.closest('.legal-actions').dataset;
            const form = event.target.querySelector('form');
            form.reset();
            form.action=button.dataset.url;
            if (id==='modalEdit') {
                $('#edit_nama').val(row.name);
                $('#edit_legalitas_kategori_id').val(row.category).trigger('change');
                $('#edit_apa_expired').prop('checked',!!row.date).trigger('change');
                document.getElementById('edit_tanggal_expired')._flatpickr.setDate(row.date,false,'d-m-Y');
            } else $('#nama_dokumen_wa').val(row.name);
        });
    }
    document.addEventListener('submit',event=>{
        const form = event.target;
        if (!form.closest('.modal') || !form.hasAttribute('data-confirm') || form.querySelector('[value="delete"]')) return;
        const name = form.querySelector('[name="nama"]')?.value;
        if (form.id==='waForm') form.dataset.confirm='Kirim '+$('#nama_dokumen_wa').val()+' ke '+$('#tujuan').val()+'?';
        else form.dataset.confirm=(form.id==='editForm' || form.querySelector('[value="patch"]')?'Ubah ':'Tambah ')+(form.closest('#jabatan')?'kategori ':'dokumen ')+name+'?';
    },true);
});
</script>
@endpush
