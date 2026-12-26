<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that every answer of a design template's form reaches the staff: it
 * stands on the signed-in detail screen and in the staff e-mail. A file is
 * named in the e-mail and opened from the detail screen. An answer about
 * health, a document number, a date of birth or a bank detail is in no
 * e-mail, the sender's copy included: both say that it was given. A field
 * that is not in both places is on a list below with its reason.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Answers no e-mail holds, "<template>|<form>|<field>" => why.
function _test_dtam_withheld()
{
	$birth = 'a date of birth';
	$health = 'says something about the health of a person';
	return array(
		'pinegrap-bakery|cake_order|allergies'               => $health,
		'pinegrap-clinic|appointment|date_of_birth'          => $birth,
		'pinegrap-clinic|appointment|insurance'              => 'the insurer of a patient',
		'pinegrap-clinic|appointment|policy'                 => 'the number of an insurance policy',
		'pinegrap-clinic|appointment|reason'                 => $health,
		'pinegrap-drivingschool|enrol|date_of_birth'         => $birth,
		'pinegrap-gym|join|health_note'                      => $health . ', and its file name can say it too',
		'pinegrap-library|join|birth_date'                   => $birth,
		'pinegrap-library|join|proof_of_address'             => 'a paper that proves where a person lives, and its file name can say who',
		'pinegrap-pharmacy|prescription|birth_date'          => $birth,
		'pinegrap-pharmacy|prescription|prescription_number' => 'the number of a prescription opens it',
		'pinegrap-pharmacy|prescription|medicines'           => $health,
		'pinegrap-pharmacy|ask|question'                     => $health,
		'pinegrap-pharmacy|ask|medicines_taken'              => $health,
		'pinegrap-restaurant|reserve|notes'                  => $health . ': its label asks for allergies',
		'pinegrap-school|apply|child_birth_date'             => $birth,
		'pinegrap-sportsclub|academy_register|child_birth_date' => $birth,
		'pinegrap-sportsclub|academy_register|medical_notes' => $health,
		'pinegrap-sportsclub|trial|birth_date'               => $birth,
	);
}

// Fields whose name or label reads like one of the kinds above and whose
// answer is none of them: they stand in the e-mail like any answer.
function _test_dtam_harmless()
{
	$care = 'what the team prepares for the day: the kitchen, a ramp, a seat';
	return array(
		'pinegrap-drivingschool|enrol|provisional_licence'   => 'a yes or no, never the number of the licence',
		'pinegrap-drivingschool|lesson_request|licence'      => 'the class of licence the lessons are for',
		'pinegrap-events|registration|diet'                  => $care,
		'pinegrap-ferry|booking_request|assistance'          => $care,
		'pinegrap-pharmacy|prescription|prescription_kind'   => 'paper or electronic, never the number',
		'pinegrap-planetarium|visit_request|accessibility'   => $care,
		'pinegrap-zoo|visit_request|accessibility'           => $care,
	);
}

// Answers the staff e-mail leaves out for another reason than their kind.
function _test_dtam_not_in_mail()
{
	$text = 'the text of an article or what belongs to it: it is read on its page, the e-mail names the title';
	$out = array();
	foreach (array(
		'pinegrap-forum|new_topic'   => array('body', 'attachment'),
		'pinegrap-forum|doc_new'     => array('body', 'tags', 'attachment'),
		'pinegrap-magazine|blog_new' => array('body', 'pull_quote', 'tags', 'cover_image', 'image_caption', 'image_credit', 'video', 'byline_bio', 'byline_photo'),
		'pinegrap-news|blog_new'     => array('body', 'tags', 'dateline', 'cover_image', 'image_caption', 'image_credit', 'video', 'byline_bio', 'byline_photo'),
	) as $form => $names) {
		foreach ($names as $name) $out[$form . '|' . $name] = $text;
	}
	return $out;
}

// Answers no detail screen shows, or shows elsewhere.
function _test_dtam_not_on_screen()
{
	$page = 'printed with the article on its own page, which the sender opens from here';
	$out = array();
	foreach (array(
		'pinegrap-magazine|blog_new' => array('tags', 'image_caption', 'image_credit', 'byline_bio', 'byline_photo'),
		'pinegrap-news|blog_new'     => array('tags', 'image_caption', 'image_credit', 'byline_bio', 'byline_photo'),
	) as $form => $names) {
		foreach ($names as $name) $out[$form . '|' . $name] = $page;
	}
	return $out;
}

// Forms whose records no screen of the site opens: the whole answer is in
// the staff e-mail and in the panel's submitted forms.
function _test_dtam_no_screen()
{
	return array(
		'pinegrap-cafe|careers',
		'pinegrap-forum|new_topic',
		'pinegrap-museum|volunteer',
		'pinegrap-news|tips',
		'pinegrap-school|visit',
		'pinegrap-sportsclub|sponsor_enquiry',
	);
}

// Fields of pinegrap-skiresort that another change closes; each may be open
// or closed here.
function _test_dtam_moving()
{
	$out = array();
	foreach (array(
		'lesson_request' => array('email', 'phone', 'reply_by'),
		'group_enquiry'  => array('attachment', 'email', 'phone', 'reply_by'),
		'contact'        => array('email', 'phone'),
	) as $form => $names) {
		foreach ($names as $name) $out['pinegrap-skiresort|' . $form . '|' . $name] = true;
	}
	return $out;
}

function _test_dtam_walk($node, $see)
{
	if (!is_array($node)) {
		return;
	}
	$see($node);
	foreach ($node as $child) {
		if (is_array($child)) {
			_test_dtam_walk($child, $see);
		}
	}
}

// What a tree says of a submission: field => array(how => true), how being
// the property a binding fills ("text", "href", …) or "text" for ^^field^^.
// A condition is told apart: "if" with the text of its element.
function _test_dtam_shown($tree)
{
	$out = array();
	_test_dtam_walk($tree, function ($node) use (&$out) {
		foreach ($node as $key => $value) {
			if ($key === '_bindings' && is_array($value)) {
				foreach ($value as $how => $token) {
					if (!is_string($token) || $token === '') {
						continue;
					}
					if (strpos((string) $how, 'show_if') === 0 || $how === 'eo_visible_if') {
						$out[$token]['if'][] = isset($node['text']) && is_string($node['text']) ? $node['text'] : '';
						continue;
					}
					$out[$token][$how] = true;
				}
			} elseif (is_string($value) && preg_match_all('/\^\^([a-z0-9_]+)\^\^/i', $value, $m)) {
				foreach ($m[1] as $token) {
					$out[$token][$key === 'href' || $key === 'src' ? $key : 'text'] = true;
				}
			}
		}
	});
	return $out;
}

// Whether a value itself is shown, not only tested by a condition.
function _test_dtam_has($shown, $token)
{
	return isset($shown[$token]) && array_diff(array_keys($shown[$token]), array('if')) !== array();
}

// The fields a visitor answers: name => array(type, label, autocomplete).
// Fields the office fills in and boxes that agree to something are none.
function _test_dtam_fields($tree)
{
	$labels = array();
	_test_dtam_walk($tree, function ($node) use (&$labels) {
		$p = isset($node['props']) && is_array($node['props']) ? $node['props'] : array();
		if (isset($p['tag']) && $p['tag'] === 'label') {
			$for = '';
			foreach (isset($p['_attrs']) ? $p['_attrs'] : array() as $a) {
				if (isset($a['name']) && $a['name'] === 'for') $for = $a['value'];
			}
			if ($for === '' && isset($p['for'])) $for = $p['for'];
			if ($for !== '') $labels[$for] = isset($p['text']) ? $p['text'] : '';
		}
	});
	$out = array();
	_test_dtam_walk($tree, function ($node) use (&$out, $labels) {
		$p = isset($node['props']) && is_array($node['props']) ? $node['props'] : array();
		if (!isset($p['tag']) || !in_array($p['tag'], array('input', 'select', 'textarea'), true)) {
			return;
		}
		$at = array();
		foreach (isset($p['_attrs']) ? $p['_attrs'] : array() as $a) {
			if (isset($a['name'])) $at[$a['name']] = isset($a['value']) ? $a['value'] : '';
		}
		$at += array('name' => isset($p['name']) ? $p['name'] : '', 'type' => isset($p['type']) ? $p['type'] : 'text', 'value' => '', 'autocomplete' => '');
		$name = preg_replace('/\[\]$/', '', $at['name']);
		$type = $p['tag'] === 'input' ? $at['type'] : $p['tag'];
		if ($name === '' || !empty($p['_cf']['office_use_only']) || in_array($type, array('hidden', 'submit', 'button'), true)) {
			return;
		}
		$id = isset($p['id']) ? $p['id'] : (isset($at['id']) ? $at['id'] : '');
		if (!isset($out[$name])) {
			$out[$name] = array('type' => $type, 'label' => isset($labels[$id]) ? $labels[$id] : '', 'autocomplete' => $at['autocomplete'], 'choices' => array(), 'required' => isset($at['required']));
		}
		$out[$name]['choices'][] = $at['value'];
	});
	foreach ($out as $name => $f) {
		// An agreement box is one required box whose only value is yes: it is
		// always ticked when the form arrives, so it tells the staff nothing.
		if ($f['type'] === 'checkbox' && $f['choices'] === array('yes') && $f['required']) {
			unset($out[$name]);
		}
	}
	return $out;
}

// The kinds of answer a mailbox must not hold, read from a field's name, its
// autocomplete word and its label.
function _test_dtam_kind($name, $field)
{
	if (preg_match('/^(bday|cc-)/', $field['autocomplete'])) {
		return 'autocomplete ' . $field['autocomplete'];
	}
	$kinds = array(
		'health'          => '/health|medic|allerg|disabilit|illness|injur|diagnos|symptom|blood|pregnan|prescription|accessib|assistance|wheelchair|mobility|(^|_)diet|dietary/i',
		'document number' => '/passport|identity|national.?id|licen[cs]e|social.?security|insur|policy|tax.?(no|number|id)|vat.?(no|number)|(^|_)(tckn|ssn)($|_)/i',
		'date of birth'   => '/birth|(^|_)dob($|_)/i',
		'bank detail'     => '/iban|bank|swift|account.?(no|number)|card.?holder|cvv/i',
	);
	foreach ($kinds as $kind => $rule) {
		if (preg_match($rule, $name) || preg_match($rule, $field['label'])) {
			return $kind;
		}
	}
	return '';
}

// Every form that asks a visitor something and tells somebody of it.
function _test_dtam_forms()
{
	static $forms = null;
	if ($forms !== null) {
		return $forms;
	}
	$forms = array();
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/design_templates/*.php') as $file) {
		$id = basename($file, '.php');
		$tpl = _pg_tpl_include($file);
		if (!is_array($tpl) || empty($tpl['pages'])) {
			continue;
		}
		$pages = array();
		foreach ($tpl['pages'] as $page) {
			$pages[$page['key']] = $page;
		}
		$on = array();
		foreach ($tpl['widgets'] as $key => $widget) {
			$on[isset($widget['page']) ? $widget['page'] : ''][$key] = $widget;
		}
		$read = function ($ref) use ($pages, $on) {
			if (!preg_match('/^\{\{tab:(.+)\}\}$/', (string) $ref, $m) || !isset($pages[$m[1]])) {
				return null;
			}
			$trees = array(isset($pages[$m[1]]['tree']) ? $pages[$m[1]]['tree'] : array());
			foreach (isset($on[$m[1]]) ? $on[$m[1]] : array() as $widget) {
				$trees[] = $widget['tree'];
			}
			return _test_dtam_shown($trees);
		};
		foreach ($pages as $key => $page) {
			if (empty($page['form'])) {
				continue;
			}
			$fields = array();
			foreach (isset($on[$key]) ? $on[$key] : array() as $widget) {
				if (isset($widget['config']['regionType']) && $widget['config']['regionType'] === 'custom_form') {
					$fields += _test_dtam_fields($widget['tree']);
				}
			}
			$staff = $read(isset($page['form']['notify_page_id']) ? $page['form']['notify_page_id'] : '');
			$screen = array();
			$public = array();
			$opened = false;
			$record = array();
			$mail = '';
			if (preg_match('/^\{\{tab:(.+)\}\}$/', isset($page['form']['notify_page_id']) ? (string) $page['form']['notify_page_id'] : '', $m)) {
				$mail = json_encode(array(isset($pages[$m[1]]['tree']) ? $pages[$m[1]]['tree'] : array(), isset($on[$m[1]]) ? $on[$m[1]] : array()), JSON_UNESCAPED_SLASHES);
			}
			foreach ($tpl['widgets'] as $widget) {
				$c = isset($widget['config']) ? $widget['config'] : array();
				if (!isset($c['regionType'], $c['custom_form_page_id']) || $c['custom_form_page_id'] !== '{{tab:' . $key . '}}') {
					continue;
				}
				$access = isset($c['access_control']) ? $c['access_control'] : '';
				if ($c['regionType'] === 'form_item_view' && $access === 'submitter_only' && strpos($widget['page'], 'email') !== 0) {
					$opened = true;
					$record[$widget['page']] = strpos($mail, '{{page:' . $widget['page'] . '}}?r=^^reference_code^^') !== false;
					$screen[] = $widget['tree'];
				} elseif ($access === 'public' || strpos($widget['page'], 'email') === 0) {
					$public[$widget['page']] = _test_dtam_shown($widget['tree']);
				}
			}
			if ($staff === null && (!$opened || empty($page['form']['notify_email']))) {
				continue;
			}
			$forms[$id . '|' . $key] = array(
				'fields' => $fields,
				'staff'  => $staff,
				'sender' => $read(isset($page['form']['confirm_page_id']) ? $page['form']['confirm_page_id'] : ''),
				'screen' => $opened ? _test_dtam_shown($screen) : null,
				'public' => $public,
				'linked' => $record,
				'words'  => _test_dtam_shown(array($page['form'], isset($page['comments']) ? $page['comments'] : array())),
			);
		}
		unset($tpl);
	}
	return $forms;
}

function test_design_template_answers_in_mail_every_answer_reaches_the_staff()
{
	$withheld = _test_dtam_withheld();
	$no_mail = _test_dtam_not_in_mail();
	$no_place = _test_dtam_not_on_screen();
	$moving = _test_dtam_moving();
	$count = 0;
	foreach (_test_dtam_forms() as $form => $f) {
		foreach ($f['fields'] as $name => $field) {
			$at = $form . '|' . $name;
			$count++;
			if ($f['staff'] !== null && !isset($withheld[$at]) && !isset($no_mail[$at]) && !isset($moving[$at])) {
				$token = $field['type'] === 'file' ? $name . '__file_name' : $name;
				pg_assert_true(_test_dtam_has($f['staff'], $token), $at . ': stands in the staff e-mail' . ($field['type'] === 'file' ? ' with the name of the file' : ''));
			}
			if ($f['screen'] !== null && !isset($no_place[$at]) && !isset($moving[$at])) {
				pg_assert_true(_test_dtam_has($f['screen'], $name), $at . ': stands on the detail screen');
				if ($field['type'] === 'file' && isset($f['screen'][$name])) {
					pg_assert_true(isset($f['screen'][$name]['href']) || isset($f['screen'][$name]['src']), $at . ': the file opens from the detail screen');
					pg_assert_true(isset($f['screen'][$name]['src']) || isset($f['screen'][$name . '__file_name']), $at . ': its link carries the name of the file');
				}
			}
		}
	}
	pg_assert_true($count > 900, 'the fields are found: ' . $count);
}

function test_design_template_answers_in_mail_private_kinds_are_listed()
{
	$withheld = _test_dtam_withheld();
	$harmless = _test_dtam_harmless();
	$seen = array();
	foreach (_test_dtam_forms() as $form => $f) {
		foreach ($f['fields'] as $name => $field) {
			$at = $form . '|' . $name;
			$seen[$at] = $field;
			$kind = _test_dtam_kind($name, $field);
			if ($kind !== '') {
				pg_assert_true(isset($withheld[$at]) || isset($harmless[$at]), $at . ' (' . $field['label'] . '): asks for a ' . $kind . ' and is on no list');
			}
			if (isset($harmless[$at])) {
				pg_assert_true($kind !== '', $at . ': is still read as a private kind');
			}
		}
	}
	foreach ($withheld + $harmless as $at => $why) {
		pg_assert_true(isset($seen[$at]), $at . ': the field exists');
		pg_assert_true($why !== '', $at . ': has its reason');
	}
}

function test_design_template_answers_in_mail_private_answers_stay_on_the_screen()
{
	$forms = _test_dtam_forms();
	foreach (_test_dtam_withheld() as $at => $why) {
		list($id, $key, $name) = explode('|', $at);
		$f = $forms[$id . '|' . $key];
		pg_assert_true(_test_dtam_has((array) $f['screen'], $name), $at . ': stands in full on the detail screen');
		pg_assert_true(in_array(true, $f['linked'], true), $at . ': the staff e-mail opens the record, on ' . implode(', ', array_keys($f['linked'])));
		$places = array('the staff e-mail' => $f['staff'], 'the sender\'s copy' => $f['sender'], 'the form\'s own settings' => $f['words']) + $f['public'];
		foreach ($places as $place => $shown) {
			pg_assert_true(!_test_dtam_has((array) $shown, $name) && !_test_dtam_has((array) $shown, $name . '__file_name'), $at . ': ' . $place . ' does not hold it');
		}
		pg_assert_same(array(lang('Answered, see the record')), isset($f['staff'][$name]['if']) ? $f['staff'][$name]['if'] : array(), $at . ': the staff e-mail says that it was answered');
		pg_assert_same(array(lang('Your answer has reached us')), isset($f['sender'][$name]['if']) ? $f['sender'][$name]['if'] : array(), $at . ': the sender\'s copy says that it arrived');
	}
}

// A link to a private file opens nothing for who reads the e-mail, and an
// address says less than the name.
function test_design_template_answers_in_mail_files_are_named_not_linked()
{
	foreach (_test_dtam_forms() as $form => $f) {
		foreach ($f['fields'] as $name => $field) {
			if ($field['type'] !== 'file') {
				continue;
			}
			foreach (array('the staff e-mail' => $f['staff'], 'the sender\'s copy' => $f['sender']) as $place => $shown) {
				pg_assert_true(!_test_dtam_has((array) $shown, $name), $form . '|' . $name . ': ' . $place . ' holds no address of the file');
			}
		}
	}
}

function test_design_template_answers_in_mail_lists_are_needed()
{
	$forms = _test_dtam_forms();
	foreach (array('staff' => _test_dtam_not_in_mail(), 'screen' => _test_dtam_not_on_screen()) as $place => $list) {
		foreach ($list as $at => $why) {
			list($id, $key, $name) = explode('|', $at);
			pg_assert_true(isset($forms[$id . '|' . $key]['fields'][$name]), $at . ': the field exists');
			pg_assert_true($why !== '', $at . ': has its reason');
			if (isset($forms[$id . '|' . $key])) {
				pg_assert_true(!_test_dtam_has((array) $forms[$id . '|' . $key][$place], $name), $at . ': is still left out (' . $place . ')');
			}
		}
	}
	$without = array();
	foreach ($forms as $form => $f) {
		if ($f['screen'] === null) $without[] = $form;
	}
	sort($without);
	pg_assert_same(_test_dtam_no_screen(), $without, 'the forms no screen opens');
	foreach (array_keys(_test_dtam_moving()) as $at) {
		list($id, $key, $name) = explode('|', $at);
		pg_assert_true(isset($forms[$id . '|' . $key]['fields'][$name]), $at . ': the field exists');
	}
}

// A line bound to a field its form does not have never shows anything.
function test_design_template_answers_in_mail_lines_name_fields_of_the_form()
{
	$own = array('email', 'phone');
	foreach (_test_dtam_forms() as $form => $f) {
		foreach ($own as $name) {
			foreach (array('staff', 'screen') as $place) {
				if (!isset($f['fields'][$name])) {
					pg_assert_true(!_test_dtam_has((array) $f[$place], $name), $form . '|' . $name . ': no line for a field the form lacks (' . $place . ')');
				}
			}
		}
	}
}
