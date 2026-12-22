<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Marketplaces screen's ease round (marketplace_settings.php):
 * the Connect dialog and the Settings drawer post the same field names as
 * before; the switch that starts sending and bringing orders in stands first
 * and says so; the connection fields fold; each marketplace's help is one
 * line with the rest behind "How does this work?".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function marketplace_settings_ease_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/marketplace_settings.php');
}

// The literal name="…" attributes inside one <dialog>, sorted and unique.
// $extra: the opening of a block drawn before the dialog and printed in it.
function marketplace_settings_ease_names($source, $opening, $extra = '')
{
	$at = strpos($source, $opening);
	pg_assert_true($at !== false, $opening . ' is there');
	$block = substr($source, $at, strpos($source, '</dialog>', $at) - $at);
	if ($extra !== '') {
		$from = strpos($source, $extra);
		pg_assert_true($from !== false, $extra . ' is there');
		$block .= substr($source, $from, strpos($source, '), $connection_open);', $from) - $from);
	}
	preg_match_all('/name="([a-z_\[\]]+)"/', $block, $found);
	$names = array_values(array_unique($found[1]));
	sort($names);

	return $names;
}

function test_marketplace_settings_connect_dialog_posts_the_same_names()
{
	pg_assert_same(
		array('mp_action', 'name', 'provider', 'push_price'),
		marketplace_settings_ease_names(marketplace_settings_ease_source(), '<dialog class="dialog" id="mp_new"')
	);
}

function test_marketplace_settings_drawer_posts_the_same_names()
{
	pg_assert_same(
		array('account_id', 'auto_approve', 'mp_action', 'name', 'preparing_day', 'pull_orders', 'push_price', 'push_stock', 'shipment_template', 'status', 'webhook_force'),
		marketplace_settings_ease_names(marketplace_settings_ease_source(), '<dialog class="drawer drawer-end" id="mp_drawer"', '$connection_fold = pg_settings_fold_row(')
	);
}

function test_marketplace_settings_credential_and_status_values_kept()
{
	$source = marketplace_settings_ease_source();

	pg_assert_contains('id="\' . h($id) . \'" name="\' . h($field) . \'"', $source, 'a credential box posts its field name');
	pg_assert_contains('id="edit_status" name="status" value="active"', $source, 'the on switch posts status=active');
}

function test_marketplace_settings_on_switch_stands_first_and_names_orders()
{
	$source = marketplace_settings_ease_source();
	$drawer = strpos($source, 'id="mp_drawer"');
	$status = strpos($source, 'id="edit_status"', $drawer);

	pg_assert_true($status !== false, 'the on switch is in the drawer');
	pg_assert_true($status < strpos($source, 'id="edit_pull_orders"', $drawer), 'the on switch comes before the order switches');
	pg_assert_true($status < strpos($source, '. $connection_fold . \'', $drawer), 'the on switch comes before the connection fields');
	pg_assert_contains("lang('Switch this marketplace on')", $source);
	pg_assert_contains("lang('While it is off, nothing is sent to it and no orders come in from it.')", $source);
}

function test_marketplace_settings_connection_fields_fold()
{
	$source = marketplace_settings_ease_source();
	$drawer = strpos($source, 'id="mp_drawer"');
	$fold = strpos($source, '. $connection_fold . \'', $drawer);

	pg_assert_contains("'key'  => 'mp-connection'", $source, 'the connection fold row is drawn');
	pg_assert_true(strpos($source, 'id="edit_name"') > strpos($source, '$connection_fold = pg_settings_fold_row('), 'the name box is in the fold');
	pg_assert_true($fold !== false, 'the connection fold row is printed in the drawer');
	pg_assert_true($fold > strpos($source, 'id="edit_preparing_day"', $drawer), 'the fold comes after shipping');
	pg_assert_true(strpos($source, 'value="delete"', $drawer) > $fold, 'Remove marketplace stays last');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');", $source);
}

function test_marketplace_settings_provider_help_is_one_line()
{
	pg_assert_true(function_exists('mp_settings_provider_hint') || (bool) preg_match('/function mp_settings_provider_hint\(/', marketplace_settings_ease_source()), 'the one-line hint helper is there');

	foreach (array('trendyol', 'ebay', 'etsy', 'amazon', 'tiktok_shop') as $provider) {
		pg_assert_true((bool) preg_match('/\'' . $provider . '\'\s*=>\s*\'([^\']+)\'/', marketplace_settings_ease_hints_block(), $hint), $provider . ' has a hint');
		pg_assert_true(mb_strlen($hint[1]) <= 120, $provider . ' hint is one line: ' . $hint[1]);
	}
}

function marketplace_settings_ease_hints_block()
{
	$source = marketplace_settings_ease_source();
	$at = strpos($source, 'function mp_settings_provider_hint(');

	return ($at === false) ? '' : substr($source, $at, (int) strpos($source, "\n}\n", $at) - $at);
}
