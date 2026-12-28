<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the areas of an assistant's job (includes/workspace/
 * assist_areas.php): the area of a kind, the presets, what the normalize
 * functions keep, each line of the gate lowering its answer, narrowing and
 * "Do not touch".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_workspace_assist_areas_registry()
{
	$rows = ws_assist_area_rows();

	pg_assert_same(array('page_info', 'page_text', 'page_design', 'page_new', 'records', 'form_new', 'translations', 'comments', 'redirects', 'files', 'makes', 'products', 'review_dates', 'workspace'), array_keys($rows), 'fourteen areas in the tab\'s order');
	// Creating forms is ready with its own module (workspace_flow_assist_form_new_test.php).
	unset($rows['form_new']);

	$ready = array_keys(array_filter($rows, function ($row) {
		return $row['ready'];
	}));
	pg_assert_same(array('page_info', 'page_text', 'page_design', 'page_new', 'records', 'translations', 'comments', 'redirects', 'files', 'makes', 'products', 'review_dates', 'workspace'), $ready, 'the areas ready now');

	$types = ws_change_types();

	foreach ($rows as $key => $row) {
		foreach ($row['kinds'] as $type => $actions) {
			// The catalogue drops a kind whose feature or table a site lacks.
			if (!isset($types[$type])) {
				pg_assert_contains("'" . $type . "' => array(", workspace_assist_areas_test_catalogue(), $key . ': ' . $type . ' is a kind of the catalogue');
				continue;
			}

			pg_assert_same(array(), array_values(array_diff($actions, $types[$type]['actions'])), $key . ': ' . $type . ' takes only the catalogue\'s actions');
			pg_assert_false(in_array('delete', $actions, true), $key . ': no deletion yet');
		}
	}

	foreach (ws_assist_areas() as $key => $area) {
		pg_assert_true($area['label'] !== '', $key . ' has a label');
	}
}

function workspace_assist_areas_test_catalogue()
{
	// The translation kinds come from assist_translation.php, only on a site
	// that translates into a language; the review date kinds from
	// assist_review.php, only on a site with the Content review table; the
	// redirect kind from assist_upkeep.php, only with the 404 log.
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php')
		. (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_translation.php')
		. (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_review.php')
		. (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_upkeep.php');
}

function test_workspace_assist_area_of_kind()
{
	pg_assert_same('page_info', ws_assist_area_of('page', 'update'));
	pg_assert_same('page_info', ws_assist_area_of('page', 'read'));
	pg_assert_same('page_info', ws_assist_area_of('page', 'delete'), 'a deletion is the area of its kind');
	pg_assert_same('', ws_assist_area_of('order', 'delete'), 'a kind in no area has no deletion either');
	pg_assert_same('records', ws_assist_area_of('form', 'update'));
	pg_assert_same('products', ws_assist_area_of('stock', 'update'));
	pg_assert_same('products', ws_assist_area_of('offer', 'update'));
	pg_assert_same('products', ws_assist_area_of('variant_set', 'read'), 'read in its area');
	pg_assert_same('', ws_assist_area_of('variant_set', 'create'), 'a new variant set comes later');
	pg_assert_same('', ws_assist_area_of('product', 'create'), 'a new product comes later');
	pg_assert_same('files', ws_assist_area_of('file', 'create'));
	pg_assert_same('workspace', ws_assist_area_of('task_note', 'create'));
	pg_assert_same('', ws_assist_area_of('order', 'update'), 'an order is in no area');
	pg_assert_same('', ws_assist_area_of('order', 'read'));
}

function test_workspace_assist_levels()
{
	pg_assert_same('read', ws_assist_level_min('propose', 'read'));
	pg_assert_same('propose', ws_assist_level_min('apply', 'propose'));
	pg_assert_same('off', ws_assist_level_min('apply', 'nonsense'), 'an unknown level counts as off');
	pg_assert_same(array('off', 'read', 'propose', 'apply'), ws_assist_levels_offered(), '"Applies" is offered');
}

function test_workspace_assist_presets()
{
	$reads = ws_assist_preset_levels('reads', 'apply');
	pg_assert_same('off', $reads['makes'], '"Reads only" makes nothing');
	pg_assert_same('off', $reads['page_design'], 'and leaves page designs alone');
	pg_assert_same(array('read'), array_values(array_unique(array_diff_key($reads, array('makes' => 1, 'page_design' => 1)))));

	$editor = ws_assist_preset_levels('editor', 'apply');
	pg_assert_same('propose', $editor['page_info']);
	pg_assert_same('propose', $editor['records']);
	pg_assert_same('propose', $editor['translations']);
	pg_assert_same('propose', $editor['comments']);
	pg_assert_same('read', $editor['products']);
	pg_assert_same('read', $editor['workspace']);

	pg_assert_same('apply', ws_assist_preset_levels('full', 'apply')['products'], '"Full" reaches "Applies"');
	pg_assert_same('propose', ws_assist_preset_levels('full', 'propose')['products'], 'as far as the site allows');
	pg_assert_same('read', ws_assist_preset_levels('full', 'read')['products'], 'no more than the site\'s highest');
	pg_assert_same('read', ws_assist_preset_levels('editor', 'read')['page_info']);
	pg_assert_same(array(), ws_assist_preset_levels('other', 'apply'));

	pg_assert_same('editor', ws_assist_preset_of(ws_assist_areas_normalize(null), 'apply'), 'a box saved before the tab reads as Content editor');
	pg_assert_same('reads', ws_assist_preset_of($reads, 'apply'));
	pg_assert_same('full', ws_assist_preset_of(ws_assist_preset_levels('full', 'apply'), 'apply'));

	$custom = $editor;
	$custom['files'] = 'off';
	pg_assert_same('custom', ws_assist_preset_of($custom, 'apply'));

	// Every area is ready now: a new page turned off is a box of its own.
	$hidden = $editor;
	$hidden['page_new'] = 'off';
	pg_assert_same('custom', ws_assist_preset_of($hidden, 'apply'), 'a ready area counts');
	pg_assert_same('Custom', ws_assist_preset_label('custom'));
}

function test_workspace_assist_areas_normalize()
{
	$default = ws_assist_areas_normalize(null);
	pg_assert_same('propose', $default['page_info'], 'a box without areas');
	pg_assert_same('propose', $default['records']);
	pg_assert_same('read', $default['products']);
	pg_assert_same(14, count($default));

	$out = ws_assist_areas_normalize(array('files' => 'off', 'records' => 'read', 'products' => 'everything', 'page_info' => 1, 'unknown' => 'apply'));
	pg_assert_same('off', $out['files']);
	pg_assert_same('read', $out['records']);
	pg_assert_same('read', $out['products'], 'an unknown level takes the default');
	pg_assert_same('propose', $out['page_info'], 'a wrong type takes the default');
	pg_assert_false(isset($out['unknown']));

	$box = ws_step_assist_normalize(array());
	pg_assert_same($default, $box['areas'], 'the box keeps the areas');
	pg_assert_same(array(), $box['scope']);
	pg_assert_same(array(), $box['never']);
}

// Pictures and designs: Off or Makes, and a box saved before the area keeps
// what its preset means.
function test_workspace_assist_areas_makes()
{
	pg_assert_same(array('off', 'propose'), ws_assist_area_levels('makes'));
	pg_assert_same(ws_assist_levels_offered(), ws_assist_area_levels('files'));
	pg_assert_same(array('off', 'off', 'propose', 'propose'), array_map(function ($level) {
		return ws_assist_areas_normalize(array('makes' => $level))['makes'];
	}, ws_assist_levels_offered()), 'Applies is Makes, Reads is Off');

	// Saved before both areas, and before the later one alone.
	foreach (array('reads' => 'off', 'editor' => 'propose', 'full' => 'propose') as $preset => $level) {
		$designs = ($preset === 'full') ? 'apply' : $level;

		foreach (array('propose', 'apply') as $ceiling) {
			foreach (array(array('makes', 'page_design'), array('page_design')) as $lacks) {
				$old = ws_assist_preset_levels($preset, $ceiling);
				pg_assert_same(array($level, ws_assist_level_min($designs, $ceiling)), array($old['makes'], $old['page_design']), $preset);
				$old = array_diff_key($old, array_flip($lacks));
				pg_assert_same(ws_assist_preset_levels($preset, $ceiling), ws_assist_areas_normalize($old), 'an old box of ' . $preset . ' at ' . $ceiling);
				$old['files'] = 'off';
				pg_assert_same('off', ws_assist_areas_normalize($old)['page_design'], 'a box of its own levels gains nothing');
			}
		}
	}

	pg_assert_same('off', ws_assist_areas_normalize(array('makes' => 'off') + ws_assist_preset_levels('full', 'apply'))['makes'], 'Off chosen stays off');
}

function test_workspace_assist_scope_normalize()
{
	$out = ws_assist_scope_normalize(array(
		'records'   => array('forms' => array(4, '9', 4, 0, 'x', -2)),
		'page_info' => array('folder' => '12'),
		'files'     => array('folder' => 3),
		'translations' => array('languages' => array('EN', 'de', 'english', 'de')),
		'page_text' => array('folder' => 0),
	));

	pg_assert_same(array('forms' => array(4, 9)), $out['records']);
	pg_assert_same(array('folder' => 12), $out['page_info']);
	pg_assert_false(isset($out['files']), 'an area narrowed by nothing');
	pg_assert_same(array('languages' => array('en', 'de')), $out['translations']);
	pg_assert_false(isset($out['page_text']), 'no folder, no narrowing');
	pg_assert_same(array(), ws_assist_scope_normalize('text'));
}

function test_workspace_assist_never_normalize()
{
	$out = ws_assist_never_normalize(array(
		array('type' => 'page', 'id' => 4, 'label' => '  Home   page '),
		array('type' => 'page', 'id' => '4'),
		array('type' => 'Page', 'id' => 5),
		array('type' => 'form', 'id' => 0),
		array('type' => 'form', 'id' => '7'),
		'page:3',
	));

	pg_assert_same(array(array('type' => 'page', 'id' => 4, 'label' => 'Home page'), array('type' => 'form', 'id' => 7, 'label' => '')), $out);
	pg_assert_true(ws_assist_never_has($out, 'page', 4));
	pg_assert_false(ws_assist_never_has($out, 'page', 7));
	pg_assert_true(ws_assist_never_has(array(array('type' => 'product', 'id' => 3)), 'stock', 3), 'a stock change is its product\'s');
}

function test_workspace_assist_gate_answer_lines()
{
	$all = array('may_read' => true, 'may_change' => true, 'never' => false, 'kind_level' => 'apply', 'action_level' => 'apply', 'inside' => true, 'ceiling' => 'apply', 'action' => 'update');

	pg_assert_same('apply', ws_assist_gate_answer($all), 'nothing lowers it');
	pg_assert_same('off', ws_assist_gate_answer(array('may_read' => false) + $all), 'one: the actor cannot read');
	pg_assert_same('read', ws_assist_gate_answer(array('may_change' => false) + $all), 'one: the actor cannot change');
	pg_assert_same('read', ws_assist_gate_answer(array('never' => true) + $all), 'two: Do not touch');
	pg_assert_same('read', ws_assist_gate_answer(array('never' => true, 'action' => 'read') + $all), 'two: a record of the list is still read');
	pg_assert_same('propose', ws_assist_gate_answer(array('action_level' => 'propose') + $all), 'three: the area\'s level');
	pg_assert_same('off', ws_assist_gate_answer(array('kind_level' => 'off') + $all), 'three: an area that is off hides the kind');
	pg_assert_same('off', ws_assist_gate_answer(array('kind_level' => 'off', 'action' => 'read') + $all));
	pg_assert_same('read', ws_assist_gate_answer(array('inside' => false) + $all), 'four: outside the narrowing');
	pg_assert_same('propose', ws_assist_gate_answer(array('ceiling' => 'propose') + $all), 'five: the site\'s highest');
	pg_assert_same('read', ws_assist_gate_answer(array('ceiling' => 'read') + $all));
	pg_assert_same('read', ws_assist_gate_answer(array('action_level' => 'apply', 'ceiling' => 'propose', 'never' => true) + $all), 'no later line raises it');
}

function test_workspace_assist_gate_answer_tier3()
{
	$all = array('may_read' => true, 'may_change' => true, 'never' => false, 'kind_level' => 'apply', 'action_level' => 'apply', 'inside' => true, 'ceiling' => 'apply', 'action' => 'update');
	$three = array('tier' => 3) + $all;

	pg_assert_same('read', ws_assist_gate_answer($three), 'six: tier 3 off in the box is refused');
	pg_assert_same('read', ws_assist_gate_answer(array('tier3_site' => true) + $three), 'six: the site\'s switch alone does not open it');
	pg_assert_same('propose', ws_assist_gate_answer(array('tier3_box' => true) + $three), 'six: on in the box only: proposed');
	pg_assert_same('apply', ws_assist_gate_answer(array('tier3_box' => true, 'tier3_site' => true) + $three), 'six: on in both: applied at once');
	pg_assert_same('propose', ws_assist_gate_answer(array('tier3_box' => true, 'tier3_site' => true, 'action_level' => 'propose') + $three), 'six raises nothing');
	pg_assert_same('read', ws_assist_gate_answer(array('action' => 'delete') + $all), 'a deletion is tier 3 when the tier is not given');
	pg_assert_same('apply', ws_assist_gate_answer(array('tier' => 2, 'tier3_box' => false) + $all), 'tier 2 is not held');
}

function test_workspace_assist_area_level_and_proposable()
{
	$areas = ws_assist_areas_normalize(array('files' => 'off', 'products' => 'propose', 'comments' => 'propose'));

	pg_assert_same('off', ws_assist_area_level($areas, 'file', 'read'));
	pg_assert_same('propose', ws_assist_area_level($areas, 'stock', 'update'));
	pg_assert_same('read', ws_assist_area_level($areas, 'page', 'add'), 'an action in no area');
	pg_assert_same('propose', ws_assist_area_level($areas, 'product', 'delete'), 'a deletion takes its kind\'s area level; the gate\'s line six holds it');
	pg_assert_same('read', ws_assist_area_level($areas, 'order', 'update'), 'a kind in no area');

	$proposable = ws_assist_proposable($areas, 'apply');
	pg_assert_same(array('update'), $proposable['page']);
	pg_assert_same(array('update'), $proposable['form']);
	pg_assert_same(array('update', 'add', 'remove'), $proposable['product_group']);
	pg_assert_false(isset($proposable['file']), 'an area that is off');
	pg_assert_false(isset($proposable['task']), 'an area that reads');
	pg_assert_false(isset($proposable['variant_set']), 'no action yet');
	pg_assert_same(array(), ws_assist_proposable($areas, 'read'), 'a site that only reads');

	$catalogue = array('product' => array('actions' => array('update', 'delete')), 'page' => array('actions' => array('update')), 'stock' => array('actions' => array('update')));
	$deleting = ws_assist_proposable($areas, 'apply', true, $catalogue);
	pg_assert_same(array('update', 'delete'), $deleting['product'], 'tier 3 on: a deletion where the catalogue has one');
	pg_assert_same(array('update'), $deleting['stock'], 'not where it has none');
	pg_assert_same(array('update'), $deleting['page'], 'nor on a kind the catalogue gives no deletion');
	pg_assert_false(in_array('delete', ws_assist_proposable($areas, 'apply', false, $catalogue)['product'], true), 'tier 3 off: no deletion');

	$readable = ws_assist_readable_in(array('file' => 'File', 'page' => 'Page', 'order' => 'Order'), $areas);
	pg_assert_same(array('page', 'order'), array_keys($readable));
}

function test_workspace_assist_scope_inside()
{
	pg_assert_true(ws_assist_scope_inside(null, array()), 'not narrowed');
	pg_assert_true(ws_assist_scope_inside(array('forms' => array(4, 9)), array('form' => 9)));
	pg_assert_false(ws_assist_scope_inside(array('forms' => array(4, 9)), array('form' => 5)));
	pg_assert_true(ws_assist_scope_inside(array('folder' => 2), array('folder' => 8, 'folders' => array(2, 8))), 'a folder below');
	pg_assert_false(ws_assist_scope_inside(array('folder' => 2), array('folder' => 3, 'folders' => array(2, 8))));
	pg_assert_false(ws_assist_scope_inside(array('folder' => 2), array('folder' => -1, 'folders' => array(2))), 'a page that is gone');
}
