<?php

namespace App\Models;

use App\Services\CompanyIdentity;
use App\Services\StarSender;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GroupWa extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    public function sendWa($tujuan, $pesan)
    {
        $pesan = '*'.CompanyIdentity::current()['app_singkatan']."*\n".$pesan;
        $storeWa = PesanWa::create([
            'pesan' => $pesan,
            'tujuan' => $tujuan,
            'status' => 0,
        ]);

        $send = new StarSender($tujuan, $pesan);
        $res = $send->sendGroup();

        if ($res) {
            $storeWa->update(['status' => 1]);
        }

        return $res;
    }
}
