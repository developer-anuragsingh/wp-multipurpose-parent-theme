<?php
/**
 * Title: Header Utility Actions
 * Slug: atlas/header-actions
 * Categories: atlas
 * Inserter: false
 * Text Domain: atlas-theme
 *
 * Language selector (via Atlas\I18n::render_switcher()) and colour theme toggle
 * button with localized accessible labels and Atlas\Icons SVGs.
 *
 * @package AtlasTheme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$atlas_theme_toggle_label = esc_attr__( 'Toggle colour theme', 'atlas-theme' );
?>
<!-- wp:html -->
	<div class="atlas-header-actions">
		<?php echo \Atlas\I18n::render_switcher(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside Atlas\I18n::render_switcher(). ?>
		<button type="button" class="atlas-theme-toggle" hidden data-wp-interactive="atlas/theme-mode" data-wp-init="callbacks.init" data-wp-on--click="actions.toggleTheme" data-wp-bind--aria-pressed="state.ariaPressed" data-wp-bind--aria-label="state.toggleLabel" data-wp-bind--title="state.toggleLabel" aria-label="<?php echo $atlas_theme_toggle_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above with esc_attr__(). ?>" title="<?php echo $atlas_theme_toggle_label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above with esc_attr__(). ?>">
			<span class="atlas-theme-toggle__icon atlas-theme-toggle__sun" aria-hidden="true"><?php echo \Atlas\Icons::get( 'sun' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static trusted SVG. ?></span>
			<span class="atlas-theme-toggle__icon atlas-theme-toggle__moon" aria-hidden="true"><?php echo \Atlas\Icons::get( 'moon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static trusted SVG. ?></span>
		</button>
	</div>
	<!-- /wp:html -->
