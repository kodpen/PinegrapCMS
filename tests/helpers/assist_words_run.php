<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the closing words of an assistant job over rows held in memory: the
 * real assist_words.php and the pure rules it stands on, with stand-ins for
 * the job's own reads and writes. Prints what each step leaves as JSON
 * after @@RESULT@@.
 *
 * Not a test file: tests/workspace_flow_assist_words_test.php runs it as a
 * process of its own, because it declares its own database helpers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('WS_ASSIST_ANSWER_MAX', 4000);

class db
{
	public static $pdo;
	public static $touched = 0;
}

require_once(__DIR__ . '/sqlite.php');
db::$pdo = pg_test_sqlite();
db::$pdo->exec("CREATE TABLE ws_assist_jobs (id INT, mode TEXT, summary TEXT DEFAULT '', config TEXT, log TEXT DEFAULT '', actor_id INT DEFAULT 7, trial INT DEFAULT 0)");
db::$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, assist_job_id INT, request_id INT, status TEXT, action TEXT, snapshot TEXT, applied_by_kind TEXT DEFAULT 'user', record_type TEXT DEFAULT 'product')");
db::$pdo->exec('CREATE TABLE ws_ai_requests (id INT, assist_job_id INT)');
db::$pdo->exec("CREATE TABLE design_proposals (id INTEGER PRIMARY KEY, request_id INT, page_id INT, status TEXT, decided_by INT DEFAULT 0, steps TEXT DEFAULT '[]')");

function db_items($sql)
{
	return db::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}

function db_q($sql, $values)
{
	return db::$pdo->prepare($sql)->execute($values);
}

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	$out = $text['string'];

	foreach (array('var' => $text['vars'], 'suffix' => $text['suffix'] ?? array()) as $name => $values) {
		foreach (array_values((array) $values) as $at => $value) {
			$out = str_replace('{' . $name . ':' . ($at + 1) . '}', (string) $value, $out);
		}
	}

	return $out;
}

function pg_schema_has()
{
	return true;
}

function ws_assist_job($id)
{
	return db_items('SELECT * FROM ws_assist_jobs WHERE id = ' . (int) $id)[0] ?? null;
}

function ws_assist_config_change($id, $change)
{
	return db_q('UPDATE ws_assist_jobs SET config = ? WHERE id = ?', array(json_encode($change(json_decode(ws_assist_job($id)['config'], true)), JSON_UNESCAPED_UNICODE), $id));
}

function ws_assist_card_touch()
{
	db::$touched++;
}

// The request says itself what it follows.
function ws_assist_followup_of($row)
{
	return $row['follows'];
}

function ws_ai_claims_done($text)
{
	return strpos($text, 'I changed') !== false;
}

foreach (array('ws_assist_counts', 'ws_assist_changes_weighed', 'ws_assist_bulk_wrote_nothing', 'ws_assist_log_lines', 'ws_assist_log_line', 'ws_assist_two_sentences', 'ws_assist_answer_words') as $function) {
	preg_match('/^function ' . $function . '\(.*?^}$/ms', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php'), $code);
	eval($code[0]);
}

// The reader of the assistant's tags, and one record its person may open.
function ws_token_types_pattern()
{
	return 'user|product';
}

function ws_ai_viewer($id)
{
	return array('id' => $id);
}

function ws_refs_resolve($viewer, $tokens)
{
	return array(
		'product:204' => array('type' => 'product', 'label' => 'Adult ticket', 'known' => $viewer['id'] === 7),
		'product:205' => array('type' => 'product', 'label' => 'Product', 'known' => false),
	);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_inner.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/kind_tags.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_words.php');

$out = array();
$look = function ($name) use (&$out) {
	$job = ws_assist_job(1);
	$out[$name] = array('text' => $job['summary'], 'card' => ws_assist_words_short($job), 'touched' => db::$touched);
	db::$touched = 0;
};
$job = function ($mode = 'single') {
	db::$pdo->exec('DELETE FROM ws_assist_jobs; DELETE FROM ws_ai_changes; DELETE FROM ws_ai_requests; DELETE FROM design_proposals');
	db_q("INSERT INTO ws_assist_jobs (id, mode, config) VALUES (1, ?, '{\"flow_name\":\"Prices\"}')", array($mode));
};
$change = function ($id, $request, $status) {
	db_q('INSERT INTO ws_ai_changes (id, assist_job_id, request_id, status) VALUES (?, 1, ?, ?)', array($id, $request, $status));
};
$status = function ($id, $status) {
	db_q('UPDATE ws_ai_changes SET status = ? WHERE id = ?', array($status, $id));
	ws_assist_words_renew(1);
};
$ask = function ($id, $follows) {
	return array('id' => $id, 'assist_job_id' => 1, 'follows' => $follows);
};

// A question, its answer that applies a change, a reply, and the undo.
$job();
ws_assist_words_kept($ask(1, ''), 'I proposed no change. Which price?');
$look('asked');
$change(1, 2, 'applied');
ws_assist_words_kept($ask(2, 'answer'), 'I propose the price; it waits for your approval.');
$look('answered');
ws_assist_words_renew(1);
$look('same');
ws_assist_words_kept($ask(3, 'reply'), 'You are welcome.');
$look('replied');
$status(1, 'undone');
$look('undone');
$out['config'] = json_decode(ws_assist_job(1)['config'], true);

// An application that was told of each change before it answered.
$job();
$change(1, 1, 'applied');
ws_assist_words_kept($ask(1, ''), 'I changed the price.', true);
$look('told');

// Told, but a person had to apply the second one.
$job();
$change(1, 1, 'applied');
$change(2, 1, 'pending');
ws_assist_words_kept($ask(1, ''), 'One waits for you.', true);
$status(2, 'applied');
$look('told_then_applied');

// A page design a person applies, then takes back.
$job();
db::$pdo->exec("INSERT INTO ws_ai_requests VALUES (4, 1); INSERT INTO design_proposals VALUES (1, 4, 9, 'pending', 0, '[]')");
ws_assist_words_kept($ask(4, ''), 'The design is ready as a proposal. A person must approve it. Three blocks.');
$look('design');
db::$pdo->exec("UPDATE design_proposals SET status = 'applied'");
ws_assist_words_renew(1);
$look('design_applied');
db::$pdo->exec("UPDATE design_proposals SET status = 'reverted'");
ws_assist_words_renew(1);
$look('design_undone');

// Two proposals of a product, one approved and one dismissed.
$job();
$change(1, 1, 'pending');
$change(2, 1, 'pending');
ws_assist_words_kept($ask(1, ''), 'I changed both.');
$look('two');
$status(1, 'applied');
$look('one_of_two');
$status(2, 'dismissed');
$look('one_dismissed');
$status(1, 'dismissed');
$look('none');

// A newer proposal takes the place of one that waited.
$job();
$change(1, 1, 'dismissed');
$change(2, 2, 'applied');
db_q('UPDATE ws_assist_jobs SET log = ?', array(ws_assist_log_line(array('t' => 1, 'kind' => 'decided', 'values' => array('change' => 1, 'status' => 'replaced')))));
ws_assist_words_kept($ask(2, 'answer'), 'I changed it.');
$look('replaced');

// A newer design of a page takes the place of the one that waited, but not
// of one a person dismissed.
$job();
db::$pdo->exec("INSERT INTO ws_ai_requests VALUES (4, 1), (5, 1);
	INSERT INTO design_proposals VALUES (1, 4, 9, 'dismissed', 0, '[]'), (2, 5, 9, 'applied', 0, '[]')");
ws_assist_words_kept($ask(5, 'answer'), 'I changed the page.');
$look('design_replaced');
db::$pdo->exec('UPDATE design_proposals SET decided_by = 74 WHERE id = 1');
ws_assist_words_renew(1);
$look('design_refused');

// A list: the last record's own changes.
$job('list');
$change(1, 1, 'dismissed');
$change(2, 2, 'applied');
ws_assist_words_kept($ask(2, ''), 'I changed the second.');
$look('list');

// A run of the Site keeper, its words written before what they propose was
// applied: by the run itself, by a person, and by both.
$waits = 'The article was not published, it waits for approval.';
$by_job = function ($id) use ($status) {
	db_q("UPDATE ws_ai_changes SET applied_by_kind = 'assist' WHERE id = ?", array($id));
	$status($id, 'applied');
};
$keeper = function () {
	db_q('UPDATE ws_assist_jobs SET actor_id = ? WHERE id = 1', array(PG_SITE_KEEPER_ID));
};
$begin = function ($by_keeper = true) use ($job, $keeper, $change, $ask, $waits) {
	$job();
	$change(1, 1, 'pending');
	$change(2, 1, 'pending');
	ws_assist_words_kept($ask(1, ''), $waits);

	if ($by_keeper) {
		$keeper();
	}
};
$begin();
$look('alone_waiting');
$by_job(1);
$look('alone_one_of_two');
$by_job(2);
$look('alone_applied');
$out['alone_kept'] = json_decode(ws_assist_job(1)['config'], true)['said']['text'];
$status(2, 'undone');
$look('alone_one_undone');
$status(1, 'undone');
$look('alone_undone');
$begin();
$by_job(1);
$status(2, 'dismissed');
$look('alone_one_dismissed');
$status(1, 'undone');
$look('alone_undone_and_dismissed');
$begin();
$by_job(1);
$status(1, 'undone');
$look('alone_undone_and_waiting');
$begin();
$status(1, 'applied');
$status(2, 'applied');
$look('person_applied');
$status(2, 'undone');
$look('person_one_undone');
$status(1, 'undone');
$look('person_undone');
$begin();
$by_job(1);
$status(2, 'applied');
$look('both_applied');
$status(1, 'undone');
$look('both_job_undone');
$status(1, 'applied');
$status(2, 'undone');
$look('both_person_undone');

// Any other flow's job that applied all by itself.
$begin(false);
$by_job(1);
$by_job(2);
$look('flow_applied');
$out['flow_job'] = ws_assist_job(1);
$status(2, 'undone');
$look('flow_one_undone');
$status(1, 'undone');
$look('flow_undone');

// One that was told of its changes.
$job();
$change(1, 1, 'pending');
ws_assist_words_kept($ask(1, ''), 'It waits.', true);
$keeper();
$by_job(1);
$look('alone_told');
$status(1, 'undone');
$look('alone_told_undone');

// A page design the job applied by itself, alone and beside a change.
$job();
$change(1, 4, 'pending');
db::$pdo->exec("INSERT INTO ws_ai_requests VALUES (4, 1); INSERT INTO design_proposals VALUES (1, 4, 9, 'applied', 7, '{\"by_job\":1,\"0\":\"Moved\"}')");
ws_assist_words_kept($ask(4, ''), $waits);
$keeper();
$by_job(1);
$look('alone_design');
db::$pdo->exec("UPDATE design_proposals SET status = 'reverted'");
ws_assist_words_renew(1);
$look('alone_design_undone');
db::$pdo->exec("UPDATE design_proposals SET steps = '[\"Moved\"]'");
ws_assist_words_renew(1);
$look('person_design_undone');
db::$pdo->exec("UPDATE design_proposals SET status = 'applied'");
ws_assist_words_renew(1);
$look('person_design');

// A job whose words were not kept.
$job();
db_q('UPDATE ws_assist_jobs SET summary = ?', array('As it was.'));
$change(1, 1, 'applied');
ws_assist_words_renew(1);
$look('older');

// A refused new record: with none beside it, beside one that waits, is made,
// is taken back or is dismissed, beside a new product, and in a trial.
$refused = function ($type, $made, $trial = 0) use ($job, $change, $ask) {
	$job();
	db_q('UPDATE ws_assist_jobs SET config = ?, trial = ? WHERE id = 1', array(json_encode(array('record_refused' => $type)), $trial));

	if ($made !== '') {
		$change(1, 1, $trial ? 'stale' : 'pending');
		db_q('UPDATE ws_ai_changes SET record_type = ? WHERE id = 1', array($made));
	}

	ws_assist_words_kept($ask(1, ''), 'Done.');
};
$refused('record_new', '');
$look('refused_alone');
$refused('record_new', 'record_new');
$look('refused_waiting');

foreach (array('applied', 'undone', 'dismissed', 'failed', 'stale') as $state) {
	$status(1, $state);
	$look('refused_' . $state);
}

$refused('record_new', 'product_new');
$look('refused_other_kind');
$refused('product_new', 'product_new');
$look('refused_product');
$refused('record_new', 'record_new', 1);
$look('refused_trial');

// Tags the assistant wrote in its own way.
$job();
ws_assist_words_kept($ask(1, ''), 'Read &lt;#product:203&gt;, Adult ticket (#product:204) and Product (#product:205). Then Adult ticket (<#product:204>).');
$look('tags');

echo '@@RESULT@@' . json_encode($out, JSON_UNESCAPED_UNICODE);
