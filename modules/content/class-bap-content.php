<?php
/**
 * Content module: blog posts, pages, post categories and comment moderation.
 *
 * Standard WordPress APIs: WP_Query, wp_insert_post / wp_update_post, wp_trash_post,
 * wp_set_object_terms, wp_update_comment. Editors use the WP classic editor
 * (wp_editor) so TinyMCE/media buttons work exactly as in wp-admin.
 *
 * @package BagheriAdminPanel
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class BAP_Module_Content
 */
class BAP_Module_Content {

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public static function register() {
		BAP_Modules::register_post_handler( 'content_save', array( __CLASS__, 'handle_save' ), 'bap_manage_content' );
		BAP_Modules::register_post_handler( 'content_trash', array( __CLASS__, 'handle_trash' ), 'bap_manage_content' );
		BAP_Modules::register_post_handler( 'content_restore', array( __CLASS__, 'handle_restore' ), 'bap_manage_content' );
		BAP_Modules::register_post_handler( 'content_delete', array( __CLASS__, 'handle_delete' ), 'bap_manage_content' );
		BAP_Modules::register_post_handler( 'content_term_save', array( __CLASS__, 'handle_term_save' ), 'bap_manage_content' );
		BAP_Modules::register_post_handler( 'content_term_delete', array( __CLASS__, 'handle_term_delete' ), 'bap_manage_content' );
		BAP_Modules::register_post_handler( 'comment_moderate', array( __CLASS__, 'handle_comment_moderate' ), 'bap_manage_content' );
	}

	/**
	 * Enqueue editor + media assets on the content editor screen.
	 *
	 * @return void
	 */
	public static function enqueue_editor_assets() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing check.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'bagheri-content-edit' !== $page ) {
			return;
		}
		wp_enqueue_media();
		if ( function_exists( 'wp_enqueue_editor' ) ) {
			wp_enqueue_editor();
		}
	}

	/**
	 * Content list query (posts or pages).
	 *
	 * @param array $args type (post|page), s, status (all|publish|draft|pending|private|trash), cat, paged, per.
	 * @return array{posts:WP_Post[],total:int}
	 */
	public static function query( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'type'   => 'post',
				's'      => '',
				'status' => 'all',
				'cat'    => 0,
				'paged'  => 1,
				'per'    => 20,
			)
		);

		$type = in_array( $args['type'], array( 'post', 'page' ), true ) ? $args['type'] : 'post';

		$statuses = array(
			'all'     => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'publish' => array( 'publish' ),
			'draft'   => array( 'draft' ),
			'pending' => array( 'pending' ),
			'private' => array( 'private' ),
			'trash'   => array( 'trash' ),
		);
		$post_status = isset( $statuses[ $args['status'] ] ) ? $statuses[ $args['status'] ] : $statuses['all'];

		$q_args = array(
			'post_type'      => $type,
			'post_status'    => $post_status,
			'posts_per_page' => (int) $args['per'],
			'paged'          => max( 1, (int) $args['paged'] ),
			's'              => trim( (string) $args['s'] ),
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( 'post' === $type && (int) $args['cat'] > 0 ) {
			$q_args['cat'] = (int) $args['cat'];
		}

		$q = new WP_Query( $q_args );

		return array( 'posts' => $q->posts, 'total' => (int) $q->found_posts );
	}

	/**
	 * Save (create or update) a post or page.
	 *
	 * @return void
	 */
	public static function handle_save() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$post = wp_unslash( $_POST );

		$post_id   = isset( $post['post_id'] ) ? absint( $post['post_id'] ) : 0;
		$type      = isset( $post['post_type'] ) ? sanitize_key( $post['post_type'] ) : 'post';
		$type      = in_array( $type, array( 'post', 'page' ), true ) ? $type : 'post';
		$title     = isset( $post['title'] ) ? sanitize_text_field( (string) $post['title'] ) : '';
		$content   = isset( $post['content'] ) ? wp_kses_post( (string) $post['content'] ) : '';
		$excerpt   = isset( $post['excerpt'] ) ? sanitize_textarea_field( (string) $post['excerpt'] ) : '';
		$status    = isset( $post['status'] ) ? sanitize_key( $post['status'] ) : 'draft';
		$slug      = isset( $post['slug'] ) ? sanitize_title( (string) $post['slug'] ) : '';
		$cat_ids   = isset( $post['cats'] ) ? array_values( array_filter( array_map( 'absint', (array) $post['cats'] ) ) ) : array();
		$tags      = isset( $post['tags'] ) ? sanitize_text_field( (string) $post['tags'] ) : '';
		$image_id  = isset( $post['image_id'] ) ? absint( $post['image_id'] ) : 0;
		$comment_status = isset( $post['comment_status'] ) && 'closed' === $post['comment_status'] ? 'closed' : 'open';

		$back = $post_id ? bap_url( 'content-edit', array( 'id' => $post_id ) ) : bap_url( 'content-edit', array( 'type' => $type ) );

		if ( '' === $title && '' === trim( wp_strip_all_tags( $content ) ) ) {
			bap_redirect_detail( $back, 'error_validation', 'عنوان یا متن محتوا را وارد کنید.' );
		}

		$valid_statuses = array( 'publish', 'draft', 'pending', 'private', 'future' );
		if ( ! in_array( $status, $valid_statuses, true ) ) {
			$status = 'draft';
		}

		$postarr = array(
			'post_title'     => $title,
			'post_content'   => $content,
			'post_excerpt'   => $excerpt,
			'post_status'    => $status,
			'post_type'      => $type,
			'comment_status' => $comment_status,
		);
		if ( '' !== $slug ) {
			$postarr['post_name'] = $slug;
		}
		if ( isset( $post['post_date'] ) && $post['post_date'] ) {
			$local_date = bap_sanitize_date( $post['post_date'] );
			$local_time = isset( $post['post_time'] ) ? sanitize_text_field( (string) $post['post_time'] ) : '00:00';
			if ( $local_date ) {
				$ts = bap_local_to_ts( $local_date . ' ' . $local_time );
				if ( $ts ) {
					$postarr['post_date']     = wp_date( 'Y-m-d H:i:s', $ts );
					$postarr['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $ts );
					if ( 'publish' !== $status && $ts > time() ) {
						$postarr['post_status'] = 'future';
					}
				}
			}
		}

		$is_new = ! $post_id;
		if ( $post_id ) {
			$existing = get_post( $post_id );
			if ( ! $existing || ! in_array( $existing->post_type, array( 'post', 'page' ), true ) ) {
				bap_redirect_notice( bap_url( 'content' ), 'error_not_found' );
			}
			$postarr['ID'] = $post_id;
			$before = array(
				'title'  => $existing->post_title,
				'status' => $existing->post_status,
			);
			$post_id = wp_update_post( $postarr, true );
			if ( is_wp_error( $post_id ) ) {
				bap_redirect_detail( $back, 'error_validation', $post_id->get_error_message() );
			}
		} else {
			$post_id = wp_insert_post( $postarr, true );
			if ( is_wp_error( $post_id ) ) {
				bap_redirect_detail( $back, 'error_validation', $post_id->get_error_message() );
			}
		}

		// Categories (posts only; pages don't have categories).
		if ( 'post' === $type ) {
			wp_set_post_categories( $post_id, $cat_ids );
		}

		// Tags (posts only).
		if ( 'post' === $type ) {
			$tag_list = array_values( array_filter( array_map( 'trim', explode( ',', str_replace( '،', ',', $tags ) ) ) ) );
			wp_set_post_tags( $post_id, $tag_list, false );
		}

		// Featured image.
		if ( $image_id ) {
			set_post_thumbnail( $post_id, $image_id );
		} else {
			delete_post_thumbnail( $post_id );
		}

		$saved = get_post( $post_id );
		BAP_Database::log_activity(
			array(
				'action'      => $is_new ? 'content_create' : 'content_update',
				'object_type' => $type,
				'object_id'   => $post_id,
				'title'       => ( $is_new ? 'ایجاد ' . ( 'page' === $type ? 'برگه' : 'نوشته' ) . ': ' : 'ویرایش ' . ( 'page' === $type ? 'برگه' : 'نوشته' ) . ': ' ) . ( $saved ? $saved->post_title : $title ),
				'details'     => $is_new
					? array( 'title' => $title, 'status' => $status )
					: array(
						'before' => $before,
						'after'  => array( 'title' => $title, 'status' => $status ),
					),
			)
		);

		bap_redirect_detail( bap_url( 'content-edit', array( 'id' => $post_id ) ), 'content_saved' );
	}

	/**
	 * Trash a post/page.
	 *
	 * @return void
	 */
	public static function handle_trash() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		$p  = get_post( $id );
		if ( ! $p || ! in_array( $p->post_type, array( 'post', 'page' ), true ) ) {
			bap_redirect_notice( bap_url( 'content' ), 'error_not_found' );
		}
		$back = bap_url( 'content', array( 'type' => $p->post_type ) );
		wp_trash_post( $id );

		BAP_Database::log_activity(
			array(
				'action'      => 'content_delete',
				'object_type' => $p->post_type,
				'object_id'   => $id,
				'title'       => 'انتقال به زباله‌دان: ' . $p->post_title,
			)
		);
		bap_redirect_detail( $back, 'content_deleted', 'محتوا به زباله‌دان منتقل شد.' );
	}

	/**
	 * Restore from trash.
	 *
	 * @return void
	 */
	public static function handle_restore() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		$p  = get_post( $id );
		if ( ! $p || ! in_array( $p->post_type, array( 'post', 'page' ), true ) ) {
			bap_redirect_notice( bap_url( 'content' ), 'error_not_found' );
		}
		wp_untrash_post( $id );
		wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );

		BAP_Database::log_activity(
			array(
				'action'      => 'content_update',
				'object_type' => $p->post_type,
				'object_id'   => $id,
				'title'       => 'بازیابی از زباله‌دان: ' . $p->post_title,
			)
		);
		bap_redirect_detail( bap_url( 'content', array( 'type' => $p->post_type ) ), 'content_saved', 'محتوا به‌صورت پیش‌نویس بازیابی شد.' );
	}

	/**
	 * Permanently delete (from trash).
	 *
	 * @return void
	 */
	public static function handle_delete() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		$p  = get_post( $id );
		if ( ! $p || ! in_array( $p->post_type, array( 'post', 'page' ), true ) ) {
			bap_redirect_notice( bap_url( 'content' ), 'error_not_found' );
		}
		$type  = $p->post_type;
		$title = $p->post_title;
		if ( 'trash' !== $p->post_status ) {
			bap_redirect_detail( bap_url( 'content', array( 'type' => $type ) ), 'error_validation', 'برای حذف کامل، محتوا باید ابتدا در زباله‌دان باشد.' );
		}
		wp_delete_post( $id, true );

		BAP_Database::log_activity(
			array(
				'action'      => 'content_delete',
				'object_type' => $type,
				'object_id'   => $id,
				'title'       => 'حذف کامل: ' . $title,
			)
		);
		bap_redirect_detail( bap_url( 'content', array( 'type' => $type ) ), 'content_deleted', 'محتوا برای همیشه حذف شد.' );
	}

	/**
	 * Save (create/update) a post category.
	 *
	 * @return void
	 */
	public static function handle_term_save() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$post = wp_unslash( $_POST );

		$term_id     = isset( $post['term_id'] ) ? absint( $post['term_id'] ) : 0;
		$name        = isset( $post['name'] ) ? sanitize_text_field( (string) $post['name'] ) : '';
		$slug        = isset( $post['slug'] ) ? sanitize_title( (string) $post['slug'] ) : '';
		$parent      = isset( $post['parent'] ) ? absint( $post['parent'] ) : 0;
		$description = isset( $post['description'] ) ? wp_kses_post( (string) $post['description'] ) : '';

		$back = bap_url( 'content', array( 'type' => 'post', 'tab' => 'categories' ) );

		if ( '' === $name ) {
			bap_redirect_detail( $back, 'error_validation', 'نام دسته را وارد کنید.' );
		}

		$args = array(
			'name'        => $name,
			'description' => $description,
			'parent'      => $parent === $term_id ? 0 : $parent,
		);
		if ( '' !== $slug ) {
			$args['slug'] = $slug;
		}

		if ( $term_id ) {
			$term = get_term( $term_id, 'category' );
			if ( ! $term || is_wp_error( $term ) ) {
				bap_redirect_notice( $back, 'error_not_found' );
			}
			$result = wp_update_term( $term_id, 'category', $args );
			if ( is_wp_error( $result ) ) {
				bap_redirect_detail( $back, 'error_validation', $result->get_error_message() );
			}
		} else {
			$result = wp_insert_term( $name, 'category', $args );
			if ( is_wp_error( $result ) ) {
				bap_redirect_detail( $back, 'error_validation', $result->get_error_message() );
			}
			$term_id = (int) $result['term_id'];
		}

		BAP_Database::log_activity(
			array(
				'action'      => $term_id ? 'content_update' : 'content_create',
				'object_type' => 'category',
				'object_id'   => $term_id,
				'title'       => 'ذخیره دسته نوشته: ' . $name,
			)
		);
		bap_redirect_notice( $back, 'content_saved' );
	}

	/**
	 * Delete a post category (posts move to default category).
	 *
	 * @return void
	 */
	public static function handle_term_delete() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- dispatcher verified nonce.
		$term_id = isset( $_REQUEST['id'] ) ? absint( wp_unslash( $_REQUEST['id'] ) ) : 0;
		$back    = bap_url( 'content', array( 'type' => 'post', 'tab' => 'categories' ) );
		$term    = get_term( $term_id, 'category' );
		if ( ! $term || is_wp_error( $term ) ) {
			bap_redirect_notice( $back, 'error_not_found' );
		}
		if ( (int) get_option( 'default_category' ) === $term_id ) {
			bap_redirect_detail( $back, 'error_validation', 'دسته پیش‌فرض وردپرس قابل حذف نیست.' );
		}
		$name = $term->name;
		wp_delete_term( $term_id, 'category' );

		BAP_Database::log_activity(
			array(
				'action'      => 'content_delete',
				'object_type' => 'category',
				'object_id'   => $term_id,
				'title'       => 'حذف دسته نوشته: ' . $name,
			)
		);
		bap_redirect_notice( $back, 'content_deleted' );
	}

	/**
	 * Moderate a comment: approve / unapprove / spam / trash / delete.
	 *
	 * @return void
	 */
	public static function handle_comment_moderate() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- dispatcher verified nonce.
		$comment_id = isset( $_POST['comment_id'] ) ? absint( wp_unslash( $_POST['comment_id'] ) ) : 0;
		$op         = isset( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		// phpcs:enable
		$back = wp_get_referer() ? remove_query_arg( array( 'bap_notice', 'bap_notice_detail' ), wp_get_referer() ) : bap_url( 'comments' );

		$comment = get_comment( $comment_id );
		if ( ! $comment ) {
			bap_redirect_notice( $back, 'error_not_found' );
		}

		require_once ABSPATH . 'wp-admin/includes/comment.php';

		switch ( $op ) {
			case 'approve':
				wp_set_comment_status( $comment_id, 'approve' );
				break;
			case 'hold':
				wp_set_comment_status( $comment_id, 'hold' );
				break;
			case 'spam':
				wp_spam_comment( $comment_id );
				break;
			case 'trash':
				wp_trash_comment( $comment_id );
				break;
			case 'delete':
				wp_delete_comment( $comment_id, true );
				break;
			default:
				bap_redirect_detail( $back, 'error_validation', 'عملیات نامعتبر است.' );
		}

		BAP_Database::log_activity(
			array(
				'action'      => 'comment_moderate',
				'object_type' => 'comment',
				'object_id'   => $comment_id,
				'title'       => sprintf( 'مدیریت دیدگاه #%d: %s', $comment_id, $op ),
			)
		);
		bap_redirect_notice( $back, 'comment_updated' );
	}

	/**
	 * Comment list query.
	 *
	 * @param array $args status (all|hold|approve|spam|trash), s, paged, per.
	 * @return array{comments:WP_Comment[],total:int}
	 */
	public static function query_comments( $args ) {
		$args = wp_parse_args(
			$args,
			array(
				'status' => 'all',
				's'      => '',
				'paged'  => 1,
				'per'    => 20,
			)
		);

		$status_map = array(
			'all'     => 'all',
			'hold'    => 'hold',
			'approve' => 'approve',
			'spam'    => 'spam',
			'trash'   => 'trash',
		);
		$status = isset( $status_map[ $args['status'] ] ) ? $status_map[ $args['status'] ] : 'all';

		$q_args = array(
			'status'  => $status,
			'number'  => (int) $args['per'],
			'offset'  => ( max( 1, (int) $args['paged'] ) - 1 ) * (int) $args['per'],
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
		);
		if ( '' !== trim( (string) $args['s'] ) ) {
			$q_args['search'] = trim( (string) $args['s'] );
		}

		$comments = get_comments( $q_args );
		$counts   = wp_count_comments();
		$totals   = array(
			'all'     => (int) $counts->total_comments,
			'hold'    => (int) $counts->moderated,
			'approve' => (int) $counts->approved,
			'spam'    => (int) $counts->spam,
			'trash'   => (int) $counts->trash,
		);

		return array(
			'comments' => $comments,
			'total'    => $totals[ $status ] ?? 0,
			'counts'   => $totals,
		);
	}

	/**
	 * Page actions for content list.
	 *
	 * @return void
	 */
	public static function page_actions_list() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$type = isset( $_GET['type'] ) && 'page' === $_GET['type'] ? 'page' : 'post';
		echo '<a class="bap-btn bap-btn-accent" href="' . esc_url( bap_url( 'content-edit', array( 'type' => $type ) ) ) . '">' . bap_icon( 'plus', 15 ) . ( 'page' === $type ? ' افزودن برگه' : ' افزودن نوشته' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Page actions for content editor.
	 *
	 * @return void
	 */
	public static function page_actions_edit() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$id   = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		$type = isset( $_GET['type'] ) && 'page' === $_GET['type'] ? 'page' : 'post';
		if ( $id ) {
			$p = get_post( $id );
			if ( $p ) {
				$type = $p->post_type;
			}
		}
		echo '<a class="bap-btn bap-btn-outline" href="' . esc_url( bap_url( 'content', array( 'type' => $type ) ) ) . '">بازگشت به فهرست</a>';
		if ( $id ) {
			echo '<a class="bap-btn bap-btn-ghost" target="_blank" rel="noopener" href="' . esc_url( get_permalink( $id ) ) . '">' . bap_icon( 'external', 15 ) . ' مشاهده در سایت</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}

BAP_Module_Content::register();
add_action( 'bap_enqueue_bagheri-content-edit', array( 'BAP_Module_Content', 'enqueue_editor_assets' ) );
add_action( 'bap_page_actions_bagheri-content', array( 'BAP_Module_Content', 'page_actions_list' ) );
add_action( 'bap_page_actions_bagheri-content-edit', array( 'BAP_Module_Content', 'page_actions_edit' ) );
