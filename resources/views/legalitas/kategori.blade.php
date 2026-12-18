<div class="modal fade" id="jabatan" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" role="dialog"
    aria-labelledby="jabatanTitleId" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="jabatanTitleId">Kategori Legalitas</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <table class="table table-responsive table-bordered table-hover">
                    <thead class="table-success">
                        <tr>
                            <th class="text-center align-middle">No</th>
                            <th class="text-center align-middle">Nama Kategori</th>
                            <th class="text-center align-middle">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($kategori as $j)
                        <tr>
                            <td class="text-center align-middle">{{$loop->iteration}}</td>
                            <td class="text-center align-middle">
                                <form action="{{route('legalitas.kategori-update', $j->id)}}" method="post"
                                    data-confirm="">
                                    @csrf
                                    @method('patch')
                                    <input type="text" class="form-control" name="nama"
                                        id="nama_jabatan-{{$j->id}}" required placeholder=""
                                        value="{{$j->nama}}" readonly>
                                    <div class="btn-group mt-2" role="group" aria-label="Save or cancel"
                                        id="buttonJabatan-{{$j->id}}" hidden>
                                        <button type="submit" class="btn btn-success">Simpan</button>
                                        <a onclick="toggleNamaJabatan({{$j->id}})" type="button"
                                            class="btn btn-secondary">Batal</a>
                                    </div>
                                </form>
                            </td>
                            <td class="text-center align-middle">
                                {{-- button to submit form #updateJabatan --}}

                                <a onclick="toggleNamaJabatan({{$j->id}})" aria-label="Ubah kategori" class="btn btn-warning"><i
                                        class="fa fa-edit"></i></a>
                                {{-- form delete with confirmation --}}
                                <form action="{{route('legalitas.kategori-destroy', $j->id)}}" method="post"
                                    class="d-inline" data-approve="Ya, hapus" data-progress="Sedang menghapus…" data-confirm="Hapus kategori {{ $j->nama }}?">
                                    @csrf
                                    @method('delete')
                                    <button type="submit" class="btn btn-danger"
                                        aria-label="Hapus kategori"><i
                                            class="fa fa-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
                <form data-confirm="" action="{{route('legalitas.kategori-store')}}" method="post">
                    @csrf
                    <div class="input-group mb-3 mt-3">
                        <input type="text" class="form-control" name="nama" id="nama_jabatan_tambah"
                            required placeholder="Nama Kategori" required>
                        <button type="submit" class="btn btn-primary">Tambah</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
