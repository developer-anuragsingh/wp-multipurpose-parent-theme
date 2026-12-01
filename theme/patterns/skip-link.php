<?php
/**
 * Title: Skip Link
 * Slug: atlas/skip-link
 * Categories: atlas
 * Inserter: false
 * Text Domain: atlas-theme
 *
 * Accessible keyboard skip link to the main landmark. Kept as a PHP pattern so
 * the label uses gettext with the atlas-theme text domain.
 *
 * @package AtlasTheme
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:html -->
<a class="skip-link" href="#atlas-main"><?php echo esc_html__( 'Skip to content', 'atlas-theme' ); ?></a>
<!-- /wp:html -->
