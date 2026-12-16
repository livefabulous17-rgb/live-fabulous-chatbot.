<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function lfcb_default_faqs() {
	return <<<'TXT'
Q: What services do you offer?
K: service, services, offer, provide, do you do, kitchen, wardrobe, furniture, wallpaper, styling, modular
A: We handle interior design consultation, complete turnkey interiors, modular kitchens and storage, bespoke furniture, home renovation, and styling with wallpapers and decor. We design homes as well as offices and shops.

Q: How much will it cost?
K: cost, price, pricing, rate, charge, charges, fee, fees, expensive, budget, quotation, quote, estimate, kitna, per sq ft, sqft
A: It depends on the size of your home, the scope of work and the materials you choose, so I won't guess a number here. Share your budget range and we will tell you honestly what is possible within it. You get a detailed costing once the design concept is approved.

Q: How long does it take?
K: long, time, timeline, duration, months, weeks, days, complete, finish, handover, kab
A: Design takes about 10 days. Once the detailed plan is final, execution usually takes 2 to 4 months for a home and 1.5 to 3 months for a commercial space. Changes midway can add time, so we finalise details before work starts.

Q: How does the process work?
K: process, steps, stages, how do you work, how it works, procedure, start, begin
A: 1. We meet, understand your needs and visit your site.
2. We take measurements and note your detailed requirements.
3. You see the design and full presentation.
4. You approve the concept and receive the detailed costing.
5. We execute, style and hand over your home.

Q: Which areas do you serve?
K: area, areas, location, locations, city, gurgaon, gurugram, delhi, noida, dwarka, faridabad, ncr, serve
A: We work across Gurgaon, Dwarka Expressway and Delhi NCR.

Q: I don't have possession yet. Is it too early?
K: possession, early, builder, handover pending, under construction, not ready
A: Not at all. This is the best time to plan. You get clarity on design and budget, and work can begin soon after handover.

Q: Do you renovate existing homes?
K: renovate, renovation, old house, old home, existing, makeover, repair
A: Yes. We rework layouts, storage, lighting, finishes and furniture in homes people already live in.

Q: Where is your studio?
K: studio, office, address, visit, map, where are you, located, come
A: Live Fabulous Studio, Tower 4/2009, 20th Floor, DLF Corporate Greens, Sector 74A, SPR Road, Gurugram. Please book a time before you visit.

Q: Can I see your work?
K: portfolio, work, projects, photos, pictures, instagram, reels, see, show, samples
A: Yes, please do. Projects: https://livefabulous.in/our-work/
Before and after: https://livefabulous.in/before-after-projects/
Instagram: https://www.instagram.com/livefabulous17/

Q: Who are the people behind Live Fabulous?
K: who, about, experience, founder, richa, designer, team, years
A: Live Fabulous is led by Richa Mongia, an award-winning interior designer. We bring 18+ years of experience and 150+ completed projects.
TXT;
}

function lfcb_defaults() {
	return array(
		'enabled'   => 1,
		'whatsapp'  => '919999974242',
		'email'     => 'sales@livefabulous.in',
		'greeting'  => "Hello! Welcome to Live Fabulous.\nI can answer your questions, or help you take the first step towards your happy home.",
		'side'      => 'right',
		'sheet_url' => '',
		'secret'    => '',
		'repo'      => '',
		'slots'     => '11:00, 12:30, 16:00, 17:30',
		'days_off'  => array( 0 ),
		'faqs'      => lfcb_default_faqs(),
	);
}

function lfcb_settings() {
	$saved = get_option( 'lfcb_settings', array() );
	$s     = array_merge( lfcb_defaults(), is_array( $saved ) ? $saved : array() );
	if ( '' === $s['secret'] ) {
		$s['secret'] = wp_generate_password( 32, false );
		update_option( 'lfcb_settings', $s, false );
	}
	return $s;
}

/** Turns the "Q: / K: / A:" text into a list. */
function lfcb_parse_faqs( $text ) {
	$out = array();
	$cur = null;
	$in  = '';
	foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
		if ( preg_match( '/^\s*Q:\s*(.+)$/i', $line, $m ) ) {
			if ( $cur && $cur['a'] ) {
				$out[] = $cur;
			}
			$cur = array( 'q' => trim( $m[1] ), 'k' => array(), 'a' => '' );
			$in  = 'q';
		} elseif ( $cur && preg_match( '/^\s*K:\s*(.*)$/i', $line, $m ) ) {
			$cur['k'] = array_values( array_filter( array_map( 'trim', explode( ',', strtolower( $m[1] ) ) ) ) );
			$in       = 'k';
		} elseif ( $cur && preg_match( '/^\s*A:\s*(.*)$/i', $line, $m ) ) {
			$cur['a'] = trim( $m[1] );
			$in       = 'a';
		} elseif ( $cur && 'a' === $in ) {
			$cur['a'] .= "\n" . trim( $line );
		}
	}
	if ( $cur && $cur['a'] ) {
		$out[] = $cur;
	}
	foreach ( $out as &$f ) {
		$f['a'] = trim( $f['a'] );
	}
	return $out;
}

/** Valid 24-hour call times from the settings text, sorted. */
function lfcb_slot_times( $text ) {
	$times = array();
	foreach ( preg_split( '/[,\s]+/', (string) $text ) as $t ) {
		if ( preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', $t, $m ) ) {
			$times[] = sprintf( '%02d:%02d', $m[1], $m[2] );
		}
	}
	$times = array_values( array_unique( $times ) );
	sort( $times );
	return $times;
}
