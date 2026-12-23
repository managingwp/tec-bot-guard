<?php
/**
 * Bot detection and URL classification.
 *
 * @package TEC_Bot_Guard
 */

namespace TEC_Bot_Guard;

/**
 * Class Bot_Detector
 *
 * Detects known bot user-agents and classifies whether the current request
 * targets a protected (dynamic event) URL.
 */
class Bot_Detector {

	/**
	 * The current request URI.
	 *
	 * @var string
	 */
	private $request_uri;

	/**
	 * The current user-agent string.
	 *
	 * @var string
	 */
	private $user_agent;

	/**
	 * Constructor.
	 *
	 * @param string $request_uri Optional request URI. Defaults to the current request.
	 * @param string $user_agent  Optional user-agent. Defaults to the current request.
	 */
	public function __construct( $request_uri = null, $user_agent = null ) {
		$this->request_uri = null !== $request_uri ? $request_uri : $this->read_request_uri();
		$this->user_agent  = null !== $user_agent ? $user_agent : $this->read_user_agent();
	}

	/**
	 * Read the current request URI (path + query string).
	 *
	 * @return string
	 */
	private function read_request_uri() {
		if ( ! empty( $_SERVER['REQUEST_URI'] ) ) {
			return wp_unslash( $_SERVER['REQUEST_URI'] );
		}

		return '';
	}

	/**
	 * Read the current user-agent string.
	 *
	 * @return string
	 */
	private function read_user_agent() {
		if ( ! empty( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return wp_unslash( $_SERVER['HTTP_USER_AGENT'] );
		}

		return '';
	}

	/**
	 * Get the request URI.
	 *
	 * @return string
	 */
	public function get_request_uri() {
		return $this->request_uri;
	}

	/**
	 * Get the user-agent.
	 *
	 * @return string
	 */
	public function get_user_agent() {
		return $this->user_agent;
	}

	/**
	 * Whether the current user-agent is a known bot.
	 *
	 * @return bool
	 */
	public function is_bot() {
		$ua = strtolower( $this->user_agent );

		if ( '' === $ua ) {
			// No user-agent at all is suspicious (many scrapers omit it).
			return true;
		}

		$list = Settings::get( 'bot_ua_list', '' );
		$list = array_filter( array_map( 'trim', explode( "\n", $list ) ) );

		foreach ( $list as $fragment ) {
			if ( '' === $fragment ) {
				continue;
			}
			if ( false !== strpos( $ua, strtolower( $fragment ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether Googlebot is present in the user-agent.
	 *
	 * @return bool
	 */
	public function is_googlebot() {
		return false !== strpos( strtolower( $this->user_agent ), 'googlebot' );
	}

	/**
	 * Whether the current request targets a protected (dynamic event) URL.
	 *
	 * @return bool
	 */
	public function is_protected_url() {
		$patterns = Settings::get( 'protected_patterns', '' );
		$patterns = array_filter( array_map( 'trim', explode( "\n", $patterns ) ) );

		foreach ( $patterns as $pattern ) {
			if ( '' === $pattern ) {
				continue;
			}

			// Suppress warnings for malformed regex; treat as no-match.
			$matched = @preg_match( $pattern, $this->request_uri );
			if ( $matched ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the current request is an iCal / Outlook export.
	 *
	 * @return bool
	 */
	public function is_ical_export() {
		return false !== strpos( $this->request_uri, 'ical=' )
			|| false !== strpos( $this->request_uri, 'outlook-ical=' );
	}

	/**
	 * Whether the current request is a protected URL AND from a bot.
	 *
	 * @return bool
	 */
	public function should_block() {
		if ( ! $this->is_protected_url() ) {
			return false;
		}

		// Allow Googlebot if configured.
		if ( $this->is_googlebot() && Settings::get( 'allow_googlebot', false ) ) {
			return false;
		}

		return $this->is_bot();
	}
}
