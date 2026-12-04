<?php
/**
 * Handles mail queueing.
 *
 * @package Acato_Email_Essentials
 */

namespace Acato\Email_Essentials;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The Queue class.
 */
class Queue {
	const FRESH   = 0;
	const SENDING = 1;
	const SENT    = 2;
	const STALE   = 3;
	const BLOCK   = 9;

	/**
	 * Seconds a temporary attachment folder is kept after it was written, so a mail sent with a delay (by another
	 * plugin hooked into wp_mail) still finds its files.
	 */
	const ATTACHMENT_FILE_LIFETIME = 300;

	/**
	 * Name of the folder, inside the configured storage location, that holds the temporary attachment folders.
	 */
	const ATTACHMENT_FOLDER = 'mail_queue_atts';

	/**
	 * Serialized value of the attachments column after the attachment data was removed (retention).
	 */
	const ATTACHMENTS_PURGED = 'N;';

	/**
	 * Original file names of restored embeds, by temporary path.
	 *
	 * @var string[]
	 */
	private static $embed_names = [];

	/**
	 * Get singleton instance.
	 *
	 * @return Queue
	 */
	public static function instance() {
		static $instance;
		if ( ! $instance ) {
			$instance = new static();
		}

		return $instance;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;

		// No "IF NOT EXISTS": dbDelta() needs a plain CREATE TABLE to add new columns to an existing table.
		$schema = "CREATE TABLE {$wpdb->prefix}acato_email_essentials_queue (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `dt` datetime NOT NULL,
  `ip` varchar(256) NOT NULL DEFAULT '',
  `to` mediumtext NOT NULL,
  `subject` text NOT NULL,
  `message` mediumtext NOT NULL,
  `headers` mediumtext NOT NULL,
  `attachments` longtext NOT NULL,
  `embeds` longtext NOT NULL,
  `extra` longtext NOT NULL,
  `status` INT(2) NOT NULL,
  `sent` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `dt` (`dt`),
  KEY `ip` (`ip`(255))
) DEFAULT CHARSET=utf8mb4;";
		$hash   = md5( $schema );
		if ( get_option( 'acato_email_essentials_queue_revision' ) !== $hash ) {
			require_once trailingslashit( ABSPATH ) . 'wp-admin/includes/upgrade.php';
			dbDelta( $schema );

			// Only remember the revision when the table was really updated, so a failed update is retried.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- schema check.
			$columns = $wpdb->get_col( "SHOW COLUMNS FROM {$wpdb->prefix}acato_email_essentials_queue" );
			if ( ! array_diff( [ 'embeds', 'extra', 'sent' ], $columns ) ) {
				update_option( 'acato_email_essentials_queue_revision', $hash );
			}
		}

		$enabled = Plugin::get_config();
		$enabled = $enabled['enable_queue'];

		// Only queue more if enabled.

		if ( $enabled ) {
			// queue handler.
			add_filter( 'wp_mail', [ self::class, 'wp_mail' ], PHP_INT_MAX - 2000 );

			// queue display.
			add_action( 'admin_menu', [ self::class, 'admin_menu' ] );
		}

		// But always try to send a batch, in case the Queue was deactivated recently.

		// maybe send a batch.
		add_action( 'wp_footer', [ self::class, 'maybe_send_batch' ] );
		add_action( 'admin_footer', [ self::class, 'maybe_send_batch' ] );
		if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
			add_action( 'init', [ self::class, 'maybe_send_batch' ] );
		}
	}

	/**
	 * Implementation of filter wp_mail .
	 *
	 * @param array $mail_data The mail data.
	 *
	 * @return array
	 */
	public static function wp_mail( $mail_data ) {
		/**
		 * Array elements in $mail_data: .
		 *
		 * @var array $mail_data Has elements 'to', 'subject', 'message', 'headers', 'attachments'.
		 */
		if ( [] === $mail_data ) {
			return $mail_data;
		}
		if ( ! $mail_data['to'] ) {
			return $mail_data;
		}
		if ( ! $mail_data['subject'] ) {
			return $mail_data;
		}
		if ( ! $mail_data['message'] ) {
			return $mail_data;
		}

		$me = self::instance();

		global $wpdb;

		$priority = self::get_mail_priority( $mail_data );

		$skip_queue = $me->set_skip_queue();

		if ( defined( 'WP_EMAIL_ESSENTIALS_QUEUE_BYPASS' ) && true === WP_EMAIL_ESSENTIALS_QUEUE_BYPASS ) {
			$skip_queue = true;
		}
		if ( 1 === (int) $priority ) {
			$skip_queue = true;
		}
		$throttle = false;

		if ( self::throttle() ) {
			$skip_queue = false;
			$throttle   = true;
		}

		if ( ! $skip_queue ) {
			// Store the known fields in their own columns, and everything else (fields added to wp_mail in the future)
			// in the 'extra' column, so an unknown field never breaks queueing.
			$columns    = [ 'to', 'subject', 'message', 'headers', 'attachments', 'embeds' ];
			$queue_item = [];
			foreach ( $columns as $column ) {
				$queue_item[ $column ] = $mail_data[ $column ] ?? '';
			}
			$queue_item['attachments'] = self::instance()->get_attachment_data( $mail_data );
			$queue_item['embeds']      = self::instance()->get_embed_data( $mail_data );
			$queue_item['extra']       = array_diff_key( $mail_data, array_flip( $columns ) );

			$queue_item = array_map( 'serialize', $queue_item );

			$queue_item = array_merge(
				[
					'dt'     => gmdate( 'Y-m-d H:i:s' ),
					'ip'     => Plugin::server_remote_addr(),
					'status' => $throttle ? self::BLOCK : self::FRESH,
				],
				$queue_item
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table.
			$queued = $wpdb->insert( "{$wpdb->prefix}acato_email_essentials_queue", $queue_item, '%s' );
			if ( ! $queued && $throttle ) {
				// A throttled email is never sent directly, or a failing insert (for example invalid UTF-8) would bypass the throttle.
				Plugin::log_message( 'Queue: could not queue throttled email, it is NOT sent. ' . $wpdb->last_error );
				add_action( 'phpmailer_init', [ self::class, 'stop_mail' ], PHP_INT_MIN );

				return $mail_data;
			}
			if ( ! $queued ) {
				// Never lose an email: when it cannot be queued, send it right away.
				Plugin::log_message( 'Queue: could not queue email, sending it directly. ' . $wpdb->last_error );

				return $mail_data;
			}

			// do not send mail, but to prevent errors, keep the array in same.
			add_action( 'phpmailer_init', [ self::class, 'stop_mail' ], PHP_INT_MIN );
		}

		return $mail_data;
	}

	/**
	 * Memory cell: skip-queue.
	 *
	 * @param bool $_state Set the state to ...
	 *
	 * @return mixed
	 */
	private function set_skip_queue( $_state = null ) {
		static $state;
		if ( null !== $_state ) {
			$state = $_state;
		}

		return $state;
	}

	/**
	 * Are we throttling? .
	 *
	 * @return bool
	 */
	private static function throttle() {
		global $wpdb;
		$ip = Plugin::server_remote_addr();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$mails_recently_sent = $wpdb->get_var( $wpdb->prepare( "SELECT count(id) FROM {$wpdb->prefix}acato_email_essentials_queue WHERE ip = %s AND dt >= %s", $ip, gmdate( 'Y-m-d H:i:s', time() - self::get_time_window() ) ) );

		if ( $mails_recently_sent > self::get_max_count_per_time_window() ) {
			return apply_filters( 'acato_email_essentials_mail_is_throttled', true, $ip, $mails_recently_sent );
		}

		return false;
	}

	/**
	 * Get the time window to count the number of sent emails in. A larger window makes a stricter system.
	 *
	 * @return mixed|null
	 */
	public static function get_time_window() {
		$window = (int) apply_filters( 'acato_email_essentials_mail_throttle_time_window', 5 );

		return $window > 0 ? $window : 5;
	}

	/**
	 * Get the max amount of emails allowed to be sent within the time window (from the same IP). A smaller amount makes a stricter system.
	 *
	 * @return int
	 */
	public static function get_max_count_per_time_window() {
		$max = (int) apply_filters( 'acato_email_essentials_mail_throttle_max_count_per_time_window', 10 );

		return $max > 0 ? $max : 10;
	}

	/**
	 * Get the amount of emails sent in a single batch.
	 *
	 * @return int
	 */
	public static function get_batch_size() {
		$max = (int) apply_filters( 'acato_email_essentials_mail_throttle_batch_size', 25 );

		return $max > 0 ? $max : 25;
	}

	/**
	 * Get the mail priority.
	 *
	 * @param array $mail_array A wp_mail data array.
	 *
	 * @return int
	 */
	public static function get_mail_priority( $mail_array ) {
		$headers = self::processed_mail_headers( $mail_array['headers'] );

		$prio_fields = [ 'x-priority', 'x-msmail-priority', 'importance' ];
		foreach ( $prio_fields as $field ) {
			if ( isset( $headers[ $field ] ) ) {
				$value = strtolower( $headers[ $field ] );
				$prio  = strtr(
					$value,
					[
						'high'   => 1,
						'normal' => 3,
						'low'    => 5,
					]
				);
				$prio  = (int) $prio;
				if ( 0 !== $prio ) {
					return $prio;
				}
			}
		}

		return 3;
	}

	/**
	 * Get the mail headers.
	 *
	 * @param array|string $headers Raw headers.
	 *
	 * @return array Processed headers.
	 */
	public static function processed_mail_headers( $headers ) {
		if ( ! is_array( $headers ) ) {
			$headers = explode( "\n", str_replace( "\r", "\n", $headers ) );
			$headers = array_filter( $headers );
		}
		$headers_assoc = [];
		foreach ( $headers as $_key => $value ) {
			if ( is_numeric( $_key ) ) {
				[ $key, $value ] = explode( ':', $value, 2 );
				if ( '' === $value ) {
					$headers_assoc[] = $key;
				} else {
					$headers_assoc[ $key ] = $value;
				}
			} else {
				$headers_assoc[ $_key ] = $value;
			}
		}

		return array_combine( array_map( 'strtolower', array_keys( $headers_assoc ) ), array_values( $headers_assoc ) );
	}

	/**
	 * Get database-ready attachments.
	 *
	 * The attachments are stored as file name => base64 encoded contents. File names are made unique, so two
	 * attachments with the same name from different folders are both kept. Unreadable files are left out, like
	 * wp_mail() does.
	 *
	 * @param array $mail_data A wp_mail data array.
	 *
	 * @return array
	 */
	public function get_attachment_data( $mail_data ) {
		if ( ! $mail_data['attachments'] ) {
			$mail_data['attachments'] = [];
		}
		if ( ! is_array( $mail_data['attachments'] ) ) {
			$mail_data['attachments'] = [ $mail_data['attachments'] ];
		}
		$attachments = [];
		foreach ( $mail_data['attachments'] as $key => $path ) {
			$contents = self::read_file( $path );
			if ( false === $contents ) {
				continue;
			}
			// Since WordPress 6.2, a string key is the file name to use in the email.
			$filename = self::unique_filename( is_string( $key ) ? $key : basename( $path ), $attachments );
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary data in a text column.
			$attachments[ $filename ] = base64_encode( $contents );
		}

		return $attachments;
	}

	/**
	 * Read a file to queue, logging when that fails.
	 *
	 * @param string $path The path.
	 *
	 * @return string|false The contents, or false when the file cannot be read.
	 */
	private static function read_file( $path ) {
		$path     = (string) $path;
		$contents = is_file( $path ) && is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		if ( false === $contents ) {
			Plugin::log_message( 'Queue: could not read ' . $path . ', it is left out of the email.' );
		}

		return $contents;
	}

	/**
	 * Make a file name unique within a list of attachments, by adding -1, -2, etc. before the extension.
	 *
	 * @param string $filename    The file name.
	 * @param array  $attachments The file names used so far, as keys.
	 *
	 * @return string
	 */
	private static function unique_filename( $filename, $attachments ) {
		$unique = $filename;
		$info   = pathinfo( $filename );
		$suffix = isset( $info['extension'] ) ? '.' . $info['extension'] : '';
		for ( $i = 1; isset( $attachments[ $unique ] ); $i++ ) {
			$unique = $info['filename'] . '-' . $i . $suffix;
		}

		return $unique;
	}

	/**
	 * Restore attachment data for sending with wp_mail.
	 *
	 * Since WordPress 6.2 the files are written without their original name (and only with a known, safe extension,
	 * so nothing executable ends up on disk) and the original name is passed to wp_mail as key.
	 *
	 * @param array $mail_data A wp_mail data array.
	 *
	 * @return array|false The attachments for wp_mail, or false if the files could not be written.
	 */
	public function restore_attachment_data( $mail_data ) {
		global $wp_version;
		// Unserialize returns false for corrupted data, purged data is null.
		$attachments = is_array( $mail_data['attachments'] ) ? $mail_data['attachments'] : [];
		$named       = version_compare( $wp_version, '6.2', '>=' );
		$files       = $this->write_temp_files( $attachments, ! $named );
		if ( false === $files || $named ) {
			return $files;
		}

		return array_values( $files );
	}

	/**
	 * Get database-ready embeds (WordPress 6.9+).
	 *
	 * @param array $mail_data A wp_mail data array.
	 *
	 * @return array Content-ID => [ 'name' => file name, 'data' => base64 encoded contents ].
	 */
	public function get_embed_data( $mail_data ) {
		$embeds = $mail_data['embeds'] ?? [];
		if ( ! $embeds ) {
			return [];
		}
		if ( ! is_array( $embeds ) ) {
			$embeds = explode( "\n", str_replace( "\r\n", "\n", $embeds ) );
		}
		$data = [];
		foreach ( $embeds as $cid => $path ) {
			$contents = self::read_file( $path );
			if ( false === $contents ) {
				continue;
			}
			$data[ $cid ] = [
				'name' => basename( $path ),
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- binary data in a text column.
				'data' => base64_encode( $contents ),
			];
		}

		return $data;
	}

	/**
	 * Restore embed data for sending with wp_mail.
	 *
	 * The files are written without their original name; the name is restored through the wp_mail_embed_args filter,
	 * see embed_args().
	 *
	 * @param array $mail_data A wp_mail data array.
	 *
	 * @return array|false The embeds for wp_mail (Content-ID => path), or false if the files could not be written.
	 */
	public function restore_embed_data( $mail_data ) {
		$embeds = is_array( $mail_data['embeds'] ?? null ) ? $mail_data['embeds'] : [];
		$files  = $this->write_temp_files( wp_list_pluck( $embeds, 'data' ), false, wp_list_pluck( $embeds, 'name' ) );
		if ( false === $files ) {
			return false;
		}
		foreach ( $files as $cid => $path ) {
			self::$embed_names[ $path ] = sanitize_file_name( (string) ( $embeds[ $cid ]['name'] ?? '' ) );
		}

		return $files;
	}

	/**
	 * Callback for filter wp_mail_embed_args: restore the original file name and MIME type of a queued embed.
	 *
	 * @param array $args The arguments for PHPMailer::addEmbeddedImage().
	 *
	 * @return array
	 */
	public static function embed_args( $args ) {
		$name = self::$embed_names[ $args['path'] ?? '' ] ?? '';
		if ( $name ) {
			$args['name'] = $name;
			if ( ! $args['type'] ) {
				$args['type'] = wp_check_filetype( $name )['type'] ?: '';
			}
		}

		return $args;
	}

	/**
	 * Write base64 encoded file contents to a new temporary folder.
	 *
	 * Every mail gets its own folder; they are removed by cleanup_attachment_files() after ATTACHMENT_FILE_LIFETIME
	 * seconds. Files only get an extension WordPress allows for uploads (never .php and the like); call this as a
	 * logged-out user, as the allowed extensions depend on the current user.
	 *
	 * @param array      $contents   Key => base64 encoded contents.
	 * @param bool       $keep_names Use the (sanitized) keys as file names, for WordPress versions that take the attachment
	 *                               name from the file.
	 * @param array|null $names      Key => original file name, for the extension; null when the keys are the file names.
	 *
	 * @return array|false Key => path, or false if the files could not be written.
	 */
	private function write_temp_files( $contents, $keep_names = false, $names = null ) {
		if ( ! $contents ) {
			return [];
		}

		$tmp = self::get_attachment_folder();
		if ( ! $tmp ) {
			return false;
		}
		$tmp .= '/' . $this->mail_token();
		// Never use an existing folder (or link) by that name; it was not made by us.
		if ( ! mkdir( $tmp ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- WP_Filesystem may need credentials.
			return false;
		}
		// Intentionally world-writable, so the files can be maintained over SSH on hosting where the web server runs as a different user.
		chmod( $tmp, 0777 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- see above.

		$files = [];
		$used  = [];
		$index = 0;
		foreach ( $contents as $key => $data ) {
			$name = null === $names ? (string) $key : (string) ( $names[ $key ] ?? '' );
			$ext  = wp_check_filetype( $name )['ext'];
			if ( $keep_names ) {
				$file = sanitize_file_name( $name );
				if ( ! $ext ) {
					// Not an allowed type: make sure the file cannot be executed.
					$file .= '.txt';
				}
				// Unique after sanitizing, as two different names can sanitize to the same one.
				$file          = self::unique_filename( $file, $used );
				$used[ $file ] = true;
			} else {
				// Keep the extension only when it is allowed, so the MIME type, which PHPMailer derives from the file
				// on disk, stays correct.
				$file = 'file-' . ( ++$index ) . ( $ext ? '.' . $ext : '' );
			}
			$file = $tmp . '/' . $file;
			if ( ! self::write_new_file( $file, base64_decode( (string) $data ) ) ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- binary data from a text column.
				return false;
			}
			$files[ $key ] = $file;
		}

		return $files;
	}

	/**
	 * Write a file that must not exist yet, so a planted file or symbolic link is never written through.
	 *
	 * @param string $file     The path.
	 * @param string $contents The contents.
	 *
	 * @return bool
	 */
	private static function write_new_file( $file, $contents ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- WP_Filesystem has no exclusive create.
		// Mode x fails when the path exists, also when it is a (dangling) link.
		$handle = fopen( $file, 'xb' );
		if ( ! $handle ) {
			return false;
		}
		$ok = false !== fwrite( $handle, $contents );

		return fclose( $handle ) && $ok;
		// phpcs:enable WordPress.WP.AlternativeFunctions
	}

	/**
	 * Generate a unique mail token, used as folder name for the attachments of one mail.
	 *
	 * @return string 32 hexadecimal characters.
	 */
	private function mail_token() {
		// We don't care about the value, as long as it is absolutely unique.
		return md5( microtime( true ) . Plugin::server_remote_addr() . wp_rand( 0, PHP_INT_MAX ) );
	}

	/**
	 * Get the base path (the configured storage location) for temporary attachment files.
	 *
	 * @param array|null $config The plugin config, null for the current config.
	 *
	 * @return string
	 */
	public static function get_attachment_storage_base( $config = null ) {
		$config = $config ?? Plugin::get_config();
		switch ( $config['queue_attachment_storage'] ?? 'uploads' ) {
			case 'temp':
				$base = get_temp_dir();
				break;
			case 'custom':
				$base = (string) ( $config['queue_attachment_path'] ?? '' );
				break;
			default:
				$base = wp_upload_dir( null, false )['basedir'];
				break;
		}

		return untrailingslashit( $base );
	}

	/**
	 * Get (and prepare) the folder for temporary attachment files.
	 *
	 * The folder is created when missing, and gets an index.php and .htaccess against web access.
	 *
	 * @param string|null $base The storage location, null for the configured one.
	 *
	 * @return string|false The folder, or false when it cannot be used.
	 */
	public static function get_attachment_folder( $base = null ) {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- WP_Filesystem may need credentials, this runs unattended.
		if ( null === $base ) {
			$base = self::get_attachment_storage_base();
			// A fresh site may not have an uploads folder yet.
			if ( $base && 'uploads' === ( Plugin::get_config()['queue_attachment_storage'] ?? 'uploads' ) && ! is_dir( $base ) ) {
				wp_mkdir_p( $base );
			}
		}
		if ( ! $base || ! is_dir( $base ) ) {
			return false;
		}
		$folder = self::get_attachment_folder_path( $base );
		if ( ! is_dir( $folder ) && ! is_link( $folder ) ) {
			if ( ! is_writable( $base ) || ! mkdir( $folder ) ) {
				return false;
			}
			// Intentionally world-writable, see write_temp_files().
			chmod( $folder, 0777 );
		}
		if ( self::attachment_folder_problem( $folder ) || ! is_writable( $folder ) ) {
			return false;
		}

		// Protect against web access. Written when missing, regardless of the location; harmless outside the website.
		if ( ! is_file( $folder . '/index.php' ) ) {
			file_put_contents( $folder . '/index.php', "<?php\n// Silence is golden.\n" );
		}
		if ( ! is_file( $folder . '/.htaccess' ) ) {
			file_put_contents( $folder . '/.htaccess', "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n" );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions

		self::remember_attachment_folder( $folder );

		return $folder;
	}

	/**
	 * Get the path of the folder for temporary attachment files in a storage location (it may not exist yet).
	 *
	 * In the system temporary folder, which other sites on the server may share, the name is unique for this site.
	 *
	 * @param string|null $base The storage location, null for the configured one.
	 *
	 * @return string
	 */
	public static function get_attachment_folder_path( $base = null ) {
		$base = $base ?? self::get_attachment_storage_base();
		$name = self::ATTACHMENT_FOLDER;
		if ( untrailingslashit( get_temp_dir() ) === $base ) {
			$name .= '-' . substr( md5( ABSPATH . '|' . ( function_exists( 'posix_geteuid' ) ? posix_geteuid() : '' ) ), 0, 12 );
		}

		return $base . '/' . $name;
	}

	/**
	 * Check that an existing attachment folder is safe to write to and clean up.
	 *
	 * Everybody can write in the folder (see write_temp_files()), so a folder that is a symbolic link, or that was
	 * created by someone else, could make the cleanup remove files elsewhere.
	 *
	 * @param string $folder The folder.
	 *
	 * @return string Empty when the folder is fine, 'symlink' or 'owner' otherwise.
	 */
	private static function attachment_folder_problem( $folder ) {
		if ( is_link( $folder ) ) {
			return 'symlink';
		}
		// The owner of the PHP process; getmyuid() would give the owner of the script, which is not the same.
		if ( function_exists( 'posix_geteuid' ) && is_dir( $folder ) && fileowner( $folder ) !== posix_geteuid() ) {
			return 'owner';
		}

		return '';
	}

	/**
	 * Remember a folder that holds temporary attachment files, so it is cleaned up even after the storage location changed.
	 *
	 * @param string $folder The folder.
	 */
	private static function remember_attachment_folder( $folder ) {
		$folders = (array) get_option( 'acato_email_essentials_queue_attachment_folders', [] );
		if ( ! in_array( $folder, $folders, true ) ) {
			$folders[] = $folder;
			update_option( 'acato_email_essentials_queue_attachment_folders', $folders, false );
		}
	}

	/**
	 * Validate a custom storage location for temporary attachment files.
	 *
	 * @param string $path The path as entered by the admin.
	 *
	 * @return string|WP_Error The resolved path, or an error explaining why it cannot be used.
	 */
	public static function validate_attachment_storage_path( $path ) {
		$path = trim( (string) $path );
		if ( '' === $path ) {
			return new WP_Error( 'empty', __( 'No folder was entered.', 'email-essentials' ) );
		}
		if ( '/' !== substr( $path, 0, 1 ) ) {
			return new WP_Error( 'relative', __( 'The folder must be an absolute path, starting with a /.', 'email-essentials' ) );
		}
		if ( preg_match( '#(^|/)\.\.(/|$)#', $path ) ) {
			return new WP_Error( 'traversal', __( 'The folder may not contain "..".', 'email-essentials' ) );
		}
		$real = realpath( $path );
		if ( ! $real || ! is_dir( $real ) ) {
			return new WP_Error( 'missing', __( 'The folder does not exist. Please create it first.', 'email-essentials' ) );
		}
		if ( '/' === $real ) {
			return new WP_Error( 'root', __( 'The root of the file system cannot be used.', 'email-essentials' ) );
		}

		// Never inside code folders.
		$forbidden = [ ABSPATH . 'wp-admin', ABSPATH . WPINC, WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, get_theme_root() ];
		foreach ( $forbidden as $code_folder ) {
			$code_folder = realpath( $code_folder );
			if ( $code_folder && ( $real === $code_folder || 0 === strpos( $real . '/', $code_folder . '/' ) ) ) {
				// translators: %s: a path.
				return new WP_Error( 'code', sprintf( __( 'The folder may not be inside %s.', 'email-essentials' ), $code_folder ) );
			}
		}

		$folder = self::get_attachment_folder_path( $real );
		switch ( self::attachment_folder_problem( $folder ) ) {
			case 'symlink':
				// translators: %s: a path.
				return new WP_Error( 'symlink', sprintf( __( 'The folder %s is a symbolic link, which is not allowed. Please remove it.', 'email-essentials' ), $folder ) );
			case 'owner':
				// translators: %s: a path.
				return new WP_Error( 'owner', sprintf( __( 'The folder %s is not owned by the web server user. Please remove it, it will be created again.', 'email-essentials' ), $folder ) );
		}

		$folder = self::get_attachment_folder( $real );
		if ( ! $folder ) {
			// translators: %s: a path.
			return new WP_Error( 'not_writable', sprintf( __( 'The folder %s is not writable for the web server.', 'email-essentials' ), self::get_attachment_folder_path( $real ) ) );
		}

		// Write, read back and remove a probe file.
		// phpcs:disable WordPress.WP.AlternativeFunctions -- WP_Filesystem may need credentials, the probe must test plain PHP.
		$probe = $folder . '/probe-' . wp_generate_password( 12, false );
		$token = wp_generate_password( 32, false );
		$ok    = false !== file_put_contents( $probe, $token ) && file_get_contents( $probe ) === $token;
		if ( is_file( $probe ) ) {
			unlink( $probe );
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions
		if ( ! $ok ) {
			// translators: %s: a path.
			return new WP_Error( 'probe', sprintf( __( 'A test file could not be written to and read from %s.', 'email-essentials' ), $folder ) );
		}

		return $real;
	}

	/**
	 * Remove temporary attachment folders older than ATTACHMENT_FILE_LIFETIME seconds, in the current and all
	 * previously used storage locations (the uploads folder is always checked, it was the only location before).
	 *
	 * Symbolic links are never followed: everybody can write in these folders.
	 */
	public static function cleanup_attachment_files() {
		// phpcs:disable WordPress.WP.AlternativeFunctions -- WP_Filesystem may need credentials, this runs unattended.
		$folders   = (array) get_option( 'acato_email_essentials_queue_attachment_folders', [] );
		$folders[] = wp_upload_dir( null, false )['basedir'] . '/' . self::ATTACHMENT_FOLDER;
		$current   = self::get_attachment_folder_path();
		$keep      = [];
		$threshold = time() - self::ATTACHMENT_FILE_LIFETIME;

		foreach ( array_unique( $folders ) as $folder ) {
			if ( ! is_dir( $folder ) || self::attachment_folder_problem( $folder ) ) {
				continue;
			}
			$left = 0;
			foreach ( (array) scandir( $folder ) as $token ) {
				$path = "$folder/$token";
				// Only touch folders created by us; never anything else in a (custom) location.
				if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) || is_link( $path ) || ! is_dir( $path ) || self::attachment_folder_problem( $path ) ) {
					continue;
				}
				if ( filemtime( $path ) >= $threshold ) {
					++$left;
					continue;
				}
				foreach ( (array) scandir( $path ) as $file ) {
					// The folder is writable for everybody, so it could be swapped for a link at any moment: check it
					// again right before every removal, to keep that window as small as possible. A link inside is
					// removed itself, never the file it points to.
					clearstatcache();
					if ( is_link( $path ) ) {
						++$left;
						continue 2;
					}
					if ( is_link( "$path/$file" ) || is_file( "$path/$file" ) ) {
						unlink( "$path/$file" );
					}
				}
				clearstatcache();
				if ( is_link( $path ) || ! rmdir( $path ) ) {
					++$left;
				}
			}
			if ( $left || $folder === $current ) {
				$keep[] = $folder;
			}
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions

		if ( array_values( (array) get_option( 'acato_email_essentials_queue_attachment_folders', [] ) ) !== $keep ) {
			update_option( 'acato_email_essentials_queue_attachment_folders', $keep, false );
		}
	}

	/**
	 * Get the number of days the attachment data of sent emails is kept in the database.
	 *
	 * @return int
	 */
	public static function get_attachment_retention() {
		$config = Plugin::get_config();

		return max( 0, (int) $config['queue_attachment_retention'] );
	}

	/**
	 * Remove the attachment and embed data of emails sent longer ago than the retention period.
	 *
	 * @param int|null $id Only this queue item, null for all.
	 */
	public static function purge_attachment_data( $id = null ) {
		global $wpdb;
		$purged = self::ATTACHMENTS_PURGED;
		$none   = serialize( [] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- matches the stored value.
		$before = gmdate( 'Y-m-d H:i:s', time() - self::get_attachment_retention() * DAY_IN_SECONDS );

		// Items without attachments or embeds are left alone, so they can still be resent. Items sent before the sent
		// column existed only have their queue time.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, must not be cached.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}acato_email_essentials_queue
				SET attachments = IF( attachments IN ( %s, %s, '' ), attachments, %s ),
					embeds = IF( embeds IN ( %s, %s, '' ), embeds, %s )
				WHERE status = %d AND COALESCE( sent, dt ) <= %s AND ( 0 = %d OR id = %d )
					AND ( attachments NOT IN ( %s, %s, '' ) OR embeds NOT IN ( %s, %s, '' ) )",
				$purged,
				$none,
				$purged,
				$purged,
				$none,
				$purged,
				self::SENT,
				$before,
				(int) $id,
				(int) $id,
				$purged,
				$none,
				$purged,
				$none
			)
		);
	}

	/**
	 * Has the attachment or embed data of a queue item been removed (retention)?
	 *
	 * @param int $mail_id The queued item ID.
	 *
	 * @return bool
	 */
	public static function attachments_purged( $mail_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, must not be cached.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT attachments, embeds FROM {$wpdb->prefix}acato_email_essentials_queue WHERE id = %d", $mail_id ) );

		return $row && ( self::ATTACHMENTS_PURGED === $row->attachments || self::ATTACHMENTS_PURGED === $row->embeds );
	}

	/**
	 * Scheduled task.
	 */
	public static function scheduled_task() {
		self::send_batch();
	}

	/**
	 * Send a single queued email.
	 */
	public static function send_one_email() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}acato_email_essentials_queue WHERE status = %d ORDER BY dt ASC", self::FRESH ) );
		self::send_now( $id );
	}

	/**
	 * Send a batch, at most once a minute, then clean up temporary files and purge old attachment data.
	 *
	 * Runs on wp_footer, admin_footer and (during cron) init.
	 */
	public static function maybe_send_batch() {
		global $wpdb;
		$option = 'acato_email_essentials_last_batch_sent';
		$last   = get_option( $option, false );
		if ( false === $last ) {
			// The atomic claim below needs an existing row.
			add_option( $option, '0' );
			$last = '0';
		}
		$now = gmdate( 'YmdHi' );
		if ( $last >= $now ) {
			return;
		}
		// Claim this minute atomically, so parallel requests do not send the same batch twice.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic claim, not possible with the options API.
		$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value < %s", $now, $option, $now ) );
		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		if ( 1 !== $claimed ) {
			return;
		}

		self::send_batch();

		self::cleanup_attachment_files();
		if ( ! get_transient( 'acato_email_essentials_queue_purge' ) ) {
			set_transient( 'acato_email_essentials_queue_purge', 1, HOUR_IN_SECONDS );
			self::purge_attachment_data();
		}
	}

	/**
	 * Send a batch of emails.
	 */
	public static function send_batch() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}acato_email_essentials_queue WHERE status = %d ORDER BY dt ASC LIMIT %d", self::FRESH, self::get_batch_size() ) );
		foreach ( $ids as $id ) {
			self::send_now( $id );
		}
	}

	/**
	 * Send a specific email now.
	 *
	 * @param int $id The id of the item to send.
	 */
	public static function send_now( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$mail_data = $wpdb->get_row( $wpdb->prepare( "SELECT `to`, `subject`, `message`, `headers`, `attachments`, `embeds`, `extra` FROM {$wpdb->prefix}acato_email_essentials_queue WHERE id = %d", $id ), ARRAY_A );
		// The item may have been removed in the meantime, for example by a parallel queue run.
		if ( ! is_array( $mail_data ) ) {
			return;
		}
		// Claim the item atomically, so parallel queue runs do not send it twice.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic claim on a custom table.
		$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}acato_email_essentials_queue SET status = %d WHERE id = %d AND status = %d", self::SENDING, $id, self::FRESH ) );
		if ( 1 !== $claimed ) {
			return;
		}
		if ( self::ATTACHMENTS_PURGED === $mail_data['attachments'] || self::ATTACHMENTS_PURGED === $mail_data['embeds'] ) {
			// Never send without the attachments that were removed after the retention period.
			self::set_status( $id, self::STALE );

			return;
		}
		// Items queued before the embeds and extra columns existed have empty values there.
		$mail_data = array_map( 'maybe_unserialize', $mail_data );

		// Restore fields that have no column of their own.
		$extra         = is_array( $mail_data['extra'] ) ? $mail_data['extra'] : [];
		$restore_extra = static function ( $atts ) use ( $extra ) {
			return $atts + $extra;
		};

		// Send as a logged-out user: the batch runs in the request of whoever visits the site (possibly an administrator),
		// and shortcodes or filters must not run with that user's identity. This also makes the allowed attachment
		// extensions independent of that user.
		$current_user_id = get_current_user_id();
		wp_set_current_user( 0 );
		$result = false;

		try {
			$attachments = self::instance()->restore_attachment_data( $mail_data );
			$embeds      = self::instance()->restore_embed_data( $mail_data );
			if ( false === $attachments || false === $embeds ) {
				// Do not send without the attachments; the item can be retried from the queue screen.
				return;
			}

			add_filter( 'wp_mail', $restore_extra, PHP_INT_MIN );
			add_filter( 'wp_mail_embed_args', [ self::class, 'embed_args' ] );
			self::instance()->set_skip_queue( true );

			$result = wp_mail( $mail_data['to'], $mail_data['subject'], $mail_data['message'], $mail_data['headers'], $attachments, $embeds );
		} finally {
			// Also when a filter throws, so the rest of the request is not affected.
			self::instance()->set_skip_queue( false );
			remove_filter( 'wp_mail', $restore_extra, PHP_INT_MIN );
			remove_filter( 'wp_mail_embed_args', [ self::class, 'embed_args' ] );
			self::$embed_names = [];
			wp_set_current_user( $current_user_id );

			self::set_status( $id, $result ? self::SENT : self::STALE );
		}
		if ( $result ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table.
			$wpdb->update( "{$wpdb->prefix}acato_email_essentials_queue", [ 'sent' => gmdate( 'Y-m-d H:i:s' ) ], [ 'id' => $id ] );
		}

		if ( $result && 0 === self::get_attachment_retention() ) {
			self::purge_attachment_data( $id );
		}
	}

	/**
	 * Queue a sent email again, unless its attachment data was removed (retention).
	 *
	 * One atomic query, so a purge running at the same time cannot remove the attachments in between.
	 *
	 * @param int $mail_id The queued item ID.
	 *
	 * @return bool True when the email was queued again.
	 */
	public static function resend( $mail_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic update on a custom table.
		return 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}acato_email_essentials_queue SET status = %d WHERE id = %d AND status = %d AND attachments <> %s AND embeds <> %s", self::FRESH, $mail_id, self::SENT, self::ATTACHMENTS_PURGED, self::ATTACHMENTS_PURGED ) );
	}

	/**
	 * Get the status of a queue item.
	 *
	 * @param int $mail_id The queued item ID.
	 *
	 * @return int|null The status, or null if the item does not exist.
	 */
	public static function get_status( $mail_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}acato_email_essentials_queue WHERE id = %d", $mail_id ) );

		return null === $status ? null : (int) $status;
	}

	/**
	 * Set the status of a queue item.
	 *
	 * @param int $mail_id The queued item ID.
	 * @param int $status  The status to compare to.
	 */
	public static function is_status( $mail_id, $status ) {
		return self::get_status( $mail_id ) === $status;
	}

	/**
	 * Set the status of a queue item.
	 *
	 * @param int $mail_id The queued item ID.
	 * @param int $status  The new status.
	 */
	private static function set_status( $mail_id, $status ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update( "{$wpdb->prefix}acato_email_essentials_queue", [ 'status' => $status ], [ 'id' => $mail_id ] );
	}

	/**
	 * When needed, this callback overwrites the passed phpMailer object with a non-sending one.
	 *
	 * @param EEMailer $phpmailer The mailer object.
	 */
	public static function stop_mail( &$phpmailer ) {
		remove_action( 'phpmailer_init', [ self::class, 'stop_mail' ], PHP_INT_MIN );
		$phpmailer = new Fake_Sender();
	}

	/**
	 * Callback for admin_menu action.
	 */
	public static function admin_menu() {
		// Set an indicator in the menu for the amount of emails in the queue.
		$count = self::get_queue_count();
		if ( $count > 0 ) {
			$count = sprintf( '<span title="" class="update-plugins count-%1$d"><span class="update-count">%1$d</span></span>', $count );
		} else {
			$count = '';
		}

		add_submenu_page(
			'acato-email-essentials',
			Plugin::plugin_data()['Name'] . ' - ' . __( 'Email Throttling', 'email-essentials' ),
			__( 'Email Throttling', 'email-essentials' ) . $count,
			'manage_options',
			'acato-email-essentials/queue',
			[ self::class, 'admin_interface' ]
		);
	}

	/**
	 * The admin interface.
	 */
	public static function admin_interface() {
		Plugin::view( 'admin-queue' );
	}

	/**
	 * Get mail queue count.
	 */
	public static function get_queue_count() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_var( $wpdb->prepare( "SELECT count(id) FROM {$wpdb->prefix}acato_email_essentials_queue WHERE status = %d", self::FRESH ) );
	}
}
