<?php
/**
 * Download File System module
 *
 * @link       https://www.fredericgilles.net/fg-joomla-to-wordpress/
 * @since      3.72.0
 *
 * @package    FG_Joomla_to_WordPress_Premium
 * @subpackage FG_Joomla_to_WordPress_Premium/admin
 */

if ( !class_exists('FG_Joomla_to_WordPress_Download_FS', false) ) {

	/**
	 * Download File System class
	 *
	 * @package    FG_Joomla_to_WordPress_Premium
	 * @subpackage FG_Joomla_to_WordPress_Premium/admin
	 * @author     Frédéric GILLES
	 */
	class FG_Joomla_to_WordPress_Download_FS {
		
		private $plugin;
		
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
			return is_dir($this->plugin->plugin_options['base_dir']);
		}

		/**
		 * List the files in a directory
		 *
		 * @param string $directory Directory
		 * @return array List of files
		 */
		public function list_directory($directory) {
			$files = array();
			$full_dir = trailingslashit($this->plugin->plugin_options['base_dir']) . $directory;
			
			// Security check: directories outside the base directory are not listed (prevent path traversal)
			if ( $this->get_real_path($full_dir) !== false && is_dir($full_dir) ) {
				$files = scandir($full_dir);
				sort($files, SORT_NATURAL);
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
			$full_path = trailingslashit($this->plugin->plugin_options['base_dir']) . $path;
			
			// Security check: directories outside the base directory are not detected (prevent path traversal)
			$real_path = $this->get_real_path($full_path);
			return $real_path !== false && is_dir($real_path);
		}

		/**
		 * Get the content of a file
		 *
		 * @param string $source Original filename
		 * @return string File content
		 */
		public function get_content($source) {
			$filename = preg_replace('#^'. preg_quote(trailingslashit($this->plugin->plugin_options['url'])) . '#', '', $source); // Remove the http and the domain
			$filename = trailingslashit($this->plugin->plugin_options['base_dir']) . $filename; // Add the base directory
			
			// Security check: the file must exist inside the base directory (prevent path traversal)
			$real_path = $this->get_real_path($filename);
			if ( $real_path === false ) {
				trigger_error(__('File not found or outside the base directory', 'fg-joomla-to-wordpress'), E_USER_WARNING);
				return false;
			}
			
			return file_get_contents($real_path);
		}
		
		/**
		 * Get the real path of a file inside the base directory
		 *
		 * Security check against path traversal: the resolved path must be the base directory
		 * itself or live inside it. Symlinks are followed, so a link pointing outside the base
		 * directory is rejected as well.
		 *
		 * @param string $path Path to resolve
		 * @return string|false Real path, or false if the path does not exist or lives outside the base directory
		 */
		private function get_real_path($path) {
			$base_dir = realpath($this->plugin->plugin_options['base_dir']);
			if ( $base_dir === false ) {
				return false; // The base directory does not exist
			}
			
			$real_path = realpath($path);
			if ( $real_path === false ) {
				return false; // The path does not exist or is not accessible
			}
			
			if ( $real_path !== $base_dir && strpos($real_path, $base_dir . '/') !== 0 ) {
				return false; // The path lives outside the base directory
			}
			
			return $real_path;
		}
		
	}
}
