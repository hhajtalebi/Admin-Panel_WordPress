<?php
/** Installed theme management, site administrator only. */
defined( 'ABSPATH' ) || exit;
if ( ! current_user_can( 'manage_options' ) || ! is_super_admin() ) { wp_die( 'دسترسی غیرمجاز', '', array( 'response' => 403 ) ); }
$themes = wp_get_themes(); $current = get_stylesheet();
$updates = get_site_transient( 'update_themes' );
?>
<div class="bap-guide"><?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>قالب‌های نصب‌شده را ببینید و با تأیید تغییر دهید. تغییر قالب ظاهر فروشگاه را بلافاصله عوض می‌کند؛ ابتدا نسخه پشتیبان بگیرید. نصب از فایل ZIP در این صفحه انجام می‌شود. حذف قالب غیرفعال با محافظت از قالب‌های والد امکان‌پذیر است؛ به‌روزرسانی شناسایی‌شده وردپرس در همین صفحه و ویرایش فایل‌ها در پیشخوان اصلی انجام می‌شود؛ در شبکه چندسایتی این صفحه فقط نمایشی است.</span></div>
<?php if ( ! is_multisite() && current_user_can( 'install_themes' ) ) : ?>
<form class="bap-card" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:16px"><div class="bap-card-head"><div class="bap-card-title">نصب قالب از ZIP</div></div><div class="bap-card-body">
<input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="system_install_zip"><input type="hidden" name="package_type" value="theme"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<label class="bap-label" for="bap-theme-zip">بسته قالب مورد اعتماد (ZIP)</label><input id="bap-theme-zip" type="file" name="package" accept=".zip,application/zip" required><p class="bap-help">حداکثر <?php echo esc_html( size_format( min( 50 * MB_IN_BYTES, wp_max_upload_size() ) ) ); ?>. نصب بدون فعال‌سازی و بدون بازنویسی انجام می‌شود؛ قالب فرزند ممکن است به قالب والد نیاز داشته باشد.</p><label class="bap-check"><input type="checkbox" name="confirm_sensitive" value="1" required> از قابل اعتماد بودن بسته و داشتن نسخه پشتیبان اطمینان دارم.</label><button class="bap-btn bap-btn-accent" type="submit" style="margin-top:10px">نصب قالب</button></div></form>
<?php endif; ?>
<div class="bap-card"><div class="bap-card-head"><div class="bap-card-title">قالب‌های نصب‌شده</div></div><div class="bap-table-wrap"><table class="bap-table"><thead><tr><th>قالب</th><th>نسخه</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
<?php foreach ( $themes as $style => $theme ) : $active = $style === $current; $valid = ! $theme->errors(); ?>
<tr><td><strong><?php echo esc_html( $theme->get( 'Name' ) ); ?></strong><div class="row-sub"><?php echo esc_html( wp_strip_all_tags( $theme->get( 'Description' ) ) ); ?></div></td><td><?php echo esc_html( $theme->get( 'Version' ) ); ?></td><td><span class="bap-badge tone-<?php echo $active ? 'success' : ( $valid ? 'neutral' : 'danger' ); ?>"><?php echo $active ? 'قالب فعال' : ( $valid ? 'نصب‌شده' : 'نامعتبر' ); ?></span></td><td>
<?php if ( ! $active && $valid && ! is_multisite() && current_user_can( 'switch_themes' ) ) : ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="system_theme_switch"><input type="hidden" name="stylesheet" value="<?php echo esc_attr( $style ); ?>"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><label class="bap-check"><input type="checkbox" name="confirm_sensitive" value="1" required> تأیید تغییر قالب</label><button type="submit" class="bap-btn bap-btn-outline bap-btn-sm">فعال‌سازی قالب</button></form>
<?php else : ?><span class="bap-help">—</span><?php endif; ?>
<?php $update = is_object( $updates ) && isset( $updates->response[ $style ] ) ? (array) $updates->response[ $style ] : array(); ?>
<?php if ( ! is_multisite() && current_user_can( 'update_themes' ) && ! empty( $update['package'] ) && ! empty( $update['new_version'] ) ) : ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px"><input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="system_update_package"><input type="hidden" name="package_type" value="theme"><input type="hidden" name="package_id" value="<?php echo esc_attr( $style ); ?>"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<label class="bap-check"><input type="checkbox" name="confirm_sensitive" value="1" required> پشتیبان دارم و به‌روزرسانی را تأیید می‌کنم</label><button type="submit" class="bap-btn bap-btn-accent bap-btn-sm">به‌روزرسانی به <?php echo esc_html( $update['new_version'] ); ?></button></form>
<?php endif; ?>
<?php if ( ! is_multisite() && ! $active && $style !== get_template() && current_user_can( 'delete_themes' ) ) : ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px"><input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="system_delete_package"><input type="hidden" name="package_type" value="theme"><input type="hidden" name="package_id" value="<?php echo esc_attr( $style ); ?>"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<label class="bap-check"><input type="checkbox" name="confirm_sensitive" value="1" required> حذف دائمی و احتمال حذف اطلاعات را تأیید می‌کنم</label><button type="submit" class="bap-btn bap-btn-danger bap-btn-sm">حذف دائمی</button></form>
<?php endif; ?>
</td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
