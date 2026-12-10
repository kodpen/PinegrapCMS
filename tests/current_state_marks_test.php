<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the current and pressed state of panel controls: a link or
 * menu item printed with .active also carries aria-current, and a toggle
 * button whose chosen state is only a fill (.active, or btn-solid instead of
 * btn-outline) also carries aria-pressed, so a screen reader hears it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function current_state_marks_source($path)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $path);
}

function test_current_state_translations_links()
{
	$source = current_state_marks_source('translations.php');
	pg_assert_contains("(\$code === \$language) ? ' active\" aria-current=\"page' : ''", $source, 'language menu');
	pg_assert_contains("(\$key === \$filter) ? ' active\" aria-current=\"true' : ''", $source, 'filter tiles');
	// The rail's rows are drawn by one closure: the current one is marked there.
	pg_assert_contains("(\$current ? ' active pg-chosen-fill\" aria-current=\"page' : '')", $source, 'rail row: the Chosen item fill and aria-current');
	// All texts only with no page and no group: a chosen group is the one current row.
	pg_assert_contains("(\$page_id === 0) && (\$group === ''), 'bi-collection'", $source, 'all texts');
	pg_assert_contains("\$pid === \$page_id, ", $source, 'page list');
	pg_assert_contains("\$group_key === \$group, ", $source, 'group list');
	pg_assert_contains("<a class=\"page-link\"' . ((\$i === \$page_number) ? ' aria-current=\"page\"' : '')", $source, 'pager');
}

function test_current_state_nav_links()
{
	$pins = array(
		'erp_cashflow.php'               => array("(\$active === 'flow') ? ' is-active\" aria-current=\"page' : ''", "(\$active === 'forecast') ? ' is-active\" aria-current=\"page' : ''"),
		'erp_settings.php'               => array("((\$key === \$doc) ? ' active\" aria-current=\"page' : '')"),
		'cloudflare.php'                 => array("\$active_24h = (\$period === '24h') ? 'is-active\" aria-current=\"page' : '';", "\$active_30d = (\$period === '30d') ? 'is-active\" aria-current=\"page' : '';"),
		'view_parasut_inbox.php'         => array("\$tab_incoming_active = (\$tab === 'incoming') ? ' active\" aria-current=\"page' : '';", "\$tab_vkn_active      = (\$tab === 'vkn')      ? ' active\" aria-current=\"page' : '';"),
		'includes/settings/screen.php'   => array("(\$pg_settings_other_key === \$pg_settings_key) ? ' active\" aria-current=\"page' : ''"),
		'erp_invoices.php'               => array("((\$edoc_filter === \$edoc_key) ? ' active\" aria-current=\"page' : '')"),
	);

	foreach ($pins as $path => $needles) {
		$source = current_state_marks_source($path);
		foreach ($needles as $needle) {
			pg_assert_contains($needle, $source, $path);
		}
	}
}

function test_current_state_offer_editor_pressed()
{
	$template = current_state_marks_source('includes/templates/edit_offer.php');
	foreach (array('pg-if-period-open', 'pg-if-period-range', 'pg-if-scope-order', 'pg-if-scope-recipient') as $id) {
		pg_assert_contains('id="' . $id . '" aria-pressed="false"', $template, $id);
	}

	$script = current_state_marks_source('assets/js/offer_editor.js');
	pg_assert_contains('function pressed(button, on)', $script);
	pg_assert_contains("pressed(\$('#pg-if-period-open'), S.offer.period === 'open');", $script);
	pg_assert_contains("pressed(\$('#pg-if-period-range'), S.offer.period === 'range');", $script);
	pg_assert_contains("pressed(\$('#pg-if-scope-order'), S.offer.scope !== 'recipient');", $script);
	pg_assert_contains("pressed(\$('#pg-if-scope-recipient'), S.offer.scope === 'recipient');", $script);
	pg_assert_contains('function choiceButton(on)', $script);
	pg_assert_false(strpos($script, "? 'btn-solid theme-secondary' : 'btn-outline theme-secondary')") !== false, 'choice fill without aria-pressed');
	pg_assert_false(strpos($script, "? 'btn-outline theme-secondary' : 'btn-solid theme-secondary')") !== false, 'choice fill without aria-pressed');
}

function test_current_state_site_log_type_filter()
{
	$source = current_state_marks_source('view_log.php');
	pg_assert_contains("pg_list_seg_filters('view_log', 'type', array('' => lang('All')", $source, 'the type filters are the shared segments');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/look_list.php');
	$html = pg_list_seg_filters('view_log', 'type', array('' => 'All', 'site' => 'Site Log'), 'Type');
	pg_assert_contains('class="pg-seg-item active" aria-pressed="true" data-pg-list-filter="view_log" data-pg-filter-column="type" data-pg-filter-value=""', $html, 'All starts pressed');
	pg_assert_contains('aria-pressed="false" data-pg-list-filter="view_log" data-pg-filter-column="type" data-pg-filter-value="site"', $html);

	$driver = current_state_marks_source('assets/js/pg_list_table.js');
	pg_assert_contains("other.setAttribute('aria-pressed', (other === button) ? 'true' : 'false');", $driver, 'the driver moves the mark');
}

function test_current_state_sales_map_choices()
{
	$source = current_state_marks_source('includes/dashboard/widgets/widget_1.php');
	pg_assert_contains("(\$sm_view_key === \$sm_view) ? ' active\" aria-pressed=\"true' : '\" aria-pressed=\"false'", $source, 'map choice');
	pg_assert_contains("(\$sm_period_key === \$sales_map['period']) ? ' active\" aria-pressed=\"true' : '\" aria-pressed=\"false'", $source, 'period choice');
	pg_assert_contains('btn.setAttribute("aria-pressed", btn.getAttribute("data-smap") === mode ? "true" : "false");', $source);
	pg_assert_contains('btn.setAttribute("aria-pressed", btn.getAttribute("data-smap-view") === view ? "true" : "false");', $source);
}
