<?php
/**
 * Media module: library grid, uploads and deletion for images/documents.
 *
 * Uploads go through media_handle_upload() (wp-admin/includes/file.php + media.php),
 * after BAP_Security::validate_upload() checks the file. Only users with the
 * `bap_manage_content` capability can upload; WP upload mime restrictions apply.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Module_Media
 */
class BAP_Module_Media {

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public static function register() {
		BAP_Modules::register_post_handler( 'media_upload', array( __CLASS__, 'handle_upload' ), 'bap_manage_content' );
		BAP_Modules::register_post_handler( 'media_delete', array( __CLASS__, 'handle_delete' ), 'bap_manage_content' );
	}

	/**
	 * Query attachments.
	 *
	 * @param array $args s, type (image|file|all), paged, per.
	 * @return array{ids:int[],total:int}
	 */
	public static function query( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				's'     => '',
				'type'  => 'all',
				'paged' => 1,
				'per'   => 24,
			)
		);

		$q_args = array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => (int) $args['per'],
			'paged'          => max( 1, (int) $args['paged'] ),
			'fields'         => 'ids',
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( '' !== trim( (string) $args['s'] ) ) {
			$q_args['s'] = trim( (string) $args['s'] );
		}
		if ( 'image' === $args['type'] ) {
			$q_args['post_mime_type'] = 'image';
		} elseif ( 'file' === $args['type'] ) {
			$q_args['post_mime_type'] = array( 'application/pdf', 'application/zip', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'text/csv', 'text/plain' );
		}

		$q = new WP_Query( $q_args );

		return array(
			'ids'   => array_map( 'intval', (array) $q->posts ),
			'total' => (int) $q->found_posts,
		);
	}

	/**
	 * Handle a media upload (single or multiple files field `media_files[]`).
	 *
	 * @return void
	 */
	public static function handle_upload() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$back  = wp_get_referer() ? remove_query_arg( array( 'bap_notice', 'bap_notice_detail' ), wp_get_referer() ) : bap_url( 'media' );
		$files = isset( $_FILES['media_files'] ) ? $_FILES['media_files'] : null;
		// phpcs:enable

		if ( ! $files || empty( $files['name'] ) ) {
			bap_redirect_detail( $back, 'error_validation', 'فایلی برای بارگذاری انتخاب نشده است.' );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$names = (array) $files['name'];
		$count = count( $names );
		// Normalize the $_FILES array into individual file entries.
		$entries = array();
		foreach ( array_keys( $names ) as $i ) {
			$entries[] = array(
				'name'     => $files['name'][ $i ],
				'type'     => $files['type'][ $i ],
				'tmp_name' => $files['tmp_name'][ $i ],
				'error'    => $files['error'][ $i ],
				'size'     => $files['size'][ $i ],
			);
		}

		$uploaded = 0;
		$errors   = array();

		foreach ( $entries as $entry ) {
			$check = BAP_Security::validate_upload( $entry );
			if ( is_wp_error( $check ) ) {
				$errors[] = $entry['name'] . ': ' . $check->get_error_message();
				continue;
			}
			// Move into a per-file $_FILES structure for media_handle_upload.
			$_FILES['bap_upload_single'] = $entry;
			$attachment_id = media_handle_upload( 'bap_upload_single', 0 );
			unset( $_FILES['bap_upload_single'] );

			if ( is_wp_error( $attachment_id ) ) {
				$errors[] = $entry['name'] . ': ' . $attachment_id->get_error_message();
				continue;
			}
			$uploaded++;
			BAP_Database::log_activity(
				array(
					'action'      => 'media_upload',
					'object_type' => 'attachment',
					'object_id'   => (int) $attachment_id,
					'title'       => 'بارگذاری رسانه: ' . sanitize_file_name( $entry['name'] ),
				)
			);
		}

		if ( $uploaded > 0 && empty( $errors ) ) {
			bap_redirect_detail( $back, 'media_uploaded', sprintf( '%s فایل با موفقیت بارگذاری شد.', bap_fa_digits( $uploaded ) ) );
		}
		if ( $uploaded > 0 && ! empty( $errors ) ) {
			bap_redirect_detail( $back, 'media_uploaded', sprintf( '%s فایل بارگذاری شد؛ خطا: %s', bap_fa_digits( $uploaded ), implode( ' | ', $errors ) ) );
		}
		bap_redirect_detail( $back, 'error_generic', implode( ' | ', $errors ) );
	}

	/**
	 * Delete an attachment.
	 *
	 * @return void
	 */
	public static function handle_delete() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		$back = wp_get_referer() ? remove_query_arg( array( 'bap_notice', 'bap_notice_detail' ), wp_get_referer() ) : bap_url( 'media' );

		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			bap_redirect_notice( $back, 'error_not_found' );
		}
		$title = $post->post_title;
		$res   = wp_delete_attachment( $id, true );
		if ( ! $res ) {
			bap_redirect_notice( $back, 'error_generic' );
		}
		BAP_Database::log_activity(
			array(
				'action'      => 'media_delete',
				'object_type' => 'attachment',
				'object_id'   => $id,
				'title'       => 'حذف رسانه: ' . $title,
			)
		);
		bap_redirect_notice( $back, 'media_deleted' );
	}
}

BAP_Module_Media::register();
