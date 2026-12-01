<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Barcode menu page has been replaced.
 * Inventory operations (increase/decrease) are now tabs in view_products.php.
 * Local sale orders are now created via add_order.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
include('init.php');
header('Location: ' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_products.php');
exit();
?>
