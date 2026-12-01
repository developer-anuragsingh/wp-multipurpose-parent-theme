<?php
/**
 * Templates, parts, patterns and the Markdown/maintenance renderers, through
 * real core parsing and block-template resolution.
 *
 * @package AtlasTheme
 */

class Test_Templates_And_Patterns extends WP_UnitTestCase {

	public function test_every_template_and_part_resolves_as_a_block_template(): void {
		foreach ( glob( ATLAS_THEME_DIR . '/templates/*.html' ) as $file ) {
			$slug     = basename( $file, '.html' );
			$template = get_block_template( 'atlas-theme//' . $slug, 'wp_template' );
			$this->assertNotNull( $template, "Template {$slug} does not resolve." );
			$this->assertNotEmpty( parse_blocks( $template->content ), "Template {$slug} has no blocks." );
		}

		foreach ( array( 'header', 'footer', 'footer-landing', 'notifications' ) as $slug ) {
			$this->assertNotNull( get_block_template( 'atlas-theme//' . $slug, 'wp_template_part' ), "Part {$slug} does not resolve." );
		}
	}

	public function test_the_theme_patterns_are_registered_and_render(): void {
		$registry = WP_Block_Patterns_Registry::get_instance();

		foreach ( array( 'atlas/contact-form', 'atlas/quotes-masonry', 'atlas/impact-metrics' ) as $name ) {
			$this->assertTrue( $registry->is_registered( $name ), "Pattern {$name} is not registered." );
			$html = do_blocks( $registry->get_registered( $name )['content'] );
			$this->assertNotSame( '', trim( $html ), "Pattern {$name} renders empty." );
		}
	}

	/**
	 * Render the contact-page pattern file directly (the block pattern registry
	 * caches pattern content for the whole request, so option changes made in a
	 * test would not show through do_blocks()).
	 */
	private function render_contact_page(): string {
		ob_start();
		include get_template_directory() . '/patterns/contact-page.php';
		return (string) ob_get_clean();
	}
	public function test_the_contact_page_map_is_click_to_load(): void {
		update_option( \Atlas\Contact_Settings::OPT_MAP_TYPE, 'coords' );
		update_option( \Atlas\Contact_Settings::OPT_MAP_COORDS, '19.0760,72.8777' );
		$html = $this->render_contact_page();
		$this->assertStringContainsString( 'data-wp-interactive="atlas/map"', $html, 'A configured map is missing.' );
		$this->assertStringNotContainsString( '<iframe', $html, 'A Google iframe in the server HTML loads before consent.' );
		$this->assertMatchesRegularExpression( '#<a class="atlas-map__link" href="https://www\.google\.com/maps/search/\?api=1&\#038;query=19\.0760%2C72\.8777"#', $html );
		update_option( \Atlas\Contact_Settings::OPT_SHOW_MAP, '0' );
		$this->assertStringNotContainsString( 'atlas-map', $this->render_contact_page(), 'The map renders although its switch is off.' );
	}
	public function test_an_unconfigured_contact_page_shows_no_sample_location(): void {
		$html = $this->render_contact_page();
		$this->assertStringNotContainsString( 'atlas-map', $html, 'An unconfigured map fell back to a sample location.' );
		$this->assertStringNotContainsString( 'Connaught Place', $html );
		$this->assertStringNotContainsString( '2345 6789', $html, 'A sample phone number is shown as the site\'s own.' );
		$this->assertStringContainsString( 'mailto:', $html, 'The real admin email card should still show.' );
	}
	public function test_the_customizer_rejects_a_non_google_map_url(): void {
		$this->assertSame( '', \Atlas\Contact_Settings::sanitize_map_url( 'https://evil.example/maps' ) );
		update_option( \Atlas\Contact_Settings::OPT_MAP_URL, 'https://evil.example/maps' );
		$this->assertSame( '', \Atlas\Contact_Settings::get_map_embed_url(), 'A stored non-Google URL must not be embedded.' );
	}
	public function test_the_contact_pattern_ships_a_valid_form_token_and_no_nonce(): void {
		$html = WP_Block_Patterns_Registry::get_instance()->get_registered( 'atlas/contact-form' )['content'];

		$this->assertSame( 1, preg_match( '/name="atlas_contact_ts"[^>]*value="([^"]+)"/', $html, $m ) );
		$this->assertNotSame( 'invalid', Atlas\Contact_Form::verify_token( $m[1], time() + 10 ) );
		$this->assertStringNotContainsString( '_wpnonce', $html );
		$this->assertStringContainsString( 'atlas-icon--send', $html );
	}

	public function test_maintenance_serves_the_real_block_template_through_the_canvas(): void {
		$this->assertSame( ABSPATH . WPINC . '/template-canvas.php', Atlas\Maintenance::override_template( '/original.php' ) );

		global $_wp_current_template_content;
		$this->assertStringContainsString( '<!-- wp:', $_wp_current_template_content );
	}

	public function test_markdown_uses_real_core_url_and_tag_sanitising(): void {
		$content = '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">Sub &amp; Title</h3><!-- /wp:heading -->'
			. '<!-- wp:paragraph --><p><a href="javascript:alert(1)">bad</a> and <a href="https://example.com/a?b=1&amp;c=2">good</a></p><!-- /wp:paragraph -->';
		$md = Atlas\Markdown_Endpoint::blocks_to_markdown( $content, 'T' );

		$this->assertStringContainsString( '### Sub & Title', $md );
		$this->assertStringContainsString( '[good](https://example.com/a?b=1&c=2)', $md );
		$this->assertStringNotContainsString( 'javascript:', $md );
	}

	public function test_footer_parts_have_no_nested_footer_and_no_mobile_overlay(): void {
		$footer_html  = do_blocks( '<!-- wp:template-part {"slug":"footer","area":"footer","tagName":"footer"} /-->' );
		$landing_html = do_blocks( '<!-- wp:template-part {"slug":"footer-landing","area":"footer","tagName":"footer"} /-->' );

		$this->assertSame( 1, substr_count( strtolower( $footer_html ), '<footer' ), 'footer part should emit exactly one <footer>.' );
		$this->assertSame( 1, substr_count( strtolower( $landing_html ), '<footer' ), 'footer-landing part should emit exactly one <footer>.' );
		$this->assertStringNotContainsString( 'wp-block-navigation__responsive-container-open', $footer_html, 'Footer links should stay directly visible on mobile without an overlay button.' );
	}

	public function test_navigation_fallback_never_nests_a_ul_directly_inside_a_ul(): void {
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Sample Audit Page',
			)
		);
		$html = do_blocks( '<!-- wp:navigation {"overlayMenu":"never","layout":{"type":"flex","justifyContent":"right"}} /-->' );
		$this->assertStringContainsString( 'Sample Audit Page', $html );
		$this->assertDoesNotMatchRegularExpression( '/<ul\b[^>]*>\s*<ul\b/i', $html );
	}

	public function test_page_contact_template_emits_exactly_one_main_landmark(): void {
		$template = get_block_template( 'atlas-theme//page-contact', 'wp_template' );
		$this->assertNotNull( $template );
		$html = do_blocks( $template->content );

		$this->assertSame( 1, substr_count( strtolower( $html ), '<main' ), 'page-contact should emit exactly one <main> landmark.' );
		$this->assertStringContainsString( '<main id="atlas-main"', $html );
	}

	public function test_code_and_preformatted_blocks_get_copy_controls(): void {
		$code_html = do_blocks( '<!-- wp:code --><pre class="wp-block-code"><code>const x = 1;</code></pre><!-- /wp:code -->' );
		$pre_html  = do_blocks( '<!-- wp:preformatted --><pre class="wp-block-preformatted">line 1</pre><!-- /wp:preformatted -->' );

		$this->assertStringContainsString( 'class="atlas-code-block"', $code_html );
		$this->assertStringContainsString( 'atlas-copy--corner', $code_html );
		$this->assertStringContainsString( 'class="atlas-code-block"', $pre_html );
		$this->assertStringContainsString( 'data-wp-interactive="atlas/copy"', $pre_html );
	}
}
