<?php

namespace App\Http\Controllers;

use App\Services\CompanyIdentity;
use App\Support\Upload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SettingController extends Controller
{
    public function index()
    {
        return view('admin.settings.index', [
            'settings' => CompanyIdentity::current(),
            'confirmed' => CompanyIdentity::legacyConfirmed(),
            'changes' => DB::table('identity_changes')->orderByDesc('id')->limit(10)->get(),
        ]);
    }

    public function update(Request $request)
    {
        $values = $request->validate([
            'app_name' => 'required|string|max:255',
            'app_perusahaan' => 'required|string|max:255',
            'app_singkatan' => 'required|string|max:60',
            'app_alamat' => 'nullable|string|max:1000',
            'app_keuangan' => 'nullable|string|max:255',
            'app_logo' => Upload::rule('logo', false),
            'app_favicon' => Upload::rule('favicon', false),
            'confirm_legacy' => 'sometimes|accepted',
            'delete_app_logo' => 'sometimes|accepted|prohibits:app_logo',
            'delete_app_favicon' => 'sometimes|accepted|prohibits:app_favicon',
        ]);
        $stored = [];
        try {
            foreach (['app_logo' => 'settings/logo', 'app_favicon' => 'settings/favicon'] as $key => $folder) {
                unset($values[$key]);
                if ($request->boolean('delete_'.$key)) {
                    $values[$key] = null;
                } elseif ($request->hasFile($key)) {
                    $path = $request->file($key)->store($folder, 'public');
                    abort_unless($path, 500, 'Gagal menyimpan gambar.');
                    $stored[] = $values[$key] = $path;
                }
            }
            // Aset lama tetap diperlukan oleh arsip identitas.
            CompanyIdentity::save($values, $request->user()->id, $request->boolean('confirm_legacy'));
        } catch (\Throwable $error) {
            if ($stored) {
                Storage::disk('public')->delete($stored);
            }
            throw $error;
        }

        return back()->with('success', 'Identitas perusahaan berhasil disimpan.');
    }
}
