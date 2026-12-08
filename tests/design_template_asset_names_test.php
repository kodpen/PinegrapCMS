<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the inline asset names of an installed design template: an
 * asset whose name this site already uses gets a free name in the new
 * design's list (pg_designer_asset_free_names()), so the install never
 * writes over a file the site has; the template install renames before it
 * writes, the designer's own save never renames.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_design_template_asset_names_free_list_unchanged()
{
	$json = '[{"type":"css","name":"custom.css","content":"a{}"},{"type":"framework","name":"bootstrap"}]';
	$out = pg_designer_asset_free_names($json, function ($name) { return false; });
	pg_assert_same($json, $out, 'a list with free names comes back as it came');
}

function test_design_template_asset_names_taken_name_moves_on()
{
	$site = array('custom.css' => 1, 'custom-2.css' => 1, 'app.js' => 1);
	$taken = function ($name) use ($site) { return isset($site[strtolower($name)]); };
	$json = json_encode(array(
		array('type' => 'css', 'name' => 'Custom.css', 'content' => 'a{}'),
		array('type' => 'css', 'name' => 'other.css', 'content' => 'b{}'),
		// A managed file entry names this site's own file: never renamed.
		array('_file' => 1, 'type' => 'css', 'name' => 'custom.css'),
		// Not an inline file asset.
		array('type' => 'url', 'name' => 'app.js', 'content' => 'https://x'),
	));
	$list = json_decode(pg_designer_asset_free_names($json, $taken), true);
	pg_assert_same('Custom-3.css', $list[0]['name']);
	pg_assert_same('a{}', $list[0]['content']);
	pg_assert_same('other.css', $list[1]['name']);
	pg_assert_same('custom.css', $list[2]['name']);
	pg_assert_same('app.js', $list[3]['name']);
}

function test_design_template_asset_names_never_share_a_name()
{
	$taken = function ($name) { return $name === 'site.js'; };
	$json = json_encode(array(
		array('type' => 'js', 'name' => 'site.js', 'content' => '1'),
		array('type' => 'js', 'name' => 'site-2.js', 'content' => '2'),
		array('type' => 'json', 'name' => 'data.json', 'content' => '{}'),
		array('type' => 'json', 'name' => 'DATA.json', 'content' => '{}'),
	));
	$list = json_decode(pg_designer_asset_free_names($json, $taken), true);
	pg_assert_same('site-2.js', $list[0]['name']);
	pg_assert_same('site-2-2.js', $list[1]['name']);
	pg_assert_same('data.json', $list[2]['name']);
	pg_assert_same('DATA-2.json', $list[3]['name']);
}

function test_design_template_asset_names_bad_input_returned()
{
	$taken = function ($name) { return true; };
	pg_assert_same('', pg_designer_asset_free_names('', $taken));
	pg_assert_same('not json', pg_designer_asset_free_names('not json', $taken));
	// A name with a folder is skipped by the writer and left as it is.
	$json = '[{"type":"css","name":"../x.css","content":"a{}"}]';
	pg_assert_same($json, pg_designer_asset_free_names($json, $taken));
}

function test_design_template_asset_names_install_renames_before_writing()
{
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
	$start = strpos($src, 'function pg_design_template_install(');
	pg_assert_true($start !== false);
	$body = substr($src, $start, 20000);
	$rename = strpos($body, 'pg_designer_asset_free_names(');
	$save = strpos($body, 'save_system_style($style_data)');
	pg_assert_true($rename !== false && $save !== false && $rename < $save, 'the install renames taken asset names before the design is saved and its files written');
	// The designer's save writes the design's own files under their names.
	$sync = strpos($src, 'function pg_designer_sync_asset_files(');
	$sync_body = substr($src, $sync, strpos($src, "\n}\n", $sync) - $sync);
	pg_assert_true(strpos($sync_body, 'pg_designer_asset_free_names') === false, 'the asset sync itself never renames');
}
