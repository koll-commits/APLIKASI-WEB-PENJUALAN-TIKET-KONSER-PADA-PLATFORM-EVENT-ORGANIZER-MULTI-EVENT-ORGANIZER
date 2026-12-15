---
name: ui-fix
description: Meninjau dan memperbaiki tampilan UI yang berantakan, jelek, atau tidak konsisten. Gunakan skill ini setiap kali pengguna menyebut UI, tampilan, layout, desain, CSS, styling, responsive, mobile view, spacing, warna, font, dark mode, komponen yang "kurang rapi", "berantakan", "tidak sejajar", "terpotong", "overflow", atau meminta perbaikan/polish/redesign tampilan, meskipun pengguna tidak menyebut kata "skill". Also use for UI bugs, fix layout, improve design, make it look better, responsive issues, and accessibility fixes on the frontend.
---

# UI Fix

Skill untuk meninjau dan memperbaiki UI yang sudah ada dengan perubahan sekecil dan seaman mungkin. Fokusnya memperbaiki apa yang rusak atau jelek, bukan menulis ulang seluruh aplikasi.

## Prinsip utama

1. **Pahami dulu, baru ubah.** Baca file yang relevan sebelum mengedit apa pun.
2. **Ikuti gaya yang sudah ada.** Pakai warna, font, spacing, dan komponen yang sudah dipakai proyek. Jangan memperkenalkan library, framework CSS, atau gaya baru kecuali diminta.
3. **Ubah seminimal mungkin.** Perbaiki masalah yang ditunjuk. Jangan refactor logika bisnis, state, atau API.
4. **Prioritaskan.** Masalah yang membuat UI tidak bisa dipakai lebih penting daripada masalah kosmetik.
5. **Verifikasi.** Setelah mengubah, cek hasilnya di berbagai ukuran layar bila memungkinkan.

## Alur kerja

### 1. Kumpulkan konteks
- Cari tahu stack yang dipakai (React, Vue, Next.js, Tailwind, CSS biasa, dan sebagainya) dari `package.json` dan struktur folder.
- Cari sumber gaya yang ada: file tema, design tokens, variabel CSS, konfigurasi Tailwind, atau komponen UI bersama.
- Kalau pengguna menyertakan screenshot, deskripsikan dulu apa yang terlihat salah sebelum mengubah kode.
- Kalau masalahnya tidak jelas dan tidak bisa disimpulkan dari kode atau screenshot, ajukan **satu** pertanyaan singkat. Kalau tidak, lanjutkan dengan asumsi yang masuk akal dan sebutkan asumsinya.

### 2. Audit
Periksa hal-hal berikut dan catat masalah yang ditemukan:

**Layout dan spacing**
- Elemen tidak sejajar, jarak tidak konsisten, padding terlalu rapat atau terlalu longgar
- Konten terpotong, overflow horizontal, elemen saling menimpa
- Penggunaan flex/grid yang salah, lebar atau tinggi yang di-hardcode
- Skala spacing tidak konsisten (campur nilai acak seperti 13px, 17px, 22px)

**Tipografi**
- Hierarki tidak jelas (judul, subjudul, isi terlihat sama)
- Ukuran teks terlalu kecil (isi utama di bawah 14px), line-height terlalu rapat
- Terlalu banyak font atau ukuran berbeda
- Baris teks terlalu panjang (di atas sekitar 75 karakter)

**Warna dan kontras**
- Kontras teks terhadap latar kurang (target minimal 4.5:1 untuk teks biasa)
- Warna hardcode yang menyimpang dari tema
- Dark mode rusak: teks tak terbaca, latar putih tersisa, border hilang
- Warna menjadi satu-satunya penanda status (tambahkan ikon atau teks)

**Responsive**
- Cek lebar sekitar 360px (ponsel), 768px (tablet), dan 1280px ke atas (desktop)
- Navigasi, tabel, dan form yang pecah di layar kecil
- Target sentuh di bawah sekitar 44x44px
- Gambar tidak ikut mengecil (`max-width: 100%`)

**State dan interaksi**
- Tombol dan link tanpa state hover, focus, active, disabled
- Tidak ada loading state, empty state, atau error state
- Fokus keyboard tidak terlihat (jangan hapus `outline` tanpa pengganti)

**Aksesibilitas dasar**
- Gambar tanpa `alt`, input tanpa label, tombol ikon tanpa `aria-label`
- Urutan heading tidak logis
- Elemen klik memakai `div` padahal seharusnya `button` atau `a`

**Konsistensi**
- Komponen serupa tampil berbeda (tombol, kartu, input)
- Radius, bayangan, dan border tidak seragam

### 3. Laporkan sebelum memperbaiki (kecuali perbaikannya kecil dan jelas)
Untuk perbaikan yang menyentuh banyak file atau mengubah tampilan secara berarti, tampilkan daftar singkat dulu:

```
Masalah ditemukan (urut prioritas):
1. [Tinggi] ... (file: ...)
2. [Sedang] ...
3. [Rendah] ...
```

Lalu tanyakan mana yang ingin diperbaiki, atau kerjakan yang berprioritas tinggi lebih dulu. Untuk perbaikan satu atau dua baris, langsung kerjakan.

### 4. Perbaiki
- Edit file yang ada, jangan membuat file baru kalau tidak perlu.
- Gunakan variabel tema atau token yang sudah ada, bukan nilai baru.
- Gunakan satuan relatif (`rem`, `%`, `clamp()`, utility responsive) daripada piksel tetap bila sesuai dengan gaya proyek.
- Hindari `!important` dan inline style kecuali memang pola proyeknya.
- Jangan menghapus fungsionalitas demi merapikan tampilan.

### 5. Verifikasi
- Jalankan lint atau build bila ada (`npm run lint`, `npm run build`) dan pastikan tidak ada error baru.
- Bila bisa membuka browser atau preview, cek di lebar ponsel dan desktop, dalam mode terang dan gelap.
- Pastikan perubahan tidak merusak halaman lain yang memakai komponen yang sama.

### 6. Ringkas hasilnya
Tutup dengan ringkasan singkat:
- Apa yang diubah dan di file mana
- Apa yang sengaja tidak diubah, dan alasannya
- Hal yang masih perlu dicek manual atau dikonfirmasi pengguna

## Hindari

- Mendesain ulang total tanpa diminta
- Menambah dependensi baru hanya untuk urusan tampilan
- Memakai gaya generik yang tidak cocok dengan produk (gradien ungu acak, emoji sebagai ikon UI, bayangan berlebihan)
- Mengubah teks, copywriting, atau data pengguna tanpa diminta
- Mengklaim "sudah diperbaiki" tanpa memeriksa hasilnya

## Kalau diminta mempercantik atau redesign

Kalau pengguna memang meminta tampilan yang lebih bagus atau redesign, tetap jaga konsistensi:
1. Tentukan arah visual singkat (misalnya minimalis, hangat, tegas) dan jelaskan dalam satu kalimat.
2. Pilih satu skala spacing, satu skala tipografi, dan palet terbatas, lalu terapkan merata.
3. Perbaiki hierarki visual: satu hal utama per layar, aksi utama jelas, aksi sekunder lebih tenang.
4. Tambahkan detail kecil (transisi halus, state hover/focus) dengan hemat, jangan berlebihan.
