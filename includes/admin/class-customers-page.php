<?php
/**
 * Admin: customers.
 *
 * @package Seatora
 */

namespace Seatora\Admin;

use Seatora\Audit_Log;
use Seatora\Customers\Customers;
use Seatora\Roles;

defined( 'ABSPATH' ) || exit;

/**
 * Customers page.
 */
final class Customers_Page {

	const SLUG = 'seatora-customers';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_post_seatora_customer_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_seatora_customer_erase', array( __CLASS__, 'handle_erase' ) );
	}

	/**
	 * URL.
	 *
	 * @param array $args Query args.
	 * @return string
	 */
	public static function url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Save name / email / note.
	 */
	public static function handle_save() {
		if ( ! current_user_can( Roles::MANAGE ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'seatora' ), 403 );
		}
		$id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the id is part of the nonce action, checked on the next line.
		check_admin_referer( 'seatora_customer_' . $id );
		$result = Customers::update(
			$id,
			array(
				'first_name' => isset( $_POST['first_name'] ) ? sanitize_text_field( wp_unslash( $_POST['first_name'] ) ) : '',
				'last_name'  => isset( $_POST['last_name'] ) ? sanitize_text_field( wp_unslash( $_POST['last_name'] ) ) : '',
				'email'      => isset( $_POST['email'] ) ? sanitize_text_field( wp_unslash( $_POST['email'] ) ) : '',
				'note'       => isset( $_POST['note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) : '',
			)
		);
		$args   = is_wp_error( $result )
			? array(
				'edit'          => $id,
				'seatora_error' => rawurlencode( $result->get_error_message() ),
			)
			: array( 'seatora_notice' => 'saved' );
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/**
	 * Delete a customer's personal data.
	 */
	public static function handle_erase() {
		if ( ! current_user_can( Roles::MANAGE ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'seatora' ), 403 );
		}
		$id = isset( $_POST['customer_id'] ) ? absint( $_POST['customer_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the id is part of the nonce action, checked on the next line.
		check_admin_referer( 'seatora_customer_erase_' . $id );
		if ( Customers::erase( $id ) ) {
			Audit_Log::add(
				'customer_erased',
				array(
					'object_type' => 'customer',
					'object_id'   => $id,
				)
			);
		}
		wp_safe_redirect( self::url( array( 'seatora_notice' => 'erased' ) ) );
		exit;
	}

	/**
	 * Render.
	 */
	public static function render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$edit   = isset( $_GET['edit'] ) ? Customers::get( absint( $_GET['edit'] ) ) : null;
		$notice = isset( $_GET['seatora_notice'] ) ? sanitize_key( $_GET['seatora_notice'] ) : '';
		$error  = isset( $_GET['seatora_error'] ) ? sanitize_text_field( wp_unslash( $_GET['seatora_error'] ) ) : '';
		// phpcs:enable
		$table = new Customers_List_Table( $search );
		$table->prepare_items();
		$total = (int) $table->get_pagination_arg( 'total_items' );
		$post  = admin_url( 'admin-post.php' );
		?>
		<div class="wrap seatora-page seatora-wide">
			<div class="seatora-page-head">
				<div>
					<h1><?php esc_html_e( 'Customers', 'seatora' ); ?></h1>
					<p class="seatora-dash__date"><?php esc_html_e( 'Customers are added automatically from table bookings and when staff add a phone number to an order.', 'seatora' ); ?></p>
				</div>
			</div>
			<hr class="wp-header-end" />
			<?php if ( 'saved' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Customer saved.', 'seatora' ); ?></p></div>
			<?php elseif ( 'erased' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Customer deleted. Their bookings and orders no longer show their name or contact details.', 'seatora' ); ?></p></div>
			<?php endif; ?>
			<?php if ( $error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>

			<?php if ( $edit ) : ?>
				<section class="seatora-box seatora-editbox">
					<header class="seatora-box__head">
						<h2 class="seatora-box__title">
							<?php
							/* translators: %s: phone number. */
							echo esc_html( sprintf( __( 'Edit customer %s', 'seatora' ), $edit->phone ) );
							?>
						</h2>
					</header>
					<form method="post" action="<?php echo esc_url( $post ); ?>" class="seatora-editbox__body">
						<input type="hidden" name="action" value="seatora_customer_save" />
						<input type="hidden" name="customer_id" value="<?php echo esc_attr( $edit->id ); ?>" />
						<?php wp_nonce_field( 'seatora_customer_' . $edit->id ); ?>
						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><label for="seatora-c-first"><?php esc_html_e( 'Name', 'seatora' ); ?></label></th>
								<td>
									<div class="seatora-namepair">
										<label><input type="text" id="seatora-c-first" name="first_name" maxlength="60" value="<?php echo esc_attr( $edit->first_name ); ?>" /><small><?php esc_html_e( 'First name', 'seatora' ); ?></small></label>
										<label><input type="text" id="seatora-c-last" name="last_name" maxlength="60" value="<?php echo esc_attr( $edit->last_name ); ?>" /><small><?php esc_html_e( 'Last name', 'seatora' ); ?></small></label>
									</div>
								</td>
							</tr>
							<tr><th scope="row"><label for="seatora-c-email"><?php esc_html_e( 'Email', 'seatora' ); ?></label></th><td><input id="seatora-c-email" name="email" type="email" class="regular-text" maxlength="100" value="<?php echo esc_attr( $edit->email ); ?>" /></td></tr>
							<tr><th scope="row"><label for="seatora-c-note"><?php esc_html_e( 'Note', 'seatora' ); ?></label></th><td><textarea id="seatora-c-note" name="note" class="regular-text" rows="3" maxlength="500" placeholder="<?php esc_attr_e( 'e.g. allergies, favourite table', 'seatora' ); ?>"><?php echo esc_textarea( $edit->note ); ?></textarea></td></tr>
						</table>
						<p class="submit">
							<?php submit_button( __( 'Save customer', 'seatora' ), 'primary', 'submit', false ); ?>
							<a class="button" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Cancel', 'seatora' ); ?></a>
						</p>
					</form>
					<form method="post" action="<?php echo esc_url( $post ); ?>" class="seatora-box__foot" data-seatora-confirm="<?php esc_attr_e( 'Delete this customer? Their name and contact details are removed from bookings and orders. This cannot be undone.', 'seatora' ); ?>">
						<input type="hidden" name="action" value="seatora_customer_erase" />
						<input type="hidden" name="customer_id" value="<?php echo esc_attr( $edit->id ); ?>" />
						<?php wp_nonce_field( 'seatora_customer_erase_' . $edit->id ); ?>
						<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Delete customer and their personal data', 'seatora' ); ?></button>
					</form>
				</section>
			<?php endif; ?>

			<div class="seatora-listcard">
				<div class="seatora-listcard__bar">
					<h2 class="seatora-listcard__title">
						<?php
						/* translators: %s: number of customers. */
						echo esc_html( sprintf( _n( '%s customer', '%s customers', $total, 'seatora' ), number_format_i18n( $total ) ) );
						?>
					</h2>
					<form method="get" class="seatora-daynav">
						<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
						<label class="screen-reader-text" for="seatora-c-search"><?php esc_html_e( 'Search customers', 'seatora' ); ?></label>
						<input id="seatora-c-search" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Name, phone or email', 'seatora' ); ?>" />
						<button class="button"><?php esc_html_e( 'Search', 'seatora' ); ?></button>
					</form>
				</div>

				<?php $table->display(); ?>
			</div>
		</div>
		<?php
	}
}
