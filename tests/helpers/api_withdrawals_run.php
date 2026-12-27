<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the /withdrawals handlers (includes/api/resources/withdrawals.php) with
 * the real model and the real moves of staff over the shop of
 * tests/helpers/withdrawal_staff_world.php. Prints what each call answered and
 * left as JSON after @@RESULT@@.
 *
 * Not a test file: tests/api_withdrawals_test.php runs it as a process of its
 * own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgWithdrawalStaff;

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_API_PANEL', true);
require_once(__DIR__ . '/withdrawal_staff_world.php');

class Answer extends \Exception
{
	public $said;

	public function __construct(array $said)
	{
		parent::__construct('answered');
		$this->said = $said;
	}
}

class api
{
	public static $dry = false;
	public static $schema = true;
}

function api_ok($data, $status = 200) { throw new Answer(array($status, $data)); }
function api_ok_list($data, $limit, $next) { throw new Answer(array(200, $data, $next)); }
function api_fail($status, $code, $message, $field = null) { throw new Answer(array($status, $code)); }
function api_fail_validation($message, $field) { throw new Answer(array(422, $field)); }
function api_fail_not_found($what) { throw new Answer(array(404, $what)); }
function api_fail_server() { throw new Answer(array(500)); }
function api_dry_run_stop($would, $resource, $detail = array()) { if (api::$dry) { throw new Answer(array('dry run', $would, $detail)); } }
function api_rows($sql) { return db_items($sql); }
function api_time($unix) { return ((int) $unix > 0) ? gmdate('Y-m-d\TH:i:s\Z', (int) $unix) : null; }
function api_cursor_encode($value, $id) { return $value . '-' . $id; }
function api_cursor_decode($cursor) { return (preg_match('/^(\d+)-(\d+)$/', $cursor, $m) === 1) ? array('v' => (int) $m[1], 'i' => (int) $m[2]) : null; }
function api_current_app() { return array('name' => 'Till', 'api_key' => 'pk_1', 'owner' => array('id' => 7, 'username' => 'anna')); }
function pg_auto_campaign_order_language($order_id) { return 'en'; }

foreach (array('fn/withdrawal_page', 'api/resources/withdrawals') as $module) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $module . '.php'));
	$source = preg_replace(array('/^<\?php/', '/^\s*require_once\(.*$/m', '/^if \(!defined\(.*?^}$/ms'), '', $source);
	eval('namespace PgWithdrawalStaff; ' . str_replace('pg_withdrawals_ready()', '\PgWithdrawalStaff\api::$schema', $source));
}

function call($handler, array $params)
{
	db::$told = array();

	try {
		$handler = __NAMESPACE__ . '\\api_withdrawals_' . $handler;
		$handler($params);
	} catch (Answer $answer) {
		return $answer->said;
	}

	return 'no answer';
}

function kept() { return array_map('intval', array(db_value('SELECT COUNT(*) FROM order_withdrawals'), db_value('SELECT COUNT(*) FROM order_returns'))); }

$out = array();
$two = array(array('order_item_id' => 11, 'quantity' => 2));

// Two of three mugs, recorded without the buyer's words, then sent again.
shop(array(9 => $now - 2 * $day));
api::$dry = true;
$out['rehearsed'] = array(call('create', array('id' => 5, 'items' => $two)), kept(), db::$told);
api::$dry = false;
$out['recorded'] = call('create', array('id' => 5, 'items' => $two));
$out['told'] = db::$told;
$out['payload'] = json_decode(db::$config['payload'], true);
$out['account'] = (int) db_value('SELECT user_id FROM order_withdrawals');
$out['again'] = array(call('create', array('id' => 5, 'items' => $two))[0], kept(), db::$told);
$out['read'] = call('get', array('id' => 1));
$out['listed'] = call('list', array('limit' => 50));

// What is refused, and that it leaves nothing.
$out['refused'] = array(
	'both'          => call('create', array('id' => 5, 'whole' => true, 'items' => $two)),
	'neither'       => call('create', array('id' => 5)),
	'line twice'    => call('create', array('id' => 5, 'items' => array_merge($two, $two))),
	'too many'      => call('create', array('id' => 5, 'items' => array(array('order_item_id' => 11, 'quantity' => 2)), 'note' => 'other')),
	'a wrong mail'  => call('create', array('id' => 5, 'whole' => true, 'email' => 'nobody')),
	'no order'      => call('create', array('id' => 99, 'whole' => true)),
	'none such'     => call('get', array('id' => 99)),
	'wrong field'   => call('update', array('id' => 1, 'action' => 'refuse', 'note' => 'x', 'carrier' => 'dhl')),
	'no note'       => call('update', array('id' => 1, 'action' => 'mark_handled')),
	'no reason'     => call('update', array('id' => 1, 'action' => 'refuse', 'note' => ' ')),
	'other address' => call('update', array('id' => 1, 'action' => 'open_return', 'ship_to_id' => 10)),
	'other cursor'  => call('list', array('limit' => 5, 'cursor' => 'm.1-1')),
	'left'          => kept(),
);

// Its return, by the only delivery there is.
api::$dry = true;
$out['return rehearsed'] = array(call('update', array('id' => 1, 'action' => 'open_return', 'carrier' => 'dhl', 'carrier_code' => 'R1'))[0], kept());
api::$dry = false;
$out['returned'] = call('update', array('id' => 1, 'action' => 'open_return', 'carrier' => 'dhl', 'carrier_code' => 'R1'));
$out['returned told'] = db::$told;
$out['answered already'] = array(call('update', array('id' => 1, 'action' => 'refuse', 'note' => 'no')), call('update', array('id' => 1, 'action' => 'open_return')));

// Refused, with the mail to the buyer.
shop(array(9 => $now - 2 * $day));
call('create', array('id' => 5, 'items' => $two));
$out['turned down'] = call('update', array('id' => 1, 'action' => 'refuse', 'note' => 'Worn'));
$out['turned down told'] = db::$told;

// Nothing was sent: the order's own route is the way.
shop();
$whole = call('create', array('id' => 5, 'whole' => true));
$out['cancel'] = $whole[1]['moves'];
$out['nothing to return'] = call('update', array('id' => 1, 'action' => 'open_return'));
$out['nothing left'] = call('create', array('id' => 5, 'whole' => true, 'note' => 'again'));

// Goods at two addresses.
shop(array(9 => $now - 2 * $day, 10 => $now - 2 * $day));
call('create', array('id' => 5, 'whole' => true));
$out['which'] = call('update', array('id' => 1, 'action' => 'open_return', 'carrier_code' => 'R1'));

// The pages of the list, and the changes since a moment.
shop(array(9 => $now - 2 * $day));

foreach (array(300, 200, 100) as $n => $ago) {
	state(array(11 => 1), $ago);
}

$first = call('list', array('limit' => 2));
$second = call('list', array('limit' => 2, 'cursor' => $first[2]));
$changed = call('list', array('limit' => 1, 'modified_since' => $now - 250));
$rest = call('list', array('limit' => 1, 'modified_since' => $now - 250, 'cursor' => $changed[2]));
$out['pages'] = array_map(function ($page) { return array(array_column($page[1], 'id'), $page[2]); }, array($first, $second, $changed, $rest));
$out['of status'] = array(count(call('list', array('limit' => 9, 'status' => 'handled'))[1]), count(call('list', array('limit' => 9, 'order_id' => 5))[1]));
db::$queries = 0;
call('list', array('limit' => 3));
$out['list queries'] = db::$queries;

// The function off, then a site whose update has not run.
db::$config['withdrawal_online'] = '';
$out['off'] = array(call('create', array('id' => 5, 'whole' => true)), call('list', array('limit' => 9))[0]);
api::$schema = false;
$out['before the update'] = array(call('list', array('limit' => 9)), call('get', array('id' => 1)), call('create', array('id' => 5)), call('update', array('id' => 1)));

echo '@@RESULT@@' . json_encode($out);
