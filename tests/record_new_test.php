<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the "New post" window of the Pages window's "Content" tab
 * (includes/fn/record_new.php, assets/js/style_designer_newrecord.js):
 * which fields it asks, its refusals, the record made not complete through
 * the item's writer with the designer as the source, and its wiring.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A blog form's fields as pg_rec_new_fields() reads them.
function pg_test_rec_new_fields()
{
	$f = function ($id, $name, $type, $control, $required, $rss = '', $extra = array()) {
		return $extra + array(
			'id' => $id, 'name' => $name, 'label' => ucfirst($name), 'type' => $type, 'wysiwyg' => ($control === 'rich') ? 1 : 0,
			'multiple' => 0, 'required' => $required ? '1' : '0', 'maxlength' => 0, 'rss_field' => $rss, 'office_use_only' => 0,
			'control' => $control, 'edit' => ($control === 'choice') ? '' : $control, 'options' => array(), 'start' => '',
		);
	};

	return array(
		$f(1, 'title', 'text box', 'text', true, 'title'),
		$f(2, 'body', 'text area', 'rich', true, 'description'),
		$f(3, 'category', 'pick list', 'choice', true, '', array('options' => array('News', 'Notes'), 'start' => 'News')),
		$f(4, 'summary', 'text box', 'text', false),
		$f(5, 'picture', 'file upload', '', true, 'media', array('edit' => 'picture')),
		$f(6, 'author', 'text box', 'text', true, '', array('maxlength' => 10)),
	);
}

// Readers without a database; `log` keeps what the writer was asked.
function pg_test_rec_new_io($opts = array())
{
	$log = new ArrayObject();
	$opts += array('form' => true, 'slug' => 0, 'pretty' => true, 'taken' => array(), 'check' => array(), 'approval' => false, 'made' => true);

	$io = array(
		'form' => function ($form) use ($opts) {
			return ($opts['form'] && $form === 11)
				? array('page_id' => 11, 'form_name' => 'Blog', 'folder_id' => 2, 'pretty' => $opts['pretty'], 'slug' => $opts['slug'])
				: null;
		},
		'fields' => function ($form) use ($opts) {
			$fields = pg_test_rec_new_fields();

			if ($opts['slug']) {
				$fields[] = array('id' => $opts['slug'], 'name' => 'slug', 'label' => 'Slug', 'type' => 'text box', 'wysiwyg' => 0, 'multiple' => 0,
					'required' => '0', 'maxlength' => 0, 'rss_field' => '', 'office_use_only' => 0, 'control' => 'text', 'edit' => 'text',
					'options' => array(), 'start' => '');
			}

			return $fields;
		},
		'folder_edit' => function ($folder) {
			return $folder === 2;
		},
		'approval' => function () use ($opts) {
			return $opts['approval'];
		},
		'taken' => function ($form, $name) use ($opts) {
			return in_array($name, $opts['taken'], true);
		},
		'base' => function ($page) {
			return ($page === 7) ? '/blog-post/' : '';
		},
		'check' => function ($form, $fields, $values) use ($opts, $log) {
			$log['checked'] = $values;

			return $opts['check'];
		},
		'create' => function ($form, $fields, $values, $complete, $source) use ($opts, $log) {
			$log['created'] = array('form' => $form['page_id'], 'values' => $values, 'complete' => $complete, 'source' => $source);

			return $opts['made'] ? array('id' => 90, 'reference_code' => 'R90', 'address_name' => 'hello-world') : false;
		},
	);

	return array($io, $log);
}

// The Title always, then each required field the page has no spot for and
// the window can ask; a required field it cannot ask is named for later.
function test_record_new_asked()
{
	$fields = pg_test_rec_new_fields();

	$set = pg_rec_new_asked($fields, array(2, '6', 'x', -1));
	pg_assert_same(array(1, 3), array_column($set['asked'], 'id'), 'the Title and the choice the page does not print');
	pg_assert_same(array(5), array_column($set['later'], 'id'), 'a picture without a spot is filled afterwards');
	pg_assert_same(1, $set['title']);

	$none = pg_rec_new_asked($fields, array());
	pg_assert_same(array(1, 2, 3, 6), array_column($none['asked'], 'id'), 'no spot known: every required field the window can ask');

	$fields[0]['required'] = '0';
	pg_assert_same(array(1, 3), array_column(pg_rec_new_asked($fields, array(1, 2, 6))['asked'], 'id'), 'the Title is asked even when printed and not required');

	$no_title = pg_rec_new_asked(array_slice(pg_test_rec_new_fields(), 1), array());
	pg_assert_same(0, $no_title['title']);
}

// A field's control in the window: the in-place ones but a picture, and a
// single choice.
function test_record_new_control()
{
	pg_assert_same('text', pg_rec_new_control(array('type' => 'text box')));
	pg_assert_same('rich', pg_rec_new_control(array('type' => 'text area', 'wysiwyg' => 1)));
	pg_assert_same('number', pg_rec_new_control(array('type' => 'text box'), 'number'));
	pg_assert_same('date', pg_rec_new_control(array('type' => 'date')));
	pg_assert_same('choice', pg_rec_new_control(array('type' => 'pick list', 'multiple' => 0)));
	pg_assert_same('choice', pg_rec_new_control(array('type' => 'radio button')));
	pg_assert_same('', pg_rec_new_control(array('type' => 'pick list', 'multiple' => 1)), 'a pick list of several answers');
	pg_assert_same('', pg_rec_new_control(array('type' => 'pick list'), 'reference'));
	pg_assert_same('', pg_rec_new_control(array('type' => 'file upload'), 'image'), 'a picture is chosen on the page');
	pg_assert_same('', pg_rec_new_control(array('type' => 'check box')));
	pg_assert_same('', pg_rec_new_control(array('type' => 'check box'), 'reference'), 'only the controls the window draws');
}

// What was typed as the writer takes it.
function test_record_new_values()
{
	$set = pg_rec_new_asked(pg_test_rec_new_fields(), array());
	$values = pg_rec_new_values($set['asked'], array(1 => '  Hello  ', '2' => "One <b>\r\nline\r\n\r\nTwo", 3 => array('x'), 4 => 'not asked'));

	pg_assert_same('Hello', $values[1], 'a line of text is trimmed');
	pg_assert_same('<p>One &lt;b&gt;<br>' . "\n" . 'line</p><p>Two</p>', $values[2], 'formatted text from plain lines, escaped');
	pg_assert_same('', $values[3], 'a value that is no text');
	pg_assert_false(isset($values[4]), 'a field not asked is left out');
	pg_assert_same('', pg_rec_new_paragraphs("  \n\n "));
}

// The window's refusals stand under their fields.
function test_record_new_refusals()
{
	$set = pg_rec_new_asked(pg_test_rec_new_fields(), array(2));
	$asked = $set['asked'];

	$bad = pg_rec_new_refusals($asked, array(1 => '<b></b>', 3 => 'Other', 6 => str_repeat('a', 11)), 1, '');
	pg_assert_same(array(1, 3, 6), array_keys($bad));
	pg_assert_same(lang('Write a title first.'), $bad[1]);
	pg_assert_true(strpos($bad[3], 'Category') !== false, 'a choice outside the options: ' . $bad[3]);
	pg_assert_true(strpos($bad[6], '10') !== false, 'over the field\'s length: ' . $bad[6]);

	$empty = pg_rec_new_refusals($asked, array(1 => 'Hello', 3 => '', 6 => 'Ann'), 1, '');
	pg_assert_same(array(3), array_keys($empty), 'a required field asked and empty');

	$long = pg_rec_new_refusals($asked, array(1 => str_repeat('ş', 256), 3 => 'News', 6 => 'Ann'), 1, str_repeat('a', 256));
	pg_assert_same(array(1, 'address'), array_keys($long), 'a Title and an address over 255 characters');

	pg_assert_same(array(), pg_rec_new_refusals($asked, array(1 => 'Hello', 3 => 'Notes', 6 => 'Ann'), 1, 'hello'));
}

// The address follows the writer: a typed one only with a slug field.
function test_record_new_address_name()
{
	pg_assert_same('bulut-bilisimin-avantajlari', pg_rec_new_address_name('Bulut Bilişimin Avantajları', '', false));
	pg_assert_same('bulut', pg_rec_new_address_name('<b>Bulut</b>', 'typed', false), 'without a slug field the typed address is not used');
	pg_assert_same('my-own', pg_rec_new_address_name('Bulut', ' My Own ', true));
	pg_assert_same('bulut', pg_rec_new_address_name('Bulut', '  ', true));
}

// Who may make a record: the record's own screen's rights; approval sends
// the person to that screen.
function test_record_new_rights()
{
	list($io) = pg_test_rec_new_io();

	pg_assert_same('missing', pg_rec_new_read(array('role' => '0'), array('form' => 12), $io)['status']);
	pg_assert_same('denied', pg_rec_new_read(array('role' => '3'), array('form' => 11), $io)['status'], 'a user without Manage Forms');
	pg_assert_same('ok', pg_rec_new_read(array('role' => '3', 'manage_forms' => '1'), array('form' => 11), $io)['status'], 'Manage Forms with the folder');
	pg_assert_same('denied', pg_rec_new_create(array('role' => '3'), array('form' => 11), $io)['status']);

	list($waits, $log) = pg_test_rec_new_io(array('approval' => true));
	pg_assert_same('approval', pg_rec_new_create(array('role' => '2'), array('form' => 11, 'values' => array(1 => 'Hi')), $waits)['status']);
	pg_assert_false(isset($log['created']), 'nothing is made while changes wait for approval');
	pg_assert_same('ok', pg_rec_new_read(array('role' => '1'), array('form' => 11), $waits)['status'], 'a designer is not held');
}

// The read: the form, the start of the address, each field with both
// controls and its starting value.
function test_record_new_read()
{
	list($io) = pg_test_rec_new_io(array('slug' => 9));
	$read = pg_rec_new_read(array('role' => '1'), array('form' => '11', 'page' => 7), $io);

	pg_assert_same(array('form_page_id' => 11, 'name' => 'Blog', 'pretty' => true, 'slug' => 9, 'base' => '/blog-post/'), $read['form']);
	pg_assert_same(array(1, 2, 3, 4, 5, 6, 9), array_column($read['fields'], 'id'));
	pg_assert_same(array('choice', '', 'News', array('News', 'Notes')), array($read['fields'][2]['control'], $read['fields'][2]['edit'], $read['fields'][2]['value'], $read['fields'][2]['options']));
	pg_assert_same(array('', 'picture'), array($read['fields'][4]['control'], $read['fields'][4]['edit']), 'a picture is found on the page, not asked');
	pg_assert_same('', pg_rec_new_read(array('role' => '1'), array('form' => 11, 'page' => 8), $io)['form']['base'], 'a page not seen gives no address start');
}

// "Create and write": the record is made not complete, through the item's
// writer, with the designer as the source; a refusal makes nothing.
function test_record_new_create()
{
	$user = array('role' => '1', 'id' => 4);
	$req = array('form' => 11, 'values' => array(1 => ' Hello world ', 3 => 'Notes', 4 => 'sneaked in', 6 => 'Ann'), 'spots' => array(2, 5));

	list($io, $log) = pg_test_rec_new_io();
	$made = pg_rec_new_create($user, $req, $io);
	pg_assert_same('created', $made['status']);
	pg_assert_same(array('id' => 90, 'reference_code' => 'R90', 'address_name' => 'hello-world', 'title' => 'Hello world'), $made['record']);
	pg_assert_same(false, $log['created']['complete'], 'saved for later: not live');
	pg_assert_same('designer', $log['created']['source']);
	pg_assert_same(array(1 => 'Hello world', 3 => 'Notes', 6 => 'Ann'), $log['created']['values'], 'only the asked fields');

	list($io, $log) = pg_test_rec_new_io();
	$empty = pg_rec_new_create($user, array('form' => 11, 'values' => array(1 => '  ', 3 => ''), 'spots' => array(2, 6)), $io);
	pg_assert_same('invalid', $empty['status']);
	pg_assert_same(array(1, 3), array_column($empty['errors'], 'field_id'));
	pg_assert_false(isset($log['created']) || isset($log['checked']), 'nothing made, the writer not asked');

	list($io, $log) = pg_test_rec_new_io(array('taken' => array('hello-world')));
	$taken = pg_rec_new_create($user, $req, $io);
	pg_assert_same('invalid', $taken['status'], 'the address in use');
	pg_assert_same(1, $taken['errors'][0]['field_id'], 'the refusal stands under the Title');
	pg_assert_false(isset($log['created']));

	list($io, $log) = pg_test_rec_new_io(array('slug' => 9, 'taken' => array('mine')));
	$typed = pg_rec_new_create($user, $req + array('address' => 'Mine'), $io);
	pg_assert_same('address', $typed['errors'][0]['field_id'], 'a typed address in use: under the address');

	list($io, $log) = pg_test_rec_new_io(array('slug' => 9));
	pg_assert_same('created', pg_rec_new_create($user, $req + array('address' => 'my-post'), $io)['status']);
	pg_assert_same('my-post', $log['created']['values'][9], 'a typed address is written to the slug field');

	list($io, $log) = pg_test_rec_new_io(array('pretty' => false, 'taken' => array('hello-world')));
	pg_assert_same('created', pg_rec_new_create($user, $req + array('address' => 'x'), $io)['status'], 'no address check without named addresses');
	pg_assert_same(array(1 => 'Hello world', 3 => 'Notes', 6 => 'Ann'), $log['created']['values'], 'no slug field: the typed address is dropped');

	list($io, $log) = pg_test_rec_new_io(array('check' => array(6 => 'Please enter a valid date for Author')));
	$checked = pg_rec_new_create($user, $req, $io);
	pg_assert_same(array(array('field_id' => 6, 'message' => 'Please enter a valid date for Author')), $checked['errors'], 'the writer\'s own checks');
	pg_assert_false(isset($log['created']));

	list($io) = pg_test_rec_new_io(array('made' => false));
	pg_assert_same('failed', pg_rec_new_create($user, $req, $io)['status']);
}

// A record saved for later is listed in the Content tab as not live.
function test_record_new_listed_not_live()
{
	pg_assert_same(array(), pg_rec_content_live(11, array('page_id' => 7, 'cfg' => array()), array(array('id' => 90, 'reference_code' => 'R90', 'complete' => '0'))));
	pg_assert_true(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/record_content.php'), "AND forms.complete = '1'") === false, 'the tab lists records saved for later');
}

// The window asks what the server asks: the JavaScript twin of pg_rec_new_asked().
function test_record_new_asked_twin()
{
	if (!function_exists('exec')) {
		return;
	}

	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return;
	}

	$fields = array();

	foreach (pg_test_rec_new_fields() as $f) {
		$fields[] = array('id' => $f['id'], 'required' => $f['required'] === '1', 'rss' => $f['rss_field'], 'control' => $f['control']);
	}

	$script = "var P = null, StyleDesigner = { definePart: function (n, f) { P = f({ _sdT: function (s) { return s; }, esc: function (s) { return s; } }); } };\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_newrecord.js') . "\n"
		. 'var F = ' . json_encode($fields) . ";\n"
		. 'var ids = function (l) { return l.map(function (f) { return f.id; }); };' . "\n"
		. 'var a = P._asked(F, P._spotIds([{ field: 2 }, { field: 6 }, { field: 2 }])), b = P._asked(F, null);' . "\n"
		. 'console.log(JSON.stringify([ids(a.asked), ids(a.later), a.title, ids(b.asked)]));';
	$file = @tempnam(sys_get_temp_dir(), 'pgnr');
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $status);
	@unlink($file);

	pg_assert_same(0, $status, implode("\n", $out));
	$php = pg_rec_new_asked(pg_test_rec_new_fields(), array(2, 6));
	pg_assert_same(array(array_column($php['asked'], 'id'), array_column($php['later'], 'id'), 1, array(1, 2, 3, 6)), json_decode(implode("\n", $out), true));
}

// The endpoints, the part and the Pages window's button are wired.
function test_record_new_wiring()
{
	$panel = file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/designer.php');

	foreach (array('record_new_read', 'record_new_address', 'record_new_create') as $sub) {
		pg_assert_true(strpos($panel, "\$content_ok[] = '" . $sub . "';") !== false, $sub . ' is open to the content roles');
		pg_assert_true(strpos($panel, "case '" . $sub . "':") !== false, $sub);
	}

	$cache = pg_page_cache_panel_sub_actions();
	pg_assert_true(in_array('record_new_create', $cache['designer']['dirty'], true), 'a record made empties the page cache');
	pg_assert_true(in_array('record_new_read', $cache['designer']['clean'], true));
	pg_assert_true(in_array('record_new_address', $cache['designer']['clean'], true));

	pg_assert_true(strpos(file_get_contents(PG_FUNCTIONS_DIR . '/functions.php'), "/includes/fn/record_new.php'") !== false);
	$part = include PG_FUNCTIONS_DIR . '/includes/designer_parts/newrecord.php';
	pg_assert_same(array('assets/js/style_designer_newrecord.js'), $part['sources']);

	$pages = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_pages.js');
	pg_assert_true(strpos($pages, 'h.newRecord(win,') !== false, 'the button opens the window');
	pg_assert_true(strpos($pages, 'h.openRecord(g.page_id, g.sid, record.id, record.title)') !== false, 'the record made opens as a row does');

	$core = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($core, "_sdPartCall('newrecord', 'open', [win, _pgNewRecordHost(group, back, done)])") !== false);
	pg_assert_true(strpos($core, "_pgApiPost('record_new_' + op, body || {})") !== false);
	pg_assert_true(strpos($core, "return _sdPartLoad('recordedit').then(function () { return new Promise(") !== false, 'the spots\' module comes with the part recordedit');
}

// A number is written as the item's own screen writes it (pg_coll_number_value()):
// the writer's check normalises it in a live form the write does not reuse,
// so the window's values carry the normalised number themselves.
function test_record_new_values_number()
{
	$asked = array(
		array('id' => 7, 'type' => 'text box', 'control' => 'number'),
		array('id' => 8, 'type' => 'text box', 'control' => 'number'),
		array('id' => 9, 'type' => 'text box', 'control' => 'number'),
	);

	pg_assert_same(array(7 => '12.5', 8 => '7', 9 => 'ten'), pg_rec_new_values($asked, array(7 => '12,5', 8 => ' 7 ', 9 => 'ten')), 'a comma and spaces as the screen writes them; a word left to the writer\'s check');
	pg_assert_same(array(7 => '1234.56', 8 => '1234.56', 9 => ''), pg_rec_new_values($asked, array(7 => '1.234,56', 8 => '1,234.56', 9 => '')), 'thousands left out, as the item\'s screen does');
}

function test_record_new_number_read_two_ways()
{
	$asked = array(array('id' => 7, 'label' => 'Price', 'type' => 'text box', 'control' => 'number'), array('id' => 8, 'label' => 'Note', 'type' => 'text box', 'control' => 'text'));
	$errors = pg_rec_new_number_refusals($asked, array(7 => '250.000', 8 => '250.000'), true);

	pg_assert_same(array(7), array_keys($errors), 'the number field alone');
	pg_assert_contains('250000', $errors[7]);
	pg_assert_same(array(), pg_rec_new_number_refusals($asked, array('7' => '250,000'), true));
	pg_assert_same(array(), pg_rec_new_number_refusals($asked, array(7 => '250.000'), false), 'the point is the decimal mark');
	pg_assert_same(array(), pg_rec_new_number_refusals($asked, null, true));
}

// A collection without a Title field (or with no field at all): the server
// makes the record, so the window does not stop "Create and write" on a
// Title it never drew.
function test_record_new_without_title()
{
	$set = pg_rec_new_asked(array(), array());
	pg_assert_same(array('asked' => array(), 'later' => array(), 'title' => 0), $set);

	list($io, $log) = pg_test_rec_new_io();
	$io['fields'] = function () {
		return array();
	};
	pg_assert_same('created', pg_rec_new_create(array('role' => '1', 'id' => 4), array('form' => 11, 'values' => array()), $io)['status'], 'no field: the record is made');

	$js = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_newrecord.js'));
	pg_assert_true(strpos($js, "if (S.set.title && !String(values[S.set.title] || '').trim()) {") !== false, 'the Title is asked for only when the window drew one');
}

// A choice shows its options' labels, as Add Submitted Form and the site do;
// the value is what is sent and checked.
function test_record_new_choice_labels()
{
	list($io) = pg_test_rec_new_io();
	$fields = $io['fields'];
	$io['fields'] = function ($form) use ($fields) {
		$all = $fields($form);
		$all[2]['labels'] = array('Latest news', '');

		return $all;
	};
	$read = pg_rec_new_read(array('role' => '1'), array('form' => 11, 'page' => 7), $io);
	pg_assert_same(array('News', 'Notes'), $read['fields'][2]['options'], 'the values');
	pg_assert_same(array('Latest news', 'Notes'), $read['fields'][2]['labels'], 'a label, else the value');
	pg_assert_same(array(), $read['fields'][0]['labels'], 'no choice, no labels');

	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/record_new.php');
	pg_assert_true(strpos($src, 'SELECT value, label, default_selected FROM form_field_options') !== false, 'the option rows\' labels are read');
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer_newrecord.js');
	pg_assert_true(strpos($js, "'>' + esc((f.labels && f.labels[i]) || o) + '</option>'") !== false, 'the list shows the labels');
}
