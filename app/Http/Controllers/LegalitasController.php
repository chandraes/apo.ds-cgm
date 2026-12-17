<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SendsDocument;
use App\Models\Legalitas\LegalitasDokumen;
use App\Models\Legalitas\LegalitasKategori;
use App\Services\PrivateDocument;
use App\Support\Upload;
use Illuminate\Http\Request;

class LegalitasController extends Controller
{
    use SendsDocument;

    public function index()
    {
        $kategori = LegalitasKategori::all();
        $count = LegalitasDokumen::count();

        if ($count > 0) {
            $dokumen = LegalitasDokumen::orderBy('legalitas_kategori_id')->get()->groupBy('legalitas_kategori_id');
        } else {
            $dokumen = LegalitasDokumen::get()->groupBy('legalitas_kategori_id');
        }

        return view('legalitas.index', [
            'kategori' => $kategori,
            'data' => $dokumen,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'legalitas_kategori_id' => 'required',
            'nama' => 'required',
            'file' => Upload::rule('pdf'),
            'apa_expired' => 'nullable',
            'tanggal_expired' => 'required_if:apa_expired,on',
        ]);

        $data['file'] = PrivateDocument::store($request->file('file'), 'files/legalitas');

        if ($request->filled('apa_expired')) {
            unset($data['apa_expired']);
            $data['tanggal_expired'] = date('Y-m-d', strtotime($data['tanggal_expired']));
        }

        LegalitasDokumen::create($data);

        return redirect()->back()->with('success', 'Dokumen berhasil ditambahkan');
    }

    public function update(LegalitasDokumen $legalitas, Request $request)
    {
        $data = $request->validate([
            'legalitas_kategori_id' => 'required',
            'nama' => 'required',
            'file' => Upload::rule('pdf', false),
            'apa_expired' => 'nullable',
            'tanggal_expired' => 'required_if:apa_expired,on',
        ]);

        if ($request->hasFile('file')) {
            $oldPath = $legalitas->file;
            $data['file'] = PrivateDocument::store($request->file('file'), 'files/legalitas');
        } else {
            unset($data['file']);
        }

        if ($request->filled('apa_expired')) {
            unset($data['apa_expired']);
            $data['tanggal_expired'] = date('Y-m-d', strtotime($data['tanggal_expired']));
        } else {
            $data['tanggal_expired'] = null;
        }

        $legalitas->update($data);
        if (isset($oldPath)) {
            PrivateDocument::delete($oldPath);
        }

        return redirect()->back()->with('success', 'Dokumen berhasil diubah');
    }

    public function destroy(LegalitasDokumen $legalitas)
    {
        $legalitas->delete();
        PrivateDocument::delete($legalitas->file);

        return redirect()->back()->with('success', 'Dokumen berhasil dihapus');
    }

    public function kirim_wa(LegalitasDokumen $legalitas, Request $request)
    {
        return $this->sendDocument($request, $legalitas->nama, $legalitas->file);
    }

    public function kategori_store(Request $request)
    {
        $data = $request->validate([
            'nama' => 'required|unique:legalitas_kategoris,nama',
        ]);

        LegalitasKategori::create($data);

        return redirect()->back()->with('success', 'Kategori berhasil ditambahkan');
    }

    public function kategori_update(Request $request, $id)
    {
        $data = $request->validate([
            'nama' => 'required|unique:legalitas_kategoris,nama,'.$id,
        ]);

        LegalitasKategori::find($id)->update($data);

        return redirect()->back()->with('success', 'Kategori berhasil diubah');
    }

    public function kategori_destroy($id)
    {
        $check = LegalitasDokumen::where('legalitas_kategori_id', $id)->count();

        if ($check > 0) {
            return redirect()->back()->with('error', 'Kategori tidak bisa dihapus karena masih terdapat dokumen yang terkait');
        }

        LegalitasKategori::find($id)->delete();

        return redirect()->back()->with('success', 'Kategori berhasil dihapus');
    }
}
