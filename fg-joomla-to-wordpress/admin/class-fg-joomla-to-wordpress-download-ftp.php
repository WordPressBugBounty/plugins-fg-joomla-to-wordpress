<?php
/**
 * Download FTP module
 *
 * @link       https://www.fredericgilles.net/fg-joomla-to-wordpress/
 * @since      3.72.0
 *
 * @package    FG_Joomla_to_WordPress_Premium
 * @subpackage FG_Joomla_to_WordPress_Premium/admin
 */

if ( !class_exists('FG_Joomla_to_WordPress_Download_FTP', false) ) {

	/**
	 * Download FTP class
	 *
	 * @package    FG_Joomla_to_WordPress_Premium
	 * @subpackage FG_Joomla_to_WordPress_Premium/admin
	 * @author     Frédéric GILLES
	 */
	class FG_Joomla_to_WordPress_Download_FTP {
		
		protected $plugin;
		protected $ftp;
		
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
			return $this->login();
		}

		/**
		 * List the files in a directory
		 *
		 * @param string $directory Directory
		 * @return array List of files
		 */
		public function list_directory($directory) {
			$files = array();
			
			$full_directory = trailingslashit($this->plugin->ftp_options['basedir']) . $directory;
			
			// Security check: directories outside the FTP base directory are not listed (prevent path traversal)
			if ( $this->is_connected() && $this->is_safe_path($full_directory) ) {
				$ftp_dir_list = $this->ftp->dirlist($full_directory, false);
				if ( is_array($ftp_dir_list) ) {
					$files = array_keys($ftp_dir_list);
					sort($files, SORT_NATURAL);
				}
			}
			return $files;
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
			$path = preg_replace('#^'. preg_quote(trailingslashit($this->plugin->plugin_options['url'])) . '#', '', $path); // Remove the http and the domain
			$full_path = trailingslashit($this->plugin->ftp_options['basedir']) . $path;
			
			// Security check: directories outside the FTP base directory are not detected (prevent path traversal)
			if ( !$this->is_safe_path($full_path) ) {
				return false;
			}
			
			// Do not call WP_Filesystem on a dead connection: in PHP 8, ftp_pwd() throws a fatal
			// TypeError when given false instead of an FTP\Connection (WP_Filesystem_FTPext::cwd()).
			if ( !$this->is_connected() ) {
				return false;
			}
			
			return $this->ftp->is_dir($full_path);
		}

		/**
		 * Get the content of a file
		 *
		 * @param string $source Original filename
		 * @return string File content
		 */
		public function get_content($source) {
			$content = false;
			if ( $this->is_connected() ) {
				$filename = preg_replace('#^'. preg_quote(trailingslashit($this->plugin->plugin_options['url'])) . '#', '', $source); // Remove the http and the domain
				$filename = trailingslashit($this->plugin->ftp_options['basedir']) . $filename; // Add the FTP base directory
				
				// Security check: files outside the FTP base directory are not downloaded (prevent path traversal)
				if ( !$this->is_safe_path($filename) ) {
					trigger_error(__('File outside the FTP base directory', 'fg-joomla-to-wordpress'), E_USER_WARNING);
					return false;
				}
				
				$content = $this->ftp->get_contents($filename);
				
				// Display error
				if ( isset($this->ftp->errors->errors) && !empty($this->ftp->errors->errors) ) {
					$error_message = '';
					foreach ( $this->ftp->errors->errors as $key => $value ) {
						$error_message = "$key => " . implode("\n", $value) . "\n";
					}
					trigger_error($error_message, E_USER_WARNING);
				}
			}
			return $content;
		}
		
		/**
		 * FTP login
		 *
		 * @return bool Login successful or not
		 */
		public function login() {
			$result = false;

			if ( !empty($this->plugin->ftp_options['hostname']) && !empty($this->plugin->ftp_options['username']) && !empty($this->plugin->ftp_options['password']) ) {
				if ( !defined('FS_CONNECT_TIMEOUT') ) {
					define('FS_CONNECT_TIMEOUT', 3);
				}
				if ( $this->plugin->ftp_options['connection_type'] == 'sftp' ) {
					// SFTP
					if ( class_exists('WP_Filesystem_SSH2') ) {
						$this->ftp = new WP_Filesystem_SSH2($this->plugin->ftp_options);
					} else {
						$this->plugin->display_admin_error(__('FTP connection failed:', 'fg-joomla-to-wordpress') . ' ' . sprintf(__('(SFTP requires the <a href="%s" target="_blank">WP Filesystem SSH2</a> plugin)', 'fg-joomla-to-wordpress'), 'https://www.fredericgilles.net/wp-filesystem-ssh2/'));
						return false;
					}
				} else {
					// FTP and FTPS
					$this->ftp = new WP_Filesystem_FTPext($this->plugin->ftp_options);
					// Close the FTP connection at end of request, before WP_Filesystem_FTPext::__destruct() runs.
					// The @ operator suppresses the harmless OpenSSL warning "SSL_read on shutdown: unexpected eof"
					// emitted by ftp_close() when an FTPS server closes the connection without a TLS close_notify alert.
					// Registered here (before connect()) so the warning is also avoided when the connection test FAILS,
					// not only on success; nulling link prevents __destruct() from closing it again.
					$ftp = $this->ftp;
					register_shutdown_function(function() use ($ftp) {
						if ( isset($ftp->link) && $ftp->link ) {
							@ftp_close( $ftp->link );
							$ftp->link = null;
						}
					});
				}
				if ( $this->ftp->connect() ) {
					if ( $this->ftp->is_dir($this->plugin->ftp_options['basedir']) ) {
						// Connection successful
						$result = true;
					} else {
						$this->plugin->display_admin_error(__('FTP connection failed:', 'fg-joomla-to-wordpress') . ' ' . "Can't changedir to " . $this->plugin->ftp_options['basedir']);
					}
				} else {
					// Connection error
					$error_message = '';
					if ( isset($this->ftp->errors->errors) ) {
						$errors = $this->ftp->errors->errors;
						foreach ( $errors as $key => $value ) {
							$error_message = "$key => " . implode("\n", $value) . "\n";
						}
					}
					$this->plugin->display_admin_error(__('FTP connection failed:', 'fg-joomla-to-wordpress') . ' ' . $error_message);
				}
			}
			return $result;
		}
		
		/**
		 * Check if the FTP connection is active - Try to reconnect if this is not the case
		 * 
		 * @return bool FTP connection is active
		 */
		protected function is_connected() {
			$result = isset($this->ftp->link) && ($this->ftp->link !== false);
			if ( !$result ) {
				$result = $this->login(); // Try to reconnect
			}
			return $result;
		}
		
		/**
		 * Check if a path is located inside the FTP base directory
		 *
		 * Security check against path traversal: the "." and ".." segments are resolved and the
		 * path must never leave the base directory.
		 *
		 * @param string $path Path to check (prefixed with the FTP base directory)
		 * @return boolean Safe path?
		 */
		private function is_safe_path($path) {
			// Count the segments of the base directory
			$base_depth = 0;
			foreach ( explode('/', $this->plugin->ftp_options['basedir']) as $segment ) {
				if ( $segment !== '' && $segment !== '.' ) {
					$base_depth++;
				}
			}
			
			// Resolve the "." and ".." segments of the path
			$depth = 0;
			foreach ( explode('/', $path) as $segment ) {
				if ( $segment === '..' ) {
					$depth--;
					if ( $depth < $base_depth ) {
						return false; // The path tries to escape the base directory
					}
				} elseif ( $segment !== '' && $segment !== '.' ) {
					$depth++;
				}
			}
			
			return true;
		}
		
	}
}
