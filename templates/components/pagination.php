<?php
/**
 * Pagination component.
 *
 * @package BagheriAdminPanel
 *
 * @var int    $total   Total items.
 * @var int    $paged   Current page (1-based).
 * @var int    $per     Per page.
 * @var string $baseUrl Base URL (may include other query args).
 * @var array  $args    Extra query args to preserve (optional).
 */

defined( 'ABSPATH' ) || exit;

$total   = isset( $total ) ? (int) $total : 0;
$paged   = max( 1, isset( $paged ) ? (int) $paged : 1 );
$per     = max( 1, isset( $per ) ? (int) $per : 20 );
$baseUrl = isset( $baseUrl ) ? $baseUrl : '';
$args    = isset( $args ) && is_array( $args ) ? $args : array();

$pages = (int) ceil( $total / $per );
if ( $pages <= 1 ) {
	return;
}

$from = ( ( $paged - 1 ) * $per ) + 1;
$to   = min( $total, $paged * $per );

$link = static function ( $p ) use ( $baseUrl, $args ) {
	$q = $args;
	$q['paged'] = $p;
	$sep = false === strpos( $baseUrl, '?' ) ? '?' : '&';
	return $baseUrl . $sep . http_build_query( $q );
};

// Build page window: 1 … around current … last.
$window = array();
$window[] = 1;
for ( $i = max( 2, $paged - 2 ); $i <= min( $pages - 1, $paged + 2 ); $i++ ) {
	$window[] = $i;
}
if ( $pages > 1 ) {
	$window[] = $pages;
}
$window = array_values( array_unique( $window ) );
sort( $window );
?>
<div class="bap-pagination">
	<div class="bap-pagination-info">
		نمایش <?php echo esc_html( bap_fa_digits( $from ) ); ?> تا <?php echo esc_html( bap_fa_digits( $to ) ); ?> از <?php echo esc_html( bap_fa_digits( $total ) ); ?> مورد
	</div>
	<div class="bap-pagination-links">
		<a class="bap-page-link<?php echo $paged <= 1 ? ' is-disabled' : ''; ?>" href="<?php echo esc_url( $link( max( 1, $paged - 1 ) ) ); ?>" aria-label="صفحه قبل">قبلی</a>
		<?php
		$prev = 0;
		foreach ( $window as $w ) :
			if ( $prev && $w - $prev > 1 ) :
				?>
				<span class="bap-page-link is-disabled">…</span>
				<?php
			endif;
			$prev = $w;
			?>
			<?php if ( $w === $paged ) : ?>
				<span class="bap-page-link is-current" aria-current="page"><?php echo esc_html( bap_fa_digits( $w ) ); ?></span>
			<?php else : ?>
				<a class="bap-page-link" href="<?php echo esc_url( $link( $w ) ); ?>"><?php echo esc_html( bap_fa_digits( $w ) ); ?></a>
			<?php endif; ?>
		<?php endforeach; ?>
		<a class="bap-page-link<?php echo $paged >= $pages ? ' is-disabled' : ''; ?>" href="<?php echo esc_url( $link( min( $pages, $paged + 1 ) ) ); ?>" aria-label="صفحه بعد">بعدی</a>
	</div>
</div>
