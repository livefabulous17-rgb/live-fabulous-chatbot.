<?php
/**
 * Updates from your own GitHub repository.
 * Every change saved to the repository's main branch shows up in WordPress as a plugin update.
 * There is no need to change the version number by hand.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Accepts "owner/name" or a full GitHub link. Returns "owner/name", or '' when it is neither. */
function lfcb_clean_repo( $raw ) {
	$raw = preg_replace( '#^(https?://)?(www\.)?github\.com/#i', '', trim( (string) $raw ) );
	$raw = preg_replace( '#(\.git)?/*$#', '', $raw );
	return preg_match( '#^[A-Za-z0-9][A-Za-z0-9-]*/[A-Za-z0-9._-]+$#', $raw ) ? $raw : '';
}

/** Latest saved change: array( sha, time ), or an error message. */
function lfcb_latest_commit( $fresh = false ) {
	$repo = lfcb_settings()['repo'];
	if ( '' === $repo ) {
		return 'No GitHub repository has been set.';
	}
	$key    = 'lfcb_commit_' . md5( $repo );
	$cached = $fresh ? false : get_transient( $key );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$found = null;
	$res   = wp_remote_get( "https://api.github.com/repos/$repo/commits/main", array( 'timeout' => 12, 'headers' => array( 'Accept' => 'application/vnd.github+json' ) ) );
	if ( 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
		$j     = json_decode( wp_remote_retrieve_body( $res ), true );
		$found = isset( $j['sha'], $j['commit']['committer']['date'] ) ? array( $j['sha'], strtotime( $j['commit']['committer']['date'] ) ) : null;
	} else {
		// GitHub limits API calls per server, which matters on shared hosting. The public feed has the same facts.
		$res  = wp_remote_get( "https://github.com/$repo/commits/main.atom", array( 'timeout' => 12 ) );
		$body = wp_remote_retrieve_body( $res );
		if ( 200 === (int) wp_remote_retrieve_response_code( $res ) && preg_match( '#<entry>.*?Commit/([0-9a-f]{40}).*?<updated>([^<]+)</updated>#s', $body, $m ) ) {
			$found = array( $m[1], strtotime( $m[2] ) );
		}
	}
	if ( ! $found || ! preg_match( '/^[0-9a-f]{40}$/', $found[0] ) ) {
		return 'Could not read the repository. Check the name, that it is Public, and that its branch is called "main".';
	}
	set_transient( $key, $found, 10 * MINUTE_IN_SECONDS );
	return $found;
}

function lfcb_has_update( $commit ) {
	return is_array( $commit ) && get_option( 'lfcb_installed_commit', '' ) !== $commit[0];
}

// WordPress asks this filter because of the "Update URI" line in the main plugin file.
add_filter( 'update_plugins_github.com', function ( $update, $data, $file ) {
	if ( plugin_basename( LFCB_FILE ) !== $file || '' === lfcb_settings()['repo'] ) {
		return $update;
	}
	$commit = lfcb_latest_commit();
	if ( ! is_array( $commit ) ) {
		return $update;
	}
	$repo = lfcb_settings()['repo'];
	return array(
		'slug'    => 'live-fabulous-chatbot',
		'version' => lfcb_has_update( $commit ) ? $data['Version'] . '.' . gmdate( 'YmdHis', $commit[1] ) : $data['Version'],
		'url'     => "https://github.com/$repo/commits/main",
		'package' => "https://github.com/$repo/archive/{$commit[0]}.zip",
	);
}, 10, 3 );

// Checks the downloaded code before it replaces the working copy.
add_filter( 'upgrader_source_selection', function ( $source, $remote, $upgrader, $extra = array() ) {
	if ( is_wp_error( $source ) || empty( $extra['plugin'] ) || plugin_basename( LFCB_FILE ) !== $extra['plugin'] ) {
		return $source;
	}
	global $wp_filesystem;
	$sha  = preg_match( '/-([0-9a-f]{40})$/', untrailingslashit( $source ), $m ) ? $m[1] : '';
	$main = basename( LFCB_FILE );
	$root = trailingslashit( $source );
	if ( ! $wp_filesystem->exists( $root . $main ) && $wp_filesystem->exists( $root . 'live-fabulous-chatbot/' . $main ) ) {
		$root .= 'live-fabulous-chatbot/';
	}
	foreach ( array( $main, 'includes/settings.php', 'includes/leads.php', 'includes/admin.php', 'includes/updater.php', 'assets/chat.js', 'assets/chat.css', 'assets/google-sheet-script.txt' ) as $need ) {
		if ( ! $wp_filesystem->exists( $root . $need ) ) {
			return new WP_Error( 'lfcb_missing', "Update stopped. The file $need is missing from GitHub. Your chatbot has not been changed." );
		}
	}
	foreach ( array_merge( array( $main ), array_map( function ( $f ) { return 'includes/' . $f; }, array_keys( (array) $wp_filesystem->dirlist( $root . 'includes' ) ) ) ) as $f ) {
		if ( '.php' !== substr( $f, -4 ) || ! function_exists( 'token_get_all' ) ) {
			continue;
		}
		try {
			token_get_all( $wp_filesystem->get_contents( $root . $f ), TOKEN_PARSE );
		} catch ( ParseError $e ) {
			return new WP_Error( 'lfcb_syntax', sprintf( 'Update stopped. There is a mistake in %s on line %d: %s. Your chatbot has not been changed.', $f, $e->getLine(), $e->getMessage() ) );
		}
	}
	// WordPress needs the folder to keep its name.
	$target = trailingslashit( $remote ) . dirname( plugin_basename( LFCB_FILE ) );
	if ( untrailingslashit( $root ) !== $target && ! $wp_filesystem->move( untrailingslashit( $root ), $target ) ) {
		return new WP_Error( 'lfcb_move', 'Update stopped. WordPress could not prepare the new files.' );
	}
	set_transient( 'lfcb_installing', $sha, HOUR_IN_SECONDS );
	return trailingslashit( $target );
}, 10, 4 );

add_filter( 'upgrader_post_install', function ( $ok, $extra ) {
	if ( true === $ok && isset( $extra['plugin'] ) && plugin_basename( LFCB_FILE ) === $extra['plugin'] ) {
		$sha = get_transient( 'lfcb_installing' );
		if ( $sha ) {
			update_option( 'lfcb_installed_commit', $sha, false );
			delete_transient( 'lfcb_installing' );
		}
	}
	return $ok;
}, 10, 2 );

add_action( 'admin_post_lfcb_check', function () {
	lfcb_guard( 'lfcb_check' );
	$c = lfcb_latest_commit( true );
	if ( ! is_array( $c ) ) {
		lfcb_back( 'lfcb-settings', $c, false );
	}
	delete_site_transient( 'update_plugins' );
	lfcb_back( 'lfcb-settings', lfcb_has_update( $c ) ? 'New code found. Open Plugins and click "update now" under Live Fabulous Chatbot.' : 'You already have the latest code.' );
} );
