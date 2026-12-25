<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Online Courses design template's parts
 * (includes/design_templates/pinegrap-courses/): the school's data hangs
 * together (subjects, levels, instructors, courses with their modules and
 * lessons, the membership), every course names its own folder and a unique
 * SKU, lesson keys are unique, and every page link of the shared parts
 * names a page of the finished template; the shared parts carry no class
 * of another template. The public pages load with their keys and root
 * trees, link only template pages and anchors that exist, place only
 * widgets the template defines, give each course a page with its free
 * lesson, buy box and enrolment request, and place the Google Reviews
 * widget on the home page. The learning pages keep the access rules: a
 * course's classroom and lessons in its own folder, only the first lesson
 * public, the library in the membership folder; every lesson has its
 * questions thread on its own Comments widget and links its neighbours.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The parts as the template file reads them: parts.php first, then each
// page file in the same scope. Read once per run.
function _test_courses_load()
{
	static $out = null;
	if ($out !== null) return $out;
	$dir = PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-courses';
	include $dir . '/parts.php';
	$public = include $dir . '/pages_public.php';
	$learn = include $dir . '/learn.php';
	include $dir . '/mail.php';
	$study = include $dir . '/assignments.php';
	$shop = include $dir . '/shop.php';
	$lessons = array();
	foreach (array_keys($courses) as $key) $lessons[$key] = $course_lessons($key);
	$out = array(
		'figures'     => $figures,
		'subjects'    => $subjects,
		'levels'      => $levels,
		'instructors' => $instructors,
		'courses'     => $courses,
		'lessons'     => $lessons,
		'membership'  => $membership,
		'library'     => $library,
		'pages'       => $public['pages'],
		'widgets'     => $public['widgets'],
		'learn'       => $learn['pages'],
		'learn_widgets' => $learn['widgets'],
		'study'       => $study['pages'],
		'study_widgets' => $study['widgets'],
		'shop'        => $shop,
		'mail_shared' => array($email_header_tree(), $email_footer_tree()),
		'shared'      => array($account_bar_tree(), $header(), $footer(), $enrol_band(), $notice(), $staff_bar()),
	);
	return $out;
}

// Every node of a tree, depth first.
function _test_courses_nodes($node, &$out)
{
	if (!is_array($node)) return;
	if (isset($node['props'])) $out[] = $node;
	if (!empty($node['children']) && is_array($node['children'])) {
		foreach ($node['children'] as $child) _test_courses_nodes($child, $out);
	}
}

// The page keys the finished template carries (the plan's pages); a link
// to any other key would stay a placeholder on the site.
function _test_courses_page_keys()
{
	$keys = array(
		'home', 'courses', 'instructors', 'pricing', 'about', 'faq',
		'library', 'my_courses',
		'enrolment', 'enrolment_view', 'assignment', 'assignment_view', 'my_assignments', 'staff_enrolments', 'staff_assignments', 'privacy',
		'product', 'favourites', 'cart', 'checkout', 'order', 'email_order',
		'contact', 'inbox', 'conversation', 'newsletter', 'blog', 'blog_post', 'search', 'error',
		'my_account', 'staff', 'blog_new', 'login', 'register', 'set_password', 'logout', 'profile',
		'change_password', 'email_preferences', 'address_book', 'staff_directory', 'staff_entry', 'forgot_password',
	);
	$d = _test_courses_load();
	foreach ($d['courses'] as $key => $c) {
		$keys[] = 'course_' . $key;
		$keys[] = 'learn_' . $key;
		foreach ($d['lessons'][$key] as $l) $keys[] = 'lesson_' . $l['key'];
	}
	return $keys;
}

function test_courses_data_hangs_together()
{
	$d = _test_courses_load();
	pg_assert_same(4, count($d['figures']), 'four figures');
	$skus = array();
	$folders = array();
	$lesson_keys = array();
	foreach ($d['courses'] as $key => $c) {
		pg_assert_true((bool)preg_match('/^[a-z]+$/', $key), "course $key: key");
		pg_assert_true(isset($d['subjects'][$c['subject']]), "course $key: known subject");
		pg_assert_true(isset($d['levels'][$c['level']]), "course $key: known level");
		pg_assert_true(isset($d['instructors'][$c['instructor']]), "course $key: known instructor");
		pg_assert_same($c['subject'], $d['instructors'][$c['instructor']]['subject'], "course $key: the instructor teaches its subject");
		pg_assert_true((bool)preg_match('/^COURSE-[A-Z]+$/', $c['sku']), "course $key: SKU");
		pg_assert_same('course_' . $key, $c['folder'], "course $key: its own folder");
		pg_assert_true(isset($c['prices']['USD'], $c['prices']['TRY']) && $c['prices']['USD'] > 0, "course $key: prices");
		pg_assert_true(count($c['outcomes']) >= 3, "course $key: what is learnt");
		pg_assert_true(trim($c['assignment']) !== '', "course $key: assignment");
		pg_assert_true(count($c['modules']) >= 2, "course $key: modules");
		$skus[] = $c['sku'];
		$folders[] = $c['folder'];
		foreach ($d['lessons'][$key] as $n => $l) {
			pg_assert_true(strpos($l['key'], $key . '_') === 0, $l['key'] . ': belongs to its course');
			pg_assert_same($key . '_' . ($n + 1), $l['key'], $l['key'] . ': numbered in order');
			pg_assert_true($l['minutes'] > 0 && trim($l['text']) !== '' && trim($l['module']) !== '', $l['key'] . ': minutes, text, module');
			$lesson_keys[] = $l['key'];
		}
	}
	pg_assert_same(count($skus), count(array_unique($skus)), 'course SKUs are unique');
	pg_assert_same(count($folders), count(array_unique($folders)), 'course folders are unique');
	pg_assert_same(count($lesson_keys), count(array_unique($lesson_keys)), 'lesson keys are unique');
	pg_assert_false(in_array($d['membership']['sku'], $skus, true), 'membership SKU apart from the courses');
	pg_assert_true($d['membership']['days'] > 0 && count($d['membership']['items']) > 0, 'membership days and items');
	pg_assert_true(count($d['library']) > 0, 'members\' library');
}

function test_courses_shared_parts_link_template_pages()
{
	$d = _test_courses_load();
	$known = array_flip(_test_courses_page_keys());
	$nodes = array();
	foreach ($d['shared'] as $tree) _test_courses_nodes($tree, $nodes);
	$links = 0;
	foreach ($nodes as $node) {
		foreach (array('href', 'text') as $prop) {
			if (!isset($node['props'][$prop]) || !is_string($node['props'][$prop])) continue;
			preg_match_all('/\{\{page:([a-z0-9_]+)\}\}/', $node['props'][$prop], $m);
			foreach ($m[1] as $key) {
				$links++;
				pg_assert_true(isset($known[$key]), "link to a page of the template: $key");
			}
		}
		$class = isset($node['props']['cssClass']) ? (string)$node['props']['cssClass'] : '';
		pg_assert_false((bool)preg_match('/\b(pev|pe)-[a-z]/', $class) && !preg_match('/\bpe-[0-9]/', $class), 'no class of another template: ' . $class);
	}
	pg_assert_true($links > 20, 'the shared parts link the pages');
}

// The widgets the finished template defines (this step's and the later
// steps' keys), so a page may place them already.
function _test_courses_widget_keys()
{
	$d = _test_courses_load();
	$keys = array_merge(array_keys($d['widgets']), array_keys($d['learn_widgets']), array_keys($d['study_widgets']), array_keys($d['shop']['widgets']), array('home_posts', 'login_region', 'newsletter_band'));
	return $keys;
}

function test_courses_public_pages_load()
{
	$d = _test_courses_load();
	$keys = array();
	foreach ($d['pages'] as $p) {
		pg_assert_true(isset($p['key'], $p['name'], $p['title'], $p['tree'], $p['meta_description']), 'page has key, name, title, tree, description');
		pg_assert_same('root', $p['tree']['type'], $p['key'] . ': root tree');
		pg_assert_same('public', $p['folder'], $p['key'] . ': public folder');
		pg_assert_true((bool)preg_match('/^[a-z0-9-]+$/', $p['name']), $p['key'] . ': page name is an address');
		$keys[] = $p['key'];
	}
	pg_assert_same(count($keys), count(array_unique($keys)), 'page keys are unique');
	$expected = array('home', 'courses', 'instructors', 'pricing', 'about', 'faq');
	foreach (array_keys($d['courses']) as $key) $expected[] = 'course_' . $key;
	sort($expected);
	sort($keys);
	pg_assert_same($expected, $keys, 'the public pages of the plan');
}

function test_courses_public_pages_links_anchors_widgets()
{
	$d = _test_courses_load();
	$known = array_flip(_test_courses_page_keys());
	$widgets = array_flip(_test_courses_widget_keys());
	$ids = array();
	$nodes_by_page = array();
	foreach (array_merge($d['pages'], $d['learn'], $d['study']) as $p) {
		$nodes = array();
		_test_courses_nodes($p['tree'], $nodes);
		$nodes_by_page[$p['key']] = $nodes;
		$ids[$p['key']] = array();
		foreach ($nodes as $node) {
			if (!empty($node['props']['id'])) {
				pg_assert_false(isset($ids[$p['key']][$node['props']['id']]), $p['key'] . ': id ' . $node['props']['id'] . ' is unique');
				$ids[$p['key']][$node['props']['id']] = true;
			}
		}
	}
	foreach ($nodes_by_page as $page_key => $nodes) {
		foreach ($nodes as $node) {
			if (!empty($node['props']['templateWidget'])) {
				pg_assert_true(isset($widgets[$node['props']['templateWidget']]), "$page_key places a known widget: " . $node['props']['templateWidget']);
			}
			$href = isset($node['props']['href']) ? (string)$node['props']['href'] : '';
			if (!preg_match('/^\{\{page:([a-z0-9_]+)\}\}(?:#([a-z0-9-]+))?/', $href, $m)) continue;
			pg_assert_true(isset($known[$m[1]]), "$page_key links a page of the template: " . $m[1]);
			if (!empty($m[2]) && isset($ids[$m[1]])) {
				pg_assert_true(isset($ids[$m[1]][$m[2]]), "$page_key: anchor #" . $m[2] . ' exists on ' . $m[1]);
			}
		}
	}
}

function test_courses_course_pages_offer_the_ways_in()
{
	$d = _test_courses_load();
	foreach ($d['courses'] as $key => $c) {
		$page = null;
		foreach ($d['pages'] as $p) if ($p['key'] === 'course_' . $key) $page = $p;
		pg_assert_true($page !== null, "course $key has its page");
		$nodes = array();
		_test_courses_nodes($page['tree'], $nodes);
		$hrefs = array();
		$placed = array();
		foreach ($nodes as $n) {
			if (isset($n['props']['href'])) $hrefs[] = (string)$n['props']['href'];
			if (!empty($n['props']['templateWidget'])) $placed[] = $n['props']['templateWidget'];
		}
		pg_assert_true(in_array('{{page:lesson_' . $d['lessons'][$key][0]['key'] . '}}', $hrefs, true), "course $key: free lesson");
		pg_assert_true(in_array('{{page:enrolment}}?course=' . rawurlencode($c['title']), $hrefs, true), "course $key: enrolment request names the course");
		pg_assert_true(in_array('{{page:learn_' . $key . '}}', $hrefs, true), "course $key: classroom");
		pg_assert_true(in_array('buy_' . $key, $placed, true), "course $key: buy box");
	}
	$home = array();
	_test_courses_nodes($d['pages'][0]['tree'], $home);
	$placed = array();
	foreach ($home as $n) if (!empty($n['props']['templateWidget'])) $placed[] = $n['props']['templateWidget'];
	pg_assert_true(in_array('google_reviews', $placed, true), 'home places the Google Reviews widget');
	pg_assert_same('google_reviews', $d['widgets']['google_reviews']['config']['regionType'], 'Google Reviews widget kind');
}

function test_courses_learning_pages_keep_access()
{
	$d = _test_courses_load();
	$by_key = array();
	foreach ($d['learn'] as $p) {
		pg_assert_false(isset($by_key[$p['key']]), $p['key'] . ': unique key');
		pg_assert_same('root', $p['tree']['type'], $p['key'] . ': root tree');
		$by_key[$p['key']] = $p;
	}
	$names = array();
	foreach (array_merge($d['pages'], $d['learn'], $d['study']) as $p) {
		pg_assert_false(isset($names[$p['name']]), 'page name ' . $p['name'] . ' is unique');
		$names[$p['name']] = true;
	}
	foreach ($d['courses'] as $key => $c) {
		pg_assert_same($c['folder'], $by_key['learn_' . $key]['folder'], "classroom $key in the course folder");
		pg_assert_false($by_key['learn_' . $key]['search'], "classroom $key: not searched");
		foreach ($d['lessons'][$key] as $n => $l) {
			$p = $by_key['lesson_' . $l['key']];
			pg_assert_same($n === 0 ? 'public' : $c['folder'], $p['folder'], $l['key'] . ': folder');
			pg_assert_same($n === 0, $p['search'], $l['key'] . ': only the preview is searched');
			pg_assert_same($n === 0, $p['sitemap'], $l['key'] . ': only the preview is in the sitemap');
			pg_assert_same('{{tab:email_reply}}', $p['comments']['email_page'], $l['key'] . ': answer e-mail page');
			pg_assert_true($p['comments']['login'], $l['key'] . ': signed-in questions');
			$w = $d['learn_widgets']['questions_' . $l['key']];
			pg_assert_same('lesson_' . $l['key'], $w['page'], $l['key'] . ': its own questions widget');
			pg_assert_same('comments', $w['config']['regionType'], $l['key'] . ': Comments widget');
			$nodes = array();
			_test_courses_nodes($p['tree'], $nodes);
			$hrefs = array();
			$placed = array();
			foreach ($nodes as $node) {
				if (isset($node['props']['href'])) $hrefs[] = (string)$node['props']['href'];
				if (!empty($node['props']['templateWidget'])) $placed[] = $node['props']['templateWidget'];
			}
			pg_assert_same(array('questions_' . $l['key']), array_values(array_intersect($placed, array_keys($d['learn_widgets']))), $l['key'] . ': places its widget once');
			$lessons = $d['lessons'][$key];
			if ($n > 0) pg_assert_true(in_array('{{page:lesson_' . $lessons[$n - 1]['key'] . '}}', $hrefs, true), $l['key'] . ': previous lesson');
			if ($n < count($lessons) - 1) pg_assert_true(in_array('{{page:lesson_' . $lessons[$n + 1]['key'] . '}}', $hrefs, true), $l['key'] . ': next lesson');
			pg_assert_true(in_array($n === 0 ? '{{page:course_' . $key . '}}' : '{{page:learn_' . $key . '}}', $hrefs, true), $l['key'] . ': the way in or back');
		}
	}
	pg_assert_same('members', $by_key['library']['folder'], 'library in the membership folder');
	pg_assert_same('registration', $by_key['my_courses']['folder'], 'My Courses for signed-in visitors');
	pg_assert_same(count($d['learn_widgets']), count(array_unique(array_map(function ($w) { return $w['page']; }, $d['learn_widgets']))), 'one questions widget per page');
}

// The kinds of the course blocks (data-pg-course) in a tree, and whether
// every block root is hidden and holds the marks pg_course.js fills.
function _test_courses_blocks($tree)
{
	$nodes = array();
	_test_courses_nodes($tree, $nodes);
	$kinds = array();
	foreach ($nodes as $node) {
		$attrs = array();
		foreach (isset($node['props']['_attrs']) ? $node['props']['_attrs'] : array() as $a) $attrs[$a['name']] = $a['value'];
		if (!isset($attrs['data-pg-course'])) continue;
		$kind = $attrs['data-pg-course'];
		$kinds[] = $kind;
		pg_assert_same('section', $node['props']['tag'], "$kind block: a section");
		pg_assert_true(array_key_exists('hidden', $attrs), "$kind block: hidden until filled");
		pg_assert_false((bool)preg_match('/(^|\s)d-/', (string)$node['props']['cssClass']), "$kind block: no display utility on the root");
		$inner = array();
		_test_courses_nodes($node, $inner);
		$marks = array();
		foreach ($inner as $n) {
			foreach (isset($n['props']['_attrs']) ? $n['props']['_attrs'] : array() as $a) {
				if (strpos($a['name'], 'data-pg-course-') === 0) $marks[] = substr($a['name'], 15);
			}
		}
		$need = array(
			'done'     => array('press', 'status'),
			'progress' => array('bar', 'fill', 'count'),
			'lessons'  => array('list', 'item', 'link', 'state', 'next'),
			'mine'     => array('list', 'item', 'link', 'state', 'empty'),
		);
		pg_assert_true(isset($need[$kind]), "$kind: a known block");
		foreach ($need[$kind] as $m) pg_assert_true(in_array($m, $marks, true), "$kind block: holds data-pg-course-$m");
		// The script hides the list's first item: no d-* class may beat [hidden].
		foreach ($inner as $n) {
			foreach (isset($n['props']['_attrs']) ? $n['props']['_attrs'] : array() as $a) {
				if ($a['name'] === 'data-pg-course-item') pg_assert_false((bool)preg_match('/(^|\s)d-/', (string)$n['props']['cssClass']), "$kind block: no display utility on the row the script hides");
			}
		}
	}
	sort($kinds);
	return $kinds;
}

function test_courses_course_blocks_on_course_pages()
{
	$d = _test_courses_load();
	$by_key = array();
	foreach ($d['learn'] as $p) $by_key[$p['key']] = $p;
	foreach ($d['courses'] as $key => $c) {
		pg_assert_same(array('lessons', 'progress'), _test_courses_blocks($by_key['learn_' . $key]['tree']), "classroom $key: progress and lessons");
		foreach ($d['lessons'][$key] as $n => $l) {
			// The free preview is outside the course's folder: no lesson of it.
			pg_assert_same($n === 0 ? array() : array('done', 'progress'), _test_courses_blocks($by_key['lesson_' . $l['key']]['tree']), $l['key'] . ': its blocks');
		}
	}
	pg_assert_same(array('mine'), _test_courses_blocks($by_key['my_courses']['tree']), 'My Courses: the member\'s courses');
	pg_assert_same(array(), _test_courses_blocks($by_key['library']['tree']), 'library: no course block');
	foreach ($d['pages'] as $p) pg_assert_same(array(), _test_courses_blocks($p['tree']), $p['key'] . ': no course block on a public page');

}

// Every {{tab:<key>}} and {{page:<key>}} in a value, recursively.
function _test_courses_refs($value, &$out)
{
	if (is_array($value)) {
		foreach ($value as $v) _test_courses_refs($v, $out);
	} elseif (is_string($value) && preg_match_all('/\{\{(?:tab|page):([a-z0-9_]+)\}\}/', $value, $m)) {
		foreach ($m[1] as $key) $out[] = $key;
	}
}

function test_courses_enrolment_and_assignments()
{
	$d = _test_courses_load();
	$by_key = array();
	foreach ($d['study'] as $p) {
		pg_assert_false(isset($by_key[$p['key']]), $p['key'] . ': unique key');
		pg_assert_same('root', $p['tree']['type'], $p['key'] . ': root tree');
		$by_key[$p['key']] = $p;
	}
	foreach (array('enrolment', 'enrolment_view', 'assignment', 'assignment_view', 'my_assignments', 'staff_enrolments', 'staff_assignments', 'email_reply') as $key) {
		pg_assert_true(isset($by_key[$key]), "page $key");
	}
	$known = array_flip(array_merge(_test_courses_page_keys(), array_keys($by_key)));

	// Forms, comment settings and widget configs name pages of the template.
	$refs = array();
	foreach ($d['study'] as $p) {
		if (isset($p['form'])) _test_courses_refs($p['form'], $refs);
		if (isset($p['comments'])) _test_courses_refs($p['comments'], $refs);
		_test_courses_refs($p['tree'], $refs);
	}
	foreach ($d['study_widgets'] as $w) {
		_test_courses_refs($w['config'], $refs);
		if (is_array($w['tree'])) _test_courses_refs($w['tree'], $refs);
	}
	foreach ($d['mail_shared'] as $tree) _test_courses_refs($tree, $refs);
	foreach (array_unique($refs) as $key) pg_assert_true(isset($known[$key]), "names a page of the template: $key");

	// The way in from the course pages and the classrooms.
	pg_assert_same('public', $by_key['enrolment']['folder'], 'enrolment request open to anybody');
	pg_assert_same(1, $by_key['enrolment']['form']['auto_registration'], 'enrolment request opens an account');
	pg_assert_same('registration', $by_key['assignment']['folder'], 'assignments for signed-in students');
	foreach (array('staff_enrolments', 'staff_assignments') as $key) pg_assert_same('private', $by_key[$key]['folder'], "$key: staff only");
	foreach ($by_key as $key => $p) {
		if (strpos($key, 'email_') === 0) {
			pg_assert_same('private', $p['folder'], "$key: private");
			pg_assert_false($p['search'], "$key: not searched");
		}
	}
	foreach (array('enrolment_view' => 'enrolment_detail', 'assignment_view' => 'assignment_detail') as $key => $widget) {
		pg_assert_same('{{tab:email_reply}}', $by_key[$key]['comments']['email_page'], "$key: reply e-mail");
		pg_assert_same('submitter_only', $d['study_widgets'][$widget]['config']['access_control'], "$key: only its sender and the staff");
	}

	// Every widget is placed once, on the page it names.
	$placed = array();
	foreach ($d['study'] as $p) {
		$nodes = array();
		_test_courses_nodes($p['tree'], $nodes);
		foreach ($nodes as $n) {
			if (!empty($n['props']['templateWidget'])) $placed[$n['props']['templateWidget']][] = $p['key'];
		}
	}
	foreach ($d['study_widgets'] as $key => $w) {
		pg_assert_same(array($w['page']), isset($placed[$key]) ? $placed[$key] : array(), "widget $key placed once on its page");
	}

	// The pick lists take what the course pages and classrooms send.
	$course_options = function ($widget) use ($d) {
		$nodes = array();
		_test_courses_nodes($d['study_widgets'][$widget]['tree'], $nodes);
		$values = array();
		foreach ($nodes as $n) {
			if (!isset($n['props']['tag']) || $n['props']['tag'] !== 'option') continue;
			$values[] = (string)$n['props']['text'];
		}
		return $values;
	};
	foreach ($d['courses'] as $c) {
		pg_assert_true(in_array($c['title'], $course_options('enrolment_form'), true), 'enrolment offers ' . $c['title']);
		pg_assert_true(in_array($c['title'], $course_options('assignment_form'), true), 'assignment offers ' . $c['title']);
	}
}

function test_courses_shop_sells_courses_and_membership()
{
	$d = _test_courses_load();
	$shop = $d['shop'];
	$groups = $shop['catalog']['groups'];
	pg_assert_same('root', $groups['courses']['parent'], 'Courses group under the top group');
	foreach ($d['courses'] as $key => $c) {
		$g = $groups['courses_' . $key];
		pg_assert_same('courses', $g['parent'], "course $key: group under Courses");
		pg_assert_same(1, count($g['products']), "course $key: one product");
		$p = $g['products'][0];
		pg_assert_same($c['sku'], $p['sku'], "course $key: SKU");
		pg_assert_same($c['prices'], $p['price'], "course $key: prices");
		pg_assert_false($p['shippable'], "course $key: not shipped");
		pg_assert_same($c['folder'], $p['private_folder'], "course $key: grants its folder");
		pg_assert_same(0, $p['private_days'], "course $key: no end date");
		pg_assert_same('{{product_group:courses_' . $key . '}}', $shop['widgets']['buy_' . $key]['config']['product_group_id'], "buy_$key lists its group");
	}
	$m = $groups['membership']['products'][0];
	pg_assert_same($d['membership']['sku'], $m['sku'], 'membership SKU');
	pg_assert_same($d['membership']['days'], $m['membership_days'], 'membership renews by its days');
	pg_assert_false($m['shippable'], 'membership not shipped');
	$monthly = $groups['membership']['products'][1];
	pg_assert_same('1', (string) _pg_tpl_recurring_columns($monthly)['recurring'], 'the monthly membership renews by itself');
	pg_assert_same(31, $monthly['membership_days'], 'no gap after a long month');
	pg_assert_same(2, count($groups['course_gift_cards']['products']), 'two gift cards');
	foreach ($groups['course_gift_cards']['products'] as $p) {
		pg_assert_same('1', _pg_tpl_gift_card_columns($p)['gift_card'], $p['sku'] . ': a gift card');
		pg_assert_contains('^^code^^', $p['gift_card']['body'], $p['sku'] . ': the e-mail gives the code');
	}
	pg_assert_same('{{product_group:membership}}', $shop['widgets']['buy_membership']['config']['product_group_id'], 'buy_membership lists its group');

	// Every shop page and widget needs the shop; every widget sits on the
	// page that places it.
	foreach ($shop['pages'] as $p) pg_assert_same('ecommerce', $p['requires'], $p['key'] . ': needs the shop');
	foreach ($shop['widgets'] as $key => $w) pg_assert_same('ecommerce', $w['requires'], "$key: needs the shop");
	$placed = array();
	foreach (array_merge($d['pages'], $shop['pages']) as $p) {
		$nodes = array();
		_test_courses_nodes($p['tree'], $nodes);
		foreach ($nodes as $n) {
			if (!empty($n['props']['templateWidget'])) $placed[$n['props']['templateWidget']][] = $p['key'];
		}
	}
	foreach ($shop['widgets'] as $key => $w) {
		// The cart link names no page; a course's card and line name the page
		// they lead to and stand on two others.
		if ($w['page'] === '' || preg_match('/^course_(card|line)_/', $key)) continue;
		pg_assert_same(array($w['page']), isset($placed[$key]) ? $placed[$key] : array(), "widget $key placed once on its page");
	}

	// The shop's links and tabs name pages of the template.
	$known = array_flip(_test_courses_page_keys());
	$refs = array();
	_test_courses_refs(array($shop['pages'], $shop['widgets']), $refs);
	foreach (array_unique($refs) as $key) pg_assert_true(isset($known[$key]), "shop names a page of the template: $key");
}

// The pages follow the palette and the look: no button with its own pill
// corner (the look gives it), no fixed green or red where the palette's
// colours belong (the subject badges, the Free preview badge), and sample
// portraits on a neutral tile. "Mark as done" is the member blocks' button
// and keeps its success colour.
function test_courses_follow_the_theme()
{
	$t = _test_courses_load();
	$nodes = array();
	foreach (array('pages', 'widgets', 'learn', 'learn_widgets', 'study', 'study_widgets') as $part) {
		foreach ($t[$part] as $item) {
			if (isset($item['tree'])) _test_courses_nodes($item['tree'], $nodes);
		}
	}
	foreach ($t['shared'] as $tree) _test_courses_nodes($tree, $nodes);
	$pill_buttons = array();
	$fixed = array();
	$previews = 0;
	foreach ($nodes as $n) {
		$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
		$inline = false;
		foreach (isset($n['props']['_attrs']) ? $n['props']['_attrs'] : array() as $a) {
			if ($a['name'] === 'style') $inline = true;
		}
		if (!$inline && strpos($cls, ' btn ') !== false && strpos($cls, ' rounded-pill ') !== false) $pill_buttons[] = trim($cls);
		if (preg_match('/ (text-bg-success|bg-success-subtle|bg-danger-subtle|text-success-emphasis) /', $cls)) $fixed[] = trim($cls);
		if (isset($n['props']['text']) && $n['props']['text'] === lang('Free preview')) {
			$previews++;
			pg_assert_true(strpos($cls, ' bg-primary-subtle text-primary-emphasis ') !== false, 'the Free preview badge is on the palette\'s tint');
		}
	}
	pg_assert_same(array(), $pill_buttons, 'no button with rounded-pill: the look gives the corner');
	pg_assert_same(array(), $fixed, 'no fixed green or red in place of the palette');
	pg_assert_true($previews >= 2, 'the course page and the preview lesson mark the free preview');

	$badges = array();
	foreach ($t['subjects'] as $s) {
		pg_assert_true((bool) preg_match('/^bg-(primary-subtle text-primary|secondary-subtle text-secondary|body-secondary text-body)-emphasis$/', $s['badge']), 'a subject badge takes a theme colour: ' . $s['badge']);
		$badges[] = $s['badge'];
	}
	pg_assert_same(count($badges), count(array_unique($badges)), 'the subjects stay apart');

	$json = json_encode(array($t['pages'], $t['learn'], $t['study']));
	pg_assert_same(0, preg_match('/dcfce7|166534/', $json), 'no green sample portrait');
	pg_assert_true(strpos($json, 'f1f5f9\/334155') !== false, 'neutral sample portraits');
}

// 1.3.0: the home opens on the Online Courses: Classroom Hero and each
// course page carries the Online Courses: Syllabus, as the palette family
// draws them; the headings and card rows of the signature pages move
// through props._fx, kept as written by pg_fx_normalize().
function test_courses_pages_on_the_courses_blocks()
{
	$d = _test_courses_load();
	$by_key = array();
	foreach ($d['pages'] as $p) $by_key[$p['key']] = $p;

	$home = array();
	_test_courses_nodes($by_key['home']['tree'], $home);
	$hero = null;
	foreach ($home as $n) if (isset($n['props']['_label']) && $n['props']['_label'] === lang('Online Courses Hero')) $hero = $n;
	pg_assert_true($hero !== null, 'the home opens on the Classroom Hero');
	$hero_nodes = array();
	_test_courses_nodes($hero, $hero_nodes);
	$tags = array();
	$hrefs = array();
	$play = false;
	$bar = false;
	foreach ($hero_nodes as $n) {
		if (isset($n['props']['tag']) && preg_match('/^h[1-6]$/', $n['props']['tag'])) $tags[] = $n['props']['tag'];
		if (isset($n['props']['href'])) $hrefs[] = $n['props']['href'];
		$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
		if (strpos($cls, ' pg-courses-play ') !== false) $play = true;
		if (strpos($cls, ' progress ') !== false) {
			$attrs = array();
			foreach ($n['props']['_attrs'] as $a) $attrs[$a['name']] = $a['value'];
			$bar = isset($attrs['role'], $attrs['aria-label']) && $attrs['role'] === 'progressbar';
		}
	}
	pg_assert_same(array('h1', 'h2'), array_slice($tags, 0, 2), 'the hero: h1 then the lesson\'s h2');
	pg_assert_true($play && $bar, 'the hero: play button and a named watched bar');
	pg_assert_same(array('{{page:courses}}', '{{page:lesson_' . $d['lessons']['web'][0]['key'] . '}}'), $hrefs, 'the hero: Browse courses and the free lesson');
	pg_assert_true(strpos(' ' . $hero['props']['cssClass'] . ' ', ' pco-hero ') !== false, 'the hero keeps the template\'s wash');

	foreach ($d['courses'] as $key => $c) {
		$nodes = array();
		_test_courses_nodes($by_key['course_' . $key]['tree'], $nodes);
		$labels = array();
		$modules = 0;
		$previews = 0;
		$locks = 0;
		$enrol = false;
		foreach ($nodes as $n) {
			if (isset($n['props']['_label'])) $labels[] = $n['props']['_label'];
			$cls = ' ' . (isset($n['props']['cssClass']) ? $n['props']['cssClass'] : '') . ' ';
			if (strpos($cls, ' pg-courses-module ') !== false) $modules++;
			if (strpos($cls, ' pg-courses-enrol ') !== false) $enrol = true;
			if (isset($n['props']['text']) && $n['props']['text'] === lang('Free preview')) $previews++;
			if (strpos($cls, ' bi-lock ') !== false) $locks++;
		}
		pg_assert_true(in_array(lang('Online Courses (Syllabus)'), $labels, true), "course $key: the Syllabus block");
		pg_assert_same(count($c['modules']), $modules, "course $key: one module card a module");
		pg_assert_same(1, $previews, "course $key: one free preview");
		pg_assert_same(count($d['lessons'][$key]) - 1, $locks, "course $key: the other lessons locked");
		pg_assert_true($enrol, "course $key: the sticky enrol card");
	}

	foreach (array('home', 'courses', 'course_web', 'instructors', 'pricing', 'about') as $key) {
		$nodes = array();
		_test_courses_nodes($by_key[$key]['tree'], $nodes);
		$moving = 0;
		foreach ($nodes as $n) {
			if (empty($n['props']['_fx'])) continue;
			$moving++;
			$kept = pg_fx_normalize($n['props']['_fx']);
			foreach ($n['props']['_fx'] as $field => $value) {
				pg_assert_true(is_array($kept) && isset($kept[$field]) && $kept[$field] === $value, "$key: motion's $field kept as written");
			}
		}
		pg_assert_true($moving >= 1, "$key moves");
	}
}

// 1.4.0: the names and prices on the pages are the products' own, with the
// reference price; the product page carries reviews with stars and
// questions; Favourites is reached only while the shop is on.
function test_courses_pages_sell_through_the_shop()
{
	$d = _test_courses_load();
	$shop = $d['shop'];
	foreach (array_keys($d['courses']) as $key) {
		foreach (array('course_card_', 'course_line_', 'buy_') as $prefix) {
			$w = $shop['widgets'][$prefix . $key];
			pg_assert_same(array('catalog_listing', '{{product_group:courses_' . $key . '}}', 1),
				array($w['config']['regionType'], $w['config']['product_group_id'], $w['config']['max_results']), $prefix . $key . ': the one product of its group');
			$json = json_encode($w['tree']);
			foreach (array('__price_formatted', '__reference_label', '__reference_price') as $token) {
				pg_assert_same(1, substr_count($json, '"' . $token . '"'), $prefix . $key . ": $token once");
			}
		}
		pg_assert_contains(json_encode('{{page:course_' . $key . '}}'), json_encode($shop['widgets']['course_card_' . $key]['tree']), "the card opens the page of $key");
	}

	$pages = array();
	foreach (array_merge($d['pages'], $shop['pages']) as $p) $pages[$p['key']] = $p;
	foreach (array('home' => 'course_card_', 'courses' => 'course_card_', 'instructors' => 'course_line_', 'pricing' => 'course_line_') as $page => $prefix) {
		foreach (array_keys($d['courses']) as $key) {
			pg_assert_contains('"templateWidget":"' . $prefix . $key . '"', json_encode($pages[$page]['tree']), "$page places $prefix$key");
		}
	}
	// A site without the shop draws no card: the courses page still leads to
	// every course.
	foreach (array_keys($d['courses']) as $key) {
		pg_assert_contains(json_encode('{{page:course_' . $key . '}}'), json_encode($pages['courses']['tree']), "the courses page links $key itself");
	}

	pg_assert_true($pages['product']['comments']['rating'] && $pages['product']['comments']['login'], 'reviews with stars, signed in');
	pg_assert_true(!isset($pages['product']['comments']['email_page']), 'no comment e-mail page beside a product');
	pg_assert_same('questions', $shop['widgets']['product_questions']['config']['shows'], 'the second thread shows questions');
	pg_assert_true(!isset($shop['widgets']['product_reviews']['config']['shows']), 'the first shows reviews');
	pg_assert_same('wishlist', $shop['widgets']['wishlist']['config']['regionType']);
	$footer = json_encode($d['shared'][2]);
	$on = defined('ECOMMERCE') && ECOMMERCE;
	foreach (array('{{page:favourites}}', '{{page:pricing}}#gift-cards') as $href) {
		pg_assert_same($on, strpos($footer, json_encode($href)) !== false, "the footer links $href only with the shop");
	}
}

// A preview draws a listing's card once a sample product, as many as its own
// limit allows, three at most.
function test_courses_preview_draws_one_buy_box()
{
	$card = array('type' => 'semantic', 'props' => array('tag' => 'p', 'text' => 'Card'), 'children' => array());
	$list = array('type' => 'root', 'props' => array(), 'children' => array(array('type' => 'loop_area', 'props' => array(), 'children' => array($card))));
	$ref = array('type' => 'shared_ref', 'props' => array('templateWidget' => 'w'), 'children' => array());
	$products = array();
	foreach (array('One', 'Two', 'Three', 'Four') as $title) $products[] = array('sku' => $title, 'title' => $title, 'price' => array('USD' => 1));
	$catalog = array('groups' => array('g' => array('title' => 'G', 'products' => $products)));
	foreach (array(0 => 3, 1 => 1, 2 => 2, 12 => 3) as $most => $drawn) {
		$config = array('regionType' => 'catalog_listing', 'product_group_id' => '{{product_group:g}}') + ($most ? array('max_results' => $most) : array());
		$tree = _pg_tpl_preview_tree($ref, array('catalog' => $catalog, 'widgets' => array('w' => array('config' => $config, 'tree' => $list))));
		pg_assert_same($drawn, count($tree['children']), "max_results $most: $drawn drawn");
	}
}

// The shared "Ask" is a request and "Submitted" a column of dates in the
// panel; a lesson's question button and an assignment's status have words
// of their own meaning.
function test_courses_question_button_and_status_words()
{
	$text = '';
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-courses{,/*}.php', GLOB_BRACE) as $file) {
		$text .= file_get_contents($file);
	}
	foreach (array('Ask', 'Submitted') as $shared) {
		pg_assert_true(strpos($text, "lang('" . $shared . "')") === false, "the school does not use the shared key: $shared");
	}
	$map = pg_test_language_map('tr');
	pg_assert_same('Soruyu gönder', $map['Send question']);
	pg_assert_same('Gönderildi', $map['Sent']);
}

// The about page's figures stand beside a picture, in half the page: two by
// two there, a quarter of that column is narrower than "12,000+".
function test_courses_about_figures_stand_two_by_two()
{
	$t = _test_courses_load();
	$widths = array();
	foreach ($t['pages'] as $page) {
		if (!in_array($page['key'], array('home', 'about'), true)) continue;
		$nodes = array();
		_test_courses_nodes($page['tree'], $nodes);
		foreach ($nodes as $n) {
			if ((($n['type'] ?? '') !== 'col') || !isset($n['children'][0]['children'][0]['props']['cssClass'])) continue;
			if (strpos($n['children'][0]['children'][0]['props']['cssClass'], 'display-6') === false) continue;
			$widths[$page['key']][] = $n['props']['md'];
		}
	}
	pg_assert_same(array('3', '3', '3', '3'), $widths['home'] ?? array(), 'four in a row over the whole page');
	pg_assert_same(array('6', '6', '6', '6'), $widths['about'] ?? array(), 'two by two in half the page');
}
