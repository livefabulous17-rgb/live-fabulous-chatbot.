<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'admin_menu', 'lfcb_menu' );

function lfcb_menu() {
	add_menu_page( 'Chatbot Leads', 'LF Chatbot', 'manage_options', 'lfcb-leads', 'lfcb_page_leads', 'dashicons-format-chat', 26 );
	add_submenu_page( 'lfcb-leads', 'Chatbot Leads', 'Leads', 'manage_options', 'lfcb-leads', 'lfcb_page_leads' );
	add_submenu_page( 'lfcb-leads', 'Chatbot Settings', 'Settings', 'manage_options', 'lfcb-settings', 'lfcb_page_settings' );
}

add_filter( 'plugin_action_links_' . plugin_basename( LFCB_FILE ), function ( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=lfcb-settings' ) ) . '">Settings</a>' );
	return $links;
} );

function lfcb_back( $page, $msg, $ok = true ) {
	set_transient( 'lfcb_notice_' . get_current_user_id(), array( $ok, $msg ), 60 );
	wp_safe_redirect( admin_url( 'admin.php?page=' . $page ) );
	exit;
}

function lfcb_notice() {
	$key = 'lfcb_notice_' . get_current_user_id();
	$n   = get_transient( $key );
	if ( $n ) {
		delete_transient( $key );
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $n[0] ? 'success' : 'error', esc_html( $n[1] ) );
	}
}

function lfcb_guard( $action ) {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( $action );
}

/* ---------- Actions ---------- */

add_action( 'admin_post_lfcb_save', function () {
	lfcb_guard( 'lfcb_save' );
	$in  = wp_unslash( $_POST ); // phpcs:ignore
	$s   = lfcb_settings();
	$url = esc_url_raw( trim( $in['sheet_url'] ) );
	if ( $url && ! preg_match( '#^https://script\.google\.com/.+/exec$#', $url ) && ! apply_filters( 'lfcb_allow_any_sheet_url', false ) ) {
		lfcb_back( 'lfcb-settings', 'Nothing was saved: the web app URL should start with https://script.google.com/ and end with /exec.', false );
	}
	$repo = lfcb_clean_repo( $in['repo'] );
	if ( '' === $repo && '' !== trim( $in['repo'] ) ) {
		lfcb_back( 'lfcb-settings', 'Nothing was saved: the GitHub repository should look like yourname/live-fabulous-chatbot.', false );
	}
	if ( $repo !== $s['repo'] ) {
		delete_option( 'lfcb_installed_commit' );
		delete_site_transient( 'update_plugins' );
	}
	$s['repo'] = $repo;
	$times     = lfcb_slot_times( $in['slots'] );
	$wa    = preg_replace( '/\D/', '', $in['whatsapp'] );
	if ( strlen( $wa ) === 10 ) {
		$wa = '91' . $wa;
	}
	$s['enabled']   = empty( $in['enabled'] ) ? 0 : 1;
	$s['whatsapp']  = $wa;
	$s['email']     = sanitize_email( $in['email'] );
	$s['greeting']  = sanitize_textarea_field( $in['greeting'] );
	$s['side']      = 'left' === $in['side'] ? 'left' : 'right';
	$s['sheet_url'] = $url;
	$s['slots']     = implode( ', ', $times );
	$s['days_off']  = isset( $in['days_off'] ) ? array_values( array_intersect( range( 0, 6 ), array_map( 'intval', (array) $in['days_off'] ) ) ) : array();
	$s['faqs']      = sanitize_textarea_field( $in['faqs'] );
	update_option( 'lfcb_settings', $s, false );
	lfcb_back( 'lfcb-settings', 'Saved. If your site uses a cache plugin, clear the cache to see changes.' );
} );

add_action( 'admin_post_lfcb_test', function () {
	lfcb_guard( 'lfcb_test' );
	$s = lfcb_settings();
	$r = $s['sheet_url'] ? lfcb_post_to_sheet( array( 'test' => true ) ) : 'Paste and save the web app URL first.';
	lfcb_back( 'lfcb-settings', true === $r ? 'Connected. Your Sales Master now has a "Website Leads" tab.' : $r, true === $r );
} );

add_action( 'admin_post_lfcb_resend', function () {
	$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore
	lfcb_guard( 'lfcb_resend_' . $id );
	$r = lfcb_sync( $id );
	lfcb_back( 'lfcb-leads', true === $r ? 'Lead sent to the Google Sheet.' : $r, true === $r );
} );

add_action( 'admin_post_lfcb_delete', function () {
	$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore
	lfcb_guard( 'lfcb_delete_' . $id );
	global $wpdb;
	$wpdb->delete( lfcb_table(), array( 'id' => $id ) );
	lfcb_back( 'lfcb-leads', 'Lead deleted from this website. It is still in the Google Sheet if it was sent there.' );
} );

add_action( 'admin_post_lfcb_csv', function () {
	lfcb_guard( 'lfcb_csv' );
	global $wpdb;
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=website-leads-' . gmdate( 'Y-m-d' ) . '.csv' );
	$out  = fopen( 'php://output', 'w' );
	$cols = array( 'id', 'created_at', 'name', 'phone', 'service', 'property', 'area', 'budget', 'start_when', 'priority', 'call_at', 'questions', 'completed', 'page' );
	fwrite( $out, "\xEF\xBB\xBF" );
	fputcsv( $out, $cols, ',', '"', '\\' );
	foreach ( $wpdb->get_results( 'SELECT * FROM ' . lfcb_table() . ' ORDER BY id DESC', ARRAY_A ) as $r ) { // phpcs:ignore
		$line = array();
		foreach ( $cols as $c ) {
			$line[] = preg_match( '/^[=+\-@\t]/', (string) $r[ $c ] ) ? "'" . $r[ $c ] : $r[ $c ];
		}
		fputcsv( $out, $line, ',', '"', '\\' );
	}
	exit;
} );

/* ---------- Leads page ---------- */

function lfcb_page_leads() {
	global $wpdb;
	$per   = 50;
	$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore
	$total = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . lfcb_table() ); // phpcs:ignore
	$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . lfcb_table() . ' ORDER BY id DESC LIMIT %d OFFSET %d', $per, ( $paged - 1 ) * $per ) ); // phpcs:ignore
	$s     = lfcb_settings();
	echo '<div class="wrap"><h1 class="wp-heading-inline">Chatbot Leads</h1> ';
	if ( $total ) {
		echo '<a class="page-title-action" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=lfcb_csv' ), 'lfcb_csv' ) ) . '">Download CSV</a>';
	}
	echo '<hr class="wp-header-end">';
	lfcb_notice();
	if ( ! $s['sheet_url'] ) {
		echo '<div class="notice notice-warning"><p>Leads are being saved here only. <a href="' . esc_url( admin_url( 'admin.php?page=lfcb-settings' ) ) . '">Connect your Google Sheet</a> to see them in Sales Master too.</p></div>';
	}
	if ( ! $rows ) {
		echo '<p>No leads yet. The first one will appear here as soon as a visitor shares a phone number in the chat.</p></div>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th>Received</th><th>Contact</th><th>Requirement</th><th>Budget and start</th><th>Call requested</th><th>Asked about</th><th>Google Sheet</th><th></th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$intl = '+' === substr( $r->phone, 0, 1 ) ? substr( $r->phone, 1 ) : '91' . $r->phone;
		$call = $r->call_at ? ( new DateTimeImmutable( $r->call_at, lfcb_tz() ) )->format( 'D, j M, g:i A' ) : '–';
		$sent = ! $s['sheet_url'] ? 'Not connected' : ( $r->dirty ? ( $r->sync_error ? 'Failed: ' . $r->sync_error : 'Waiting' ) : 'Sent' );
		$act  = admin_url( 'admin-post.php?id=' . $r->id . '&action=' );
		echo '<tr><td>' . esc_html( ( new DateTimeImmutable( $r->created_at, lfcb_tz() ) )->format( 'j M, g:i A' ) ) . '<br>LF-' . (int) $r->id . ( $r->completed ? '' : '<br><em>Left before finishing</em>' ) . '</td>';
		echo '<td><strong>' . esc_html( $r->name ) . '</strong><br><a href="tel:+' . esc_attr( $intl ) . '">' . esc_html( $r->phone ) . '</a><br><a target="_blank" rel="noopener" href="https://wa.me/' . esc_attr( $intl ) . '">WhatsApp</a></td>';
		echo '<td>' . implode( '<br>', array_map( 'esc_html', array_filter( array( $r->service, $r->property, $r->area, $r->priority ) ) ) ) . '</td>'; // phpcs:ignore
		echo '<td>' . implode( '<br>', array_map( 'esc_html', array_filter( array( $r->budget, $r->start_when ) ) ) ) . '</td>'; // phpcs:ignore
		echo '<td>' . esc_html( $call ) . '</td><td>' . esc_html( $r->questions ) . '</td><td>' . esc_html( $sent ) . '</td><td>';
		if ( $s['sheet_url'] && $r->dirty ) {
			echo '<a href="' . esc_url( wp_nonce_url( $act . 'lfcb_resend', 'lfcb_resend_' . $r->id ) ) . '">Send again</a><br>';
		}
		echo '<a style="color:#b32d2e" onclick="return confirm(\'Delete this lead from the website?\')" href="' . esc_url( wp_nonce_url( $act . 'lfcb_delete', 'lfcb_delete_' . $r->id ) ) . '">Delete</a></td></tr>';
	}
	echo '</tbody></table>';
	$links = paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $paged, 'total' => (int) ceil( $total / $per ) ) );
	if ( $links ) {
		echo '<p>' . $links . '</p>'; // phpcs:ignore
	}
	echo '</div>';
}

/* ---------- Settings page ---------- */

function lfcb_page_settings() {
	$s      = lfcb_settings();
	$script = str_replace( '%%SECRET%%', $s['secret'], file_get_contents( plugin_dir_path( LFCB_FILE ) . 'assets/google-sheet-script.txt' ) ); // phpcs:ignore
	$days   = array( 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 0 => 'Sunday' );
	?>
	<div class="wrap">
		<h1>Chatbot Settings</h1>
		<?php lfcb_notice(); ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="lfcb_save">
			<?php wp_nonce_field( 'lfcb_save' ); ?>
			<table class="form-table" role="presentation">
				<tr><th>Chatbot</th><td><label><input type="checkbox" name="enabled" value="1" <?php checked( $s['enabled'] ); ?>> Show on the website</label></td></tr>
				<tr><th><label for="lf-side">Position</label></th><td><select id="lf-side" name="side"><option value="right" <?php selected( $s['side'], 'right' ); ?>>Bottom right</option><option value="left" <?php selected( $s['side'], 'left' ); ?>>Bottom left</option></select></td></tr>
				<tr><th><label for="lf-wa">WhatsApp number</label></th><td><input id="lf-wa" name="whatsapp" class="regular-text" value="<?php echo esc_attr( $s['whatsapp'] ); ?>"><p class="description">With country code, for example 919999974242. Visitors send their details to this number.</p></td></tr>
				<tr><th><label for="lf-em">Email for vendors and job seekers</label></th><td><input id="lf-em" type="email" name="email" class="regular-text" value="<?php echo esc_attr( $s['email'] ); ?>"><p class="description">The chatbot sends them here and keeps them out of your leads.</p></td></tr>
				<tr><th><label for="lf-gr">Welcome message</label></th><td><textarea id="lf-gr" name="greeting" rows="3" class="large-text"><?php echo esc_textarea( $s['greeting'] ); ?></textarea></td></tr>
				<tr><th><label for="lf-sl">Call times</label></th><td><input id="lf-sl" name="slots" class="regular-text" value="<?php echo esc_attr( $s['slots'] ); ?>"><p class="description">24-hour times, separated by commas. Once a visitor picks a time, others cannot pick it. Leave empty to stop booking.</p></td></tr>
				<tr><th>No calls on</th><td>
					<?php foreach ( $days as $n => $label ) : ?>
						<label style="margin-right:12px"><input type="checkbox" name="days_off[]" value="<?php echo (int) $n; ?>" <?php checked( in_array( $n, array_map( 'intval', (array) $s['days_off'] ), true ) ); ?>> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
				</td></tr>
				<tr><th><label for="lf-fq">Questions and answers</label></th><td><textarea id="lf-fq" name="faqs" rows="22" class="large-text code"><?php echo esc_textarea( $s['faqs'] ); ?></textarea><p class="description"><strong>Q:</strong> is the question shown as a button, <strong>K:</strong> is the list of words that trigger it when a visitor types, <strong>A:</strong> is the answer. The chatbot only says what is written here.</p></td></tr>
				<tr><th><label for="lf-url">Google Sheet web app URL</label></th><td><input id="lf-url" name="sheet_url" class="large-text" placeholder="https://script.google.com/macros/s/…/exec" value="<?php echo esc_attr( $s['sheet_url'] ); ?>"><p class="description">You get this from the steps below.</p></td></tr>
				<tr><th><label for="lf-rp">GitHub repository</label></th><td><input id="lf-rp" name="repo" class="regular-text" placeholder="yourname/live-fabulous-chatbot" value="<?php echo esc_attr( $s['repo'] ); ?>"><p class="description">Changes you save there appear here as a plugin update. Anyone who can edit that repository can change code on this website, so keep the GitHub account secure.</p></td></tr>
			</table>
			<?php submit_button( 'Save settings' ); ?>
		</form>

		<?php if ( $s['repo'] ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="lfcb_check">
			<?php wp_nonce_field( 'lfcb_check' ); ?>
			<?php submit_button( 'Check for code changes', 'secondary' ); ?>
		</form>
		<?php endif; ?>

		<h2>Connect Sales Master</h2>
		<ol style="max-width:760px">
			<li>Open Sales Master in Google Sheets, then choose <strong>Extensions → Apps Script</strong>.</li>
			<li>If there is already code there, add a new file with <strong>+ → Script</strong>. Otherwise delete the empty sample function.</li>
			<li>Copy the script below, paste it in, and save.</li>
			<li>Choose <strong>Deploy → New deployment</strong>, and pick <strong>Web app</strong> as the type. Set <strong>Execute as: Me</strong> and <strong>Who has access: Anyone</strong>, then deploy and allow access.</li>
			<li>Copy the web app URL, paste it in the box above, and save.</li>
			<li>Click <strong>Test connection</strong>.</li>
		</ol>
		<p><button type="button" class="button" id="lf-copy">Copy script</button></p>
		<textarea id="lf-script" readonly rows="10" class="large-text code"><?php echo esc_textarea( $script ); ?></textarea>
		<p class="description">This script contains a private key for your sheet. Please do not share it.</p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="lfcb_test">
			<?php wp_nonce_field( 'lfcb_test' ); ?>
			<?php submit_button( 'Test connection', 'secondary' ); ?>
		</form>
	</div>
	<script>
	document.getElementById('lf-copy').addEventListener('click', function () {
		var t = document.getElementById('lf-script'), b = this;
		t.select();
		var done = function () { b.textContent = 'Copied'; };
		if (navigator.clipboard) { navigator.clipboard.writeText(t.value).then(done, function () { document.execCommand('copy'); done(); }); }
		else { document.execCommand('copy'); done(); }
	});
	</script>
	<?php
}
