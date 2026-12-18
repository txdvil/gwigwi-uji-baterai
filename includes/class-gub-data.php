<?php
defined( 'ABSPATH' ) || exit;

class GUB_Data {

	const ROWS = 'gub_rows';
	const META = 'gub_meta';

	/** Kolom: kunci => [label, tipe]. */
	public static function cols() {
		return array(
			'brand'    => array( 'Merek', 'text' ),
			'model'    => array( 'Model', 'text' ),
			'chipset'  => array( 'Chipset', 'text' ),
			'mah'      => array( 'Baterai (mAh)', 'int' ),
			'screen'   => array( 'Layar', 'text' ),
			'sot'      => array( 'SoT (menit)', 'int' ),
			'gaming'   => array( 'Gaming 1 jam (% turun)', 'num' ),
			'charge'   => array( 'Cas 0–100% (menit)', 'int' ),
			'watt'     => array( 'Charger (W)', 'int' ),
			'price'    => array( 'Harga (Rp)', 'int' ),
			'tested'   => array( 'Tanggal uji', 'date' ),
			'review'   => array( 'URL review', 'url' ),
			'video'    => array( 'Video uji', 'url' ),
			'image'    => array( 'Gambar HP', 'url' ),
			'note'     => array( 'Catatan', 'text' ),
		);
	}

	/**
	 * Bersihkan cache halaman yang memakai [uji_baterai] setelah data berubah
	 * (LiteSpeed Cache, WP Rocket, W3TC, WP Super Cache, SG Optimizer, Cloudflare APO lewat plugin).
	 */
	public static function purge_pages() {
		global $wpdb;
		$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_content LIKE '%[uji_baterai%'" ); // phpcs:ignore
		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			clean_post_cache( $id );
			do_action( 'litespeed_purge_post', $id );
			if ( function_exists( 'rocket_clean_post' ) ) {
				rocket_clean_post( $id );
			}
			if ( function_exists( 'w3tc_flush_post' ) ) {
				w3tc_flush_post( $id );
			}
			if ( function_exists( 'wpsc_delete_post_cache' ) ) {
				wpsc_delete_post_cache( $id );
			}
			if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
				sg_cachepress_purge_cache( get_permalink( $id ) );
			}
		}
		// CSV juga ikut disajikan ulang.
		do_action( 'litespeed_purge_url', add_query_arg( 'gub_csv', 1, home_url( '/' ) ) );
		return count( (array) $ids );
	}

	public static function rows() {
		$r = get_option( self::ROWS, array() );
		return is_array( $r ) ? $r : array();
	}

	public static function meta() {
		$m = get_option( self::META, array() );
		return array_merge( array(
			'title'       => 'Data Uji Baterai HP GwiGwi',
			'description' => 'Hasil uji daya tahan baterai (screen-on-time), konsumsi baterai saat gaming, dan waktu pengisian HP yang diuji langsung oleh redaksi GwiGwi.',
			'method'      => '',
			'limits'      => 'Hasil bisa berbeda di unit lain, versi software lain, dan suhu ruangan berbeda. Setiap HP diuji satu kali kecuali disebut lain di catatan.',
			'author'      => '',
			'license'     => '',
		), is_array( $m ) ? $m : array() );
	}

	/** Contoh metodologi (placeholder di admin, tidak tampil di situs). */
	public static function method_example() {
		return "Kecerahan layar 200 nit (diukur), refresh rate otomatis, Wi-Fi menyala, data seluler mati.\nSkenario campuran: AccuBattery dan GSam Battery mencatat screen-on-time dari 100% sampai HP mati, dengan pemakaian media sosial, YouTube, browsing, dan game bergantian.\nGaming: Genshin Impact grafis High 60 fps selama 1 jam; dicatat persentase baterai yang turun.\nPengisian: charger resmi, dari 0% sampai 100%.";
	}

	public static function clean_row( $in ) {
		$out = array();
		foreach ( self::cols() as $k => $c ) {
			$v = isset( $in[ $k ] ) ? trim( (string) $in[ $k ] ) : '';
			switch ( $c[1] ) {
				case 'int':
					$v = '' === $v ? '' : (int) preg_replace( '/[^\d]/', '', $v );
					break;
				case 'num':
					$v = '' === $v ? '' : (float) str_replace( ',', '.', preg_replace( '/[^\d.,]/', '', $v ) );
					break;
				case 'url':
					$v = esc_url_raw( $v );
					break;
				case 'date':
					$v = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : '';
					break;
				default:
					$v = sanitize_text_field( $v );
			}
			$out[ $k ] = $v;
		}
		return ( '' === $out['brand'] && '' === $out['model'] ) ? null : $out;
	}

	/** "7j 35m" atau "455" (menit). */
	public static function sot_label( $min ) {
		if ( '' === $min || null === $min ) {
			return '–';
		}
		$min = (int) $min;
		return floor( $min / 60 ) . ' jam ' . ( $min % 60 ) . ' menit';
	}

	public static function csv() {
		$cols = self::cols();
		$fh   = fopen( 'php://temp', 'w+' );
		fputcsv( $fh, array_map( function ( $c ) {
			return $c[0];
		}, $cols ) );
		foreach ( self::rows() as $r ) {
			$line = array();
			foreach ( array_keys( $cols ) as $k ) {
				$line[] = isset( $r[ $k ] ) ? $r[ $k ] : '';
			}
			fputcsv( $fh, $line );
		}
		rewind( $fh );
		$out = stream_get_contents( $fh );
		fclose( $fh );
		return "\xEF\xBB\xBF" . $out;
	}

	/** Import CSV dengan header sama seperti ekspor (urutan kolom bebas). */
	public static function import_csv( $text ) {
		$text  = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text );
		$lines = array_filter( preg_split( '/\r\n|\r|\n/', $text ), 'strlen' );
		if ( count( $lines ) < 2 ) {
			return array();
		}
		$delim  = substr_count( $lines[0], ';' ) > substr_count( $lines[0], ',' ) ? ';' : ',';
		$header = str_getcsv( array_shift( $lines ), $delim );
		$map    = array();
		foreach ( $header as $i => $h ) {
			foreach ( self::cols() as $k => $c ) {
				if ( strtolower( trim( $h ) ) === strtolower( $c[0] ) || strtolower( trim( $h ) ) === $k ) {
					$map[ $i ] = $k;
				}
			}
		}
		$rows = array();
		foreach ( $lines as $l ) {
			$vals = str_getcsv( $l, $delim );
			$in   = array();
			foreach ( $map as $i => $k ) {
				$in[ $k ] = isset( $vals[ $i ] ) ? $vals[ $i ] : '';
			}
			$r = self::clean_row( $in );
			if ( $r ) {
				$rows[] = $r;
			}
		}
		return $rows;
	}
}
