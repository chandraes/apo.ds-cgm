<?php

use App\Http\Controllers\BillingController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DocumentAccessController;
use App\Http\Controllers\DokumenController;
use App\Http\Controllers\FormDepositController;
use App\Http\Controllers\FormDevidenController;
use App\Http\Controllers\FormLainController;
use App\Http\Controllers\FormPpnController;
use App\Http\Controllers\FormSupplierController;
use App\Http\Controllers\FormTransaksiController;
use App\Http\Controllers\HistoriController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvestorController;
use App\Http\Controllers\InvoicePpnController;
use App\Http\Controllers\KasPerSupplierController;
use App\Http\Controllers\LegalitasController;
use App\Http\Controllers\NotaBayarController;
use App\Http\Controllers\NotaTagihanController;
use App\Http\Controllers\PajakController;
use App\Http\Controllers\PengaturanController;
use App\Http\Controllers\RekapController;
use App\Http\Controllers\RekeningController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StatistikController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TelegramGroupController;
use App\Http\Controllers\WaController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return redirect('/login')->with('status', 'Please login to continue.');
});

Route::get('/documents/open/{path}', DocumentAccessController::class)
    ->where('path', '.*')->middleware('signed')->name('documents.open');

Auth::routes([
    'register' => false,
]);

Route::group(['middleware' => ['auth']], function () {
    Route::get('/home', [HomeController::class, 'index'])->name('home');

    Route::group(['middleware' => ['role:admin']], function () {

        Route::prefix('admin')->group(function () {
            Route::get('/settings', [SettingController::class, 'index'])->name('admin.settings.index');
            Route::post('/settings', [SettingController::class, 'update'])->name('admin.settings.update');
        });
        // ROUTE PENGATURAN
        Route::view('pengaturan', 'pengaturan.index')->name('pengaturan');
        Route::prefix('pengaturan')->group(function () {
            Route::get('/wa', [WaController::class, 'index'])->name('pengaturan.wa');
            Route::get('/wa/get-wa-group', [WaController::class, 'get_group_wa'])->name('pengaturan.wa.get-group-wa');
            Route::patch('/wa/{group_wa}/update', [WaController::class, 'update'])->name('pengaturan.wa.update');
            Route::patch('/wa/{group}/mode', [WaController::class, 'mode'])->whereNumber('group')->middleware('throttle:30,1')->name('pengaturan.wa.mode');
            Route::get('/wa/monitor', [WaController::class, 'monitor'])->name('pengaturan.wa.monitor');
            Route::post('/telegram/sync', [TelegramGroupController::class, 'sync'])->middleware('throttle:6,1')->name('pengaturan.telegram.sync');
            Route::prefix('telegram/{group}')->whereNumber('group')->middleware('throttle:15,1')->controller(TelegramGroupController::class)->group(function (): void {
                Route::patch('/', 'update')->name('pengaturan.telegram.update');
                Route::post('/test', 'test')->name('pengaturan.telegram.test');
            });

            Route::get('/akun', [PengaturanController::class, 'index'])->name('pengaturan.akun');
            Route::post('/akun/store', [PengaturanController::class, 'store'])->name('pengaturan.akun.store');
            Route::patch('/akun/{akun}/update', [PengaturanController::class, 'update'])->name('pengaturan.akun.update');
            Route::delete('/akun/{akun}/delete', [PengaturanController::class, 'destroy'])->name('pengaturan.akun.delete');
        });

        Route::get('/histori-pesan', [HistoriController::class, 'index'])->name('histori-pesan');
        Route::get('/histori-pesan/{pesanWa}/attempts', [HistoriController::class, 'attempts'])->whereNumber('pesanWa')->name('histori.attempts');
        Route::post('/histori-pesan/resend/{pesanWa}', [HistoriController::class, 'resend'])->whereNumber('pesanWa')->middleware('throttle:20,1')->name('histori.resend');
        Route::delete('/histori-pesan/delete-sended', [HistoriController::class, 'delete_sended'])->name('histori.delete-sended');
        // END ROUTE PENGATURAN

        Route::prefix('legalitas')->group(function () {

            Route::prefix('kategori')->group(function () {
                Route::post('/store', [LegalitasController::class, 'kategori_store'])->name('legalitas.kategori-store');
                Route::patch('/update/{id}', [LegalitasController::class, 'kategori_update'])->name('legalitas.kategori-update');
                Route::delete('/destroy/{id}', [LegalitasController::class, 'kategori_destroy'])->name('legalitas.kategori-destroy');
            });

            Route::get('/', [LegalitasController::class, 'index'])->name('legalitas');
            Route::post('/store', [LegalitasController::class, 'store'])->name('legalitas.store');
            Route::patch('/update/{legalitas}', [LegalitasController::class, 'update'])->name('legalitas.update');
            Route::delete('/destroy/{legalitas}', [LegalitasController::class, 'destroy'])->name('legalitas.destroy');

            Route::post('/kirim-wa/{legalitas}', [LegalitasController::class, 'kirim_wa'])->name('legalitas.kirim-wa');

        });

        Route::prefix('dokumen')->group(function () {
            Route::get('/', [DokumenController::class, 'index'])->name('dokumen');

            Route::prefix('mutasi-rekening')->group(function () {
                Route::get('/', [DokumenController::class, 'mutasi_rekening'])->name('dokumen.mutasi-rekening');
                Route::post('/store', [DokumenController::class, 'mutasi_rekening_store'])->name('dokumen.mutasi-rekening.store');
                Route::delete('/destroy/{mutasi}', [DokumenController::class, 'mutasi_rekening_destroy'])->name('dokumen.mutasi-rekening.destroy');
                Route::post('/kirim-wa/{mutasi}', [DokumenController::class, 'kirim_wa'])->name('dokumen.mutasi-rekening.kirim-wa');
            });

            Route::prefix('kontrak-tambang')->group(function () {
                Route::get('/', [DokumenController::class, 'kontrak_tambang'])->name('dokumen.kontrak-tambang');
                Route::post('/store', [DokumenController::class, 'kontrak_tambang_store'])->name('dokumen.kontrak-tambang.store');
                Route::delete('/destroy/{kontrak_tambang}', [DokumenController::class, 'kontrak_tambang_destroy'])->name('dokumen.kontrak-tambang.destroy');
                Route::post('/kirim-wa/{kontrak_tambang}', [DokumenController::class, 'kirim_wa_tambang'])->name('dokumen.kontrak-tambang.kirim-wa');
            });

            Route::prefix('kontrak-vendor')->group(function () {
                Route::get('/', [DokumenController::class, 'kontrak_vendor'])->name('dokumen.kontrak-vendor');
                Route::post('/store', [DokumenController::class, 'kontrak_vendor_store'])->name('dokumen.kontrak-vendor.store');
                Route::delete('/destroy/{kontrak_vendor}', [DokumenController::class, 'kontrak_vendor_destroy'])->name('dokumen.kontrak-vendor.destroy');
                Route::post('/kirim-wa/{kontrak_vendor}', [DokumenController::class, 'kirim_wa_vendor'])->name('dokumen.kontrak-vendor.kirim-wa');
            });

            Route::prefix('sph')->group(function () {
                Route::get('/', [DokumenController::class, 'sph'])->name('dokumen.sph');
                Route::post('/store', [DokumenController::class, 'sph_store'])->name('dokumen.sph.store');
                Route::delete('/destroy/{sph}', [DokumenController::class, 'sph_destroy'])->name('dokumen.sph.destroy');
                Route::post('/kirim-wa/{sph}', [DokumenController::class, 'kirim_wa_sph'])->name('dokumen.sph.kirim-wa');
            });
        });

        Route::prefix('company-profile')->group(function () {
            Route::get('/', [DokumenController::class, 'company_profile'])->name('company-profile');
            Route::post('/store', [DokumenController::class, 'company_profile_store'])->name('company-profile.store');
            Route::delete('/destroy/{company_profile}', [DokumenController::class, 'company_profile_destroy'])->name('company-profile.destroy');
            Route::post('/kirim-wa/{company_profile}', [DokumenController::class, 'kirim_wa_cp'])->name('company-profile.kirim-wa');
        });
    });

    // ROUTE DB
    Route::view('db', 'db.index')->name('db')->middleware('role:admin,user');
    Route::prefix('db')->group(function () {
        Route::group(['middleware' => ['role:admin,user']], function () {
            Route::get('/customer', [CustomerController::class, 'index'])->name('db.customer');
            Route::patch('/customer/{customer}/update-harga', [CustomerController::class, 'update_harga'])->name('db.customer.update-harga');
        });
        Route::group(['middleware' => ['role:admin']], function () {
            Route::post('/customer/store', [CustomerController::class, 'store'])->name('db.customer.store');
            Route::patch('/customer/{customer}/update', [CustomerController::class, 'update'])->name('db.customer.update');
            Route::delete('/customer/{customer}/delete', [CustomerController::class, 'destroy'])->name('db.customer.delete');

            Route::get('/investor', [InvestorController::class, 'index'])->name('db.investor');
            Route::post('/investor/store', [InvestorController::class, 'store'])->name('db.investor.store');
            Route::patch('/investor/{investor}/update', [InvestorController::class, 'update'])->name('db.investor.update');
            Route::delete('/investor/{investor}/delete', [InvestorController::class, 'destroy'])->name('db.investor.delete');

            Route::get('/supplier', [SupplierController::class, 'index'])->name('db.supplier');
            Route::post('/supplier/store', [SupplierController::class, 'store'])->name('db.supplier.store');
            Route::patch('/supplier/{supplier}/update', [SupplierController::class, 'update'])->name('db.supplier.update');
            Route::delete('/supplier/{supplier}/delete', [SupplierController::class, 'destroy'])->name('db.supplier.delete');

            Route::get('/rekening', [RekeningController::class, 'index'])->name('db.rekening');
            Route::patch('/rekening/{rekening}/update', [RekeningController::class, 'update'])->name('db.rekening.update');
        });
    });

    Route::group(['middleware' => ['role:admin,user,investor']], function () {
        Route::get('rekap', [RekapController::class, 'index'])->name('rekap');
        Route::prefix('rekap')->group(function () {
            Route::get('/kas-besar', [RekapController::class, 'kas_besar'])->name('rekap.kas-besar');
            Route::get('/kas-besar/print/{bulan}/{tahun}', [RekapController::class, 'kas_besar_print'])->name('rekap.kas-besar.print');
            Route::get('/kas-besar/detail-tagihan/{invoice}', [RekapController::class, 'detail_tagihan'])->name('rekap.kas-besar.detail-tagihan');
            Route::get('/kas-besar/detail-bayar/{invoice}', [RekapController::class, 'detail_bayar'])->name('rekap.kas-besar.detail-bayar');

            Route::get('/kas-supplier', [RekapController::class, 'kas_supplier'])->name('rekap.kas-supplier');
            Route::get('/kas-supplier/print/{bulan}/{tahun}/{supplier}', [RekapController::class, 'kas_supplier_print'])->name('rekap.kas-supplier.print');
            Route::get('/kas-supplier/detail-bayar/{invoice}', [RekapController::class, 'detail_bayar_supplier'])->name('rekap.kas-supplier.detail-bayar');
            Route::get('/kas-supplier/detail-bayar/print/{invoice}', [RekapController::class, 'detail_bayar_supplier_pdf'])->name('rekap.kas-supplier.detail-bayar.print');

            Route::get('/invoice/{customer}', [RekapController::class, 'rekap_invoice'])->name('rekap.invoice');

            Route::get('/statistik/{customer}', [StatistikController::class, 'index'])->name('statistik.index');
            Route::get('/statistik/{customer}/print', [StatistikController::class, 'print'])->name('statistik.print');
        });
    });

    // END ROUTE REKAP
    Route::group(['middleware' => ['role:admin,user']], function () {
        Route::get('/billing', [BillingController::class, 'index'])->name('billing');
        Route::prefix('billing')->group(function () {

            Route::get('/form-ppn', [FormPpnController::class, 'index'])->name('form-ppn');
            Route::post('/form-ppn/bayar/{invoice}', [FormPpnController::class, 'bayar'])->name('form-ppn.bayar');

            Route::get('/form-deposit/masuk', [FormDepositController::class, 'masuk'])->name('form-deposit.masuk');
            Route::post('/form-deposit/masuk/store', [FormDepositController::class, 'masuk_store'])->name('form-deposit.masuk.store');
            Route::get('/form-deposit/keluar', [FormDepositController::class, 'keluar'])->name('form-deposit.keluar');
            Route::post('/form-deposit/keluar/store', [FormDepositController::class, 'keluar_store'])->name('form-deposit.keluar.store');

            Route::get('billing/deviden', [FormDevidenController::class, 'index'])->name('billing.deviden.index');
            Route::post('billing/deviden/store', [FormDevidenController::class, 'store'])->name('billing.deviden.store');

            Route::get('/form-lain/masuk', [FormLainController::class, 'masuk'])->name('form-lain.masuk');
            Route::post('/form-lain/masuk/store', [FormLainController::class, 'masuk_store'])->name('form-lain.masuk.store');
            Route::get('/form-lain/keluar', [FormLainController::class, 'keluar'])->name('form-lain.keluar');
            Route::post('/form-lain/keluar/store', [FormLainController::class, 'keluar_store'])->name('form-lain.keluar.store');

            Route::get('/form-supplier/titipan', [FormSupplierController::class, 'titipan'])->name('form-supplier.titipan');
            Route::post('/form-supplier/titipan/store', [FormSupplierController::class, 'titipan_store'])->name('form-supplier.titipan-store');
            Route::get('/form-supplier/get-rek-supplier/{id}', [FormSupplierController::class, 'getRekSupplier'])->name('form-supplier.get-rek-supplier');
            Route::get('/form-supplier/pengembalian', [FormSupplierController::class, 'pengembalian'])->name('form-supplier.pengembalian');
            Route::post('/fomr-supplier/pengembalian/store', [FormSupplierController::class, 'pengembalian_store'])->name('form-supplier.pengembalian-store');

            Route::get('/form-transaksi/tambah/{customer}', [FormTransaksiController::class, 'tambah'])->name('form-transaksi.tambah');
            Route::post('/form-transaksi/tambah-store', [FormTransaksiController::class, 'tambah_store'])->name('form-transaksi.tambah-store');
            Route::patch('/form-transaksi/edit/{transaksi}', [FormTransaksiController::class, 'edit_store'])->name('form-transaksi.edit_storebab');
            Route::delete('/form-transaksi/delete/{transaksi}', [FormTransaksiController::class, 'delete'])->name('form-transaksi.delete');
            Route::post('/form-transaksi/lanjutkan/{customer}', [FormTransaksiController::class, 'lanjutkan'])->name('form-transaksi.lanjutkan');

            Route::prefix('nota-tagihan')->group(function () {
                Route::get('/{customer}', [NotaTagihanController::class, 'index'])->name('nota-tagihan.index');
                Route::patch('/edit/{transaksi}', [NotaTagihanController::class, 'edit_store'])->name('nota-tagihan.edit_store');
                Route::post('/{customer}/cut-off', [NotaTagihanController::class, 'cutoff'])->name('nota-tagihan.cutoff');

                Route::prefix('keranjang')->group(function () {
                    Route::get('/{customer}', [NotaTagihanController::class, 'keranjang'])->name('nota-tagihan.keranjang');
                    Route::post('/delete/{transaksi}', [NotaTagihanController::class, 'keranjang_delete'])->name('nota-tagihan.keranjang.delete');
                    Route::post('/lanjutkan/{customer}', [NotaTagihanController::class, 'keranjang_lanjut'])->name('nota-tagihan.keranjang.lanjutkan');
                });
            });

            Route::get('/nota-bayar', [NotaBayarController::class, 'index'])->name('nota-bayar.index');
            Route::post('/nota-bayar/{supplier}/cutoff', [NotaBayarController::class, 'cutoff'])->name('nota-bayar.cutoff');

            Route::prefix('invoice-ppn')->group(function () {
                Route::get('/{customer}', [InvoicePpnController::class, 'index'])->name('invoice-ppn.index');
                Route::post('/{customer}/cutoff', [InvoicePpnController::class, 'cutoff'])->name('invoice-ppn.cutoff');

                Route::prefix('keranjang')->group(function () {
                    Route::get('/{customer}', [InvoicePpnController::class, 'keranjang'])->name('invoice-ppn.keranjang');
                    Route::post('/delete/{transaksi}', [InvoicePpnController::class, 'keranjang_delete'])->name('invoice-ppn.keranjang.delete');
                    Route::post('/lanjutkan/{customer}', [InvoicePpnController::class, 'keranjang_lanjut'])->name('invoice-ppn.keranjang.lanjutkan');
                });
            });

        });

        Route::prefix('pajak')->group(function () {
            Route::get('/', [PajakController::class, 'index'])->name('pajak.index');
            Route::get('/detail-tagihan/{invoice}', [PajakController::class, 'detail_tagihan'])->name('pajak.detail-tagihan');
            Route::get('/detail-ppn/{invoice}', [PajakController::class, 'detail_ppn'])->name('pajak.detail-ppn');

            Route::prefix('rekap-ppn')->group(function () {
                Route::get('/', [PajakController::class, 'rekap_ppn'])->name('pajak.rekap-ppn');
                Route::get('/masukan/{rekapPpn}', [PajakController::class, 'rekap_ppn_masukan_detail'])->name('pajak.rekap-ppn.masukan');
                Route::get('/keluaran/{rekapPpn}', [PajakController::class, 'rekap_ppn_keluaran_detail'])->name('pajak.rekap-ppn.keluaran');
            });

            Route::prefix('ppn-masukan')->group(function () {
                Route::get('/', [PajakController::class, 'ppn_masukan'])->name('pajak.ppn-masukan');
                Route::patch('/store-faktur/{ppnMasukan}', [PajakController::class, 'ppn_masukan_store_faktur'])->name('pajak.ppn-masukan.store-faktur');
                Route::post('/keranjang-store', [PajakController::class, 'ppn_masukan_keranjang_store'])->name('pajak.ppn-masukan.keranjang-store');
                Route::post('/keranjang-destroy/{ppnMasukan}', [PajakController::class, 'ppn_masukan_keranjang_destroy'])->name('pajak.ppn-masukan.keranjang-destroy');
                Route::post('/keranjang-lanjut', [PajakController::class, 'ppn_masukan_keranjang_lanjut'])->name('pajak.ppn-masukan.keranjang-lanjut');
            });

            Route::prefix('ppn-keluaran')->group(function () {
                Route::get('/', [PajakController::class, 'ppn_keluaran'])->name('pajak.ppn-keluaran');
                Route::post('/expired/{ppnKeluaran}', [PajakController::class, 'ppn_keluaran_expired'])->name('pajak.ppn-keluaran.expired');
                Route::patch('/store-faktur/{ppnKeluaran}', [PajakController::class, 'ppn_keluaran_store_faktur'])->name('pajak.ppn-keluaran.store-faktur');
                Route::get('/keranjang', [PajakController::class, 'ppn_keluaran_keranjang'])->name('pajak.ppn-keluaran.keranjang');
                Route::post('/keranjang-store', [PajakController::class, 'ppn_keluaran_keranjang_store'])->name('pajak.ppn-keluaran.keranjang-store');
                Route::post('/keranjang-destroy/{ppnKeluaran}', [PajakController::class, 'ppn_keluaran_keranjang_destroy'])->name('pajak.ppn-keluaran.keranjang-destroy');
                Route::post('/keranjang-lanjut', [PajakController::class, 'ppn_keluaran_keranjang_lanjut'])->name('pajak.ppn-keluaran.keranjang-lanjut');
            });
        });

    });

    Route::group(['middleware' => ['role:supplier']], function () {
        Route::get('/kas-per-supplier', [KasPerSupplierController::class, 'index'])->name('kas-per-supplier');
        Route::get('/kas-per-supplier/print/{bulan}/{tahun}', [KasPerSupplierController::class, 'print'])->name('kas-per-supplier.print');
        Route::get('/kas-per-supplier/detail-bayar/{invoice}', [KasPerSupplierController::class, 'detail_bayar'])->name('kas-per-supplier.detail-bayar');
        Route::get('/kas-per-supplier/detail-bayar/print/{invoice}', [KasPerSupplierController::class, 'detail_bayar_print'])->name('kas-per-supplier.detail-bayar.print');
    });
});
