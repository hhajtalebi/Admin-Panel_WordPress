<?php
/**
 * Alert component.
 *
 * @package BagheriAdminPanel
 *
 * @var string $tone    info|success|warning|error
 * @var string $message Message text (plain).
 * @var bool   $dismiss Show close button.
 */

defined( 'ABSPATH' ) || exit;

$tone    = isset( $tone ) ? $tone : 'info';
$message = isset( $message ) ? $message : '';
$dismiss = ! empty( $dismiss );
$icons   = array(
	'success' => 'check',
	'error'   => 'warning',
	'warning' => 'warning',
	'info'    => 'info',
);
$icon    = isset( $icons[ $tone ] ) ? $icons[ $tone ] : 'info';
?>
<div class="bap-alert tone-<?php echo esc_attr( $tone ); ?>" role="<?php echo 'error' === $tone ? 'alert' : 'status'; ?>">
	<span class="bap-alert-icon"><?php echo bap_icon( $icon, 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
	<div class="bap-alert-body"><?php echo esc_html( $message ); ?></div>
	<?php if ( $dismiss ) : ?>
		<button type="button" class="bap-alert-close" aria-label="بستن"><?php echo bap_icon( 'close', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
	<?php endif; ?>
</div>
