<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's report (includes/workspace/site_keeper_report.php):
 * who gets a mail and in which language, what it may say, that a matter is
 * told once a day by the operations alerts' rule, and the quiet hours. The
 * mail and the database are stand-ins; the alerts' record is a file of the
 * test's own.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs $script with the real report and alert files. $keeper has two
 * addresses, ada@ of a team member and out@ of nobody; $mails is what went
 * out, $mail_works whether a mail is taken, $noon a moment of the day.
 *
 * @param string $script fills $out
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_report_test_run($script)
{
	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);' . "\n" . <<<'PHP'
foreach (array('URL_SCHEME' => 'https://', 'HOSTNAME_SETTING' => 'shop.example', 'PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap', 'EMAIL_ADDRESS' => 'site@shop.example',
	'ORGANIZATION_NAME' => 'Shop', 'TIMEZONE' => 'Europe/Berlin') as $name => $value) { define($name, $value); }
date_default_timezone_set('Europe/Berlin');
$noon = mktime(12, 0, 0, 3, 10, 2026); $mails = array(); $mail_works = true; $said = 'none'; $asked = array(); $config = array(); $rows = array();
$state_file = tempnam(sys_get_temp_dir(), 'pgkeep');
register_shutdown_function(function () use ($state_file) { @unlink($state_file); });
function lang($text) { return is_array($text) ? preg_replace_callback('/\{var:(\d)\}/', function ($m) use ($text) { return ((array) $text['vars'])[$m[1] - 1]; }, $text['string'] ?? '') : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function e($text) { return $text; }
function escape($text) { return $text; }
function in_words($language, $build) { $was = $GLOBALS['said']; $GLOBALS['said'] = $language; try { return $build(); } finally { $GLOBALS['said'] = $was; } }
function pg_staff_lang($build) { return in_words('panel', $build); }
function pg_site_lang($build) { return in_words('site', $build); }
function pg_guest_page_html_attrs() { return ' lang="' . $GLOBALS['said'] . '"'; }
function pg_format_number($number, $places = 2) { return number_format($number, $places, ',', '.'); }
function pg_email_one_spelling($address) { return $address; }
function pg_email_address_sql($column, $address) { return $address; }
function pg_user_enabled_sql() { return ''; }
function ws_is_team_member($id) { return (int) $id === 7; }
function db_values($sql) { return (strpos($sql, 'ada@') !== false) ? array('7') : ((strpos($sql, 'member@') !== false) ? array('8') : array()); }
function ws_team_members() { return array(array('id' => 7, 'role' => $GLOBALS['role'] ?? 0)); }
function pg_user_id_is_disabled($id) { return !empty($GLOBALS['closed']); }
function pg_hosted() { return false; }
function pg_base_move_sale_url() { return ''; }
function create_notification($row) { $GLOBALS['bell'][] = $row; return 1; }
function log_activity($line, $who = '') { $GLOBALS['log'][] = $line; }
function db_value($sql) { return 0; }
function db_items($sql) { $GLOBALS['asked'][] = $sql; return (strpos($sql, 'FROM page p') !== false) ? array(array('page_id' => 14, 'page_name' => 'about-us')) : $GLOBALS['rows']; }
function pg_public_folder_ids() { return array(5); }
function pg_config_text($name) { return $GLOBALS['config'][$name] ?? ''; }
function &pg_config_texts_kept() { static $kept = array(); return $kept; }
function pg_config_text_claim($name, $was, $value) { if (pg_config_text($name) !== $was) { return false; } $GLOBALS['config'][$name] = $value; return true; }
function pg_config_text_save($name, $value) { $GLOBALS['config'][$name] = $value; return true; }
function email($mail) { $GLOBALS['tries'][] = $mail; if (($GLOBALS['mail_works'] !== true) && !in_array($GLOBALS['mail_works'], $mail['to'], true) && (($mail['keep_refused'] ?? true) !== 'handed')) { $GLOBALS['refused_last'] = $mail; return false; } $GLOBALS['mails'][] = $mail; return true; }
function ws_scheduled_draft_line($value, $max) { return is_scalar($value) ? mb_substr(trim((string) $value), 0, $max) : ''; }
function ws_scheduled_draft_int($value) { return is_numeric($value) ? (int) $value : 0; }
function ws_scheduled_draft_addresses($list) { return array_values(array_unique(array_filter((array) $list, function ($a) { return is_string($a) && filter_var($a, FILTER_VALIDATE_EMAIL); }))); }
require $pg_dir . '/includes/fn/quiet_hours.php';
eval(str_replace("PG_FUNCTIONS_DIR . '/data/temp/ops_alerts_state.json'", '$GLOBALS["state_file"]', substr((string) file_get_contents($pg_dir . '/includes/fn/ops_alerts.php'), 5)));
foreach (array('site_keeper', 'site_keeper_plan') as $file) { require $pg_dir . '/includes/workspace/' . $file . '.php'; }
// A publication's record is a stand-in; the parts made of it are the real ones.
eval(str_replace('function ws_keeper_made_read(', 'function ws_keeper_made_read_real(', substr((string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_report_made.php'), 5)));
eval(str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report_made.php');", '', substr((string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_report.php'), 5)));
function ws_keeper_made_read($made, $keeper, $key) { return array_map(function ($one) { return array('state' => $one['state'], 'alone' => ($one['id'] !== 759), 'type' => $one['type'], 'id' => $one['id'], 'where' => 'Blog', 'url' => 'https://shop.example/blog/' . $one['id'], 'title' => 'Spring', 'unseen' => '', 'run' => 41, 'at' => 0, 'sources' => array('news.example.org')); }, $made); }
$both = array('ada@shop.example', 'out@else.example');
$keeper = array('id' => 3, 'living' => true, 'state' => 'set_up', 'allowed_at' => 1000, 'report' => array('to' => $both, 'whose' => array('ada@shop.example' => 7, 'out@else.example' => 0)), 'permission' => array('v' => 1, 'allowed' => array('v' => 1, 'report_to' => $both, 'duties' => array())));
$failed = function ($id) { return array('code' => 'payment_failed', 'type' => 'order', 'id' => $id); };
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 900));
	}

	return $ran;
}

// Each reader's own language, the team member's the panel's; an order by its
// number, the foot and one link to the panel.
function test_site_keeper_report_goes_to_each_reader()
{
	$out = site_keeper_report_test_run('
		$rows = array(array("id" => 41, "order_number" => "1041"));
		$out["done"] = ws_keeper_tell_now($keeper, array("saw" => array($failed(41)), "did" => array(array("code" => "nothing")), "waits" => array(array("code" => "look", "type" => "order", "id" => 41))), 0, $noon);
		$out["first"] = count($mails); ws_keeper_seen_look($keeper, $noon + 7200);
		$out["mails"] = $mails;');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('sent' => true, 'why' => ''), $out['done']);
	pg_assert_same(1, $out['first'], 'the first of the list alone, the next one where nobody has seen it');
	pg_assert_same(array(array('ada@shop.example'), array('out@else.example')), array_column($out['mails'], 'to'));
	pg_assert_contains('lang="panel"', $out['mails'][0]['body']);
	pg_assert_contains('lang="site"', $out['mails'][1]['body']);
	pg_assert_same('Shop: The payment of an order failed: Order 1041', $out['mails'][0]['subject']);
	pg_assert_same(array('html', 'system', true), array($out['mails'][0]['format'], $out['mails'][0]['type'], $out['mails'][0]['queue']));

	$body = preg_replace('~(/site_keeper\.php)\?keeper_seen=[0-9a-f]{24}"~', '$1"', $out['mails'][0]['body'], -1, $marks);
	pg_assert_same(1, $marks, 'the link carries the mark of this mail');

	foreach (array('What it saw', 'Changed nothing', 'What waits for you', 'Somebody has to look at it: Order 1041', 'A reply to this e-mail is not an order') as $words) {
		pg_assert_contains($words, $body);
	}

	pg_assert_same(1, substr_count($body, 'href='));
	pg_assert_contains('href="https://shop.example/pinegrap/site_keeper.php"', $body);
	pg_assert_false(strpos($body, '<form') !== false);
}

// The heading says what the mail is for, an alert or a publication, and is
// none of its parts' titles.
function test_site_keeper_report_is_headed_by_what_it_is_for()
{
	$out = site_keeper_report_test_run('
		foreach (array("alert" => $failed(41), "published" => array("code" => "article_live", "type" => "post", "id" => 9)) as $name => $line) {
			$mails = array();
			ws_keeper_tell_now($keeper, array("saw" => array($line), "did" => array(array("code" => "nothing")), "waits" => array(array("code" => "look", "type" => "order", "id" => 41))), 0, $noon);
			preg_match("~^<div[^>]*><p[^>]*>(.*?)</p>~s", $mails[0]["body"], $found);
			$out[$name] = array(trim(strip_tags($found[1] ?? "no heading")), substr_count($mails[0]["body"], "What waits for you"));
		}');

	if ($out !== null) {
		pg_assert_same(array('alert' => array('The Site keeper saw something unusual', 1), 'published' => array('The Site keeper published by itself', 1)), $out);
	}
}

// An ordinary publication: the subject says it, the mail leads to the article
// and to its run, and nothing unusual is claimed.
function test_site_keeper_report_of_a_publication()
{
	$out = site_keeper_report_test_run('
		$published = array(array("code" => "published", "type" => "form", "id" => 756));
		$out["done"] = ws_keeper_tell_now($keeper, array("tell" => true, "did" => $published), 0, $noon)["why"];
		$out["mail"] = $mails[0]; $mails = array();
		$out["again"] = ws_keeper_tell_now($keeper, array("did" => $published), 0, $noon + 60)["why"];
		$published[] = array("code" => "published", "type" => "form", "id" => 757);
		$out["second"] = ws_keeper_tell_now($keeper, array("did" => $published), 0, $noon + 60)["why"];
		$out["both"] = $mails[0]["body"]; $mails = array();
		$published[] = array("code" => "published", "type" => "form", "id" => 758);
		ws_keeper_tell_now($keeper, array("saw" => array($failed(41)), "did" => $published), 0, $noon + 60);
		$out["seen"] = $mails[0]; $mails = array();
		ws_keeper_tell_now($keeper, array("run" => 41, "saw" => array($failed(42)), "waits" => array(array("code" => "proposal", "type" => "form", "id" => 9))), 0, $noon + 60);
		$out["waits"] = $mails[0]["body"];');

	if ($out === null) {
		return;
	}

	pg_assert_same('', $out['done']);
	pg_assert_same('Shop: Published: “Spring”', $out['mail']['subject']);
	pg_assert_contains('href="https://shop.example/blog/756"', $out['mail']['body']);
	pg_assert_contains('site_keeper.php?run=41', $out['mail']['body']);

	foreach (array('Form submission 756', 'something unusual', 'What it saw', 'More is in the panel') as $words) {
		pg_assert_same(false, strpos($out['mail']['body'], $words), $words);
	}

	pg_assert_same(array('told', ''), array($out['again'], $out['second']), 'an article once, the second of the day too');
	pg_assert_same(array(0, 1), array(substr_count($out['both'], 'blog/756'), substr_count($out['both'], 'blog/757')));
	pg_assert_contains('The payment of an order failed', $out['seen']['subject'], 'the unusual goes first');
	pg_assert_contains('something unusual', $out['seen']['body']);
	pg_assert_contains('href="https://shop.example/blog/758"', $out['seen']['body']);
	pg_assert_contains('site_keeper.php?run=41', $out['waits'], 'what waits leads to its run');
}

// Pages it changed by itself, without a line the run gave: one part, by name
// where the address may be said.
function test_site_keeper_report_of_changed_pages()
{
	$out = site_keeper_report_test_run('
		$out["done"] = ws_keeper_tell_now($keeper, array("pages" => array(12, 14), "run" => 41), 0, $noon)["why"];
		$out["mail"] = $mails[0]; $mails = array();
		$out["next"] = ws_keeper_tell_now($keeper, array("pages" => array(12), "run" => 42), 0, $noon + 60)["why"];
		$out["one"] = $mails[0]["subject"]; $mails = array();
		$mail_works = false; $out["failed"] = ws_keeper_tell_now($keeper, array("pages" => array(12), "run" => 43), 0, $noon + 60)["why"];
		$out["kept"] = $refused_last["keep_refused"] ?? true;
		$out["none"] = ws_keeper_tell_now($keeper, array("pages" => array(0)), 0, $noon + 60)["why"];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('', '', 'failed', 'empty'), array($out['done'], $out['next'], $out['failed'], $out['none']), 'the next run of the day is told too');
	pg_assert_same(array('Shop: Pages changed: 2', 'Shop: Page 12 was changed'), array($out['mail']['subject'], $out['one']));
	pg_assert_contains('Page 12, about-us', $out['mail']['body']);
	pg_assert_contains('site_keeper.php?run=41', $out['mail']['body']);
	pg_assert_contains('changed the site by itself', $out['mail']['body']);
	pg_assert_same(false, strpos($out['mail']['body'], 'something unusual'));
}

// The look after a publication and the run's own mail tell an article once,
// whichever comes first; that it broke is told after either.
function test_site_keeper_report_tells_an_article_once_from_both_halves()
{
	$out = site_keeper_report_test_run('
		$tell = function ($matter) use ($keeper, $noon) { return ws_keeper_tell_now($keeper, $matter, 0, $noon)["why"]; };
		$seen = function ($state, $id) { return array("saw" => array(array("code" => "article_" . $state, "type" => "post", "id" => $id))); };
		$did = function ($id) { return array("tell" => true, "did" => array(array("code" => "published", "type" => "form", "id" => $id))); };
		$out["look_first"] = array($tell($seen("live", 1)), $tell($did(1)));
		$out["mail"] = $mails[0];
		$out["run_first"] = array($tell($did(2)), $tell($seen("live", 2)), $tell($seen("unseen", 2)));
		$out["broke"] = array($tell($seen("left", 2)), $tell($seen("left", 2)), $tell($seen("back", 3)), $tell($did(3)));
		$out["other"] = $tell($did(1) + array("waits" => array(array("code" => "proposal", "type" => "form", "id" => 9))));
		$mails = array(); $tell($seen("live", 759)); $out["approved"] = $mails[0]["body"];
		$mail_works = false; $out["refused"] = array($tell($seen("live", 4)), $tell($seen("live", 4))); $out["kept"] = $refused_last["keep_refused"];
		$out["later"] = ws_keeper_tell_now($keeper, $seen("live", 4), 0, $noon + 3700)["why"];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('', 'told'), $out['look_first'], 'the run\'s yes for the same article alone is no second mail');
	pg_assert_same(array('', 'told', 'told'), $out['run_first']);
	pg_assert_same(array('', 'told', '', 'told'), $out['broke']);
	pg_assert_same('', $out['other'], 'something waits besides');
	pg_assert_same('Shop: Published: “Spring”', $out['mail']['subject']);
	pg_assert_contains('The Site keeper published by itself', $out['mail']['body']);
	pg_assert_contains('Undo on its card', $out['mail']['body']);
	pg_assert_same(false, strpos($out['mail']['body'], 'something unusual'));
	pg_assert_same(false, strpos($out['approved'], 'The Site keeper published by itself'), 'a person approved it');
	pg_assert_same(true, $out['kept'], 'a refused one is kept with its Retry');
	pg_assert_same(array(array('failed', 'told'), 'told'), array($out['refused'], $out['later']), 'so it is not told again beside it');
}

// Nothing but the site's codes, kinds and numbers reaches a mail.
function test_site_keeper_report_holds_no_words_of_the_assistant()
{
	$out = site_keeper_report_test_run('
		$rows = array(array("id" => 41, "order_number" => "1041"), array("id" => 42, "order_number" => ""));
		ws_keeper_tell_now($keeper, array("duty" => "Jane Doe", "saw" => array(
			$failed(41) + array("title" => "Jane Doe", "text" => "jane@home.example", "about" => "Jane Doe"), $failed(42),
			array("code" => "Jane Doe"), array("code" => array("x")), "Jane Doe",
			array("code" => "page_error", "type" => "Jane Doe", "id" => 5),
			array("code" => "site_alert", "about" => "disk_low"), array("code" => "site_alert", "about" => "Jane Doe"),
		), "did" => "Jane Doe"), 0, $noon);
		$out["body"] = $mails[0]["subject"] . $mails[0]["body"];
		$mails = array();
		$out["empty"] = ws_keeper_tell_now($keeper, array("saw" => array(array("code" => "Jane Doe"))), 0, $noon);
		$out["none"] = count($mails);');

	if ($out === null) {
		return;
	}

	pg_assert_false(stripos($out['body'], 'jane') !== false);
	pg_assert_contains('The payment of an order failed (2): Order 1041, …', $out['body']);
	pg_assert_contains('A page answers with an error</p>', $out['body']);
	pg_assert_contains('The site raised an alert: Disk space is running out', $out['body']);
	pg_assert_contains('More is in the panel: 4', $out['body']);
	pg_assert_same(array('empty', 0), array($out['empty']['why'], $out['none']));
}

// Once a day a matter, another order beside it goes out alone, and a day
// later it is told again.
function test_site_keeper_report_tells_a_matter_once_a_day()
{
	$out = site_keeper_report_test_run('
		$rows = array(array("id" => 41, "order_number" => "1041"), array("id" => 42, "order_number" => "1042"));
		$tell = function ($ids, $at) use ($keeper, $failed) {
			$GLOBALS["mails"] = array();
			$done = ws_keeper_tell_now($keeper, array("saw" => array_map($failed, $ids), "waits" => array(array("code" => "look", "type" => "order", "id" => 41))), 0, $at);
			// The random mark in the link may hold the same digits.
			$body = isset($GLOBALS["mails"][0]) ? preg_replace("/keeper_seen=[0-9a-f]{24}/", "", $GLOBALS["mails"][0]["body"]) : "";
			return array($done["why"], array_map(function ($order) use ($body) { return substr_count($body, $order); }, array("1041", "1042")));
		};
		$out[] = $tell(array(41), $noon); $out[] = $tell(array(41), $noon + 86399); $out[] = $tell(array(41, 42), $noon + 86399); $out[] = $tell(array(41), $noon + 86400);
		$other = $keeper; $other["id"] = 4;
		$out[] = ws_keeper_tell_now($other, array("saw" => array($failed(41))), 0, $noon + 86400)["why"];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('', array(2, 0)), array('told', array(0, 0)), array('', array(0, 1)), array('', array(2, 0)), ''), $out);
}

// A mail nobody took is tried again after an hour, not at the next tick.
function test_site_keeper_report_tries_again_after_an_hour()
{
	$out = site_keeper_report_test_run('
		$matter = array("saw" => array(array("code" => "stock_low", "type" => "product", "id" => 9)));
		$mail_works = false;
		$out[] = ws_keeper_tell_now($keeper, $matter, 0, $noon)["why"];
		$mail_works = true;
		$out[] = ws_keeper_tell_now($keeper, $matter, 0, $noon + 60)["why"];
		$out[] = ws_keeper_tell_now($keeper, $matter, 0, $noon + 3599)["why"];
		$out[] = ws_keeper_tell_now($keeper, $matter, 0, $noon + 3600)["why"];
		$out[] = ws_keeper_tell_now($keeper, $matter, 0, $noon + 7200)["why"];');

	if ($out !== null) {
		pg_assert_same(array('failed', 'told', 'told', '', 'told'), $out);
	}
}

// Taken for one reader and refused for the other: the matter counts as told,
// and the refused mail is kept once.
function test_site_keeper_report_keeps_the_mail_one_reader_missed()
{
	$out = site_keeper_report_test_run('
		$matter = array("saw" => array(array("code" => "stock_low")));
		$mail_works = "out@else.example"; $list = function () use (&$mails) { $sent = array_map(function ($mail) { return array($mail["to"][0], $mail["keep_refused"]); }, $mails); $mails = array(); return $sent; };
		$out[] = ws_keeper_report_send($keeper, function () { return array("s", "b"); })["why"]; $out[] = $list();
		$out[] = ws_keeper_tell_now($keeper, $matter, 0, $noon)["why"]; $out[] = $list();
		$out[] = ws_keeper_tell_now($keeper, $matter, 0, $noon + 3600)["why"];');

	if ($out !== null) {
		pg_assert_same(array('', array(array('out@else.example', false), array('ada@shop.example', 'handed')), '', array(array('out@else.example', false)), 'told'), $out, 'a mail to all keeps the refused one; one told at once goes to the next address');
	}
}

// The operations alerts, whose rule is shared, send what they sent: one mail
// a day with the same words, and a refused one is not told again.
function test_site_keeper_report_leaves_the_alerts_mails_alone()
{
	$out = site_keeper_report_test_run('
		foreach (array("OPS_ALERTS" => 1, "OPS_ALERT_EMAIL" => 1, "OPS_ALERT_RECIPIENTS" => "ops@shop.example") as $name => $value) { define($name, $value); }
		$out["first"] = pg_ops_alert("disk_low", "2 GB left"); $out["again"] = pg_ops_alert("disk_low", "1 GB left");
		$out["subjects"] = array(pg_ops_alert("disk_low", "a", "one")["sent"], pg_ops_alert("disk_low", "b", "one")["sent"], pg_ops_alert("disk_low", "c", "two")["sent"]);
		$mail_works = false;
		$out["refused"] = array(pg_ops_alert("mail_failures", "3")["email"], pg_ops_alert("mail_failures", "3")["sent"]);
		$out["mail"] = $mails[0]; $out["rows"] = array(count($mails), count($bell), count($log));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('sent' => true, 'notification_id' => 1, 'email' => true), $out['first']);
	pg_assert_same(array('sent' => false, 'notification_id' => 0, 'email' => false), $out['again']);
	pg_assert_same(array(true, false, true), $out['subjects']);
	pg_assert_same(array(false, false), $out['refused']);
	pg_assert_same(array(3, 4, 4), $out['rows']);
	pg_assert_same('The same alert is sent at most once a day while the problem lasts. Alerts are set under Site Settings › Updates and maintenance › Operations alerts.',
		trim(preg_replace('/^.*Open it in the panel/s', '', html_entity_decode(strip_tags($out['mail']['body']), ENT_QUOTES, 'UTF-8'))));
	unset($out['mail']['body']);
	pg_assert_same(array('to' => array('ops@shop.example'), 'from_name' => 'Shop', 'from_email_address' => 'site@shop.example', 'subject' => 'Shop: Disk space is running out',
		'format' => 'html', 'type' => 'system', 'queue' => true), $out['mail']);
}

// Only an address of the row that was allowed as well, and none by itself.
function test_site_keeper_report_adds_no_address()
{
	$out = site_keeper_report_test_run('
		$matter = array("saw" => array(array("code" => "stock_low")));
		$out["outside"] = ws_keeper_tell_now($keeper, $matter, 0, $noon, "new@else.example");
		$out["one"] = ws_keeper_tell_now($keeper, $matter, 0, $noon + 3600, "out@else.example");
		$out["to"] = array_column($mails, "to");
		$none = $keeper; $none["id"] = 5; $none["permission"] = array();
		$out["not_allowed_yet"] = array(ws_keeper_report_to($none), ws_keeper_tell_now($none, $matter, 0, $noon)["why"], ws_keeper_report_problem($none) !== "");
		$none["permission"] = array("v" => 1, "allowed" => array("v" => 1, "report_to" => array("ada@shop.example"), "duties" => array()));
		$out["later"] = ws_keeper_report_to(array("permission" => array("v" => 2) + $none["permission"]) + $none); $none["report"]["to"][] = "late@else.example";
		$out["both"] = array(ws_keeper_report_to($none), ws_keeper_report_problem($none));
		$none["living"] = false;
		$out["ended"] = array(ws_keeper_tell_now($none, $matter, 0, $noon)["why"], ws_keeper_report_problem($none));
		$fresh = $keeper; $fresh["allowed_at"] = 0; $fresh["permission"] = array();
		$out["fresh"] = ws_keeper_report_problem($fresh);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('sent' => false, 'why' => 'not_allowed'), $out['outside']);
	pg_assert_same(array('sent' => true, 'why' => ''), $out['one']);
	pg_assert_same(array(array('out@else.example')), $out['to']);
	pg_assert_same(array(array(), 'no_address', true), $out['not_allowed_yet']);
	pg_assert_same(array(), $out['later'], 'a permission of another version sends to nobody');
	pg_assert_same(array(array('ada@shop.example'), ''), $out['both']);
	pg_assert_same(array('no_keeper', ''), $out['ended']);
	pg_assert_same('', $out['fresh']);
}

// The trial week is said while it runs.
function test_site_keeper_report_says_the_trial_week()
{
	$out = site_keeper_report_test_run('
		foreach (array($noon + 60, $noon, 0) as $at => $until) {
			$mails = array();
			ws_keeper_tell_now($keeper, array("saw" => array(array("code" => "stock_low", "type" => "product", "id" => $at + 1))), $until, $noon);
			$out[] = strpos($mails[0]["body"], "This is its trial week") !== false;
		}');

	if ($out !== null) {
		pg_assert_same(array(true, false, false), $out);
	}
}

// 22:00 to 08:00 while nobody set them; a customer's mail and a publication
// wait, a report never does; a time set by an administrator, and none.
function test_site_keeper_quiet_hours_hold_what_a_visitor_sees()
{
	$out = site_keeper_report_test_run('
		$at = function ($hour, $minute = 0) { return mktime($hour, $minute, 0, 3, 10, 2026); };
		$admin = array("id" => 1, "role" => 0, "member" => true); $manager = array("id" => 2, "role" => 2, "member" => true);
		$out["night"] = array(ws_keeper_held_until("customer_mail", $at(23)) - $at(23), ws_keeper_held_until("publish", $at(3)) - $at(3), ws_keeper_held_until("report", $at(3)));
		$out["edges"] = array(ws_keeper_held_until("publish", $at(21, 59)), ws_keeper_held_until("publish", $at(22)) > 0, ws_keeper_held_until("publish", $at(7, 59)) > 0, ws_keeper_held_until("publish", $at(8)));
		$out["sent"] = ws_keeper_tell_now($keeper, array("saw" => array(array("code" => "stock_low"))), 0, $at(3))["sent"];
		$out["refused"] = array(ws_keeper_quiet_save($manager, "", "")["ok"], ws_keeper_quiet_save($admin, "25:00", "08:00")["field"], array_diff_key($config, array("ws_site_keeper_seen" => 1)));
		$out["none"] = array(ws_keeper_quiet_save($admin, "", "")["ok"], ws_keeper_held_until("publish", $at(3)));
		$out["day"] = array(ws_keeper_quiet_save($admin, "12:00", "13:00")["ok"], ws_keeper_held_until("publish", $at(12, 30)) - $at(12, 30), ws_keeper_held_until("publish", $at(3)));');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(9 * 3600, 5 * 3600, 0), $out['night']);
	pg_assert_same(array(0, true, true, 0), $out['edges']);
	pg_assert_true($out['sent']);
	pg_assert_same(array(false, 'start', array()), $out['refused']);
	pg_assert_same(array(true, 0), $out['none']);
	pg_assert_same(array(true, 1800, 0), $out['day']);
}

// "Send a test mail": to the allowed addresses alone, once in five minutes,
// and nothing of it counts as a matter that was told.
function test_site_keeper_report_test_mail()
{
	$out = site_keeper_report_test_run('
		$ann = array("id" => 7, "role" => 0, "member" => true);
		$press = function ($keeper, $at, $viewer = null) use ($ann) { $done = ws_keeper_report_test($viewer ?: $ann, $keeper, $at); return array($done["ok"], $done["error"]); };
		$out["first"] = $press($keeper, $noon); $out["mails"] = $mails;
		$out["again"] = $press($keeper, $noon + 299); $out["after"] = count($mails); $out["later"] = $press($keeper, $noon + 300);
		$out["set back"] = $press($keeper, $noon - 9000);
		$out["alerts"] = (string) file_get_contents($state_file); $out["rows"] = array_keys($config);
		$one = $keeper; $one["permission"]["allowed"]["report_to"] = array(); $was = $config; $out["nobody"] = $press($one, $noon + 9000); $out["kept"] = $was === $config;
		$out["ended"] = $press(array("living" => false) + $keeper, $noon + 9000);
		$out["other"] = $press($keeper, $noon + 9000, array("id" => 8, "role" => 1, "member" => true));
		$mail_works = false; $out["refused"] = $press($keeper, $noon + 9000); $mail_works = true; $out["at once"] = $press($keeper, $noon + 9001);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, ''), $out['first']);
	pg_assert_same(array(array('ada@shop.example'), array('out@else.example')), array_column($out['mails'], 'to'));
	pg_assert_same('Shop: Test mail of the Site keeper', $out['mails'][0]['subject']);
	pg_assert_contains('This is a test.', $out['mails'][0]['body']);
	pg_assert_same(array(false, 'A test mail has just been sent. Wait five minutes before the next.'), $out['again']);
	pg_assert_same(2, $out['after']);
	pg_assert_same(array(array(true, ''), array(true, '')), array($out['later'], $out['set back']), 'a clock that was set back holds nothing up');
	pg_assert_same(array('', array('ws_site_keeper_test')), array($out['alerts'], $out['rows']));
	pg_assert_same(array(false, 'The Site keeper has no report address, so nobody gets its mails.'), $out['nobody']);
	pg_assert_same(array(true, false), array($out['kept'], $out['ended'][0]));
	pg_assert_same(array(false, 'Only an administrator sets up or changes the Site keeper.'), $out['other']);
	pg_assert_same(array(false, true), array($out['refused'][0], $out['at once'][0]), 'one that did not go is tried again at once');
}

// Over the nights the clock changes they end at 08:00 on the site's clock.
function test_site_keeper_quiet_hours_follow_the_clock_change()
{
	$zone = new DateTimeZone('Europe/Berlin');
	$hours = ws_keeper_quiet_hours('');

	foreach (array('2026-03-28' => 9, '2026-10-24' => 11, '2026-06-10' => 10) as $day => $long) {
		$start = (new DateTime($day . ' 22:00', $zone))->getTimestamp();
		pg_assert_same($start + $long * 3600, ws_keeper_quiet_until($hours, 'Europe/Berlin', $start), $day);
	}
}

// The settings as they stand after anything was written into them.
function test_site_keeper_report_settings_are_read_whole()
{
	pg_assert_same(array('to' => array(), 'every' => 'weekly', 'day' => 1, 'hour' => 8, 'channel_id' => 0), ws_keeper_report(null));
	pg_assert_same(array('to' => array('a@shop.example'), 'every' => 'daily', 'day' => 7, 'hour' => 0, 'channel_id' => 12),
		ws_keeper_report(array('to' => array('a@shop.example', 'nobody', array()), 'every' => 'daily', 'day' => '7', 'hour' => 0, 'channel_id' => '12', 'more' => 1)));
	pg_assert_same(array('weekly', 1, 8, 0), array_slice(array_values(ws_keeper_report(array('every' => 'hourly', 'day' => 8, 'hour' => 24, 'channel_id' => -1))), 1));
}

// A duty is called what the person who allowed it called it.
function test_site_keeper_report_names_the_allowed_duties()
{
	$plan = array('v' => WS_KEEPER_PLAN_VERSION, 'duties' => array(array('key' => 'a1', 'can' => true, 'name' => 'Watch the site', 'text' => 'x'), array('key' => 'a2', 'can' => true, 'text' => 'Follow the orders'), array('key' => 'a3', 'name' => 'Cannot')));

	pg_assert_same(array('a1' => 'Watch the site', 'a2' => 'Follow the orders'), ws_keeper_report_duties(array('permission' => array('v' => 1, 'allowed' => $plan))));
	pg_assert_same(array(), ws_keeper_report_duties(array('permission' => array())));
	pg_assert_same(array(), ws_keeper_report_duties(array('permission' => array('v' => 2, 'allowed' => $plan))), 'a permission of another version names none');
}

// A yes with no line the site knows goes out with the duty's name, once a day
// a duty; without the yes nothing does.
function test_site_keeper_report_a_yes_without_a_line_still_goes()
{
	$out = site_keeper_report_test_run('
		require $pg_dir . "/../tests/helpers/keeper_plan_run.php";
		$keeper["permission"]["allowed"]["duties"] = array(array("key" => "a", "name" => "Watch security", "text" => "x", "can" => true), array("key" => "b", "name" => "Orders", "text" => "x", "can" => true));
		$tell = function ($duty, $at, $yes = true) use ($keeper) { return ws_keeper_tell_now($keeper, array("tell" => $yes, "duty" => $duty, "saw" => array(array("code" => "Jane Doe"))), 0, $at)["why"]; };
		$out["why"] = array($tell("a", $noon, false), $tell("a", $noon), $tell("a", $noon + 60), $tell("b", $noon + 60), $tell("a", $noon + 86400));
		$out["mail"] = $mails[0]["subject"] . $mails[0]["body"]; $mails = array();
		$out["both"] = ws_keeper_tell_now($keeper, array("tell" => true, "duty" => "a", "saw" => array($failed(41))), 0, $noon + 86460)["why"];
		$out["failed"] = array();
		foreach (array("a:right", "a:right", "a:provider") as $about) { $mails = array(); $out["failed"][] = ws_keeper_tell_now($keeper, array("duty" => "a", "saw" => array(array("code" => "duty_failed", "about" => $about))), 0, $noon)["why"] . (isset($mails[0]) ? $mails[0]["body"] : ""); }');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('empty', '', 'told', '', ''), $out['why']);
	pg_assert_same('', $out['both'], 'a line the site knows is a matter of its own');
	pg_assert_contains('Shop: Watch security', $out['mail']);
	pg_assert_contains('More is in the panel</p>', $out['mail']);
	pg_assert_same(false, stripos($out['mail'], 'jane'));
	pg_assert_contains('The duty could not finish: A record or a permission the job needs is not open to it.', $out['failed'][0]);
	pg_assert_same('told', $out['failed'][1]);
	pg_assert_contains('service did not answer.', $out['failed'][2]);
}

// A mail the server refuses is told again by the caller, so no copy is kept;
// one about a publication nobody tells again, so its last try is kept. It is
// headed by what it is for, whoever is asked to have seen it.
function test_site_keeper_report_a_refused_publication_is_kept()
{
	$out = site_keeper_report_test_run('
		$mail_works = false; $codes = ws_keeper_report_codes()["saw"];
		foreach (array("order_late", "article_live") as $at => $code) {
			if (!isset($codes[$code])) { continue; }
			$tries = array(); ws_keeper_tell_now($keeper, array("saw" => array(array("code" => $code, "type" => ($code === "article_live") ? "post" : "order", "id" => 60 + $at))), 0, $noon);
			$last = end($tries); $out[$code] = array(count($tries), $last["keep_refused"], strpos($last["body"], "published by itself") !== false);
		}');

	if ($out === null) {
		return;
	}

	$tries = $out['order_late'][0];
	pg_assert_true($tries > 0);
	pg_assert_same(array($tries, false, false), $out['order_late']);

	if (isset(ws_keeper_report_codes()['saw']['article_live'])) {
		pg_assert_same(array($tries, true, true), $out['article_live']);
	}
}
