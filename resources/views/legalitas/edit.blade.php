<div class="modal fade" id="modalEdit" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" role="dialog"
    aria-labelledby="editLegalitasTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editLegalitasTitle">
                    Edit Legalitas
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form data-confirm="" method="post" enctype="multipart/form-data" id="editForm">
                @csrf
                @method('patch')
                <div class="modal-body">

                    <div class="row">
                        <div class="col-md-12">
                            <div class="mb-3">
                                <label for="edit_legalitas_kategori_id" class="form-label">Kategori</label>
                                <select class="form-select" name="legalitas_kategori_id" id="edit_legalitas_kategori_id" required>
                                    <option value="">Pilih Kategori</option>
                                    @foreach ($kategori as $k)
                                    <option value="{{$k->id}}">{{$k->nama}}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label for="edit_nama" class="form-label">Nama Legalitas</label>
                                <input type="text" class="form-control" name="nama" id="edit_nama" required>
                            </div>
                            <div class="mb-3">
                                <label for="edit_file" class="form-label">File <span class="text-danger">(Kosongkan jika tidak ingin mengganti file!) PDF, maksimal {{ \App\Support\Upload::limit('pdf') }}</span></label>
                                <input type="file" accept="application/pdf" class="form-control" name="file" id="edit_file">
                            </div>
                            <div class="mb-3">
                                <label class="btn btn-primary active">
                                    <input type="checkbox" class="me-2" name="apa_expired" id="edit_apa_expired" autocomplete="off"  />
                                    Apakah dokumen memiliki masa berlaku?
                                </label>
                            </div>
                            <div class="mb-3" id="edit_tgl_ex" style="display: none;">
                                <label for="edit_tanggal_expired" class="form-label">Tanggal kedaluwarsa</label>
                                <input type="text" readonly class="form-control" name="tanggal_expired" id="edit_tanggal_expired">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        Batal
                    </button>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
