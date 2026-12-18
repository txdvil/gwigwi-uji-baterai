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

	public static function shortcode( $atts ) {
		$rows = GUB_Data::rows();
		$meta = GUB_Data::meta();
		$cols = GUB_Data::cols();
		if ( ! $rows ) {
			return current_user_can( 'manage_options' ) ? '<p><em>Belum ada data uji baterai. Isi di Pengaturan › Uji Baterai.</em></p>' : '';
		}
		$dates = array_filter( wp_list_pluck( $rows, 'tested' ) );
		sort( $dates );

		wp_enqueue_style( 'gub', GUB_URL . 'assets/gub.css', array(), GUB_VERSION );
		wp_enqueue_script( 'gub', GUB_URL . 'assets/gub.js', array(), GUB_VERSION, true );

		$show = array( 'model', 'chipset', 'mah', 'sot', 'gaming', 'charge', 'tested' );
		$brands = array_unique( array_filter( wp_list_pluck( $rows, 'brand' ) ) );
		sort( $brands );

		ob_start();
		?>
		<div class="gub">
			<?php $f = self::findings( $rows ); ?>
			<?php if ( $f ) : ?>
				<h2>Temuan Utama</h2>
				<ul class="gub-findings"><?php foreach ( $f as $x ) : ?><li><?php echo wp_kses_post( $x ); ?></li><?php endforeach; ?></ul>
			<?php endif; ?>

			<h2>Tabel Hasil Uji Baterai</h2>
			<div class="gub-tools">
				<input type="search" class="gub-search" placeholder="Cari HP atau chipset…" aria-label="Cari HP">
				<select class="gub-brand" aria-label="Filter merek"><option value="">Semua merek</option><?php foreach ( $brands as $b ) : ?><option><?php echo esc_html( $b ); ?></option><?php endforeach; ?></select>
				<a class="gub-csv" href="<?php echo esc_url( self::csv_url() ); ?>">Unduh CSV</a>
			</div>
			<div class="gub-wrap">
			<table class="gub-table">
				<thead><tr>
					<?php foreach ( $show as $k ) : ?>
						<th data-k="<?php echo esc_attr( $k ); ?>" data-type="<?php echo esc_attr( $cols[ $k ][1] ); ?>" tabindex="0" role="button"><?php echo esc_html( 'model' === $k ? 'HP' : $cols[ $k ][0] ); ?></th>
					<?php endforeach; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( $rows as $r ) : ?>
					<tr data-brand="<?php echo esc_attr( $r['brand'] ); ?>">
						<?php foreach ( $show as $k ) : ?>
							<?php
							$v    = $r[ $k ];
							$sort = $v;
							if ( 'model' === $k ) {
								$name = trim( $r['brand'] . ' ' . $r['model'] );
								$txt  = $r['review'] ? '<a href="' . esc_url( $r['review'] ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name );
								$txt .= ! empty( $r['video'] ) ? ' <a href="' . esc_url( $r['video'] ) . '" target="_blank" rel="noopener" title="Video pengujian" aria-label="Video pengujian ' . esc_attr( $name ) . '">▶</a>' : '';
								$txt .= $r['note'] ? '<br><small>' . esc_html( $r['note'] ) . '</small>' : '';
								$sort = $name;
							} elseif ( 'sot' === $k ) {
								$txt = esc_html( GUB_Data::sot_label( $v ) );
							} elseif ( 'mah' === $k ) {
								$txt = '' === $v ? '–' : esc_html( number_format_i18n( $v ) );
							} elseif ( 'gaming' === $k ) {
								$txt = '' === $v ? '–' : esc_html( number_format_i18n( $v, 0 ) ) . '%';
							} elseif ( 'charge' === $k ) {
								$txt = '' === $v ? '–' : (int) $v . ' mnt' . ( $r['watt'] ? ' <small>(' . (int) $r['watt'] . 'W)</small>' : '' );
							} elseif ( 'tested' === $k ) {
								$txt = $v ? esc_html( wp_date( 'M Y', strtotime( $v ) ) ) : '–';
							} else {
								$txt = '' === $v ? '–' : esc_html( $v );
							}
							?>
							<td data-v="<?php echo esc_attr( $sort ); ?>"><?php echo $txt; // phpcs:ignore ?></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			</div>
			<p class="gub-small">Klik judul kolom untuk mengurutkan. <?php echo count( $rows ); ?> HP<?php echo $dates ? ', diuji ' . esc_html( wp_date( 'F Y', strtotime( reset( $dates ) ) ) . ' – ' . wp_date( 'F Y', strtotime( end( $dates ) ) ) ) : ''; ?>.</p>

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
