# Persiapan per instalasi CGM Sawit

Semua berkas di direktori ini adalah template. Jangan menyimpan nilai aktual, kredensial, konfigurasi hasil render atau backup dalam Git. Gunakan akun aplikasi dan direktori terpisah untuk setiap instalasi.

## Inventaris dan rilis

1. Operator independen mengisi salinan sawit-targets.example.json untuk ketiga domain berdasarkan inventaris yang disetujui. Gunakan hostname MariaDB dari @@hostname, nama database, checkout tujuan absolut kanonis dan direktori public sumber PDF lama. Pastikan server tidak memakai hostname ambigu, setiap pasangan server/database unik, semua jalur unik dan sumber dokumen benar. Jalur menggunakan huruf, angka, garis bawah dan tanda hubung per segmen.
2. Nama file harus sawit-targets.json, di direktori induk checkout. Jika induk berbeda, pasang salinan identik di setiap induk. Pastikan lokasi di luar web root, seluruh rantai direktori dimiliki root dan tidak writable oleh aplikasi, grup atau publik. Gunakan grup pembaca khusus dan mode 0640 untuk file. Jangan mengubah izin induk bersama tanpa meninjau dampak aplikasi lain. Jangan jalankan Artisan sebagai root.
3. Verifikasi origin, main, SHA GitHub, working tree bersih, backup yang dapat dipulihkan dan acuan rollback. Gunakan checkout bersih dan pull fast-forward. Uji konfigurasi baru secara terpisah sebelum cutover. Periksa ulang base_path dan direktori aktif Nginx.

## PHP, Nginx dan Laravel

- Render site.env.template sebagai overlay. SITE memakai gsa, kis atau tbl. Pertahankan APP_KEY dan kredensial aplikasi yang benar. Pastikan SESSION_DOMAIN terisolasi, storage dan cache terpisah, serta izin private PDF memungkinkan worker membaca berkas mode 0600. Periksa konfigurasi efektif jika cache Laravel aktif.
- Render php-fpm/sawit.conf.template untuk pool PHP 8.4 khusus. Isi APP_USER dan APP_GROUP dari pemilik aplikasi, WEB_USER dan WEB_GROUP dari pekerja Nginx. Pilih socket unik dan kapasitas MAX_CHILDREN sesuai memori yang tersedia. Sesuaikan izin socket tanpa mengubah pool aplikasi lain.
- Render nginx/sawit.conf.template di blok HTTPS yang benar. FASTCGI_PARAMS menunjuk parameter FastCGI setempat. PRIVATE_RULES menunjuk salinan private-documents.conf di lokasi konfigurasi stabil. Pertahankan TLS dan header setempat. Hindari duplikasi root, index dan location. Pastikan aturan berkas privat tetap aktif jika checkout berubah atau rollback. Uji sintaks dengan biner yang sesuai sebelum aktivasi. Periksa PHP 8.4, batas POST 16 MiB dan berkas 10 MiB melalui permintaan nyata yang diizinkan.

## MariaDB 10.11

- Buat referensi instalasi bersih dari SHA rilis yang sama di database terpisah. Siapkan akun migrasi lokal sementara per instalasi, tanpa akses jaringan dan terpisah dari akun web. Jangan memakai akun dengan grant atau role lama.
- Render mariadb/migration.sql.template dengan DBA. Validasi TARGET, nama referensi dan ACCOUNT hanya berisi huruf, angka atau garis bawah. TARGET_PATTERN dan REFERENCE_PATTERN harus meng-escape setiap garis bawah dengan satu backslash karena grant tingkat skema menggunakan pola. TARGET untuk grant per tabel memakai nama literal. Periksa grant hasil render sebelum penerapan. Template terbatas pada dua migrasi tambahan saat ini.
- TRIGGER memungkinkan pembuatan trigger. SELECT pada kedua skema dapat membaca data dan izin kolom db pada mysql.proc dan mysql.event dapat memperlihatkan nama database lain. Batasi waktu dan pengawasan. Verifikasi akses ke skema lain ditolak. Jangan memberikan izin khusus ini ke akun web.
- Gunakan kredensial sementara hanya untuk proses CLI migrasi. Pastikan konfigurasi yang di-cache tidak menimpa koneksi atau kredensial. Simulasikan sawit:reconcile dengan --reference, --target, --domain, --release dan --schema-hash independen. Periksa hasil sebelum --apply sesuai prosedur perubahan. Pisahkan migrasi DDL dari rekonsiliasi. Ulangi simulasi dan cek nol pending. Hapus akun sementara dan verifikasi pencabutan meski proses gagal.
- sawit:stage-documents dijalankan melalui akun aplikasi, dengan --domain dan --target. Bekukan penulisan, cocokkan manifest, gunakan --copy hanya setelah backup dan maintenance. Periksa hasil, karantina sumber publik lalu uji pemblokiran URL. Jangan menghapus sumber otomatis.
