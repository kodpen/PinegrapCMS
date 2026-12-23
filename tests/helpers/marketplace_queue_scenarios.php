<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The scenarios of marketplace_queue_run.php: the last pieces of a product
 * sold on several marketplaces at once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_INIT_LOADED')) {
	exit;
}

// The first marketplace answers nothing from the start.
function scenario_silent_first(&$out)
{
	global $silent;

	$silent = array('n11');
	shop(array('n11', 'trendyol', 'etsy'), 3);
	stock(1);
	pass();
	pass();
}
