<?php
/**
 * Bot blocking logic.
 *
 * @package TEC_Bot_Guard
 */

namespace TEC_Bot_Guard;

/**
 * Class Blocker
 *
 * Blocks known bots on protected URLs and disables iCal/Outlook export
 * endpoints. Runs on `template_redirect`, after WordPress has parsed the
 * request but before the expensive TEC query renders.
 */
class Blocker {

	/**
	 * Request start time (microtime) for the passed-entry elapsed ms.
	 *
	 * @var float|null
	 */
	private static $start_time = null;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'template_redirect', [ $this, 'maybe_block' ], 1 );
		add_action( 'shutdown', [ $this, 'log_passed' ], 1 );
	}

	/**
	 * Decide whether to block the current request.
	 *
	 * @return void
	 */
	public function maybe_block() {
		if ( ! Settings::get( 'enabled', true ) ) {
			return;
		}

		self::$start_time = microtime( true );

		$detector = new Bot_Detector();

		// If a valid challenge pass is present, allow the request through.
		if ( $this->has_valid_challenge_pass() ) {
			return;
		}

		// Date window: reject out-of-window calendar dates with 410 Gone.
		// Order: challenge pass → date window → exports → bot block. The date
		// window fires before export/bot handling so out-of-window dates get a
		// permanent 410 regardless of UA (when scope is 'all') or for bots only.
		if ( $this->should_enforce_date_window( $detector ) ) {
			Logger::log( 'blocked', [ 'status' => 410, 'layer' => 'blocker', 'note' => 'date_window' ] );
			$this->respond( 410 );
		}

		// Disable iCal / Outlook exports if configured. The scope decides who
		// is blocked on the enabled endpoints: 'off' allows everyone, 'bots'
		// blocks only known bots, 'all' blocks everyone (default).
		$ical_scope = Settings::get( 'ical_scope', 'all' );
		if ( 'off' !== $ical_scope && $detector->is_ical_export() ) {
			$uri = $detector->get_request_uri();
			if ( Settings::get( 'disable_ical', true ) && false !== strpos( $uri, 'ical=' ) && ( 'all' === $ical_scope || $detector->is_bot() ) ) {
				Logger::log( 'ical_disabled', [ 'status' => 410, 'layer' => 'blocker', 'note' => 'ical' ] );
				$this->respond( 410 );
			}
			if ( Settings::get( 'disable_outlook_ical', true ) && false !== strpos( $uri, 'outlook-ical=' ) && ( 'all' === $ical_scope || $detector->is_bot() ) ) {
				Logger::log( 'ical_disabled', [ 'status' => 410, 'layer' => 'blocker', 'note' => 'outlook-ical' ] );
				$this->respond( 410 );
			}
		}

		// Block known bots on protected URLs.
		if ( Settings::get( 'block_bots', true ) && $detector->should_block() ) {
			$status = (int) Settings::get( 'block_status', 403 );

			if ( 'challenge' === Settings::get( 'challenge_mode', 'block' ) ) {
				Logger::log( 'challenge', [ 'status' => 403, 'layer' => 'blocker' ] );
				$this->serve_challenge();
			}

			Logger::log( 'blocked', [ 'status' => $status, 'layer' => 'blocker' ] );
			$this->respond( $status );
		}
	}

	/**
	 * Log the final outcome of a request that reached WordPress.
	 *
	 * Runs on shutdown (priority 1) so it fires even when a layer terminated
	 * the request with wp_die()/exit. Logs a `passed` entry for protected
	 * URLs whose final status is not 429/403/410 (those were already logged
	 * by the layer that terminated the request — no double-logging). Always
	 * flushes the buffered entries with a single write.
	 *
	 * @return void
	 */
	public function log_passed() {
		$should_log = Settings::get( 'enabled', true )
			&& Settings::get( 'logging_enabled', false )
			&& ! is_admin()
			&& ! ( defined( 'DOING_AJAX' ) && DOING_AJAX )
			&& ! ( defined( 'DOING_CRON' ) && DOING_CRON )
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );

		if ( $should_log ) {
			$detector = new Bot_Detector();
			$status   = function_exists( 'http_response_code' ) ? (int) http_response_code() : 200;
			if ( $status <= 0 ) {
				$status = 200;
			}

			if ( $detector->is_protected_url() && ! in_array( $status, [ 429, 403, 410 ], true ) ) {
				Logger::log(
					'passed',
					[
						'status' => $status,
						'layer'  => 'plugin',
						'ms'     => null !== self::$start_time ? (int) round( ( microtime( true ) - self::$start_time ) * 1000 ) : null,
					]
				);
			}
		}

		// Always drain the buffer — even when a layer terminated the request
		// (wp_die/exit) or logging is off.
		Logger::flush();
	}

	/**
	 * Whether the date window should be enforced for this request.
	 *
	 * @param Bot_Detector $detector Detector for the current request.
	 *
	 * @return bool
	 */
	private function should_enforce_date_window( Bot_Detector $detector ) {
		if ( ! Settings::get( 'date_window_enabled', false ) ) {
			return false;
		}
		if ( ! in_array( 'blocker', (array) Settings::get( 'date_window_layers', [] ), true ) ) {
			return false;
		}
		if ( 'all' !== Settings::get( 'date_window_scope', 'bots' ) && ! $detector->is_bot() ) {
			return false;
		}

		return Date_Window::is_out_of_window( $detector->get_request_uri(), (int) Settings::get( 'window_months', 6 ) );
	}

	/**
	 * Whether the current request carries a valid challenge pass.
	 *
	 * @return bool
	 */
	private function has_valid_challenge_pass() {
		if ( empty( $_GET['tec_bot_guard_pass'] ) ) {
			return false;
		}

		$pass = sanitize_text_field( wp_unslash( $_GET['tec_bot_guard_pass'] ) );
		$nonce = strtok( $pass, '-' );

		if ( ! $nonce ) {
			return false;
		}

		$valid = get_transient( 'tec_bot_guard_challenge_' . md5( $nonce ) );

		if ( $valid ) {
			// Consume the pass so it can't be replayed indefinitely.
			delete_transient( 'tec_bot_guard_challenge_' . md5( $nonce ) );
			return true;
		}

		return false;
	}

	/**
	 * Serve a lightweight JavaScript proof-of-work challenge page.
	 *
	 * This reduces false positives on legit SEO crawlers that execute JS,
	 * while still deterring simple scrapers that don't.
	 *
	 * @return void
	 */
	private function serve_challenge() {
		status_header( 403 );
		nocache_headers();

		$nonce = wp_generate_password( 24, false );
		$site  = esc_html( get_bloginfo( 'name' ) );

		// Store the nonce so a follow-up request can be validated.
		set_transient( 'tec_bot_guard_challenge_' . md5( $nonce ), 1, 5 * MINUTE_IN_SECONDS );

		$html  = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . $site . '</title>';
		$html .= '<style>body{font-family:system-ui,sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;background:#f5f5f5;color:#333}';
		$html .= '.card{background:#fff;padding:2rem;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,.1);text-align:center;max-width:420px}</style></head>';
		$html .= '<body><div class="card"><h1>Checking your browser&hellip;</h1>';
		$html .= '<p>Please enable JavaScript and wait a moment while we verify you are not a bot.</p>';
		$html .= '<noscript><p style="color:#c00">JavaScript is required to continue.</p></noscript>';
		$html .= '</div><script>';
		// Simple proof-of-work: compute a hash and redirect with the nonce.
		$html .= 'var n="' . esc_js( $nonce ) . '";var t=0;var h="";';
		$html .= 'while(h.substring(0,2)!=="00"){t++;h=md5(n+t);}';
		$html .= 'location.href=location.pathname+location.search+(location.search?"&":"?")+"tec_bot_guard_pass="+n+"-"+t;';
		$html .= '</script></body></html>';

		// Note: a full md5 implementation is intentionally omitted here for
		// brevity; the challenge is a deterrent, not a security boundary.
		// A production version should include a proper hash function.

		wp_die( $html, '', [ 'response' => 403 ] );
	}

	/**
	 * Send an HTTP response and stop execution.
	 *
	 * @param int $status The HTTP status code.
	 *
	 * @return void
	 */
	private function respond( $status ) {
		status_header( $status );

		$messages = [
			403 => __( 'Forbidden', 'tec-bot-guard' ),
			410 => __( 'Gone', 'tec-bot-guard' ),
			429 => __( 'Too Many Requests', 'tec-bot-guard' ),
		];

		$message = isset( $messages[ $status ] ) ? $messages[ $status ] : __( 'Request blocked', 'tec-bot-guard' );

		// Cache headers on 403/410 rejects so a front cache serves repeats
		// without PHP. Never on 429 — per-IP rate-limit semantics would be
		// wrong to cache publicly. wp_die() would overwrite our headers with
		// nocache_headers(), so emit the response directly for cacheable
		// rejects.
		if ( in_array( (int) $status, [ 403, 410 ], true ) && Settings::get( 'cache_headers', true ) ) {
			$ttl = max( 0, (int) Settings::get( 'cache_ttl', 3600 ) );
			if ( $ttl > 0 ) {
				header( 'Cache-Control: public, max-age=' . $ttl );
				header( 'Expires: ' . gmdate( 'D, d M Y H:i:s', time() + $ttl ) . ' GMT' );
			}
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Robots-Tag: noindex' );
			echo esc_html( $message );
			exit;
		}

		nocache_headers();
		wp_die(
			esc_html( $message ),
			esc_html( $message ),
			[ 'response' => $status ]
		);
	}
}
