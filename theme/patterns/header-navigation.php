<?php
/**
 * Title: Header Navigation Drawer
 * Slug: atlas/header-navigation
 * Categories: atlas
 * Inserter: false
 * Text Domain: atlas-theme
 *
 * Primary header navigation wrapper with progressive-enhancement drawer toggle
 * (:target fallback when JS is absent, enhanced by atlas/navigation store) and
 * localized ARIA labels/titles.
 *
 * @package AtlasTheme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$atlas_toggle_label = esc_attr__( 'Toggle navigation menu', 'atlas-theme' );
$atlas_close_label  = esc_attr__( 'Close menu', 'atlas-theme' );
?>
<!-- wp:html -->
	<!-- data-breakpoint value (48rem) mirrors Atlas\Assets::DRAWER_BREAKPOINT, the single source also used for the CSS @media query. -->
	<div class="atlas-nav" id="atlas-nav" data-wp-interactive="atlas/navigation" data-wp-context='{ "isOpen": false, "isDrawer": false }' data-breakpoint="<?php echo esc_attr( \Atlas\Assets::DRAWER_BREAKPOINT ); ?>" data-wp-init="callbacks.init" data-wp-on--keydown="actions.handleKeydown">
		<!-- Server-rendered as a link so the menu opens with NO JavaScript (via :target, see interactivity.css). navigation.js intercepts the click and takes over. -->
		<a href="#atlas-nav-panel" role="button" class="atlas-nav__toggle" data-wp-on--click="actions.toggle" data-wp-on--keydown="actions.handleToggleKey" data-wp-bind--aria-expanded="state.ariaExpanded" aria-expanded="false" aria-controls="atlas-nav-panel" aria-label="<?php echo $atlas_toggle_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above with esc_attr__(). ?>" title="<?php echo $atlas_toggle_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above with esc_attr__(). ?>">
			<span class="atlas-nav__icon atlas-nav__icon-open" aria-hidden="true"><?php echo \Atlas\Icons::get( 'menu' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static trusted SVG. ?></span>
			<span class="atlas-nav__icon atlas-nav__icon-close" aria-hidden="true"><?php echo \Atlas\Icons::get( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static trusted SVG. ?></span>
		</a>
		<div class="atlas-nav__panel" id="atlas-nav-panel" tabindex="-1" aria-label="<?php echo esc_attr__( 'Primary navigation', 'atlas-theme' ); ?>" data-wp-bind--role="state.dialogRole" data-wp-bind--aria-modal="state.ariaModal" data-wp-bind--hidden="state.drawerHidden" data-wp-watch="callbacks.watchOpen">
			<a href="#atlas-nav" class="atlas-nav__close" aria-label="<?php echo $atlas_close_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above with esc_attr__(). ?>" title="<?php echo $atlas_close_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above with esc_attr__(). ?>" data-wp-on--click="actions.close"><?php echo \Atlas\Icons::get( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static trusted SVG. ?></a>
			<!-- wp:navigation {"overlayMenu":"never","layout":{"type":"flex","justifyContent":"right"}} /-->
		</div>
	</div>
	<!-- /wp:html -->
