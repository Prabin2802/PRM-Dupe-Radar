<?php
/**
 * Admin page for duplicate post results.
 *
 * @package prabinm\prmduperadar
 */

declare(strict_types=1);

namespace prabinm\prmduperadar;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the plugin admin UI.
 */
class PRMDURA_Admin {

	private const LAST_SCAN_OPTION = 'prmdura_last_scan';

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

		add_action( 'admin_menu', array( $this, 'prmdura_register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'prmdura_enqueue_assets' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'prmdura_enqueue_menu_assets' ) );
	}

	/**
	 * Register admin menu page.
	 */
	public function prmdura_register_menu(): void {
		add_menu_page(
			__( 'PRM Dupe Radar', 'prm-dupe-radar' ),
			__( 'PRM Dupe Radar', 'prm-dupe-radar' ),
			'manage_options',
			'prmdura',
			array( $this, 'prmdura_render_page' ),
			PRMDURA_PLUGIN_URL . 'assets/images/menu-icon.png',
			58
		);
	}

	/**
	 * Enqueue sidebar menu icon styles.
	 */
	public function prmdura_enqueue_menu_assets(): void {
		wp_enqueue_style(
			'prmdura-menu',
			PRMDURA_PLUGIN_URL . 'assets/css/menu.css',
			array(),
			PRMDURA_VERSION
		);
	}

	/**
	 * Enqueue admin assets.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public function prmdura_enqueue_assets( string $hook_suffix ): void {
		if ( 'toplevel_page_prmdura' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'prmdura-admin',
			PRMDURA_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			PRMDURA_VERSION
		);

		wp_enqueue_script(
			'prmdura-admin',
			PRMDURA_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			PRMDURA_VERSION,
			true
		);

		wp_localize_script(
			'prmdura-admin',
			'prmduraAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'prmdura_delete' ),
				'i18n'    => array(
					'deleteTitle'        => __( 'Delete duplicate post?', 'prm-dupe-radar' ),
					'deleteMessage'      => __( 'Choose whether to move this post to trash or delete it permanently.', 'prm-dupe-radar' ),
					'forceDeleteLabel'   => __( 'Delete permanently (skip trash)', 'prm-dupe-radar' ),
					'forceDeleteHint'    => __( 'If unchecked, the post will be moved to trash and can be restored later.', 'prm-dupe-radar' ),
					'cancel'             => __( 'Cancel', 'prm-dupe-radar' ),
					'confirmDelete'      => __( 'Delete Post', 'prm-dupe-radar' ),
					'deleting'           => __( 'Deleting…', 'prm-dupe-radar' ),
					'deleteFailed'       => __( 'Unable to delete the post. Please try again.', 'prm-dupe-radar' ),
					'howItWorksTitle'    => __( 'How It Works', 'prm-dupe-radar' ),
					'howItWorksBody'     => __( 'PRM Dupe Radar scans your public post types, groups matching content, and lists duplicates with full metadata. Use Run Radar Scan to refresh results, then edit, view, or delete duplicates directly from the report.', 'prm-dupe-radar' ),
					'needHelpTitle'      => __( 'Need Help?', 'prm-dupe-radar' ),
					'needHelpBody'       => __( 'Match by title for broad duplicate detection, slug for URL conflicts, or title + slug for exact pairs. Trash is recommended unless you are sure the post should be removed forever.', 'prm-dupe-radar' ),
					'close'              => __( 'Close', 'prm-dupe-radar' ),
				),
			)
		);
	}

	/**
	 * Render admin page.
	 */
	public function prmdura_render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'prm-dupe-radar' ) );
		}

		$post_types  = $this->finder->get_post_types();
		$selected    = 'all';
		$match_by    = PRMDURA_Dupe_Radar::MATCH_TITLE;
		$search      = '';
		$scanned     = false;
		$scan_duration = 0.0;
		$results     = array(
			'groups'       => array(),
			'total_groups' => 0,
			'total_posts'  => 0,
		);
		$last_scan   = $this->prmdura_get_last_scan();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below before reading request data.
		if ( isset( $_GET['scan'] ) && '1' === $_GET['scan'] ) {
			check_admin_referer( 'prmdura_scan', 'prmdura_nonce' );

			$scanned = true;

			if ( isset( $_GET['post_type'] ) ) {
				$selected = sanitize_key( wp_unslash( (string) $_GET['post_type'] ) );
			}

			if ( isset( $_GET['match_by'] ) ) {
				$match_by = sanitize_key( wp_unslash( (string) $_GET['match_by'] ) );
			}

			if ( isset( $_GET['s'] ) ) {
				$search = sanitize_text_field( wp_unslash( (string) $_GET['s'] ) );
			}

			$scan_started = microtime( true );
			$results      = $this->finder->find_duplicates(
				array(
					'post_type' => $selected,
					'match_by'  => $match_by,
				)
			);
			$scan_duration = round( microtime( true ) - $scan_started, 2 );

			if ( '' !== $search ) {
				$results['groups'] = $this->prmdura_filter_groups_by_search( $results['groups'], $search );
				$results['total_groups'] = count( $results['groups'] );
				$results['total_posts']  = array_reduce(
					$results['groups'],
					static function ( int $carry, array $group ): int {
						return $carry + (int) $group['count'];
					},
					0
				);
			}

			$last_scan = $this->prmdura_save_last_scan(
				array(
					'timestamp'    => time(),
					'datetime'     => current_time( 'mysql' ),
					'duration'     => $scan_duration,
					'match_by'     => $match_by,
					'post_type'    => $selected,
					'total_groups' => (int) $results['total_groups'],
					'total_posts'  => (int) $results['total_posts'],
				)
			);
		}

		$display_match_by = $scanned ? $match_by : (string) ( $last_scan['match_by'] ?? PRMDURA_Dupe_Radar::MATCH_TITLE );
		$display_groups   = $scanned ? (int) $results['total_groups'] : 0;
		$display_posts    = $scanned ? (int) $results['total_posts'] : 0;

		?>
		<div class="wrap prmdura-wrap">
			<?php $this->prmdura_render_header(); ?>
			<?php $this->prmdura_render_toolbar( $post_types, $selected, $match_by, $search ); ?>
			<?php $this->prmdura_render_summary( $display_groups, $display_posts, $display_match_by, $last_scan, $scan_duration, $scanned ); ?>

			<?php if ( ! $scanned && empty( $last_scan ) ) : ?>
				<?php $this->prmdura_render_empty_state(
					'search',
					__( 'Ready to scan', 'prm-dupe-radar' ),
					__( 'Choose your filters and click “Run Radar Scan” to review duplicate posts across your site.', 'prm-dupe-radar' )
				); ?>
			<?php elseif ( ! $scanned && ! empty( $last_scan ) ) : ?>
				<?php $this->prmdura_render_empty_state(
					'info',
					__( 'Previous scan on record', 'prm-dupe-radar' ),
					__( 'Run Radar Scan again to refresh duplicate results with your current filters.', 'prm-dupe-radar' )
				); ?>
			<?php elseif ( 0 === (int) $results['total_groups'] ) : ?>
					<?php $this->prmdura_render_empty_state(
						'success',
						__( 'No duplicates found', 'prm-dupe-radar' ),
						__( 'Great news — no duplicate groups matched your current scan settings.', 'prm-dupe-radar' )
					); ?>
			<?php elseif ( ! empty( $results['groups'] ) ) : ?>
				<?php $this->prmdura_render_results( $results['groups'], $match_by ); ?>
			<?php endif; ?>

			<?php $this->prmdura_render_modals(); ?>
		</div>
		<?php
	}

	/**
	 * Render page header.
	 */
	private function prmdura_render_header(): void {
		?>
		<header class="prmdura-header">
			<div class="prmdura-header__brand">
				<div class="prmdura-header__icon" aria-hidden="true">
					<img src="<?php echo esc_url( PRMDURA_PLUGIN_URL . 'assets/images/plugin-icon.png' ); ?>" alt="" width="56" height="56" />
				</div>
				<div>
					<h1><?php esc_html_e( 'PRM Dupe Radar – Find Duplicate WordPress Posts Instantly', 'prm-dupe-radar' ); ?></h1>
					<p><?php esc_html_e( 'Scan and detect duplicate or similar posts to keep your content original and your site SEO-friendly.', 'prm-dupe-radar' ); ?></p>
				</div>
			</div>
			<div class="prmdura-header__actions">
				<button type="button" class="button prmdura-help-btn" data-prmdura-modal="how">
					<span class="dashicons dashicons-editor-help"></span>
					<?php esc_html_e( 'How It Works', 'prm-dupe-radar' ); ?>
				</button>
				<button type="button" class="button prmdura-help-btn" data-prmdura-modal="help">
					<span class="dashicons dashicons-sos"></span>
					<?php esc_html_e( 'Need Help?', 'prm-dupe-radar' ); ?>
				</button>
			</div>
		</header>
		<?php
	}

	/**
	 * Render scan toolbar.
	 *
	 * @param array<string, string> $post_types Available post types.
	 * @param string                  $selected    Selected post type.
	 * @param string                  $match_by    Match mode.
	 * @param string                  $search      Search query.
	 */
	private function prmdura_render_toolbar( array $post_types, string $selected, string $match_by, string $search ): void {
		?>
		<div class="prmdura-toolbar">
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="prmdura-filters">
				<input type="hidden" name="page" value="prmdura" />
				<input type="hidden" name="scan" value="1" />
				<?php wp_nonce_field( 'prmdura_scan', 'prmdura_nonce' ); ?>

				<div class="prmdura-field">
					<label for="prmdura-post-type"><?php esc_html_e( 'Post type', 'prm-dupe-radar' ); ?></label>
					<select id="prmdura-post-type" name="post_type">
						<option value="all" <?php selected( $selected, 'all' ); ?>><?php esc_html_e( 'All post types', 'prm-dupe-radar' ); ?></option>
						<?php foreach ( $post_types as $slug => $label ) : ?>
							<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $selected, $slug ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<span class="prmdura-field-hint"><?php esc_html_e( 'Scan posts, pages & all custom post types.', 'prm-dupe-radar' ); ?></span>
				</div>

				<div class="prmdura-field">
					<label for="prmdura-match-by"><?php esc_html_e( 'Match by', 'prm-dupe-radar' ); ?></label>
					<select id="prmdura-match-by" name="match_by">
						<option value="<?php echo esc_attr( PRMDURA_Dupe_Radar::MATCH_TITLE ); ?>" <?php selected( $match_by, PRMDURA_Dupe_Radar::MATCH_TITLE ); ?>><?php esc_html_e( 'Title', 'prm-dupe-radar' ); ?></option>
						<option value="<?php echo esc_attr( PRMDURA_Dupe_Radar::MATCH_SLUG ); ?>" <?php selected( $match_by, PRMDURA_Dupe_Radar::MATCH_SLUG ); ?>><?php esc_html_e( 'Slug', 'prm-dupe-radar' ); ?></option>
						<option value="<?php echo esc_attr( PRMDURA_Dupe_Radar::MATCH_TITLE_SLUG ); ?>" <?php selected( $match_by, PRMDURA_Dupe_Radar::MATCH_TITLE_SLUG ); ?>><?php esc_html_e( 'Title + Slug', 'prm-dupe-radar' ); ?></option>
					</select>
					<span class="prmdura-field-hint"><?php esc_html_e( 'Find duplicates by title, slug or taxonomy.', 'prm-dupe-radar' ); ?></span>
				</div>

				<div class="prmdura-field">
					<label for="prmdura-search"><?php esc_html_e( 'Filter results', 'prm-dupe-radar' ); ?></label>
					<input id="prmdura-search" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search title, author, taxonomy', 'prm-dupe-radar' ); ?>" />
					<span class="prmdura-field-hint"><?php esc_html_e( 'Enter keywords to narrow down results.', 'prm-dupe-radar' ); ?></span>
				</div>

				<div class="prmdura-field prmdura-field--action">
					<button type="submit" class="button button-primary prmdura-scan-btn">
						<span class="dashicons dashicons-search"></span>
						<?php esc_html_e( 'Run Radar Scan', 'prm-dupe-radar' ); ?>
					</button>
					<span class="prmdura-field-hint"><?php esc_html_e( 'Start scanning for duplicates.', 'prm-dupe-radar' ); ?></span>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Render summary stat cards.
	 *
	 * @param int                  $total_groups   Duplicate group count.
	 * @param int                  $total_posts    Affected post count.
	 * @param string               $match_by       Match mode slug.
	 * @param array<string, mixed> $last_scan      Last scan metadata.
	 * @param float                $scan_duration  Latest scan duration.
	 * @param bool                 $scanned        Whether a scan ran this request.
	 */
	private function prmdura_render_summary( int $total_groups, int $total_posts, string $match_by, array $last_scan, float $scan_duration, bool $scanned ): void {
		$last_scanned_label = __( 'Not scanned yet', 'prm-dupe-radar' );
		$last_scanned_hint  = __( 'Run a scan to see results here.', 'prm-dupe-radar' );
		$last_scanned_label_formatted = $this->prmdura_format_scan_time( $last_scan );

		if ( '' !== $last_scanned_label_formatted ) {
			$last_scanned_label = $last_scanned_label_formatted;
			$duration           = $scanned ? $scan_duration : (float) ( $last_scan['duration'] ?? 0 );
			$last_scanned_hint  = sprintf(
				/* translators: %s: scan duration in seconds */
				esc_html__( 'Scan completed in %s sec', 'prm-dupe-radar' ),
				esc_html( number_format_i18n( $duration, 2 ) )
			);
		}
		?>
		<div class="prmdura-summary">
			<div class="prmdura-stat-card">
				<div class="prmdura-stat-card__icon prmdura-stat-card__icon--purple"><span class="dashicons dashicons-grid-view"></span></div>
				<div>
					<strong><?php echo esc_html( (string) $total_groups ); ?></strong>
					<span><?php esc_html_e( 'Duplicate Groups', 'prm-dupe-radar' ); ?></span>
					<small><?php esc_html_e( 'Groups of duplicates found', 'prm-dupe-radar' ); ?></small>
				</div>
			</div>
			<div class="prmdura-stat-card">
				<div class="prmdura-stat-card__icon prmdura-stat-card__icon--blue"><span class="dashicons dashicons-media-document"></span></div>
				<div>
					<strong><?php echo esc_html( (string) $total_posts ); ?></strong>
					<span><?php esc_html_e( 'Affected Posts', 'prm-dupe-radar' ); ?></span>
					<small><?php esc_html_e( 'Total posts in duplicate groups', 'prm-dupe-radar' ); ?></small>
				</div>
			</div>
			<div class="prmdura-stat-card">
				<div class="prmdura-stat-card__icon prmdura-stat-card__icon--green"><span class="dashicons dashicons-marker"></span></div>
				<div>
					<strong><?php echo esc_html( $this->prmdura_get_match_label( $match_by ) ); ?></strong>
					<span><?php esc_html_e( 'Match Mode', 'prm-dupe-radar' ); ?></span>
					<small><?php echo esc_html( $this->prmdura_get_match_hint( $match_by ) ); ?></small>
				</div>
			</div>
			<div class="prmdura-stat-card">
				<div class="prmdura-stat-card__icon prmdura-stat-card__icon--orange"><span class="dashicons dashicons-clock"></span></div>
				<div>
					<strong><?php echo esc_html( $last_scanned_label ); ?></strong>
					<span><?php esc_html_e( 'Last Scanned', 'prm-dupe-radar' ); ?></span>
					<small><?php echo esc_html( $last_scanned_hint ); ?></small>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render duplicate result groups.
	 *
	 * @param array<int, array<string, mixed>> $groups   Duplicate groups.
	 * @param string                           $match_by Match mode slug.
	 */
	private function prmdura_render_results( array $groups, string $match_by ): void {
		?>
		<div class="prmdura-results">
			<?php foreach ( $groups as $index => $group ) : ?>
				<?php
				$similarity = $this->prmdura_get_similarity_meta( $group, $match_by );
				$group_num  = $index + 1;
				?>
				<section class="prmdura-group" data-group-index="<?php echo esc_attr( (string) $index ); ?>">
					<button type="button" class="prmdura-group-toggle" aria-expanded="true">
						<div class="prmdura-group-toggle__left">
							<span class="prmdura-group-name">
								<?php
								printf(
									/* translators: %d: duplicate group number */
									esc_html__( 'Duplicate Group %d', 'prm-dupe-radar' ),
									(int) $group_num
								);
								?>
							</span>
							<span class="prmdura-group-count">
								<?php
								printf(
									/* translators: %d: number of duplicate posts */
									esc_html( _n( '%d duplicate', '%d duplicates', (int) $group['count'], 'prm-dupe-radar' ) ),
									(int) $group['count']
								);
								?>
							</span>
						</div>
						<div class="prmdura-group-toggle__right">
							<span class="prmdura-similarity prmdura-similarity--<?php echo esc_attr( $similarity['level'] ); ?>">
								<?php echo esc_html( $similarity['label'] ); ?>
							</span>
							<span class="dashicons dashicons-arrow-up-alt2"></span>
						</div>
					</button>

					<div class="prmdura-group-body">
						<table class="widefat prmdura-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'ID', 'prm-dupe-radar' ); ?></th>
									<th><?php esc_html_e( 'Title', 'prm-dupe-radar' ); ?></th>
									<th><?php esc_html_e( 'Post Type', 'prm-dupe-radar' ); ?></th>
									<th><?php esc_html_e( 'Status', 'prm-dupe-radar' ); ?></th>
									<th><?php esc_html_e( 'Categories', 'prm-dupe-radar' ); ?></th>
									<th><?php esc_html_e( 'Taxonomies', 'prm-dupe-radar' ); ?></th>
									<th><?php esc_html_e( 'Published', 'prm-dupe-radar' ); ?></th>
									<th><?php esc_html_e( 'Author', 'prm-dupe-radar' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'prm-dupe-radar' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $group['posts'] as $post ) : ?>
									<tr data-post-id="<?php echo esc_attr( (string) $post['id'] ); ?>">
										<td data-label="<?php esc_attr_e( 'ID', 'prm-dupe-radar' ); ?>"><code>#<?php echo esc_html( (string) $post['id'] ); ?></code></td>
										<td data-label="<?php esc_attr_e( 'Title', 'prm-dupe-radar' ); ?>">
											<?php if ( ! empty( $post['edit_link'] ) ) : ?>
												<a class="prmdura-title-link" href="<?php echo esc_url( $post['edit_link'] ); ?>"><?php echo esc_html( $post['title'] ); ?></a>
											<?php else : ?>
												<strong><?php echo esc_html( $post['title'] ); ?></strong>
											<?php endif; ?>
											<div class="prmdura-meta-line"><?php echo esc_html( $post['slug'] ); ?></div>
										</td>
										<td data-label="<?php esc_attr_e( 'Post Type', 'prm-dupe-radar' ); ?>"><span class="prmdura-badge"><?php echo esc_html( $post['post_type_label'] ); ?></span></td>
										<td data-label="<?php esc_attr_e( 'Status', 'prm-dupe-radar' ); ?>"><span class="prmdura-status prmdura-status--<?php echo esc_attr( sanitize_html_class( $post['status'] ) ); ?>"><?php echo esc_html( $post['status_label'] ); ?></span></td>
										<td data-label="<?php esc_attr_e( 'Categories', 'prm-dupe-radar' ); ?>"><?php echo wp_kses_post( $this->prmdura_render_term_list( $post['categories'] ) ); ?></td>
										<td data-label="<?php esc_attr_e( 'Taxonomies', 'prm-dupe-radar' ); ?>"><?php echo wp_kses_post( $this->prmdura_render_taxonomy_groups( $post['taxonomies'] ) ); ?></td>
										<td data-label="<?php esc_attr_e( 'Published', 'prm-dupe-radar' ); ?>"><time datetime="<?php echo esc_attr( $post['published_raw'] ); ?>"><?php echo esc_html( $post['published'] ); ?></time></td>
										<td data-label="<?php esc_attr_e( 'Author', 'prm-dupe-radar' ); ?>"><?php echo esc_html( $post['author_name'] ); ?></td>
										<td data-label="<?php esc_attr_e( 'Actions', 'prm-dupe-radar' ); ?>" class="prmdura-actions">
											<?php if ( ! empty( $post['edit_link'] ) ) : ?>
												<a class="button button-small" href="<?php echo esc_url( $post['edit_link'] ); ?>"><?php esc_html_e( 'Edit', 'prm-dupe-radar' ); ?></a>
											<?php endif; ?>
											<?php if ( ! empty( $post['view_link'] ) ) : ?>
												<a class="button button-small" href="<?php echo esc_url( $post['view_link'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View', 'prm-dupe-radar' ); ?></a>
											<?php endif; ?>
											<?php if ( current_user_can( 'delete_post', (int) $post['id'] ) ) : ?>
												<button
													type="button"
													class="button button-small prmdura-delete-btn"
													data-post-id="<?php echo esc_attr( (string) $post['id'] ); ?>"
													data-post-title="<?php echo esc_attr( $post['title'] ); ?>"
												><?php esc_html_e( 'Delete', 'prm-dupe-radar' ); ?></button>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</section>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render empty state panel.
	 *
	 * @param string $type    State type.
	 * @param string $title   Heading.
	 * @param string $message Message.
	 */
	private function prmdura_render_empty_state( string $type, string $title, string $message ): void {
		$icon = 'dashicons-search';

		if ( 'success' === $type ) {
			$icon = 'dashicons-yes-alt';
		} elseif ( 'info' === $type ) {
			$icon = 'dashicons-info';
		}
		?>
		<div class="prmdura-empty-state prmdura-empty-state--<?php echo esc_attr( $type ); ?>">
			<div class="prmdura-empty-icon dashicons <?php echo esc_attr( $icon ); ?>"></div>
			<h2><?php echo esc_html( $title ); ?></h2>
			<p><?php echo esc_html( $message ); ?></p>
		</div>
		<?php
	}

	/**
	 * Render modal shells.
	 */
	private function prmdura_render_modals(): void {
		?>
		<div class="prmdura-modal" id="prmdura-delete-modal" hidden>
			<div class="prmdura-modal__backdrop" data-prmdura-close></div>
			<div class="prmdura-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="prmdura-delete-modal-title">
				<h2 id="prmdura-delete-modal-title"><?php esc_html_e( 'Delete duplicate post?', 'prm-dupe-radar' ); ?></h2>
				<p class="prmdura-modal__message"><?php esc_html_e( 'Choose whether to move this post to trash or delete it permanently.', 'prm-dupe-radar' ); ?></p>
				<p class="prmdura-modal__post-title"><strong></strong></p>
				<label class="prmdura-modal__checkbox">
					<input type="checkbox" id="prmdura-force-delete" />
					<span><?php esc_html_e( 'Delete permanently (skip trash)', 'prm-dupe-radar' ); ?></span>
				</label>
				<p class="prmdura-modal__hint"><?php esc_html_e( 'If unchecked, the post will be moved to trash and can be restored later.', 'prm-dupe-radar' ); ?></p>
				<div class="prmdura-modal__actions">
					<button type="button" class="button" data-prmdura-close><?php esc_html_e( 'Cancel', 'prm-dupe-radar' ); ?></button>
					<button type="button" class="button button-primary prmdura-modal__confirm-delete"><?php esc_html_e( 'Delete Post', 'prm-dupe-radar' ); ?></button>
				</div>
			</div>
		</div>

		<div class="prmdura-modal" id="prmdura-info-modal" hidden>
			<div class="prmdura-modal__backdrop" data-prmdura-close></div>
			<div class="prmdura-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="prmdura-info-modal-title">
				<h2 id="prmdura-info-modal-title"></h2>
				<p class="prmdura-modal__message"></p>
				<div class="prmdura-modal__actions">
					<button type="button" class="button button-primary" data-prmdura-close><?php esc_html_e( 'Close', 'prm-dupe-radar' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Save last scan metadata.
	 *
	 * @param array<string, mixed> $data Scan metadata.
	 * @return array<string, mixed>
	 */
	private function prmdura_save_last_scan( array $data ): array {
		update_option( self::LAST_SCAN_OPTION, $data, false );
		return $data;
	}

	/**
	 * Get last scan metadata.
	 *
	 * @return array<string, mixed>
	 */
	private function prmdura_get_last_scan(): array {
		$data = get_option( self::LAST_SCAN_OPTION, array() );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Format last-scan time in the site timezone.
	 *
	 * @param array<string, mixed> $last_scan Last scan metadata.
	 * @return string
	 */
	private function prmdura_format_scan_time( array $last_scan ): string {
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		if ( ! empty( $last_scan['datetime'] ) ) {
			$formatted = mysql2date( $format, (string) $last_scan['datetime'], true );
			return is_string( $formatted ) ? $formatted : '';
		}

		if ( empty( $last_scan['timestamp'] ) ) {
			return '';
		}

		/*
		 * Version 1.0.2 stored current_time( 'timestamp' ), which is offset-adjusted.
		 * date_i18n() displays that value correctly as site-local time.
		 */
		$formatted = date_i18n( $format, (int) $last_scan['timestamp'] );
		return is_string( $formatted ) ? $formatted : '';
	}

		/**
	 * Determine match badge for a duplicate group.
	 *
	 * @param array<string, mixed> $group    Duplicate group.
	 * @param string               $match_by Match mode slug.
	 * @return array{level: string, label: string}
	 */
	private function prmdura_get_similarity_meta( array $group, string $match_by ): array {
		$posts = $group['posts'] ?? array();

		if ( ! is_array( $posts ) || empty( $posts ) ) {
			return array(
				'level' => 'medium',
				'label' => __( 'Same title', 'prm-dupe-radar' ),
			);
		}

		// Matching by slug only: every post in the group has the same slug.
		if ( PRMDURA_Dupe_Radar::MATCH_SLUG === $match_by ) {
			return array(
				'level' => 'high',
				'label' => __( 'Same slug', 'prm-dupe-radar' ),
			);
		}

		// Matching by title and slug together: both are identical.
		if ( PRMDURA_Dupe_Radar::MATCH_TITLE_SLUG === $match_by ) {
			return array(
				'level' => 'high',
				'label' => __( 'Same title & slug', 'prm-dupe-radar' ),
			);
		}

		// Matching by title: check whether the slugs also happen to be identical.
		$slugs = array_unique(
			array_map(
				static function ( array $post ): string {
					return strtolower( trim( (string) $post['slug'] ) );
				},
				$posts
			)
		);

		if ( 1 === count( $slugs ) ) {
			return array(
				'level' => 'high',
				'label' => __( 'Same title & slug', 'prm-dupe-radar' ),
			);
		}

		return array(
			'level' => 'medium',
			'label' => __( 'Same title, different slug', 'prm-dupe-radar' ),
		);
	}

	/**
	 * Filter duplicate groups by search term.
	 *
	 * @param array<int, array<string, mixed>> $groups Duplicate groups.
	 * @param string                           $search Search term.
	 * @return array<int, array<string, mixed>>
	 */
	private function prmdura_filter_groups_by_search( array $groups, string $search ): array {
		$needle = strtolower( trim( $search ) );

		if ( '' === $needle ) {
			return $groups;
		}

		$filtered = array();

		foreach ( $groups as $group ) {
			$posts = array();

			foreach ( $group['posts'] as $post ) {
				$haystack = strtolower(
					implode(
						' ',
						array(
							(string) $group['match_value'],
							(string) $post['title'],
							(string) $post['slug'],
							(string) $post['author_name'],
							(string) $post['post_type_label'],
							implode( ' ', $post['categories'] ),
							$this->prmdura_flatten_taxonomies( $post['taxonomies'] ),
						)
					)
				);

				if ( false !== strpos( $haystack, $needle ) ) {
					$posts[] = $post;
				}
			}

			if ( ! empty( $posts ) ) {
				$group['posts'] = $posts;
				$group['count'] = count( $posts );
				$filtered[]     = $group;
			}
		}

		return $filtered;
	}

	/**
	 * Flatten taxonomy labels into a searchable string.
	 *
	 * @param array<string, string[]> $taxonomies Taxonomy groups.
	 * @return string
	 */
	private function prmdura_flatten_taxonomies( array $taxonomies ): string {
		$parts = array();

		foreach ( $taxonomies as $taxonomy => $terms ) {
			$parts[] = $taxonomy . ' ' . implode( ' ', $terms );
		}

		return implode( ' ', $parts );
	}

	/**
	 * Render a comma-separated term list.
	 *
	 * @param string[] $terms Term names.
	 * @return string
	 */
	private function prmdura_render_term_list( array $terms ): string {
		if ( empty( $terms ) ) {
			return '<span class="prmdura-muted">' . esc_html__( 'None', 'prm-dupe-radar' ) . '</span>';
		}

		$items = array();

		foreach ( $terms as $term ) {
			$items[] = '<span class="prmdura-chip">' . esc_html( $term ) . '</span>';
		}

		return implode( ' ', $items );
	}

	/**
	 * Render grouped taxonomy labels.
	 *
	 * @param array<string, string[]> $taxonomies Taxonomy groups.
	 * @return string
	 */
	private function prmdura_render_taxonomy_groups( array $taxonomies ): string {
		if ( empty( $taxonomies ) ) {
			return '<span class="prmdura-muted">' . esc_html__( 'None', 'prm-dupe-radar' ) . '</span>';
		}

		$output = array();

		foreach ( $taxonomies as $taxonomy => $terms ) {
			$chips = array();

			foreach ( $terms as $term ) {
				$chips[] = '<span class="prmdura-chip">' . esc_html( $term ) . '</span>';
			}

			$output[] = '<div class="prmdura-tax-group"><strong>' . esc_html( $taxonomy ) . ':</strong> ' . implode( ' ', $chips ) . '</div>';
		}

		return implode( '', $output );
	}

	/**
	 * Get readable match mode label.
	 *
	 * @param string $match_by Match mode slug.
	 * @return string
	 */
	private function prmdura_get_match_label( string $match_by ): string {
		switch ( $match_by ) {
			case PRMDURA_Dupe_Radar::MATCH_SLUG:
				return __( 'Slug', 'prm-dupe-radar' );
			case PRMDURA_Dupe_Radar::MATCH_TITLE_SLUG:
				return __( 'Title + Slug', 'prm-dupe-radar' );
			default:
				return __( 'Title', 'prm-dupe-radar' );
		}
	}

	/**
	 * Get readable match mode helper text.
	 *
	 * @param string $match_by Match mode slug.
	 * @return string
	 */
	private function prmdura_get_match_hint( string $match_by ): string {
		switch ( $match_by ) {
			case PRMDURA_Dupe_Radar::MATCH_SLUG:
				return __( 'Currently matching by slug', 'prm-dupe-radar' );
			case PRMDURA_Dupe_Radar::MATCH_TITLE_SLUG:
				return __( 'Currently matching by title and slug', 'prm-dupe-radar' );
			default:
				return __( 'Currently matching by title', 'prm-dupe-radar' );
		}
	}
}
