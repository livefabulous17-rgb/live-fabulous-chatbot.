<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function lfcb_table() {
	global $wpdb;
	return $wpdb->prefix . 'lfcb_leads';
}

function lfcb_create_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = lfcb_table();
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE $table (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  token varchar(64) NOT NULL,
  created_at datetime NOT NULL,
  name varchar(120) NOT NULL DEFAULT '',
  phone varchar(24) NOT NULL DEFAULT '',
  service varchar(160) NOT NULL DEFAULT '',
  property varchar(160) NOT NULL DEFAULT '',
  area varchar(200) NOT NULL DEFAULT '',
  budget varchar(80) NOT NULL DEFAULT '',
  start_when varchar(120) NOT NULL DEFAULT '',
  priority varchar(200) NOT NULL DEFAULT '',
  questions text NOT NULL,
  call_at varchar(16) NOT NULL DEFAULT '',
  page varchar(255) NOT NULL DEFAULT '',
  completed tinyint(1) NOT NULL DEFAULT 0,
  dirty tinyint(1) NOT NULL DEFAULT 1,
  sync_error varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY token (token),
  KEY call_at (call_at)
) $charset;"
	);
}

function lfcb_tz() {
	return new DateTimeZone( 'Asia/Kolkata' );
}

/** Returns a clean phone number, or '' when it is not valid. */
function lfcb_clean_phone( $raw ) {
	$raw   = trim( (string) $raw );
	$digit = preg_replace( '/\D/', '', $raw );
	if ( preg_match( '/^(?:91|0)?([6-9]\d{9})$/', $digit, $m ) && ! ( '+' === substr( $raw, 0, 1 ) && '91' !== substr( $digit, 0, 2 ) ) ) {
		return $m[1];
	}
	if ( '+' === substr( $raw, 0, 1 ) && '91' !== substr( $digit, 0, 2 ) && preg_match( '/^[1-9]\d{7,14}$/', $digit ) ) {
		return '+' . $digit;
	}
	return '';
}

/** Free call times for the next working days: [ [date, label, times[]] ]. */
function lfcb_open_slots( $ignore_lead = 0 ) {
	global $wpdb;
	$s     = lfcb_settings();
	$times = lfcb_slot_times( $s['slots'] );
	$off   = array_map( 'intval', (array) $s['days_off'] );
	if ( ! $times || count( array_unique( $off ) ) >= 7 ) {
		return array();
	}
	$now   = new DateTimeImmutable( 'now', lfcb_tz() );
	$taken = $wpdb->get_col(
		$wpdb->prepare( 'SELECT call_at FROM ' . lfcb_table() . " WHERE call_at >= %s AND id <> %d", $now->format( 'Y-m-d' ), $ignore_lead ) // phpcs:ignore
	);
	$taken = array_flip( $taken );
	$days  = array();
	for ( $i = 0; $i < 21 && count( $days ) < 6; $i++ ) {
		$day = $now->modify( "+$i day" );
		if ( in_array( (int) $day->format( 'w' ), $off, true ) ) {
			continue;
		}
		$free = array();
		foreach ( $times as $t ) {
			$at = new DateTimeImmutable( $day->format( 'Y-m-d' ) . ' ' . $t, lfcb_tz() );
			// At least two hours' notice.
			if ( $at->getTimestamp() < $now->getTimestamp() + 7200 || isset( $taken[ $at->format( 'Y-m-d H:i' ) ] ) ) {
				continue;
			}
			$free[] = array( 'value' => $at->format( 'Y-m-d H:i' ), 'label' => $at->format( 'g:i A' ) );
		}
		if ( $free ) {
			$label  = 0 === $i ? 'Today' : ( 1 === $i ? 'Tomorrow' : $day->format( 'D, j M' ) );
			$days[] = array( 'label' => $label, 'full' => $day->format( 'D, j M' ), 'times' => $free );
		}
	}
	return $days;
}

add_action( 'rest_api_init', 'lfcb_routes' );

function lfcb_routes() {
	// Public on purpose: visitors are not logged in, and cached pages cannot carry a valid nonce.
	// Protected by rate limit, honeypot, validation and a private per-lead token.
	register_rest_route( 'lf-chat/v1', '/lead', array(
		'methods'             => 'POST',
		'callback'            => 'lfcb_rest_lead',
		'permission_callback' => '__return_true',
	) );
	register_rest_route( 'lf-chat/v1', '/slots', array(
		'methods'             => 'GET',
		'callback'            => 'lfcb_rest_slots',
		'permission_callback' => '__return_true',
	) );
}

function lfcb_rest_slots() {
	$r = new WP_REST_Response( array( 'days' => lfcb_open_slots() ) );
	$r->header( 'Cache-Control', 'no-store, max-age=0' );
	return $r;
}

function lfcb_rest_lead( WP_REST_Request $req ) {
	global $wpdb;
	$in = $req->get_json_params();
	if ( ! is_array( $in ) ) {
		return new WP_Error( 'bad_request', 'Invalid request.', array( 'status' => 400 ) );
	}
	if ( ! empty( $in['website'] ) ) { // Honeypot: only bots fill this.
		return array( 'ok' => true, 'token' => 'ok', 'ref' => '' );
	}

	$limits = array( 'name' => 120, 'service' => 160, 'property' => 160, 'area' => 200, 'budget' => 80, 'start_when' => 120, 'priority' => 200, 'page' => 255 );
	$data   = array();
	foreach ( $limits as $key => $max ) {
		if ( isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ) {
			$data[ $key ] = mb_substr( sanitize_text_field( (string) $in[ $key ] ), 0, $max );
		}
	}
	$data['questions'] = '';
	if ( isset( $in['questions'] ) && is_array( $in['questions'] ) ) {
		$qs = array();
		foreach ( array_slice( $in['questions'], 0, 12 ) as $q ) {
			if ( is_scalar( $q ) ) {
				$qs[] = mb_substr( sanitize_text_field( (string) $q ), 0, 200 );
			}
		}
		$data['questions'] = implode( ' | ', array_filter( $qs ) );
	}
	$data['phone'] = lfcb_clean_phone( isset( $in['phone'] ) && is_scalar( $in['phone'] ) ? $in['phone'] : '' );
	if ( '' === $data['phone'] ) {
		return new WP_Error( 'bad_phone', 'Please check the phone number.', array( 'status' => 400 ) );
	}
	$data['completed'] = empty( $in['completed'] ) ? 0 : 1;
	$data['dirty']     = 1;

	$row = null;
	if ( ! empty( $in['token'] ) && is_string( $in['token'] ) ) {
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . lfcb_table() . ' WHERE token = %s', hash( 'sha256', $in['token'] ) ) ); // phpcs:ignore
	}

	if ( ! $row ) {
		$ip    = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore
		$key   = 'lfcb_rl_' . md5( wp_salt() . $ip );
		$count = (int) get_transient( $key );
		if ( $count >= 15 ) {
			return new WP_Error( 'too_many', 'Too many requests. Please message us on WhatsApp.', array( 'status' => 429 ) );
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
	}

	// A requested time must still be one of the open ones.
	if ( ! empty( $in['call_at'] ) && is_string( $in['call_at'] ) && ( ! $row || $row->call_at !== $in['call_at'] ) ) {
		$ok = false;
		foreach ( lfcb_open_slots( $row ? (int) $row->id : 0 ) as $day ) {
			foreach ( $day['times'] as $t ) {
				$ok = $ok || $t['value'] === $in['call_at'];
			}
		}
		if ( ! $ok ) {
			return new WP_Error( 'slot_taken', 'That time has just been taken.', array( 'status' => 409 ) );
		}
		$data['call_at'] = $in['call_at'];
	}

	if ( $row ) {
		if ( $row->completed ) {
			$data['completed'] = 1;
		}
		$wpdb->update( lfcb_table(), $data, array( 'id' => $row->id ) );
		$id    = (int) $row->id;
		$token = $in['token'];
	} else {
		$token              = wp_generate_password( 40, false );
		$data['token']      = hash( 'sha256', $token );
		$data['created_at'] = ( new DateTimeImmutable( 'now', lfcb_tz() ) )->format( 'Y-m-d H:i:s' );
		if ( ! $wpdb->insert( lfcb_table(), $data ) ) {
			return new WP_Error( 'save_failed', 'Could not save.', array( 'status' => 500 ) );
		}
		$id = (int) $wpdb->insert_id;
	}

	// New leads and finished chats go to the sheet now. Answers in between are
	// picked up a few minutes later, so a visitor who leaves early still shows up.
	if ( ! $row || $data['completed'] ) {
		lfcb_sync( $id );
	}
	if ( ! $data['completed'] && ! wp_next_scheduled( 'lfcb_sync_one', array( $id ) ) ) {
		wp_schedule_single_event( time() + 300, 'lfcb_sync_one', array( $id ) );
	}

	return array( 'ok' => true, 'token' => $token, 'ref' => 'LF-' . $id );
}

add_action( 'lfcb_sync_one', 'lfcb_sync_if_dirty' );
add_action( 'lfcb_retry_sync', 'lfcb_retry_all' );

function lfcb_sync_if_dirty( $id ) {
	global $wpdb;
	if ( $wpdb->get_var( $wpdb->prepare( 'SELECT dirty FROM ' . lfcb_table() . ' WHERE id = %d', $id ) ) ) { // phpcs:ignore
		lfcb_sync( $id );
	}
}

function lfcb_retry_all() {
	global $wpdb;
	foreach ( $wpdb->get_col( 'SELECT id FROM ' . lfcb_table() . ' WHERE dirty = 1 ORDER BY id LIMIT 25' ) as $id ) { // phpcs:ignore
		if ( true !== lfcb_sync( (int) $id ) ) {
			break; // Sheet is unreachable: try again next hour.
		}
	}
}

/** Sends one lead to the Google Sheet. Returns true or an error message. */
function lfcb_sync( $id ) {
	global $wpdb;
	$s = lfcb_settings();
	if ( '' === $s['sheet_url'] ) {
		return 'Google Sheet is not connected yet.';
	}
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . lfcb_table() . ' WHERE id = %d', $id ) ); // phpcs:ignore
	if ( ! $row ) {
		return 'Lead not found.';
	}
	$result = lfcb_post_to_sheet( array(
		'id'         => 'LF-' . $row->id,
		'created_at' => str_replace( ' ', 'T', $row->created_at ) . '+05:30',
		'name'       => $row->name,
		'phone'      => $row->phone,
		'service'    => $row->service,
		'property'   => $row->property,
		'area'       => $row->area,
		'budget'     => $row->budget,
		'start_when' => $row->start_when,
		'priority'   => $row->priority,
		'questions'  => $row->questions,
		'page'       => $row->page,
		'completed'  => (bool) $row->completed,
		'call_at'    => $row->call_at ? str_replace( ' ', 'T', $row->call_at ) . ':00+05:30' : '',
	) );
	$ok = true === $result;
	$wpdb->update(
		lfcb_table(),
		array( 'dirty' => $ok ? 0 : 1, 'sync_error' => $ok ? '' : mb_substr( $result, 0, 250 ) ),
		array( 'id' => $id )
	);
	return $result;
}

function lfcb_post_to_sheet( $payload ) {
	$s                 = lfcb_settings();
	$payload['secret'] = $s['secret'];
	$res               = wp_remote_post( $s['sheet_url'], array(
		'timeout'     => 25,
		'redirection' => 0,
		'headers'     => array( 'Content-Type' => 'application/json' ),
		'body'        => wp_json_encode( $payload ),
	) );
	if ( is_wp_error( $res ) ) {
		return $res->get_error_message();
	}
	// Google answers with a redirect to the page that holds the script's reply.
	$next = wp_remote_retrieve_header( $res, 'location' );
	if ( $next && in_array( (int) wp_remote_retrieve_response_code( $res ), array( 302, 303 ), true ) ) {
		$res = wp_remote_get( $next, array( 'timeout' => 25 ) );
		if ( is_wp_error( $res ) ) {
			return $res->get_error_message();
		}
	}
	$body = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( is_array( $body ) && ! empty( $body['ok'] ) ) {
		return true;
	}
	if ( is_array( $body ) && ! empty( $body['error'] ) ) {
		return 'Google Sheet said: ' . sanitize_text_field( $body['error'] );
	}
	return 'Google did not accept the request. In the script\'s deployment, "Who has access" must be "Anyone".';
}
