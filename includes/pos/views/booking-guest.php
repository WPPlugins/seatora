<?php
/**
 * POS: new booking, step 2: who is coming.
 *
 * @package Seatora
 */

use Seatora\Floor\Floor;
use Seatora\Pos\Pos;

defined( 'ABSPATH' ) || exit;

$seatora_date  = Pos::arg( 'date' );
$seatora_time  = Pos::arg( 'time' );
$seatora_party = max( 1, absint( Pos::arg( 'party', 2 ) ) );
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only query args.
$seatora_picked = isset( $_GET['table_ids'] ) ? array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_GET['table_ids'] ) ) ) ) : array();
$seatora_names  = array();
$seatora_seats  = 0;
foreach ( $seatora_picked as $seatora_id ) {
	$seatora_table = Floor::get_table( $seatora_id );
	if ( $seatora_table ) {
		$seatora_names[] = $seatora_table->name;
		$seatora_seats  += (int) $seatora_table->seats;
	}
}
$seatora_change = Pos::url(
	array(
		'view'  => 'booking-new',
		'date'  => $seatora_date,
		'time'  => $seatora_time,
		'party' => $seatora_party,
	)
);
Pos::head( __( 'Guest details', 'seatora' ), $seatora_change, __( 'Back', 'seatora' ) );
?>
<section class="seatora-card seatora-recap">
	<div>
		<strong>
			<?php
			echo $seatora_names
				/* translators: 1: table names, 2: seats. */
				? esc_html( sprintf( __( '%1$s (%2$s seats)', 'seatora' ), implode( ' + ', $seatora_names ), $seatora_seats ) )
				: esc_html__( 'No table chosen', 'seatora' );
			?>
		</strong><br />
		<span>
			<?php
			/* translators: 1: day, 2: time, 3: number of people. */
			echo esc_html( sprintf( __( '%1$s · %2$s · %3$s', 'seatora' ), Pos::day( $seatora_date ), Pos::time( $seatora_time ), sprintf( _n( '%d person', '%d people', $seatora_party, 'seatora' ), $seatora_party ) ) );
			?>
		</span>
	</div>
	<a class="seatora-btn" href="<?php echo esc_url( $seatora_change ); ?>"><?php esc_html_e( 'Change', 'seatora' ); ?></a>
</section>

<?php
Pos::form(
	'booking_create',
	array(
		'date'      => $seatora_date,
		'time'      => $seatora_time,
		'party'     => $seatora_party,
		'table_ids' => $seatora_picked,
	)
);
?>
	<div class="seatora-grid">
		<p class="seatora-field">
			<label for="seatora-bg-first"><?php esc_html_e( 'First name', 'seatora' ); ?></label>
			<input type="text" id="seatora-bg-first" name="first_name" maxlength="60" autocomplete="off" required />
		</p>
		<p class="seatora-field">
			<label for="seatora-bg-last"><?php esc_html_e( 'Last name (optional)', 'seatora' ); ?></label>
			<input type="text" id="seatora-bg-last" name="last_name" maxlength="60" autocomplete="off" />
		</p>
		<p class="seatora-field">
			<label for="seatora-bg-phone"><?php esc_html_e( 'Phone', 'seatora' ); ?></label>
			<input type="tel" id="seatora-bg-phone" name="phone" maxlength="30" required />
		</p>
		<p class="seatora-field">
			<label for="seatora-bg-email"><?php esc_html_e( 'Email (optional)', 'seatora' ); ?></label>
			<input type="email" id="seatora-bg-email" name="email" maxlength="100" />
		</p>
		<p class="seatora-field is-full">
			<label for="seatora-bg-note"><?php esc_html_e( 'Note', 'seatora' ); ?></label>
			<input type="text" id="seatora-bg-note" name="note" maxlength="500" />
		</p>
	</div>
	<div class="seatora-actions">
		<button type="submit" class="seatora-btn is-primary is-big"><?php esc_html_e( 'Save booking', 'seatora' ); ?></button>
	</div>
</form>
