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

		wp_safe_redirect( admin_url( 'options-general.php?page=' . self::SLUG . '&msg=' . $msg ) );
		exit;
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
			<?php elseif ( 0 === strpos( $msg, 'imported-' ) ) : ?>
				<div class="notice notice-success"><p><?php echo (int) substr( $msg, 9 ); ?> baris diimpor dari CSV.</p></div>
			<?php endif; ?>
			<p>Pasang di halaman mana pun dengan shortcode <code>[uji_baterai]</code>. Tabel publik bisa diurutkan dan difilter, ada temuan utama otomatis, metodologi, schema <em>Dataset</em>, dan versi CSV di <a href="<?php echo esc_url( GUB_Front::csv_url() ); ?>"><?php echo esc_html( GUB_Front::csv_url() ); ?></a>.</p>
			<p><strong>Tips:</strong> isi URL review supaya setiap baris menautkan ke artikel review HP-nya (link internal), dan tautkan halaman ini dari setiap artikel review.</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="gub-form">
				<input type="hidden" name="action" value="gub_save">
				<input type="hidden" name="gub_rows" id="gub-rows">
				<?php wp_nonce_field( 'gub_save' ); ?>

				<h2>Hasil Uji</h2>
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
