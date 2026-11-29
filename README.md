# Peminjaman Barang SMK SMTI Padang

Aplikasi PHP–MySQL untuk peminjaman aset sementara dan jangka panjang.

## Instalasi baru

1. Buat database MySQL kosong dan akun database. Salin `config.example.php` ke `config.php` dan isi konfigurasi.
2. Atur environment PHP/server `PEMINJAMAN_INSTALL_ENABLED=1` dan `PEMINJAMAN_INSTALL_TOKEN` dengan token acak rahasia minimal 32 karakter. Jangan simpan token di repository.
3. Buka `install.php` melalui HTTPS, masukkan token dan password admin baru minimal 12 karakter. Username awal adalah `admin`.
4. Setelah selesai, nonaktifkan kedua environment variable dan hapus atau blokir akses `install.php`. Login dan tambahkan aset melalui halaman Data Aset.

Installer hanya untuk database baru dan menolak instalasi jika tabel `users` sudah ada. Tidak ada akun atau transaksi contoh. Pengelolaan akun pengguna melalui antarmuka belum tersedia; akun tambahan harus dibuat secara aman oleh administrator database dengan password yang dihasilkan menggunakan `password_hash()` PHP.

## Instalasi yang sudah ada

Perubahan kode tidak mengubah password akun lama dan tidak membersihkan data contoh. **Ganti password atau nonaktifkan semua akun contoh** sebelum digunakan, dan periksa kesesuaian data aset dengan transaksi. Backup database sebelum deploy. Installer bukan alat migrasi atau reset.

## Hak akses sementara

- Admin: semua aksi staf.
- Waka dan kepala TU: persetujuan atau penolakan.
- Petugas: penambahan dan pengaturan aset, serah terima, serta penerimaan kembali.
- Peminjam: katalog dan pengajuan serta riwayat pribadi.

Semua staf dapat melihat data operasional dan laporan. Konfirmasikan pembagian ini dengan SOP sekolah sebelum digunakan.

## Keamanan dan batasan

Password di-hash; pengajuan menggunakan transaksi dan penguncian aset; formulir POST utama memakai CSRF. Login dibatasi lima kegagalan per alamat IP selama 15 menit; pengguna di jaringan yang sama berbagi batas ini. Folder sesi privat harus dapat ditulis PHP dan dibersihkan sesuai kebijakan server. Gunakan HTTPS dan backup berkala.

Pemindaian QR belum tersedia. Pencatatan kondisi barang saat serah terima dan pengembalian wajib diisi petugas; perubahan status kondisi aset belum otomatis. Validasi durasi maksimal peminjaman belum diterapkan karena kebijakannya belum ditentukan.
