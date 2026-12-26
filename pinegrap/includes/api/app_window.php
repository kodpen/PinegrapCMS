<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Application Access: the window an application opens in. Whether its Save
 * changes anything, the window's style, and the tag of its script
 * (assets/js/api_app_window.js: the tab marks, the foot, the question
 * before a change is dropped). Its markup is in app_drawer_view.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_API_PANEL')) {
	exit;
}

// The addresses of an allow list as the window's chips hold them. Pure.
function api_app_ip_list($text) {

	return array_values(array_filter(preg_split('/[\s,;]+/', (string)$text), 'strlen'));

}

// The fields a Save of the window changes, by name; an empty list writes
// nothing and logs nothing. Compared as the window shows them, because the
// stored form can differ while nothing was touched: a scope no row offers
// any more, an end date with another hour, a list parted with spaces.
//   $row    the stored api_apps row
//   $posted name, description, status, ip_allowlist, expires (timestamp),
//           rate (null: not given, the stored one stays), scopes (list)
//   $groups api_scope_groups()
// Pure.
function api_app_save_changes($row, $posted, $groups) {

	$line = function ($text) {
		return trim(str_replace(array("\r", "\n"), '', (string)$text));
	};

	$day = function ($timestamp) {
		return ((int)$timestamp > 0) ? date('Y-m-d', (int)$timestamp) : '';
	};

	$stored_scopes = json_decode((string)$row['scopes'], true);

	$changes = array();

	foreach (array('name', 'description') as $field) {
		if ($line($row[$field]) !== $line($posted[$field])) { $changes[] = $field; }
	}

	if (($row['status'] === 'active') !== ($posted['status'] === 'active')) { $changes[] = 'status'; }

	if (api_app_ip_list($row['ip_allowlist']) !== api_app_ip_list($posted['ip_allowlist'])) { $changes[] = 'ip_allowlist'; }

	if ($day($row['expires_at']) !== $day($posted['expires'])) { $changes[] = 'expires_at'; }

	if (($posted['rate'] !== null) && ((int)$row['rate_limit_per_min'] !== (int)$posted['rate'])) { $changes[] = 'rate_limit_per_min'; }

	foreach ($groups as $group) {
		if (api_app_reach_choice(is_array($stored_scopes) ? $stored_scopes : array(), $group) !== api_app_reach_choice($posted['scopes'], $group)) {
			$changes[] = 'scopes';
			break;
		}
	}

	return $changes;

}

// The own rules of the application's window and of New application's over the
// dialog's. The height does not follow the tab or the step, so the tabs and
// the buttons stay where they are; on a phone each is a full sheet.
function api_app_window_style() {

	return '
<style>
@layer custom {
	@media (min-width: 768px) {
		#api_window, #api_new { height: min(46rem, calc(100dvh - 3.5rem)); }
	}
	#api_window > form, #api_new > form { height: 100%; }
	#n_done_ack_field { flex: 1 1 0; }
	#api_window [data-mask-of], #api_new [data-mask-of] { overflow: hidden; white-space: nowrap; }
	#nc_env_copy { height: auto; min-height: 28px; max-width: 100%; padding-block: 4px; line-height: 1.3; white-space: normal; }
	#api_window .stepper .pg-list-row-title, #api_new .stepper .pg-list-row-title { white-space: normal; }
	#api_window .dialog-body, #api_new .dialog-body { flex: 1 1 auto; }
	#api_window .pg-sm-drawer-bar { flex: none; }
	.api-tab-mark { display: inline-flex; align-items: center; margin-inline-start: 6px; }
	.api-tab-mark[hidden] { display: none; }
	.api-tab-mark::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: var(--pg-accent); }
	@media (max-width: 767.98px) {
		#api_window .dialog-footer .pg-button, #api_new .dialog-footer .pg-button { min-height: 44px; }
	}
}
</style>';

}

// The script tag, with the file's time so a changed file is fetched again.
function api_app_window_script_tag() {

	$file = PG_FUNCTIONS_DIR . '/assets/js/api_app_window.js';

	return '<script defer src="' . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/api_app_window.js?v=' . (int)@filemtime($file) . '"></script>';

}
