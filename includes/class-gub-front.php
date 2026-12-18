<?php
defined( 'ABSPATH' ) || exit;

class GUB_Front {

	private static $schema_done = false;

	public static function init() {
		add_shortcode( 'uji_baterai', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'csv_endpoint' ) );
	}

	/** ?gub_csv=1 → unduh data sebagai CSV (versi mesin-baca dari tabel). */
	public static function csv_endpoint() {
		if ( empty( $_GET['gub_csv'] ) ) { // phpcs:ignore
			return;
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="data-uji-baterai-gwigwi.csv"' );
		echo GUB_Data::csv(); // phpcs:ignore
		exit;
	}

	public static function csv_url() {
		return add_query_arg( 'gub_csv', 1, home_url( '/' ) );
	}

	/** 3–5 temuan otomatis dari data (hanya fakta yang bisa dihitung). */
	public static function findings( $rows ) {
		$f   = array();
		$sot = array_values( array_filter( $rows, function ( $r ) {
			return '' !== $r['sot'];
		} ) );
		if ( count( $sot ) >= 2 ) {
			usort( $sot, function ( $a, $b ) {
				return $b['sot'] <=> $a['sot'];
			} );
			$top   = $sot[0];
			$f[]   = 'Screen-on-time terlama: <strong>' . esc_html( $top['brand'] . ' ' . $top['model'] ) . '</strong> dengan ' . esc_html( GUB_Data::sot_label( $top['sot'] ) ) . '.';
			$avg   = array_sum( wp_list_pluck( $sot, 'sot' ) ) / count( $sot );
			$f[]   = 'Rata-rata screen-on-time dari ' . count( $sot ) . ' HP yang diuji: ' . esc_html( GUB_Data::sot_label( round( $avg ) ) ) . '.';
			$eff = array_filter( $sot, function ( $r ) {
				return (int) $r['mah'] > 0;
			} );
			if ( count( $eff ) >= 2 ) {
				usort( $eff, function ( $a, $b ) {
					return ( $b['sot'] / $b['mah'] ) <=> ( $a['sot'] / $a['mah'] );
				} );
				$e   = reset( $eff );
				$f[] = 'Paling efisien per mAh: <strong>' . esc_html( $e['brand'] . ' ' . $e['model'] ) . '</strong> (' . number_format_i18n( $e['sot'] / $e['mah'] * 1000, 1 ) . ' menit per 1.000 mAh).';
			}
		}
		$ch = array_values( array_filter( $rows, function ( $r ) {
			return '' !== $r['charge'] && (int) $r['charge'] > 0;
		} ) );
		if ( count( $ch ) >= 2 ) {
			usort( $ch, function ( $a, $b ) {
				return $a['charge'] <=> $b['charge'];
			} );
			$f[] = 'Pengisian tercepat: <strong>' . esc_html( $ch[0]['brand'] . ' ' . $ch[0]['model'] ) . '</strong>, 0–100% dalam ' . (int) $ch[0]['charge'] . ' menit.';
		}
		$gm = array_values( array_filter( $rows, function ( $r ) {
			return '' !== $r['gaming'];
		} ) );
		if ( count( $gm ) >= 2 ) {
			usort( $gm, function ( $a, $b ) {
				return $a['gaming'] <=> $b['gaming'];
			} );
			$f[] = 'Paling irit saat gaming 1 jam: <strong>' . esc_html( $gm[0]['brand'] . ' ' . $gm[0]['model'] ) . '</strong>, baterai turun ' . esc_html( number_format_i18n( $gm[0]['gaming'], 0 ) ) . '%.';
		}
		return $f;
	}

	/** Nilai satu metrik untuk kartu: [teks utama, teks kecil] atau null bila kosong. */
	private static function fmt_sot( $min ) {
		$min = (int) $min;
		return array( floor( $min / 60 ) . '<small>j</small> ' . ( $min % 60 ) . '<small>m</small>', '' );
	}

	public static function shortcode( $atts ) {
		$rows = GUB_Data::rows();
		$meta = GUB_Data::meta();
		if ( ! $rows ) {
			return current_user_can( 'manage_options' ) ? '<p><em>Belum ada data uji baterai. Isi di Pengaturan › Uji Baterai.</em></p>' : '';
		}
		$dates = array_filter( wp_list_pluck( $rows, 'tested' ) );
		sort( $dates );

		wp_enqueue_style( 'gub', GUB_URL . 'assets/gub.css', array(), GUB_VERSION );
		wp_enqueue_script( 'gub', GUB_URL . 'assets/gub.js', array(), GUB_VERSION, true );

		$brands = array_unique( array_filter( wp_list_pluck( $rows, 'brand' ) ) );
		sort( $brands );
		$max_sot = max( 1, max( array_map( 'intval', wp_list_pluck( $rows, 'sot' ) ) ) );

		// Urutan awal: SoT terlama dulu, yang tanpa SoT di belakang.
		usort( $rows, function ( $a, $b ) {
			return (int) $b['sot'] <=> (int) $a['sot'];
		} );

		ob_start();
		?>
		<div class="gub">
			<?php $f = self::findings( $rows ); ?>
			<?php if ( $f ) : ?>
				<div class="gub-findings">
					<h2>Temuan Utama</h2>
					<ul><?php foreach ( $f as $x ) : ?><li><?php echo wp_kses_post( $x ); ?></li><?php endforeach; ?></ul>
				</div>
			<?php endif; ?>

			<h2>Hasil Uji Baterai</h2>
			<div class="gub-tools">
				<input type="search" class="gub-search" placeholder="Cari HP atau chipset…" aria-label="Cari HP">
				<?php if ( count( $brands ) > 1 ) : ?>
					<select class="gub-brand" aria-label="Filter merek"><option value="">Semua merek</option><?php foreach ( $brands as $b ) : ?><option><?php echo esc_html( $b ); ?></option><?php endforeach; ?></select>
				<?php endif; ?>
				<select class="gub-sort" aria-label="Urutkan">
					<option value="sot">SoT terlama</option>
					<option value="charge">Cas tercepat</option>
					<option value="gaming">Paling irit gaming</option>
					<option value="tested">Terbaru diuji</option>
					<option value="mah">Baterai terbesar</option>
				</select>
			</div>

			<ol class="gub-list">
			<?php foreach ( $rows as $i => $r ) : ?>
				<?php
				$name = trim( $r['brand'] . ' ' . $r['model'] );
				$sot  = (int) $r['sot'];
				$meta_line = array_filter( array(
					$r['chipset'] ? esc_html( $r['chipset'] ) : '',
					'' !== $r['mah'] ? esc_html( number_format_i18n( $r['mah'] ) ) . ' mAh' : '',
					$r['screen'] ? esc_html( $r['screen'] ) : '',
				) );
				$stats = array();
				if ( '' !== $r['gaming'] ) {
					$stats[] = array( 'Gaming 1 jam', '−' . esc_html( number_format_i18n( $r['gaming'], 0 ) ) . '%', 'baterai turun' );
				}
				if ( '' !== $r['charge'] ) {
					$stats[] = array( 'Cas 0–100%', (int) $r['charge'] . ' mnt', $r['watt'] ? (int) $r['watt'] . 'W' : '' );
				} elseif ( $r['watt'] ) {
					$stats[] = array( 'Charger', (int) $r['watt'] . 'W', '' );
				}
				if ( '' !== $r['price'] ) {
					$stats[] = array( 'Harga', 'Rp' . esc_html( number_format_i18n( $r['price'] ) ), '' );
				}
				?>
				<li class="gub-card" data-brand="<?php echo esc_attr( $r['brand'] ); ?>" data-sot="<?php echo esc_attr( $r['sot'] ); ?>" data-charge="<?php echo esc_attr( $r['charge'] ); ?>" data-gaming="<?php echo esc_attr( $r['gaming'] ); ?>" data-tested="<?php echo esc_attr( $r['tested'] ); ?>" data-mah="<?php echo esc_attr( $r['mah'] ); ?>">
					<div class="gub-head">
						<div class="gub-thumb<?php echo empty( $r['image'] ) ? ' gub-noimg' : ''; ?>">
							<?php if ( ! empty( $r['image'] ) ) : ?><img src="<?php echo esc_url( $r['image'] ); ?>" alt="<?php echo esc_attr( $name ); ?>" loading="lazy" decoding="async"><?php endif; ?>
							<span class="gub-rank" aria-hidden="true"><?php echo (int) $i + 1; ?></span>
						</div>
						<div class="gub-title">
							<h3><?php echo $r['review'] ? '<a href="' . esc_url( $r['review'] ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name ); ?></h3>
							<?php if ( $meta_line ) : ?><p class="gub-sub"><?php echo implode( ' · ', $meta_line ); // phpcs:ignore ?></p><?php endif; ?>
						</div>
					</div>

					<div class="gub-sot">
						<div class="gub-sot-top">
							<span class="gub-label">Screen-on-time</span>
							<span class="gub-sot-val"><?php echo $sot ? self::fmt_sot( $sot )[0] : '–'; // phpcs:ignore ?></span>
						</div>
						<?php if ( $sot ) : ?>
							<div class="gub-bar" role="presentation"><span style="width:<?php echo esc_attr( round( $sot / $max_sot * 100, 1 ) ); ?>%"></span></div>
						<?php endif; ?>
					</div>

					<?php if ( $stats ) : ?>
						<dl class="gub-stats">
							<?php foreach ( $stats as $st ) : ?>
								<div><dt><?php echo esc_html( $st[0] ); ?></dt><dd><?php echo $st[1]; // phpcs:ignore ?><?php echo $st[2] ? ' <small>' . esc_html( $st[2] ) . '</small>' : ''; ?></dd></div>
							<?php endforeach; ?>
						</dl>
					<?php endif; ?>

					<div class="gub-foot">
						<?php if ( $r['tested'] ) : ?><span>Diuji <?php echo esc_html( wp_date( 'j M Y', strtotime( $r['tested'] ) ) ); ?></span><?php endif; ?>
						<?php if ( ! empty( $r['video'] ) ) : ?><a href="<?php echo esc_url( $r['video'] ); ?>" target="_blank" rel="noopener"><svg class="gub-play" viewBox="0 0 10 12" width="9" height="11" aria-hidden="true"><path d="M0 0l10 6-10 6z" fill="currentColor"/></svg> Video uji</a><?php endif; ?>
						<?php if ( $r['review'] ) : ?><a href="<?php echo esc_url( $r['review'] ); ?>">Baca review</a><?php endif; ?>
					</div>
					<?php if ( $r['note'] ) : ?>
						<details class="gub-note"><summary>Catatan pengujian</summary><p><?php echo esc_html( $r['note'] ); ?></p></details>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
			</ol>
			<p class="gub-empty" hidden>Tidak ada HP yang cocok.</p>
			<p class="gub-small"><?php echo count( $rows ); ?> HP<?php echo $dates ? ', diuji ' . esc_html( wp_date( 'F Y', strtotime( reset( $dates ) ) ) . ( reset( $dates ) !== end( $dates ) ? ' – ' . wp_date( 'F Y', strtotime( end( $dates ) ) ) : '' ) ) : ''; ?>.<?php echo array_filter( wp_list_pluck( $rows, 'image' ) ) ? ' Gambar HP: GSMArena.' : ''; ?></p>

			<?php if ( '' !== trim( $meta['method'] ) ) : ?>
				<h2>Metodologi Pengujian</h2>
				<?php echo wpautop( esc_html( $meta['method'] ) ); // phpcs:ignore ?>
			<?php endif; ?>
			<?php if ( '' !== trim( $meta['limits'] ) ) : ?>
				<h3>Batasan Data</h3>
				<?php echo wpautop( esc_html( $meta['limits'] ) ); // phpcs:ignore ?>
			<?php endif; ?>
			<?php if ( $meta['author'] ) : ?>
				<p class="gub-small">Pengujian dan analisis: <?php echo esc_html( $meta['author'] ); ?>.</p>
			<?php endif; ?>
		</div>
		<?php
		if ( ! self::$schema_done ) {
			self::$schema_done = true;
			echo self::schema( $rows, $meta, $dates ); // phpcs:ignore
		}
		return ob_get_clean();
	}

	private static function schema( $rows, $meta, $dates ) {
		$data = array(
			'@context'            => 'https://schema.org',
			'@type'               => 'Dataset',
			'name'                => $meta['title'],
			'description'         => $meta['description'] . ( $meta['method'] ? ' Metodologi: ' . preg_replace( '/\s+/', ' ', $meta['method'] ) : '' ),
			'url'                 => get_permalink(),
			'creator'             => array( '@type' => 'Organization', 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ) ),
			'isAccessibleForFree' => true,
			'variableMeasured'    => array( 'Screen-on-time (menit)', 'Konsumsi baterai gaming 1 jam (%)', 'Waktu pengisian 0–100% (menit)', 'Kapasitas baterai (mAh)' ),
			'keywords'            => array( 'uji baterai HP', 'screen on time', 'daya tahan baterai', 'benchmark baterai smartphone' ),
			'distribution'        => array(
				array( '@type' => 'DataDownload', 'encodingFormat' => 'text/csv', 'contentUrl' => self::csv_url() ),
			),
			'dateModified'        => wp_date( 'Y-m-d', (int) get_option( 'gub_updated', time() ) ),
		);
		if ( $meta['license'] ) {
			$data['license'] = $meta['license'];
		}
		if ( $dates ) {
			$data['temporalCoverage'] = reset( $dates ) . '/' . end( $dates );
		}
		return '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>';
	}
}
