<?php
/**
 * AJAX handlers for PRM Dupe Radar.
 *
 * @package prabinm\prmduperadar
 */

declare(strict_types=1);

namespace prabinm\prmduperadar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles authenticated AJAX requests.
 */
class PRMDURA_Ajax {

	/**
	 * Duplicate finder service.
	 *
	 * @var PRMDURA_Dupe_Radar
	 */
	private PRMDURA_Dupe_Radar $finder;

	/**
	 * Constructor.
	 *
	 * @param PRMDURA_Dupe_Radar $finder Finder service.
	 */
	public function __construct( PRMDURA_Dupe_Radar $finder ) {
		$this->finder = $finder;

		add_action( 'wp_ajax_prmdura_delete_post', array( $this, 'prmdura_delete_post' ) );
	}

	/**
	 * Delete or trash a duplicate post.
	 */
	public function prmdura_delete_post(): void {
		check_ajax_referer( 'prmdura_delete', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to delete posts.', 'prm-dupe-radar' ),
				),
				403
			);
		}

		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( (string) $_POST['post_id'] ) ) : 0;

		if ( $post_id <= 0 ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid post ID.', 'prm-dupe-radar' ),
				),
				400
			);
		}

		if ( ! current_user_can( 'delete_post', $post_id ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to delete this post.', 'prm-dupe-radar' ),
				),
				403
			);
		}

		$post = get_post( $post_id );

		if ( ! $post instanceof \WP_Post ) {
			wp_send_json_error(
				array(
					'message' => __( 'Post not found.', 'prm-dupe-radar' ),
				),
				404
			);
		}

		$force_delete = isset( $_POST['force_delete'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['force_delete'] ) );

		if ( $force_delete ) {
			$result = wp_delete_post( $post_id, true );
			$message = __( 'Post permanently deleted.', 'prm-dupe-radar' );
		} else {
			$result = wp_trash_post( $post_id );
			$message = __( 'Post moved to trash.', 'prm-dupe-radar' );
		}

		if ( ! $result ) {
			wp_send_json_error(
				array(
					'message' => __( 'Unable to delete the post. Please try again.', 'prm-dupe-radar' ),
				),
				500
			);
		}

		$this->finder->prmdura_clear_cache();

		wp_send_json_success(
			array(
				'message'      => $message,
				'post_id'      => $post_id,
				'force_delete' => $force_delete,
			)
		);
	}
}
