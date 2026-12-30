<?php
/**
 * Download HTTP module
 *
 * @link       https://www.fredericgilles.net/fg-joomla-to-wordpress/
 * @since      3.72.0
 *
 * @package    FG_Joomla_to_WordPress_Premium
 * @subpackage FG_Joomla_to_WordPress_Premium/admin
 */

if ( !class_exists('FG_Joomla_to_WordPress_Download_HTTP', false) ) {

	/**
	 * Download HTTP class
	 *
	 * @package    FG_Joomla_to_WordPress_Premium
	 * @subpackage FG_Joomla_to_WordPress_Premium/admin
	 * @author     Frédéric GILLES
	 */
	class FG_Joomla_to_WordPress_Download_HTTP {
		
		private $plugin;
		const USER_AGENT = 'Mozilla/5.0 AppleWebKit (KHTML, like Gecko) Chrome/ Safari/'; // the default "WordPress..." user agent is rejected with some NGINX config
		
		/**
		 * Initialize the class and set its properties.
		 *
		 * @param object $plugin Admin plugin
		 */
		public function __construct($plugin) {

			$this->plugin = $plugin;
		}
		
		/**
		 * Test connection
		 *
		 * @return bool Connection successful or not
		 */
		public function test_connection() {
			// Security check (SSRF): only fetch valid URLs (HTTP and HTTPS protocols)
			if ( !$this->is_valid_url($this->plugin->plugin_options['url']) ) {
				trigger_error(__('Invalid URL: only HTTP and HTTPS protocols are supported', 'fg-joomla-to-wordpress'), E_USER_WARNING);
				return false;
			}
			
			$response = wp_remote_get($this->plugin->plugin_options['url'], array(
				'timeout'		=> $this->plugin->plugin_options['timeout'],
				'sslverify'		=> true,
				'user-agent'	=> self::USER_AGENT, 
			)); // Uses WordPress HTTP API
			
			return !is_wp_error($response) && ($response['response']['code'] == 200);
		}

		/**
		 * List the files in a directory
		 *
		 * @param string $directory Directory
		 * @return array List of files
		 */
		public function list_directory($directory) {
			// Not implemented in HTTP
			return array();
		}

		/**
		 * Is the path a directory?
		 * 
		 * @since 3.74.0
		 * 
		 * @param string $path Path
		 * @return boolean
		 */
		public function is_dir($path) {
			// Not implemented in HTTP
			return false;
		}

		/**
		 * Get the content of a file
		 *
		 * @param string $source Original filename
		 * @return string File content
		 */
		public function get_content($source) {
			$content = false;
			
			// Security check (SSRF): only download valid URLs (external host or the Joomla site's one)
			if ( !$this->is_valid_url($source) ) {
				trigger_error(__('Invalid URL', 'fg-joomla-to-wordpress'), E_USER_WARNING);
				return false;
			}
			
			$source = str_replace(" ", "%20", $source); // for filenames with spaces
			$source = str_replace("&amp;", "&", $source); // for filenames with &

			$response = wp_remote_get($source, array(
				'timeout'		=> $this->plugin->plugin_options['timeout'],
				'sslverify'		=> true,
				'user-agent'	=> self::USER_AGENT,
			)); // Uses WordPress HTTP API
			
			if ( is_wp_error($response) ) {
				trigger_error($response->get_error_message(), E_USER_WARNING);
			} elseif ( $response['response']['code'] != 200 ) {
				trigger_error($response['response']['message'], E_USER_WARNING);
			} else {
				$content_type = wp_remote_retrieve_header($response, 'content-type');
				if ( is_array($content_type) ) { // multiple headers with the same name
					$content_type = implode(' ', $content_type);
				}
				if ( preg_match('/^text/', $content_type) ) {
					// Not a media
					trigger_error('Not a media', E_USER_WARNING);
				} else {
					$content = wp_remote_retrieve_body($response);
				}
			}
			return $content;
		}
		
		/**
		 * Check if a URL can be downloaded (security check against SSRF)
		 *
		 * Only the HTTP and HTTPS protocols are supported, and the host must either be a valid
		 * external host (checked by WordPress core, which blocks private and reserved IP ranges)
		 * or belong to the configured Joomla site.
		 *
		 * @param string $url URL to check
		 * @return boolean Valid URL?
		 */
		private function is_valid_url($url) {
			$scheme = parse_url($url, PHP_URL_SCHEME);
			if ( empty($scheme) || !in_array(strtolower($scheme), array('http', 'https'), true) ) {
				return false; // Only HTTP and HTTPS protocols are supported
			}
			
			if ( wp_http_validate_url($url) ) {
				return true; // Valid external host
			}
			
			// Otherwise, allow only URLs hosted on the configured Joomla site (LAN or staging sources)
			$parsed = parse_url($url);
			if ( !is_array($parsed) || empty($parsed['host']) || isset($parsed['user']) || isset($parsed['pass']) ) {
				return false; // Missing host or embedded credentials
			}
			
			$site = parse_url(trailingslashit($this->plugin->plugin_options['url']));
			if ( !is_array($site) || empty($site['host']) ) {
				return false; // The configured Joomla site URL has no valid host
			}
			
			// The host and the port must match the configured Joomla site
			$site_port = isset($site['port'])? strval($site['port']) : '';
			$parsed_port = isset($parsed['port'])? strval($parsed['port']) : '';
			
			return strtolower($site['host']) === strtolower($parsed['host']) && $site_port === $parsed_port;
		}
		
	}
}
