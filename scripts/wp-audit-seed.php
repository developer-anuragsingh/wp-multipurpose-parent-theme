<?php
/**
 * Install WordPress and seed sample content for the real-site audits.
 *
 * Called by scripts/wp-audit-site.sh with the site directory. Uses only core
 * APIs (wp_install, switch_theme, wp_insert_post), so no WP-CLI download is
 * needed. The content covers what the audits must see: posts with excerpts in
 * a category (home, archive, search), a page with headings, a list, a table
 * and a copyable quote, and the Contact page with a configured map.
 *
 * @package AtlasTheme
 */

// phpcs:disable WordPress.WP.AlternativeFunctions,WordPress.Security.EscapeOutput -- CLI build script, not theme code.

if ( PHP_SAPI !== 'cli' || empty( $argv[1] ) ) {
	fwrite( STDERR, "Usage: php wp-audit-seed.php <site-dir>\n" );
	exit( 1 );
}

$site_dir = rtrim( $argv[1], '/' );
$url      = (string) getenv( 'WP_AUDIT_URL' );
$parts    = wp_audit_parse_url( $url );

// wp-config.php pins WP_HOME/WP_SITEURL; core still reads the host from the request.
$_SERVER['HTTP_HOST']   = $parts['host'];
$_SERVER['SERVER_NAME'] = $parts['host'];
$_SERVER['REQUEST_URI'] = '/';

define( 'WP_INSTALLING', true );
require $site_dir . '/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/taxonomy.php';

/**
 * Host (with port) of the audit URL.
 *
 * @param string $url Site URL.
 * @return array{host:string} Parsed parts.
 */
function wp_audit_parse_url( string $url ): array {
	$host = (string) parse_url( $url, PHP_URL_HOST );
	$port = parse_url( $url, PHP_URL_PORT );
	return array( 'host' => '' === $host ? '127.0.0.1' : $host . ( $port ? ':' . $port : '' ) );
}

if ( ! is_blog_installed() ) {
	wp_install( 'Atlas Audit Site', 'audit-admin', 'audit@example.org', true, '', wp_generate_password( 32 ) );
}

update_option( 'blogdescription', 'A real WordPress site for automated accessibility and performance checks.' );
update_option( 'permalink_structure', '/%postname%/' );
update_option( 'posts_per_page', 6 );
switch_theme( 'atlas-theme' );

// Contact page map: a configured location (the theme shows none by default).
update_option( 'atlas_contact_map_type', 'coords' );
update_option( 'atlas_contact_map_coords', '19.0760,72.8777' );

$category = wp_create_category( 'News' );
$paragraph = static fn( string $text ): string => "<!-- wp:paragraph -->\n<p>{$text}</p>\n<!-- /wp:paragraph -->";

for ( $i = 1; $i <= 4; $i++ ) {
	wp_insert_post(
		array(
			'post_type'     => 'post',
			'post_status'   => 'publish',
			'post_title'    => "Audit post {$i}: building accessible sites",
			'post_excerpt'  => "A short summary of audit post {$i}, used on the home page and in archives.",
			'post_category' => array( $category ),
			'post_date'     => gmdate( 'Y-m-d H:i:s', strtotime( "-{$i} days" ) ),
			'post_content'  => implode(
				"\n\n",
				array(
					$paragraph( 'Accessible, fast pages help every visitor. This post exists so the audits see a real single post with headings and text.' ),
					"<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Why it matters</h2>\n<!-- /wp:heading -->",
					$paragraph( 'Clear structure, enough contrast and visible focus make content usable with a keyboard, a screen reader or a small screen.' ),
				)
			),
		)
	);
}

$sample = get_page_by_path( 'sample-page' );
$sample_content = implode(
	"\n\n",
	array(
		$paragraph( 'This page collects common blocks so the audits cover them: headings, a list, a table and a quote readers can copy.' ),
		"<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">What we do</h2>\n<!-- /wp:heading -->",
		"<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>Design accessible websites</li>\n<!-- /wp:list-item --><!-- wp:list-item -->\n<li>Keep them fast on mobile</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->",
		"<!-- wp:table -->\n<figure class=\"wp-block-table\"><table><thead><tr><th>Plan</th><th>Price</th></tr></thead><tbody><tr><td>Starter</td><td>Free</td></tr><tr><td>Business</td><td>On request</td></tr></tbody></table></figure>\n<!-- /wp:table -->",
		"<!-- wp:quote {\"className\":\"is-style-atlas-copyable\"} -->\n<blockquote class=\"wp-block-quote is-style-atlas-copyable\"><!-- wp:paragraph -->\n<p>Simplicity is prerequisite for reliability.</p>\n<!-- /wp:paragraph --><cite>Edsger W. Dijkstra</cite></blockquote>\n<!-- /wp:quote -->",
	)
);
if ( $sample instanceof WP_Post ) {
	wp_update_post(
		array(
			'ID'           => $sample->ID,
			'post_content' => $sample_content,
		)
	);
}

if ( ! get_page_by_path( 'contact' ) ) {
	$contact = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Contact',
			'post_name'    => 'contact',
			'post_excerpt' => 'Reach out through our direct channels or send us a message using the contact form.',
		)
	);
	update_post_meta( (int) $contact, '_wp_page_template', 'page-contact' );
}

flush_rewrite_rules( false );
echo 'Seeded: theme ' . get_stylesheet() . ', ' . wp_count_posts()->publish . " posts\n";
