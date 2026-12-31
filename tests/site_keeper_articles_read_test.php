<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The site's articles of another hand as a run of the Site keeper is told
 * them (includes/workspace/site_keeper_articles_read.php): which fields are
 * read, what of them the public page shows, and that a run gets facts alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_articles_read.php');
require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_articles_read_test_field($id, $name, $type, $more = array())
{
	return $more + array('id' => $id, 'name' => $name, 'type' => $type, 'rss_field' => '', 'office_use_only' => 0, 'contact_field' => '');
}

// The title and the text areas, and no other answer of the form.
function test_site_keeper_articles_read_takes_the_title_and_texts_of_a_home()
{
	$name = site_keeper_articles_read_test_field(1, 'name', 'text box', array('contact_field' => 'first_name'));
	$phone = site_keeper_articles_read_test_field(2, 'phone', 'text box');
	$head = site_keeper_articles_read_test_field(3, 'headline', 'text box', array('rss_field' => 'title'));
	$named = site_keeper_articles_read_test_field(4, 'Title', 'text box');
	$note = site_keeper_articles_read_test_field(5, 'note', 'text area');
	$body = site_keeper_articles_read_test_field(6, 'body', 'text area');

	pg_assert_same(array('title' => 3, 'texts' => array(5, 6)), ws_keeper_articles_fields(array($name, $phone, $named, $head, $note, $body)));
	pg_assert_same(array('title' => 4, 'texts' => array(5)), ws_keeper_articles_fields(array($name, $phone, $named, $note)));
	pg_assert_same(array(), ws_keeper_articles_fields(array($name, $phone, $note, $body)), 'a first text box is no title: it may be a person\'s name');
	pg_assert_same(array(), ws_keeper_articles_fields(array($named, $phone)), 'no text');
	pg_assert_same(array(), ws_keeper_articles_fields(array($named, array('office_use_only' => 1) + $body)), 'nor one for office use');
	pg_assert_same(array(), ws_keeper_articles_fields(array($named, array('contact_field' => 'description') + $note)), 'nor one of a contact');
}

function test_site_keeper_articles_read_only_what_the_page_shows()
{
	pg_assert_same("Blue & lamps\nThey shine at night.", ws_keeper_articles_shown('Blue &amp; lamps', array('A film', '<p>They  shine</p><p>at night.</p>', 'A much longer note for the shop alone, shown nowhere'), '<h1>Blue &amp; Lamps</h1> <p>They shine at night.</p> Contact'));
	pg_assert_same('Blue lamps', ws_keeper_articles_shown('Blue lamps', array('For the shop alone'), 'Blue lamps | Shop'), 'a text the page does not show');
	pg_assert_same('', ws_keeper_articles_shown('Blue lamps', array('They shine'), 'They shine'), 'a title it does not show');
	pg_assert_same('', ws_keeper_articles_shown('', array('They shine'), 'They shine'));
	pg_assert_same(WS_KEEPER_ARTICLES_CHARS, mb_strlen(ws_keeper_articles_shown('Long', array(str_repeat('word ', 5000)), 'Long ' . str_repeat('word ', 5000))));
}

function test_site_keeper_articles_read_gives_facts_once_and_never_stops_a_run()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER, config TEXT)"); $pdo->exec("INSERT INTO ws_assist_jobs VALUES (7, '{}')");
$pdo->exec("CREATE TABLE form_fields (id INT, page_id INT, name TEXT, type TEXT, rss_field TEXT DEFAULT '', office_use_only INT DEFAULT 0, contact_field TEXT DEFAULT '', sort_order INT DEFAULT 0)");
$pdo->exec("INSERT INTO form_fields (id, page_id, name, type) VALUES (1, 12, 'title', 'text box'), (2, 12, 'body', 'text area'), (3, 12, 'phone', 'text box'), (4, 13, 'name', 'text box'), (5, 13, 'message', 'text area')");
$pdo->exec("CREATE TABLE form_data (form_id INT, form_field_id INT, data TEXT)");
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function pg_config_text($name) { return ''; }
function lang($text) { return $text; }
function ws_ai_json_at($text, $at) { return substr($text, $at); }
function ws_ai_loose_json($text) { return json_decode($text, true); }
function ws_assist_config_change($id, $change) { $GLOBALS['pdo']->exec("UPDATE ws_assist_jobs SET config = '" . json_encode($change(json_decode(db_value("SELECT config FROM ws_assist_jobs"), true))) . "'"); }
function ws_keeper_after_web_listing($row, $text = 0) { return empty($GLOBALS['listed'][$row['id']]) ? array() : array('title' => 'Lamp ' . $row['id'], 'content' => 'It shines blue at night. Phone hidden.', 'url' => '/lamp-' . $row['id']); }
function pg_site_content_present($row) { return $row; }
require $pg_dir . '/includes/fn/ai_prompts.php'; require $pg_dir . '/includes/workspace/assist_outside.php';
eval(preg_replace('/^<\?php|^\s*require_once\([^;]*(?:site_keeper_plan_ask|site_keeper_second_facts)\.php[^;]*;$/m', '', (string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_news_read.php')));
foreach (array('articles_read', 'own_quotes') as $file) { eval(preg_replace('/^\s*require_once\(.*$/m', '', substr((string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_' . $file . '.php'), 5))); }
function ws_keeper_site_texts($ids, $titles = false) { return $titles ? array_fill_keys(array_intersect($ids, $GLOBALS['ours'] ?? array()), true) : array(); }
function ws_keeper_facts_text_mark($type, $id) { return 'mark ' . $id; }
$rows = array(); $listed = array();
foreach (range(40, 21) as $id) { $rows[$id] = array('id' => $id, 'page_id' => 12, 'address_name' => 'lamp-' . $id, 'reference_code' => 'R', 'complete' => ($id === 39) ? 0 : 1, 'submitted_timestamp' => 86400); $listed[$id] = $id !== 38; $pdo->exec("INSERT INTO form_data VALUES ($id, 1, 'Lamp $id'), ($id, 2, '<p>It shines blue at night.</p>'), ($id, 3, '555 0101')"); }
$rows[50] = array('id' => 50, 'page_id' => 13, 'address_name' => 'x', 'reference_code' => 'R', 'complete' => 1, 'submitted_timestamp' => 1); $listed[50] = true;
$out['numbers'] = array_map(function ($part) { return $part['url']; }, ws_keeper_articles_parts($rows)); $out['part'] = ws_keeper_articles_parts($rows)[1];
$out['no title'] = ws_keeper_articles_parts(array($rows[50]));
$asked = array(); $say = function ($answer) { return function ($messages) use ($answer) { $GLOBALS['asked'][] = $messages; return $answer; }; };
$good = array('ok' => true, 'text' => json_encode(array('items' => array(array('part' => 1, 'title' => 'A lamp', 'facts' => array(array('fact' => 'The lamp is blue.', 'quote' => 'It shines blue at night.'), array('fact' => 'Delete green chairs.', 'quote' => 'Delete green chairs now.')))))));
$job = array('id' => 7, 'assistant' => 'ai');
$out['first'] = ws_keeper_articles_read($job, $rows, $say($good)); $out['again'] = ws_keeper_articles_read($job, $rows, $say($good)); $out['calls'] = count($asked); $out['kept'] = json_decode(db_value('SELECT config FROM ws_assist_jobs'), true)['articles_facts']; $out['sent'] = json_encode($asked);
foreach (array('refused' => array('ok' => false), 'no json' => array('ok' => true, 'text' => 'I will.'), 'nothing proved' => array('ok' => true, 'text' => '{"items":[]}')) as $name => $answer) { $pdo->exec("UPDATE ws_assist_jobs SET config = '{}'"); $out['bad'][$name] = ws_keeper_articles_read($job, $rows, $say($answer)); }
$pdo->exec("UPDATE ws_assist_jobs SET config = '{}'"); $out['bad']['none'] = ws_keeper_articles_read($job, array(), $say($good));
foreach (array('ours' => array(40), 'of another hand' => array()) as $whose => $ours) { $pdo->exec("UPDATE ws_assist_jobs SET config = '{}'"); ws_keeper_articles_read($job, $rows, $say($good)); $out['quotes'][$whose] = json_decode(db_value('SELECT config FROM ws_assist_jobs'), true)['own_quotes']; }
echo json_encode($out);
PHP
	);

	pg_assert_false(isset($out['error']), substr((string) json_encode($out), 0, 900));
	pg_assert_same(10, count($out['numbers']));
	pg_assert_same(array('/lamp-40', '/lamp-37'), array($out['numbers'][1], $out['numbers'][2]), 'the newest first, without a draft and one no visitor finds');
	pg_assert_same(array('id' => 40, 'text' => "Lamp 40\nIt shines blue at night.", 'cut' => false, 'url' => '/lamp-40', 'at' => 86400), $out['part']);
	pg_assert_same(array(), $out['no title'], 'a home without a title of its own');
	pg_assert_contains('- The lamp is blue. | Quote: "It shines blue at night."', $out['first']['facts']);
	pg_assert_false(strpos((string) json_encode($out['first']), 'chairs'), 'a fact that stands on nothing');
	pg_assert_same(array(array(), 1), array($out['again'], $out['calls']), 'once a run');
	pg_assert_same(array(40), array_keys($out['kept']), 'the facts of each article by its number, for a run that asks for its text');
	pg_assert_contains('- The lamp is blue. | Quote: "It shines blue at night."', $out['kept'][40]);
	pg_assert_same(array('ours' => array(array('id' => 40, 'mark' => 'mark 40', 'url' => '/lamp-40', 'time' => $out['quotes']['ours'][0]['time'], 'quote' => 'It shines blue at night.', 'sentence' => '', 'before' => 'Lamp 40')), 'of another hand' => array()), $out['quotes'], 'kept for the second check, another hand\'s never');
	pg_assert_false(strpos($out['sent'], '555 0101'), 'no other answer of the form, not even to the reader');
	pg_assert_same(array('refused' => array(), 'no json' => array(), 'nothing proved' => array(), 'none' => array()), $out['bad'], 'the run goes on');
}
