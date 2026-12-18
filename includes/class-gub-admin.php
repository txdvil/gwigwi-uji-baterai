<?php
defined( 'ABSPATH' ) || exit;

class GUB_Admin {

	const SLUG = 'gwigwi-uji-baterai';

	public static function init() {
		add_action( 'admin_menu', function () {
			add_options_page( 'Uji Baterai', 'Uji Baterai', 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
		} );
		add_action( 'admin_post_gub_save', array( __CLASS__, 'save' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( GUB_FILE ), function ( $l ) {
			array_unshift( $l, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ) . '">Kelola data</a>' );
			return $l;
		} );
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		check_admin_referer( 'gub_save' );
		$msg = 'saved';

		// Baris tabel (dikirim sebagai JSON oleh editor tabel).
		$json = isset( $_POST['gub_rows'] ) ? json_decode( wp_unslash( $_POST['gub_rows'] ), true ) : null; // phpcs:ignore
		$rows = array();
		if ( is_array( $json ) ) {
			foreach ( $json as $in ) {
				$r = GUB_Data::clean_row( (array) $in );
				if ( $r ) {
					$rows[] = $r;
				}
			}
		}
		// Import CSV menggantikan/menambah.
		$csv = isset( $_POST['gub_csv'] ) ? trim( (string) wp_unslash( $_POST['gub_csv'] ) ) : ''; // phpcs:ignore
		if ( '' !== $csv ) {
			$imp = GUB_Data::import_csv( $csv );
			$rows = ( isset( $_POST['gub_csv_mode'] ) && 'replace' === $_POST['gub_csv_mode'] ) ? $imp : array_merge( $rows, $imp ); // phpcs:ignore
			$msg  = 'imported-' . count( $imp );
		}
		update_option( GUB_Data::ROWS, $rows, false );

		$meta = array();
		foreach ( array( 'title', 'description', 'author', 'license' ) as $k ) {
			$meta[ $k ] = sanitize_text_field( wp_unslash( $_POST['gub_meta'][ $k ] ?? '' ) ); // phpcs:ignore
		}
		foreach ( array( 'method', 'limits' ) as $k ) {
			$meta[ $k ] = sanitize_textarea_field( wp_unslash( $_POST['gub_meta'][ $k ] ?? '' ) ); // phpcs:ignore
		}
		$meta['license'] = esc_url_raw( $meta['license'] );
		update_option( GUB_Data::META, $meta, false );
		update_option( 'gub_updated', time(), false );
		GUB_Data::purge_pages();

		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG . '&msg=' . $msg ) );
		exit;
	}

	private static function render_youtube() {
		$pending = GUB_YouTube::pending();
		?>
		<h2 id="gub-yt">Ambil dari YouTube</h2>
		<?php if ( ! GUB_YouTube::ready() ) : ?>
			<p>Butuh plugin <strong>GwiGwi Paraphraser</strong> aktif di situs ini (dipakai untuk API YouTube, caption, Claude, dan Gemini).</p>
			<?php return; ?>
		<?php endif; ?>
		<p>Plugin membaca <strong>caption</strong> video dulu. Kalau angka SoT/charging tidak disebut di caption, video <strong>ditonton Gemini</strong> (suara dan teks di layar, termasuk screenshot AccuBattery). Hasilnya masuk antrean di bawah untuk Anda cek, tidak langsung ke tabel.</p>
		<p>
			<button type="button" class="button" id="gub-find">Cari video tes baterai di channel</button>
			<span class="description">atau tempel URL video (satu per baris):</span>
		</p>
		<textarea id="gub-urls" class="large-text code" rows="3" placeholder="https://youtube.com/shorts/…"></textarea>
		<div id="gub-list" style="margin:10px 0"></div>
		<p><button type="button" class="button button-primary" id="gub-run">Proses video</button> <span id="gub-status"></span></p>
		<p class="description">Video diproses <strong>di server, di latar belakang</strong>: halaman ini boleh ditutup. Saat selesai muncul pemberitahuan di dashboard. Video yang gagal tetap tercentang untuk dicoba lagi.</p>
		<div id="gub-job" style="display:none;border:1px solid #c3c4c7;background:#fff;padding:10px 14px;max-width:900px">
			<p style="margin:0 0 6px"><strong id="gub-job-title"></strong> <button type="button" class="button button-small" id="gub-stop">Hentikan</button></p>
			<div style="height:8px;background:#f0f0f1;border-radius:4px;overflow:hidden"><div id="gub-job-bar" style="height:100%;width:0;background:#2271b1"></div></div>
			<div id="gub-job-log" style="font-size:12px;margin-top:8px;max-height:180px;overflow:auto"></div>
		</div>

		<?php if ( $pending ) : ?>
			<h3>Antrean hasil (<?php echo count( $pending ); ?>) — cek dulu sebelum masuk tabel</h3>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="gub_pending">
				<?php wp_nonce_field( 'gub_pending' ); ?>
				<div style="overflow-x:auto">
				<table class="widefat striped">
					<thead><tr><th><input type="checkbox" onclick="document.querySelectorAll('.gub-pk').forEach(function(c){c.checked=this.checked}.bind(this))"></th><th>HP</th><th>SoT</th><th>Gaming 1 jam</th><th>Cas 0–100%</th><th>mAh</th><th>Sumber</th><th>Bukti</th></tr></thead>
					<tbody>
					<?php foreach ( $pending as $p ) : $r = $p['row']; ?>
						<tr>
							<td><input type="checkbox" class="gub-pk" name="keys[]" value="<?php echo esc_attr( $p['key'] ); ?>"></td>
							<td><strong><?php echo esc_html( trim( $r['brand'] . ' ' . $r['model'] ) ); ?></strong><?php echo $r['chipset'] ? '<br><small>' . esc_html( $r['chipset'] ) . '</small>' : ''; ?><?php echo $r['note'] ? '<br><small>' . esc_html( $r['note'] ) . '</small>' : ''; ?></td>
							<td><?php echo esc_html( GUB_Data::sot_label( $r['sot'] ) ); ?></td>
							<td><?php echo '' === $r['gaming'] ? '–' : esc_html( $r['gaming'] ) . '%'; ?></td>
							<td><?php echo '' === $r['charge'] ? '–' : (int) $r['charge'] . ' mnt' . ( $r['watt'] ? ' (' . (int) $r['watt'] . 'W)' : '' ); ?></td>
							<td><?php echo '' === $r['mah'] ? '–' : esc_html( number_format_i18n( $r['mah'] ) ); ?></td>
							<td><a href="<?php echo esc_url( $r['video'] ); ?>" target="_blank" rel="noopener">Video</a><br><small><?php echo 'caption' === $p['method'] ? 'caption' : 'Gemini'; ?></small></td>
							<td style="max-width:280px"><small><?php echo esc_html( $p['evidence'] ); ?></small></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<p>
					<button class="button button-primary" name="act" value="add">Masukkan yang dicentang ke tabel</button>
					<button class="button" name="act" value="skip">Abaikan yang dicentang</button>
				</p>
				<p class="description">HP yang sudah ada di tabel (merek + model sama) hanya diisi kolom yang masih kosong. Angka yang sudah Anda isi tidak ditimpa.</p>
			</form>
		<?php endif; ?>

		<script>
		(function () {
			var nonce = <?php echo wp_json_encode( wp_create_nonce( 'gub_yt' ) ); ?>, ajax = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var list = document.getElementById('gub-list'), st = document.getElementById('gub-status');
			function post(data) {
				var f = new FormData(); f.append('nonce', nonce);
				Object.keys(data).forEach(function (k) { f.append(k, data[k]); });
				return fetch(ajax, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); });
			}
			function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
			document.getElementById('gub-find').onclick = function () {
				st.textContent = 'Mencari…';
				post({ action: 'gub_yt_find' }).then(function (r) {
					if (!r.success) { st.textContent = r.data.message; return; }
					st.textContent = r.data.videos.length + ' video ditemukan. Yang sudah pernah diproses tidak dicentang.';
					list.innerHTML = r.data.videos.map(function (v) {
						return '<label style="display:block;margin:3px 0"><input type="checkbox" class="gub-vid" value="' + v.id + '"' + (v.done ? '' : ' checked') + '> ' + esc(v.date) + ' — ' + esc(v.title) + (v.state === 'ok' ? ' <em style="color:#00a32a">(sudah: ' + esc(v.info) + ')</em>' : v.state === 'none' ? ' <em>(sudah: tidak ada angka)</em>' : v.state === 'fail' ? ' <em style="color:#b32d2e">(gagal: ' + esc(v.info) + ' — dicoba lagi)</em>' : v.state === 'old' ? ' <em>(pernah diproses, hasil tidak tercatat — diulang)</em>' : '') + ' <a href="https://youtu.be/' + v.id + '" target="_blank">▶</a></label>';
					}).join('');
				}).catch(function () { st.textContent = 'Gagal menghubungi server.'; });
			};
			var job = document.getElementById('gub-job'), timer = null;
			function show(j) {
				job.style.display = (j.total || j.running) ? 'block' : 'none';
				document.getElementById('gub-job-title').textContent = j.running
					? 'Memproses di latar belakang: ' + j.done + '/' + j.total + ' video' + (j.current ? ' (sedang: ' + j.current + ')' : '') + ', ' + j.added + ' hasil'
					: 'Selesai: ' + j.done + '/' + j.total + ' video, ' + j.added + ' hasil masuk antrean.';
				document.getElementById('gub-stop').style.display = j.running ? '' : 'none';
				document.getElementById('gub-job-bar').style.width = (j.total ? Math.round(j.done / j.total * 100) : 0) + '%';
				document.getElementById('gub-job-log').innerHTML = j.log.slice().reverse().map(esc).join('<br>');
				if (j.running && !timer) { timer = setInterval(poll, 6000); }
				if (!j.running && timer) { clearInterval(timer); timer = null; if (j.added) { st.innerHTML = '<a href="#gub-yt" onclick="location.reload()">Muat ulang untuk melihat antrean hasil</a>'; } }
			}
			function poll() { post({ action: 'gub_yt_job' }).then(function (r) { if (r.success) { show(r.data); } }); }
			poll();
			document.getElementById('gub-stop').onclick = function () { post({ action: 'gub_yt_stop' }).then(function (r) { if (r.success) { show(r.data); } }); };
			document.getElementById('gub-run').onclick = function () {
				var ids = Array.prototype.map.call(document.querySelectorAll('.gub-vid:checked'), function (c) { return c.value; });
				var typed = (document.getElementById('gub-urls').value.match(/(?:v=|youtu\.be\/|shorts\/|embed\/|live\/)([A-Za-z0-9_-]{11})/g) || []).map(function (m) { return m.slice(-11); });
				ids = ids.concat(typed).filter(function (v, i, a) { return a.indexOf(v) === i; });
				if (!ids.length) { st.textContent = 'Pilih atau tempel video dulu.'; return; }
				var f = new FormData(); f.append('action', 'gub_yt_enqueue'); f.append('nonce', nonce);
				ids.forEach(function (id) { f.append('ids[]', id); });
				st.textContent = 'Mengirim ' + ids.length + ' video ke antrean server…';
				fetch(ajax, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (r) {
					if (!r.success) { st.textContent = r.data.message; return; }
					st.textContent = ids.length + ' video masuk antrean server. Halaman ini boleh ditutup.';
					show(r.data);
				}).catch(function () { st.textContent = 'Gagal menghubungi server.'; });
			};
		})();
		</script>
		<hr>
		<?php
	}

	public static function render() {
		$cols = GUB_Data::cols();
		$meta = GUB_Data::meta();
		$msg  = isset( $_GET['msg'] ) ? sanitize_key( $_GET['msg'] ) : ''; // phpcs:ignore
		?>
		<div class="wrap">
			<h1>Data Uji Baterai</h1>
			<?php if ( 'saved' === $msg ) : ?>
				<div class="notice notice-success"><p>Tersimpan.</p></div>
			<?php elseif ( 0 === strpos( $msg, 'pending-add-' ) ) : ?>
				<div class="notice notice-success"><p><?php echo (int) substr( $msg, 12 ); ?> hasil dari YouTube dimasukkan ke tabel.</p></div>
			<?php elseif ( 0 === strpos( $msg, 'pending-skip-' ) ) : ?>
				<div class="notice notice-success"><p><?php echo (int) substr( $msg, 13 ); ?> hasil diabaikan.</p></div>
			<?php elseif ( 0 === strpos( $msg, 'imported-' ) ) : ?>
				<div class="notice notice-success"><p><?php echo (int) substr( $msg, 9 ); ?> baris diimpor dari CSV.</p></div>
			<?php endif; ?>
			<p>Pasang di halaman mana pun dengan shortcode <code>[uji_baterai]</code>. Tabel publik bisa diurutkan dan difilter, ada temuan utama otomatis, metodologi, schema <em>Dataset</em>, dan versi CSV di <a href="<?php echo esc_url( GUB_Front::csv_url() ); ?>"><?php echo esc_html( GUB_Front::csv_url() ); ?></a>.</p>
			<p><strong>Tips:</strong> isi URL review supaya setiap baris menautkan ke artikel review HP-nya (link internal), dan tautkan halaman ini dari setiap artikel review.</p>

			<?php self::render_youtube(); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="gub-form">
				<input type="hidden" name="action" value="gub_save">
				<input type="hidden" name="gub_rows" id="gub-rows">
				<?php wp_nonce_field( 'gub_save' ); ?>

				<h2>Hasil Uji</h2>
				<?php if ( GUB_Specs::ready() ) : $todo = GUB_Specs::todo(); ?>
					<p>
						<button type="button" class="button" id="gub-spec" data-rows="<?php echo esc_attr( wp_json_encode( $todo ) ); ?>" <?php disabled( ! $todo ); ?>>Lengkapi spek otomatis (<?php echo count( $todo ); ?> HP)</button>
						<span class="description">Mengisi kolom spek yang kosong (chipset, baterai, layar, charger, harga) dari GSMArena/situs resmi, plus link review di situs ini. Hasil uji tidak disentuh. Simpan perubahan Anda dulu sebelum menekan tombol ini.</span>
					</p>
					<p id="gub-spec-status"></p>
				<?php endif; ?>
				<p class="description">SoT dan waktu cas dalam <strong>menit</strong> (7 jam 35 menit = 455). Gaming = persen baterai yang turun selama 1 jam. Kosongkan kolom yang tidak diuji.</p>
				<div style="overflow-x:auto">
				<table class="widefat striped" id="gub-table">
					<thead><tr><?php foreach ( $cols as $k => $c ) : ?><th><?php echo esc_html( $c[0] ); ?></th><?php endforeach; ?><th></th></tr></thead>
					<tbody></tbody>
				</table>
				</div>
				<p><button type="button" class="button" id="gub-add">+ Tambah HP</button></p>

				<h2>Info Data &amp; Metodologi</h2>
				<table class="form-table" role="presentation">
					<tr><th>Nama dataset</th><td><input type="text" class="large-text" name="gub_meta[title]" value="<?php echo esc_attr( $meta['title'] ); ?>"></td></tr>
					<tr><th>Deskripsi</th><td><input type="text" class="large-text" name="gub_meta[description]" value="<?php echo esc_attr( $meta['description'] ); ?>"></td></tr>
					<tr><th>Metodologi</th><td><textarea class="large-text" rows="6" name="gub_meta[method]" placeholder="<?php echo esc_attr( 'Contoh: ' . GUB_Data::method_example() ); ?>"><?php echo esc_textarea( $meta['method'] ); ?></textarea>
						<p class="description">Tulis cara uji Anda yang sebenarnya: kecerahan layar, aplikasi pencatat, skenario, game dan setelan grafis, charger. Bagian ini yang membuat data Anda bisa dipercaya dan dikutip.</p></td></tr>
					<tr><th>Batasan data</th><td><textarea class="large-text" rows="2" name="gub_meta[limits]"><?php echo esc_textarea( $meta['limits'] ); ?></textarea></td></tr>
					<tr><th>Penguji</th><td><input type="text" class="regular-text" name="gub_meta[author]" value="<?php echo esc_attr( $meta['author'] ); ?>" placeholder="Nama penguji / redaksi"></td></tr>
					<tr><th>Lisensi (opsional)</th><td><input type="url" class="regular-text" name="gub_meta[license]" value="<?php echo esc_attr( $meta['license'] ); ?>" placeholder="https://creativecommons.org/licenses/by/4.0/">
						<p class="description">Isi bila Anda mengizinkan data dikutip pihak lain dengan menyebut sumber.</p></td></tr>
				</table>

				<h2>Impor CSV</h2>
				<p class="description">Baris pertama berisi judul kolom seperti di tabel di atas (bisa dari file hasil "Unduh CSV" yang sudah diedit di Excel/Sheets).</p>
				<textarea name="gub_csv" class="large-text code" rows="4"></textarea>
				<p><label><input type="radio" name="gub_csv_mode" value="append" checked> Tambahkan ke data</label> &nbsp; <label><input type="radio" name="gub_csv_mode" value="replace"> Ganti semua data</label></p>

				<?php submit_button( 'Simpan' ); ?>
			</form>
		</div>
		<script>
		(function () {
			var cols = <?php echo wp_json_encode( array_map( function ( $c ) { return $c[1]; }, $cols ) ); ?>;
			var rows = <?php echo wp_json_encode( GUB_Data::rows() ); ?>;
			var tb = document.querySelector('#gub-table tbody');
			function add(r) {
				r = r || {};
				var tr = document.createElement('tr');
				Object.keys(cols).forEach(function (k) {
					var td = document.createElement('td'), i = document.createElement('input');
					i.dataset.k = k;
					i.type = cols[k] === 'date' ? 'date' : (cols[k] === 'url' ? 'url' : 'text');
					if (cols[k] === 'int' || cols[k] === 'num') { i.inputMode = 'decimal'; i.style.width = '80px'; } else { i.style.width = k === 'note' || k === 'review' ? '180px' : '120px'; }
					i.value = r[k] === undefined || r[k] === null ? '' : r[k];
					td.appendChild(i); tr.appendChild(td);
				});
				var td = document.createElement('td'), b = document.createElement('button');
				b.type = 'button'; b.className = 'button-link-delete'; b.textContent = 'Hapus';
				b.onclick = function () { tr.remove(); };
				td.appendChild(b); tr.appendChild(td); tb.appendChild(tr);
			}
			rows.forEach(add);
			if (!rows.length) { add(); }
			document.getElementById('gub-add').onclick = function () { add(); };
			var sb = document.getElementById('gub-spec');
			if (sb) {
				sb.onclick = function () {
					var todo = JSON.parse(sb.getAttribute('data-rows') || '[]'), st = document.getElementById('gub-spec-status'), i = 0, log = [];
					sb.disabled = true;
					(function next() {
						if (i >= todo.length) { st.innerHTML = 'Selesai. Memuat ulang…<br><small>' + log.join('<br>') + '</small>'; setTimeout(function () { location.reload(); }, 2500); return; }
						var idx = todo[i++];
						st.textContent = 'Mencari spek ' + i + '/' + todo.length + '…';
						var f = new FormData(); f.append('action', 'gub_spec_fill'); f.append('nonce', <?php echo wp_json_encode( wp_create_nonce( 'gub_yt' ) ); ?>); f.append('i', idx);
						fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); })
							.then(function (r) { var d = document.createElement('div'); d.textContent = r.data && r.data.message ? r.data.message : 'gagal'; log.push(d.innerHTML); })
							.catch(function () { log.push('baris ' + idx + ': gagal (timeout?)'); }).then(next);
					})();
				};
			}
			document.getElementById('gub-form').addEventListener('submit', function () {
				var out = [];
				tb.querySelectorAll('tr').forEach(function (tr) {
					var r = {};
					tr.querySelectorAll('input').forEach(function (i) { r[i.dataset.k] = i.value; });
					out.push(r);
				});
				document.getElementById('gub-rows').value = JSON.stringify(out);
			});
		})();
		</script>
		<?php
	}
}
