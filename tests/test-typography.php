<?php
/**
 * Typography and spacing guards for theme.json.
 *
 * Background: WordPress ignores a theme's font-size (and spacing-size) presets
 * that reuse a core slug (small, medium, large, x-large; 20-80) unless the
 * matching "default*" switch is false. The theme's whole font scale was being
 * silently replaced by core's (13/20/36/42px), which made body text 20px on
 * desktop. These checks make that class of mistake fail in the fast suite.
 *
 * @package AtlasTheme
 */

class Test_Typography {

	/**
	 * Convert a CSS length in rem/px to pixels (1rem = 16px).
	 *
	 * @param string $len Length such as "0.875rem" or "14px".
	 * @return float Pixels.
	 */
	private static function px( string $len ): float {
		return str_ends_with( $len, 'rem' ) ? (float) $len * 16 : (float) $len;
	}

	public static function run(): array {
		$results = array();
		$json    = json_decode( (string) file_get_contents( ATLAS_THEME_DIR . '/theme.json' ), true );
		$typo    = $json['settings']['typography'];
		$sizes   = array();
		foreach ( $typo['fontSizes'] as $f ) {
			$sizes[ $f['slug'] ] = $f;
		}

		$results[] = array(
			'name'   => 'Typography: defaultFontSizes is false, otherwise core silently replaces the theme\'s own font scale',
			'passed' => isset( $typo['defaultFontSizes'] ) && false === $typo['defaultFontSizes'],
		);

		$core_slugs = array( 'small', 'medium', 'large', 'x-large' );
		$results[]  = array(
			'name'   => 'Typography: the scale defines every core slug it relies on (small, medium, large, x-large, xx-large)',
			'passed' => array() === array_diff( array_merge( $core_slugs, array( 'xx-large' ) ), array_keys( $sizes ) ),
		);

		$order = array_map(
			static function ( $slug ) use ( $sizes ) {
				return self::px( $sizes[ $slug ]['size'] );
			},
			array( 'small', 'medium', 'large', 'x-large', 'xx-large' )
		);
		$sorted = $order;
		sort( $sorted );

		$results[] = array(
			'name'   => 'Typography: the scale is strictly increasing (' . implode( ' < ', array_map( 'strval', $order ) ) . ' px)',
			'passed' => $order === $sorted && count( array_unique( $order ) ) === count( $order ),
		);

		$body_min = self::px( $sizes['medium']['fluid']['min'] );
		$body_max = self::px( $sizes['medium']['fluid']['max'] );

		$results[] = array(
			'name'   => sprintf( 'Typography: body text (medium) is compact but readable: %g-%g px, never below 14px', $body_min, $body_max ),
			'passed' => $body_min >= 14 && $body_max <= 16,
		);

		$results[] = array(
			'name'   => 'Typography: the smallest preset is not below 12px (captions, labels)',
			'passed' => self::px( $sizes['small']['fluid']['min'] ) >= 12,
		);

		$results[] = array(
			'name'   => 'Typography: the largest heading (xx-large, h1) tops out at 36px or less',
			'passed' => self::px( $sizes['xx-large']['fluid']['max'] ) <= 36,
		);

		$fluid_ok = true;
		foreach ( $sizes as $f ) {
			$fluid_ok = $fluid_ok && self::px( $f['fluid']['min'] ) <= self::px( $f['size'] ) && self::px( $f['size'] ) <= self::px( $f['fluid']['max'] );
		}

		$results[] = array(
			'name'   => 'Typography: every preset\'s base size sits between its fluid min and max',
			'passed' => $fluid_ok,
		);

		$results[] = array(
			'name'   => 'Typography: the body font size is the medium preset (one place to tune the whole app)',
			'passed' => 'var:preset|font-size|medium' === $json['styles']['typography']['fontSize'],
		);

		// --- Hindi (Devanagari) sizes, re-pointed on <html lang="hi-*">. ---
		$icss = (string) file_get_contents( ATLAS_THEME_DIR . '/assets/css/interactivity.css' );
		preg_match( '/:root:lang\(hi\)\s*\{(.*?)\}/s', $icss, $hi );
		$hi_body = '';
		$hi_small = '';
		if ( isset( $hi[1] ) ) {
			preg_match( '/--wp--preset--font-size--medium:\s*clamp\(\s*([\d.]+rem)\s*,[^,]+,\s*([\d.]+rem)\s*\)/', $hi[1], $m_body );
			preg_match( '/--wp--preset--font-size--small:\s*clamp\(\s*([\d.]+rem)\s*,[^,]+,\s*([\d.]+rem)\s*\)/', $hi[1], $m_small );
			$hi_body  = $m_body ? sprintf( '%g-%g', self::px( $m_body[1] ), self::px( $m_body[2] ) ) : '';
			$hi_small = $m_small ? sprintf( '%g-%g', self::px( $m_small[1] ), self::px( $m_small[2] ) ) : '';
		}
		$results[] = array(
			'name'   => 'Typography: Hindi pages get 15-16px body text (Devanagari needs more than the 14-15px Latin size), got ' . ( '' === $hi_body ? 'none' : $hi_body . 'px' ),
			'passed' => '15-16' === $hi_body,
		);
		$results[] = array(
			'name'   => 'Typography: Hindi captions (small) are 13-14px, never the 12px Latin minimum, got ' . ( '' === $hi_small ? 'none' : $hi_small . 'px' ),
			'passed' => '13-14' === $hi_small,
		);
		preg_match( '/:root:lang\(hi\)\s+body\s*\{[^}]*line-height:\s*([\d.]+)/', $icss, $hi_lh );
		$results[] = array(
			'name'   => 'Typography: Hindi body line-height is at least 1.7 (room for vowel signs above and below)',
			'passed' => isset( $hi_lh[1] ) && (float) $hi_lh[1] >= 1.7,
		);
		$results[] = array(
			'name'   => 'Typography: the Hindi sizes are scoped to the root, so an inline lang="hi" element on an English page keeps Latin sizes',
			'passed' => 0 === preg_match( '/(?<!:root)(?<![\w-]):lang\(hi\)/', $icss ),
		);
		// --- Spacing scale. Same trap as the font scale: with defaultSpacingSizes
		// left on, core's 20-80 presets replace the theme's colliding slugs. ---
		$spacing = $json['settings']['spacing'];
		$results[] = array(
			'name'   => 'Spacing: defaultSpacingSizes is false, otherwise core silently replaces the theme\'s own spacing scale',
			'passed' => isset( $spacing['defaultSpacingSizes'] ) && false === $spacing['defaultSpacingSizes'],
		);
		$space = array();
		foreach ( $spacing['spacingSizes'] as $s ) {
			$space[ $s['slug'] ] = $s['size'];
		}
		$results[] = array(
			'name'   => 'Spacing: every core slug (20-80) is defined, so content saved with any core preset keeps a value',
			'passed' => array() === array_diff( array( '20', '30', '40', '50', '60', '70', '80' ), array_keys( $space ) ),
		);
		// Largest value a size can reach: the clamp() maximum, or the fixed size.
		$max_px = static function ( string $size ): float {
			if ( preg_match( '/^clamp\(\s*([\d.]+(?:rem|px))\s*,[^,]+,\s*([\d.]+(?:rem|px))\s*\)$/', $size, $m ) ) {
				return self::px( $m[2] );
			}
			return self::px( $size );
		};
		$min_px = static function ( string $size ): float {
			if ( preg_match( '/^clamp\(\s*([\d.]+(?:rem|px))\s*,/', $size, $m ) ) {
				return self::px( $m[1] );
			}
			return self::px( $size );
		};
		$maxes   = array_map( $max_px, array_values( $space ) );
		$ordered = $maxes;
		sort( $ordered );
		$results[] = array(
			'name'   => 'Spacing: the scale is strictly increasing (' . implode( ' < ', array_map( 'strval', $maxes ) ) . ' px at most)',
			'passed' => $maxes === $ordered && count( array_unique( $maxes ) ) === count( $maxes ),
		);
		$results[] = array(
			'name'   => 'Spacing: the scale stays compact (40 = 16px for gaps, 60 tops out at 36px, 80 at 64px)',
			'passed' => 16.0 === $max_px( $space['40'] ) && $max_px( $space['60'] ) <= 36 && $max_px( $space['80'] ) <= 64,
		);
		$fluid_ok = true;
		foreach ( $space as $size ) {
			$fluid_ok = $fluid_ok && $min_px( $size ) <= $max_px( $size ) && $min_px( $size ) >= 8;
		}
		$results[] = array(
			'name'   => 'Spacing: every preset is at least 8px, and fluid presets have min <= max',
			'passed' => $fluid_ok,
		);
		// --- Side padding. ---
		$pad = $json['styles']['spacing']['padding'] ?? array();

		$results[] = array(
			'name'   => 'Layout: root left/right padding is set (content never touches the screen edge)',
			'passed' => ! empty( $pad['left'] ) && ! empty( $pad['right'] ) && $pad['left'] === $pad['right'],
		);

		$results[] = array(
			'name'   => 'Layout: root padding is at least 1rem on small screens and capped at 2rem',
			'passed' => 1 === preg_match( '/^clamp\(\s*1rem\s*,[^,]+,\s*2rem\s*\)$/', (string) ( $pad['left'] ?? '' ) ),
		);

		$results[] = array(
			'name'   => 'Layout: useRootPaddingAwareAlignments stays on so full-width sections still reach the edges',
			'passed' => true === $json['settings']['useRootPaddingAwareAlignments'],
		);

		// Header and footers take their side padding from the same root value, so
		// the title/copyright line up with the page content at every width.
		foreach ( array( 'header', 'footer', 'footer-landing' ) as $part ) {
			$html = (string) file_get_contents( ATLAS_THEME_DIR . '/parts/' . $part . '.html' );

			$results[] = array(
				'name'   => 'Layout: ' . $part . '.html uses the root side padding (not a fixed preset), so it aligns with the page content',
				'passed' => str_contains( $html, '"left":"var(--wp--style--root--padding-left)"' )
					&& str_contains( $html, '"right":"var(--wp--style--root--padding-right)"' )
					&& str_contains( $html, 'padding-left:var(--wp--style--root--padding-left)' )
					&& str_contains( $html, 'padding-right:var(--wp--style--root--padding-right)' ),
			);
		}

		// --- Form fields: iOS Safari zooms the page on focus under 16px. ---
		$css         = (string) file_get_contents( ATLAS_THEME_DIR . '/src/css/contact-form.css' );
		$ui_css      = (string) file_get_contents( ATLAS_THEME_DIR . '/src/css/ui-states.css' );
		$inter_css   = (string) file_get_contents( ATLAS_THEME_DIR . '/assets/css/interactivity.css' );
		preg_match( '/\.atlas-contact-form__input,\s*\.atlas-contact-form__textarea\s*\{(.*?)\}/s', $css, $block );

		$results[] = array(
			'name'   => 'Forms: contact, comment, search, and UI-state fields are at least 16px (no iOS zoom) and dark-mode aware',
			'passed' => isset( $block[1] ) && 1 === preg_match( '/font-size:\s*1rem\s*;/', $block[1] )
				&& str_contains( $ui_css, 'font-size: max(1rem, var(--wp--preset--font-size--medium));' )
				&& str_contains( $ui_css, 'background-color: var(--wp--preset--color--surface);' )
				&& str_contains( $inter_css, '.wp-block-post-comments-form :where(' )
				&& str_contains( $inter_css, 'font-size: max(1rem, 1em);' ),
		);

		// --- Footer & header shell: 100svh/100dvh flex column, header symmetry, single landmark, mobile nav. ---
		$interactivity_css = (string) file_get_contents( ATLAS_THEME_DIR . '/assets/css/interactivity.css' );
		$results[]         = array(
			'name'   => 'Layout: .wp-site-blocks uses a 100svh/100dvh flex column (no 100vh) and pushes the footer to the bottom',
			'passed' => 1 === preg_match( '/\.wp-site-blocks\s*\{[^}]*min-height:\s*100svh;[^}]*min-height:\s*calc\(100dvh\s*-\s*var\(--wp-admin--admin-bar--height,\s*0px\)\)[^}]*display:\s*flex;\s*flex-direction:\s*column/s', $interactivity_css )
				&& 0 === preg_match( '/\.wp-site-blocks\s*\{[^}]*min-height:\s*100vh;/s', $interactivity_css )
				&& 1 === preg_match( '/\.wp-site-blocks\s*>\s*footer\.wp-block-template-part\s*\{[^}]*margin-block-start:\s*auto;/s', $interactivity_css ),
		);

		$results[] = array(
			'name'   => 'Layout: header has symmetric border-bottom (guarded for child themes), safe-area top inset, and valid .atlas-lang-switcher rule',
			'passed' => 1 === preg_match( '/\.wp-site-blocks\s*>\s*header\.wp-block-template-part\s*\{[^}]*padding-block-start:\s*env\(safe-area-inset-top,\s*0\);/s', $interactivity_css )
				&& 1 === preg_match( '/\.wp-site-blocks\s*>\s*header\.wp-block-template-part:not\(:has\(>\s*\[style\*="border-bottom"\]\)\)\s*\{[^}]*border-bottom:\s*1px solid var\(--wp--preset--color--border\);/s', $interactivity_css )
				&& 1 === preg_match( '/^\s*\.atlas-lang-switcher\s*\{/m', $interactivity_css ),
		);

		$footer_html         = (string) file_get_contents( ATLAS_THEME_DIR . '/parts/footer.html' );
		$footer_landing_html = (string) file_get_contents( ATLAS_THEME_DIR . '/parts/footer-landing.html' );
		$biz_footer_html     = (string) file_get_contents( dirname( ATLAS_THEME_DIR ) . '/child-themes/atlas-business/parts/footer.html' );

		$results[] = array(
			'name'   => 'Layout: footer parts have no nested <footer> tag, keep mobile nav visible, and use surface in dark mode',
			'passed' => ! str_contains( $footer_html, '<footer' )
				&& ! str_contains( $footer_landing_html, '<footer' )
				&& ! str_contains( $biz_footer_html, '<footer' )
				&& str_contains( $footer_html, '"overlayMenu":"never"' )
				&& ! str_contains( $biz_footer_html, 'has-white-background-color' )
				&& str_contains( $biz_footer_html, 'has-surface-background-color' ),
		);

		return $results;
	}
}
