<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Cloudflare Tools screen layout (cloudflare.php): one column
 * of cards (Traffic, Cache, Images, Protection, DNS Records) under a head
 * that names the zone; DNS Records folds.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function cloudflare_screen_layout_source()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/cloudflare.php');

	return substr($source, (int) strpos($source, 'print pg_page_shell('));
}

function test_cloudflare_screen_is_one_column_of_cards()
{
	$source = cloudflare_screen_layout_source();

	pg_assert_true(strpos($source, 'order-1') === false && strpos($source, 'order-2') === false, 'no form and status columns');
	pg_assert_contains("'extra classes' => 'pg-measure-edit pg-measure-single'", $source, 'one centred column');

	// The five cards in their order.
	$at = 0;
	foreach (array('aria-labelledby="cf_traffic_title"', 'aria-labelledby="cf_cache_title"', '$image_vary_card', 'aria-labelledby="cf_protection_title"', '$dns_card') as $card) {
		$next = strpos($source, $card, $at);
		pg_assert_true($next !== false, $card . ' is there, after the card before it');
		$at = (int) $next;
	}

	// What left the page.
	foreach (array('cf_brotli', 'cf_rocket', 'toggle_brotli', 'toggle_rocket', 'Zone Logs', 'Audit Logs', 'Firewall Events', '$audit_rows', '$fw_rows', 'firewallEventsAdaptiveGroups', 'logs/audit') as $gone) {
		pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/cloudflare.php'), $gone) === false, $gone . ' left the page');
	}
}

function test_cloudflare_screen_head_names_the_zone()
{
	$source = cloudflare_screen_layout_source();

	pg_assert_contains("'heading_description' => \$zone_line", $source, 'the head line names the zone');
	pg_assert_contains("lang('Connection'), 'url' => OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/connections.php?service=cloudflare'", $source, 'Connection leads to the Cloudflare page on Connections');

	$zone = array('status' => 200, 'json' => array('success' => true, 'result' => array('name' => 'example.com', 'status' => 'active', 'plan' => array('name' => 'Free Website'))));
	pg_assert_same('example.com · Free Website · ' . lang('Active'), pg_cloudflare_zone_line($zone, 'saved.example'), 'name, plan and state');
	pg_assert_same('saved.example', pg_cloudflare_zone_line(array('status' => 403, 'json' => array('success' => false)), 'saved.example'), 'a failed read keeps the saved name');
	$zone['json']['result']['status'] = 'something_new';
	unset($zone['json']['result']['plan']);
	pg_assert_same('example.com · something_new', pg_cloudflare_zone_line($zone, ''), 'an unknown state as it came, no plan');
}

function test_cloudflare_screen_traffic_card()
{
	$source = cloudflare_screen_layout_source();

	pg_assert_contains('<div class="pg-figures" style="--pg-figures: 5;">', $source, 'the five figures share one row');
	pg_assert_true(substr_count($source, '<div class="pg-card pg-figure">') === 5, 'each figure is a figure card');
	pg_assert_true(substr_count($source, 'class="pg-seg-item ') === 3, 'the period has three choices');
	pg_assert_contains('<span class="pg-btn-label">\' . lang(\'Clear Cloudflare\\\'s cache\') . \'</span>', $source, 'the clear button names what it clears');
	pg_assert_contains("lang('Cloudflare development mode'), lang('Cloudflare serves nothing from its cache for three hours.')", $source, 'development mode is named Cloudflare\'s, with its line');
	pg_assert_true(strpos($source, "lang('Development Mode')") === false, 'no bare Development Mode');

	// The switch that clears Cloudflare with Pinegrap's cache comes first in
	// the card, before Cloudflare development mode.
	$together = strpos($source, "\$switch_row('cf_purge_together', 'toggle_purge_together'");
	pg_assert_true($together !== false, 'the purge-together switch is drawn');
	pg_assert_true($together < (int) strpos($source, "\$switch_row('cf_dev'"), 'it comes before development mode');
	pg_assert_contains("lang('Clear it together with Pinegrap\\'s cache'), lang('When Purge Cache runs in the panel or an upgrade finishes.')", $source, 'its name and line');
}

function test_cloudflare_screen_dns_card_folds()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/cloudflare.php');

	pg_assert_contains("'key'  => 'cloudflare-dns',", $source, 'DNS Records is a folded row');
	pg_assert_contains('), !$dns_folded)', $source, 'open unless the person folded it');
	pg_assert_contains("lang('Folded: the records are not read from Cloudflare.')", $source, 'folded, its line says the records are not read');
	pg_assert_contains('<span class="pg-btn-label">\' . lang(\'Add Record\') . \'</span>', $source, 'the Add Record label is in its span');
}

function test_cloudflare_screen_dns_dialogs_use_labelled_form_fields()
{
	$source = cloudflare_screen_layout_source();

	foreach (array('add', 'edit') as $prefix) {
		$start = strpos($source, '<dialog class="dialog" id="' . $prefix . 'Modal"');
		pg_assert_true($start !== false, $prefix . ' dialog is there');
		$dialog = substr($source, $start, strpos($source, '</dialog>', $start) - $start);

		pg_assert_contains('<div class="row g-5">', $dialog, $prefix . ' dialog lays its fields on a grid');
		pg_assert_true(strpos($dialog, '<div class="mb-5') === false, $prefix . ' dialog has no stacked mb-5 boxes left');

		foreach (array('type', 'ttl', 'name', 'content', 'priority', 'service', 'proto', 'priority2', 'weight', 'port', 'target', 'flags', 'tag', 'value') as $field) {
			$id = $prefix . '_' . $field;
			pg_assert_contains('<label for="' . $id . '" class="form-label">', $dialog, $id . ' has a form label');
			pg_assert_true(preg_match('/<(input|select)[^>]* id="' . $id . '" class="form-control"/', $dialog) === 1, $id . ' is a form control');
		}

		pg_assert_contains('<input class="check" type="checkbox" name="proxied" id="' . $prefix . '_proxied"><label for="' . $prefix . '_proxied">', $dialog, $prefix . ' Proxied is a labelled check');

		// The type groups toggle d-none on their column, a box with no display
		// of its own: Bootstrap 6 utilities carry no !important, so d-none on
		// the inner .row would race the grid's display:flex.
		foreach (array('type-mx', 'type-srv', 'type-caa') as $group) {
			pg_assert_contains('<div class="col-12 type-extra ' . $group . ' d-none">', $dialog, $prefix . ' ' . $group . ' hides on its column');
		}
		pg_assert_contains('<div class="col-12 common-content">', $dialog, $prefix . ' Content toggles on its column');
		pg_assert_contains('<div class="col-12 proxied-only">', $dialog, $prefix . ' Proxied toggles on its column');
	}
}
