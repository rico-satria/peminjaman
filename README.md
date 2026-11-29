# Peminjaman Barang SMK SMTI Padang

Aplikasi PHP–MySQL untuk peminjaman aset sementara dan jangka panjang.

## Instalasi baru

1. Buat database MySQL kosong dan akun database. Salin `config.example.php` ke `config.php` dan isi konfigurasi.
2. Atur environment PHP/server `PEMINJAMAN_INSTALL_ENABLED=1` dan `PEMINJAMAN_INSTALL_TOKEN` dengan token acak rahasia minimal 32 karakter. Jangan simpan token di repository.
3. Buka `install.php` melalui HTTPS, masukkan token dan password admin baru minimal 12 karakter. Username awal adalah `admin`.
4. Setelah selesai, nonaktifkan kedua environment variable dan hapus atau blokir akses `install.php`. Login dan tambahkan aset melalui halaman Data Aset.

Installer hanya untuk database baru dan menolak instalasi jika tabel `users` sudah ada. Tidak ada akun atau transaksi contoh. Admin dapat membuat akun tambahan melalui menu **Pengguna**.

## Instalasi yang sudah ada

Perubahan kode tidak mengubah password akun lama dan tidak membersihkan data contoh. **Ganti password atau nonaktifkan semua akun contoh** sebelum digunakan, dan periksa kesesuaian data aset dengan transaksi. Backup database sebelum deploy. Installer bukan alat migrasi atau reset.

Aplikasi mencoba menambahkan role `guru` dan `pegawai` ke kolom `users.role` secara otomatis tanpa mengubah akun lama. Jika akun database aplikasi tidak memiliki izin `ALTER`, jalankan perintah berikut satu kali melalui administrator database, setelah backup:

```sql
ALTER TABLE users MODIFY role ENUM('admin','petugas','waka','kepala_tu','peminjam','guru','pegawai') NOT NULL;
```

Akun dengan role lama `peminjam` tetap berlaku dan memiliki akses peminjaman. Admin dapat mengedit, menonaktifkan, mengganti password, atau menghapus pengguna. Pengguna yang tercatat dalam riwayat peminjaman atau persetujuan tidak dapat dihapus; nonaktifkan akun tersebut untuk menjaga riwayat. Admin tidak dapat menghapus, menonaktifkan, atau mengubah role akun sendiri, dan admin aktif terakhir dilindungi. Penggantian password atau penonaktifan akun memblokir sesi lain pada permintaan berikutnya. Setelah pembaruan ini seluruh pengguna perlu login kembali sekali.

## Hak akses sementara

- Admin: seluruh menu dan aksi, termasuk melihat dan menambahkan pengguna.
- Sarpras: penambahan dan pengaturan aset, serah terima, serta penerimaan kembali.
- Waka dan Ka. Subag. TU: persetujuan atau penolakan.
- Guru dan Pegawai: dashboard, katalog, pengajuan, dan riwayat pribadi.

Semua role dapat mengajukan peminjaman. Semua staf dapat melihat data aset dan laporan; akses persetujuan dan serah terima dibatasi sesuai aksi di atas. Konfirmasikan pembagian ini dengan SOP sekolah sebelum digunakan.

## Keamanan dan batasan

Password di-hash; pengajuan menggunakan transaksi dan penguncian aset; formulir POST utama memakai CSRF. Login dibatasi lima kegagalan per alamat IP selama 15 menit; pengguna di jaringan yang sama berbagi batas ini. Folder sesi privat harus dapat ditulis PHP dan dibersihkan sesuai kebijakan server. Gunakan HTTPS dan backup berkala.

Pengingat tersedia di dalam aplikasi dan dihitung saat halaman dibuka, bukan dikirim melalui email. Pengembalian dengan kondisi selain baik menempatkan aset dalam perawatan; petugas dapat mencatat perbaikan melalui detail aset. Laporan mendukung filter dan ekspor CSV; PDF dapat dibuat melalui fungsi cetak browser. Pemindaian QR, reservasi berdasarkan tanggal, dan pengajuan beberapa barang sekaligus belum tersedia. Validasi durasi maksimal peminjaman belum diterapkan karena kebijakannya belum ditentukan.
