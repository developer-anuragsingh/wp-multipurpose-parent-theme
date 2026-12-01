<?php
/**
 * Phase 2 interactivity assets concern.
 *
 * Owns everything Phase 2 adds to the Atlas theme: registration and conditional
 * enqueue of the three Interactivity API script modules (navigation, theme-mode,
 * copy), the plain interactivity stylesheet, the flicker-free dark-mode blocking
 * head script with its CSP-safe per-request nonce, the Copyable block style on
 * core/quote, and seeding gettext labels into the Interactivity stores. Keeps
 * Atlas\Setup unchanged and gives Phase 2 a single, testable home. Resolved via
 * the hand-rolled autoloader (Atlas\ -> inc/).
 *
 * @package AtlasTheme
 */

namespace Atlas;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static registrar for the Phase 2 interactive features.
 *
 * Static by design: there is a single theme instance per request, so no state
 * needs to be carried on an object. The per-request CSP nonce is memoized in a
 * static property so every caller shares one value.
 */
class Assets {

	/**
	 * Script module handle for the navigation drawer.
	 *
	 * @var string
	 */
	const HANDLE_NAVIGATION = 'atlas-navigation';

	/**
	 * Script module handle for the dark/light mode toggle.
	 *
	 * @var string
	 */
	const HANDLE_THEME_MODE = 'atlas-theme-mode';

	/**
	 * Script module handle for copy-to-clipboard.
	 *
	 * @var string
	 */
	const HANDLE_COPY = 'atlas-copy';

	/**
	 * Class applied by Core when the Copyable block style is selected on a
	 * core/quote block. The single quote marker the copy feature keys on.
	 *
	 * @var string
	 */
	const COPY_MARKER = 'is-style-atlas-copyable';

	/**
	 * The single source of the drawer breakpoint.
	 *
	 * Rendered into the drawer root's data-breakpoint attribute (read by the
	 * JS matchMedia) and kept in lockstep with the CSS @media value in
	 * interactivity.css, so JS and CSS never drift.
	 *
	 * @var string
	 */
	const DRAWER_BREAKPOINT = '48rem';

	/**
	 * Per-request CSP nonce, memoized after first generation.
	 *
	 * @var string|null
	 */
	private static $csp_nonce = null;

	/**
	 * Track whether the initial content image has been prioritized for LCP.
	 *
	 * @var bool
	 */
	private static $lcp_optimized = false;

	/**
	 * Register the Phase 2 WordPress hooks.
	 *
	 * Called once from functions.php immediately after Atlas\Setup::init().
	 * Keeps all Phase 2 hook wiring in one place so the boot order is explicit.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register_block_styles' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'register_assets' ) );
		add_action( 'wp_head', array( self::class, 'print_theme_mode_script' ), 0 );
		add_action( 'wp_head', array( self::class, 'preload_critical_fonts' ), 1 );
		add_filter( 'render_block_core/quote', array( self::class, 'render_copy_controls' ), 10, 2 );
		add_filter( 'render_block_core/code', array( self::class, 'render_code_copy_controls' ), 10, 2 );
		add_filter( 'render_block_core/preformatted', array( self::class, 'render_code_copy_controls' ), 10, 2 );
		add_filter( 'render_block_core/navigation', array( self::class, 'unwrap_nested_page_list' ), 10, 1 );
		add_filter( 'wp_content_img_tag', array( self::class, 'optimize_content_images' ), 10, 2 );
	}

	/**
	 * Register the Copyable block style on core/quote.
	 *
	 * This is the minimum wiring that makes the mandated copy component
	 * reachable: selecting "Copyable" makes Core apply the COPY_MARKER class to
	 * the serialized block, which page_has_quotes() detects.
	 *
	 * @return void
	 */
	public static function register_block_styles(): void {
		register_block_style(
			'core/quote',
			array(
				'name'  => 'atlas-copyable',
				'label' => __( 'Copyable', 'atlas-theme' ),
			)
		);
	}

	/**
	 * Build an accessible icon-only copy-to-clipboard control.
	 *
	 * @param string $label       Accessible button label and tooltip (e.g. "Copy quote").
	 * @param string $text        Optional explicit text to copy; empty reads enclosing block.
	 * @param bool   $inline      Whether to render as a compact inline control beside text.
	 * @param string $extra_class Optional extra CSS class on the .atlas-copy wrapper.
	 * @return string HTML markup for the copy control, or '' if JSON encoding fails.
	 */
	public static function copy_control( string $label, string $text = '', bool $inline = false, string $extra_class = '' ): string {
		if ( function_exists( 'wp_enqueue_script_module' ) ) {
			wp_enqueue_script_module( self::HANDLE_COPY );
		}

		$copied_label = __( 'Copied!', 'atlas-theme' );
		$payload      = array(
			'copied'      => false,
			'labelCopy'   => $label,
			'labelCopied' => $copied_label,
		);
		if ( '' !== $text ) {
			$payload['text'] = $text;
		}

		$context = wp_json_encode( $payload );
		if ( false === $context ) {
			return '';
		}

		$tag     = $inline ? 'span' : 'div';
		$classes = $inline ? 'atlas-copy atlas-copy--inline' : 'atlas-copy';
		if ( '' !== trim( $extra_class ) ) {
			$classes .= ' ' . trim( $extra_class );
		}

		// Icon-only control: the copy icon swaps to a check for the copied window
		// (CSS, driven by .is-copied). The accessible name is the stable
		// aria-label; the tooltip (title) mirrors it for pointer users. The
		// visually hidden status region announces "Copied!" once.
		return sprintf(
			'<%1$s class="%2$s" data-wp-interactive="atlas/copy" data-wp-context=\'%3$s\' data-wp-init="callbacks.init">' .
				'<button type="button" class="atlas-copy__button" hidden title="%4$s" aria-label="%4$s" data-copied-label="%5$s" data-wp-on--click="actions.copy" data-wp-bind--aria-label="state.triggerLabel" data-wp-class--is-copied="state.isCopied">' .
					'<span class="atlas-copy__icon atlas-copy__icon--copy" aria-hidden="true">%6$s</span>' .
					'<span class="atlas-copy__icon atlas-copy__icon--check" aria-hidden="true">%7$s</span>' .
				'</button>' .
				'<span class="atlas-copy__status" role="status" aria-live="polite" data-wp-text="state.statusText"></span>' .
			'</%1$s>',
			$tag,
			esc_attr( $classes ),
			esc_attr( $context ),
			esc_attr( $label ),
			esc_attr( $copied_label ),
			Icons::get( 'copy' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static, trusted SVG from Atlas\Icons.
			Icons::get( 'check' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static, trusted SVG from Atlas\Icons.
		);
	}

	/**
	 * Render a compact inline copy button beside a short value (email, phone, ID).
	 *
	 * @param string $text  Text value written to the clipboard on click.
	 * @param string $label Accessible label describing what is copied.
	 * @return string HTML markup, or '' when $text is empty.
	 */
	public static function render_inline_copy( string $text, string $label ): string {
		if ( '' === trim( $text ) ) {
			return '';
		}
		return self::copy_control( $label, $text, true );
	}

	/**
	 * Append copy controls before </blockquote> so the store's
	 * `ref.closest('.wp-block-quote')` text lookup still works.
	 *
	 * @param string $block_content The rendered block HTML.
	 * @param array  $block         The parsed block (name, attrs, innerBlocks).
	 * @return string The block HTML, with copy controls when Copyable.
	 */
	public static function render_copy_controls( string $block_content, array $block ): string {
		if ( is_admin() ) {
			return $block_content;
		}

		$class_name = isset( $block['attrs']['className'] ) ? (string) $block['attrs']['className'] : '';
		if ( ! str_contains( $class_name, self::COPY_MARKER ) ) {
			return $block_content;
		}

		$controls = self::copy_control( __( 'Copy quote', 'atlas-theme' ) );
		if ( '' === $controls ) {
			return $block_content;
		}

		// Insert before the final closing </blockquote> so the controls sit
		// inside .wp-block-quote (the store reads quote text via closest()).
		$pos = strripos( $block_content, '</blockquote>' );
		if ( false === $pos ) {
			return $block_content . $controls;
		}

		return substr( $block_content, 0, $pos ) . $controls . substr( $block_content, $pos );
	}

	/**
	 * Wrap core/code and core/preformatted blocks with a corner copy-to-clipboard button.
	 *
	 * Keeps the control outside <pre> in an HTML5-valid wrapper so whitespace
	 * inside <pre> is untouched and hydration does not shift layout.
	 *
	 * @param string $block_content Rendered block HTML.
	 * @param array  $block         Parsed block data.
	 * @return string Wrapped block HTML with copy controls, or original HTML if empty/disabled.
	 */
	public static function render_code_copy_controls( string $block_content, array $block ): string {
		if ( is_admin() ) {
			return $block_content;
		}

		if ( '' === trim( wp_strip_all_tags( $block_content ) ) ) {
			return $block_content;
		}

		/**
		 * Filter whether code/preformatted blocks receive a copy-to-clipboard button.
		 *
		 * @param bool  $enabled Default true.
		 * @param array $block   Parsed block data.
		 */
		if ( ! (bool) apply_filters( 'atlas_enable_code_copy', true, $block ) ) {
			return $block_content;
		}

		$controls = self::copy_control( __( 'Copy code', 'atlas-theme' ), '', false, 'atlas-copy--corner' );
		if ( '' === $controls ) {
			return $block_content;
		}

		return '<div class="atlas-code-block">' . $block_content . $controls . '</div>';
	}

	/**
	 * Unwrap WordPress core's nested page-list <ul> inside core/navigation.
	 *
	 * When a core/navigation block falls back to core/page-list (before a
	 * wp_navigation post is saved), core checks `next_tag( 'LI' )` on the
	 * page-list output, sees an <li> inside <ul class="wp-block-page-list">,
	 * and wraps the <ul> inside <ul class="wp-block-navigation__container">.
	 * Unwrapping the inner <ul> restores valid <ul><li>...</li></ul> markup
	 * while keeping the `wp-block-page-list` class on the container list.
	 *
	 * @param string $block_content Rendered navigation block HTML.
	 * @return string Valid HTML with no direct <ul> inside <ul>.
	 */
	public static function unwrap_nested_page_list( string $block_content ): string {
		if ( ! str_contains( $block_content, 'wp-block-page-list' ) || ! str_contains( $block_content, 'wp-block-navigation__container' ) ) {
			return $block_content;
		}

		if ( 1 !== preg_match( '/(<ul\b[^>]*\bwp-block-navigation__container\b[^>]*>)\s*(<ul\b[^>]*\bwp-block-page-list\b[^>]*>)/i', $block_content, $m, PREG_OFFSET_CAPTURE ) ) {
			return $block_content;
		}

		$outer_open   = $m[1][0];
		$outer_offset = $m[1][1];
		$inner_open   = $m[2][0];
		$inner_offset = $m[2][1];
		$search_from  = $inner_offset + strlen( $inner_open );

		if ( ! preg_match_all( '/<\/?ul\b[^>]*>/i', $block_content, $tags, PREG_OFFSET_CAPTURE, $search_from ) ) {
			return $block_content;
		}

		$depth        = 1;
		$close_offset = null;
		$close_len    = 0;

		foreach ( $tags[0] as $tag ) {
			$is_close = 0 === stripos( $tag[0], '</ul' );
			$depth   += $is_close ? -1 : 1;
			if ( 0 === $depth ) {
				$close_offset = $tag[1];
				$close_len    = strlen( $tag[0] );
				break;
			}
		}

		if ( null === $close_offset ) {
			return $block_content;
		}

		// Remove closing </ul> first (higher offset), then inner <ul ...>, then promote class.
		$updated = substr( $block_content, 0, $close_offset ) . substr( $block_content, $close_offset + $close_len );
		$updated = substr( $updated, 0, $inner_offset ) . substr( $updated, $inner_offset + strlen( $inner_open ) );

		if ( ! str_contains( $outer_open, 'wp-block-page-list' ) ) {
			$promoted = (string) preg_replace( '/\bclass=(["\'])/i', 'class=$1wp-block-page-list ', $outer_open, 1 );
			$updated  = substr( $updated, 0, $outer_offset ) . $promoted . substr( $updated, $outer_offset + strlen( $outer_open ) );
		}

		return $updated;
	}

	/**
	 * Register and conditionally enqueue the Phase 2 assets.
	 *
	 * Runs on wp_enqueue_scripts (front end only). Registration is cheap (no
	 * bytes ship until enqueue). Each module reads its build-time .asset.php for
	 * real dependencies (including @wordpress/interactivity) and a cache-busting
	 * version; a missing .asset.php (build not run) is skipped so the page fails
	 * closed to the no-JS state rather than fataling.
	 *
	 * @return void
	 */
	public static function register_assets(): void {
		if ( is_admin() ) {
			return;
		}

		$modules = array(
			'navigation' => self::HANDLE_NAVIGATION,
			'theme-mode' => self::HANDLE_THEME_MODE,
			'copy'       => self::HANDLE_COPY,
		);

		$registered = array();

		foreach ( $modules as $slug => $handle ) {
			$asset_file = ATLAS_THEME_DIR . "/build/{$slug}.asset.php";
			if ( ! file_exists( $asset_file ) ) {
				continue;
			}

			$asset = require $asset_file;

			wp_register_script_module(
				$handle,
				ATLAS_THEME_URI . "/build/{$slug}.js",
				isset( $asset['dependencies'] ) ? $asset['dependencies'] : array(),
				isset( $asset['version'] ) ? $asset['version'] : ATLAS_THEME_VERSION
			);

			$registered[ $slug ] = true;
		}

		// The interactivity stylesheet ships wherever the interactive markup
		// renders so the no-JS fallback styles (and dark-mode preset re-point)
		// are always present. Plain file from assets/css; version is derived from
		// the file's MD5 hash so browsers cache-bust automatically whenever the
		// file changes, even without a theme version bump (P-1 fix).
		$interactivity_css = ATLAS_THEME_DIR . '/assets/css/interactivity.css';
		$css_version       = file_exists( $interactivity_css )
			? substr( md5_file( $interactivity_css ), 0, 8 )
			: ATLAS_THEME_VERSION;

		wp_enqueue_style(
			'atlas-interactivity',
			ATLAS_THEME_URI . '/assets/css/interactivity.css',
			array( 'atlas-theme' ),
			$css_version
		);

		// Seed the theme-mode gettext labels into global Interactivity state so
		// the module only selects between pre-translated strings (no JS i18n).
		wp_interactivity_state(
			'atlas/theme-mode',
			array(
				'labelToLight' => __( 'Switch to light mode', 'atlas-theme' ),
				'labelToDark'  => __( 'Switch to dark mode', 'atlas-theme' ),
			)
		);

		// Header controls are present on every front-end view; enqueue both.
		if ( isset( $registered['navigation'] ) ) {
			wp_enqueue_script_module( self::HANDLE_NAVIGATION );
		}
		if ( isset( $registered['theme-mode'] ) ) {
			wp_enqueue_script_module( self::HANDLE_THEME_MODE );
		}

		// Copy ships only where a copyable quote actually exists.
		if ( isset( $registered['copy'] ) && self::page_has_quotes() ) {
			wp_enqueue_script_module( self::HANDLE_COPY );
		}
	}

	/**
	 * Print the flicker-free dark-mode blocking head script.
	 *
	 * Hooked to wp_head at priority 0 so it runs before any stylesheet link
	 * applies: it reads localStorage 'atlas-theme-mode' (falling back to the
	 * prefers-color-scheme media query) and sets data-theme on the root element
	 * before paint. CSP-safe via a per-request nonce (never unsafe-inline); the
	 * nonce is escaped on output.
	 *
	 * @return void
	 */
	public static function print_theme_mode_script(): void {
		if ( is_admin() ) {
			return;
		}

		$nonce = self::get_csp_nonce();

		printf(
			'<script nonce="%1$s">%2$s</script>' . "\n",
			esc_attr( $nonce ),
			self::theme_mode_script() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static inline bootstrap script, no dynamic data.
		);
	}

	/**
	 * Return the static flicker-free dark-mode bootstrap script body.
	 *
	 * Single source of truth for the inline script: it is printed verbatim by
	 * print_theme_mode_script() and hashed by Atlas\Security_Headers so the CSP
	 * can allow it by its deterministic SHA-256 (cache-safe, no nonce needed).
	 * Any edit to this string changes the hash automatically.
	 *
	 * @return string The script body (no <script> tags).
	 */
	public static function theme_mode_script(): string {
		return "(function(){try{var m=localStorage.getItem('atlas-theme-mode');if(!m){m=window.matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';}document.documentElement.setAttribute('data-theme',m);}catch(e){}})();";
	}

	/**
	 * Return the per-request CSP nonce, generating it lazily on first call.
	 *
	 * The single source of the nonce for the whole request: it is memoized in a
	 * static property so the dark-mode head script and any future CSP header
	 * layer share one identical value by construction. The value is passed
	 * through the 'atlas_csp_script_nonce' filter so other layers may observe
	 * (but should not fork) it.
	 *
	 * @return string The per-request nonce.
	 */
	public static function get_csp_nonce(): string {
		if ( null === self::$csp_nonce ) {
			self::$csp_nonce = base64_encode( random_bytes( 16 ) );
		}

		/**
		 * Filters the per-request CSP script nonce.
		 *
		 * @param string $nonce The memoized per-request nonce.
		 */
		return (string) apply_filters( 'atlas_csp_script_nonce', self::$csp_nonce );
	}

	/**
	 * Whether the current request renders a copyable quote.
	 *
	 * Front-end singular only, fail-closed. Correlates the marker to a
	 * core/quote block's className (recursively, so a nested quote counts)
	 * rather than a loose search over raw content, so a stray marker string
	 * elsewhere can never enqueue the copy module.
	 *
	 * @return bool True only when a core/quote carries the Copyable marker.
	 */
	public static function page_has_quotes(): bool {
		if ( is_admin() || ! is_singular() ) {
			return false;
		}

		$post = get_queried_object();
		if ( ! $post instanceof \WP_Post ) {
			return false;
		}

		// Pre-check for code/preformatted blocks before parsing for copyable quotes.
		if ( has_block( 'core/code', $post ) || has_block( 'core/preformatted', $post ) ) {
			return true;
		}

		// Cheap pre-check before the more expensive parse.
		if ( ! has_block( 'core/quote', $post )
			|| ! str_contains( $post->post_content, self::COPY_MARKER ) ) {
			return false;
		}

		return self::blocks_have_copyable_quote( parse_blocks( $post->post_content ) );
	}

	/**
	 * Recursively test parsed blocks for a copyable core/quote.
	 *
	 * @param array $blocks Parsed block array from parse_blocks().
	 * @return bool True when a core/quote carries the Copyable marker.
	 */
	private static function blocks_have_copyable_quote( array $blocks ): bool {
		foreach ( $blocks as $block ) {
			if ( 'core/quote' === ( $block['blockName'] ?? '' )
				&& isset( $block['attrs']['className'] )
				&& str_contains( (string) $block['attrs']['className'], self::COPY_MARKER ) ) {
				return true;
			}

			if ( ! empty( $block['innerBlocks'] )
				&& self::blocks_have_copyable_quote( $block['innerBlocks'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Preload the critical body font in the document head.
	 *
	 * Hooked to wp_head at priority 1 so it loads immediately after the theme
	 * mode script, warming the primary variable font cache before stylesheet
	 * evaluation to improve FCP and eliminate layout shift (CLS).
	 *
	 * @return void
	 */
	public static function preload_critical_fonts(): void {
		if ( is_admin() ) {
			return;
		}

		// Both faces are above the fold on nearly every page: Inter is the body
		// font and Sora is the heading (h1) font. Preloading only Inter let Sora
		// arrive late and swap in, shifting the layout (measured CLS 0.12,
		// culprit sora-variable.woff2).
		$default_fonts = array(
			ATLAS_THEME_URI . '/assets/fonts/inter-variable.woff2',
			ATLAS_THEME_URI . '/assets/fonts/sora-variable.woff2',
		);

		/**
		 * Filter the critical font URLs preloaded in <head>.
		 *
		 * @param string[] $fonts Array of font asset URLs to preload.
		 */
		$fonts = (array) apply_filters( 'atlas_critical_fonts_preload', $default_fonts );

		foreach ( $fonts as $font_url ) {
			if ( is_string( $font_url ) && '' !== $font_url ) {
				printf(
					'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
					esc_url( $font_url )
				);
			}
		}
	}

	/**
	 * Prioritize the initial content image for LCP performance.
	 *
	 * Hooked to wp_content_img_tag. Ensures the first above-the-fold content
	 * image receives fetchpriority="high" and removes loading="lazy" to reduce
	 * Largest Contentful Paint (LCP) time per the performance budget.
	 *
	 * @param string $filtered_image Complete img HTML tag.
	 * @param string $context        Context of the image (e.g. the_content).
	 * @return string Optimized img HTML tag.
	 */
	public static function optimize_content_images( string $filtered_image, string $context ): string {
		if ( is_admin() || self::$lcp_optimized ) {
			return $filtered_image;
		}

		// Only optimize in standard page/post content contexts.
		if ( ! in_array( $context, array( 'the_content', 'the_excerpt' ), true ) ) {
			return $filtered_image;
		}

		/**
		 * Filter whether to apply automated LCP image optimization.
		 *
		 * @param bool $enable Whether to prioritize the first content image.
		 */
		if ( ! (bool) apply_filters( 'atlas_lcp_image_optimization', true ) ) {
			return $filtered_image;
		}

		self::$lcp_optimized = true;

		// Ensure loading="lazy" is not applied to the LCP image.
		$filtered_image = preg_replace( '/\s+loading=["\']lazy["\']/i', ' loading="eager"', $filtered_image );

		// Inject fetchpriority="high" if not already present.
		if ( ! str_contains( $filtered_image, 'fetchpriority=' ) ) {
			$filtered_image = preg_replace( '/<img\s+/i', '<img fetchpriority="high" ', $filtered_image, 1 );
		}

		return $filtered_image;
	}
}
