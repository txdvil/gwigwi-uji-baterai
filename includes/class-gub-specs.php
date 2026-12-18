<?php
/**
 * Lengkapi spesifikasi HP (chipset, baterai, layar, charger, harga) dari web secara otomatis.
 * Hasil uji (SoT, gaming, waktu cas, tanggal uji, video, catatan) TIDAK pernah disentuh.
 * Riset web memakai AI dari GwiGwi Paraphraser (Claude web search / Gemini Google Search).
 */

defined( 'ABSPATH' ) || exit;

class GUB_Specs {

	/** Kolom spesifikasi yang boleh diisi otomatis. */
	const FIELDS = array( 'chipset', 'mah', 'screen', 'watt', 'price' );

	public static function init() {
		add_action( 'wp_ajax_gub_spec_fill', array( __CLASS__, 'ajax_fill' ) );
	}

	public static function ready() {
		return class_exists( 'GWP_AI' ) && class_exists( 'GWP_Settings' );
	}

	/** Baris yang masih punya kolom spek kosong (atau belum punya link review). */
	public static function todo() {
		$out = array();
		foreach ( GUB_Data::rows() as $i => $r ) {
			foreach ( array_merge( self::FIELDS, array( 'review', 'image' ) ) as $k ) {
				if ( '' === (string) ( $r[ $k ] ?? '' ) ) {
					$out[] = $i;
					break;
				}
			}
		}
		return $out;
	}

	/** Cari artikel review sendiri di situs (judul memuat model HP). */
	public static function find_review( $r ) {
		$q = new WP_Query( array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			's'              => trim( $r['brand'] . ' ' . $r['model'] ),
			'posts_per_page' => 10,
			'fields'         => 'ids',
			'no_found_rows'  => true,
		) );
		$norm  = function ( $s ) {
			return strtolower( preg_replace( '/[^a-z0-9]+/i', '', $s ) );
		};
		$model = $norm( $r['model'] );
		$best  = 0;
		foreach ( $q->posts as $id ) {
			$t = $norm( get_the_title( $id ) );
			if ( $model && false !== strpos( $t, $model ) && preg_match( '/review|ulasan/i', get_the_title( $id ) ) ) {
				return get_permalink( $id );
			}
			if ( ! $best && $model && false !== strpos( $t, $model ) ) {
				$best = $id;
			}
		}
		return '';
	}

	const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

	private static function get( $url ) {
		$res = wp_remote_get( $url, array( 'timeout' => 20, 'headers' => array( 'User-Agent' => self::UA, 'Accept-Language' => 'en' ) ) );
		return ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) ? '' : (string) wp_remote_retrieve_body( $res );
	}

	/** URL gambar utama HP dari halaman spek GSMArena (atau dari pencarian GSMArena). */
	public static function gsmarena_image( $name, $page = '' ) {
		if ( ! $page || false === strpos( $page, 'gsmarena.com/' ) ) {
			$html = self::get( 'https://www.gsmarena.com/results.php3?sQuickSearch=yes&sName=' . rawurlencode( $name ) );
			if ( preg_match( '~<div class="makers">.*?<a href="([^"]+\.php)"~s', $html, $m ) ) {
				$page = 'https://www.gsmarena.com/' . ltrim( $m[1], '/' );
			}
		}
		if ( ! $page ) {
			return array( '', '' );
		}
		$html = self::get( $page );
		if ( preg_match( '~class="specs-photo-main".*?<img[^>]+src="([^"]+)"~s', $html, $m ) || preg_match( '~(https://fdn2?\.gsmarena\.com/vv/bigpic/[^"\']+\.(?:jpg|png|webp))~i', $html, $m ) ) {
			return array( $m[1], $page );
		}
		return array( '', $page );
	}

	/** Unduh gambar ke Media Library (tidak hotlink), kembalikan URL lokal. */
	public static function sideload( $url, $name ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = media_sideload_image( $url, 0, $name, 'id' );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_post_meta( $id, '_wp_attachment_image_alt', $name );
		wp_update_post( array( 'ID' => $id, 'post_excerpt' => 'Gambar: GSMArena' ) );
		update_post_meta( $id, '_gub_source', 'gsmarena' );
		$src = wp_get_attachment_image_src( $id, 'medium' );
		return $src ? $src[0] : wp_get_attachment_url( $id );
	}

	/** @return array|WP_Error spek yang ditemukan */
	public static function lookup( $r ) {
		$name   = trim( $r['brand'] . ' ' . $r['model'] );
		$prompt = "Cari spesifikasi resmi HP \"{$name}\"" . ( $r['chipset'] ? " (chipset {$r['chipset']})" : '' ) . ". Utamakan GSMArena (sertakan URL halaman spesifikasinya di gsmarena.com), situs resmi merek, dan media teknologi Indonesia. Catat: chipset, kapasitas baterai (mAh), layar (ukuran inci, jenis panel, refresh rate), daya fast charging kabel maksimal (W) dan daya charger di dalam kotak bila disebut, serta harga resmi di Indonesia saat rilis (Rp, varian termurah). Sebutkan URL sumber untuk tiap angka. Bila ada beberapa varian/region, pilih varian Indonesia.";
		$res    = GWP_AI::research( $prompt, 'Anda peneliti spesifikasi gadget. Hanya fakta yang ada di sumber, jangan menebak.', 4 );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$schema = array(
			'type'       => 'OBJECT',
			'properties' => array(
				'chipset' => array( 'type' => 'STRING' ),
				'mah'     => array( 'type' => 'INTEGER' ),
				'screen'  => array( 'type' => 'STRING' ),
				'watt'    => array( 'type' => 'INTEGER' ),
				'price'   => array( 'type' => 'INTEGER' ),
				'source'  => array( 'type' => 'STRING' ),
			),
			'required'   => array( 'chipset', 'mah', 'screen', 'watt', 'price', 'source' ),
		);
		$json = GWP_AI::generate_json(
			array( array( 'text' => "HP: {$name}\n\nCATATAN RISET:\n" . $res['text'] . "\n\nSUMBER:\n" . implode( "\n", wp_list_pluck( (array) ( $res['sources'] ?? array() ), 'url' ) ) ) ),
			"Ubah catatan riset menjadi data spesifikasi. Aturan:\n- Isi hanya yang tertulis jelas di catatan; kosongkan string atau isi 0 bila tidak ada atau ragu.\n- chipset: nama lengkap, mis. \"MediaTek Helio G81 Ultimate\".\n- screen: ringkas, mis. \"6,78\\\" AMOLED 120Hz\".\n- watt: daya charger di dalam kotak bila disebut, kalau tidak ada pakai daya fast charging kabel maksimal.\n- price: harga resmi Indonesia saat rilis dalam rupiah (angka saja), 0 bila tidak ada harga Indonesia.\n- source: URL halaman spesifikasi GSMArena bila ada di catatan/sumber, kalau tidak ada pakai situs resmi.\n- JANGAN mengisi hasil uji baterai apa pun.",
			$schema,
			0.1
		);
		return is_wp_error( $json ) ? $json : $json;
	}

	public static function ajax_fill() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'gub_yt', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Sesi habis, muat ulang halaman.' ), 403 );
		}
		if ( ! self::ready() ) {
			wp_send_json_error( array( 'message' => 'Plugin GwiGwi Paraphraser belum aktif.' ) );
		}
		$i    = isset( $_POST['i'] ) ? (int) $_POST['i'] : -1; // phpcs:ignore
		$rows = GUB_Data::rows();
		if ( ! isset( $rows[ $i ] ) ) {
			wp_send_json_error( array( 'message' => 'Baris tidak ditemukan (data berubah?).' ) );
		}
		@set_time_limit( 300 ); // phpcs:ignore
		$r      = $rows[ $i ];
		$name   = trim( $r['brand'] . ' ' . $r['model'] );
		$filled = array();

		if ( '' === (string) $r['review'] ) {
			$url = self::find_review( $r );
			if ( $url ) {
				$r['review'] = $url;
				$filled[]    = 'link review';
			}
		}

		$need = array_filter( self::FIELDS, function ( $k ) use ( $r ) {
			return '' === (string) $r[ $k ];
		} );
		$err = '';
		if ( $need ) {
			$spec = self::lookup( $r );
			if ( is_wp_error( $spec ) ) {
				$err = $spec->get_error_message();
			} else {
				$clean = GUB_Data::clean_row( array_merge( $r, array(
					'chipset' => (string) ( $spec['chipset'] ?? '' ),
					'mah'     => (int) ( $spec['mah'] ?? 0 ) ?: '',
					'screen'  => (string) ( $spec['screen'] ?? '' ),
					'watt'    => (int) ( $spec['watt'] ?? 0 ) ?: '',
					'price'   => (int) ( $spec['price'] ?? 0 ) ?: '',
				) ) );
				$labels = array( 'chipset' => 'chipset', 'mah' => 'baterai', 'screen' => 'layar', 'watt' => 'charger', 'price' => 'harga' );
				foreach ( $need as $k ) {
					if ( $clean && '' !== (string) $clean[ $k ] ) {
						$r[ $k ]  = $clean[ $k ];
						$filled[] = $labels[ $k ];
					}
				}
				if ( ! empty( $spec['source'] ) ) {
					$src = get_option( 'gub_spec_sources', array() );
					$src = is_array( $src ) ? $src : array();
					$src[ strtolower( $name ) ] = esc_url_raw( $spec['source'] );
					update_option( 'gub_spec_sources', $src, false );
				}
			}
		}

		if ( '' === (string) ( $r['image'] ?? '' ) ) {
			$srcs = get_option( 'gub_spec_sources', array() );
			$page = is_array( $srcs ) ? (string) ( $srcs[ strtolower( $name ) ] ?? '' ) : '';
			list( $img ) = self::gsmarena_image( $name, $page );
			if ( $img ) {
				$local = self::sideload( $img, $name );
				if ( ! is_wp_error( $local ) ) {
					$r['image'] = $local;
					$filled[]   = 'gambar';
				} else {
					$err .= ( $err ? '; ' : '' ) . 'gambar gagal diunduh: ' . $local->get_error_message();
				}
			} else {
				$err .= ( $err ? '; ' : '' ) . 'gambar tidak ditemukan di GSMArena';
			}
		}

		if ( $filled ) {
			$rows[ $i ] = $r;
			update_option( GUB_Data::ROWS, $rows, false );
			update_option( 'gub_updated', time(), false );
			GUB_Data::purge_pages();
		}
		wp_send_json_success( array(
			'message' => $name . ': ' . ( $filled ? 'diisi ' . implode( ', ', $filled ) : 'tidak ada yang bisa diisi' ) . ( $err ? ' (riset gagal: ' . $err . ')' : '' ),
		) );
	}
}
