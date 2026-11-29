<?php
/**
 * Unit tests for Atlas\Contact_Settings and Contact Us page suite.
 *
 * @package AtlasTheme
 */

class Test_Contact_Settings {

	public static function run(): array {
		global $atlas_test_options, $atlas_test_filters;
		$results = array();

		// Reset options.
		$atlas_test_options = array();

		// 1. Default toggle enabled state.
		$results[] = array(
			'name'   => 'Contact_Settings: features default to enabled when unset',
			'passed' => \Atlas\Contact_Settings::is_enabled( \Atlas\Contact_Settings::OPT_SHOW_MAP, true )
				&& \Atlas\Contact_Settings::is_enabled( \Atlas\Contact_Settings::OPT_SHOW_FORM, true )
				&& \Atlas\Contact_Settings::is_enabled( \Atlas\Contact_Settings::OPT_SHOW_CHAT, true ),
		);

		// 2. Disabling via option.
		$atlas_test_options[ \Atlas\Contact_Settings::OPT_SHOW_MAP ] = '0';
		$results[] = array(
			'name'   => 'Contact_Settings: feature can be disabled via option switch',
			'passed' => ! \Atlas\Contact_Settings::is_enabled( \Atlas\Contact_Settings::OPT_SHOW_MAP, true )
				&& '' === \Atlas\Contact_Settings::get_map_embed_url(),
		);

		// 3. Map embed URL with coordinates.
		$atlas_test_options[ \Atlas\Contact_Settings::OPT_SHOW_MAP ]   = '1';
		$atlas_test_options[ \Atlas\Contact_Settings::OPT_MAP_TYPE ]   = 'coords';
		$atlas_test_options[ \Atlas\Contact_Settings::OPT_MAP_COORDS ] = '28.6139, 77.2090';
		$map_url = \Atlas\Contact_Settings::get_map_embed_url();

		$results[] = array(
			'name'   => 'Contact_Settings: coordinates convert to valid Google Maps embed URL',
			'passed' => str_contains( $map_url, 'https://maps.google.com/maps?q=28.6139%2C77.2090' )
				&& str_contains( $map_url, 'output=embed' ),
		);

		// 4. Map embed URL with explicit URL.
		$atlas_test_options[ \Atlas\Contact_Settings::OPT_MAP_TYPE ] = 'url';
		$atlas_test_options[ \Atlas\Contact_Settings::OPT_MAP_URL ]  = 'https://maps.google.com/maps?q=MyOffice&output=embed';
		$results[] = array(
			'name'   => 'Contact_Settings: explicit map embed URL is sanitized and returned',
			'passed' => 'https://maps.google.com/maps?q=MyOffice&output=embed' === \Atlas\Contact_Settings::get_map_embed_url(),
		);

		// 5. Recipient email forwarding.
		$default_email = 'admin@example.com';
		$results[] = array(
			'name'   => 'Contact_Settings: recipient email falls back to admin_email when unset',
			'passed' => $default_email === \Atlas\Contact_Settings::filter_recipient_email( $default_email ),
		);

		$atlas_test_options[ \Atlas\Contact_Settings::OPT_RECIPIENT_EMAIL ] = 'inquiries@example.com';
		$results[] = array(
			'name'   => 'Contact_Settings: recipient email routes to forward address when set',
			'passed' => 'inquiries@example.com' === \Atlas\Contact_Settings::filter_recipient_email( $default_email ),
		);

		// 6. Direct chat channel links.
		$atlas_test_options[ \Atlas\Contact_Settings::OPT_SHOW_CHAT ] = '1';
		$atlas_test_options[ \Atlas\Contact_Settings::OPT_WHATSAPP ]  = '+91 98765 43210';
		$atlas_test_options[ \Atlas\Contact_Settings::OPT_TELEGRAM ]  = '@mybusiness';
		$atlas_test_options[ \Atlas\Contact_Settings::OPT_INSTAGRAM ] = 'mybrand';
		$atlas_test_options[ \Atlas\Contact_Settings::OPT_MESSENGER ] = 'mybrandpage';

		$channels = \Atlas\Contact_Settings::get_chat_channels();

		$results[] = array(
			'name'   => 'Contact_Settings: direct chat channels generate proper instant messaging links',
			'passed' => isset( $channels['whatsapp'], $channels['telegram'], $channels['instagram'], $channels['messenger'] )
				&& 'https://wa.me/919876543210' === $channels['whatsapp']['url']
				&& 'https://t.me/mybusiness' === $channels['telegram']['url']
				&& 'https://ig.me/m/mybrand' === $channels['instagram']['url']
				&& 'https://m.me/mybrandpage' === $channels['messenger']['url'],
		);

		// 7. Social share links.
		$shares = \Atlas\Contact_Settings::get_share_links( 'https://example.com/contact/', 'Contact Us' );
		$results[] = array(
			'name'   => 'Contact_Settings: 1-click share links are built for WhatsApp, X, LinkedIn, and Facebook',
			'passed' => isset( $shares['whatsapp'], $shares['x'], $shares['linkedin'], $shares['facebook'] )
				&& str_contains( $shares['whatsapp']['url'], 'api.whatsapp.com/send' )
				&& str_contains( $shares['x']['url'], 'twitter.com/intent/tweet' )
				&& str_contains( $shares['linkedin']['url'], 'linkedin.com/sharing' ),
		);

		// 8. Turnstile anti-bot verification fails closed when configured and token missing.
		$atlas_test_options[ \Atlas\Contact_Settings::OPT_TURNSTILE_SECRET ] = '0x4AAAAAAABBBBBB';
		$req = new WP_REST_Request();
		$results[] = array(
			'name'   => 'Contact_Settings: Turnstile verification fails closed when secret set but token missing',
			'passed' => false === \Atlas\Contact_Settings::verify_turnstile_challenge( true, $req ),
		);

		// 8a. No made-up location: an unconfigured map or contact card is hidden.
		$atlas_test_options = array();
		$info               = \Atlas\Contact_Settings::get_contact_info();
		$results[] = array(
			'name'   => 'Contact Map: with no URL or coordinates set, there is no map (no fallback to a sample location)',
			'passed' => '' === \Atlas\Contact_Settings::get_map_embed_url(),
		);
		$results[] = array(
			'name'   => 'Contact Info: no sample address, phone number or hours are shown when unset',
			'passed' => '' === $info['address'] && '' === $info['phone'] && '' === $info['hours'],
		);
		// 8a. Only HTTPS Google Maps URLs may become the iframe src.
		$allowed = array(
			'https://www.google.com/maps/embed?pb=!1m18!1m12',
			'https://maps.google.com/maps?q=Office&output=embed',
			'https://google.com/maps?q=Office&output=embed',
		);
		$rejected = array(
			'http://maps.google.com/maps?q=Office&output=embed',
			'https://evil.example/maps?q=1',
			'https://maps.google.com.evil.example/maps',
			'https://www.google.com/search?q=1',
			'https://user:pass@www.google.com/maps/embed?pb=1',
			'https://www.google.com:8443/maps/embed?pb=1',
			'javascript:alert(1)//https://www.google.com/maps',
			'//www.google.com/maps/embed?pb=1',
		);
		$ok = true;
		foreach ( $allowed as $url ) {
			$ok = $ok && \Atlas\Contact_Settings::is_allowed_map_url( $url ) && '' !== \Atlas\Contact_Settings::sanitize_map_url( $url );
		}
		foreach ( $rejected as $url ) {
			$ok = $ok && ! \Atlas\Contact_Settings::is_allowed_map_url( $url ) && '' === \Atlas\Contact_Settings::sanitize_map_url( $url );
		}
		$results[] = array(
			'name'   => 'Contact Map: only HTTPS Google Maps URLs are accepted (other hosts, look-alike hosts, http, credentials, ports and javascript: are rejected)',
			'passed' => $ok,
		);
		$atlas_test_options[ \Atlas\Contact_Settings::OPT_MAP_TYPE ] = 'url';
		$atlas_test_options[ \Atlas\Contact_Settings::OPT_MAP_URL ]  = 'https://evil.example/maps?q=1';
		$results[] = array(
			'name'   => 'Contact Map: a non-Google URL already stored in the option is not embedded',
			'passed' => '' === \Atlas\Contact_Settings::get_map_embed_url(),
		);
		add_filter( \Atlas\Contact_Settings::FILTER_MAP_HOSTS, static fn( $hosts ) => array_merge( $hosts, array( 'www.openstreetmap.org' ) ) );
		$results[] = array(
			'name'   => 'Contact Map: atlas_contact_map_hosts can allow another map host',
			'passed' => \Atlas\Contact_Settings::is_allowed_map_url( 'https://www.openstreetmap.org/export/embed.html?bbox=1' ),
		);
		unset( $atlas_test_filters[ \Atlas\Contact_Settings::FILTER_MAP_HOSTS ] );
		$mgr_map = new WP_Customize_Manager();
		\Atlas\Contact_Settings::register_customizer( $mgr_map );
		$map_setting = $mgr_map->settings[ \Atlas\Contact_Settings::OPT_MAP_URL ] ?? null;
		$results[] = array(
			'name'   => 'Contact Map: the Customizer saves the map URL through sanitize_map_url (a rejected URL is stored as empty)',
			'passed' => is_array( $map_setting ) && array( \Atlas\Contact_Settings::class, 'sanitize_map_url' ) === ( $map_setting['sanitize_callback'] ?? null ),
		);
		// 8b. Click-to-load map: nothing is requested from Google before a click.
		$embed   = 'https://maps.google.com/maps?q=28.6139%2C77.2090&z=15&output=embed';
		$map     = \Atlas\Contact_Settings::render_map( $embed );
		preg_match( '/data-wp-context="([^"]*)"/', $map, $ctx );
		$context = isset( $ctx[1] ) ? json_decode( html_entity_decode( $ctx[1], ENT_QUOTES ), true ) : null;
		$results[] = array(
			'name'   => 'Contact Map: the server renders no iframe (no request to Google, no cookies) until the visitor clicks',
			'passed' => '' !== $map && ! str_contains( $map, '<iframe' ),
		);
		$results[] = array(
			'name'   => 'Contact Map: the embed URL waits in the atlas/map context, with loaded=false',
			'passed' => str_contains( $map, 'data-wp-interactive="atlas/map"' ) && is_array( $context )
				&& false === $context['loaded'] && $embed === $context['src'] && '' !== $context['title'],
		);
		$results[] = array(
			'name'   => 'Contact Map: the privacy notice explains Google gets the IP address, and describes the button',
			'passed' => str_contains( $map, 'IP address' ) && 1 === preg_match( '/<p class="atlas-map__notice" id="([^"]+)">.*aria-describedby="\1"/s', $map ),
		);
		$results[] = array(
			'name'   => 'Contact Map: the JS-only "Show map" button ships hidden; a no-JS "Open in Google Maps" link opens a new tab',
			'passed' => 1 === preg_match( '/<button type="button"[^>]*atlas-map__show[^>]*\shidden[\s>]/', $map )
				&& 1 === preg_match( '#href="https://www\.google\.com/maps/search/\?api=1&(?:\#038|amp);query=28\.6139%2C77\.2090"#', $map )
				&& str_contains( $map, 'target="_blank" rel="noopener noreferrer"' ),
		);
		$results[] = array(
			'name'   => 'Contact Map: no embed URL renders nothing; a /maps/embed?pb= URL is linked as is',
			'passed' => '' === \Atlas\Contact_Settings::render_map( '' )
				&& 'https://www.google.com/maps/embed?pb=abc' === \Atlas\Contact_Settings::get_map_link_url( 'https://www.google.com/maps/embed?pb=abc' ),
		);
		$hostile  = \Atlas\Contact_Settings::render_map( 'https://maps.google.com/maps?q=x"><script>alert(1)</script>&output=embed' );
		$results[] = array(
			'name'   => 'Contact Map: a hostile embed URL cannot break out of the context attribute',
			'passed' => ! str_contains( $hostile, '<script>' ) && 1 === substr_count( $hostile, 'data-wp-context="' ),
		);
		$pattern   = (string) file_get_contents( ATLAS_THEME_DIR . '/patterns/contact-page.php' );
		$results[] = array(
			'name'   => 'Contact Map: the contact-page pattern has no hard-coded iframe and uses render_map()',
			'passed' => ! str_contains( $pattern, '<iframe' ) && str_contains( $pattern, 'Contact_Settings::render_map( $atlas_map_url )' ),
		);
		// 9. Pattern and template files exist.
		$pattern_file  = ATLAS_THEME_DIR . '/patterns/contact-page.php';
		$template_file = ATLAS_THEME_DIR . '/templates/page-contact.html';

		$results[] = array(
			'name'   => 'Contact Page: pattern file contact-page.php exists',
			'passed' => file_exists( $pattern_file ),
		);

		$results[] = array(
			'name'   => 'Contact Page: template file page-contact.html exists',
			'passed' => file_exists( $template_file ),
		);

		// 11. Customizer registers switch controls.
		$mgr = new WP_Customize_Manager();
		\Atlas\Contact_Settings::register_customizer( $mgr );

		$map_ctrl = $mgr->controls[ \Atlas\Contact_Settings::OPT_SHOW_MAP ] ?? null;
		$results[] = array(
			'name'   => 'Contact_Settings: Customizer registers toggle switch controls',
			'passed' => $map_ctrl instanceof \Atlas\Customize_Switch_Control
				&& 'atlas_switch' === $map_ctrl->type,
		);

		// 12. Switch control renders accessible switch markup.
		ob_start();
		$map_ctrl->render_content();
		$rendered_switch = ob_get_clean();

		$results[] = array(
			'name'   => 'Contact_Settings: Customize_Switch_Control renders slider track and status',
			'passed' => str_contains( $rendered_switch, 'atlas-switch' )
				&& str_contains( $rendered_switch, 'atlas-switch-track' )
				&& str_contains( $rendered_switch, 'atlas-switch-status' ),
		);

		// Reset options.
		$atlas_test_options = array();

		return $results;
	}
}
