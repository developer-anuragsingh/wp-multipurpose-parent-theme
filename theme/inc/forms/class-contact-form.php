<?php
/**
 * Contact-form concern.
 *
 * Owns the Atlas theme's first custom write-capable REST route and the reference
 * implementation of the full form + server-side security model: the public
 * contact-form submission endpoint (atlas/v1/contact), the Interactivity store
 * seeding, the conditional enqueue of the built contact-form module/stylesheet
 * where the pattern renders, and the block-pattern registration. Mirrors
 * Atlas\UI_States / Atlas\Assets precisely — a static registrar wired from
 * functions.php after Atlas\Bindings::init(). Resolved via the hand-rolled
 * autoloader (Atlas\ -> inc/).
 *
 * Email delivery is wp_mail(). Accepted submissions are handed to the
 * atlas_contact_form_submitted action; Atlas\Submissions stores them privately
 * (so a mail failure never loses a message) and owns retention and the core
 * export/erase tooling per docs/06-security-and-i18n/03-data-protection.md §7.
 * An optional extra challenge (CAPTCHA/Turnstile) plugs in through the
 * atlas_contact_form_verify_challenge filter. File uploads are out of scope.
 *
 * @package AtlasTheme
 */

namespace Atlas;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static registrar for the contact-form feature.
 *
 * Static by design: there is a single theme instance per request, so no state
 * needs to be carried on an object. All public surface is reachable from the
 * WordPress hooks wired in init().
 */
class Contact_Form {

	/**
	 * REST namespace the contact route registers under.
	 *
	 * Reuses the same versioned namespace UI_States registers under; this is a
	 * new route within atlas/v1, not a new namespace.
	 *
	 * @var string
	 */
	const REST_NAMESPACE = 'atlas/v1';

	/**
	 * REST route path (relative to self::REST_NAMESPACE). Full endpoint is
	 * atlas/v1/contact.
	 *
	 * @var string
	 */
	const REST_ROUTE = '/contact';

	/**
	 * Interactivity store namespace for the contact form.
	 *
	 * A new, independent store (distinct from atlas/ui-states).
	 *
	 * @var string
	 */
	const STORE = 'atlas/contact-form';

	/**
	 * Script module handle for the built contact-form module.
	 *
	 * @var string
	 */
	const MODULE_HANDLE = 'atlas-contact-form';

	/**
	 * Build slug shared by the module, asset manifest, and stylesheet.
	 *
	 * Keeps build/contact-form.js, build/contact-form.asset.php, and
	 * build/contact-form.css in lockstep from one source of truth.
	 *
	 * @var string
	 */
	const BUILD_SLUG = 'contact-form';

	/**
	 * Stylesheet handle for the built contact-form stylesheet.
	 *
	 * @var string
	 */
	const STYLE_HANDLE = 'atlas-contact-form';

	/**
	 * REST route (relative to self::REST_NAMESPACE) that mints a fresh form
	 * token. Full endpoint is atlas/v1/contact/token. The enhanced JS fetches it
	 * on load so a full-page-cached form never submits a stale token.
	 *
	 * @var string
	 */
	const TOKEN_ROUTE = '/contact/token';

	/**
	 * Filter hook name for the form-token lifetime in seconds.
	 *
	 * @var string
	 */
	const FILTER_TOKEN_TTL = 'atlas_contact_token_ttl';

	/**
	 * Default form-token lifetime in seconds (12 hours).
	 *
	 * @var int
	 */
	const TOKEN_TTL_DEFAULT = 43200;

	/**
	 * Domain-separation prefix mixed into the token HMAC so a token minted here
	 * can never validate in another context.
	 *
	 * @var string
	 */
	const TOKEN_CONTEXT = 'atlas_contact_form|';

	/**
	 * Honeypot input name. Must be empty for a submission to pass.
	 *
	 * @var string
	 */
	const HONEYPOT_FIELD = 'atlas_contact_hp';

	/**
	 * Hidden form-token field name. Carries the signed "<unix-seconds>.<hmac>"
	 * token minted by issue_token() (it doubles as the timing check).
	 *
	 * @var string
	 */
	const TIMING_FIELD = 'atlas_contact_ts';

	/**
	 * Minimum seconds between render and submit. Faster than this is treated as
	 * a bot and silently rejected.
	 *
	 * @var int
	 */
	const MIN_SUBMIT_SECONDS = 3;

	/**
	 * Filter hook name for resolving the client IP address.
	 *
	 * Allows operators behind trusted reverse proxies (e.g. AWS ALB, Cloudflare,
	 * Fastly, Nginx) to provide the verified client IP.
	 *
	 * @var string
	 */
	const FILTER_CLIENT_IP = 'atlas_client_ip';

	/**
	 * Filter hook for an optional extra anti-abuse challenge (CAPTCHA etc.).
	 *
	 * @var string
	 */
	const FILTER_CHALLENGE = 'atlas_contact_form_verify_challenge';

	/**
	 * Filter hook name for overriding the contact form rate limit cap.
	 *
	 * @var string
	 */
	const FILTER_RATE_LIMIT = 'atlas_contact_form_rate_limit';

	/**
	 * Default maximum submissions per IP per window. Filterable via
	 * self::FILTER_RATE_LIMIT.
	 *
	 * @var int
	 */
	const RATE_LIMIT_DEFAULT = 5;

	/**
	 * Rate-limit window in seconds (10 minutes). Also the Retry-After hint and
	 * the counter transient TTL.
	 *
	 * @var int
	 */
	const RATE_LIMIT_WINDOW = 600;

	/**
	 * Per-IP rate-limit counter key prefix (the IP is keyed-hashed into the key,
	 * never stored in the clear). Also the object-cache group name.
	 *
	 * @var string
	 */
	const TRANSIENT_PREFIX = 'atlas_cf_rl_';

	/**
	 * Block pattern category slug (registered by UI_States, reused here — this
	 * class never re-registers it).
	 *
	 * @var string
	 */
	const CATEGORY = 'atlas';

	/**
	 * Pattern slug for the contact-form pattern.
	 *
	 * @var string
	 */
	const PATTERN_SLUG = 'atlas/contact-form';

	/**
	 * Pattern file (relative to the theme's patterns/ directory).
	 *
	 * @var string
	 */
	const PATTERN_FILE = 'contact-form.php';

	/**
	 * Stable wrapper class the pattern renders; the single key
	 * page_has_contact_form() detects to enqueue the module only where the form
	 * actually appears.
	 *
	 * @var string
	 */
	const WRAPPER_CLASS = 'atlas-contact-form';

	/**
	 * Maximum accepted length of the name field, in characters. Shared by the
	 * args schema (validate) and the pattern markup (maxlength).
	 *
	 * @var int
	 */
	const NAME_MAX = 100;

	/**
	 * Maximum accepted length of the email field, in characters.
	 *
	 * @var int
	 */
	const EMAIL_MAX = 254;

	/**
	 * Maximum accepted length of the phone field, in characters.
	 *
	 * @var int
	 */
	const PHONE_MAX = 30;

	/**
	 * Minimum accepted length of the message field, in characters.
	 *
	 * @var int
	 */
	const MESSAGE_MIN = 10;

	/**
	 * Maximum accepted length of the message field, in characters.
	 *
	 * @var int
	 */
	const MESSAGE_MAX = 5000;

	/**
	 * Register the contact-form WordPress hooks.
	 *
	 * Called once from functions.php immediately after Atlas\Bindings::init().
	 * Keeps all contact-form hook wiring in one place so the boot order is
	 * explicit.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register_block_pattern' ) );
		add_action( 'rest_api_init', array( self::class, 'register_rest_route' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'register_assets' ) );
		add_filter( 'render_block', array( self::class, 'maybe_enqueue_on_render_block' ), 10, 2 );
		add_filter( 'rest_post_dispatch', array( self::class, 'add_retry_after_header' ), 10, 3 );
	}

	/**
	 * Attach a Retry-After header to the rate-limited (429) response.
	 *
	 * A WP_Error carrying a 429 status does not emit Retry-After on its own, so
	 * this late filter adds it when our rate-limit error is the result for the
	 * contact route. Scoped to this route so it never touches other endpoints.
	 *
	 * @param \WP_HTTP_Response $result  The response about to be served.
	 * @param \WP_REST_Server   $server  The REST server instance (unused).
	 * @param \WP_REST_Request  $request The request being answered.
	 * @return \WP_HTTP_Response The response, with Retry-After when rate-limited.
	 */
	public static function add_retry_after_header( $result, $server, $request ) {
		unset( $server );

		if ( ! $result instanceof \WP_HTTP_Response || ! $request instanceof \WP_REST_Request ) {
			return $result;
		}

		// WP_REST_Request::get_route() returns the matched route WITH a leading
		// slash (e.g. '/atlas/v1/contact'); normalize both sides before compare.
		if ( self::REST_NAMESPACE . self::REST_ROUTE !== ltrim( (string) $request->get_route(), '/' ) ) {
			return $result;
		}

		if ( 429 === $result->get_status() ) {
			$result->header( 'Retry-After', (string) self::RATE_LIMIT_WINDOW );
		}

		return $result;
	}

	/**
	 * Register the contact-form block pattern.
	 *
	 * Runs on init. Registers only the pattern — the 'atlas' category is owned
	 * and registered by Atlas\UI_States, so re-registering it here would emit a
	 * notice. A missing pattern file is skipped so a partial theme never fatals.
	 *
	 * @return void
	 */
	public static function register_block_pattern(): void {
		if ( ! function_exists( 'register_block_pattern' ) ) {
			return;
		}

		$path = ATLAS_THEME_DIR . '/patterns/' . self::PATTERN_FILE;
		if ( ! file_exists( $path ) ) {
			return;
		}

		$data = get_file_data(
			$path,
			array(
				'title'       => 'Title',
				'description' => 'Description',
				'inserter'    => 'Inserter',
			)
		);

		ob_start();
		require $path;
		$content = (string) ob_get_clean();

		register_block_pattern(
			self::PATTERN_SLUG,
			array(
				'title'       => '' !== $data['title'] ? $data['title'] : __( 'Contact Form', 'atlas-theme' ),
				'description' => $data['description'],
				'categories'  => array( self::CATEGORY ),
				'inserter'    => ! in_array( strtolower( $data['inserter'] ), array( 'no', 'false', '0' ), true ),
				'content'     => $content,
			)
		);
	}

	/**
	 * Register the public contact-form REST route.
	 *
	 * Runs on rest_api_init. The route accepts POST (CREATABLE) only and is
	 * PUBLIC by design — a contact form must accept anonymous submissions, so
	 * permission_callback is '__return_true'. Per agent-rules §2, a public
	 * write route is permitted ONLY with a full set of documented compensating
	 * controls, all enforced inside handle_request() before any mail is sent:
	 *
	 *   1. Form token — a stateless, HMAC-signed, expiring token (see
	 *      issue_token()/verify_token()) must accompany the submission. It does
	 *      not depend on a user session, so it works for anonymous visitors and
	 *      cannot be forged or back-dated by a bot.
	 *   2. Honeypot — a hidden field that must stay empty; a filled one is a bot.
	 *   3. Timing — the token's signed age must be >= MIN_SUBMIT_SECONDS.
	 *   4. Rate limit — per-IP throttling returning HTTP 429 + Retry-After once
	 *      the filterable limit is exceeded.
	 *   5. Validation + sanitization — every field is independently validated
	 *      (validate_callback -> 400 on bad input) and sanitized (wp_unslash +
	 *      the matching WordPress sanitizer) before use.
	 *
	 * The args schema below declares validate_callback AND sanitize_callback for
	 * each visible field, so core returns 400 automatically on invalid input and
	 * the handler only ever sees sanitized values.
	 *
	 * @return void
	 */
	public static function register_rest_route(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'handle_request' ),
				// Public submission endpoint — see the method PHPDoc for the
				// compensating controls that justify __return_true here.
				'permission_callback' => '__return_true',
				'args'                => self::args_schema(),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			self::TOKEN_ROUTE,
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'handle_token_request' ),
				// Public by design: it only mints a short-lived signed token and
				// reads/writes no stored data. Responses are marked no-store.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Mint a signed form token: "<issued-at>.<hmac>".
	 *
	 * Stateless (nothing is stored). The HMAC uses the site's secret salt and a
	 * domain-separation prefix, so a bot cannot forge a token or back-date its
	 * issue time to defeat the timing check.
	 *
	 * @param int|null $issued_at Unix timestamp to sign; defaults to now.
	 * @return string The token.
	 */
	public static function issue_token( ?int $issued_at = null ): string {
		$issued_at = $issued_at ?? time();

		return $issued_at . '.' . self::sign( $issued_at );
	}

	/**
	 * Validate a form token.
	 *
	 * @param string   $token The submitted token.
	 * @param int|null $now   Current unix time; defaults to now (for tests).
	 * @return string One of 'ok', 'too_fast' (valid but younger than
	 *                MIN_SUBMIT_SECONDS), or 'invalid' (malformed, forged,
	 *                from the future, or expired).
	 */
	public static function verify_token( string $token, ?int $now = null ): string {
		$now = $now ?? time();

		if ( 1 !== preg_match( '/^(\d{1,12})\.([a-f0-9]{64})$/', $token, $m ) ) {
			return 'invalid';
		}

		$issued_at = (int) $m[1];

		if ( ! hash_equals( self::sign( $issued_at ), $m[2] ) ) {
			return 'invalid';
		}

		$ttl = (int) apply_filters( self::FILTER_TOKEN_TTL, self::TOKEN_TTL_DEFAULT );
		$age = $now - $issued_at;

		if ( $age < 0 || $age > $ttl ) {
			return 'invalid';
		}

		return $age < self::MIN_SUBMIT_SECONDS ? 'too_fast' : 'ok';
	}

	/**
	 * Compute the token HMAC for an issue time.
	 *
	 * @param int $issued_at Unix timestamp being signed.
	 * @return string Hex HMAC-SHA256.
	 */
	private static function sign( int $issued_at ): string {
		return hash_hmac( 'sha256', self::TOKEN_CONTEXT . $issued_at, wp_salt( 'auth' ) );
	}

	/**
	 * Route callback for the token endpoint: return a fresh token, never cached.
	 *
	 * @return \WP_REST_Response The { token } response with no-store headers.
	 */
	public static function handle_token_request(): \WP_REST_Response {
		$response = new \WP_REST_Response( array( 'token' => self::issue_token() ), 200 );
		$response->header( 'Cache-Control', 'no-store, max-age=0' );

		return $response;
	}

	/**
	 * Build the REST args schema (validate + sanitize per field).
	 *
	 * Each visible field (name, email, message) is independently validated and
	 * sanitized; the two anti-abuse fields are declared so they are read from
	 * the request (their checks run in handle_request()). Backend validation is
	 * the source of truth and treats all input as hostile regardless of any
	 * HTML5 / JS checks (agent-rules §4).
	 *
	 * @return array<string, array<string, mixed>> The register_rest_route args.
	 */
	private static function args_schema(): array {
		return array(
			'name'               => array(
				'required'          => true,
				'type'              => 'string',
				'validate_callback' => static function ( $value ) {
					$value = is_string( $value ) ? trim( $value ) : '';
					return '' !== $value && mb_strlen( $value ) <= self::NAME_MAX;
				},
				'sanitize_callback' => static function ( $value ) {
					return sanitize_text_field( wp_unslash( (string) $value ) );
				},
			),
			'email'              => array(
				'required'          => true,
				'type'              => 'string',
				'validate_callback' => static function ( $value ) {
					$value = is_string( $value ) ? trim( $value ) : '';
					return mb_strlen( $value ) <= self::EMAIL_MAX && (bool) is_email( $value );
				},
				'sanitize_callback' => static function ( $value ) {
					return sanitize_email( wp_unslash( (string) $value ) );
				},
			),
			'phone'              => array(
				'required'          => false,
				'type'              => 'string',
				'validate_callback' => static function ( $value ) {
					if ( empty( $value ) || ! is_string( $value ) ) {
						return true;
					}
					$value  = trim( $value );
					$digits = preg_replace( '/\D/', '', $value );
					$valid  = 1 === preg_match( '/^[\d\s+\-().]{7,25}$/', $value );
					$len_ok = strlen( $digits ) >= 7 && strlen( $digits ) <= 16;
					return mb_strlen( $value ) <= self::PHONE_MAX && $valid && $len_ok;
				},
				'sanitize_callback' => static function ( $value ) {
					return sanitize_text_field( wp_unslash( (string) $value ) );
				},
			),
			'message'            => array(
				'required'          => true,
				'type'              => 'string',
				'validate_callback' => static function ( $value ) {
					$value  = is_string( $value ) ? trim( $value ) : '';
					$length = mb_strlen( $value );
					return $length >= self::MESSAGE_MIN && $length <= self::MESSAGE_MAX;
				},
				'sanitize_callback' => static function ( $value ) {
					return sanitize_textarea_field( wp_unslash( (string) $value ) );
				},
			),
			self::HONEYPOT_FIELD => array(
				'required'          => false,
				'type'              => 'string',
				'sanitize_callback' => static function ( $value ) {
					return sanitize_text_field( wp_unslash( (string) $value ) );
				},
			),
			self::TIMING_FIELD   => array(
				'required'          => false,
				'type'              => 'string',
				'sanitize_callback' => static function ( $value ) {
					return sanitize_text_field( wp_unslash( (string) $value ) );
				},
			),
		);
	}

	/**
	 * Route callback: run the full 5-step security pipeline, then send mail.
	 *
	 * Order (each step fails early): signed form token -> honeypot -> timing ->
	 * rate limit -> re-validate/sanitize -> wp_mail. Returns a GENERIC success
	 * or GENERIC error — never a message that leaks which control tripped (a
	 * caught bot sees a 200 "thanks", not "you were blocked"). No field value is
	 * ever logged (data-protection §6); a wp_mail() failure yields a generic
	 * error with no payload.
	 *
	 * Response mode (D6): the enhanced JS path sends X-Atlas-Enhanced and gets
	 * the JSON contract; a plain no-JS browser POST is processed identically and
	 * answered with a redirect back to the form page carrying ?atlas-contact=
	 * sent|error|invalid so the pattern can render a server-side status message.
	 *
	 * @param \WP_REST_Request $request The incoming request.
	 * @return \WP_REST_Response|\WP_Error The response (or WP_Error for 429).
	 */
	public static function handle_request( \WP_REST_Request $request ) {
		$enhanced = '1' === (string) $request->get_header( 'X-Atlas-Enhanced' );

		// 1. Form token: a signed, expiring, stateless token must be present and
		// authentic. A missing, forged, or expired token is rejected outright.
		$token_state = self::verify_token( (string) $request->get_param( self::TIMING_FIELD ) );
		if ( 'invalid' === $token_state ) {
			return self::respond( $enhanced, 'invalid', 403 );
		}

		// 2. Honeypot: a filled hidden field is a bot. Report a generic success
		// so the bot is not told it was caught; send no mail.
		$honeypot = (string) $request->get_param( self::HONEYPOT_FIELD );
		if ( '' !== trim( $honeypot ) ) {
			return self::respond( $enhanced, 'sent', 200 );
		}

		// 3. Timing: the token's signed age is below MIN_SUBMIT_SECONDS, so a
		// bot. The age is unforgeable (it is inside the HMAC). Generic success,
		// no mail.
		if ( 'too_fast' === $token_state ) {
			return self::respond( $enhanced, 'sent', 200 );
		}

		// 4. Rate limit: per-IP throttle. 429 + Retry-After once the filterable
		// limit is exceeded. REMOTE_ADDR by default; see atlas_client_ip.
		$rate_limited = self::check_rate_limit();
		if ( is_wp_error( $rate_limited ) ) {
			return $rate_limited;
		}

		// 4b. Optional extra challenge (CAPTCHA/Turnstile/etc.). Off by default
		// (the filter returns true). A provider plugs in via the filter and
		// returns anything other than true to reject; the verdict is generic.
		/**
		 * Filters whether the submission passes an extra anti-abuse challenge.
		 *
		 * @param bool             $passed  True unless a challenge has failed.
		 * @param \WP_REST_Request $request The incoming request.
		 */
		if ( true !== apply_filters( self::FILTER_CHALLENGE, true, $request ) ) {
			return self::respond( $enhanced, 'invalid', 400 );
		}

		// 5. Re-read the already-validated-and-sanitized fields. The args schema
		// guarantees these are present, sanitized, and within bounds; re-check
		// defensively so a bypassed schema still fails closed.
		$name    = (string) $request->get_param( 'name' );
		$email   = (string) $request->get_param( 'email' );
		$phone   = (string) $request->get_param( 'phone' );
		$message = (string) $request->get_param( 'message' );

		if ( '' === trim( $name ) || ! is_email( $email ) || mb_strlen( trim( $message ) ) < self::MESSAGE_MIN ) {
			return self::respond( $enhanced, 'invalid', 400 );
		}

		if ( '' !== trim( $phone ) ) {
			$phone_digits = preg_replace( '/\D/', '', $phone );
			if ( 1 !== preg_match( '/^[\d\s+\-().]{7,25}$/', $phone ) || strlen( $phone_digits ) < 7 || strlen( $phone_digits ) > 16 ) {
				return self::respond( $enhanced, 'invalid', 400 );
			}
		}

		$sent = self::send_mail( $name, $email, $message, $phone );

		/**
		 * Fires after an accepted submission, whether or not the mail was sent.
		 *
		 * Atlas\Submissions stores it so a mail failure never loses the message.
		 * Listeners MUST NOT log the payload (data-protection §6).
		 *
		 * @param array $data { name, email, phone, message } validated and sanitized.
		 * @param bool  $sent Whether wp_mail() accepted the message.
		 */
		do_action(
			'atlas_contact_form_submitted',
			array(
				'name'    => $name,
				'email'   => $email,
				'phone'   => $phone,
				'message' => $message,
			),
			$sent
		);

		if ( ! $sent ) {
			// Generic error only. No field values, no payload, no stack trace.
			return self::respond( $enhanced, 'error', 500 );
		}

		return self::respond( $enhanced, 'sent', 200 );
	}

	/**
	 * Enforce the per-IP rate limit via a transient counter.
	 *
	 * Keys on REMOTE_ADDR (hashed into the transient key) — proxy headers such
	 * as X-Forwarded-For are NOT trusted by default (agent-rules §2); an
	 * operator on a trusted proxy can layer that in via their own filter. The
	 * limit is filterable through atlas_contact_form_rate_limit. Returns a
	 * WP_Error carrying HTTP 429 and a Retry-After header hint when exceeded,
	 * otherwise increments the counter and returns true.
	 *
	 * @return true|\WP_Error True when under the limit, WP_Error (429) when over.
	 */
	private static function check_rate_limit() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
			: '';

		/**
		 * Filters the resolved client IP address for rate limiting.
		 *
		 * Defaults to REMOTE_ADDR. Operators behind a trusted reverse proxy (e.g.
		 * AWS ALB, Cloudflare, Fastly, or Nginx) may supply the verified client IP.
		 *
		 * @param string $ip The sanitized client IP address.
		 */
		$ip = (string) apply_filters( self::FILTER_CLIENT_IP, $ip );

		// Fail closed on the limiter: an empty or malformed address is NOT a free
		// pass. It falls into one shared "unknown" bucket so it is still throttled.
		if ( false === filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$ip = 'unknown';
		}

		/**
		 * Filters the maximum contact-form submissions per IP per window.
		 *
		 * @param int $limit The default per-IP submission cap.
		 */
		$limit = (int) apply_filters( self::FILTER_RATE_LIMIT, self::RATE_LIMIT_DEFAULT );

		// Keyed hash: the key is not reversible to an IP (plain md5 of an IPv4
		// address can be brute-forced in seconds).
		$key   = self::TRANSIENT_PREFIX . substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 32 );
		$count = self::increment_counter( $key );

		if ( $count > $limit ) {
			return new \WP_Error(
				'atlas_contact_rate_limited',
				__( 'Too many requests. Please try again later.', 'atlas-theme' ),
				array(
					'status'            => 429,
					'additional_errors' => array(),
					'retry_after'       => self::RATE_LIMIT_WINDOW,
				)
			);
		}

		return true;
	}

	/**
	 * Increment and return the rate-limit counter for a key.
	 *
	 * With a persistent object cache (Redis/Memcached) the increment is atomic
	 * (wp_cache_add + wp_cache_incr), so concurrent requests cannot slip past the
	 * limit. Without one it falls back to a transient, which is best-effort (a
	 * burst of truly simultaneous requests can under-count); operators who need a
	 * hard guarantee should enable an object cache or limit at the edge.
	 *
	 * @param string $key Counter key.
	 * @return int The counter value after this request is counted.
	 */
	private static function increment_counter( string $key ): int {
		if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
			wp_cache_add( $key, 0, self::TRANSIENT_PREFIX, self::RATE_LIMIT_WINDOW );
			$value = wp_cache_incr( $key, 1, self::TRANSIENT_PREFIX );

			if ( false !== $value ) {
				return (int) $value;
			}
		}

		$count = (int) get_transient( $key ) + 1;
		set_transient( $key, $count, self::RATE_LIMIT_WINDOW );

		return $count;
	}

	/**
	 * Make a value safe for use inside a mail header or subject line.
	 *
	 * Strips CR, LF and NUL (header injection / response splitting) and the
	 * characters that could close or open an address or start a new header in a
	 * "Name <email>" display name (also ':' and '@', so a name cannot spoof an
	 * address), then collapses whitespace.
	 *
	 * @param string $value Raw (already sanitized) text.
	 * @return string Header-safe text.
	 */
	public static function header_safe( string $value ): string {
		$value = str_replace( array( "\r", "\n", "\0", '<', '>', '"', ',', ';', ':', '@' ), ' ', $value );

		return trim( (string) preg_replace( '/\s+/', ' ', $value ) );
	}

	/**
	 * Send the contact-form email via wp_mail().
	 *
	 * Recipient defaults to the site admin_email and is filterable via
	 * atlas_contact_form_recipient. The reply-to is the submitter's (sanitized)
	 * email so the recipient can reply directly; the From header is left to the
	 * site default. Subject and body are built from the already-sanitized
	 * fields. Returns the wp_mail() boolean so the caller can emit a generic
	 * error without logging any field value.
	 *
	 * @param string $name    Sanitized submitter name.
	 * @param string $email   Sanitized submitter email.
	 * @param string $message Sanitized submitter message.
	 * @param string $phone   Optional sanitized submitter phone.
	 * @return bool True when wp_mail() accepted the message for delivery.
	 */
	private static function send_mail( string $name, string $email, string $message, string $phone = '' ): bool {
		/**
		 * Filters the contact-form recipient address.
		 *
		 * @param string $recipient The default recipient (site admin email).
		 */
		$recipient = (string) apply_filters( 'atlas_contact_form_recipient', get_option( 'admin_email' ) );
		if ( ! is_email( $recipient ) ) {
			Logger::error( 'contact.mail_failed', array( 'reason' => 'invalid_recipient' ) );
			return false;
		}

		$safe_name = self::header_safe( $name );

		$subject = sprintf(
			/* translators: %s: submitter name. */
			__( 'New contact message from %s', 'atlas-theme' ),
			$safe_name
		);

		$phone_line = '' !== trim( $phone ) ? sprintf( "Phone: %s\n", $phone ) : '';

		$body = sprintf(
			/* translators: 1: submitter name, 2: submitter email, 3: optional phone line, 4: message body. */
			__( "Name: %1\$s\nEmail: %2\$s\n%3\$s\nMessage:\n%4\$s", 'atlas-theme' ),
			$name,
			$email,
			$phone_line,
			$message
		);

		$headers = array();
		if ( is_email( $email ) && ! preg_match( '/[\r\n\0<>,;"\s]/', $email ) ) {
			$headers[] = 'Reply-To: ' . ( '' !== $safe_name ? $safe_name . ' ' : '' ) . '<' . $email . '>';
		}

		// Capture core's reason (PHPMailer/SMTP error) for the log; the Logger
		// masks any e-mail or IP address inside it.
		$failure  = null;
		$listener = static function ( $error ) use ( &$failure ): void {
			$failure = $error;
		};
		add_action( 'wp_mail_failed', $listener );
		$sent = (bool) wp_mail( $recipient, $subject, $body, $headers );
		remove_action( 'wp_mail_failed', $listener );
		if ( ! $sent ) {
			Logger::error(
				'contact.mail_failed',
				array(
					'reason' => 'wp_mail',
					'error'  => $failure instanceof \WP_Error ? $failure : null,
				)
			);
		}
		return $sent;
	}

	/**
	 * Build the mode-appropriate response for a pipeline outcome.
	 *
	 * Enhanced (JS fetch) requests get the stable JSON contract
	 * { status, message } with the given HTTP code so the store can branch on
	 * status. A plain no-JS browser POST is answered with a redirect back to the
	 * referring form page carrying ?atlas-contact=<outcome>, which the pattern
	 * renders as an escaped server-side status message. All messages are generic
	 * and pre-translated; none reveals which control tripped.
	 *
	 * @param bool   $enhanced Whether the request came from the enhanced JS path.
	 * @param string $outcome  One of 'sent', 'invalid', 'error'.
	 * @param int    $status   The HTTP status code to return.
	 * @return \WP_REST_Response The response.
	 */
	private static function respond( bool $enhanced, string $outcome, int $status ): \WP_REST_Response {
		$messages = array(
			'sent'    => __( 'Thanks — your message has been sent.', 'atlas-theme' ),
			'invalid' => __( 'Please check the form and try again.', 'atlas-theme' ),
			'error'   => __( 'Something went wrong. Please try again later.', 'atlas-theme' ),
		);

		$message = isset( $messages[ $outcome ] ) ? $messages[ $outcome ] : $messages['error'];
		$state   = 'sent' === $outcome ? 'success' : 'error';

		if ( $enhanced ) {
			return new \WP_REST_Response(
				array(
					'status'  => $state,
					'message' => $message,
				),
				$status
			);
		}

		// No-JS path: redirect back to the submitting page with an outcome flag.
		$referer  = wp_get_referer();
		$redirect = $referer ? $referer : home_url( '/' );
		$redirect = add_query_arg( 'atlas-contact', $outcome, $redirect );

		$response = new \WP_REST_Response( null, 303 );
		$response->header( 'Location', $redirect );

		return $response;
	}

	/**
	 * Enqueue the contact-form script module, stylesheet, and interactivity state.
	 *
	 * Idempotent: can be safely called multiple times per request.
	 *
	 * @return void
	 */
	public static function enqueue_assets(): void {
		static $enqueued = false;
		if ( $enqueued || is_admin() ) {
			return;
		}
		$enqueued = true;

		wp_interactivity_state(
			self::STORE,
			array(
				'restUrl'  => rest_url( self::REST_NAMESPACE . self::REST_ROUTE ),
				'tokenUrl' => rest_url( self::REST_NAMESPACE . self::TOKEN_ROUTE ),
				'labels'   => array(
					'submitting'   => __( 'Sending your message…', 'atlas-theme' ),
					'success'      => __( 'Thanks — your message has been sent.', 'atlas-theme' ),
					'error'        => __( 'Something went wrong. Please try again later.', 'atlas-theme' ),
					'rateLimited'  => __( 'Too many requests. Please try again later.', 'atlas-theme' ),
					'invalid'      => __( 'Please check the form and try again.', 'atlas-theme' ),
					'nameError'    => __( 'Please enter your name.', 'atlas-theme' ),
					'emailError'   => __( 'Please enter a valid email address.', 'atlas-theme' ),
					'phoneError'   => __( 'Please enter a valid phone number (at least 7 digits).', 'atlas-theme' ),
					'messageError' => __( 'Please enter a message of at least 10 characters.', 'atlas-theme' ),
				),
			)
		);

		$asset_file = ATLAS_THEME_DIR . '/build/' . self::BUILD_SLUG . '.asset.php';
		if ( file_exists( $asset_file ) ) {
			$asset = require $asset_file;

			wp_register_script_module(
				self::MODULE_HANDLE,
				ATLAS_THEME_URI . '/build/' . self::BUILD_SLUG . '.js',
				isset( $asset['dependencies'] ) ? $asset['dependencies'] : array(),
				isset( $asset['version'] ) ? $asset['version'] : ATLAS_THEME_VERSION
			);

			wp_enqueue_script_module( self::MODULE_HANDLE );
		}

		$style_file = ATLAS_THEME_DIR . '/build/' . self::BUILD_SLUG . '.css';
		if ( file_exists( $style_file ) ) {
			wp_enqueue_style(
				self::STYLE_HANDLE,
				ATLAS_THEME_URI . '/build/' . self::BUILD_SLUG . '.css',
				array( 'atlas-theme' ),
				ATLAS_THEME_VERSION
			);
			if ( function_exists( 'wp_style_add_data' ) ) {
				wp_style_add_data( self::STYLE_HANDLE, 'path', $style_file );
			}
		}
	}

	/**
	 * Seed the Interactivity store and conditionally enqueue the built assets.
	 *
	 * Runs on wp_enqueue_scripts (front end only, guarded by is_admin()).
	 *
	 * @return void
	 */
	public static function register_assets(): void {
		if ( self::page_has_contact_form() ) {
			self::enqueue_assets();
		}
	}

	/**
	 * Late-enqueue assets if a block containing the contact form renders.
	 *
	 * Ensures FSE block templates and dynamic patterns always load assets even if
	 * page_has_contact_form() was not satisfied during wp_enqueue_scripts.
	 *
	 * @param string $block_content Rendered block markup.
	 * @param array  $block         Parsed block array.
	 * @return string Unchanged block markup.
	 */
	public static function maybe_enqueue_on_render_block( string $block_content, array $block ): string {
		unset( $block );
		if ( str_contains( $block_content, self::WRAPPER_CLASS ) ) {
			self::enqueue_assets();
		}
		return $block_content;
	}

	/**
	 * Whether the current request renders the contact-form pattern.
	 *
	 * Front-end check for contact pages and templates.
	 *
	 * @return bool True only when the contact-form wrapper or template is present.
	 */
	public static function page_has_contact_form(): bool {
		if ( is_admin() ) {
			return false;
		}

		if ( function_exists( 'is_page_template' ) && ( is_page_template( 'page-contact' ) || is_page_template( 'page-contact.html' ) ) ) {
			return true;
		}

		if ( function_exists( 'is_page' ) && is_page() ) {
			$template_slug = function_exists( 'get_page_template_slug' ) ? get_page_template_slug() : '';
			if ( 'page-contact' === $template_slug || 'page-contact.html' === $template_slug ) {
				return true;
			}
			if ( is_page( 'contact' ) || is_page( 'contact-us' ) ) {
				return true;
			}
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				if ( str_contains( $post->post_content, self::WRAPPER_CLASS )
					|| str_contains( $post->post_content, 'atlas/contact-form' )
					|| str_contains( $post->post_content, 'atlas/contact-page' ) ) {
					return true;
				}

				return self::blocks_have_contact_form( parse_blocks( $post->post_content ) );
			}
		}

		return false;
	}

	/**
	 * Recursively test parsed blocks for the contact-form wrapper class.
	 *
	 * @param array $blocks Parsed block array from parse_blocks().
	 * @return bool True when a block carries the contact-form wrapper class.
	 */
	private static function blocks_have_contact_form( array $blocks ): bool {
		foreach ( $blocks as $block ) {
			if ( isset( $block['attrs']['className'] )
				&& str_contains( (string) $block['attrs']['className'], self::WRAPPER_CLASS ) ) {
				return true;
			}

			if ( ! empty( $block['innerHTML'] )
				&& str_contains( (string) $block['innerHTML'], self::WRAPPER_CLASS ) ) {
				return true;
			}

			if ( ! empty( $block['innerBlocks'] )
				&& self::blocks_have_contact_form( $block['innerBlocks'] ) ) {
				return true;
			}
		}

		return false;
	}
}
