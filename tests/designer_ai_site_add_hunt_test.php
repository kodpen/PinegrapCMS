<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the Studio Assistant adds to the site when the design or
 * the site has something of the kind already (includes/fn/designer_ai_site.php):
 * a second plain page or form, the kit pages and folders the site has, a
 * folder's name already taken, addresses in other letters, and an
 * operation named in capitals (includes/fn/designer_ai_place.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
require_once(__DIR__ . '/helpers/template_threads.php');

// The template an operation opens as beside what the design has open.
function _designer_ai_site_add_hunt_tpl($op, $open, $saved = array())
{
	$check = pg_design_ai_site_check($op, true);
	pg_assert_true($check['ok'], $check['error']);
	$tpl = pg_design_ai_site_template($check['add'], _tpl_threads_tpl(pg_site_kit_source_id()));

	return pg_design_ai_site_link_held($tpl, pg_design_ai_site_held($check['add'], $open, $saved));
}

function test_designer_ai_site_add_hunt_a_second_page_and_form_are_added()
{
	$open = array(
		array('key' => 'page', 'tab' => 'tpla1_page', 'name' => 'about'),
		array('key' => 'form', 'tab' => 'tpla2_form', 'name' => 'recipe'),
		array('key' => 'login', 'tab' => 'tpla3_login', 'name' => 'login'),
	);
	$page = _designer_ai_site_add_hunt_tpl(array('op' => 'add_page', 'title' => 'Team'), $open);
	pg_assert_same(array('team'), array_column($page['pages'], 'name'), 'a plain page is its own, whatever plain page is open');

	$form = _designer_ai_site_add_hunt_tpl(array('op' => 'add_form', 'title' => 'Job', 'fields' => array(array('label' => 'Name'))), $open);
	pg_assert_same(array('job'), array_column($form['pages'], 'name'), 'and so is a form');
	pg_assert_same(array('form'), array_keys($form['widgets']), 'with its widget');

	$login = _designer_ai_site_add_hunt_tpl(array('op' => 'add_page', 'type' => 'login'), $open);
	pg_assert_same(array(), $login['pages'], 'the sign-in page open already is not added twice');
}

function test_designer_ai_site_add_hunt_nothing_added_is_said()
{
	foreach (array(array('op' => 'add_site_part', 'parts' => array('search')), array('op' => 'add_page', 'type' => 'search')) as $op) {
		$tpl = _designer_ai_site_add_hunt_tpl($op, array(array('key' => 'search', 'tab' => 'tpla1_search', 'name' => 'search')));
		pg_assert_same(array(), $tpl['pages']);
		$answer = pg_design_ai_site_nothing($tpl, 'part');
		pg_assert_same(array(true, array()), array($answer['ok'], $answer['pages']));
		pg_assert_same('The site has these pages already; nothing was added.', $answer['note'], 'the person is told why no tab opens');
	}

	$tpl = array('pages' => array(array('key' => 'staff')), 'widgets' => array());
	pg_assert_same(null, pg_design_ai_site_nothing($tpl, 'part'), 'a page without a widget is still a page of a part');
	pg_assert_true(is_array(pg_design_ai_site_nothing($tpl, 'capability')), 'and nothing alone for a capability');
}

function test_designer_ai_site_add_hunt_a_kit_page_reaches_the_saved_pages()
{
	$saved = array(
		array('key' => 'login', 'tab' => '41', 'name' => 'sign-in'),
		array('key' => 'forgot_password', 'tab' => '42', 'name' => 'forgot'),
	);
	$tpl = _designer_ai_site_add_hunt_tpl(array('op' => 'add_page', 'type' => 'forgot_password'), array(), $saved);
	pg_assert_same(array('forgot_password'), array_column($tpl['pages'], 'key'), 'the page asked for is added, a saved one of its kind or not');
	pg_assert_true(strpos(json_encode(array($tpl['pages'], $tpl['widgets'])), '{{tab:login}}') === false, 'its settings name the site\'s sign-in page');
	pg_assert_same('sign-in', $tpl['page_links']['login']);

	$open = array(array('key' => 'login', 'tab' => 'tpla1_login', 'name' => 'login'));
	$tpl = _designer_ai_site_add_hunt_tpl(array('op' => 'add_page', 'type' => 'forgot_password'), $open, $saved);
	pg_assert_true(strpos(json_encode($tpl['widgets']), 'tab:tpla1_login') !== false, 'the open tab comes first');

	$part = _designer_ai_site_add_hunt_tpl(array('op' => 'add_site_part', 'parts' => array('account')), array(), $saved);
	pg_assert_same(array(), array_values(array_intersect(array('login', 'forgot_password'), array_column($part['pages'], 'key'))), 'a part is not added beside the site\'s own');
}

function test_designer_ai_site_add_hunt_the_kit_folders_are_found_again()
{
	$defs = array(
		'root'         => array('name' => 'site', 'access' => 'public'),
		'public'       => array('name' => 'public', 'parent' => 'root', 'access' => 'public'),
		'registration' => array('name' => 'registration', 'parent' => 'root', 'access' => 'registration'),
		'private'      => array('name' => 'private', 'parent' => 'root', 'access' => 'private'),
	);
	$folder = function ($id, $name, $access, $children = array()) {
		return array('id' => $id, 'name' => $name, 'access' => $access, 'children' => $children);
	};

	$home = pg_design_ai_site_kit_home($defs, array($folder(5, 'site', 'public', array($folder(6, 'public', 'public')))));
	pg_assert_same(5, $home['id'], 'one of its folders tells the kit\'s folder');
	pg_assert_same(array('public' => array('id' => 6, 'name' => 'public')), $home['found']);
	pg_assert_same(array('registration' => 'registration', 'private' => 'private'), $home['missing'], 'the others are made in it, not in a site-2');

	$home = pg_design_ai_site_kit_home($defs, array(
		$folder(5, 'site', 'public', array($folder(7, 'news', 'public'))),
		$folder(8, 'site-old', 'public', array($folder(9, 'public', 'public'))),
		$folder(10, 'site-2', 'public', array($folder(11, 'public', 'public'), $folder(12, 'registration', 'private'), $folder(13, 'registration-2', 'registration'))),
	));
	pg_assert_same(array(10, 'site-2'), array($home['id'], $home['name']), 'a folder "site" of the person\'s own is not the kit\'s; the numbered one is');
	pg_assert_same(13, $home['found']['registration']['id'], 'found by its access');

	$home = pg_design_ai_site_kit_home($defs, array($folder(10, 'site', 'public', array($folder(11, 'public', 'public'), $folder(12, 'private', 'public')))));
	pg_assert_same('private-2', $home['missing']['private'], 'a folder whose access was changed stays as it is');

	pg_assert_same(0, pg_design_ai_site_kit_home($defs, array($folder(5, 'site', 'public')))['id'], 'an empty one is the template\'s to take again');
}

function test_designer_ai_site_add_hunt_a_folder_there_is_not_changed()
{
	$add = pg_design_ai_site_check(array('op' => 'add_folder', 'name' => 'Belgeler', 'access' => 'public'), false)['add'];

	pg_assert_same(null, pg_design_ai_site_folder_there($add, null), 'none of the name: it is made');

	$private = pg_design_ai_site_folder_there($add, array('id' => 9, 'name' => 'Belgeler', 'access' => 'private', 'binned' => false));
	pg_assert_false($private['ok'], 'a folder kept to the staff is not opened to everyone');
	pg_assert_contains('Belgeler', $private['error']);

	$same = pg_design_ai_site_folder_there($add, array('id' => 9, 'name' => 'Belgeler', 'access' => 'public', 'binned' => false));
	pg_assert_true($same['ok']);
	pg_assert_same(array(array('key' => 'folder', 'folder_id' => 9, 'label' => 'Belgeler')), $same['folders'], 'it is the folder the page settings offer');
	pg_assert_same('The site has this folder already; nothing was added.', $same['note']);

	pg_assert_false(pg_design_ai_site_folder_there($add, array('id' => 9, 'name' => 'Belgeler', 'access' => 'public', 'binned' => true))['ok'], 'the Recycle Bin is not taken for a folder');
}

function test_designer_ai_site_add_hunt_addresses_keep_their_letters()
{
	foreach (array('Hôtel de la Gare' => 'hotel-de-la-gare', 'São João' => 'sao-joao', 'Smørrebrød på Å' => 'smorrebrod-pa-a',
		'Účtenky a žádosti' => 'uctenky-a-zadosti', 'Œuvre' => 'oeuvre', 'Știri și țări' => 'stiri-si-tari',
		'İletişim Sayfası' => 'iletisim-sayfasi', 'Straße_7' => 'strasse-7', 'Ağaç — Çiçek' => 'agac-cicek') as $title => $address) {
		pg_assert_same($address, pg_design_ai_site_address($title), $title);
	}

	$field = pg_design_ai_site_check(array('op' => 'add_form', 'title' => 'X', 'fields' => array(array('label' => 'Prénom et rôle'))), false)['add']['fields'][0];
	pg_assert_same('prenom_et_role', $field['name'], 'an answer is kept under the same letters');

	$japanese = pg_design_ai_site_check(array('op' => 'add_page', 'title' => 'お問い合わせ'), false);
	pg_assert_false($japanese['ok'], 'a plain page whose title gives no address asks for one, as a form does');
	pg_assert_contains('address', $japanese['error']);
	pg_assert_same('epikoinonia', pg_design_ai_site_check(array('op' => 'add_page', 'title' => 'Επικοινωνία'), false)['add']['address'], 'Greek letters are spelled');
	pg_assert_true(pg_design_ai_site_check(array('op' => 'add_page', 'type' => 'login', 'title' => 'Είσοδος'), false)['ok'], 'a kit page has its own');
}

function test_designer_ai_site_add_hunt_a_field_said_not_required_is_not()
{
	$fields = array();

	foreach (array(true, 'true', 1, false, 'false', 'no', '0', null) as $i => $required) {
		$fields[] = array('label' => 'Field ' . $i, 'required' => $required);
	}

	$add = pg_design_ai_site_check(array('op' => 'add_form', 'title' => 'X', 'fields' => $fields), false)['add'];
	pg_assert_same(array(true, true, true, false, false, false, false, false), array_column($add['fields'], 'required'));
}

function test_designer_ai_site_add_hunt_a_placed_part_in_capitals_is_the_studios()
{
	foreach (array('place_component', 'Place_Component', 'PLACE_COMPONENT') as $name) {
		$ops = array(array('op' => $name, 'block' => 'hero', 'after' => 'sd_2'));
		pg_assert_true(pg_design_ai_places_any($ops), $name . ' places a component, so a shared component refuses it');
		pg_assert_true(pg_design_ai_place_in_studio($ops), $name . ' of a block is built by the Studio alone');
	}

	pg_assert_false(pg_design_ai_place_in_studio(array(array('op' => 'Place_Component', 'component' => 4))), 'a shared component is placed anywhere');
	pg_assert_false(pg_design_ai_places_any(array(array('op' => 'css', 'css' => ''), array('op' => array('place_component')))));
}
