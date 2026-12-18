=== GwiGwi Uji Baterai ===
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 1.3.0
License: GPLv2 or later

Tabel data uji baterai HP (screen-on-time, gaming, pengisian) untuk dijadikan "original data" yang mudah dikutip Google dan AI search.

== Cara pakai ==
1. Aktifkan plugin, buka Settings > Uji Baterai.
2. Isi hasil uji (SoT dan waktu cas dalam menit), metodologi, dan batasan data. Bisa juga impor CSV.
3. Buat halaman baru (mis. "Data Uji Baterai HP GwiGwi") berisi shortcode [uji_baterai].
4. Tautkan halaman itu dari setiap artikel review HP, dan isi URL review di tiap baris.

== Ambil dari YouTube ==
Butuh GwiGwi Paraphraser aktif (API YouTube, caption, Claude/Gemini).
1. Klik "Cari video tes baterai di channel", atau tempel URL video.
2. Klik "Proses video". Plugin membaca caption dulu; bila angka tidak disebut, Gemini menonton video (suara + teks di layar).
3. Video diproses di server (halaman boleh ditutup). Hasil masuk antrean beserta bukti (kutipan/detik). Centang yang benar lalu "Masukkan ke tabel". Angka yang sudah ada tidak ditimpa.

== Yang tampil di halaman ==
* Temuan utama otomatis (SoT terlama, rata-rata, paling efisien per mAh, cas tercepat, paling irit saat gaming).
* Tabel yang bisa diurutkan, dicari, dan difilter per merek (nyaman di HP).
* Metodologi & batasan data.
* Schema Dataset (Google Dataset Search) dan versi CSV di ?gub_csv=1.

== Changelog ==

= 1.3.0 =
* Proses video YouTube kini berjalan di server (latar belakang): halaman admin boleh ditutup. Satu video per giliran, dipicu ulang otomatis lewat request ke server sendiri dengan WP-Cron sebagai cadangan.
* Panel progres (jumlah video, hasil, log), tombol Hentikan, dan pemberitahuan di dashboard saat selesai.

= 1.2.1 =
* Perbaikan: video yang gagal diproses (timeout/error) tidak lagi ditandai selesai, jadi tetap tercentang untuk dicoba ulang.
* Daftar video menampilkan status per video: jumlah hasil, tidak ada angka, atau gagal beserta alasannya.
* Peringatan bila halaman ditutup saat proses masih berjalan.
* Video yang diproses dengan versi sebelumnya ditampilkan ulang (tercentang), karena hasilnya dulu tidak dicatat.

= 1.2.0 =
* Gambar HP di setiap kartu, diambil dari halaman spesifikasi GSMArena lewat tombol "Lengkapi spek otomatis". Gambar diunduh ke Media Library (tidak hotlink), dengan keterangan "Gambar HP: GSMArena" di bawah daftar. Bisa diganti manual lewat kolom Gambar HP.

= 1.1.0 =
* Tampilan baru: kartu per HP (peringkat, SoT besar dengan bar, metrik lain hanya bila ada, catatan bisa dibuka/tutup), nyaman di HP dan desktop. Bisa diurutkan: SoT terlama, cas tercepat, paling irit gaming, terbaru, baterai terbesar.
* Tombol "Lengkapi spek otomatis": chipset, baterai, layar, charger, dan harga diisi dari GSMArena/situs resmi lewat riset web AI, plus link review dari situs sendiri. Hanya kolom kosong; hasil uji tidak disentuh.
* Link unduh CSV dihapus dari halaman publik.

= 1.0.1 =
* Cache halaman berisi [uji_baterai] (LiteSpeed Cache, WP Rocket, W3TC, WP Super Cache, SiteGround) otomatis dibersihkan setiap data disimpan atau hasil YouTube dimasukkan ke tabel.

= 1.0.0 =
* Rilis pertama: tabel uji baterai, temuan utama, metodologi, schema Dataset, CSV.
* Ambil data dari video YouTube GwiGwi (caption, lalu Gemini) dengan antrean cek sebelum masuk tabel.
