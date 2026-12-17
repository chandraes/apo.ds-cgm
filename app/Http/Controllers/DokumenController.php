<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SendsDocument;
use App\Models\Dokumen\DokumenData;
use App\Models\Dokumen\MutasiRekening;
use App\Services\PrivateDocument;
use App\Support\Upload;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DokumenController extends Controller
{
    use SendsDocument;

    public function index()
    {
        return view('dokumen.index');
    }

    public function mutasi_rekening(Request $request)
    {
        $tahun = $request->tahun ?? Carbon::now()->year;

        $dataTahun = MutasiRekening::select('tahun')->distinct()->get();

        $bulan = [
            '1' => 'Januari',
            '2' => 'Februari',
            '3' => 'Maret',
            '4' => 'April',
            '5' => 'Mei',
            '6' => 'Juni',
            '7' => 'Juli',
            '8' => 'Agustus',
            '9' => 'September',
            '10' => 'Oktober',
            '11' => 'November',
            '12' => 'Desember',
        ];

        // Fetch all records for the specified year in a single query
        $mutasiRekenings = MutasiRekening::where('tahun', $tahun)->get()->keyBy('bulan');

        $data = [];
        for ($i = 1; $i <= 12; $i++) {
            $mutasiRekening = $mutasiRekenings->get($i);
            $data[$i] = [
                'id' => $mutasiRekening ? $mutasiRekening->id : null,
                'tahun' => $tahun,
                'bulan' => $bulan[$i],
                'file' => $mutasiRekening ? $mutasiRekening->file : null,
            ];
        }

        return view('dokumen.mutasi-rekening.index', [
            'tahun' => $tahun,
            'dataTahun' => $dataTahun,
            'data' => $data,
            'bulan' => $bulan,
        ]);
    }

    public function mutasi_rekening_store(Request $request)
    {
        $request->validate([
            'tahun' => 'required|numeric',
            'bulan' => 'required|numeric',
            'file' => Upload::rule('pdf'),
        ]);

        $data['file'] = PrivateDocument::store($request->file('file'), 'files/dokumen/mutasi-rekening');

        MutasiRekening::create([
            'tahun' => $request->tahun,
            'bulan' => $request->bulan,
            'file' => $data['file'],
        ]);

        return redirect()->route('dokumen.mutasi-rekening')->with('success', 'Data berhasil disimpan');
    }

    public function mutasi_rekening_destroy(MutasiRekening $mutasi)
    {
        $mutasi->delete();
        PrivateDocument::delete($mutasi->file);

        return redirect()->route('dokumen.mutasi-rekening')->with('success', 'Data berhasil dihapus');
    }

    public function kirim_wa(MutasiRekening $mutasi, Request $request)
    {
        return $this->sendDocument($request, Carbon::createFromDate($mutasi->tahun, $mutasi->bulan, 1)->locale('id')->translatedFormat('F Y'), $mutasi->file);
    }

    public function kontrak_tambang()
    {
        $data = DokumenData::kontrakTambang()->get();

        return view('dokumen.kontrak-tambang.index', [
            'data' => $data,
        ]);
    }

    public function kontrak_tambang_store(Request $request)
    {
        $data = $request->validate([
            'nama' => 'required',
            'file' => Upload::rule('pdf'),
            'apa_expired' => 'nullable',
            'tanggal_expired' => 'required_if:apa_expired,on',
        ]);

        $data['file'] = PrivateDocument::store($request->file('file'), 'files/dokumen/kontrak-tambang');

        if ($request->filled('apa_expired')) {
            unset($data['apa_expired']);
            $data['tanggal_expired'] = date('Y-m-d', strtotime($data['tanggal_expired']));

        }

        $data['jenis_dokumen'] = 1;

        DokumenData::create($data);

        return redirect()->route('dokumen.kontrak-tambang')->with('success', 'Data berhasil disimpan');
    }

    public function kontrak_tambang_destroy(DokumenData $kontrak_tambang)
    {
        $kontrak_tambang->delete();
        PrivateDocument::delete($kontrak_tambang->file);

        return redirect()->route('dokumen.kontrak-tambang')->with('success', 'Data berhasil dihapus');

    }

    public function kirim_wa_tambang(DokumenData $kontrak_tambang, Request $request)
    {
        return $this->sendDocument($request, $kontrak_tambang->nama, $kontrak_tambang->file);
    }

    public function kontrak_vendor()
    {
        $data = DokumenData::kontrakVendor()->get();

        return view('dokumen.kontrak-vendor.index', [
            'data' => $data,
        ]);
    }

    public function kontrak_vendor_store(Request $request)
    {
        $data = $request->validate([
            'nama' => 'required',
            'file' => Upload::rule('pdf'),
            'apa_expired' => 'nullable',
            'tanggal_expired' => 'required_if:apa_expired,on',
        ]);

        $data['file'] = PrivateDocument::store($request->file('file'), 'files/dokumen/kontrak-vendor');

        if ($request->filled('apa_expired')) {
            unset($data['apa_expired']);
            $data['tanggal_expired'] = date('Y-m-d', strtotime($data['tanggal_expired']));

        }

        $data['jenis_dokumen'] = 2;

        DokumenData::create($data);

        return redirect()->route('dokumen.kontrak-vendor')->with('success', 'Data berhasil disimpan');
    }

    public function kontrak_vendor_destroy(DokumenData $kontrak_vendor)
    {
        $kontrak_vendor->delete();
        PrivateDocument::delete($kontrak_vendor->file);

        return redirect()->route('dokumen.kontrak-vendor')->with('success', 'Data berhasil dihapus');
    }

    public function kirim_wa_vendor(DokumenData $kontrak_vendor, Request $request)
    {
        return $this->sendDocument($request, $kontrak_vendor->nama, $kontrak_vendor->file);
    }

    public function sph()
    {
        $data = DokumenData::sph()->get();

        return view('dokumen.sph.index', [
            'data' => $data,
        ]);
    }

    public function sph_store(Request $request)
    {
        $request->validate([
            'nama' => 'required',
            'file' => Upload::rule('pdf'),
            // 'tanggal_expired' => 'required|date'
        ]);

        $data['file'] = PrivateDocument::store($request->file('file'), 'files/dokumen/sph');

        DokumenData::create([
            'jenis_dokumen' => 3,
            'nama' => $request->nama,
            'file' => $data['file'],
            // 'tanggal_expired' => $request->tanggal_expired
        ]);

        return redirect()->route('dokumen.sph')->with('success', 'Data berhasil disimpan');
    }

    public function sph_destroy(DokumenData $sph)
    {
        $sph->delete();
        PrivateDocument::delete($sph->file);

        return redirect()->route('dokumen.sph')->with('success', 'Data berhasil dihapus');
    }

    public function kirim_wa_sph(DokumenData $sph, Request $request)
    {
        return $this->sendDocument($request, $sph->nama, $sph->file);
    }

    public function company_profile()
    {
        $data = DokumenData::companyProfil()->get();

        return view('company-profile.index', [
            'data' => $data,
        ]);
    }

    public function company_profile_store(Request $request)
    {
        $request->validate([
            'nama' => 'required',
            'file' => Upload::rule('pdf'),
            // 'tanggal_expired' => 'required|date'
        ]);

        $data['file'] = PrivateDocument::store($request->file('file'), 'files/dokumen/company-profile');

        DokumenData::create([
            'jenis_dokumen' => 4,
            'nama' => $request->nama,
            'file' => $data['file'],
            // 'tanggal_expired' => $request->tanggal_expired
        ]);

        return redirect()->route('company-profile')->with('success', 'Data berhasil disimpan');
    }

    public function company_profile_destroy(DokumenData $company_profile)
    {
        $company_profile->delete();
        PrivateDocument::delete($company_profile->file);

        return redirect()->route('company-profile')->with('success', 'Data berhasil dihapus');
    }

    public function kirim_wa_cp(DokumenData $company_profile, Request $request)
    {
        return $this->sendDocument($request, $company_profile->nama, $company_profile->file);
    }
}
