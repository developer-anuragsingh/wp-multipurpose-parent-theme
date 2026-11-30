<?php
/**
 * Minimal, privacy-safe error logging for the theme.
 *
 * Failures that used to vanish (a contact mail that did not send, a
 * submission that could not be stored, an unreachable CAPTCHA service) are
 * reported here. Every event:
 *
 *  1. fires the `atlas_log` action (level, event, context), so a site owner
 *     can route it to Sentry, a logging plugin or a webhook; and
 *  2. is written to the PHP error log (wp-content/debug.log when
 *     WP_DEBUG_LOG is on) when WP_DEBUG_LOG is on and the level is at least
 *     `atlas_log_min_level` (default "warning").
 *
 * Privacy (data-protection §6): context never carries form data. Keys that
 * look personal (email, name, phone, message, ip, ...) are replaced with
 * "[redacted]", e-mail addresses and IP addresses inside any string are
 * masked, values are truncated, and CR/LF are removed so one event is always
 * one log line (no log injection).
 *
 * @package AtlasTheme
 */

namespace Atlas;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static logger. Usage: Logger::error( 'contact.mail_failed', array( 'code' => 'x' ) ).
 */
class Logger {

	/**
	 * Action fired for every event: do_action( 'atlas_log', $level, $event, $context ).
	 *
	 * @var string
	 */
	const ACTION = 'atlas_log';

	/**
	 * Filter: lowest level written to the PHP error log (default "warning").
	 *
	 * @var string
	 */
	const FILTER_MIN_LEVEL = 'atlas_log_min_level';

	/**
	 * Filter: whether to write to the PHP error log at all (default: WP_DEBUG_LOG).
	 *
	 * @var string
	 */
	const FILTER_TO_ERROR_LOG = 'atlas_log_to_error_log';

	/**
	 * Levels, lowest to highest (a subset of PSR-3).
	 *
	 * @var array<string,int>
	 */
	const LEVELS = array(
		'debug'    => 0,
		'info'     => 1,
		'warning'  => 2,
		'error'    => 3,
		'critical' => 4,
	);

	/**
	 * Context keys whose values are never logged.
	 *
	 * @var string[]
	 */
	const REDACT_KEYS = array( 'email', 'name', 'phone', 'message', 'ip', 'remoteip', 'address', 'to', 'recipient', 'secret', 'token', 'password', 'body', 'subject', 'headers' );

	/**
	 * Longest string value kept, in bytes.
	 *
	 * @var int
	 */
	const MAX_VALUE_BYTES = 300;

	/**
	 * Log a critical event (data loss, the site cannot do its job).
	 *
	 * @param string              $event   Dotted event name, e.g. "contact.message_lost".
	 * @param array<string,mixed> $context Non-personal details.
	 * @return void
	 */
	public static function critical( string $event, array $context = array() ): void {
		self::log( 'critical', $event, $context );
	}

	/**
	 * Log an error (a request failed for a reason the visitor cannot fix).
	 *
	 * @param string              $event   Dotted event name.
	 * @param array<string,mixed> $context Non-personal details.
	 * @return void
	 */
	public static function error( string $event, array $context = array() ): void {
		self::log( 'error', $event, $context );
	}

	/**
	 * Log a warning (degraded but working, e.g. a fallback was used).
	 *
	 * @param string              $event   Dotted event name.
	 * @param array<string,mixed> $context Non-personal details.
	 * @return void
	 */
	public static function warning( string $event, array $context = array() ): void {
		self::log( 'warning', $event, $context );
	}

	/**
	 * Log an event.
	 *
	 * @param string              $level   One of LEVELS (unknown levels become "error").
	 * @param string              $event   Dotted event name.
	 * @param array<string,mixed> $context Non-personal details.
	 * @return void
	 */
	public static function log( string $level, string $event, array $context = array() ): void {
		$level   = isset( self::LEVELS[ $level ] ) ? $level : 'error';
		$event   = self::clean_event( $event );
		$context = self::sanitize_context( $context );

		/**
		 * Fires for every theme log event. Context is already redacted.
		 *
		 * @param string              $level   debug|info|warning|error|critical.
		 * @param string              $event   Dotted event name.
		 * @param array<string,mixed> $context Redacted, truncated details.
		 */
		do_action( self::ACTION, $level, $event, $context );

		if ( self::should_write( $level ) ) {
			error_log( self::format_line( $level, $event, $context ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Deliberate, opt-in (WP_DEBUG_LOG) operational logging.
		}
	}

	/**
	 * Whether a level goes to the PHP error log.
	 *
	 * @param string $level Level name.
	 * @return bool True to write.
	 */
	public static function should_write( string $level ): bool {
		// WP_DEBUG_LOG is true or a log file path when on.
		$default = defined( 'WP_DEBUG_LOG' ) && (bool) WP_DEBUG_LOG;
		if ( ! apply_filters( self::FILTER_TO_ERROR_LOG, $default ) ) {
			return false;
		}
		$min = (string) apply_filters( self::FILTER_MIN_LEVEL, 'warning' );
		$min = isset( self::LEVELS[ $min ] ) ? self::LEVELS[ $min ] : self::LEVELS['warning'];
		return ( self::LEVELS[ $level ] ?? self::LEVELS['error'] ) >= $min;
	}

	/**
	 * One log line: "[atlas] ERROR contact.mail_failed {"code":"..."}".
	 *
	 * @param string              $level   Level name.
	 * @param string              $event   Event name.
	 * @param array<string,mixed> $context Sanitized context.
	 * @return string The line (no newline; error_log adds one).
	 */
	public static function format_line( string $level, string $event, array $context ): string {
		$line = '[atlas] ' . strtoupper( $level ) . ' ' . $event;
		if ( array() !== $context ) {
			$json = wp_json_encode( $context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			if ( is_string( $json ) ) {
				$line .= ' ' . $json;
			}
		}
		return $line;
	}

	/**
	 * Redact personal keys, mask e-mail/IP addresses, truncate and flatten values.
	 *
	 * @param array<mixed> $context Raw context.
	 * @param int          $depth   Current nesting depth.
	 * @return array<string,mixed> Safe context.
	 */
	public static function sanitize_context( array $context, int $depth = 0 ): array {
		$clean = array();
		foreach ( $context as $key => $value ) {
			$key = self::clean_text( (string) $key, 64 );
			if ( in_array( strtolower( $key ), self::REDACT_KEYS, true ) ) {
				$clean[ $key ] = '[redacted]';
				continue;
			}
			if ( is_array( $value ) ) {
				$clean[ $key ] = $depth < 2 ? self::sanitize_context( $value, $depth + 1 ) : '[array]';
			} elseif ( $value instanceof \WP_Error ) {
				$clean[ $key ] = array(
					'code'    => self::clean_text( (string) $value->get_error_code(), 64 ),
					'message' => self::clean_text( (string) $value->get_error_message(), self::MAX_VALUE_BYTES ),
				);
			} elseif ( is_bool( $value ) || is_int( $value ) || is_float( $value ) || null === $value ) {
				$clean[ $key ] = $value;
			} elseif ( is_scalar( $value ) || ( is_object( $value ) && method_exists( $value, '__toString' ) ) ) {
				$clean[ $key ] = self::clean_text( (string) $value, self::MAX_VALUE_BYTES );
			} else {
				$clean[ $key ] = '[' . gettype( $value ) . ']';
			}
		}
		return $clean;
	}

	/**
	 * Mask e-mail and IP addresses, drop control characters, truncate (UTF-8 safe).
	 *
	 * @param string $text  Raw text.
	 * @param int    $bytes Maximum length in bytes.
	 * @return string Safe single-line text.
	 */
	public static function clean_text( string $text, int $bytes ): string {
		$text = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $text );
		$text = (string) preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $text );
		// IPv6 first (compressed "::" form, then full form), so an IPv4-mapped
		// address is masked whole; then IPv4.
		$text = (string) preg_replace( '/(?<![0-9a-z:])(?:[0-9a-f]{1,4}:)*[0-9a-f]{0,4}::(?:(?:[0-9a-f]{1,4}:)*(?:\d{1,3}(?:\.\d{1,3}){3}|[0-9a-f]{1,4}))?(?![0-9a-z:.])/i', '[ip]', $text );
		$text = (string) preg_replace( '/\b(?:[0-9a-f]{1,4}:){7}[0-9a-f]{1,4}\b/i', '[ip]', $text );
		$text = (string) preg_replace( '/\b(?:\d{1,3}\.){3}\d{1,3}\b/', '[ip]', $text );
		$text = trim( $text );
		if ( strlen( $text ) > $bytes ) {
			$text = rtrim( mb_strcut( $text, 0, $bytes, 'UTF-8' ) ) . '…';
		}
		return $text;
	}

	/**
	 * Event names: lower-case letters, digits, dots, dashes and underscores only.
	 *
	 * @param string $event Raw event name.
	 * @return string Clean event name ("unknown" when nothing is left).
	 */
	private static function clean_event( string $event ): string {
		$event = strtolower( (string) preg_replace( '/[^a-z0-9._\-]/i', '', $event ) );
		return '' === $event ? 'unknown' : substr( $event, 0, 64 );
	}
}
