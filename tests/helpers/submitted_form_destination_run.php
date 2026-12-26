<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the real page test of a renamed send_to (submitted_form_destination.php)
 * and the real rows check of the record screens (collection_rows.php) over
 * rows held in arrays. Prints the outcomes as JSON after @@RESULT@@.
 *
 * Not a test file: tests/submitted_form_destination_test.php runs it as a
 * process of its own, because it declares its own database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');

// name => array(id, page type, layout type, form of a classic list, widgets).
// Form 50 is the record's, form 60 another one.
function run_pages()
{
	$view = function ($form) { return array('id' => 1, 'cfg' => array('regionType' => 'form_item_view', 'custom_form_page_id' => $form)); };
	$list = function ($form, $detail) { return array('id' => 2, 'cfg' => array('regionType' => 'blog_list', 'custom_form_page_id' => $form, 'detail_page_id' => $detail)); };

	return array(
		'team'          => array(1, 'form list view', 'custom', 50, array()),
		'team-system'   => array(2, 'form list view', 'system', 50, array()),
		'news'          => array(3, 'form list view', 'custom', 60, array()),
		'person'        => array(4, 'standard', 'system', 0, array($view(50), $view(60))),
		'article'       => array(5, 'standard', 'system', 0, array($view(60), $view(50))),
		'people'        => array(6, 'standard', 'system', 0, array($list(50, 4))),
		'people-lost'   => array(7, 'standard', 'system', 0, array($list(50, 11), $list(50, 0))),
		'other-list'    => array(8, 'standard', 'system', 0, array($list(60, 5))),
		'with-shop'     => array(9, 'standard', 'system', 0, array($view(50), array('id' => 3, 'cfg' => array('regionType' => 'catalog_listing')))),
		'classic-view'  => array(10, 'form item view', 'custom', 0, array($view(50))),
		'home-1'        => array(11, 'standard', 'system', 0, array()),
	);
}

function e($value) { return addslashes((string) $value); }
function h($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? str_replace('{var:1}', $text['vars'], $text['string']) : $text; }
function pg_schema_has($table, $column) { return true; }

function db_item($sql)
{
	if (preg_match("/FROM page WHERE page_name = '([^']*)'/", $sql, $match)) {
		$page = run_pages()[strtolower($match[1])] ?? null;

		return $page ? array('page_id' => (string) $page[0], 'page_type' => $page[1], 'layout_type' => $page[2]) : null;
	}

	throw new Exception('Unexpected query: ' . $sql);
}

function db_value($sql)
{
	if (preg_match("/FROM form_list_view_pages\s+WHERE \(page_id = '(\d+)'\)/", $sql, $match)) {
		foreach (run_pages() as $page) {
			if ($page[0] === (int) $match[1]) {
				return (string) $page[3];
			}
		}
	}

	throw new Exception('Unexpected query: ' . $sql);
}

function pg_sw_page_widgets($page_id)
{
	foreach (run_pages() as $page) {
		if ($page[0] === (int) $page_id) {
			return $page[4];
		}
	}

	return array();
}

function pg_sw_page_widget($page_id, $type, $test = null)
{
	foreach (pg_sw_page_widgets($page_id) as $widget) {
		if (($widget['cfg']['regionType'] === $type) && (!$test || $test($widget['cfg']))) {
			return $widget;
		}
	}

	return null;
}

function pg_sw_form_widget_form_page_id($cfg) { return (int) $cfg['custom_form_page_id']; }
function pg_sw_form_list_types() { return array('form_list_view', 'blog_list'); }
function pg_sw_record_named_on_page($page_id, $form_page_id) { return (int) $page_id !== 9; }

require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_destination.php');

$pages = array();

foreach (array_merge(array_keys(run_pages()), array('Team', 'nowhere')) as $name) {
	$pages[$name] = pg_submitted_form_page_names_records($name, 50);
}

// The rows check, its own database reads and spec replaced: the function is
// taken out of its file.
class run_liveform
{
	public $values = array();
	public $errors = array();
	public function get_field_value($name) { return $this->values[$name] ?? ''; }
	public function assign_field_value($name, $value) { $this->values[$name] = $value; }
	public function check_field_error($name) { return isset($this->errors[$name]); }
	public function unmark_error($name) { unset($this->errors[$name]); }
	public function mark_error($name, $message = '') { $this->errors[$name] = $message; }
}

function pg_coll_rows_fields($page_id) { return array(7 => array('field' => array('id' => 7, 'label' => 'Steps', 'required' => $GLOBALS['run_required'], 'office_use_only' => 0), 'spec' => array('ok' => true, 'page_id' => 70, 'fields' => array()))); }
function pg_coll_rows_spec_shown($spec, $access) { return $spec; }
function pg_coll_rows_stored($form_id, $field_id) { return $GLOBALS['run_stored']; }
function pg_coll_rows_codes($data) { return ($data === '') ? array() : explode(',', $data); }
function pg_coll_rows_of($form_id, $field_id, $page_id) { return array(); }
function pg_coll_rows_kept_values($rows) { return array(); }
function pg_coll_rows_spec_asked($spec, $kept, $posted) { return $spec; }
function pg_reference_visitor_rows_spec($spec, $kept, $posted) { return $spec; }
function pg_coll_rows_taken_refusal($codes, $child_page_id, $form_id, $field_id, $name) { return ''; }
function pg_coll_rows_check($spec, $stored, $posted, $complete, $kept) { return array('ok' => true, 'errors' => array()); }

$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/collection_rows.php');

foreach (array('pg_coll_rows_posted', 'pg_coll_rows_posted_codes', 'pg_coll_rows_screen_check', 'pg_coll_rows_visitor_values', 'pg_coll_rows_screen_refusal', 'pg_coll_rows_site_refusal') as $name) {
	preg_match('/^function ' . $name . '\(.*?^}/ms', $source, $found);
	eval($found[0]);
}

// Outcome: array(refused, the list the write reads).
function run_rows($spared, $posted, $required = 1, $stored = '', $visitor = false)
{
	$GLOBALS['run_required'] = $required;
	$GLOBALS['run_stored'] = $stored;
	$liveform = new run_liveform();
	$liveform->values['rows_7'] = $posted;

	pg_coll_rows_screen_check($liveform, 50, '3', true, true, $visitor, array(), $spared);

	return array(isset($liveform->errors['rows_7']), $liveform->values['rows_7']);
}

// The value a save reads for the field and for a plain one after a visitor
// sent $own for both.
function run_own_value($own, $stored)
{
	$GLOBALS['run_required'] = 1;
	$GLOBALS['run_stored'] = $stored;
	$liveform = new run_liveform();
	$liveform->values = array(7 => $own, 8 => 'C3', 'rows_7' => '[]');
	$ids = pg_coll_rows_visitor_values($liveform, 50, '3');

	return array($ids, $liveform->values[7], $liveform->values[8], $liveform->values['rows_7']);
}

$row = '[{"code":"","values":{"1":"a"}}]';

echo '@@RESULT@@' . json_encode(array('pages' => $pages, 'rows' => array(
	'asked'               => run_rows(array(), '[]'),
	'another field'       => run_rows(array(8 => true), '[]'),
	'never asked'         => run_rows(array(7 => true), '[]'),
	'never asked, unsent' => run_rows(array(7 => true), ''),
	'never asked, a row'  => run_rows(array(7 => true), $row),
	'hidden'              => run_rows(array(7 => false), '[]'),
	'optional'            => run_rows(array(7 => true), '[]', 0),
	'optional, asked'     => run_rows(array(7 => false), '[]', 0),
	'last row removed'    => run_rows(array(), '[]', 1, 'A1'),
	'visitor, asked'              => run_rows(array(), '[]', 1, '', true),
	'visitor, never asked'        => run_rows(array(7 => true), '[]', 1, '', true),
	'visitor, hidden, was empty'  => run_rows(array(7 => false), '[]', 1, '', true),
	'visitor, hidden, holds rows' => run_rows(array(7 => false), '[]', 1, 'A1', true),
	'visitor, hidden, unsent'     => run_rows(array(7 => false), '', 1, 'A1', true),
	'staff, hidden, holds rows'   => run_rows(array(7 => false), '[]', 1, 'A1'),
	'visitor, last row, optional' => run_rows(array(), '[]', 0, 'A1', true),
	'visitor, last row, required' => run_rows(array(), '[]', 1, 'A1', true),
), 'own' => array(
	'another record\'s row' => run_own_value('A1, C3', 'A1'),
	'a list'                => run_own_value(array('C3'), 'A1'),
	'emptied'               => run_own_value('', 'A1, B2'),
	'a new record'          => run_own_value('C3', ''),
)));
