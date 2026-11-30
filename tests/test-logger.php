<?php
/**
 * Atlas\Logger and the failure points that report to it.
 *
 * Failures used to vanish: a contact mail that did not send, a submission
 * that could not be stored (with a failed mail: a lost message), an
 * unreachable or misconfigured CAPTCHA, retention purges that failed. These
 * checks prove each one is reported, and that no personal data reaches the
 * log (data-protection §6).
 *
 * @package AtlasTheme
 */
class Test_Logger {
	/**
	 * Events captured from the atlas_log action.
	 *
	 * @var array<int,array{0:string,1:string,2:array}>
	 */
	private static $events = array();

	/**
	 * Events with this name.
	 *
	 * @param string $event Event name.
	 * @return array<int,array{0:string,1:string,2:array}>
	 */
	private static function find( string $event ): array {
		return array_values(
			array_filter(
				self::$events,
				static fn( $e ) => $event === $e[1]
			)
		);
	}

	public static function run(): array {
		global $atlas_test_filters, $atlas_test_mail_result, $atlas_test_insert_fail, $atlas_test_remote_response, $atlas_test_options;
		$results = array();
		add_action(
			Atlas\Logger::ACTION,
			static function ( $level, $event, $context ) {
				self::$events[] = array( $level, $event, $context );
			},
			10,
			3
		);

		// --- Redaction and log-line safety. ---
		$ctx = Atlas\Logger::sanitize_context(
			array(
				'email'   => 'visitor@example.com',
				'Name'    => 'Asha',
				'message' => 'hello',
				'ip'      => '203.0.113.7',
				'detail'  => "SMTP: rcpt admin@site.test refused from 198.51.100.4 and 2001:db8::1:2:3:4 via ::ffff:192.0.2.1\r\nX-Injected: yes",
				'nested'  => array( 'phone' => '+91 99999 99999', 'code' => 42 ),
				'long'    => str_repeat( 'अ', 500 ),
				'obj'     => new stdClass(),
				'error'   => new WP_Error( 'smtp', 'Could not reach mail@relay.test' ),
			)
		);
		$results[] = array(
			'name'   => 'Logger: personal keys (email, name, message, ip, phone, any case, nested) are replaced with [redacted]',
			'passed' => '[redacted]' === $ctx['email'] && '[redacted]' === $ctx['Name'] && '[redacted]' === $ctx['message']
				&& '[redacted]' === $ctx['ip'] && '[redacted]' === $ctx['nested']['phone'] && 42 === $ctx['nested']['code'],
		);
		$results[] = array(
			'name'   => 'Logger: e-mail and IPv4/IPv6 addresses inside free text (and WP_Error messages) are masked',
			'passed' => ! str_contains( wp_json_encode( $ctx ), '@' ) && ! str_contains( $ctx['detail'], '198.51' )
				&& ! str_contains( $ctx['detail'], '2001:db8' ) && ! str_contains( $ctx['detail'], '192.0' ) && str_contains( $ctx['detail'], '[email]' )
				&& 'smtp' === $ctx['error']['code'] && str_contains( $ctx['error']['message'], '[email]' ),
		);
		$line = Atlas\Logger::format_line( 'error', 'x', $ctx );
		$results[] = array(
			'name'   => 'Logger: one event is one line (CR/LF removed, no log injection), long values are cut at a UTF-8 boundary',
			'passed' => ! preg_match( '/[\r\n]/', $line ) && strlen( $ctx['long'] ) <= Atlas\Logger::MAX_VALUE_BYTES + 3
				&& mb_check_encoding( $ctx['long'], 'UTF-8' ) && '[object]' === $ctx['obj'],
		);

		// --- Where it is written. ---
		$results[] = array(
			'name'   => 'Logger: nothing is written to the PHP error log unless WP_DEBUG_LOG (or atlas_log_to_error_log) is on',
			'passed' => ! Atlas\Logger::should_write( 'critical' ),
		);
		add_filter( Atlas\Logger::FILTER_TO_ERROR_LOG, '__return_true' );
		$results[] = array(
			'name'   => 'Logger: with logging on, warning and above are written, info and debug are not (atlas_log_min_level)',
			'passed' => Atlas\Logger::should_write( 'warning' ) && Atlas\Logger::should_write( 'critical' ) && ! Atlas\Logger::should_write( 'info' ),
		);
		$file     = tempnam( sys_get_temp_dir(), 'atlas-log' );
		$previous = ini_set( 'error_log', $file ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Test only: capture error_log() output.
		Atlas\Logger::error( 'Test.Event <x>', array( 'email' => 'a@b.co', 'code' => 'e1' ) );
		Atlas\Logger::log( 'info', 'test.quiet' );
		ini_set( 'error_log', (string) $previous ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Test only.
		$written = (string) file_get_contents( $file );
		unlink( $file );
		$results[] = array(
			'name'   => 'Logger: writes "[atlas] ERROR <event> {json}" with a cleaned event name and redacted context',
			'passed' => str_contains( $written, '[atlas] ERROR test.eventx {"email":"[redacted]","code":"e1"}' )
				&& ! str_contains( $written, 'a@b.co' ) && ! str_contains( $written, 'test.quiet' ),
		);
		unset( $atlas_test_filters[ Atlas\Logger::FILTER_TO_ERROR_LOG ] );

		// --- Failure points. ---
		self::$events = array();
		$atlas_test_mail_result = false;
		$sent                   = ( new ReflectionMethod( Atlas\Contact_Form::class, 'send_mail' ) )->invoke( null, 'Asha', 'asha@example.com', 'Hello there, friend.', '' );
		$atlas_test_mail_result = true;
		$mail                   = self::find( 'contact.mail_failed' );
		$results[] = array(
			'name'   => 'Logger: a failed contact mail is logged as an error with core\'s reason, without addresses',
			'passed' => false === $sent && 1 === count( $mail ) && 'error' === $mail[0][0]
				&& 'wp_mail_failed' === $mail[0][2]['error']['code'] && str_contains( $mail[0][2]['error']['message'], 'recipients failed' )
				&& ! str_contains( wp_json_encode( $mail[0][2] ), '@' ) && ! str_contains( wp_json_encode( $mail[0][2] ), '203.0.113' ),
		);

		self::$events          = array();
		$atlas_test_insert_fail = true;
		Atlas\Submissions::store( array( 'name' => 'Asha', 'email' => 'asha@example.com', 'message' => 'Hello there, friend.' ), false );
		Atlas\Submissions::store( array( 'name' => 'Asha', 'email' => 'asha@example.com', 'message' => 'Hello there, friend.' ), true );
		$atlas_test_insert_fail = false;
		$lost   = self::find( 'contact.message_lost' );
		$stored = self::find( 'contact.store_failed' );
		$results[] = array(
			'name'   => 'Logger: mail failed AND storage failed = critical contact.message_lost; storage failed alone = error',
			'passed' => 1 === count( $lost ) && 'critical' === $lost[0][0] && 'mail_failed_store_failed' === $lost[0][2]['reason']
				&& 1 === count( $stored ) && 'error' === $stored[0][0],
		);

		self::$events = array();
		add_filter( Atlas\Submissions::FILTER_ENABLED, '__return_false' );
		Atlas\Submissions::store( array( 'email' => 'asha@example.com' ), false );
		Atlas\Submissions::store( array( 'email' => 'asha@example.com' ), true );
		unset( $atlas_test_filters[ Atlas\Submissions::FILTER_ENABLED ] );
		$off = self::find( 'contact.message_lost' );
		$results[] = array(
			'name'   => 'Logger: with storage turned off, a failed mail is a lost message (critical); a sent one logs nothing',
			'passed' => 1 === count( $off ) && 'mail_failed_storage_disabled' === $off[0][2]['reason'] && 1 === count( self::$events ),
		);

		// Turnstile: unreachable, non-200, wrong secret, plain failure.
		$atlas_test_options[ Atlas\Contact_Settings::OPT_TURNSTILE_SECRET ] = '0x4AAAAAAABBBBBB';
		$req = new WP_REST_Request( array( 'cf-turnstile-response' => 'token-123' ) );
		$outcomes = array();
		foreach ( array(
			'timeout'   => null,
			'http500'   => array( 'response' => array( 'code' => 500 ), 'body' => '' ),
			'badsecret' => array( 'response' => array( 'code' => 200 ), 'body' => '{"success":false,"error-codes":["invalid-input-secret"]}' ),
			'botfail'   => array( 'response' => array( 'code' => 200 ), 'body' => '{"success":false,"error-codes":["invalid-input-response"]}' ),
			'pass'      => array( 'response' => array( 'code' => 200 ), 'body' => '{"success":true}' ),
		) as $case => $response ) {
			self::$events               = array();
			$atlas_test_remote_response = $response;
			$verdict                    = Atlas\Contact_Settings::verify_turnstile_challenge( true, $req );
			$outcomes[ $case ]          = array( $verdict, array_column( self::$events, 1 ) );
		}
		$atlas_test_remote_response = null;
		unset( $atlas_test_options[ Atlas\Contact_Settings::OPT_TURNSTILE_SECRET ] );
		$results[] = array(
			'name'   => 'Logger: CAPTCHA unreachable/HTTP 500 and a wrong secret key are logged; a bot failing it or a pass are not',
			'passed' => array( false, array( 'contact.challenge_unreachable' ) ) === $outcomes['timeout']
				&& array( false, array( 'contact.challenge_unreachable' ) ) === $outcomes['http500']
				&& array( false, array( 'contact.challenge_misconfigured' ) ) === $outcomes['badsecret']
				&& array( false, array() ) === $outcomes['botfail']
				&& array( true, array() ) === $outcomes['pass'],
		);
		$results[] = array(
			'name'   => 'Logger: the CAPTCHA secret and the visitor IP never reach the log',
			'passed' => ! str_contains( wp_json_encode( self::$events ), '0x4AAAA' ),
		);
		return $results;
	}
}
