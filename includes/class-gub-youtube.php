<?php
/**
 * Ambil data uji baterai dari video YouTube GwiGwi.
 *
 * Urutan: baca caption video (gratis, cepat). Bila angka SoT/charging tidak ditemukan di caption,
 * video "ditonton" Gemini (suara + teks di layar). Hasilnya masuk antrean draft untuk dicek
 * pemilik sebelum masuk tabel. Memakai API key, caption, dan AI dari plugin GwiGwi Paraphraser.
 */

defined( 'ABSPATH' ) || exit;

class GUB_YouTube {

	const PENDING = 'gub_pending';
	const DONE    = 'gub_yt_done';

	public static function init() {
		add_action( 'wp_ajax_gub_yt_find', array( __CLASS__, 'ajax_find' ) );
		add_action( 'wp_ajax_gub_yt_enqueue', array( __CLASS__, 'ajax_enqueue' ) );
		add_action( 'wp_ajax_gub_yt_job', array( __CLASS__, 'ajax_job' ) );
		add_action( 'wp_ajax_gub_yt_stop', array( __CLASS__, 'ajax_stop' ) );
		add_action( 'wp_ajax_gub_yt_bg', array( __CLASS__, 'ajax_bg' ) );
		add_action( 'wp_ajax_nopriv_gub_yt_bg', array( __CLASS__, 'ajax_bg' ) );
		add_action( 'gub_yt_worker', array( __CLASS__, 'worker' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_gub_pending', array( __CLASS__, 'handle_pending' ) );
	}

	/** Paraphraser terpasang dan aktif? */
	public static function ready() {
		return class_exists( 'GWP_YouTube' ) && class_exists( 'GWP_Captions' ) && class_exists( 'GWP_AI' ) && class_exists( 'GWP_Gemini' ) && class_exists( 'GWP_Settings' );
	}

	public static function pending() {
		$p = get_option( self::PENDING, array() );
		return is_array( $p ) ? $p : array();
	}

	public static function done() {
		$d = get_option( self::DONE, array() );
		return is_array( $d ) ? $d : array();
	}

	/** Catat hasil per video: n = jumlah hasil (0 = tidak ada angka), -1 = gagal. */
	private static function mark( $id, $n, $err ) {
		$done        = self::done();
		$done[ $id ] = array( 't' => time(), 'n' => (int) $n, 'err' => mb_substr( (string) $err, 0, 160 ) );
		update_option( self::DONE, $done, false );
	}

	/** Status video untuk daftar: '' (belum), 'ok', 'none', 'fail', 'old' (diproses versi lama, hasil tidak diketahui). */
	public static function status( $id ) {
		$d = self::done();
		if ( ! isset( $d[ $id ] ) ) {
			return array( '', '' );
		}
		$x = $d[ $id ];
		if ( ! is_array( $x ) ) {
			return array( 'old', '' ); // Versi 1.0.x tidak mencatat hasilnya (bisa saja gagal): tawarkan ulang.
		}
		return $x['n'] < 0 ? array( 'fail', $x['err'] ) : array( $x['n'] ? 'ok' : 'none', $x['n'] ? $x['n'] . ' hasil' : 'tidak ada angka' );
	}

	private static function guard() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( 'gub_yt', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Sesi habis, muat ulang halaman.' ), 403 );
		}
		if ( ! self::ready() ) {
			wp_send_json_error( array( 'message' => 'Plugin GwiGwi Paraphraser belum aktif di situs ini.' ) );
		}
	}

	/** ID video dari URL/ID yang ditempel. */
	public static function parse_ids( $text ) {
		preg_match_all( '~(?:v=|youtu\.be/|shorts/|embed/|live/|^|\s)([A-Za-z0-9_-]{11})(?=$|[\s&?/#])~m', (string) $text, $m );
		return array_values( array_unique( $m[1] ) );
	}

	/* ================= Cari video tes baterai di channel ================= */

	public static function ajax_find() {
		self::guard();
		$key     = GWP_YouTube::api_key();
		$channel = GWP_YouTube::channel_id();
		if ( ! $key || ! $channel ) {
			wp_send_json_error( array( 'message' => 'Channel YouTube atau API key belum diisi di Pengaturan GwiGwi Paraphraser (tab YouTube).' ) );
		}
		$queries = array( 'battery test', 'screen on time', 'tes baterai', 'tahan berapa jam', 'charging', 'SOT' );
		$found   = array();
		$errors  = array();
		foreach ( $queries as $q ) {
			$res = wp_remote_get( add_query_arg( array(
				'part'       => 'snippet',
				'channelId'  => $channel,
				'q'          => $q,
				'type'       => 'video',
				'order'      => 'date',
				'maxResults' => 50,
				'key'        => $key,
			), 'https://www.googleapis.com/youtube/v3/search' ), array( 'timeout' => 20 ) );
			if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
				$errors[] = is_wp_error( $res ) ? $res->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $res );
				continue;
			}
			$d = json_decode( wp_remote_retrieve_body( $res ), true );
			foreach ( (array) ( $d['items'] ?? array() ) as $it ) {
				$id    = (string) ( $it['id']['videoId'] ?? '' );
				$title = html_entity_decode( (string) ( $it['snippet']['title'] ?? '' ), ENT_QUOTES, 'UTF-8' );
				if ( ! $id || isset( $found[ $id ] ) ) {
					continue;
				}
				// Saring judul yang memang tentang baterai / charging.
				if ( ! preg_match( '/batter|baterai|screen.?on|\bsot\b|charg|cas\b|ngecas|isi daya|tahan berapa|daya tahan|🔋/iu', $title ) ) {
					continue;
				}
				$found[ $id ] = array(
					'id'    => $id,
					'title' => $title,
					'date'  => substr( (string) ( $it['snippet']['publishedAt'] ?? '' ), 0, 10 ),
				);
			}
		}
		if ( ! $found && $errors ) {
			wp_send_json_error( array( 'message' => 'Pencarian YouTube gagal: ' . implode( '; ', array_unique( $errors ) ) ) );
		}
		foreach ( $found as $id => &$f ) {
			list( $st, $info ) = self::status( $id );
			$f['state']  = $st;
			$f['info']   = $info;
			$f['done']   = in_array( $st, array( 'ok', 'none' ), true );
		}
		unset( $f );
		uasort( $found, function ( $a, $b ) {
			return strcmp( $b['date'], $a['date'] );
		} );
		wp_send_json_success( array( 'videos' => array_values( $found ) ) );
	}

	/* ================= Ekstrak angka dari satu video ================= */

	private static function schema() {
		$phone = array(
			'type'       => 'OBJECT',
			'properties' => array(
				'brand'           => array( 'type' => 'STRING' ),
				'model'           => array( 'type' => 'STRING' ),
				'chipset'         => array( 'type' => 'STRING' ),
				'mah'             => array( 'type' => 'INTEGER' ),
				'sot_minutes'     => array( 'type' => 'INTEGER' ),
				'gaming_drop'     => array( 'type' => 'NUMBER' ),
				'charge_minutes'  => array( 'type' => 'INTEGER' ),
				'charger_watt'    => array( 'type' => 'INTEGER' ),
				'test_conditions' => array( 'type' => 'STRING' ),
				'evidence'        => array( 'type' => 'STRING' ),
			),
			'required'   => array( 'brand', 'model', 'mah', 'sot_minutes', 'gaming_drop', 'charge_minutes', 'charger_watt', 'evidence' ),
		);
		return array(
			'type'       => 'OBJECT',
			'properties' => array(
				'found'  => array( 'type' => 'BOOLEAN' ),
				'phones' => array( 'type' => 'ARRAY', 'items' => $phone ),
			),
			'required'   => array( 'found', 'phones' ),
		);
	}

	private static function rules() {
		return 'Tugasmu MENGAMBIL hasil uji baterai HP dari video GwiGwi. Aturan:'
			. "\n- Ambil HANYA angka hasil pengujian yang benar-benar diucapkan atau tampil di video. Jangan menebak, jangan memakai klaim pabrikan, jangan memakai pengetahuanmu sendiri."
			. "\n- sot_minutes: screen-on-time total dari 100% sampai habis (atau sampai batas yang disebut) dalam MENIT. \"9 jam 20 menit\" = 560. Bila tidak ada, isi 0."
			. "\n- gaming_drop: persen baterai yang turun selama 1 jam bermain game. Bila durasi bukan 1 jam atau tidak ada, isi 0 dan jelaskan di test_conditions."
			. "\n- charge_minutes: waktu pengisian 0/1% sampai 100% dalam menit. Bila hanya sebagian (mis. 20–80%), isi 0 dan tulis di test_conditions. charger_watt: daya charger yang dipakai saat tes."
			. "\n- mah: kapasitas baterai bila disebut. chipset bila disebut."
			. "\n- Video perbandingan dua HP: satu objek per HP."
			. "\n- evidence: kutipan singkat atau deskripsi teks di layar yang menunjukkan angka itu, beserta perkiraan detik/menitnya."
			. "\n- found=false dan phones kosong bila video tidak memuat hasil uji baterai/charging sama sekali (mis. hanya spesifikasi atau unboxing).";
	}

	private static function meta( $id ) {
		$key = GWP_YouTube::api_key();
		if ( ! $key ) {
			return array( 'title' => '', 'description' => '', 'seconds' => 0, 'date' => '' );
		}
		$res = wp_remote_get( add_query_arg( array( 'part' => 'snippet,contentDetails', 'id' => $id, 'key' => $key ), 'https://www.googleapis.com/youtube/v3/videos' ), array( 'timeout' => 15 ) );
		$d   = is_wp_error( $res ) ? array() : (array) json_decode( wp_remote_retrieve_body( $res ), true );
		$it  = $d['items'][0] ?? array();
		$sec = 0;
		if ( preg_match( '/^P(?:(\d+)D)?T?(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/', (string) ( $it['contentDetails']['duration'] ?? '' ), $m ) ) {
			$sec = (int) ( $m[1] ?? 0 ) * 86400 + (int) ( $m[2] ?? 0 ) * 3600 + (int) ( $m[3] ?? 0 ) * 60 + (int) ( $m[4] ?? 0 );
		}
		return array(
			'title'       => (string) ( $it['snippet']['title'] ?? '' ),
			'description' => mb_substr( (string) ( $it['snippet']['description'] ?? '' ), 0, 2000 ),
			'seconds'     => $sec,
			'date'        => substr( (string) ( $it['snippet']['publishedAt'] ?? '' ), 0, 10 ),
		);
	}

	private static function has_numbers( $res ) {
		foreach ( (array) ( $res['phones'] ?? array() ) as $p ) {
			if ( (int) ( $p['sot_minutes'] ?? 0 ) > 0 || (int) ( $p['charge_minutes'] ?? 0 ) > 0 || (float) ( $p['gaming_drop'] ?? 0 ) > 0 ) {
				return true;
			}
		}
		return false;
	}

	/** @return array|WP_Error { method, phones } */
	public static function extract( $id ) {
		$meta  = self::meta( $id );
		$head  = 'Judul video: ' . $meta['title'] . "\nTanggal tayang: " . $meta['date'] . "\n" . ( $meta['description'] ? "Deskripsi:\n" . $meta['description'] . "\n" : '' );
		$notes = array();

		// 1. Caption (gratis).
		$cap = apply_filters( 'gub_captions', null, $id );
		if ( null === $cap ) {
			$cap = GWP_Captions::fetch( $id, 'id' );
		}
		if ( ! is_wp_error( $cap ) && ! empty( $cap['segments'] ) ) {
			$text = implode( "\n", wp_list_pluck( GWP_Captions::paragraphs( $cap['segments'], 30 ), 2 ) );
			$res  = GWP_AI::generate_json(
				array( array( 'text' => $head . "\nTRANSKRIP (caption YouTube, bisa ada salah dengar pada angka):\n" . mb_substr( $text, 0, 60000 ) ) ),
				self::rules(),
				self::schema(),
				0.1
			);
			if ( ! is_wp_error( $res ) && self::has_numbers( $res ) ) {
				return array( 'method' => 'caption', 'phones' => (array) $res['phones'], 'date' => $meta['date'] );
			}
			$notes[] = is_wp_error( $res ) ? 'AI gagal membaca caption: ' . $res->get_error_message() : 'Caption ada, tapi tidak menyebut angka hasil uji';
		} else {
			$notes[] = 'Caption tidak tersedia' . ( is_wp_error( $cap ) ? ' (' . $cap->get_error_message() . ')' : '' );
		}

		// 2. Gemini menonton video (suara + teks di layar).
		if ( ! GWP_Settings::get( 'api_key' ) ) {
			return new WP_Error( 'gub_yt', implode( '. ', $notes ) . '. API key Gemini belum diisi di Paraphraser, jadi video tidak bisa ditonton.' );
		}
		$video = array( 'file_data' => array( 'file_uri' => 'https://www.youtube.com/watch?v=' . $id ) );
		if ( $meta['seconds'] > 300 ) {
			$video['video_metadata'] = array( 'fps' => 0.5 ); // Video panjang: lebih hemat, teks di layar tetap terbaca.
		}
		$res = GWP_Gemini::generate_json(
			array( $video, array( 'text' => $head . "\nTonton video ini (suara DAN teks/angka di layar, termasuk screenshot aplikasi seperti AccuBattery) lalu isi field sesuai aturan." ) ),
			self::rules(),
			self::schema(),
			0.1,
			array( 'media_resolution' => 'MEDIA_RESOLUTION_MEDIUM', 'timeout' => 420, 'timeout_fallback' => false )
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'gub_yt', implode( '. ', $notes ) . '. Gemini: ' . $res->get_error_message() );
		}
		return array( 'method' => 'gemini', 'phones' => (array) ( $res['phones'] ?? array() ), 'date' => $meta['date'] );
	}

	/**
	 * Proses satu video: ekstrak angka, simpan ke antrean hasil, catat status.
	 *
	 * @return array|WP_Error { added, message }
	 */
	public static function process_one( $id ) {
		$res = self::extract( $id );
		if ( is_wp_error( $res ) ) {
			// Gagal (timeout, kuota, error API): JANGAN ditandai selesai supaya bisa diulang.
			self::mark( $id, -1, $res->get_error_message() );
			return $res;
		}
		$added   = 0;
		$pending = self::pending();
		foreach ( $res['phones'] as $p ) {
			$row = GUB_Data::clean_row( array(
				'brand'   => $p['brand'] ?? '',
				'model'   => $p['model'] ?? '',
				'chipset' => $p['chipset'] ?? '',
				'mah'     => (int) ( $p['mah'] ?? 0 ) ?: '',
				'sot'     => (int) ( $p['sot_minutes'] ?? 0 ) ?: '',
				'gaming'  => (float) ( $p['gaming_drop'] ?? 0 ) ?: '',
				'charge'  => (int) ( $p['charge_minutes'] ?? 0 ) ?: '',
				'watt'    => (int) ( $p['charger_watt'] ?? 0 ) ?: '',
				'video'   => 'https://www.youtube.com/watch?v=' . $id,
				'tested'  => (string) ( $res['date'] ?? '' ),
				'note'    => (string) ( $p['test_conditions'] ?? '' ),
			) );
			if ( ! $row || ( '' === $row['sot'] && '' === $row['charge'] && '' === $row['gaming'] ) ) {
				continue;
			}
			$pending[] = array(
				'key'      => wp_generate_password( 8, false ),
				'row'      => $row,
				'video'    => $id,
				'method'   => $res['method'],
				'evidence' => sanitize_text_field( (string) ( $p['evidence'] ?? '' ) ),
				't'        => time(),
			);
			$added++;
		}
		update_option( self::PENDING, $pending, false );
		self::mark( $id, $added, '' );
		$via = 'caption' === $res['method'] ? 'caption' : 'Gemini';
		return array(
			'added'   => $added,
			'message' => $added ? $added . ' hasil masuk antrean (lewat ' . $via . ').' : 'Tidak ada angka hasil uji di video ini.',
		);
	}

	/* ================= Proses di latar belakang ================= */

	const JOB  = 'gub_yt_job';
	const LOCK = 'gub_yt_lock';

	public static function job() {
		$j = get_option( self::JOB, array() );
		return array_merge( array( 'queue' => array(), 'total' => 0, 'done' => 0, 'added' => 0, 'current' => '', 'log' => array(), 'started' => 0, 'finished' => 0, 'seen' => 1, 'beat' => 0 ), is_array( $j ) ? $j : array() );
	}

	private static function save_job( $j ) {
		update_option( self::JOB, $j, false );
	}

	private static function bg_key() {
		$k = get_option( 'gub_bg_key' );
		if ( ! $k ) {
			$k = wp_generate_password( 32, false );
			update_option( 'gub_bg_key', $k, false );
		}
		return $k;
	}

	/** Picu worker lewat request ke server sendiri (tidak menunggu jawaban), plus WP-Cron sebagai cadangan. */
	public static function kick() {
		if ( ! wp_next_scheduled( 'gub_yt_worker' ) ) {
			wp_schedule_single_event( time() + 120, 'gub_yt_worker' );
		}
		wp_remote_post( admin_url( 'admin-ajax.php' ), array(
			'blocking'  => false,
			'timeout'   => 1,
			'sslverify' => false,
			'body'      => array( 'action' => 'gub_yt_bg', 'key' => self::bg_key() ),
		) );
	}

	public static function ajax_enqueue() {
		self::guard();
		$ids = array_values( array_unique( array_filter( array_map( function ( $v ) {
			$v = sanitize_text_field( (string) $v );
			return preg_match( '/^[A-Za-z0-9_-]{11}$/', $v ) ? $v : '';
		}, (array) wp_unslash( $_POST['ids'] ?? array() ) ) ) ) ); // phpcs:ignore
		if ( ! $ids ) {
			wp_send_json_error( array( 'message' => 'Pilih atau tempel video dulu.' ) );
		}
		$j = self::job();
		if ( ! $j['queue'] ) { // Mulai sesi baru.
			$j = array_merge( $j, array( 'total' => 0, 'done' => 0, 'added' => 0, 'log' => array(), 'started' => time(), 'finished' => 0 ) );
		}
		$new          = array_values( array_diff( $ids, $j['queue'], array( $j['current'] ) ) );
		$j['queue']   = array_merge( $j['queue'], $new );
		$j['total']  += count( $new );
		$j['seen']    = 0;
		self::save_job( $j );
		self::kick();
		wp_send_json_success( self::job_public() );
	}

	public static function ajax_job() {
		self::guard();
		$j = self::job();
		// Worker macet (tidak ada detak > 10 menit) tapi antrean masih ada: picu ulang.
		if ( $j['queue'] && time() - (int) $j['beat'] > 600 && ! get_transient( self::LOCK ) ) {
			self::kick();
		}
		wp_send_json_success( self::job_public() );
	}

	public static function ajax_stop() {
		self::guard();
		$j          = self::job();
		$j['log'][] = 'Dihentikan: ' . count( $j['queue'] ) . ' video dibatalkan.';
		$j['queue'] = array();
		$j['finished'] = time();
		self::save_job( $j );
		wp_send_json_success( self::job_public() );
	}

	public static function job_public() {
		$j = self::job();
		return array(
			'running' => (bool) ( $j['queue'] || $j['current'] ),
			'total'   => (int) $j['total'],
			'done'    => (int) $j['done'],
			'added'   => (int) $j['added'],
			'current' => (string) $j['current'],
			'left'    => count( $j['queue'] ),
			'log'     => array_slice( (array) $j['log'], -30 ),
		);
	}

	/** Endpoint loopback (tanpa login, dilindungi kunci rahasia). */
	public static function ajax_bg() {
		$key = isset( $_POST['key'] ) ? (string) wp_unslash( $_POST['key'] ) : ''; // phpcs:ignore
		if ( ! hash_equals( self::bg_key(), $key ) ) {
			wp_die( '', '', array( 'response' => 403 ) );
		}
		self::worker();
		wp_die();
	}

	/** Kerjakan satu video, lalu picu dirinya lagi bila antrean masih ada. */
	public static function worker() {
		if ( ! self::ready() || get_transient( self::LOCK ) ) {
			return;
		}
		$j = self::job();
		if ( ! $j['queue'] ) {
			return;
		}
		set_transient( self::LOCK, 1, 15 * MINUTE_IN_SECONDS );
		ignore_user_abort( true );
		@set_time_limit( 900 ); // phpcs:ignore

		$id           = array_shift( $j['queue'] );
		$j['current'] = $id;
		$j['beat']    = time();
		self::save_job( $j );

		$res = self::process_one( $id );

		$j            = self::job(); // Bisa berubah (ditambah/dihentikan) selama proses.
		$j['current'] = '';
		$j['done']++;
		$j['beat']    = time();
		if ( is_wp_error( $res ) ) {
			$j['log'][] = $id . ': gagal — ' . $res->get_error_message();
		} else {
			$j['added'] += (int) $res['added'];
			$j['log'][]  = $id . ': ' . $res['message'];
		}
		$j['log'] = array_slice( $j['log'], -60 );
		if ( ! $j['queue'] ) {
			$j['finished'] = time();
		}
		self::save_job( $j );
		delete_transient( self::LOCK );

		if ( $j['queue'] ) {
			self::kick();
		}
	}

	/** Pemberitahuan di admin saat proses latar belakang selesai. */
	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$j = self::job();
		if ( $j['seen'] || ! $j['finished'] || $j['queue'] ) {
			return;
		}
		$url = admin_url( 'options-general.php?page=' . GUB_Admin::SLUG . '#gub-yt' );
		echo '<div class="notice notice-success is-dismissible"><p><strong>Uji Baterai:</strong> proses YouTube selesai, ' . (int) $j['done'] . ' video diproses, ' . (int) $j['added'] . ' hasil masuk antrean. <a href="' . esc_url( $url ) . '">Cek dan masukkan ke tabel</a></p></div>';
		if ( isset( $_GET['page'] ) && GUB_Admin::SLUG === $_GET['page'] ) { // phpcs:ignore
			$j['seen'] = 1;
			self::save_job( $j );
		}
	}

	/* ================= Antrean: tambahkan / abaikan ================= */

	public static function handle_pending() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Tidak diizinkan.' );
		}
		check_admin_referer( 'gub_pending' );
		$act     = isset( $_POST['act'] ) ? sanitize_key( $_POST['act'] ) : ''; // phpcs:ignore
		$keys    = array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['keys'] ?? array() ) ); // phpcs:ignore
		$pending = self::pending();
		$rows    = GUB_Data::rows();
		$n       = 0;
		foreach ( $pending as $i => $p ) {
			if ( ! in_array( $p['key'], $keys, true ) ) {
				continue;
			}
			if ( 'add' === $act ) {
				$rows = self::merge( $rows, $p['row'] );
			}
			unset( $pending[ $i ] );
			$n++;
		}
		update_option( self::PENDING, array_values( $pending ), false );
		if ( 'add' === $act ) {
			update_option( GUB_Data::ROWS, $rows, false );
			update_option( 'gub_updated', time(), false );
			GUB_Data::purge_pages();
		}
		wp_safe_redirect( admin_url( 'options-general.php?page=' . GUB_Admin::SLUG . '&msg=' . ( 'add' === $act ? 'pending-add-' : 'pending-skip-' ) . $n . '#gub-yt' ) );
		exit;
	}

	/** Gabung ke baris HP yang sama (merek + model), hanya mengisi kolom yang masih kosong. */
	public static function merge( $rows, $new ) {
		$norm = function ( $r ) {
			return strtolower( preg_replace( '/[^a-z0-9]+/i', '', $r['brand'] . $r['model'] ) );
		};
		foreach ( $rows as &$r ) {
			if ( $norm( $r ) === $norm( $new ) || strtolower( preg_replace( '/[^a-z0-9]+/i', '', $r['model'] ) ) === strtolower( preg_replace( '/[^a-z0-9]+/i', '', $new['brand'] . $new['model'] ) ) ) {
				foreach ( $new as $k => $v ) {
					if ( '' !== $v && ( ! isset( $r[ $k ] ) || '' === $r[ $k ] ) ) {
						$r[ $k ] = $v;
					}
				}
				return $rows;
			}
		}
		unset( $r );
		$rows[] = $new;
		return $rows;
	}
}
