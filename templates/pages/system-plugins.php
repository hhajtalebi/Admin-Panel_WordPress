<?php
/** Installed plugin management, site administrator only. */
defined( 'ABSPATH' ) || exit;
if ( ! current_user_can( 'manage_options' ) || ! is_super_admin() ) { wp_die( 'دسترسی غیرمجاز', '', array( 'response' => 403 ) ); }
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$plugins = get_plugins();
$updates = get_site_transient( 'update_plugins' );
?>
<div class="bap-guide"><?php echo bap_icon( 'info', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span>افزونه‌های نصب‌شده را ببینید و با تأیید فعال یا غیرفعال کنید. پنل باقری و ووکامرس برای جلوگیری از قطع فروشگاه محافظت شده‌اند. نصب از فایل ZIP در این صفحه انجام می‌شود؛ حذف افزونه غیرفعال از این صفحه ممکن است و ممکن است اطلاعات آن را نیز پاک کند؛ به‌روزرسانی‌های شناسایی‌شده وردپرس در همین صفحه نمایش داده می‌شوند. در شبکه چندسایتی این صفحه فقط نمایشی است.</span></div>
<?php if ( ! is_multisite() && current_user_can( 'install_plugins' ) ) : ?>
<form class="bap-card" method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-bottom:16px"><div class="bap-card-head"><div class="bap-card-title">نصب افزونه از ZIP</div></div><div class="bap-card-body">
<input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="system_install_zip"><input type="hidden" name="package_type" value="plugin"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<label class="bap-label" for="bap-plugin-zip">بسته افزونه مورد اعتماد (ZIP)</label><input id="bap-plugin-zip" type="file" name="package" accept=".zip,application/zip" required><p class="bap-help">حداکثر <?php echo esc_html( size_format( min( 50 * MB_IN_BYTES, wp_max_upload_size() ) ) ); ?>. نصب بدون فعال‌سازی و بدون جایگزینی نسخه نصب‌شده انجام می‌شود؛ فقط فایل مورد اعتماد بارگذاری کنید.</p><label class="bap-check"><input type="checkbox" name="confirm_sensitive" value="1" required> از قابل اعتماد بودن بسته و داشتن نسخه پشتیبان اطمینان دارم.</label><button class="bap-btn bap-btn-accent" type="submit" style="margin-top:10px">نصب افزونه</button></div></form>
<?php endif; ?>
<div class="bap-card"><div class="bap-card-head"><div class="bap-card-title">افزونه‌های نصب‌شده <span class="bap-badge tone-neutral"><?php echo esc_html( bap_fa_digits( count( $plugins ) ) ); ?></span></div></div><div class="bap-table-wrap"><table class="bap-table"><thead><tr><th>افزونه</th><th>نسخه</th><th>وضعیت</th><th>عملیات</th></tr></thead><tbody>
<?php foreach ( $plugins as $file => $plugin ) : $active = is_plugin_active( $file ); $protected = in_array( $file, array( BAP_PLUGIN_BASENAME, 'woocommerce/woocommerce.php' ), true ); $cap = $active ? 'deactivate_plugin' : 'activate_plugin'; ?>
<tr><td><strong><?php echo esc_html( $plugin['Name'] ); ?></strong><div class="row-sub"><?php echo esc_html( wp_strip_all_tags( $plugin['Description'] ) ); ?></div></td><td><?php echo esc_html( $plugin['Version'] ); ?></td><td><span class="bap-badge tone-<?php echo $active ? 'success' : 'neutral'; ?>"><?php echo $active ? 'فعال' : 'غیرفعال'; ?></span></td><td>
<?php if ( ! $protected && ! is_multisite() && current_user_can( $cap, $file ) ) : ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="system_plugin_toggle"><input type="hidden" name="plugin_file" value="<?php echo esc_attr( $file ); ?>"><input type="hidden" name="operation" value="<?php echo $active ? 'deactivate' : 'activate'; ?>"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><label class="bap-check"><input type="checkbox" name="confirm_sensitive" value="1" required> تأیید تغییر</label><button type="submit" class="bap-btn bap-btn-outline bap-btn-sm"><?php echo $active ? 'غیرفعال‌سازی' : 'فعال‌سازی'; ?></button></form>
<?php elseif ( $protected ) : ?><span class="bap-help">محافظت‌شده</span><?php else : ?><span class="bap-help">—</span><?php endif; ?>
<?php $update = is_object( $updates ) && isset( $updates->response[ $file ] ) ? (array) $updates->response[ $file ] : array(); ?>
<?php if ( ! is_multisite() && current_user_can( 'update_plugins' ) && ! empty( $update['package'] ) && ! empty( $update['new_version'] ) && BAP_PLUGIN_BASENAME !== $file ) : ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px"><input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="system_update_package"><input type="hidden" name="package_type" value="plugin"><input type="hidden" name="package_id" value="<?php echo esc_attr( $file ); ?>"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<label class="bap-check"><input type="checkbox" name="confirm_sensitive" value="1" required> پشتیبان دارم و به‌روزرسانی را تأیید می‌کنم</label><button type="submit" class="bap-btn bap-btn-accent bap-btn-sm">به‌روزرسانی به <?php echo esc_html( $update['new_version'] ); ?></button></form>
<?php endif; ?>
<?php if ( ! is_multisite() && ! $active && ! $protected && current_user_can( 'delete_plugins' ) ) : ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px"><input type="hidden" name="action" value="bap_action"><input type="hidden" name="do" value="system_delete_package"><input type="hidden" name="package_type" value="plugin"><input type="hidden" name="package_id" value="<?php echo esc_attr( $file ); ?>"><?php echo bap_nonce_field( 'bap_admin_post' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
<label class="bap-check"><input type="checkbox" name="confirm_sensitive" value="1" required> حذف دائمی و احتمال حذف اطلاعات را تأیید می‌کنم</label><button type="submit" class="bap-btn bap-btn-danger bap-btn-sm">حذف دائمی</button></form>
<?php endif; ?>
</td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
