<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Checks every shipped page for an edit form written by hand whose fields
 * the save would refuse (includes/fn/record_page_own_form.php): the pages of
 * the design templates with the widgets they place, those of the backups,
 * and what the install baseline holds. A walk that reads no page fails.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/template_threads.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_baseline.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_page_own_form.php');

// Every text in an array, at any depth.
function _edit_form_strings($value)
{
	$strings = array();
	array_walk_recursive($value, function ($leaf) use (&$strings) {
		if (is_string($leaf)) {
			$strings[] = $leaf;
		}
	});

	return implode("\n", $strings);
}

// What is wrong with a page's text, '' for nothing: it speaks of the save
// other than in a link, and a control named by a number, or every field, is
// one the save would refuse.
function _edit_form_problem($text)
{
	$unlinked = preg_replace('~\shref\s*=\s*(?:"[^"]*"|\'[^\']*\')~i', '', $text);

	if (!preg_match('~edit_submitted_form\.php|form_item_view_page_id~i', $unlinked)) {
		return '';
	}

	$offered = pg_own_form_fields($text, 0);

	if (!$offered) {
		return 'no field of its edit form is told';
	}

	preg_match_all('~<(?:input|select|textarea)\b[^>]*?\sname\s*=\s*[\\\\"\']*(?:rows_)?(\d+)~i', $text, $named);
	$refused = array_diff(array_map('intval', $named[1]), array_keys($offered));

	return $refused ? 'refused: ' . implode(', ', $refused) : '';
}

// The rows a dump gives a table, each a list of its quoted values.
function _edit_form_rows($sql, $table)
{
	$rows = array();

	foreach (pg_install_baseline_statements($sql) as $statement) {
		$head = 'INSERT INTO `' . $table . '`';

		if (strpos($statement['sql'], $head) !== 0) {
			continue;
		}

		preg_match_all("/\\((?:'(?:[^'\\\\]|\\\\.)*+'|[^'()])*+\\)/s", substr($statement['sql'], strpos($statement['sql'], 'VALUES')), $found);

		foreach ($found[0] as $row) {
			preg_match_all("/'((?:[^'\\\\]|\\\\.)*+)'/s", $row, $values);
			$rows[] = array_map(function ($value) {
				return strtr($value, array('\\r' => "\r", '\\n' => "\n", "\\'" => "'", '\\"' => '"', '\\\\' => '\\'));
			}, $values[1]);
		}
	}

	return $rows;
}

function test_design_template_edit_form_problem_is_found()
{
	pg_assert_same('', _edit_form_problem('<a href="/pinegrap/edit_submitted_form.php?id=1">Edit</a><input name="12">'));
	pg_assert_same('', _edit_form_problem('<form action="/pinegrap/edit_submitted_form.php"><input name="12"></form>'));
	pg_assert_same('refused: 13', _edit_form_problem('<form action="/pinegrap/edit_submitted_form.php"><input name="12"></form><input name="13">'));
	pg_assert_true(_edit_form_problem('<form action="/pinegrap/edit_submitted_form.php"><input name="<?= $id ?>"></form>') !== '');
	pg_assert_same(array(array('a', "b'(1)"), array('c;')), _edit_form_rows("INSERT INTO `t` VALUES (1,'a','b\\'(1)'),(2,'c;');\n", 't'));
}

function test_design_template_edit_forms_are_all_told()
{
	$read = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		$tpl = _tpl_threads_tpl($id);

		if (!is_array($tpl) || empty($tpl['pages'])) {
			continue;
		}

		// The template's own scripts and components stand on every page.
		$common = _edit_form_strings(array_diff_key($tpl, array('pages' => 1, 'widgets' => 1)));

		foreach ($tpl['pages'] as $page) {
			$text = $common . "\n" . _edit_form_strings(array_diff_key($page, array('tree' => 1)));
			$trees = array($page['tree'] ?? array());

			foreach (_tpl_threads_order($page['tree'] ?? array()) as $key) {
				if (isset($tpl['widgets'][$key])) {
					$trees[] = $tpl['widgets'][$key]['tree'] ?? array();
					$text .= "\n" . _edit_form_strings($tpl['widgets'][$key]['config'] ?? array());
				}
			}

			foreach ($trees as $tree) {
				$text .= "\n" . ($tree ? _render_tree_node($tree, 0) : '') . "\n" . _edit_form_strings((array) $tree);
			}

			$read++;
			pg_assert_same('', _edit_form_problem($text), $id . ', page ' . ($page['key'] ?? '?'));
		}
	}

	pg_assert_true($read > 0, 'pages of the design templates read: ' . $read);
}

function test_design_template_edit_forms_of_the_backups_are_all_told()
{
	$dumps = glob(PG_FUNCTIONS_DIR . '/data/backups/*/sql.sql');
	pg_assert_true(count($dumps) > 0, 'a backup is read');

	foreach ($dumps as $dump) {
		$sql = (string) file_get_contents($dump);
		$name = basename(dirname($dump));
		$pages = _edit_form_rows($sql, 'page');
		$layouts = _edit_form_rows($sql, 'form_item_view_pages');

		pg_assert_true(count($pages) > 0, $name . ', pages read: ' . count($pages));
		pg_assert_true(count($layouts) > 0, $name . ', record page layouts read: ' . count($layouts));

		foreach (array('style', 'pregion', 'cregion', 'dregion', 'ads', 'login_regions') as $table) {
			foreach (_edit_form_rows($sql, $table) as $row) {
				$layouts[] = $row;
			}
		}

		foreach (array_merge($pages, $layouts) as $row) {
			pg_assert_same('', _edit_form_problem(implode("\n", $row)), $name . ': ' . substr($row[0] ?? '', 0, 60));
		}

		foreach (glob(dirname($dump) . '/layouts/*.php') as $file) {
			pg_assert_same('', _edit_form_problem((string) file_get_contents($file)), $name . ', ' . basename($file));
		}
	}
}

function test_design_template_edit_forms_of_the_baseline_are_all_told()
{
	$sql = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install/baseline.sql');
	$read = 0;

	foreach (pg_install_baseline_statements($sql) as $statement) {
		if (strpos($statement['sql'], 'INSERT INTO') === 0) {
			$read++;
			pg_assert_same('', _edit_form_problem(stripslashes($statement['sql'])), substr($statement['sql'], 0, 60));
		}
	}

	pg_assert_true($read > 0, 'statements read: ' . $read);
}
