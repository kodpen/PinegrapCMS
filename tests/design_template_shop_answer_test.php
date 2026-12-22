<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the answer the shipped design templates build their shop links
 * by (includes/fn/design_template_shop.php): a template opened while the
 * shop is off carries them when its Publish switches the shop on, and no
 * template file reads the site's setting itself.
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

// The templates that still read the setting; the list only shrinks.
function design_template_shop_answer_test_left()
{
	return array('pinegrap-launch', 'pinegrap-skiresort');
}

// Every PHP file of the shipped templates, name below design_templates/ =>
// path.
function design_template_shop_answer_test_files()
{
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates';
	$out = array();
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (substr($file->getFilename(), -4) === '.php') {
			$out[str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1))] = $file->getPathname();
		}
	}
	ksort($out);
	return $out;
}

// The shared parts and widgets of the templates $ids opened by $role on a
// site whose shop is off, in a process of its own: ECOMMERCE is fixed for
// the length of one. id => array(the template as read, as opened), JSON
// each; null when PHP cannot be started again.
function design_template_shop_answer_test_open($ids, $role)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || PHP_BINARY === '') {
		return null;
	}
	$file = tempnam(sys_get_temp_dir(), 'pgt');
	file_put_contents($file, "<?php\n"
		. "define('PG_TEST_RUNNER', true);\n"
		. "define('ECOMMERCE', false);\n"
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ";\n"
		. "\$out = array();\n"
		. "\$met = function (\$tpl, \$requirement, \$user) {\n"
		. "\treturn pg_design_template_requirement_met(\$tpl, \$requirement, \$user, '_pg_tpl_requirement_met', function () { return true; });\n"
		. "};\n"
		. 'foreach (' . var_export($ids, true) . " as \$id) {\n"
		. "\t\$tpl = pg_design_template(\$id);\n"
		. "\t\$opened = pg_design_template_opened(\$tpl, array('id' => 1, 'role' => " . (int) $role . "), \$met);\n"
		. "\t\$out[\$id] = array(json_encode(array(\$tpl['shared'], \$tpl['widgets'])), json_encode(array(\$opened['shared'], \$opened['widgets'])));\n"
		. "}\n"
		. "\$out['after'] = pg_design_template_shop_on();\n"
		. "echo json_encode(\$out);\n");
	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_same(0, $code, 'the templates open: ' . substr(implode("\n", $lines), 0, 300));
	pg_assert_true(is_array($out), 'and answer');
	return $out;
}

function test_design_template_shop_answer_no_file_reads_the_setting()
{
	$files = design_template_shop_answer_test_files();
	pg_assert_true(count($files) > 100, 'the template files are found');
	$readers = array();
	foreach ($files as $name => $path) {
		foreach (token_get_all(pg_test_read_source($path)) as $token) {
			if (is_array($token) && $token[0] !== T_COMMENT && $token[0] !== T_DOC_COMMENT && strpos($token[1], 'ECOMMERCE') !== false) {
				$readers[strtok(basename($name) === $name ? basename($name, '.php') : $name, '/')] = true;
			}
		}
	}
	pg_assert_same(design_template_shop_answer_test_left(), array_keys($readers), 'a template file asks pg_design_template_shop_on(), never ECOMMERCE');
}

function test_design_template_shop_answer_held_only_while_a_template_is_read()
{
	$site = pg_design_template_shop_on();
	pg_assert_same(_pg_tpl_requirement_met('ecommerce'), $site, 'the site as it is');
	pg_assert_true(pg_design_template_shop_on(function () { return pg_design_template_shop_on(); }), 'on while it is read');
	pg_assert_same($site, pg_design_template_shop_on(), 'the site again after');
	try {
		pg_design_template_shop_on(function () { throw new Exception('broken file'); });
	} catch (Exception $e) {
		pg_assert_same('broken file', $e->getMessage(), 'the fault goes on');
	}
	pg_assert_same($site, pg_design_template_shop_on(), 'also after a file that breaks');
}

// Whoever may run Publish's set-up gets the links with the shop pages; a
// template that does not ask for the shop keeps them out.
function test_design_template_shop_answer_shop_off_links()
{
	$links = array(
		'pinegrap-gallery' => 'track_shipment.php',
		'pinegrap-hotel'   => '{{page:vouchers}}',
		'pinegrap-florist' => '__my_account_wishlist_url',
		'pinegrap-gym'     => '{{page:memberships}}',
	);
	$plain = array('hello-pinegrap', 'pinegrap-law');
	$out = design_template_shop_answer_test_open(array_merge(array_keys($links), $plain), 0);
	if ($out === null) {
		return;
	}
	foreach ($links as $id => $link) {
		$link = trim(json_encode($link), '"');
		pg_assert_true(substr_count($out[$id][1], $link) > substr_count($out[$id][0], $link), "$id: its shop links open with it");
		pg_assert_true(strpos($out[$id][1], '__address_book_url') !== false, "$id: My Account has the address book");
		pg_assert_false(strpos($out[$id][0], '__address_book_url') !== false, "$id: read as the site is, it has none");
	}
	foreach ($plain as $id) {
		pg_assert_same($out[$id][0], $out[$id][1], "$id opens as the site is");
		pg_assert_false(strpos($out[$id][1], '__address_book_url') !== false, "$id: no address book without the shop");
	}
	pg_assert_false($out['after'], 'the site reads as off again');
}

function test_design_template_shop_answer_a_user_who_may_not_switch_it_on()
{
	$out = design_template_shop_answer_test_open(array('pinegrap-gallery'), 3);
	if ($out === null) {
		return;
	}
	pg_assert_same($out['pinegrap-gallery'][0], $out['pinegrap-gallery'][1], 'a role 3 user opens it as the site is');
}

function test_design_template_shop_answer_opening_reads_it()
{
	pg_assert_contains('pg_design_template_prepare_from(pg_design_template_opened($tpl, $user), $user)',
		pg_test_function_source('pg_design_template_prepare'), 'opening hands the answer over');
}
