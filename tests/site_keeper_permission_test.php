<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's permission (includes/workspace/
 * site_keeper_permission.php): a plan becomes allowed only by the mark of the
 * proposal a person was shown, what stood stays whoever allows the rest,
 * taking away only takes, the history, and the write that refuses a row
 * changed since it was read. The table is in SQLite.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

function site_keeper_permission_test_duty($changes = array())
{
	return $changes + array('key' => 'a', 'name' => 'Blog', 'text' => 'Write', 'can' => true, 'areas' => array('page_info' => 'apply', 'comments' => 'propose', 'files' => 'read'),
		'scope' => array('page_info' => array('folder' => 3)), 'tier3' => array('page.update.address'), 'reads' => array('order', 'contact'), 'web' => array('https://one.example/', 'https://two.example/'),
		'mcp' => array(array('id' => 2, 'name' => 'Weather', 'tools' => array('today' => 'aaa', 'week' => 'bbb'))),
		'wakes' => array(array('type' => 'at', 'repeat' => 'daily', 'time' => '09:00'), array('type' => 'event', 'event' => 'order.created')));
}

function site_keeper_permission_test_plan($duties, $more = array())
{
	return ws_keeper_plan($more + array('v' => 1, 'assistant' => 'ai', 'report_to' => array('one@example.com', 'two@example.com'), 'report_channel' => 5, 'duties' => $duties));
}

// A keeper as its row is read, with a permission as it was stored.
function site_keeper_permission_test_keeper($permission = null, $changes = array())
{
	return $changes + array('id' => 1, 'living' => true, 'state' => 'set_up', 'assistant' => 'ai', 'share' => 30, 'report' => array(),
		'permission' => $permission ? json_decode(json_encode(array('v' => 1) + $permission), true) : array());
}

// A person who holds everything; an empty array is one who holds nothing.
function site_keeper_permission_test_holder()
{
	return array('areas' => array_fill_keys(array_keys(ws_assist_area_rows()), 'apply'), 'tier3' => array('page.update.address', 'product.update.price'), 'reads' => array('order', 'contact', 'booking'),
		'events' => array('order.created'), 'scope' => array('forms' => null, 'folder' => null, 'languages' => null), 'publish' => true, 'web' => true, 'search' => true, 'mcp' => array(2, 3));
}

// A keeper whose permission holds these duties.
function site_keeper_permission_test_allowed($duties)
{
	$keeper = site_keeper_permission_test_keeper();
	$proposed = ws_keeper_permission_propose($keeper, site_keeper_permission_test_plan($duties), 1, 1000);
	$permission = ws_keeper_permission_allow(site_keeper_permission_test_keeper($proposed), $proposed['proposed']['mark'], array(), site_keeper_permission_test_holder(), 1, 1001);

	return site_keeper_permission_test_keeper($permission);
}

function test_site_keeper_permission_reads_only_its_own_text()
{
	$nothing = array('rev' => 0, 'allowed' => null, 'proposed' => null, 'given' => array(), 'trial_until' => 0, 'alone' => false, 'history' => array());

	foreach (array(null, array(), array('permission' => 'x'), array('permission' => array('allowed' => site_keeper_permission_test_plan(array())))) as $keeper) {
		pg_assert_same($nothing, ws_keeper_permission($keeper), 'nothing is allowed');
	}

	pg_assert_same(null, ws_keeper_permission(array('permission' => array('v' => 2, 'allowed' => site_keeper_permission_test_plan(array()))))['allowed'], 'nor by a later shape');
	pg_assert_same(null, ws_keeper_permission(array('permission' => array('v' => 1, 'allowed' => array('v' => 9, 'duties' => array()))))['allowed'], 'nor a plan of another version');
}

function test_site_keeper_permission_is_what_was_shown()
{
	$keeper = site_keeper_permission_test_keeper();
	$plan = site_keeper_permission_test_plan(array(site_keeper_permission_test_duty()));
	$proposed = ws_keeper_permission_propose($keeper, $plan, 7, 1000);
	$mark = $proposed['proposed']['mark'];
	$holder = site_keeper_permission_test_holder();
	$allow = function ($changes, $mark, $now = 1100, $permission = null) use ($proposed, $holder) {
		return ws_keeper_permission_allow(site_keeper_permission_test_keeper($permission ?: $proposed, $changes), $mark, array(), $holder, 1, $now);
	};

	pg_assert_same(null, $proposed['allowed'], 'a proposal allows nothing');
	$told = $allow(array(), $mark);
	pg_assert_same($plan, $told['allowed'], 'the proposal as it was shown');
	pg_assert_same(null, $told['proposed'], 'and it waits no more');
	pg_assert_same(array(1100, 1, 'allowed'), array($told['history'][0]['at'], $told['history'][0]['by'], $told['history'][0]['code']), 'who and when');

	foreach (array('', 'x', strtoupper($mark), substr($mark, 0, -1), null, array($mark), 0) as $wrong) {
		pg_assert_same(null, $allow(array(), $wrong), 'no other mark: ' . json_encode($wrong));
	}

	pg_assert_true($allow(array(), $mark, 1000 + 86399) !== null, 'within a day');
	pg_assert_same(null, $allow(array(), $mark, 1000 + 86400), 'not after it');
	pg_assert_same(null, $allow(array(), $mark, 999), 'nor before it was made');
	pg_assert_same(null, $allow(array('share' => 40), $mark), 'nor once the share changed');
	pg_assert_same(null, $allow(array('assistant' => 'model:4'), $mark), 'or the assistant');
	pg_assert_same(null, $allow(array('id' => 2), $mark), 'or the keeper');
	pg_assert_same(null, ws_keeper_permission_allow(site_keeper_permission_test_keeper($proposed), $mark, array(), $holder, 0, 1100), 'nobody allows nothing');

	$moved = $proposed;
	$moved['allowed'] = site_keeper_permission_test_plan(array(site_keeper_permission_test_duty(array('key' => 'b'))));
	pg_assert_same(null, $allow(array(), $mark, 1100, $moved), 'or what is allowed');

	// A text changed on the way to the row has not its mark.
	$forged = $proposed;
	$forged['proposed']['plan']['duties'][0]['reads'][] = 'booking';
	pg_assert_same(null, ws_keeper_permission(site_keeper_permission_test_keeper($forged))['proposed'], 'a changed plan is no proposal');
	pg_assert_same(null, $allow(array(), $mark, 1100, $forged), 'and is not allowed');

	$again = ws_keeper_permission_propose(site_keeper_permission_test_keeper($proposed), site_keeper_permission_test_plan(array(site_keeper_permission_test_duty(array('text' => 'Write more')))), 7, 1001);
	pg_assert_same(null, $allow(array(), $mark, 1100, $again), 'a changed text takes the first proposal\'s place');
}

function test_site_keeper_permission_a_person_turns_off_and_holds()
{
	$proposed = ws_keeper_permission_propose(site_keeper_permission_test_keeper(), site_keeper_permission_test_plan(array(site_keeper_permission_test_duty())), 1, 1000);
	$keeper = site_keeper_permission_test_keeper($proposed);
	$mark = $proposed['proposed']['mark'];
	$allow = function ($off, $holder) use ($keeper, $mark) {
		return ws_keeper_permission_allow($keeper, $mark, $off, $holder, 1, 1001)['allowed'];
	};

	$duty = $allow(array('duties' => array('a' => array('areas' => array('page_info' => 'read', 'files' => 'apply', 'products' => 'apply'), 'reads' => array('contact'), 'publish' => true))), site_keeper_permission_test_holder())['duties'][0];
	pg_assert_same(array('page_info' => 'read', 'comments' => 'propose', 'files' => 'read'), $duty['areas'], 'a switch lowers and never raises or adds');
	pg_assert_same(array(), $duty['tier3'], 'the address goes with its area');
	pg_assert_same(array('order'), $duty['reads'], 'a kind turned off');

	pg_assert_same(array(), $allow(array('duties' => array('a' => true)), site_keeper_permission_test_holder())['duties'], 'a duty turned off');

	$duty = $allow(array(), array())['duties'][0];
	pg_assert_same(array(array(), array(), array(), array(), false), array($duty['areas'], $duty['tier3'], $duty['reads'], $duty['mcp'], $duty['can']), 'who holds nothing gives nothing');
}

function test_site_keeper_permission_what_stood_stays()
{
	$keeper = site_keeper_permission_test_allowed(array(site_keeper_permission_test_duty(), site_keeper_permission_test_duty(array('key' => 'b', 'name' => 'Other'))));
	$allowed = ws_keeper_permission($keeper)['allowed'];
	$more = site_keeper_permission_test_duty(array('areas' => array('page_info' => 'apply', 'comments' => 'apply', 'files' => 'propose', 'products' => 'apply'),
		'tier3' => array('page.update.address', 'product.update.price'), 'reads' => array('order', 'booking'), 'web' => array('https://one.example/', 'https://new.example/'),
		'mcp' => array(array('id' => 2, 'name' => 'Weather', 'tools' => array('today' => 'aaa', 'week' => 'changed', 'new' => 'ccc')), array('id' => 3, 'name' => 'Else', 'tools' => array('x' => 'y'))),
		'wakes' => array(array('type' => 'event', 'event' => 'order.created'), array('type' => 'event', 'event' => 'page.created'))));
	$proposed = ws_keeper_permission_propose($keeper, site_keeper_permission_test_plan(array($more)), 2, 2000);
	pg_assert_same(array('a', 'b'), array_column($proposed['proposed']['plan']['duties'], 'key'), 'the other duties stay beside the one asked about');

	// The second person holds nothing: nothing new comes, nothing that stood goes.
	$told = ws_keeper_permission_allow(site_keeper_permission_test_keeper($proposed), $proposed['proposed']['mark'], array(), array('scope' => array('folder' => null)), 2, 2001);
	$duty = $told['allowed']['duties'][0];
	pg_assert_same(array('page_info' => 'apply', 'comments' => 'propose', 'files' => 'read'), $duty['areas'], 'the levels that stood');
	pg_assert_same(array('page.update.address'), $duty['tier3'], 'the tier 3 name that stood');
	pg_assert_same(array('order'), $duty['reads'], 'the kind that stood');
	pg_assert_same(array('https://one.example/'), $duty['web'], 'the address that stood');
	pg_assert_same(array(array('id' => 2, 'name' => 'Weather', 'tools' => array('today' => 'aaa'))), $duty['mcp'], 'the tool that stood, unchanged');
	pg_assert_same(array('order.created'), array_column($duty['wakes'], 'event'), 'the event that stood');
	pg_assert_same($allowed['duties'][1], $told['allowed']['duties'][1], 'the other duty as it was');
	pg_assert_same(array(), ws_keeper_plan_difference($allowed, $told['allowed']), 'nothing new');
	pg_assert_true(in_array(array('code' => 'right', 'about' => 'products'), $duty['notes'], true), 'and what could not be given is said');
	pg_assert_same(array(1), array_values(array_unique($told['given'])), 'every part is still the first person\'s');

	$whole = ws_keeper_permission_allow(site_keeper_permission_test_keeper($proposed), $proposed['proposed']['mark'], array(), site_keeper_permission_test_holder(), 1, 2001)['allowed']['duties'][0];
	pg_assert_same('apply', $whole['areas']['products'], 'who holds it gives it');
	pg_assert_same(2, count($whole['mcp']), 'the new server too');
}

// Changed words steer every right of the duty, so they are taken only from a
// person who could allow all of it.
function test_site_keeper_permission_changed_words_need_the_whole_duty()
{
	$keeper = site_keeper_permission_test_allowed(array(site_keeper_permission_test_duty()));
	$allowed = ws_keeper_permission($keeper)['allowed'];
	$proposed = ws_keeper_permission_propose($keeper, site_keeper_permission_test_plan(array(site_keeper_permission_test_duty(array('text' => 'Write what I say', 'reads' => array('order', 'booking'))))), 2, 2000);
	$allow = function ($holder, $off = array()) use ($proposed) {
		return ws_keeper_permission_allow(site_keeper_permission_test_keeper($proposed), $proposed['proposed']['mark'], $off, $holder, 2, 2001);
	};
	$all = site_keeper_permission_test_holder();

	foreach (array(
		'order' => array('reads' => array('booking')) + $all,
		'page_info' => array('areas' => array('page_info' => 'propose') + $all['areas']) + $all,
		'page.update.address' => array('tier3' => array()) + $all,
		'web' => array('web' => false) + $all,
		'Weather' => array('mcp' => array()) + $all,
		'order.created' => array('events' => array()) + $all,
	) as $lacks => $holder) {
		$told = $allow($holder);
		$duty = $told['allowed']['duties'][0];
		pg_assert_same('Write', $duty['text'], 'the words stay without ' . $lacks);
		pg_assert_same(array(), ws_keeper_plan_difference($allowed, $told['allowed']), 'and so does the rest');
		pg_assert_same(array(array('code' => 'right_words', 'about' => ''), array('code' => 'right', 'about' => $lacks)), array_slice($duty['notes'], 0, 2), 'its card says why');
		pg_assert_same(array(1), array_values(array_unique($told['given'])), 'nothing is the second person\'s');
	}

	$told = $allow($all);
	pg_assert_same(array('Write what I say', array('order', 'booking')), array($told['allowed']['duties'][0]['text'], $told['allowed']['duties'][0]['reads']), 'who holds it all changes them');
	$parts = array_filter(array_keys($told['given']), function ($part) {
		return strpos($part, 'a|') === 0;
	});
	pg_assert_true(count($parts) > 8, 'the duty has its parts');
	pg_assert_same(array(2), array_values(array_unique(array_intersect_key($told['given'], array_flip($parts)))), 'and the whole duty is theirs');
	pg_assert_same(1, $told['given']['|address|one@example.com'], 'an address that stood is not');

	$told = $allow(array('reads' => array('order')) + $all, array('duties' => array('a' => array('reads' => array('booking')))));
	pg_assert_same('Write what I say', $told['allowed']['duties'][0]['text'], 'what they turned off is not asked of them');

	// What is put back is narrowed again to what the person may allow; a wake is
	// named by its place in the plan that was shown.
	$told = $allow(array('web' => false) + $all, array('duties' => array('a' => array('areas' => array('page_info' => 'propose'), 'reads' => array('contact', 'booking'), 'wakes' => array(0)))));
	$duty = $told['allowed']['duties'][0];
	pg_assert_same(array('Write', array('page.update.address'), 'propose', array('order'), 2), array($duty['text'], $allowed['duties'][0]['tier3'], $duty['areas']['page_info'], $duty['reads'], count($duty['wakes'])));
}

function test_site_keeper_permission_keeps_who_gave_what()
{
	$keeper = site_keeper_permission_test_allowed(array(site_keeper_permission_test_duty()));
	$given = ws_keeper_permission($keeper)['given'];
	pg_assert_same(array(1), array_values(array_unique($given)), 'the first allowing is one person\'s');

	foreach (array('|assistant|ai', '|channel|5', '|address|one@example.com', 'a|text|', 'a|level|page_info', 'a|tier3|page.update.address', 'a|reads|order', 'a|web|https://one.example/', 'a|mcp|Weather: today') as $part) {
		pg_assert_true(isset($given[$part]), 'a part of its own: ' . $part);
	}

	$proposed = ws_keeper_permission_propose($keeper, site_keeper_permission_test_plan(array(site_keeper_permission_test_duty(array('reads' => array('order', 'booking'), 'scope' => array(), 'areas' => array('page_info' => 'apply', 'comments' => 'apply', 'files' => 'read'))),
		site_keeper_permission_test_duty(array('key' => 'b')))), 2, 2000);
	$told = ws_keeper_permission_allow(site_keeper_permission_test_keeper($proposed), $proposed['proposed']['mark'], array(), site_keeper_permission_test_holder(), 2, 2001)['given'];

	foreach (array('a|reads|order' => 1, 'a|reads|booking' => 2, 'a|level|comments' => 2, 'a|level|page_info' => 2, 'a|level|files' => 1, 'a|text|' => 1, 'b|text|' => 2, 'b|reads|order' => 2, '|assistant|ai' => 1) as $part => $person) {
		pg_assert_same($person, $told[$part] ?? 0, $part);
	}

	pg_assert_false(isset($told['a|reads|contact']), 'what is gone has no giver');
	$less = ws_keeper_permission_narrow($keeper, array('duties' => array('a' => array('reads' => array('order')))), 3, 3000)['given'];
	pg_assert_same(array(1), array_values(array_unique($less)), 'taking away gives nobody a part');
	pg_assert_same($given, ws_keeper_permission($keeper)['given'], 'read back as it was written');
}

function test_site_keeper_permission_narrowing_only_takes()
{
	$keeper = site_keeper_permission_test_allowed(array(site_keeper_permission_test_duty()));
	$allowed = ws_keeper_permission($keeper)['allowed'];

	foreach (array(
		array('duties' => array('a' => array('areas' => array('page_info' => 'propose')))),
		array('duties' => array('a' => array('areas' => array('page_info' => 'nonsense', 'comments' => array())))),
		array('duties' => array('a' => array('tier3' => array('page.update.address'), 'reads' => array('order'), 'web' => array('https://two.example/'), 'mcp' => array(2), 'wakes' => array(1)))),
		array('duties' => array('a' => array('wakes' => array(0, 1)))),
		array('duties' => array('a' => true)),
		array('report_to' => array('two@example.com'), 'report_channel' => true),
	) as $off) {
		$told = ws_keeper_permission_narrow($keeper, $off, 3, 3000);
		pg_assert_true($told !== null, 'something went: ' . json_encode($off));
		pg_assert_same(array(), ws_keeper_plan_difference($allowed, $told['allowed']), 'and nothing came: ' . json_encode($off));
		$entry = end($told['history']);
		pg_assert_same(array('narrowed', 3, 3000), array($entry['code'], $entry['by'], $entry['at']), 'told in the history');
		pg_assert_same(array('went'), array_values(array_unique(array_column($entry['lines'], 'side'))), 'as what went');
	}

	foreach (array(null, 'x', array(), array('duties' => 'a'), array('duties' => array('b' => true)), array('duties' => array('a' => array('areas' => array('page_info' => 'apply', 'products' => 'apply'), 'reads' => array('booking'))))) as $off) {
		pg_assert_same(null, ws_keeper_permission_narrow($keeper, $off, 3, 3000), 'nothing to take: ' . json_encode($off));
	}

	pg_assert_same(null, ws_keeper_permission_narrow(site_keeper_permission_test_keeper(), array('duties' => array('a' => true)), 3, 3000), 'nothing allowed yet');

	$waits = ws_keeper_permission_propose($keeper, site_keeper_permission_test_plan(array(site_keeper_permission_test_duty(array('text' => 'More')))), 1, 2000);
	pg_assert_same(null, ws_keeper_permission_narrow(site_keeper_permission_test_keeper($waits), array('duties' => array('a' => array('reads' => array('order')))), 3, 3000)['proposed'], 'a proposal on the old ground goes');
}

function test_site_keeper_permission_history_keeps_the_newest()
{
	$permission = ws_keeper_permission(site_keeper_permission_test_allowed(array(site_keeper_permission_test_duty())));

	for ($i = 0; $i < 230; $i++) {
		$permission = ws_keeper_permission_told($permission, $permission['allowed'], 'allowed', 1, 5000 + $i);
	}

	pg_assert_same(WS_KEEPER_HISTORY_MAX, count($permission['history']), 'no more than it keeps');
	pg_assert_same(5229, end($permission['history'])['at'], 'the newest is there');
	pg_assert_same(5030, $permission['history'][0]['at'], 'the oldest went');
}

// Does a function write the column permission? Read from its statements'
// own columns, up to WHERE or VALUES; columns put together at run time may be
// any and count.
function site_keeper_permission_test_writes($code)
{
	preg_match_all('/(?:UPDATE|INSERT INTO|REPLACE INTO)\s+ws_site_keepers\b(.*?)(?:\bWHERE\b|\bVALUES\b|;)/s', $code, $statements);

	foreach ($statements[1] as $columns) {
		if (preg_match('/\bpermission\b/', $columns) || preg_match('/(?:\bSET|\()\s*["\']\s*\./', $columns)) {
			return true;
		}
	}

	return false;
}

function test_site_keeper_permission_a_write_of_the_column_is_seen()
{
	foreach (array(
		'the column'               => array('db_q("UPDATE ws_site_keepers SET permission = ? WHERE id = ?");', true),
		'among others'             => array("db_q(\"UPDATE ws_site_keepers SET report = ?,\n permission = ?\n WHERE id = ?\");", true),
		'columns built at run time' => array('db_q("UPDATE ws_site_keepers SET " . $names . " WHERE id = ?");', true),
		'a new row'                => array('db_q("INSERT INTO ws_site_keepers (living, permission) VALUES (1, ?)");', true),
		'a new row, built'         => array('db_q("INSERT INTO ws_site_keepers (" . $names . ") VALUES (?)");', true),
		'another column'           => array("// as the permission\ndb_q(\"UPDATE ws_site_keepers SET report = ? WHERE id = ?\"); \$permission = 1;", false),
		'asked and not written'    => array('db_q("UPDATE ws_site_keepers SET state = ? WHERE permission = ?");', false),
		'a new row without it'     => array('db_q("INSERT INTO ws_site_keepers (living, state) VALUES (1, ?)");', false),
	) as $what => $case) {
		pg_assert_same($case[1], site_keeper_permission_test_writes($case[0]), $what);
	}
}

// Every place that makes a plan the allowed one is the allowing of a mark or
// the narrowing of what is allowed, and one function writes the column.
function test_site_keeper_permission_has_one_way_to_be_allowed()
{
	$writes = array();
	$columns = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		if (substr((string) $file, -4) !== '.php') {
			continue;
		}

		$code = (string) file_get_contents((string) $file);

		if (strpos($code, 'ws_site_keepers') === false) {
			continue;
		}

		foreach (preg_split('/^(?=function )/m', $code) as $part) {
			$name = preg_match('/^function (\w+)/', $part, $match) ? $match[1] : '';

			if (preg_match("/\\\$\\w+\\['allowed'\\]\\s*=[^=]/", $part) && (strpos($name, 'ws_keeper_') === 0)) {
				$writes[] = $name;
			}

			if (site_keeper_permission_test_writes($part)) {
				$columns[] = $name;
			}
		}
	}

	sort($writes);
	pg_assert_same(array('ws_keeper_permission', 'ws_keeper_permission_allow', 'ws_keeper_permission_narrow'), $writes, 'the reader, the allowing and the narrowing');
	sort($columns);
	pg_assert_same(array('ws_keeper_permission_write', 'ws_keeper_removed_sweep'), $columns, 'one function writes the column, another empties it once the keeper is long removed');
	pg_assert_contains('ws_keeper_proposal($keeper, $mark, $now)', pg_test_function_source_or_file('ws_keeper_permission_allow'), 'the allowing asks for the mark');
}

function pg_test_function_source_or_file($name)
{
	$made = new ReflectionFunction($name);

	return implode('', array_slice(file($made->getFileName()), $made->getStartLine() - 1, $made->getEndLine() - $made->getStartLine() + 1));
}

/**
 * Runs $script with the real site_keeper.php and site_keeper_permission.php
 * over the table; a plan is what it is given and every plan function around
 * it stands in, as the rules are tried above.
 */
function site_keeper_permission_test_run($script, $alone = 'true')
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$source = function ($file) {
		return str_replace('mysqli_affected_rows(', 'mysqli_affected(', preg_replace(array('/^<\?php/', '/^\s*require_once\([^;]*\);$/m'), '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file)));
	};
	$ran = pg_test_php_run('define("WS_SITE_KEEPER_OPEN", true); define("WS_SITE_KEEPER_ALONE", ' . $alone . '); define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
class db { public static $con = null; public static $hit = 0; }
$offered = true; $log = array(); $before_update = null;
$admin = array('id' => 1, 'role' => 0, 'member' => true); $other = array('id' => 4, 'role' => 0, 'member' => true); $manager = array('id' => 2, 'role' => 2, 'member' => true);
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE ws_site_keepers (id INTEGER PRIMARY KEY AUTOINCREMENT, living INTEGER NULL DEFAULT 1, state TEXT NOT NULL DEFAULT 'set_up',
	assistant TEXT NOT NULL DEFAULT '', permission TEXT NULL, share INTEGER NOT NULL DEFAULT 30, report TEXT NULL, allowed_by INTEGER NOT NULL DEFAULT 0,
	allowed_at INTEGER NOT NULL DEFAULT 0, created_by INTEGER NOT NULL DEFAULT 0, created_at INTEGER NOT NULL DEFAULT 0, updated_by INTEGER NOT NULL DEFAULT 0,
	updated_at INTEGER NOT NULL DEFAULT 0, ended_at INTEGER NOT NULL DEFAULT 0)");
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has($table) { return true; }
function log_activity($line, $user = '') { $GLOBALS['log'][] = $line; }
function mysqli_affected($con) { return db::$hit; }
function db_item($sql) { $row = $GLOBALS['pdo']->query($sql)->fetch(PDO::FETCH_ASSOC); return $row ?: ''; }
function db_q($sql, $params = array()) {
	if (is_callable($GLOBALS['before_update']) && (strpos(ltrim($sql), 'UPDATE') === 0)) { $press = $GLOBALS['before_update']; $GLOBALS['before_update'] = null; $press(); }
	$done = $GLOBALS['pdo']->prepare($sql); $done->execute(array_values($params)); db::$hit = $done->rowCount(); return true;
}
function pg_site_keeper_number_taken() { return false; }
function db($sql) {}
function ws_site_keeper_wakes_drop($id, $keys, $by, $now) {}
function ws_site_keeper_wakes_resume($id, $now) {}
function ws_site_keeper_duties_sync($now) { return array(); }
function ws_ai_license_problem() { return $GLOBALS['offered'] ? '' : 'a reason'; }
function ws_assistant($key) { return array('name' => $key); }
$tested = true; $channel_lost = ''; $not_in = '';
function ws_model_test_passed($key) { return $GLOBALS['tested']; }
function ws_site_keeper_channel_refusal($viewer, $channel_id) { return ($channel_id > 0) ? $GLOBALS['channel_lost'] : 'no channel'; }
function ws_site_keeper_channel_assistant_refusal($assistant, $channel_id) { return $GLOBALS['not_in']; }
function ws_keeper_plan($plan) { return is_array($plan) && isset($plan['duties']) ? $plan + array('assistant' => 'ai', 'report_to' => array(), 'report_channel' => 0) : null; }
function ws_keeper_plan_difference($old, $new) { return array(); }
function ws_keeper_plan_duty($plan, $key) { return null; }
function ws_keeper_plan_cut($plan, $holder) { return $plan; }
function ws_keeper_holder($viewer, $lists) { return array(); }
function ws_keeper_duty($duty) { return $duty; }
function ws_keeper_readers_whose($to, $kept) { return array_fill_keys($to, 0); }
function ws_keeper_page_carried($allowed, $plan) { return $plan; }
function ws_keeper_plan_cut_new($allowed, $plan, $holder) { return $plan; }
function ws_keeper_services_stay($was, $duty) { return array(); }
function ws_keeper_plan_unticked($allowed, $plan) { return array('duties' => array()); }
function plan($key, $more = array()) { return $more + array('assistant' => 'ai', 'report_to' => array('o@example.com'), 'report_channel' => 5, 'duties' => array(array('key' => $key, 'can' => false, 'areas' => array(), 'tier3' => array(), 'alone' => array(), 'reads' => array(), 'web' => array(), 'publish' => false, 'report' => 'summary', 'after_web' => false, 'at_night' => false, 'outside_texts' => false, 'notes' => array(), 'web_search' => false, 'mcp' => array(), 'services' => array(), 'wakes' => array()))); }
function keys_allowed() { $plan = ws_keeper_permission(ws_site_keeper())['allowed']; return $plan ? array_column($plan['duties'], 'key') : null; }
PHP
	. "\n" . $source('site_keeper.php') . "\n" . $source('site_keeper_permission.php') . "\n" . $source('site_keeper_emergency.php')
	. "\n" . '$out = array(); ws_site_keeper_create($admin, "ai", 1000);' . "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) json_encode($ran['error'] ?? ''), 0, 900));
	}

	return $ran;
}

// Between the plan and the press a test may have ended and a guest come into
// the channel: nothing is allowed then, and the proposal waits.
function test_site_keeper_permission_asks_who_runs_and_where_it_reports_again()
{
	$out = site_keeper_permission_test_run('
		$first = ws_keeper_propose($admin, plan("a", array("assistant" => "model:4")), 2000);
		$tested = false; $out["untested"] = ws_keeper_allow($admin, $first["mark"], array(), array(), 2001);
		$tested = true; $channel_lost = "a guest"; $out["guest"] = ws_keeper_allow($admin, $first["mark"], array(), array(), 2002);
		$out["nothing"] = array(keys_allowed(), (int) ws_site_keeper()["allowed_at"]);
		$channel_lost = ""; $not_in = "not in it"; $out["not_in"] = ws_keeper_allow($admin, $first["mark"], array(), array(), 2002);
		$not_in = ""; $out["then"] = ws_keeper_allow($admin, $first["mark"], array(), array(), 2003)["ok"];
		$second = ws_keeper_propose($admin, plan("b", array("report_channel" => 0)), 2100);
		$out["none"] = ws_keeper_allow($admin, $second["mark"], array(), array(), 2101);
		$third = ws_keeper_propose($admin, plan("b", array("report_to" => array())), 2200);
		$out["no address"] = ws_keeper_allow($admin, $third["mark"], array(), array(), 2201, true, array("emergency:integrity"))["error"];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('ok' => false, 'error' => 'This assistant has not passed its test yet, so it cannot be the Site keeper.'), $out['untested']);
	pg_assert_same(array('ok' => false, 'error' => 'a guest'), $out['guest']);
	pg_assert_same(array('ok' => false, 'error' => 'not in it'), $out['not_in'], 'no duty would start');
	pg_assert_same(array(null, 0), $out['nothing']);
	pg_assert_same(true, $out['then']);
	pg_assert_same(array('ok' => false, 'error' => 'no channel'), $out['none']);
	pg_assert_same('An emergency step needs a report address and a report channel. Give both, then turn it on.', $out['no address'], 'said, not left out in silence');
}

function test_site_keeper_permission_is_written_once_and_whole()
{
	$out = site_keeper_permission_test_run('
		$pdo->exec("UPDATE ws_site_keepers SET report = \'{\"weekly\":true,\"channel_id\":9}\'");
		$first = ws_keeper_propose($admin, plan("a", array("assistant" => "model:4")), 2000);
		$straight = function () { $kept = ws_site_keeper()["permission"]; return array($kept["allowed"]["report_to"] ?? array(), ws_keeper_permission(ws_site_keeper())["allowed"]["report_to"] ?? array()); };
		$out["none"] = $straight();
		$out["proposed"] = array($first["ok"], keys_allowed(), (int) ws_site_keeper()["allowed_at"]);
		$out["wrong"] = ws_keeper_allow($admin, "no", array(), array(), 2001)["ok"];
		$out["allow"] = ws_keeper_allow($admin, $first["mark"], array(), array(), 2001);
		$keeper = ws_site_keeper();
		$out["row"] = array(keys_allowed(), $keeper["assistant"], $keeper["report"], $keeper["allowed_by"], $keeper["allowed_at"], $keeper["state"]);
		$out["straight"] = $straight();
		$out["twice"] = ws_keeper_allow($admin, $first["mark"], array(), array(), 2002)["ok"];
		$second = ws_keeper_propose($other, plan("b", array("assistant" => "model:4")), 2100);
		$out["both"] = array(ws_keeper_allow($other, $second["mark"], array(), array(), 2101)["ok"], keys_allowed(), ws_site_keeper()["allowed_by"]);
		$offered = false;
		$out["shut"] = array(ws_keeper_propose($admin, plan("c"), 2200)["ok"], ws_keeper_narrow($admin, array("duties" => array("a" => true)), 2200)["ok"], keys_allowed());
		$out["last"] = array(ws_keeper_narrow($admin, array("duties" => array("b" => true)), 2300)["ok"], keys_allowed(), ws_site_keeper()["state"], ws_keeper_narrow($admin, array("duties" => array("b" => true)), 2301)["ok"]);
		$out["history"] = array_column(ws_keeper_permission(ws_site_keeper())["history"], "code"); $out["log"] = count($log);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, null, 0), $out['proposed'], 'a proposal is kept and allows nothing');
	pg_assert_same(false, $out['wrong']);
	pg_assert_same(array('ok' => true, 'error' => '', 'stopped' => array()), $out['allow']);
	pg_assert_same(array(array('a'), 'model:4', array('to' => array('o@example.com'), 'channel_id' => 5, 'whose' => array('o@example.com' => 0), 'weekly' => true), 1, 2001, 'set_up'), $out['row'], 'plan, assistant, report and who in one write; the report\'s own keys stay');
	// The report reads the addresses from the decoded row itself.
	pg_assert_same(array(array(), array()), $out['none'], 'a mere proposal gives no address');
	pg_assert_same(array(array('o@example.com'), array('o@example.com')), $out['straight'], 'allowed, they stand in the row where the reader finds them');
	pg_assert_same(false, $out['twice'], 'a mark is used once');
	pg_assert_same(array(true, array('a', 'b'), 4), $out['both'], 'another administrator adds to it');
	pg_assert_same(array(false, true, array('b')), $out['shut'], 'where it is not offered a right is still taken away');
	pg_assert_same(array(true, array(), 'set_up', false), $out['last'], 'nothing allowed, and not ended');
	pg_assert_same(array('allowed', 'allowed', 'narrowed', 'narrowed'), $out['history']);
	pg_assert_same(5, $out['log'], 'the set-up and four changes');
}

function test_site_keeper_permission_two_people_at_once()
{
	$out = site_keeper_permission_test_run('
		foreach (array("propose", "narrow", "pause", "end", "report") as $what) {
			$pdo->exec("DELETE FROM ws_site_keepers"); ws_site_keeper_create($admin, "ai", 1000);
			$told = ws_keeper_propose($admin, plan("a"), 2000); ws_keeper_allow($admin, $told["mark"], array(), array(), 2001);
			$told = ws_keeper_propose($admin, plan("b"), 2002);
			$before_update = function () use ($what) {
				switch ($what) {
					case "propose": ws_keeper_propose($GLOBALS["other"], plan("c"), 2003); break;
					case "narrow": ws_keeper_narrow($GLOBALS["other"], array("duties" => array("a" => true)), 2003); break;
					case "pause": ws_site_keeper_move($GLOBALS["other"], "paused", 2003); break;
					case "report": $GLOBALS["pdo"]->exec("UPDATE ws_site_keepers SET report = \'{\"every\":\"weekly\"}\'"); break;
					case "end": ws_site_keeper_move($GLOBALS["other"], "ended", 2003); break;
				}
			};
			$out[$what] = array(ws_keeper_allow($admin, $told["mark"], array(), array(), 2004)["ok"], keys_allowed());
		}');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(false, array('a')), $out['propose'], 'another proposal came in between');
	pg_assert_same(array(false, array()), $out['narrow'], 'a right taken away does not come back');
	pg_assert_same(array(false, array('a')), $out['pause'], 'a pause');
	pg_assert_same(array(false, array('a')), $out['end'], 'its end');
	pg_assert_same(array(false, array('a')), $out['report'], 'a changed report is not written over');
}

function test_site_keeper_permission_trial_week()
{
	$out = site_keeper_permission_test_run('
		$until = function () { return ws_keeper_permission(ws_site_keeper())["trial_until"]; };
		$told = ws_keeper_propose($admin, plan("a"), 2000); $out[] = $until();
		ws_keeper_allow($admin, $told["mark"], array(), array(), 2001); $out[] = $until();
		$told = ws_keeper_propose($admin, plan("b"), 2002); ws_keeper_allow($admin, $told["mark"], array(), array(), 9000); $out[] = $until();
		ws_keeper_narrow($admin, array("duties" => array("b" => true)), 9001); $out[] = $until();
		$out[] = ws_keeper_trial_end($manager, 9002)["ok"]; $out[] = $until();
		$out[] = ws_keeper_trial_end($admin, 9003)["ok"]; $out[] = $until(); $out[] = keys_allowed();
		$out[] = ws_keeper_trial_end($admin, 9003)["ok"];
		$told = ws_keeper_propose($admin, plan("c"), 9004); ws_keeper_allow($admin, $told["mark"], array(), array(), 9005); $out[] = $until();
		$pdo->exec("DELETE FROM ws_site_keepers"); ws_site_keeper_create($admin, "ai", 1000);
		$told = ws_keeper_propose($admin, plan("a"), 2000); ws_keeper_allow($admin, $told["mark"], array(), array(), 2001, false); $out[] = $until();');

	if ($out === null) {
		return;
	}

	$week = 2001 + 7 * 86400;
	pg_assert_same(array(0, $week, $week, $week, false, $week, true, 0, array('a'), false, 0, 0), $out, 'the first permission starts it, a later one and a narrowing leave it, an administrator ends it, once');
}

// A yes covers what the screen said when it was given: one of the time when
// the keeper only proposed asks for one more, a later one for none.
function test_site_keeper_permission_an_older_yes_is_asked_once()
{
	$script = '
		$alone = function () { return ws_keeper_permission(ws_site_keeper())["alone"]; }; $mark = function () { return ws_keeper_alone_mark(ws_keeper_permission(ws_site_keeper())["allowed"]); };
		$told = ws_keeper_propose($admin, plan("a"), 2000); ws_keeper_allow($admin, $told["mark"], array(), array(), 2001, true, array(), true); $out[] = $alone();
		$out[] = ws_keeper_alone_allow($manager, $mark(), 2002)["ok"]; $out[] = ws_keeper_alone_allow($admin, "", 2002)["ok"];
		$shown = $mark(); $told = ws_keeper_propose($admin, plan("b"), 2003); $out[] = $told["ok"];
		$offered = false; $out[] = ws_keeper_alone_allow($admin, $shown, 2004)["ok"]; $offered = true;
		$out[] = ws_keeper_alone_allow($admin, $shown, 2005)["ok"]; $out[] = $alone(); $out[] = keys_allowed();
		ws_keeper_narrow($admin, array("duties" => array("a" => true)), 2006); $out[] = $alone(); $out[] = ws_keeper_alone_allow($admin, $shown, 2007)["ok"];
		$out[] = array_column(ws_keeper_permission(ws_site_keeper())["history"], "code");';
	$then = site_keeper_permission_test_run($script, 'false');
	$now = site_keeper_permission_test_run($script);
	$old = site_keeper_permission_test_run('$told = ws_keeper_propose($admin, plan("a"), 2000); ws_keeper_allow($admin, $told["mark"], array(), array(), 2001, true, array(), true);
		$permission = ws_keeper_permission(ws_site_keeper()); unset($permission["alone"]); $pdo->exec("UPDATE ws_site_keepers SET permission = " . $pdo->quote(json_encode(array("v" => 1) + $permission)));
		$out[] = ws_keeper_permission(ws_site_keeper())["alone"]; $shown = ws_keeper_alone_mark($permission["allowed"]);
		$out[] = ws_keeper_alone_allow($admin, $shown, 2005)["ok"]; $out[] = ws_keeper_permission(ws_site_keeper())["alone"]; $out[] = keys_allowed();');

	if (($then === null) || ($now === null) || ($old === null)) {
		return;
	}

	pg_assert_same(array(false, false, false, true, false, false, false, array('a'), false, false, array('allowed', 'narrowed')), $then, 'while it only proposes there is nothing to say yes to');
	pg_assert_same(array(true, false, false, true, false, true, true, array('a'), true, false, array('allowed', 'allowed', 'narrowed')), $now, 'an administrator, for the plan they were shown; a narrowing leaves it');
	pg_assert_same(array(false, true, true, array('a')), $old, 'one yes covers what stands, and adds nothing');
}

// A press that showed one duty, or a part of the plan, is no yes to the work
// by itself of the others: what was said about it stays as it stood.
function test_site_keeper_permission_a_part_of_the_plan_leaves_the_yes_as_it_was()
{
	$out = site_keeper_permission_test_run('
		$alone = function () { return ws_keeper_permission(ws_site_keeper())["alone"]; };
		$allow = function ($key, $now, $whole) use ($admin) { $told = ws_keeper_propose($admin, plan($key), $now); return $whole
			? ws_keeper_allow($admin, $told["mark"], array(), array(), $now + 1, false, array(), true)["ok"] : ws_keeper_allow($admin, $told["mark"], array(), array(), $now + 1, false)["ok"]; };
		$out[] = $allow("a", 2000, false); $out[] = $alone();
		$out[] = $allow("b", 2010, false); $out[] = $alone(); $out[] = keys_allowed();
		$out[] = $allow("c", 2020, true); $out[] = $alone();
		$out[] = $allow("d", 2030, false); $out[] = $alone(); $out[] = keys_allowed();');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, false, true, false, array('a', 'b'), true, true, true, true, array('a', 'b', 'c', 'd')), $out);

	$callers = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		preg_match_all('/(?<!function )\bws_keeper_allow\((?!\)).*;$/m', (string) file_get_contents($file), $found);

		foreach ($found[0] as $call) {
			if (preg_match('/, true\);$|\\$request\[\'alone\'\]/', $call)) {
				$callers[] = basename($file);
			}
		}
	}

	pg_assert_same(array('site_keeper_allow.php'), $callers, 'the step "Permission" alone shows the whole plan');
}

function test_site_keeper_permission_is_an_administrators()
{
	$out = site_keeper_permission_test_run('
		$told = ws_keeper_propose($admin, plan("a"), 2000);
		foreach (array($manager, null, array("role" => 3) + $admin, array("member" => false) + $admin, array("id" => 0) + $admin) as $viewer) {
			$out["refused"][] = array(ws_keeper_propose($viewer, plan("x"), 2001)["ok"], ws_keeper_allow($viewer, $told["mark"], array(), array(), 2001)["ok"], ws_keeper_narrow($viewer, array("duties" => array("a" => true)), 2001)["ok"]);
		}
		$out["allowed"] = keys_allowed();
		ws_site_keeper_move($admin, "ended", 2002);
		$out["ended"] = array(ws_keeper_propose($admin, plan("a"), 2003)["ok"], ws_keeper_allow($admin, $told["mark"], array(), array(), 2003)["ok"]);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array(false, false, false)), array_values(array_unique($out['refused'], SORT_REGULAR)), 'nobody else');
	pg_assert_same(null, $out['allowed']);
	pg_assert_same(array(false, false), $out['ended'], 'nor of a keeper that ended');
}

// The column is read in one place, so a text of another version is refused
// everywhere; the row's own check asks only whether anything is stored.
function test_site_keeper_permission_has_one_reader()
{
	$found = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		if (strpos((string) file_get_contents($file), "\$keeper['permission']") !== false) {
			$found[] = basename($file);
		}
	}

	pg_assert_same(array('site_keeper_actor.php', 'site_keeper_permission.php'), $found, 'read it through ws_keeper_permission()');
}

/**
 * What ws_site_keeper_duties_sync(), as it stands in the source, does with
 * the flows of the duties a and gone under this keeper: the duties written
 * with the flow each had, the flows binned and the ones paused.
 */
function site_keeper_permission_test_sync($keeper = null)
{
	static $made = false, $now = array(), $did = array();

	if (is_string($keeper)) {
		$did[] = $keeper;

		return null;
	}

	if ($keeper === null) {
		return $now;
	}

	if (!$made) {
		$made = true;
		eval('namespace PgKeeperSyncTest; ' . pg_test_function_source('ws_site_keeper_duties_sync') . '
			function ws_flows_ready() { return true; }
			function ws_site_keeper_ready() { return true; }
			function ws_site_keeper() { return \site_keeper_permission_test_sync(); }
			function ws_site_keeper_viewer() { return array("id" => PG_SITE_KEEPER_ID, "report_channel" => 5); }
			function db_items($sql) { return array(array("id" => "7", "status" => "live", "node" => "d_a"), array("id" => "8", "status" => "live", "node" => "d_gone")); }
			function ws_flow_graph_of($row) { return array("nodes" => array(array("id" => $row["node"], "kind" => "assist"))); }
			function ws_flow_bin_write($flow, $by) { \site_keeper_permission_test_sync("binned " . $flow["id"]); }
			function ws_flow_pause_write($flow, $by) { \site_keeper_permission_test_sync("paused " . $flow["id"]); }
			function ws_site_keeper_duty_write($viewer, $duty, $flow, $now) { \site_keeper_permission_test_sync("wrote " . $duty["key"] . " over " . ($flow["id"] ?? "none")); return ""; }
			function ws_site_keeper_wakes_sync($viewer, $plan, $now) { \site_keeper_permission_test_sync("wakes of " . implode(" ", array_column($plan["duties"] ?? array(), "key"))); return array(); }');
	}

	$now = $keeper;
	$did = array();
	call_user_func('PgKeeperSyncTest\ws_site_keeper_duties_sync', 2000);

	return $did;
}

// The flows follow the permission in the shape it is stored in: an allowed
// duty keeps its flow, one that is not allowed loses it.
function test_site_keeper_permission_is_what_the_flows_follow()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_duties.php');
	$keeper = site_keeper_permission_test_allowed(array(site_keeper_permission_test_duty()));

	pg_assert_same(array('wrote a over 7', 'binned 8', 'wakes of a'), site_keeper_permission_test_sync($keeper));

	$proposed = site_keeper_permission_test_keeper(ws_keeper_permission_propose($keeper, site_keeper_permission_test_plan(array(site_keeper_permission_test_duty(), site_keeper_permission_test_duty(array('key' => 'b')))), 1, 1002));
	pg_assert_same(array('wrote a over 7', 'binned 8', 'wakes of a'), site_keeper_permission_test_sync($proposed), 'a mere proposal makes no flow');

	$later = array('permission' => array('v' => 2) + $keeper['permission']) + $keeper;
	pg_assert_same(array('binned 8', 'binned 7', 'wakes of '), site_keeper_permission_test_sync($later), 'a text of another version allows no duty');
}

// "May change the site after reading from outside": no plan brings it, a
// person turns it on, and it stands for the words they turned it on for.
function test_site_keeper_permission_a_persons_switch()
{
	$cut = array('code' => 'person', 'about' => 'outside_texts');
	$duty = site_keeper_permission_test_duty();
	$holder = site_keeper_permission_test_holder();
	$propose = function ($keeper, $more = array()) use ($duty) {
		return site_keeper_permission_test_keeper(ws_keeper_permission_propose($keeper, site_keeper_permission_test_plan(array($more + $duty)), 1, 1000));
	};
	$allow = function ($keeper, $on, $holder, $by = 1, $off = array()) {
		return ws_keeper_permission_allow($keeper, ws_keeper_permission($keeper)['proposed']['mark'], $off, $holder, $by, 1001, $on);
	};
	$asked = $propose(site_keeper_permission_test_keeper(), array('outside_texts' => true));
	$proposed = ws_keeper_permission($asked)['proposed']['plan']['duties'][0];
	pg_assert_same(array(false, true), array($proposed['outside_texts'], in_array($cut, $proposed['notes'], true)), 'a plan that carries it has it cut away, and says so');
	pg_assert_same(array('outside_texts', false), array(ws_keeper_person_switch($proposed)['key'], ws_keeper_person_switch($proposed)['on']), 'the step draws it off');
	pg_assert_false($allow($asked, array(), $holder)['allowed']['duties'][0]['outside_texts'], 'allowing the plan does not turn it on');
	pg_assert_false($allow($asked, array('b', array('a')), $holder)['allowed']['duties'][0]['outside_texts'], 'nor another key');

	$told = $allow($asked, array('a'), $holder);
	$on = $told['allowed']['duties'][0];
	pg_assert_same(array(true, false, true), array($on['outside_texts'], in_array($cut, $on['notes'], true), ws_keeper_duty_box($on)['outside_texts']), 'a person turns it on, and the box has it');
	pg_assert_same(1, $told['given']['a|outside_texts|'], 'it is known who');
	pg_assert_true(in_array('outside_texts', array_column($told['history'][0]['lines'], 'code'), true), 'and the history says it');
	pg_assert_false(ws_keeper_duty_box(array('can' => false) + $on)['outside_texts']);

	$keeper = site_keeper_permission_test_keeper($told);
	$same = ws_keeper_permission($propose($keeper))['proposed']['plan']['duties'][0];
	pg_assert_same(array(true, false), array($same['outside_texts'], in_array($cut, $same['notes'], true)), 'it stands for the same words');
	pg_assert_true($allow($propose($keeper), array(), array('scope' => array('folder' => null)), 2)['allowed']['duties'][0]['outside_texts'], 'whoever allows the rest');
	$words = ws_keeper_permission($propose($keeper, array('text' => 'Write more')))['proposed']['plan']['duties'][0];
	pg_assert_same(array(false, true), array($words['outside_texts'], in_array($cut, $words['notes'], true)), 'other words need the person again');

	$less = ws_keeper_permission_narrow($keeper, array('duties' => array('a' => array('outside_texts' => true))), 1, 1002);
	pg_assert_same(array(false, 'went'), array($less['allowed']['duties'][0]['outside_texts'], $less['history'][1]['lines'][0]['side']), 'it is taken away at once');

	// Off with the last area that changes anything at once.
	$idle = ws_keeper_permission_narrow($keeper, array('duties' => array('a' => array('areas' => array('page_info' => 'propose')))), 1, 1002)['allowed']['duties'][0];
	pg_assert_same(array(false, null), array($idle['outside_texts'], ws_keeper_person_switch($idle)));

	// Turned on by a person who does not hold what stands.
	$weak = $allow($propose(site_keeper_permission_test_keeper($allow($asked, array(), $holder))), array('a'), array('areas' => array('page_info' => 'propose')) + $holder, 2)['allowed']['duties'][0];
	pg_assert_same(array('apply', false, true), array($weak['areas']['page_info'], $weak['outside_texts'], in_array(array('code' => 'right', 'about' => 'outside_texts'), $weak['notes'], true)), 'nobody gives more than they hold');
}

// A plan is held against its mark as it is read again: a text that was cut
// at a space reads the same the second time.
function test_site_keeper_permission_a_cut_name_keeps_its_mark()
{
	$duty = array('key' => 'a1', 'text' => 'Look', 'name' => str_repeat('a', 79) . ' and more', 'does' => 'Looks', 'can' => true);
	$plan = ws_keeper_plan(array('v' => WS_KEEPER_PLAN_VERSION, 'assistant' => 'ai', 'duties' => array($duty)));

	pg_assert_same(str_repeat('a', 79), $plan['duties'][0]['name']);
	pg_assert_same($plan, ws_keeper_plan(json_decode(json_encode($plan), true)));

	$keeper = array('id' => 3, 'living' => true, 'assistant' => 'ai', 'share' => 30, 'permission' => array());
	$keeper['permission'] = json_decode(json_encode(array('v' => WS_KEEPER_PERMISSION_VERSION, 'rev' => 1) + ws_keeper_permission_propose($keeper, $plan, 1, 1000)), true);
	pg_assert_true(ws_keeper_proposal($keeper, $keeper['permission']['proposed']['mark'], 1001) !== null, 'it can still be allowed');
}
