<?php
/**
 * Unit tests for Atlas\Llms_Txt GEO catalogs (/llms.txt and /llms-full.txt).
 *
 * @package AtlasTheme
 */

class Test_Llms_Txt {

	/**
	 * Run the Llms_Txt test suite.
	 *
	 * @return array[] Test results.
	 */
	public static function run(): array {
		$results = array();

		// Test 1: Verify path and filter constants.
		$results[] = array(
			'name'   => 'Llms_Txt defines REQUEST_PATH and REQUEST_PATH_FULL constants',
			'passed' => '/llms.txt' === Atlas\Llms_Txt::REQUEST_PATH && '/llms-full.txt' === Atlas\Llms_Txt::REQUEST_PATH_FULL,
		);

		$results[] = array(
			'name'   => 'Llms_Txt defines filter and limit constants',
			'passed' => 'atlas_llms_txt_enabled' === Atlas\Llms_Txt::FILTER_ENABLED &&
						'atlas_llms_txt_entries' === Atlas\Llms_Txt::FILTER_ENTRIES &&
						'atlas_llms_txt_full_entries' === Atlas\Llms_Txt::FILTER_FULL_ENTRIES &&
						'atlas_llms_txt_full_max_pages' === Atlas\Llms_Txt::FILTER_FULL_MAX_PAGES &&
						50 === Atlas\Llms_Txt::MAX_ENTRIES &&
						10 === Atlas\Llms_Txt::MAX_FULL_PAGES,
		);

		// Setup mock posts in environment.
		global $atlas_test_posts, $atlas_test_bloginfo;
		$atlas_test_bloginfo = array(
			'name'        => 'Atlas Parent Theme',
			'description' => 'Fast, accessible FSE parent theme.',
		);

		$atlas_test_posts = array(
			10 => array(
				'ID'            => 10,
				'post_title'    => 'About Us',
				'post_name'     => 'about',
				'post_status'   => 'publish',
				'post_type'     => 'page',
				'post_excerpt'  => 'Learn more about our mission and team.',
				'post_content'  => '<!-- wp:paragraph --><p>We build accessible themes.</p><!-- /wp:paragraph -->',
				'post_password' => '',
			),
			20 => array(
				'ID'            => 20,
				'post_title'    => 'Services',
				'post_name'     => 'services',
				'post_status'   => 'publish',
				'post_type'     => 'page',
				'post_excerpt'  => 'Comprehensive web development solutions.',
				'post_content'  => '<!-- wp:heading {"level":2} --><h2>Core Capabilities</h2><!-- /wp:heading --><!-- wp:paragraph --><p>Full-Site Editing and performance optimization.</p><!-- /wp:paragraph -->',
				'post_password' => '',
			),
			30 => array(
				'ID'            => 30,
				'post_title'    => 'Draft Page',
				'post_name'     => 'draft-page',
				'post_status'   => 'draft',
				'post_type'     => 'page',
				'post_excerpt'  => 'Unpublished content.',
				'post_content'  => '<!-- wp:paragraph --><p>Private draft.</p><!-- /wp:paragraph -->',
				'post_password' => '',
			),
			40 => array(
				'ID'            => 40,
				'post_title'    => 'Secret Page',
				'post_name'     => 'secret-page',
				'post_status'   => 'publish',
				'post_type'     => 'page',
				'post_excerpt'  => 'Protected content.',
				'post_content'  => '<!-- wp:paragraph --><p>Confidential.</p><!-- /wp:paragraph -->',
				'post_password' => 'supersecret',
			),
		);

		// Test 3: Concise /llms.txt output structure.
		$concise = Atlas\Llms_Txt::build_catalog();

		$has_title_and_desc = false !== strpos( $concise, '# Atlas Parent Theme' ) &&
							false !== strpos( $concise, '> Fast, accessible FSE parent theme.' );
		$has_pages_heading  = false !== strpos( $concise, '## Pages' );
		$has_about_entry    = false !== strpos( $concise, '- [About Us](https://example.com/about/): Learn more about our mission and team.' );
		$has_services_entry = false !== strpos( $concise, '- [Services](https://example.com/services/): Comprehensive web development solutions.' );
		$excludes_draft     = false === strpos( $concise, 'Draft Page' );
		$excludes_secret    = false === strpos( $concise, 'Secret Page' );

		$results[] = array(
			'name'   => 'Llms_Txt build_catalog formats concise digest and excludes non-public posts',
			'passed' => $has_title_and_desc && $has_pages_heading && $has_about_entry && $has_services_entry && $excludes_draft && $excludes_secret,
		);

		// Test 4: Expanded /llms-full.txt output structure.
		$full = Atlas\Llms_Txt::build_full_catalog();

		$full_has_site_header = false !== strpos( $full, '# Atlas Parent Theme' ) &&
								false !== strpos( $full, '> Fast, accessible FSE parent theme.' ) &&
								false !== strpos( $full, 'This document provides the full text of core public pages' );

		$full_has_separators  = false !== strpos( $full, '---' );
		$full_has_about_body  = false !== strpos( $full, '# About Us' ) && false !== strpos( $full, 'We build accessible themes.' );
		$full_has_services    = false !== strpos( $full, '# Services' ) && false !== strpos( $full, '## Core Capabilities' );
		$full_excludes_draft  = false === strpos( $full, 'Draft Page' );
		$full_excludes_secret = false === strpos( $full, 'Secret Page' );

		$results[] = array(
			'name'   => 'Llms_Txt build_full_catalog converts core pages to Markdown with separators',
			'passed' => $full_has_site_header && $full_has_separators && $full_has_about_body && $full_has_services && $full_excludes_draft && $full_excludes_secret,
		);

		// Test 5: Filter atlas_llms_txt_full_max_pages controls page cap.
		add_filter(
			'atlas_llms_txt_full_max_pages',
			function () {
				return 1;
			}
		);

		$capped_full = Atlas\Llms_Txt::build_full_catalog();
		$capped_pass = false !== strpos( $capped_full, '# About Us' ) && false === strpos( $capped_full, '# Services' );

		$results[] = array(
			'name'   => 'Llms_Txt respects atlas_llms_txt_full_max_pages filter',
			'passed' => $capped_pass,
		);

		// Test 6: Concise catalog includes ## Posts when blog posts exist.
		$atlas_test_posts[50] = array(
			'ID'            => 50,
			'post_title'    => 'First Blog Post',
			'post_name'     => 'first-blog-post',
			'post_status'   => 'publish',
			'post_type'     => 'post',
			'post_excerpt'  => 'Exciting news from Atlas.',
			'post_content'  => '<!-- wp:paragraph --><p>Blog body text.</p><!-- /wp:paragraph -->',
			'post_password' => '',
			'post_date'     => '2026-11-17 10:00:00',
			'post_author'   => 1,
		);

		$concise_with_posts = Atlas\Llms_Txt::build_catalog();
		$has_posts_section  = false !== strpos( $concise_with_posts, '## Posts' )
			&& false !== strpos( $concise_with_posts, '- [First Blog Post](https://example.com/first-blog-post/): Exciting news from Atlas.' );

		$results[] = array(
			'name'   => 'Llms_Txt build_catalog includes ## Posts section when blog posts exist',
			'passed' => $has_posts_section,
		);

		// Test 7: Full catalog embeds URL in metadata block.
		$full_meta    = Atlas\Llms_Txt::build_full_catalog();
		$has_meta_url = false !== strpos( $full_meta, 'URL: https://example.com/about/' );

		$results[] = array(
			'name'   => 'Llms_Txt build_full_catalog embeds metadata block with URL',
			'passed' => $has_meta_url,
		);

		// --- Size cap for /llms-full.txt (atlas_llms_txt_full_max_bytes). ---
		global $atlas_test_filters, $atlas_test_transients;
		unset( $atlas_test_filters['atlas_llms_txt_full_max_pages'] );
		add_filter( 'atlas_llms_txt_full_max_pages', static fn() => 50 );
		$saved_posts      = $atlas_test_posts;
		$atlas_test_posts = array();
		// 30 pages of about 60 KB each (Devanagari, so a byte cut could split a character).
		$paragraph = '<!-- wp:paragraph --><p>' . str_repeat( 'नमस्ते दुनिया, यह एक लंबा पृष्ठ है। ', 1200 ) . '</p><!-- /wp:paragraph -->';
		for ( $i = 1; $i <= 30; $i++ ) {
			$atlas_test_posts[ 100 + $i ] = array(
				'ID'                => 100 + $i,
				'post_title'        => 'Long Page ' . $i,
				'post_name'         => 'long-page-' . $i,
				'post_status'       => 'publish',
				'post_type'         => 'page',
				'post_excerpt'      => '',
				'post_content'      => $paragraph,
				'post_password'     => '',
				'post_date'         => '2026-11-17 10:00:00',
				'post_modified_gmt' => '2026-11-17 10:00:00',
				'post_author'       => 1,
				'menu_order'        => $i,
			);
		}
		$atlas_test_transients = array();
		$default_cap           = Atlas\Llms_Txt::MAX_FULL_BYTES_DEFAULT;
		$big                   = Atlas\Llms_Txt::build_full_catalog();
		$sections              = substr_count( $big, "\n---\n\nDate: " );
		$results[] = array(
			'name'   => sprintf( 'Llms_Txt /llms-full.txt stays under the 1 MB default cap with 30 x 60 KB pages (%d bytes, %d pages)', strlen( $big ), $sections ),
			'passed' => 1048576 === $default_cap && strlen( $big ) <= $default_cap && $sections > 1 && $sections < 30,
		);
		$results[] = array(
			'name'   => 'Llms_Txt a capped /llms-full.txt ends with a note pointing to /llms.txt',
			'passed' => str_ends_with( $big, "> Some pages were left out to keep this file under 1024 KB. See /llms.txt for the list of pages.\n" ),
		);
		// Whole pages only: every included page ends with its full text.
		$last_page = substr( $big, strrpos( $big, "\n---\n\nDate: " ) );
		$last_page = substr( $last_page, 0, strrpos( $last_page, "\n\n---\n\n> Some pages" ) );
		$results[] = array(
			'name'   => 'Llms_Txt the cap never cuts a page in half (the last included page is complete)',
			'passed' => str_ends_with( rtrim( $last_page ), 'यह एक लंबा पृष्ठ है।' ) && mb_check_encoding( $big, 'UTF-8' ),
		);
		// The per-post ?format=md cache is reused (and filled) for every included page.
		$md_cached = 0;
		foreach ( array_keys( $atlas_test_transients ) as $key ) {
			$md_cached += str_starts_with( (string) $key, Atlas\Markdown_Endpoint::CACHE_PREFIX ) ? 1 : 0;
		}
		$results[] = array(
			'name'   => sprintf( 'Llms_Txt /llms-full.txt reuses the per-post Markdown cache and stops converting at the cap (%d of 30 converted)', $md_cached ),
			// The included pages plus the one that did not fit; the other 20 are never converted.
			'passed' => $md_cached === $sections + 1,
		);
		// A first page larger than the whole cap is cut at a character boundary, never dropped.
		add_filter( 'atlas_llms_txt_full_max_bytes', static fn() => 20000 );
		$tiny = Atlas\Llms_Txt::build_full_catalog();
		$results[] = array(
			'name'   => sprintf( 'Llms_Txt a first page bigger than the cap is cut to fit at a UTF-8 boundary (%d bytes <= 20000)', strlen( $tiny ) ),
			'passed' => strlen( $tiny ) <= 20000 && strlen( $tiny ) > 15000 && mb_check_encoding( $tiny, 'UTF-8' )
				&& str_contains( $tiny, '# Long Page 1' ) && ! str_contains( $tiny, 'Long Page 2' ) && str_contains( $tiny, 'Some pages were left out' ),
		);
		// The filter cannot set an unusably small cap.
		unset( $atlas_test_filters['atlas_llms_txt_full_max_bytes'] );
		add_filter( 'atlas_llms_txt_full_max_bytes', static fn() => 10 );
		$floor = Atlas\Llms_Txt::build_full_catalog();
		$results[] = array(
			'name'   => 'Llms_Txt atlas_llms_txt_full_max_bytes is floored at 16 KB',
			'passed' => strlen( $floor ) > 10000 && strlen( $floor ) <= Atlas\Llms_Txt::MIN_FULL_BYTES,
		);
		unset( $atlas_test_filters['atlas_llms_txt_full_max_bytes'] );
		// Small sites are unchanged: no note when everything fits.
		$atlas_test_posts = $saved_posts;
		$atlas_test_transients = array();
		$small = Atlas\Llms_Txt::build_full_catalog();
		$results[] = array(
			'name'   => 'Llms_Txt a catalog under the cap has no truncation note',
			'passed' => '' !== $small && ! str_contains( $small, 'Some pages were left out' ),
		);
		// --- HTTP caching: ETag, Cache-Control, If-None-Match -> 304. ---
		$etag    = Atlas\Llms_Txt::etag( 'body' );
		$headers = Atlas\Llms_Txt::response_headers( 'body' );
		$results[] = array(
			'name'   => 'Llms_Txt responses carry a strong ETag, Cache-Control public max-age=3600 and Content-Length',
			'passed' => 1 === preg_match( '/^"[0-9a-f]{16}"$/', $etag ) && $etag === $headers['ETag']
				&& 'public, max-age=3600' === $headers['Cache-Control'] && '4' === $headers['Content-Length']
				&& 'noindex' === $headers['X-Robots-Tag'] && $etag !== Atlas\Llms_Txt::etag( 'body2' ),
		);
		$checks = array();
		foreach ( array(
			''                    => false,
			$etag                 => true,
			'W/' . $etag          => true,
			'"aaa", ' . $etag     => true,
			'*'                   => true,
			'"0000000000000000"'  => false,
		) as $sent => $expect ) {
			if ( '' === (string) $sent ) {
				unset( $_SERVER['HTTP_IF_NONE_MATCH'] );
			} else {
				$_SERVER['HTTP_IF_NONE_MATCH'] = (string) $sent;
			}
			$checks[] = Atlas\Llms_Txt::is_not_modified( $etag ) === $expect;
		}
		unset( $_SERVER['HTTP_IF_NONE_MATCH'] );
		$results[] = array(
			'name'   => 'Llms_Txt If-None-Match: exact, weak, list and * match (304); a different or missing tag does not',
			'passed' => ! in_array( false, $checks, true ),
		);
		return $results;
	}
}
