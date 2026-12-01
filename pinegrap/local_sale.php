<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * local_sale.php has been replaced by add_order.php.
 * Local orders now use the standard orders table with type='local'.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
include('init.php');
header('Location: ' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/add_order.php');
exit();
?>
