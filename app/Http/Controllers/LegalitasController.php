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

    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:100',
            'category' => 'nullable|integer|min:1',
            'page' => 'sometimes|integer|min:1',
            'through' => 'sometimes|integer|min:0',
        ]);
        $through = $request->expectsJson() ? ($filters['through'] ?? null) : null;
        $through ??= (int) LegalitasDokumen::max('id');
        $data = LegalitasDokumen::with('kategori:id,nama')->where('id', '<=', $through)
            ->when($filters['category'] ?? null, fn ($query, $id) => $query->where('legalitas_kategori_id', $id))
            ->when(filled($filters['q'] ?? null), function ($query) use ($filters) {
                $term = '%'.trim($filters['q']).'%';
                $query->where(fn ($q) => $q->where('nama', 'like', $term)
                    ->orWhereHas('kategori', fn ($category) => $category->where('nama', 'like', $term)));
            })->orderBy('legalitas_kategori_id')->orderByDesc('id')
            ->simplePaginate(20, ['*'], 'page', $request->expectsJson() ? ($filters['page'] ?? 1) : 1);

        if ($request->expectsJson()) {
            return response()->json(['rows' => view('legalitas.rows', compact('data'))->render(), 'more' => $data->hasMorePages()]);
        }

        $kategori = LegalitasKategori::orderBy('nama')->get();

        return view('legalitas.index', compact('kategori', 'data', 'through'));
    }

    private function documentData(Request $request, bool $required): array
    {
        $data = $request->validate([
            'legalitas_kategori_id' => 'required|integer|exists:legalitas_kategoris,id',
            'nama' => 'required|string|max:255',
            'file' => Upload::rule('pdf', $required),
            'apa_expired' => 'sometimes|in:on',
            'tanggal_expired' => 'exclude_unless:apa_expired,on|required|date_format:d-m-Y',
        ]);

        $data['tanggal_expired'] = isset($data['tanggal_expired']) ? $request->date('tanggal_expired', 'd-m-Y')->toDateString() : null;
        unset($data['apa_expired']);

        return $data;
    }

    public function store(Request $request)
    {
        $data = $this->documentData($request, true);
        $data['file'] = PrivateDocument::store($request->file('file'), 'files/legalitas');

        LegalitasDokumen::create($data);

        return redirect()->back()->with('success', 'Dokumen berhasil ditambahkan');
    }

    public function update(LegalitasDokumen $legalitas, Request $request)
    {
        $data = $this->documentData($request, false);
        if ($request->hasFile('file')) {
            $oldPath = $legalitas->file;
            $data['file'] = PrivateDocument::store($request->file('file'), 'files/legalitas');
        } else {
            unset($data['file']);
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
            'nama' => 'required|string|max:255|unique:legalitas_kategoris,nama',
        ]);

        LegalitasKategori::create($data);

        return redirect()->back()->with('success', 'Kategori berhasil ditambahkan');
    }

    public function kategori_update(Request $request, $id)
    {
        $data = $request->validate([
            'nama' => 'required|string|max:255|unique:legalitas_kategoris,nama,'.$id,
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
