<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Private file reference helper.
 *
 * This does not expose files or move uploads yet. It creates and validates
 * non-public references so document/proof workflows do not store public URLs.
 *
 * @since 0.1.0
 */
class CBM_Private_Files {
	/**
	 * Private reference scheme.
	 *
	 * @var string
	 */
	const SCHEME = 'cbm-private://';

	/**
	 * Max proof upload size: 8 MB.
	 *
	 * @var int
	 */
	const MAX_UPLOAD_BYTES = 8388608;

	/**
	 * Build a private reference from a sanitized storage key.
	 *
	 * @param string $purpose Storage purpose.
	 * @param int    $owner_id Owner user ID.
	 * @param string $storage_key Provider/storage key, not a public URL.
	 * @return string|WP_Error
	 */
	public static function create_reference( $purpose, $owner_id, $storage_key ) {
		$purpose     = sanitize_key( $purpose );
		$owner_id    = absint( $owner_id );
		$storage_key = trim( sanitize_text_field( (string) $storage_key ) );

		if ( '' === $purpose || $owner_id <= 0 || '' === $storage_key || preg_match( '#^https?://#i', $storage_key ) ) {
			return new WP_Error( 'cbm_invalid_private_file', __( 'A private storage key is required.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		return self::SCHEME . $purpose . '/' . $owner_id . '/' . rawurlencode( $storage_key );
	}

	/**
	 * Store a validated proof upload in controlled local storage.
	 *
	 * Files are stored below wp-content/courierbid-private and referenced by a
	 * cbm-private:// URI. The raw path is never returned to callers.
	 *
	 * @param string              $purpose Upload purpose.
	 * @param int                 $owner_id Owner user ID.
	 * @param array<string,mixed> $file Upload file array.
	 * @param int                 $job_id Job ID.
	 * @param string              $proof_type pickup|delivery.
	 * @return string|WP_Error
	 */
	public static function store_proof_upload( $purpose, $owner_id, $file, $job_id, $proof_type ) {
		$purpose    = sanitize_key( $purpose );
		$owner_id   = absint( $owner_id );
		$job_id     = absint( $job_id );
		$proof_type = sanitize_key( $proof_type );

		if ( empty( $file ) || ! is_array( $file ) || empty( $file['tmp_name'] ) ) {
			return new WP_Error( 'cbm_missing_upload', __( 'A proof file is required.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$error = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_OK;
		if ( UPLOAD_ERR_OK !== $error ) {
			return new WP_Error( 'cbm_upload_failed', __( 'The proof file could not be uploaded.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$size = isset( $file['size'] ) ? absint( $file['size'] ) : 0;
		if ( $size <= 0 || $size > self::MAX_UPLOAD_BYTES ) {
			return new WP_Error( 'cbm_invalid_upload_size', __( 'Proof files must be between 1 byte and 8 MB.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$tmp_name = (string) $file['tmp_name'];
		if ( ! is_readable( $tmp_name ) ) {
			return new WP_Error( 'cbm_upload_unreadable', __( 'The proof file could not be read.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$filename = sanitize_file_name( (string) ( $file['name'] ?? 'proof' ) );
		$mime     = self::detect_mime_type( $tmp_name );
		$allowed  = self::allowed_proof_mime_types();
		if ( ! isset( $allowed[ $mime ] ) ) {
			return new WP_Error( 'cbm_invalid_upload_type', __( 'Proof files must be JPG, JPEG, or PNG images.', 'courierbid-marketplace' ), array( 'status' => 400 ) );
		}

		$extension = $allowed[ $mime ];
		$filename  = preg_replace( '/\.[^.]+$/', '', $filename );
		$filename  = $filename ? $filename : 'proof';
		$stored    = wp_generate_uuid4() . '-' . $filename . '.' . $extension;
		$key       = 'proofs/' . $job_id . '/' . $proof_type . '/' . $stored;
		$base_dir  = self::base_dir();
		$target_dir = $base_dir . '/proofs/' . $job_id . '/' . $proof_type;

		if ( ! wp_mkdir_p( $target_dir ) ) {
			return new WP_Error( 'cbm_private_storage_failed', __( 'Private proof storage is not available.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}
		self::protect_base_dir();

		$target = $target_dir . '/' . $stored;
		$moved  = move_uploaded_file( $tmp_name, $target );
		if ( ! $moved && defined( 'WP_CLI' ) && WP_CLI ) {
			$moved = rename( $tmp_name, $target );
		}

		if ( ! $moved ) {
			return new WP_Error( 'cbm_private_storage_failed', __( 'Could not store the proof file privately.', 'courierbid-marketplace' ), array( 'status' => 500 ) );
		}

		return self::create_reference( $purpose, $owner_id, $key );
	}

	/**
	 * Validate that a reference is private.
	 *
	 * @param string $reference File reference.
	 * @return bool
	 */
	public static function is_private_reference( $reference ) {
		return is_string( $reference ) && 0 === strpos( $reference, self::SCHEME );
	}

	/**
	 * Read a private reference for a permission-checked response.
	 *
	 * @param string $reference Private file reference.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function read_private_file( $reference ) {
		$path = self::path_from_reference( $reference );
		if ( is_wp_error( $path ) ) {
			return $path;
		}

		$contents = file_get_contents( $path );
		if ( false === $contents ) {
			return new WP_Error( 'cbm_private_file_unreadable', __( 'The private proof file could not be read.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		return array(
			'filename'       => basename( $path ),
			'mime_type'      => self::detect_mime_type( $path ),
			'size'           => filesize( $path ),
			'content_base64' => base64_encode( $contents ),
		);
	}

	/**
	 * Build private base directory.
	 *
	 * @return string
	 */
	private static function base_dir() {
		return wp_normalize_path( WP_CONTENT_DIR . '/courierbid-private' );
	}

	/**
	 * Protect the private storage directory from direct web reads where supported.
	 *
	 * @return void
	 */
	private static function protect_base_dir() {
		$base_dir = self::base_dir();
		if ( ! is_dir( $base_dir ) ) {
			return;
		}

		$index = $base_dir . '/index.php';
		if ( ! file_exists( $index ) ) {
			file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$htaccess = $base_dir . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			file_put_contents( $htaccess, "Deny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	/**
	 * Resolve private reference to a real path inside controlled storage.
	 *
	 * @param string $reference Private reference.
	 * @return string|WP_Error
	 */
	private static function path_from_reference( $reference ) {
		if ( ! self::is_private_reference( $reference ) ) {
			return new WP_Error( 'cbm_invalid_private_file', __( 'Invalid private file reference.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$relative = substr( (string) $reference, strlen( self::SCHEME ) );
		$parts    = explode( '/', $relative, 3 );
		if ( 3 !== count( $parts ) ) {
			return new WP_Error( 'cbm_invalid_private_file', __( 'Invalid private file reference.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		$key  = rawurldecode( $parts[2] );
		$key  = ltrim( wp_normalize_path( $key ), '/' );
		$path = wp_normalize_path( self::base_dir() . '/' . $key );
		$real = realpath( $path );
		$base = realpath( self::base_dir() );

		if ( ! $real || ! $base || 0 !== strpos( wp_normalize_path( $real ), wp_normalize_path( $base ) ) || ! is_file( $real ) ) {
			return new WP_Error( 'cbm_private_file_not_found', __( 'Private proof file not found.', 'courierbid-marketplace' ), array( 'status' => 404 ) );
		}

		return wp_normalize_path( $real );
	}

	/**
	 * Allowed proof image MIME types.
	 *
	 * @return array<string,string>
	 */
	private static function allowed_proof_mime_types() {
		return array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
		);
	}

	/**
	 * Detect MIME type from file contents.
	 *
	 * @param string $path File path.
	 * @return string
	 */
	private static function detect_mime_type( $path ) {
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( $finfo ) {
				$mime = finfo_file( $finfo, $path );
				finfo_close( $finfo );
				if ( is_string( $mime ) && '' !== $mime ) {
					return $mime;
				}
			}
		}

		$type = wp_check_filetype( basename( $path ) );
		return is_array( $type ) && ! empty( $type['type'] ) ? $type['type'] : 'application/octet-stream';
	}
}

