<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a form's e-mails print for a chosen option
 * (includes/fn/form_mail_options.php): the option's text for a form made in
 * the designer, the stored value for a classic form, and the places that keep
 * the stored value whatever the form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_mail_options.php');
require_once(__DIR__ . '/form_mail_own_fields_test.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// pg_form_mail_option_texts() as it stands, over a page that has a designer
// form or not; $asked counts the questions and the reads.
function form_mail_options_test_texts($designer, &$asked)
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/form_mail_options.php');
	pg_assert_same(1, preg_match('/^function pg_form_mail_option_texts\([^)]*\)\s*\{(.*?)\n\}/ms', $code, $m), 'the function is found');
	$body = str_replace(array('pg_page_has_designer_form(', 'db_items(', 'pg_schema_has('), array('$designer_form(', '$rows_of(', '$schema_has('), $m[1]);
	$run = eval('return function ($page_id, $designer_form, $rows_of, $schema_has) {' . $body . "\n};");
	$asked = array('designer' => 0, 'rows' => 0);

	return function ($page_id) use ($run, $designer, &$asked) {
		return $run($page_id, function ($id) use ($designer, &$asked) {
			$asked['designer']++;
			pg_assert_same(3, $id, 'the page of the submission');
			return $designer;
		}, function () use (&$asked) {
			$asked['rows']++;
			return form_mail_options_test_rows();
		}, function () {
			return true;
		});
	};
}

function form_mail_options_test_rows()
{
	$rows = array();
	$add = function ($id, $type, $options, $rules = null) use (&$rows) {
		foreach ($options as $option) {
			$rows[] = array('id' => (string) $id, 'type' => $type, 'rules' => $rules, 'value' => $option[0], 'label' => $option[1]);
		}
	};
	$add(11, 'pick list', array(array('34', 'İstanbul & "çevre" < 5'), array('35', 'İzmir'), array('34', 'Twice'), array('06', '')));
	$add(12, 'check box', array(array('a', '<b>Red</b>'), array('b', 'Blue'), array('Green', 'Green')));
	$add(13, 'radio button', array(array('new', 'Brand new')), '{"earlier":[{"is":"new","was":["old"]}]}');
	$add(14, 'radio button', array(array('1', 'Bad'), array('2', 'Good')), '{"kind":{"is":"scale","from":1,"to":5}}');

	return $rows;
}

// A record with a choice of each kind, of a designer form or a classic one.
function form_mail_options_test_record($designer, $answers = array())
{
	return _test_fmof_record(array(
		11 => array('city', 'pick list'), 12 => array('colours', 'check box'), 13 => array('state', 'radio button'),
		14 => array('score', 'radio button'), 15 => array('note', 'text box'),
	), $answers + array(11 => '34', 12 => array('a', 'Other & more', 'b'), 13 => 'old', 14 => '2', 15 => '34'))
		+ array('texts' => form_mail_options_test_texts($designer, $GLOBALS['form_mail_options_asked']));
}

function form_mail_options_test_body()
{
	return "City: ^^city^^\nColours: ^^colours^^, ^^colours^^%%Yes|No%%\nState: ^^state^^ ^^score^^ ^^note^^\n"
		. '[[Chosen: ^^city^^||none]] https://example.com/?c=^^city^^&x=1 ^^city^^@example.com';
}

// The same form before and after it was converted to the designer: the
// classic one mails what is stored, byte for byte.
function test_form_mail_options_before_and_after_the_conversion()
{
	$title = 'İstanbul & "çevre" < 5';
	$tail = 'https://example.com/?c=34&x=1 34@example.com';

	pg_assert_same("City: 34\nColours: a, Other & more, b, Yes\nState: old 2 34\nChosen: 34 " . $tail,
		_test_fmof_fill(form_mail_options_test_record(false), form_mail_options_test_body()), 'a classic form');
	pg_assert_same(array('designer' => 1, 'rows' => 0), $GLOBALS['form_mail_options_asked'], 'a classic form reads no option');

	pg_assert_same("City: $title\nColours: Red, Other & more, Blue, Yes\nState: Brand new 2 34\nChosen: $title " . $tail,
		_test_fmof_fill(form_mail_options_test_record(true), form_mail_options_test_body()), 'made in the designer');
	pg_assert_same(array('designer' => 1, 'rows' => 1), $GLOBALS['form_mail_options_asked'], 'asked once an e-mail, not once a field');
}

function test_form_mail_options_subject_plain_and_html_print_the_same()
{
	$record = form_mail_options_test_record(true);
	$title = 'İstanbul & "çevre" < 5';

	pg_assert_same('New: ' . $title, _test_fmof_fill($record, 'New: ^^city^^'), 'a subject');
	pg_assert_same('<p>' . h($title) . '</p><a href="https://example.com/?c=34" title="34">34</a>',
		str_replace('>' . h($title) . '</a>', '>34</a>', _test_fmof_fill($record, '<p>^^city^^</p><a href="https://example.com/?c=^^city^^" title="^^city^^">^^city^^</a>', true)),
		'HTML, escaped once, an attribute with the stored value');
	pg_assert_same('<p>34</p>', _test_fmof_fill(form_mail_options_test_record(false), '<p>^^city^^</p>', true), 'a classic form in HTML');
}

function test_form_mail_options_a_value_with_no_text_of_its_own()
{
	foreach (array('99', '06', 'İzmir', ' 34') as $stored) {
		pg_assert_same('City: ' . $stored, _test_fmof_fill(form_mail_options_test_record(true, array(11 => $stored)), 'City: ^^city^^'), $stored);
	}

	pg_assert_same('Green', _test_fmof_fill(form_mail_options_test_record(true, array(12 => 'Green')), '^^colours^^'), 'text and value the same');
	pg_assert_same('^^city^^', _test_fmof_fill(form_mail_options_test_record(true, array(15 => '^^city^^')), '^^note^^'), 'an answer is never read as a variable');

	$empty = form_mail_options_test_record(true);
	unset($empty['answers'][11]);
	pg_assert_same('City: none', _test_fmof_fill($empty, 'City: ^^city^^[[^^city^^||none]]'), 'no answer');
}

// Nothing to choose from: the page is not asked about.
function test_form_mail_options_a_form_without_choices_asks_nothing()
{
	$record = _test_fmof_record(array(15 => array('note', 'text box')), array(15 => '34'))
		+ array('texts' => form_mail_options_test_texts(true, $GLOBALS['form_mail_options_asked']));

	pg_assert_same('34', _test_fmof_fill($record, '^^note^^'));
	pg_assert_same(array('designer' => 0, 'rows' => 0), $GLOBALS['form_mail_options_asked']);
}

function test_form_mail_options_places()
{
	$plain = array(
		'^^a^^' => true, 'City: ^^a^^.' => true, '(^^a^^, ^^a^^/^^a^^)' => true, 'Q=^^a^^' => true, 'why? ^^a^^' => true,
		'https://x.com ^^a^^' => true, "www.x.com\n^^a^^" => true, 'a@b.com ^^a^^' => true, '<^^a^^>' => true,
		'https://x.com/^^a^^' => false, 'https://^^a^^.x.com' => false, '^^a^^://x' => false, 'www.x.com/^^a^^' => false,
		'x.com/^^a^^' => false, '{path}city/^^a^^' => false, '/list?c=^^a^^' => false, '/list?b=1&c=^^a^^' => false,
		'mailto:^^a^^' => false, 'tel:^^a^^' => false, 'info@^^a^^.com' => false, '^^a^^@x.com' => false,
	);

	foreach ($plain as $text => $read) {
		pg_assert_same($read, pg_form_mail_option_places($text, false)[0], $text);
	}

	$html = array(
		'<p>^^a^^</p>' => true, 'https://x.com&nbsp;^^a^^' => true, '<a href="x">^^a^^</a>' => true,
		'<a href="^^a^^">x</a>' => false, "<img alt='> ^^a^^'>" => false, '/l?b=1&amp;c=^^a^^' => false,
		'<title>^^a^^</title>' => false, '<option>^^a^^</option>' => false, '<!-- ^^a^^ -->' => false,
		'<!--pg-cv:n:1-->^^a^^<!--/pg-cv:n:1-->' => false, '<!--pg-lv:n:1:0-->^^a^^<!--/pg-lv:n:1:0-->' => false,
	);

	foreach ($html as $text => $read) {
		pg_assert_same($read, pg_form_mail_option_places($text, true)[0], $text);
	}

	pg_assert_same(array(true, false, true), pg_form_mail_option_places('^^a b^^%%d m Y%% https://x.com/^^a b^^ ^^c^^', false), 'in order');
	pg_assert_same(array(), pg_form_mail_option_places('none', true));
}

// The record view of an e-mail page: its text, its attributes and carriers,
// a list of the answers and the page's elements outside the widget.
function test_form_mail_options_record_view()
{
	$texts = pg_form_mail_option_map(form_mail_options_test_rows());
	$rows = array();

	foreach (array(array(11, 'City', 'pick list', '34'), array(12, 'colours', 'check box', 'a'), array(12, 'colours', 'check box', 'b'), array(15, 'note', 'text box', '34')) as $i => $row) {
		$rows[] = array('form_id' => 7, 'data_id' => $i, 'field_id' => $row[0], 'field_name' => $row[1], 'field_label' => '', 'field_type' => $row[2], 'data' => $row[3]);
	}

	$custom = pg_sw_index_form_data($rows)[7];
	$plain = pg_form_mail_option_values($rows, 7, $custom, array());
	pg_assert_same(array('names' => array(), 'custom' => array(), 'fields' => array()), $plain, 'no text: nothing changes');

	foreach ($rows as $i => $row) {
		$text = pg_form_mail_option_text($texts[$row['field_id']] ?? array(), $row['data']);
		if ($text !== null) $rows[$i]['option_text'] = $text;
	}

	$values = pg_form_mail_option_values($rows, 7, $custom, array());
	$title = h('İstanbul & "çevre" < 5');
	pg_assert_same(array('city', 'colours'), array_keys($values['names']));

	$template = '<p title="^^city^^">^^City^^ ^^colours^^ ^^note^^</p><!--pg-cv:n:1-->^^city^^<!--/pg-cv:n:1--> https://x.com/?c=^^city^^';
	pg_assert_same('<p title="34">' . $title . ' Red, Blue 34</p><!--pg-cv:n:1-->34<!--/pg-cv:n:1--> https://x.com/?c=34',
		pg_sw_apply_tokens(pg_form_mail_option_tokens($template, $values['names']), array(), $custom + $values['custom']));
	pg_assert_same($template, pg_form_mail_option_tokens($template, $plain['names']));
	pg_assert_same(array(), pg_form_mail_option_values($rows, 7, $custom, array('city' => 1, 'colours' => 1))['names'], 'a standard name is not the form\'s');

	$list = pg_sw_list_value_rows(pg_sw_list_form_records($rows)[7], 'colours');
	pg_assert_same(array(
		array('value_shown' => 'Red', '__value_text' => 'a', '__value_param' => 'a'),
		array('value_shown' => 'Blue', '__value_text' => 'b', '__value_param' => 'b'),
	), $list);
	pg_assert_same(array('__value_text' => '34', '__value_param' => '34'), pg_sw_list_value_rows(pg_sw_list_form_records($rows)[7], 'note')[0]);

	$published = array('__field_city' => '34') + $values['fields'];
	pg_assert_same('İstanbul & "çevre" < 5', $values['fields']['__fieldtext_city']);
	pg_assert_same('<b>' . $title . '</b><i title="{pg-rv.0a:__record__field_city}">{pg-rv:__record__field_city} ^^x^^</i>',
		pg_form_mail_option_record('<b>{pg-rv.0a:__record__field_city}</b><i title="{pg-rv.0a:__record__field_city}">{pg-rv:__record__field_city} ^^x^^</i>', $published, '0a'),
		'only what carries the mark, only as text');
}

// The language an e-mail is written in, asked as it is filled in.
function test_form_mail_options_text_is_translated_as_it_is_printed()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/form_mail_options.php');
	pg_assert_same(1, preg_match('/^function pg_form_mail_option_text\([^)]*\)\s*\{(.*?)\n\}/ms', $code, $m), 'the function is found');
	$run = eval('return function ($texts, $values, $translate) {' . str_replace('pg_tr_text(', '$translate(', $m[1]) . "\n};");
	$german = function ($text, $format) {
		return array('text' => array('Red' => 'Rot'), 'inline' => array('<b>Blue</b>' => '<b>Blau</b> &amp; mehr'))[$format][$text] ?? $text;
	};

	pg_assert_same('Rot, Blau & mehr, Green, Red', $run(array('a' => 'Red', 'b' => '<b>Blue</b>', 'c' => 'Green'), array('a', 'b', 'c', 'Red'), $german),
		'each text in the language of the e-mail, an answer that is no option as stored');
	pg_assert_same('Red, b2', pg_form_mail_option_text(array('a' => 'Red'), array('a', 'b2')));
	pg_assert_same(null, pg_form_mail_option_text(array('a' => 'Red'), array('b2')), 'stored: null');
}

// Who prints an option's text: the e-mails alone. Exports, the API, webhooks,
// flows and the site's pages read the stored rows, and nothing is written.
function test_form_mail_options_only_the_emails_print_the_text()
{
	$users = array();
	$root = realpath(PG_FUNCTIONS_DIR);

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
		if ($file->getExtension() !== 'php') continue;
		if (strpos((string) file_get_contents($file->getPathname()), 'pg_form_mail_option') !== false) {
			$users[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
		}
	}

	sort($users);
	pg_assert_same(array('get_form_item_view.php', 'includes/fn/content.php', 'includes/fn/form_mail_options.php', 'includes/fn/page_facts.php',
		'includes/fn/widgets.php', 'includes/fn/widgets_lists.php'), $users);
	pg_assert_same(0, preg_match('/\b(?:INSERT|UPDATE|DELETE|REPLACE)\b\s/', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/form_mail_options.php')));

	$view = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_form_item_view.php');
	pg_assert_contains("if (\$choices && !empty(pg_sw_render_context()['email'])) {\n                require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_mail_options.php');", pg_test_lf($view), 'a page of the site prints what is stored');
}
