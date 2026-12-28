<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the Site keeper's plan reader (site_keeper_plan.php) asks of the
 * Workspace while it reads a duty, for a test that runs in a PHP of its own
 * and whose duties name no area, scope or address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

defined('WS_ASSIST_TOKENS_MAX') || define('WS_ASSIST_TOKENS_MAX', 1000000);

foreach (array('ws_assist_scope_normalize', 'ws_assist_outside_web_normalize', 'ws_assist_area_rows') as $name) {
	if (!function_exists($name)) {
		eval('function ' . $name . '() { return array(); }');
	}
}

if (!function_exists('ws_scheduled_draft_text')) {
	function ws_scheduled_draft_text($value, $max)
	{
		return ws_scheduled_draft_line($value, $max);
	}
}
