=== GwiGwi Uji Baterai ===
Requires at least: 5.8
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later

Tabel data uji baterai HP (screen-on-time, gaming, pengisian) untuk dijadikan "original data" yang mudah dikutip Google dan AI search.

== Cara pakai ==
1. Aktifkan plugin, buka Settings > Uji Baterai.
2. Isi hasil uji (SoT dan waktu cas dalam menit), metodologi, dan batasan data. Bisa juga impor CSV.
3. Buat halaman baru (mis. "Data Uji Baterai HP GwiGwi") berisi shortcode [uji_baterai].
4. Tautkan halaman itu dari setiap artikel review HP, dan isi URL review di tiap baris.

== Yang tampil di halaman ==
* Temuan utama otomatis (SoT terlama, rata-rata, paling efisien per mAh, cas tercepat, paling irit saat gaming).
* Tabel yang bisa diurutkan, dicari, dan difilter per merek (nyaman di HP).
* Metodologi & batasan data.
* Schema Dataset (Google Dataset Search) dan versi CSV di ?gub_csv=1.

== Changelog ==

= 1.0.0 =
* Rilis pertama: tabel uji baterai, temuan utama, metodologi, schema Dataset, CSV.
