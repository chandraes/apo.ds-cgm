@extends('layouts.app')

@push('css')
<style>
    /* Card Modern */
    .settings-card {
        border: none;
        border-radius: 12px;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.05);
        background: #fff;
        overflow: hidden;
    }

    /* Header Section */
    .settings-header {
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        padding: 25px 30px;
        border-bottom: 1px solid #eee;
    }

    /* === PERBAIKAN IMAGE OVERFLOW === */

    /* 1. Wrapper Kotak Upload */
    .image-upload-box {
        position: relative;
        width: 100%;
        max-width: 250px;
        /* Batas lebar agar tidak terlalu panjang */
        height: 180px;
        /* Tinggi tetap agar rapi */

        border: 2px dashed #dee2e6;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.3s ease;
        background: #f8f9fa;
        overflow: hidden;
        /* PENTING: Potong apapun yang keluar */
    }

    .image-upload-box:hover {
        border-color: #0d6efd;
        background: #f1f7ff;
    }

    /* 2. Style Gambar di dalam kotak */
    .image-upload-box img {
        max-width: 100%;
        /* Tidak boleh lebih lebar dari kotak */
        max-height: 100%;
        /* Tidak boleh lebih tinggi dari kotak */
        object-fit: contain;
        /* Gambar akan menyesuaikan diri agar muat (tidak gepeng/crop) */
        padding: 10px;
        display: block;
    }

    /* 3. Khusus Favicon (Kita buat lebih kecil dan persegi) */
    .favicon-box {
        max-width: 120px !important;
        height: 120px !important;
    }

    /* === END PERBAIKAN === */

    .upload-placeholder {
        text-align: center;
        color: #6c757d;
        pointer-events: none;
    }

    .d-none-input {
        display: none;
    }

    .form-check-input:checked {
        background-color: #dc3545;
        border-color: #dc3545;
    }
</style>
@endpush

@section('content')
<div class="container py-2 py-md-4">
    <div class="row justify-content-center">
        <div class="col-lg-10">

            <form id="companySettings" data-confirm="Simpan identitas {{ $global_app_name }}?" action="{{ route('admin.settings.update') }}" method="POST" enctype="multipart/form-data">
                @csrf

                <div class="settings-card mb-4">
                    <div
                        class="settings-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                        <div>
                            <h4 class="mb-1 fw-bold text-dark"><i class="fa fa-cogs me-2"></i>Pengaturan Aplikasi</h4>
                            <p class="text-muted mb-0 small">Kelola identitas utama aplikasi Anda di sini.</p>
                        </div>

                        <div class="d-flex gap-2 flex-wrap">
                            <a href="{{ route('pengaturan') }}"
                                class="btn btn-outline-secondary px-4 py-2 fw-bold rounded-pill">
                                <i class="fa fa-arrow-left me-1"></i> Kembali
                            </a>
                            <button type="submit" class="btn btn-primary px-4 py-2 fw-bold rounded-pill">
                                <i class="fa fa-save me-1"></i> Simpan
                            </button>
                        </div>
                    </div>

                    <div class="card-body p-4 p-md-5">

                        <div class="row mb-5">
                            <div class="col-md-4 mb-3">
                                <h6 class="fw-bold text-dark">Identitas Umum</h6>
                                <p class="text-muted small">Nama pada halaman masuk, tab browser dan navigasi aplikasi.</p>
                            </div>
                            <div class="col-md-8">
                                <div class="mb-3">
                                    <label for="app_name" class="form-label fw-semibold text-secondary small">NAMA APLIKASI</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-white text-muted border-end-0"><i
                                                class="fa fa-home"></i></span>
                                        <input type="text" id="app_name" name="app_name" required class="form-control border-start-0 ps-0 py-2"
                                            value="{{ old('app_name', $settings['app_name'] ?? '') }}"
                                            placeholder="Default: {{ config('app.name') }}">
                                    </div>
                                    <div class="form-text text-muted fst-italic ms-1">
                                        Gunakan nama aplikasi untuk perusahaan ini.
                                    </div>
                                </div>
                            </div>
                        </div>


                        <hr class="text-muted opacity-25 mb-5">

                        <div class="row mb-5">
                            <div class="col-md-4 mb-3">
                                <h6 class="fw-bold text-dark">Perusahaan</h6>
                                <p class="text-muted small">Identitas disimpan bersama invoice. Format PDF tetap tanpa kop.</p>
                            </div>
                            <div class="col-md-8">
                                <div class="mb-3">
                                    <label for="app_perusahaan" class="form-label fw-semibold text-secondary small">NAMA PERUSAHAAN</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-white text-muted border-end-0"><i
                                                class="fa fa-building"></i></span>
                                        <input type="text" id="app_perusahaan" name="app_perusahaan" required
                                            class="form-control border-start-0 ps-0 py-2"
                                            value="{{ old('app_perusahaan', $settings['app_perusahaan'] ?? '') }}"
                                            placeholder="Contoh: PT. Maju Jaya">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label for="app_singkatan" class="form-label fw-semibold">Singkatan untuk WhatsApp</label>
                                    <input id="app_singkatan" class="form-control mb-3" name="app_singkatan" required maxlength="60"
                                           value="{{ old('app_singkatan', $settings['app_singkatan'] ?? '') }}">
                                    <label for="app_keuangan" class="form-label fw-semibold text-secondary small">Manager Adm &
                                        Keuangan</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-white text-muted border-end-0"><i
                                                class="fa fa-user"></i></span>
                                        <input type="text" id="app_keuangan" name="app_keuangan"
                                            class="form-control border-start-0 ps-0 py-2"
                                            value="{{ old('app_keuangan', $settings['app_keuangan'] ?? '') }}" placeholder="Contoh: ABC">
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <label for="app_alamat" class="form-label fw-semibold text-secondary small">ALAMAT PERUSAHAAN</label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-white text-muted border-end-0"><i
                                                class="fa fa-map-marker"></i></span>
                                        <textarea id="app_alamat" name="app_alamat" class="form-control border-start-0 ps-0 py-2"
                                            rows="2"
                                            placeholder="Alamat lengkap perusahaan...">{{ old('app_alamat', $settings['app_alamat'] ?? '') }}</textarea>
                                    </div>
                                </div>
                            </div>
                        </div>


                        <hr class="text-muted opacity-25 mb-5">
                        <div class="row mb-5">
                            <div class="col-md-4 mb-3">
                                <h6 class="fw-bold text-dark">Logo Aplikasi</h6>
                                <p class="text-muted small">Logo utama yang muncul di Navbar dan Login page. Format:
                                    PNG/JPG, maksimal {{ \App\Support\Upload::limit('logo') }}.</p>
                            </div>
                            <div class="col-md-8">
                                <div class="d-flex flex-column flex-sm-row align-items-start gap-4">

                                    <div class="text-center">
                                        <label for="logoInput" class="image-upload-box shadow-sm" id="logoPreviewBox">
                                            @if(!empty($settings['app_logo']))
                                            <img src="{{ asset('storage/' . $settings['app_logo']) }}"
                                                id="logoPreviewImg">
                                            @else
                                            <div class="upload-placeholder" id="logoPlaceholder">
                                                <i class="fa fa-cloud-upload-alt fs-1"></i>
                                                <div class="small mt-1">Upload Logo</div>
                                            </div>
                                            <img src="" id="logoPreviewImg" style="display:none;">
                                            @endif
                                        </label>
                                        <input type="file" name="app_logo" id="logoInput" class="d-none-input"
                                            accept="image/jpeg,image/png"
                                            onchange="previewImage(this, 'logoPreviewImg', 'logoPlaceholder')">
                                        <label for="logoInput"
                                            class="btn btn-outline-primary btn-sm mt-2 rounded-pill px-3">Pilih
                                            File</label>
                                    </div>

                                    <div class="flex-grow-1">
                                        @if(!empty($settings['app_logo']))
                                        <div class="alert alert-light border rounded-3 p-3">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" name="delete_app_logo"
                                                    id="delLogo">
                                                <label class="form-check-label text-danger fw-semibold" for="delLogo">
                                                    Hapus & Reset ke Default
                                                </label>
                                            </div>
                                            <small class="text-muted d-block mt-1">
                                                Jika diaktifkan, logo custom akan dihapus dan kembali ke logo bawaan
                                                Laravel.
                                            </small>
                                        </div>
                                        @else
                                        <div
                                            class="alert alert-info border-0 bg-info bg-opacity-10 text-info rounded-3 p-3 small">
                                            <i class="fa fa-info-circle me-1"></i> Saat ini menggunakan <strong>Logo
                                                Default</strong> sistem.
                                        </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                        <hr class="text-muted opacity-25 mb-5">

                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <h6 class="fw-bold text-dark">Favicon</h6>
                                <p class="text-muted small">Ikon kecil yang muncul di tab browser. Disarankan ukuran
                                    persegi (32×32 atau 64×64). PNG/ICO, maksimal {{ \App\Support\Upload::limit('favicon') }}.</p>
                            </div>
                            <div class="col-md-8">
                                <div class="d-flex flex-column flex-sm-row align-items-start gap-4">

                                    <div class="text-center">
                                        <label for="favInput" class="image-upload-box favicon-box shadow-sm"
                                            id="favPlaceholderBox">
                                            @if(!empty($settings['app_favicon']))
                                            <img src="{{ asset('storage/' . $settings['app_favicon']) }}"
                                                id="favPreviewImg">
                                            @else
                                            <div class="upload-placeholder" id="favPlaceholder">
                                                <i class="fa fa-globe fs-3"></i>
                                                <div class="small mt-1" style="font-size: 10px">Favicon</div>
                                            </div>
                                            <img src="" id="favPreviewImg" style="display:none;">
                                            @endif
                                        </label>
                                        <input type="file" name="app_favicon" id="favInput" class="d-none-input"
                                            accept=".ico,image/png"
                                            onchange="previewImage(this, 'favPreviewImg', 'favPlaceholder')">
                                        <label for="favInput"
                                            class="btn btn-outline-primary btn-sm mt-2 rounded-pill px-3">Pilih
                                            File</label>
                                    </div>

                                    <div class="flex-grow-1">
                                        @if(!empty($settings['app_favicon']))
                                        <div class="alert alert-light border rounded-3 p-3">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox"
                                                    name="delete_app_favicon" id="delFav">
                                                <label class="form-check-label text-danger fw-semibold" for="delFav">
                                                    Hapus & Reset ke Default
                                                </label>
                                            </div>
                                        </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                    <div class="px-4 pb-4">
                        @if($confirmed)
                            <p class="alert alert-success mb-0">Identitas dokumen lama sudah ditetapkan. Perubahan berikutnya hanya berlaku untuk dokumen baru.</p>
                        @else
                            <div class="border border-warning rounded p-3">
                                <div class="form-check">
                                    <input type="checkbox" name="confirm_legacy" id="confirmLegacy" value="1" class="form-check-input">
                                    <label for="confirmLegacy" class="form-check-label fw-bold">Tetapkan identitas ini untuk invoice lama</label>
                                </div>
                                <p class="small mb-0 mt-2">Centang hanya setelah memeriksa data dan logo. Penetapan ini hanya bisa dilakukan sekali. Invoice yang sudah memiliki identitas tidak akan berubah.</p>
                            </div>
                        @endif
                    </div>
                    <div class="card-footer bg-light p-3 d-block d-md-none text-end">
                        <button type="submit" class="btn btn-primary w-100 fw-bold rounded-pill">
                            <i class="fa fa-save me-1"></i> Simpan Perubahan
                        </button>
                    </div>

                </div>
            </form>
            <section class="card p-4" aria-labelledby="auditTitle">
                <h5 id="auditTitle">10 perubahan terakhir</h5>
                @forelse($changes as $change)
                    <details class="border-top py-2">
                        <summary>{{ $change->created_at }} WIB · Admin #{{ $change->actor_id }}
                            @if($change->confirmed_legacy) · Identitas awal dikonfirmasi @endif
                        </summary>
                        @php
                            $before = json_decode($change->previous, true);
                            $after = json_decode($change->current, true);
                        @endphp
                        @foreach(['app_name'=>'Aplikasi','app_perusahaan'=>'Perusahaan','app_singkatan'=>'Singkatan','app_alamat'=>'Alamat','app_keuangan'=>'Keuangan','app_logo'=>'Logo','app_favicon'=>'Favicon'] as $field=>$label)
                            @if(($before[$field] ?? null) !== ($after[$field] ?? null))
                                <div class="small text-break pt-2"><strong>{{ $label }}</strong> {{ $before[$field] ?? '—' }} → {{ $after[$field] ?? '—' }}</div>
                            @endif
                        @endforeach
                    </details>
                @empty
                    <p class="mb-0">Belum ada perubahan identitas.</p>
                @endforelse
            </section>
        </div>
    </div>
</div>

{{-- Script untuk Instant Image Preview (Tetap sama) --}}
<script>
    document.getElementById('companySettings').addEventListener('submit', function () {
        this.dataset.detail = this.elements.app_perusahaan.value + (this.elements.confirm_legacy?.checked
            ? ' — Tetapkan juga identitas awal untuk seluruh invoice lama yang belum memiliki identitas. Tindakan ini hanya dapat dilakukan sekali.'
            : ' — Perubahan berlaku untuk invoice baru.');
    });
    function previewImage(input, imgId, placeholderId) {
        const preview = document.getElementById(imgId);
        const placeholder = document.getElementById(placeholderId);

        if (input.files && input.files[0]) {
            const reader = new FileReader();

            reader.onload = function(e) {
                preview.src = e.target.result;
                preview.style.display = 'block';
                if(placeholder) if (placeholder) placeholder.style.display = 'none';
            }

            reader.readAsDataURL(input.files[0]);
        }
    }
</script>
@endsection
