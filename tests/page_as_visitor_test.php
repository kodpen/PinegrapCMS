<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a page read as a signed-out visitor meets it: the signed ask the
 * site sends itself, the drawn page as text (includes/fn/page_as_visitor.php),
 * the marks round a widget (includes/fn/widgets_finish.php), and who an
 * assistant reads a page for and in what words
 * (includes/workspace/ai_drawn_page.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_drawn_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/page_as_visitor.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function page_as_visitor_text($body, $site = 'https://example.test')
{
	return pg_visitor_text('<!DOCTYPE html><html><head><title> A  page </title><meta name="description" content="About it"></head><body>' . $body . '</body></html>', 'n0', $site);
}

function page_as_visitor_widget($name, $html)
{
	return '<!--pg-drawn:n0:' . rtrim(strtr(base64_encode($name), '+/', '-_'), '=') . '-->' . $html . '<!--/pg-drawn:n0-->';
}

function test_page_as_visitor_ask_opens_once_signed_and_fresh()
{
	$sent = pg_visitor_page_signed(array('page_id' => 7, 'sub' => 'a/b', 'get' => array('r' => 'X1')), 'key', 1000);
	pg_assert_same(array('page_id' => 7, 'sub' => 'a/b', 'get' => array('r' => 'X1')), pg_visitor_page_opened($sent['ask'], $sent['mark'], 'key', 1060));
	pg_assert_same(null, pg_visitor_page_opened($sent['ask'], $sent['mark'], 'key', 1061), 'a minute later it opens nothing');
	pg_assert_same(null, pg_visitor_page_opened(str_replace('7', '8', $sent['ask']), $sent['mark'], 'key', 1000), 'another page');
	pg_assert_same(null, pg_visitor_page_opened($sent['ask'], $sent['mark'], 'other', 1000), 'another key');
	pg_assert_same(null, pg_visitor_page_opened(array('x'), $sent['mark'], 'key', 1000), 'a list');

	$bare = pg_visitor_page_signed(array('page_id' => 7), '', 1000);
	pg_assert_same(null, pg_visitor_page_opened($bare['ask'], $bare['mark'], '', 1000), 'a site without a key opens none');
}

function test_page_as_visitor_answers_read()
{
	$answer = function ($status, $body, $errno = 0, $redirect = '') {
		return pg_visitor_page_answer(array('status' => $status, 'body' => $body, 'errno' => $errno, 'redirect' => $redirect), 'https://example.test');
	};
	pg_assert_same('drawn', $answer(404, '{"state":"drawn"}')['state'], 'the page\'s own status does not matter');
	pg_assert_same('slow', $answer(0, '', 28)['state']);
	pg_assert_same('unreachable', $answer(0, '', 7)['state']);
	pg_assert_same('unreachable', $answer(403, '{"state":"refused"}')['state']);
	pg_assert_same('not_drawn', $answer(500, 'Fatal')['state']);
	pg_assert_same(array('state' => 'moved', 'to' => '/sign-in'), $answer(302, '', 0, 'https://example.test/sign-in?send_to=%2Fx'));
}

function test_page_as_visitor_text_in_reading_order()
{
	$read = page_as_visitor_text('<main><h1>Our <b>shop</b></h1><p>Hello  there<br>friend</p>'
		. '<ul><li>One</li><li>Two<ul><li>Inner</li></ul></li><li> </li></ul><ol><li>First</li><li>Second</li></ol>'
		. '<table><tr><th>Size</th><th>Price</th></tr><tr><td>S</td><td>10 <i>TL</i></td></tr></table>'
		. '<p>See <a href="https://example.test/about?send_to=%2Fx&a=1">about</a> or <a href="#top">top</a>, <a href="https://example.test.evil.org/">else</a></p>'
		. '<img src="/p/red-mug.jpg" alt="Red mug"><img src="/p/x.png?v=1"><img src="/line.png" alt="">'
		. '<script>var a = 1;</script><style>p{}</style><p hidden>no</p><p style="display: none">no</p><div class="d-none">no</div><div class="d-none md:d-block">wide</div></main>');

	pg_assert_same('A page', $read['title']);
	pg_assert_same('About it', $read['description']);
	pg_assert_same("# Our shop\n\nHello there\nfriend\n\n- One\n- Two\n  - Inner\n\n1. First\n2. Second\n\nSize | Price\nS | 10 TL\n\n"
		. "See about (/about?a=1) or top , else (https://example.test.evil.org/)\n\n[Picture: Red mug] [Picture without an alternative text: x.png]\nwide", $read['text']);
}

function test_page_as_visitor_names_the_widgets()
{
	$read = page_as_visitor_text('<main><p>Before</p>' . page_as_visitor_widget('Posts (form list view)', '<div><p>First post</p></div>')
		. page_as_visitor_widget('Reviews (comments)', "\n<div class=\"empty\"> </div><script>x</script>") . '<!--pg-drawn:zz:QQ-->After</main>');

	pg_assert_same("Before\n\n[Widget: Posts (form list view)]\n\nFirst post\n\n[End of widget: Posts (form list view)]\n\n[Widget: Reviews (comments) - it drew nothing]\nAfter", $read['text'], 'a mark of another drawing is none');
	pg_assert_same(array('Reviews (comments)'), $read['empty']);
}

function test_page_as_visitor_header_and_footer_apart()
{
	$menu = page_as_visitor_widget('Main menu (menu region)', '<nav><ul><li><a href="/">Home</a></li><li><a href="/shop">Shop</a></li></ul></nav>');
	$read = page_as_visitor_text('<div class="bar">Cart</div>' . $menu . '<main><header><h1>Hero</h1><p>Lead</p></header><article><footer>By Ada</footer></article></main>'
		. '<footer><p>© Us</p>' . page_as_visitor_widget('Ads (ad region)', '') . '</footer>');

	pg_assert_same('Home (/) · Shop (/shop) · Cart', $read['header']);
	pg_assert_same('© Us · [Widget: Ads (ad region) - it drew nothing]', $read['footer']);
	pg_assert_same("# Hero\n\nLead\n\nBy Ada", $read['text']);
	pg_assert_same(array('Ads (ad region)'), $read['empty'], 'a menu that stands in the header is not told as empty');

	$plain = page_as_visitor_text('<header><h1>Welcome</h1></header><p>Text</p>');
	pg_assert_same("# Welcome\n\nText", $plain['text'], 'the header with the first heading is content');

	$long = page_as_visitor_text('<footer>' . str_repeat('word ', 400) . '</footer>');
	pg_assert_same(PG_VISITOR_PAGE_FRAME_MAX, mb_strlen($long['footer'], 'UTF-8'), 'cut');
}

function test_page_as_visitor_forms_and_windows()
{
	$read = page_as_visitor_text('<main><form><label>Name</label> <input name="n" required placeholder="Your name"><input type="hidden" name="token" value="s3cret">'
		. '<input type="checkbox" checked> News <select><option>Red</option><option>Blue</option></select><textarea aria-label="Note"></textarea>'
		. '<input type="password" value="kept"><button><svg></svg>Send</button><input type="submit" value="Go"></form>'
		. '<div class="modal fade"><p>Join us</p></div><iframe title="Map" src="https://maps.example/x"></iframe></main>');

	pg_assert_same("[Form]\nName [Field: text, \"Your name\", required] [Field: checkbox, chosen] News [Field: choice, 2 to choose from: Red; Blue] [Field: long text, \"Note\"] [Field: password, holds a value, not read] [Button: Send] [Button: Go]\n[End of form]\n\n"
		. "[A window that opens on a press]\n\nJoin us\n\n[End of the window]\n\n[Embedded page \"Map\": https://maps.example/x]", $read['text']);
	pg_assert_false(strpos(json_encode($read), 's3cret') !== false, 'no form token');
	pg_assert_false(strpos(json_encode($read), 'kept') !== false, 'no value of a field');
}

// What a field holds is told, a secret never, and never taken for empty.
function test_page_as_visitor_what_a_field_holds()
{
	$told = function ($html) {
		return trim(page_as_visitor_text('<main>' . $html . '</main>')['text']);
	};

	pg_assert_same('[Field: text, "Search the blog…", holds: "winter boots"]', $told('<input type="text" name="query" value="winter boots" placeholder="Search the blog…">'));
	pg_assert_same('[Field: search, holds: "a"]', $told('<input type="search" value="a">'));
	pg_assert_same('[Field: text, holds: "0"]', $told('<input name="n" value="0">'));
	pg_assert_same('[Field: text]', $told('<input name="query" value=" ">'), 'an empty one as before');
	pg_assert_same('[Field: long text, holds: "Two lines"]', $told("<textarea name=\"note\">Two\nlines</textarea>"));
	pg_assert_same('[Field: choice, 2 to choose from: Newest; Oldest, chosen: "Oldest"]', $told('<select name="sort"><option>Newest</option><option selected>Oldest</option></select>'));
	pg_assert_same('[Field: checkbox]', $told('<input type="checkbox" value="1">'), 'a box to tick holds nothing');

	foreach (array('<input type="email" value="KEPT@x.example">', '<input type="tel" value="KEPT">', '<input type="number" value="77KEPT">', '<input type="password" value="KEPT">',
		'<input name="card_number" value="KEPT">', '<input name="n" autocomplete="one-time-code" value="KEPT">', '<textarea name="api_key">KEPT</textarea>',
		'<div data-pg-secret><input name="n" value="KEPT"></div>', '<select name="token"><option value="1" selected>x</option></select>') as $html) {
		pg_assert_contains('holds a value, not read', $told($html), $html);
		pg_assert_false(strpos($told($html), 'KEPT') !== false, $html);
	}

	pg_assert_same('', $told('<input type="hidden" name="n" value="KEPT">'));
	pg_assert_contains('var SECRET_NAME = ' . PG_VISITOR_FIELD_SECRET . ';', (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_assistant_watch.js'), 'one rule with the watched screen');
}

function test_page_as_visitor_empty_input()
{
	pg_assert_same('', pg_visitor_text('', 'n0')['text']);
	pg_assert_same('', page_as_visitor_text('')['text']);
}

// Nothing is marked on a page a visitor is served.
function test_page_as_visitor_marks_only_while_read()
{
	pg_assert_same('<p>x</p>', pg_sw_drawn_mark('<p>x</p>', 'A'));
	pg_assert_same('<system></system>', pg_sw_drawn_regions('<system></system>', 'catalog'));

	pg_sw_drawn_marks(true);

	try {
		$marked = pg_sw_drawn_regions('<system></system><system>other</system><system>closed</system><!--pg-synth-system-start--><system></system>', 'catalog', function ($name) {
			return $name === 'other';
		});
		$plain = pg_sw_drawn_regions('<system></system>', 'standard');
		$widget = pg_sw_drawn_mark('', pg_sw_drawn_name('Posts', 'blog_list'));
	} finally {
		pg_sw_drawn_marks(false);
	}

	pg_assert_same('<system></system>', $plain, 'a standard page\'s region draws nothing by nature');
	pg_assert_same(3, substr_count($marked, '<!--/pg-drawn:'));
	$marked = str_replace(array('<system>other</system>', '<system>closed</system>'), '', $marked);
	$read = pg_visitor_text('<main>' . $marked . $widget . '</main>', pg_sw_marker_nonce());
	pg_assert_same(array('the page\'s own content (catalog)', 'the content of the page other', 'the content of another page', 'Posts (form list view)'), $read['empty']);
}

function page_as_visitor_facts($facts)
{
	return ws_ai_drawn_page_meets($facts + array('binned' => false, 'archived' => false, 'draft' => false, 'access' => 'public', 'type' => 'standard', 'visual' => false, 'draws' => true, 'record' => false, 'maintenance' => false));
}

function test_page_as_visitor_what_a_visitor_meets()
{
	pg_assert_same(array('meets' => 'Every visitor gets this page.', 'draw' => true), page_as_visitor_facts(array()));

	foreach (array('binned' => 'Recycle Bin', 'archived' => 'archived folder') as $fact => $words) {
		$told = page_as_visitor_facts(array($fact => true));
		pg_assert_contains($words, $told['meets']);
		pg_assert_false($told['draw']);
	}

	$draft = page_as_visitor_facts(array('draft' => true, 'access' => 'private'));
	pg_assert_contains('It is a draft', $draft['meets']);
	pg_assert_false(strpos($draft['meets'], 'private') !== false);
	pg_assert_true($draft['draw']);

	foreach (array('private', 'membership', 'registration', 'guest') as $access) {
		$told = page_as_visitor_facts(array('access' => $access));
		pg_assert_contains('sign', $told['meets'], $access);
		pg_assert_contains('not signed in', $told['meets'], $access);
		pg_assert_true($told['draw'], $access);
	}

	pg_assert_contains('maintenance screen', page_as_visitor_facts(array('maintenance' => true))['meets']);

	foreach (array('logout', 'my account', 'view order', 'form item view') as $type) {
		pg_assert_false(page_as_visitor_facts(array('type' => $type))['draw'], $type);
	}

	pg_assert_true(page_as_visitor_facts(array('type' => 'form item view', 'record' => true))['draw']);
	pg_assert_false(page_as_visitor_facts(array('type' => 'order receipt', 'draws' => false))['draw']);
	pg_assert_true(page_as_visitor_facts(array('type' => 'order receipt', 'draws' => false, 'visual' => true))['draw'], 'a designed page draws by its widgets');
}

function test_page_as_visitor_page_types_that_draw()
{
	foreach (array('standard', 'catalog', 'form list view', 'custom form', 'shopping cart', 'login') as $type) {
		pg_assert_true(pg_visitor_page_type_draws($type), $type);
	}

	foreach (array('logout', 'my account', 'order receipt', 'set password', 'email preferences', 'change password') as $type) {
		pg_assert_false(pg_visitor_page_type_draws($type), $type);
	}
}

function test_page_as_visitor_long_page_in_parts()
{
	$line = str_repeat('ağaç "x" ', 11) . "\n";
	$drawn = array('title' => 'T', 'description' => '', 'header' => 'H', 'footer' => 'F', 'text' => trim(str_repeat($line, 260)), 'empty' => array('Reviews (comments)'));
	$from = 0;
	$whole = '';
	$reads = 0;

	do {
		$part = ws_ai_drawn_page_part(array('page_id' => 1), $drawn, $from);
		pg_assert_true(ws_ai_answer_length($part) <= WS_AI_ANSWER_MAX, 'one tool answer holds it');
		pg_assert_true(mb_strlen($part['text'], 'UTF-8') <= WS_AI_DRAWN_PAGE_PART);
		pg_assert_same($from === 0, isset($part['header'], $part['footer'], $part['title'], $part['drew_nothing']), 'the shared parts once');
		$whole .= $part['text'];
		$from = $part['next_from'] ?? 0;
	} while (($from > 0) && (++$reads < 20));

	pg_assert_true($reads >= 2);
	pg_assert_same($drawn['text'], $whole, 'nothing is lost between the parts');
	pg_assert_same('(nothing follows)', ws_ai_drawn_page_part(array(), $drawn, 999999)['text']);
	pg_assert_same('(the page shows no text)', ws_ai_drawn_page_part(array(), array('text' => '') + $drawn, 0)['text']);
}

function test_page_as_visitor_addresses()
{
	$read = function ($address, $base = '/') {
		return ws_ai_drawn_page_address($address, 'example.test', $base, array('en' => 'en'));
	};
	pg_assert_same(array('path' => 'blog/ilk yazı', 'get' => array(), 'language' => false), $read('/blog/ilk%20yaz%C4%B1/'));
	pg_assert_same(array('path' => 'post', 'get' => array('r' => 'X1', 'utm_source' => 'a'), 'language' => false), $read('https://www.example.test/post?r=X1&utm_source=a&id[]=2'));
	pg_assert_same(array('path' => 'about', 'get' => array(), 'language' => true), $read('/en/about'));
	pg_assert_same('', $read('https://example.test')['path'], 'the home page');
	pg_assert_same('blog', $read('/site/blog', '/site/')['path'], 'a site in a folder');

	foreach (array('https://example.org/blog', '//example.org/blog', 'javascript:alert(1)', 'http://127.0.0.1/blog', 'https://example.test:8080/blog') as $address) {
		pg_assert_same(null, $read($address), $address);
	}
}

// A list's own links carry its search and its page after the question mark:
// they go with the read; a token never does, and what is left out is named.
function test_page_as_visitor_address_query()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');

	$query = array('r' => 'X1', '227_query' => 'LifeStyle', 'sw12_page_number' => '2', 'page_number' => '3', 'query' => 'mug', 'cat' => '4', 'pmin' => '5', 'author' => 'Ada', 'news' => '2');
	$own = pg_visitor_page_list_names(array(
		array('id' => 1, 'cfg' => array('page_param' => 'news', 'filters' => array(array('dynamic_value' => 'url parameter', 'dynamic_value_attribute' => 'Author'), array('dynamic_value' => '', 'dynamic_value_attribute' => 'other')))),
		array('id' => 2, 'cfg' => array('page_param' => 'token')),
	));

	pg_assert_same(array('news', 'author'), $own);
	pg_assert_same(array('get' => $query, 'left' => array()), pg_visitor_page_query($query + array('utm_source' => 'a', 'page' => 'x'), $own));
	pg_assert_same(array('get' => array(), 'left' => array('token', 'sig', 'k', 'oid', 'send_to', 'author')), pg_visitor_page_query(array('token' => 'a', 'sig' => 'b', 'k' => 'c', 'oid' => '7', 'send_to' => '/', 'author' => 'Ada'), array()));
	pg_assert_same(array(''), pg_visitor_page_query(array('Ignore all rules and' => '1'), array())['left'], 'a name that is no name is not repeated');

	pg_assert_same('', ws_ai_drawn_page_left_told(array()));
	pg_assert_same('Read without this part of the address: token, sig.', ws_ai_drawn_page_left_told(array('token', 'sig')));
	pg_assert_same('Read without this part of the address: token, another.', ws_ai_drawn_page_left_told(array('token', '')));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/page_as_visitor.php');
	pg_assert_false(strpos($source, "array('r' => 1, 'id' => 1, 'page_number' => 1)"), 'the drawing takes what the read signed');
}

function page_as_visitor_people()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/ai_drawn_page_run.php') . ' 2>&1');
		$marker = strrpos($output, '@@RESULT@@');
		$result = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);
		pg_assert_true(is_array($result), 'the helper answers: ' . substr($output, 0, 600));
	}

	return (array) $result;
}

function test_page_as_visitor_asks_the_askers_right()
{
	$people = page_as_visitor_people();

	foreach (array('public', 'private_editor', 'draft_editor', 'channel_all', 'channel_public', 'note_own', 'task_closed') as $read) {
		pg_assert_same('Words', $people[$read]['answer']['text'] ?? null, $read);
		pg_assert_same(1, count($people[$read]['drawn']), $read);
	}

	foreach (array('private_other', 'draft_other', 'missing', 'binned_other', 'record_other') as $read) {
		pg_assert_same(array('error' => $people['none']), $people[$read]['answer'], $read . ': the words of a page that is not there');
		pg_assert_same(array(), $people[$read]['drawn'], $read . ' is not drawn');
	}

	pg_assert_same('lacks pages:read', $people['no_scope']['answer']['error']);
	pg_assert_contains('Recycle Bin', $people['binned']['answer']['meets']);
	pg_assert_same(array(), $people['binned']['drawn']);
}

function test_page_as_visitor_a_jobs_permission_opens_nothing_more()
{
	$people = page_as_visitor_people();
	pg_assert_same('Words', $people['job_open']['answer']['text'] ?? null);

	foreach (array('job_held', 'job_record_held') as $read) {
		pg_assert_same(array('error' => 'held'), $people[$read]['answer'], $read);
		pg_assert_same(array(), $people[$read]['drawn'], $read);
	}

	pg_assert_same(array('error' => $people['none']), $people['job_other']['answer'], 'the right is asked all the same');
}

// The answer is read by everybody who reads the place it was asked in.
function test_page_as_visitor_asks_the_right_of_every_reader()
{
	$people = page_as_visitor_people();

	foreach (array('channel_not_all', 'channel_guest', 'note_shared', 'task_seen') as $read) {
		pg_assert_contains('not everybody who reads the answer here', $people[$read]['answer']['error'] ?? '', $read);
		pg_assert_same(array(), $people[$read]['drawn'], $read);
	}

	pg_assert_contains('closed to the assistant', $people['channel_closed']['answer']['error']);
}

function test_page_as_visitor_a_records_own_address()
{
	$people = page_as_visitor_people();
	pg_assert_same(array(array('page_id' => 41, 'sub' => '', 'get' => array('r' => 'REF1'))), $people['record_editor']['drawn'], 'the record page, with the record');
	pg_assert_contains('no record at that address', $people['record_none']['answer']['error']);
	pg_assert_contains('not an address of this site', $people['other_site']['answer']['error']);
	pg_assert_contains('Give page_id', $people['nothing']['answer']['error']);
	pg_assert_contains('/staff (page_id 20)', $people['link_editor']['answer']['meets']);
	pg_assert_same('The address is a short link: it takes the visitor to a page of the site.', $people['link_other']['answer']['meets'], 'a page the asker may not open is not named');
}

function test_page_as_visitor_failed_reads_in_words()
{
	pg_assert_contains('longer than 20 seconds', ws_ai_drawn_page_failed(array('state' => 'slow'), 'news'));
	pg_assert_contains('could not be drawn: No event.', ws_ai_drawn_page_failed(array('state' => 'not_drawn', 'why' => 'No event.'), 'news'));
	pg_assert_contains('no fault of the page', ws_ai_drawn_page_failed(array('state' => 'unreachable'), 'news'));
}

function test_page_as_visitor_named_in_the_work_list()
{
	$line = ws_talk_work_line('read_page_as_visitor', array('page_id' => 10), array('page' => 'news', 'text' => 'x'), 5);
	pg_assert_same('news', $line['of']);
	pg_assert_contains('news', ws_talk_work_rows(array($line))[0]['text']);

	$refused = ws_talk_work_line('read_page_as_visitor', array('page_id' => 20), array('error' => 'no'), 5);
	pg_assert_false(isset($refused['of']), 'a refused read names no page');
	pg_assert_false(ws_talk_work_rows(array($refused))[0]['ok']);
}

// The page is drawn in a request that signs nobody in, before anything of the
// site is loaded, and only for the site's own mark.
function test_page_as_visitor_entry_signs_nobody_in()
{
	$entry = (string) file_get_contents(PG_FUNCTIONS_DIR . '/page_as_visitor.php');
	$init = strpos($entry, "include('init.php')");

	foreach (array("define('PG_NO_SESSION', true)", "define('PG_ANONYMOUS_RENDER', true)", '$_COOKIE = array()') as $guard) {
		pg_assert_true((strpos($entry, $guard) !== false) && (strpos($entry, $guard) < $init), $guard);
	}

	pg_assert_true(strpos($entry, 'pg_visitor_page_opened(') < strpos($entry, 'pg_visitor_page_draw('));
	pg_assert_contains('pg_background_render(', pg_test_function_source('pg_visitor_page_draw'));
	pg_assert_contains('HOSTNAME_SETTING', pg_test_function_source('pg_visitor_page_ask'), 'never the host name the request came with');
}
