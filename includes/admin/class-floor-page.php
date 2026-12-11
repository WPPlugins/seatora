<?php
/**
 * Admin: areas and tables.
 *
 * @package Seatora
 */

namespace Seatora\Admin;

use Seatora\Floor\Floor;
use Seatora\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Tables page.
 */
final class Floor_Page {

	const SLUG = 'seatora-tables';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_post_seatora_save_area', array( __CLASS__, 'handle_save_area' ) );
		add_action( 'admin_post_seatora_delete_area', array( __CLASS__, 'handle_delete_area' ) );
		add_action( 'admin_post_seatora_save_table', array( __CLASS__, 'handle_save_table' ) );
		add_action( 'admin_post_seatora_archive_table', array( __CLASS__, 'handle_archive_table' ) );
		add_action( 'admin_post_seatora_save_layout', array( __CLASS__, 'handle_save_layout' ) );
	}

	/**
	 * Save the floor designer layout (positions, sizes, shapes). Answers JSON.
	 */
	public static function handle_save_layout() {
		self::guard();
		check_admin_referer( 'seatora_save_layout' );
		$json    = isset( $_POST['layout'] ) ? sanitize_text_field( wp_unslash( $_POST['layout'] ) ) : '';
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) ) {
			wp_send_json_error( array( 'message' => __( 'The layout could not be saved.', 'seatora' ) ) );
		}
		wp_send_json_success( array( 'saved' => Floor::save_layout( self::sanitize_layout( $decoded ) ) ) );
	}

	/**
	 * Clean the decoded layout: only known keys, ids and sizes as whole numbers, shape as a key.
	 * Floor::save_layout() then clamps the values to the canvas.
	 *
	 * @param array $decoded Decoded JSON from the floor designer.
	 * @return array[] Rows with id and, when sent, shape, x, y, w, h.
	 */
	private static function sanitize_layout( array $decoded ) {
		$items = array();
		foreach ( $decoded as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			// Missing values stay missing, so Floor::save_layout() uses its own defaults.
			$item   = array( 'id' => isset( $row['id'] ) ? absint( $row['id'] ) : 0 );
			$fields = array(
				'shape' => 'sanitize_key',
				'x'     => 'intval',
				'y'     => 'intval',
				'w'     => 'absint',
				'h'     => 'absint',
			);
			foreach ( $fields as $key => $clean ) {
				if ( isset( $row[ $key ] ) ) {
					$item[ $key ] = call_user_func( $clean, $row[ $key ] );
				}
			}
			$items[] = $item;
		}
		return $items;
	}

	/**
	 * Page URL.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Common check for a form post: managers only. Each handler checks its nonce itself.
	 */
	private static function guard() {
		if ( ! current_user_can( Roles::MANAGE ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'seatora' ), 403 );
		}
	}

	/**
	 * Redirect back with a notice or error.
	 *
	 * @param mixed  $result Result (WP_Error on failure).
	 * @param string $notice Notice key on success.
	 */
	private static function back( $result, $notice ) {
		$args = is_wp_error( $result ) ? array( 'seatora_error' => rawurlencode( $result->get_error_message() ) ) : array( 'seatora_notice' => $notice );
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/**
	 * Save an area.
	 */
	public static function handle_save_area() {
		self::guard();
		check_admin_referer( 'seatora_save_area' );
		$id   = isset( $_POST['area_id'] ) ? absint( $_POST['area_id'] ) : 0;
		$name = isset( $_POST['area_name'] ) ? sanitize_text_field( wp_unslash( $_POST['area_name'] ) ) : '';
		$sort = isset( $_POST['sort_order'] ) ? (int) $_POST['sort_order'] : 0;
		self::back( Floor::save_area( $id, $name, $sort ), 'area_saved' );
	}

	/**
	 * Delete an area.
	 */
	public static function handle_delete_area() {
		self::guard();
		$id = isset( $_POST['area_id'] ) ? absint( $_POST['area_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the id is part of the nonce action, checked on the next line.
		check_admin_referer( 'seatora_delete_area_' . $id );
		self::back( Floor::delete_area( $id ), 'area_deleted' );
	}

	/**
	 * Save a table.
	 */
	public static function handle_save_table() {
		self::guard();
		check_admin_referer( 'seatora_save_table' );
		$id   = isset( $_POST['table_id'] ) ? absint( $_POST['table_id'] ) : 0;
		$data = array(
			'name'       => isset( $_POST['table_name'] ) ? sanitize_text_field( wp_unslash( $_POST['table_name'] ) ) : '',
			'seats'      => isset( $_POST['seats'] ) ? absint( $_POST['seats'] ) : 4,
			'area_id'    => isset( $_POST['area_id'] ) ? absint( $_POST['area_id'] ) : 0,
			'sort_order' => isset( $_POST['sort_order'] ) ? (int) $_POST['sort_order'] : 0,
			'shape'      => isset( $_POST['shape'] ) ? sanitize_key( wp_unslash( $_POST['shape'] ) ) : '',
		);
		self::back( Floor::save_table( $id, $data ), 'table_saved' );
	}

	/**
	 * Archive a table.
	 */
	public static function handle_archive_table() {
		self::guard();
		$id = isset( $_POST['table_id'] ) ? absint( $_POST['table_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the id is part of the nonce action, checked on the next line.
		check_admin_referer( 'seatora_archive_table_' . $id );
		self::back( Floor::archive_table( $id ), 'table_removed' );
	}

	/**
	 * Render.
	 */
	public static function render() {
		$areas  = Floor::areas();
		$tables = Floor::tables();
		$names  = array();
		foreach ( $areas as $area ) {
			$names[ (int) $area->id ] = $area->name;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only query args.
		$notice     = isset( $_GET['seatora_notice'] ) ? sanitize_key( $_GET['seatora_notice'] ) : '';
		$error      = isset( $_GET['seatora_error'] ) ? sanitize_text_field( wp_unslash( $_GET['seatora_error'] ) ) : '';
		$edit_table = isset( $_GET['edit_table'] ) ? Floor::get_table( absint( $_GET['edit_table'] ) ) : null;
		$designer   = isset( $_GET['view'] ) && 'designer' === sanitize_key( $_GET['view'] );
		$edit_area  = null;
		if ( isset( $_GET['edit_area'] ) ) {
			foreach ( $areas as $area ) {
				if ( absint( $_GET['edit_area'] ) === (int) $area->id ) {
					$edit_area = $area;
				}
			}
		}
		// phpcs:enable
		$messages = array(
			'area_saved'    => __( 'Area saved.', 'seatora' ),
			'area_deleted'  => __( 'Area deleted.', 'seatora' ),
			'table_saved'   => __( 'Table saved.', 'seatora' ),
			'table_removed' => __( 'Table removed from the floor.', 'seatora' ),
		);
		$post_url = admin_url( 'admin-post.php' );
		?>
		<div class="wrap seatora-page seatora-wide">
			<div class="seatora-page-head">
				<div>
					<h1><?php esc_html_e( 'Tables', 'seatora' ); ?></h1>
					<p class="seatora-dash__date"><?php esc_html_e( 'The tables and areas staff see on the POS floor screen.', 'seatora' ); ?></p>
				</div>
			</div>
			<hr class="wp-header-end" />

			<nav class="seatora-newrow seatora-viewswitch" aria-label="<?php esc_attr_e( 'View', 'seatora' ); ?>">
				<a class="button <?php echo $designer ? 'button-secondary' : 'button-primary'; ?> seatora-newrow__btn" href="<?php echo esc_url( self::url() ); ?>"<?php echo $designer ? '' : ' aria-current="page"'; ?>><span class="dashicons dashicons-list-view" aria-hidden="true"></span><?php esc_html_e( 'List of tables', 'seatora' ); ?></a>
				<a class="button <?php echo $designer ? 'button-primary' : 'button-secondary'; ?> seatora-newrow__btn" href="<?php echo esc_url( self::url( array( 'view' => 'designer' ) ) ); ?>"<?php echo $designer ? ' aria-current="page"' : ''; ?>><span class="dashicons dashicons-layout" aria-hidden="true"></span><?php esc_html_e( 'Floor designer', 'seatora' ); ?></a>
			</nav>
			<?php if ( isset( $messages[ $notice ] ) ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $messages[ $notice ] ); ?></p></div>
			<?php endif; ?>
			<?php if ( $error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>

			<?php if ( $designer ) : ?>
				<?php self::render_designer(); ?>
			<?php else : ?>
			<div class="seatora-split">
				<div class="seatora-split__side">
					<section class="seatora-box form-wrap">
						<header class="seatora-box__head">
							<h2 class="seatora-box__title"><?php echo $edit_table ? esc_html__( 'Edit table', 'seatora' ) : esc_html__( 'Add table', 'seatora' ); ?></h2>
						</header>
						<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="seatora-form seatora-box__body">
							<input type="hidden" name="action" value="seatora_save_table" />
							<input type="hidden" name="table_id" value="<?php echo esc_attr( $edit_table ? $edit_table->id : 0 ); ?>" />
							<?php wp_nonce_field( 'seatora_save_table' ); ?>
							<div class="form-field">
								<label for="seatora-table-name"><?php esc_html_e( 'Name or number', 'seatora' ); ?></label>
								<input type="text" id="seatora-table-name" name="table_name" maxlength="50" required value="<?php echo esc_attr( $edit_table ? $edit_table->name : '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. T1', 'seatora' ); ?>" />
							</div>
							<div class="form-field">
								<label for="seatora-seats"><?php esc_html_e( 'Seats', 'seatora' ); ?></label>
								<input type="number" id="seatora-seats" name="seats" min="1" max="99" style="width:6em" value="<?php echo esc_attr( $edit_table ? $edit_table->seats : 4 ); ?>" />
							</div>
							<div class="form-field">
								<label for="seatora-shape"><?php esc_html_e( 'Shape', 'seatora' ); ?></label>
								<select id="seatora-shape" name="shape">
									<?php foreach ( self::shape_labels() as $key => $label ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $edit_table ? $edit_table->shape : 'square', $key ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="form-field">
								<label for="seatora-area"><?php esc_html_e( 'Area', 'seatora' ); ?></label>
								<select id="seatora-area" name="area_id">
									<option value="0"><?php esc_html_e( '— No area —', 'seatora' ); ?></option>
									<?php foreach ( $areas as $area ) : ?>
										<option value="<?php echo esc_attr( $area->id ); ?>" <?php selected( $edit_table ? (int) $edit_table->area_id : 0, (int) $area->id ); ?>><?php echo esc_html( $area->name ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="form-field">
								<label for="seatora-table-order"><?php esc_html_e( 'Order', 'seatora' ); ?></label>
								<input type="number" id="seatora-table-order" name="sort_order" style="width:6em" value="<?php echo esc_attr( $edit_table ? $edit_table->sort_order : 0 ); ?>" />
							</div>
							<p class="submit">
								<?php submit_button( $edit_table ? __( 'Update table', 'seatora' ) : __( 'Add table', 'seatora' ), 'primary', 'submit', false ); ?>
								<?php if ( $edit_table ) : ?>
									<a class="button" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Cancel', 'seatora' ); ?></a>
								<?php endif; ?>
							</p>
						</form>
					</section>

					<section class="seatora-box form-wrap">
						<header class="seatora-box__head">
							<h2 class="seatora-box__title"><?php echo $edit_area ? esc_html__( 'Edit area', 'seatora' ) : esc_html__( 'Add area', 'seatora' ); ?></h2>
						</header>
						<form method="post" action="<?php echo esc_url( $post_url ); ?>" class="seatora-box__body">
							<p class="seatora-muted"><?php esc_html_e( 'Areas group tables on the floor screen, e.g. Ground floor, Rooftop.', 'seatora' ); ?></p>
							<input type="hidden" name="action" value="seatora_save_area" />
							<input type="hidden" name="area_id" value="<?php echo esc_attr( $edit_area ? $edit_area->id : 0 ); ?>" />
							<?php wp_nonce_field( 'seatora_save_area' ); ?>
							<div class="form-field">
								<label for="seatora-area-name"><?php esc_html_e( 'Area name', 'seatora' ); ?></label>
								<input type="text" id="seatora-area-name" name="area_name" maxlength="100" required value="<?php echo esc_attr( $edit_area ? $edit_area->name : '' ); ?>" />
							</div>
							<div class="form-field">
								<label for="seatora-area-order"><?php esc_html_e( 'Order', 'seatora' ); ?></label>
								<input type="number" id="seatora-area-order" name="sort_order" style="width:6em" value="<?php echo esc_attr( $edit_area ? $edit_area->sort_order : 0 ); ?>" />
							</div>
							<p class="submit">
								<?php submit_button( $edit_area ? __( 'Update area', 'seatora' ) : __( 'Add area', 'seatora' ), 'secondary', 'submit', false ); ?>
								<?php if ( $edit_area ) : ?>
									<a class="button" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Cancel', 'seatora' ); ?></a>
								<?php endif; ?>
							</p>
						</form>
					</section>
				</div>

				<div class="seatora-split__main">
					<div class="seatora-listcard">
						<div class="seatora-listcard__bar">
							<h2 class="seatora-listcard__title">
								<?php
								$seats = array_sum( array_map( 'intval', wp_list_pluck( $tables, 'seats' ) ) );
								/* translators: 1: number of tables, 2: number of seats. */
								echo esc_html( sprintf( __( '%1$s tables · %2$s seats', 'seatora' ), number_format_i18n( count( $tables ) ), number_format_i18n( $seats ) ) );
								?>
							</h2>
						</div>
						<?php if ( ! $tables ) : ?>
							<div class="seatora-empty seatora-empty--ruled">
								<span class="seatora-empty__icon dashicons dashicons-grid-view" aria-hidden="true"></span>
								<p class="seatora-empty__title"><?php esc_html_e( 'No tables yet.', 'seatora' ); ?></p>
								<p class="seatora-empty__text"><?php esc_html_e( 'Add your first table with the form.', 'seatora' ); ?></p>
							</div>
						<?php else : ?>
						<table class="widefat seatora-stack">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Table', 'seatora' ); ?></th>
									<th><?php esc_html_e( 'Seats', 'seatora' ); ?></th>
									<th><?php esc_html_e( 'Area', 'seatora' ); ?></th>
									<th></th>
								</tr>
							</thead>
							<tbody>
							<?php foreach ( $tables as $table ) : ?>
								<tr>
									<td data-label="<?php esc_attr_e( 'Table', 'seatora' ); ?>"><strong><?php echo esc_html( $table->name ); ?></strong></td>
									<td data-label="<?php esc_attr_e( 'Seats', 'seatora' ); ?>"><?php echo esc_html( $table->seats ); ?></td>
									<td data-label="<?php esc_attr_e( 'Area', 'seatora' ); ?>"><?php echo esc_html( isset( $names[ (int) $table->area_id ] ) ? $names[ (int) $table->area_id ] : '—' ); ?></td>
									<td class="seatora-num">
										<a href="<?php echo esc_url( self::url( array( 'edit_table' => $table->id ) ) ); ?>"><?php esc_html_e( 'Edit', 'seatora' ); ?></a>
										<form method="post" action="<?php echo esc_url( $post_url ); ?>" style="display:inline">
											<input type="hidden" name="action" value="seatora_archive_table" />
											<input type="hidden" name="table_id" value="<?php echo esc_attr( $table->id ); ?>" />
											<?php wp_nonce_field( 'seatora_archive_table_' . $table->id ); ?>
											| <button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Remove', 'seatora' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<?php endif; ?>
					</div>

					<?php if ( $areas ) : ?>
						<div class="seatora-listcard">
							<div class="seatora-listcard__bar">
								<h2 class="seatora-listcard__title"><?php esc_html_e( 'Areas', 'seatora' ); ?></h2>
							</div>
							<table class="widefat">
								<tbody>
								<?php foreach ( $areas as $area ) : ?>
									<tr>
										<td><?php echo esc_html( $area->name ); ?></td>
										<td class="seatora-num">
											<a href="<?php echo esc_url( self::url( array( 'edit_area' => $area->id ) ) ); ?>"><?php esc_html_e( 'Edit', 'seatora' ); ?></a>
											<form method="post" action="<?php echo esc_url( $post_url ); ?>" style="display:inline">
												<input type="hidden" name="action" value="seatora_delete_area" />
												<input type="hidden" name="area_id" value="<?php echo esc_attr( $area->id ); ?>" />
												<?php wp_nonce_field( 'seatora_delete_area_' . $area->id ); ?>
												| <button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete', 'seatora' ); ?></button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
				</div>
			</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Table shapes with their labels.
	 *
	 * @return array<string,string>
	 */
	public static function shape_labels() {
		return array(
			'round'  => __( 'Round', 'seatora' ),
			'square' => __( 'Square', 'seatora' ),
			'rect'   => __( 'Rectangle', 'seatora' ),
		);
	}

	/**
	 * Map areas for the JS (see Floor::map_areas()).
	 *
	 * @param array[] $tables Tables with layout.
	 * @return array[]
	 */
	public static function map_areas( array $tables ) {
		return Floor::map_areas( $tables );
	}

	/**
	 * Floor designer: drag tables on a canvas, resize, change shape, save.
	 */
	private static function render_designer() {
		$tables = Floor::tables_with_layout();
		if ( ! $tables ) {
			?>
			<div class="seatora-empty seatora-empty--ruled">
				<p class="seatora-empty__title"><?php esc_html_e( 'No tables yet.', 'seatora' ); ?></p>
				<p class="seatora-empty__text"><?php esc_html_e( 'Add tables in the list first, then arrange them here.', 'seatora' ); ?></p>
				<a class="button button-primary" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Go to the list', 'seatora' ); ?></a>
			</div>
			<?php
			return;
		}
		$config = array(
			'tables'  => $tables,
			'areas'   => self::map_areas( $tables ),
			'canvas'  => array(
				'w' => Floor::CANVAS_W,
				'h' => Floor::CANVAS_H,
			),
			'postUrl' => admin_url( 'admin-post.php' ),
			'nonce'   => wp_create_nonce( 'seatora_save_layout' ),
			'editUrl' => self::url( array( 'edit_table' => '__ID__' ) ),
			'labels'  => self::map_labels(),
		);
		?>
		<div class="seatora-box seatora-designer" data-seatora-designer="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
			<header class="seatora-box__head">
				<h2 class="seatora-box__title"><?php esc_html_e( 'Floor designer', 'seatora' ); ?></h2>
				<span class="seatora-designer__bar">
					<span class="seatora-designer__status" data-map-status aria-live="polite"></span>
					<button type="button" class="button button-primary" data-map-save disabled><?php esc_html_e( 'Save layout', 'seatora' ); ?></button>
				</span>
			</header>
			<div class="seatora-designer__body">
				<aside class="seatora-designer__side" data-map-inspector></aside>
				<div class="seatora-map" data-map-wrap>
					<div data-map-stage></div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Strings used by the map JS (designer and booking picker).
	 *
	 * @return array<string,string>
	 */
	public static function map_labels() {
		return array(
			'seats'   => __( 'seats', 'seatora' ),
			'round'   => __( 'Round', 'seatora' ),
			'square'  => __( 'Square', 'seatora' ),
			'rect'    => __( 'Rectangle', 'seatora' ),
			'shape'   => __( 'Shape', 'seatora' ),
			'pick'    => __( 'Click a table to select it. Drag it to move it.', 'seatora' ),
			'hint'    => __( 'Drag the corner to resize. Arrow keys move the table.', 'seatora' ),
			'edit'    => __( 'Edit name, seats or area', 'seatora' ),
			'unsaved' => __( 'Unsaved changes', 'seatora' ),
			'saving'  => __( 'Saving…', 'seatora' ),
			'saved'   => __( 'Layout saved.', 'seatora' ),
			'other'   => __( 'Another floor: one booking can only use tables from the same floor.', 'seatora' ),
			'error'   => __( 'Could not save. Reload and try again.', 'seatora' ),
		);
	}
}
