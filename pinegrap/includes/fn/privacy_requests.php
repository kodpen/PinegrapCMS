<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Privacy centre's request box: a person's requests about their personal
 * data (information, correction, erasure, objection, other) in the
 * privacy_requests table, with the 30 days from the proof of their address,
 * the reminders at 7 and 2 days, "Prepare the answer" (the export or the
 * erase dry run, the e-mail, the erasure) and the 7-day sweep of requests
 * never proven. Each step of a request is an audit_log line
 * (entity_type = 'privacy_request') that names no person.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Who a request is about when several people share its address.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_people.php');

// The language the answer is written in.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/outside_mail_language.php');

// The download link an information answer carries.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_request_link.php');

/**
 * The clock and the list's bounds. Pure.
 *
 * @return array  days (to answer), sweep_days (an unproven row is kept),
 *                remind (days left a reminder goes at), amber, red (days
 *                left the due pill turns), list (rows drawn), batch (sweep)
 */
function pg_privacy_request_limits()
{
    return array('days' => 30, 'sweep_days' => 7, 'remind' => array(7, 2), 'amber' => 7, 'red' => 2, 'list' => 500, 'batch' => 500);
}

/**
 * The kinds of request (P10). Pure.
 *
 * @return string[]
 */
function pg_privacy_request_kinds()
{
    return array('information', 'correction', 'erasure', 'objection', 'other');
}

/**
 * The words of the kinds, statuses, sources and results.
 *
 * @return array  kinds, statuses, sources, results: key => label
 */
function pg_privacy_request_labels()
{
    return array(
        'kinds' => array(
            'information' => lang('Information'),
            'correction'  => lang('Correction'),
            'erasure'     => lang('Erasure'),
            'objection'   => lang('Objection'),
            'other'       => lang('Other'),
        ),
        'statuses' => array(
            'open'     => lang('Open'),
            'answered' => lang('Answered'),
            'refused'  => lang('Refused'),
        ),
        'sources' => array(
            'account'     => lang('My Account'),
            'staff'       => lang('Staff'),
            'form'        => lang('Public form'),
            'marketplace' => lang('Marketplace'),
            'api'         => lang('Application'),
        ),
        'results' => array(
            'sent'    => lang('Answer sent'),
            'erased'  => lang('Erased'),
            'refused' => lang('Refused'),
        ),
    );
}

/**
 * When a request must be answered: 30 days from the proof. Pure.
 *
 * @param int $received_at  0 for a request not proven
 * @return int  0 when not proven
 */
function pg_privacy_request_due_at($received_at)
{
    $limits = pg_privacy_request_limits();

    return ((int) $received_at > 0) ? (int) $received_at + ($limits['days'] * 86400) : 0;
}

/**
 * When a request never proven is swept; kept in due_at while the row is
 * unproven, as it has no 30 days yet. Pure.
 *
 * @param int $created
 * @return int
 */
function pg_privacy_request_sweep_at($created)
{
    $limits = pg_privacy_request_limits();

    return (int) $created + ($limits['sweep_days'] * 86400);
}

/**
 * Whole days left until the due moment, a part day counted; negative when
 * overdue. Pure.
 *
 * @param int $due_at
 * @param int $now
 * @return int
 */
function pg_privacy_request_days_left($due_at, $now)
{
    return (int) ceil(((int) $due_at - (int) $now) / 86400);
}

/**
 * The due pill's tone: grey, amber from 7 days, red from 2 days and when
 * overdue. Pure.
 *
 * @param int $days_left
 * @return string  a look A tone
 */
function pg_privacy_request_due_tone($days_left)
{
    $limits = pg_privacy_request_limits();

    if ((int) $days_left <= $limits['red']) {
        return 'rose';
    }

    return ((int) $days_left <= $limits['amber']) ? 'amber' : 'gray';
}

/**
 * The reminder an open request is owed now: 7 or 2 (days left), each once;
 * reminded holds the last one sent. Pure.
 *
 * @param array $row  status, due_at, reminded
 * @param int   $now
 * @return int  0 for none
 */
function pg_privacy_request_reminder_stage(array $row, $now)
{
    if ((($row['status'] ?? '') !== 'open') || ((int) ($row['due_at'] ?? 0) <= 0) || (array_key_exists('received_at', $row) && ((int) $row['received_at'] <= 0))) {
        return 0;
    }

    $left = pg_privacy_request_days_left($row['due_at'], $now);
    $reminded = (int) ($row['reminded'] ?? 0);

    foreach (array_reverse(pg_privacy_request_limits()['remind']) as $stage) {
        if ($left <= $stage) {
            return (($reminded === 0) || ($reminded > $stage)) ? $stage : 0;
        }
    }

    return 0;
}

/**
 * The sentence of a reminder's e-mail, by the days really left: a reminder
 * the job reaches late, as after days without a run, is not due in the 7 or
 * 2 days of its stage any more. Pure.
 *
 * @param int $days_left pg_privacy_request_days_left()
 * @return string
 */
function pg_privacy_request_reminder_line($days_left)
{
    $days_left = (int) $days_left;

    if ($days_left <= 0) {
        return lang('The time to answer a privacy request has passed: answer it now.');
    }

    if ($days_left === 1) {
        return lang('A privacy request must be answered within a day.');
    }

    return lang(array('string' => 'A privacy request must be answered within {var:1} days.', 'vars' => array($days_left)));
}

/**
 * The statement that claims a reminder before it is sent: it changes the row
 * only while the request is open and holds the value the run read, so of two
 * runs side by side one tells. Pure.
 *
 * @param int $id
 * @param int $reminded the stage read, 0 for none
 * @param int $stage    the stage about to be sent
 * @return string
 */
function pg_privacy_request_remind_claim_query($id, $reminded, $stage)
{
    return "UPDATE privacy_requests SET reminded = '" . (int) $stage . "' WHERE (id = '" . (int) $id . "') AND (status = 'open') AND (reminded = '" . (int) $reminded . "')";
}

/**
 * The statement that sweeps requests never proven past their 7 days. Pure.
 *
 * @param int $now
 * @param int $batch
 * @return string
 */
function pg_privacy_request_sweep_query($now, $batch)
{
    return "DELETE FROM privacy_requests WHERE (status = 'unproven') AND (received_at = 0) AND (due_at < '" . (int) $now . "') LIMIT " . max(1, (int) $batch);
}

/**
 * The condition of a list view: open, ending (open, within the amber
 * days), answered (answered or refused), all; an unproven row is in none.
 * Pure.
 *
 * @param string $view
 * @param int    $now
 * @return string
 */
function pg_privacy_request_view_where($view, $now = 0)
{
    // An unproven row keeps its sweep moment in due_at: only a proven row
    // (received_at above 0) is ever read as a request.
    $proven = "(received_at > 0) AND ";

    if ($view === 'ending') {
        return $proven . "(status = 'open') AND (due_at < '" . ((int) $now + (pg_privacy_request_limits()['amber'] * 86400)) . "')";
    }

    if ($view === 'answered') {
        return $proven . "(status IN ('answered', 'refused'))";
    }

    return $proven . (($view === 'all') ? "(status <> 'unproven')" : "(status = 'open')");
}

/**
 * A request typed in by staff: open at once, its 30 days from now. Pure.
 *
 * @param array $input       kind, email, name, message, received_on (Y-m-d)
 * @param int   $now
 * @param int   $operator_id
 * @return array  errors (field => true), row
 */
function pg_privacy_request_from_input(array $input, $now, $operator_id)
{
    $text = function ($key, $length) use ($input) {
        $value = isset($input[$key]) && is_string($input[$key]) ? trim($input[$key]) : '';

        return mb_substr(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $value), 0, $length, 'UTF-8');
    };

    $kind = $text('kind', 16);
    $email = pg_privacy_normalize_email($text('email', 100));
    $errors = array();

    if (!in_array($kind, pg_privacy_request_kinds(), true)) {
        $errors['kind'] = true;
    }

    if (!is_string($email) || ($email === '') || (strlen($email) > 100)) {
        $errors['email'] = true;
    }

    // The day the request came (a letter, a call): today by default, never
    // in the future; its 30 days start on that day.
    $received = (int) $now;
    $day = $text('received_on', 10);

    if (($day !== '') && ($day !== date('Y-m-d', (int) $now))) {
        $parts = (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $match) === 1) && checkdate((int) $match[2], (int) $match[3], (int) $match[1]);
        $received = $parts ? mktime(0, 0, 0, (int) $match[2], (int) $match[3], (int) $match[1]) : 0;

        // A day before 1970 has no timestamp above 0 and would read as a
        // request never proven.
        if (!$parts || ($received <= 86400) || ($received > (int) $now)) {
            $errors['received_on'] = true;
        }
    }

    return array('errors' => $errors, 'row' => array(
        'kind'        => $kind,
        'status'      => 'open',
        'source'      => 'staff',
        'email'       => is_string($email) ? $email : '',
        'name'        => $text('name', 100),
        'message'     => $text('message', 10000),
        'created_by'  => (int) $operator_id,
        'received_at' => $received,
        'due_at'      => pg_privacy_request_due_at($received),
    ));
}

/**
 * The fields of a request an audit line keeps: no address, name or text.
 * Pure.
 *
 * @param array $row
 * @return array
 */
function pg_privacy_request_audit_view(array $row)
{
    $view = array();

    foreach (array('kind', 'status', 'source', 'result', 'assigned_user_id', 'verified_at', 'due_at') as $key) {
        if (array_key_exists($key, $row)) {
            $view[$key] = is_numeric($row[$key]) ? (int) $row[$key] : (string) $row[$key];
        }
    }

    return $view;
}

/**
 * Whether the request box's table is there (a migration step adds it).
 *
 * @return bool
 */
function pg_privacy_requests_ready()
{
    return pg_schema_has('privacy_requests');
}

/**
 * One request.
 *
 * @param int $id
 * @return array|null
 */
function pg_privacy_request_get($id)
{
    if (((int) $id <= 0) || !pg_privacy_requests_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM privacy_requests WHERE (id = '" . (int) $id . "') AND (received_at > 0) AND (status <> 'unproven')");

    return is_array($row) ? $row : null;
}

/**
 * A view of the box, soonest due first; the name of who handles each.
 *
 * @param string $view  open | ending | answered | all
 * @return array
 */
function pg_privacy_requests_list($view)
{
    if (!pg_privacy_requests_ready()) {
        return array();
    }

    return db_items("SELECT r.*, u.user_username AS assigned_name
        FROM privacy_requests r
        LEFT JOIN user u ON (r.assigned_user_id > 0) AND (u.user_id = r.assigned_user_id)
        WHERE " . preg_replace('/\((status|due_at|received_at) /', '(r.$1 ', pg_privacy_request_view_where($view, time())) . "
        ORDER BY (r.status = 'open') DESC, r.due_at ASC, r.id DESC
        LIMIT " . (int) pg_privacy_request_limits()['list']);
}

/**
 * The rows the Requests count reads: open and proven. Pure.
 *
 * @return string
 */
function pg_privacy_request_counts_where()
{
    return "(received_at > 0) AND (status = 'open')";
}

/**
 * The rows the reminders look at: open, proven, within the amber days and
 * not yet told of the last stage. Pure.
 *
 * @param int $now
 * @return string
 */
function pg_privacy_request_remind_where($now)
{
    $limits = pg_privacy_request_limits();

    return "(r.received_at > 0) AND (r.status = 'open') AND (r.due_at < '" . ((int) $now + ($limits['amber'] * 86400)) . "') AND ((r.reminded = 0) OR (r.reminded > '" . (int) $limits['red'] . "'))";
}

/**
 * The open requests, and those of them ending within the amber days.
 *
 * @param int|null $now
 * @return array  open, ending
 */
function pg_privacy_requests_counts($now = null)
{
    if (!pg_privacy_requests_ready()) {
        return array('open' => 0, 'ending' => 0);
    }

    $now = ($now === null) ? time() : (int) $now;
    $row = db_item("SELECT COUNT(*) AS open_count, SUM(due_at < '" . ($now + (pg_privacy_request_limits()['amber'] * 86400)) . "') AS ending_count
        FROM privacy_requests WHERE " . pg_privacy_request_counts_where());

    return array('open' => (int) ($row['open_count'] ?? 0), 'ending' => (int) ($row['ending_count'] ?? 0));
}

/**
 * The query of a request's steps, newest first: audit_log names the person
 * who took a step in user_id and username. Pure.
 *
 * @param int $id
 * @return string
 */
function pg_privacy_request_history_query($id)
{
    return "SELECT created_at, action, user_id, username, after_json FROM audit_log
        WHERE (entity_type = 'privacy_request') AND (entity_id = '" . (int) $id . "')
        ORDER BY created_at DESC, id DESC LIMIT 200";
}

/**
 * The request's steps, newest first.
 *
 * @param int $id
 * @return array
 */
function pg_privacy_request_history($id)
{
    if (!pg_schema_has('audit_log')) {
        return array();
    }

    return db_items(pg_privacy_request_history_query($id));
}

/**
 * The SQL condition of an account that may handle a request: an enabled
 * manager and up, who can open the Privacy centre.
 *
 * @param string $alias the user table's name in the query
 * @return string
 */
function pg_privacy_request_handler_where($alias)
{
    return '(' . $alias . '.user_role <= 2)' . pg_user_enabled_sql($alias);
}

/**
 * The people who may handle a request (pg_privacy_request_handler_where()).
 *
 * @return array  user_id => user name
 */
function pg_privacy_request_handlers()
{
    $handlers = array();

    foreach (db_items("SELECT user_id, user_username FROM user WHERE " . pg_privacy_request_handler_where('user') . " ORDER BY user_username") as $row) {
        $handlers[(int) $row['user_id']] = (string) $row['user_username'];
    }

    return $handlers;
}

/**
 * The query of an address's open erasure request, the soonest due first.
 *
 * @param string $email
 * @return string
 */
function pg_privacy_request_open_erasure_query($email)
{
    return "SELECT * FROM privacy_requests
        WHERE " . pg_email_address_sql('email', $email) . " AND (kind = 'erasure') AND " . pg_privacy_request_counts_where() . "
        ORDER BY due_at ASC, id ASC LIMIT 1";
}

/**
 * Add a request typed in by staff, one a marketplace sent (an eBay account
 * deletion notice, includes/fn/ebay.php) or one an application opened (POST
 * /privacy/requests).
 *
 * @param array  $input     see pg_privacy_request_from_input()
 * @param array  $operator  id
 * @param string $source    'staff', 'marketplace' or 'api'
 * @return array  errors, id
 */
function pg_privacy_request_add(array $input, array $operator, $source = 'staff')
{
    $out = pg_privacy_request_from_input($input, time(), (int) ($operator['id'] ?? 0));

    if ($out['errors'] || !pg_privacy_requests_ready()) {
        return array('errors' => $out['errors'] ?: array('table' => true), 'id' => 0);
    }

    $row = $out['row'];

    if (in_array($source, array('marketplace', 'api'), true)) {
        $row['source'] = $source;
    }
    $row = pg_privacy_request_person($row['email'], $row['name'] ?? '') + $row;

    $columns = array_keys($row);

    if (db_q("INSERT INTO privacy_requests (" . implode(', ', $columns) . ") VALUES (" . implode(', ', array_fill(0, count($columns), '?')) . ")", array_values($row)) === false) {
        return array('errors' => array('table' => true), 'id' => 0);
    }

    $id = (int) mysqli_insert_id(db::$con);
    pg_audit('create', 'privacy_request', $id, array(), pg_privacy_request_audit_view($row), '');

    return array('errors' => array(), 'id' => $id);
}

/**
 * Write a request's changed columns and its audit line.
 *
 * @param array  $request  the row before
 * @param array  $changes  column => value
 * @param string $action   the audit action
 * @return bool
 */
function _pg_privacy_request_write(array $request, array $changes, $action)
{
    $sets = array();

    foreach (array_keys($changes) as $column) {
        $sets[] = '`' . $column . '` = ?';
    }

    if (!$sets || (db_q("UPDATE privacy_requests SET " . implode(', ', $sets) . " WHERE id = ?", array_merge(array_values($changes), array((int) $request['id']))) === false)) {
        return false;
    }

    pg_audit($action, 'privacy_request', (int) $request['id'], pg_privacy_request_audit_view($request), pg_privacy_request_audit_view(array_merge($request, $changes)), '');

    return true;
}

/**
 * Save who handles an open request and whether staff checked who asks.
 *
 * @param array $request
 * @param array $input     assigned_user_id, verified (bool)
 * @return bool
 */
function pg_privacy_request_save(array $request, array $input)
{
    if (($request['status'] ?? '') !== 'open') {
        return false;
    }

    $assigned = (int) ($input['assigned_user_id'] ?? 0);
    $changes = array(
        'assigned_user_id' => isset(pg_privacy_request_handlers()[$assigned]) ? $assigned : 0,
        'verified_at'      => empty($input['verified']) ? 0 : (((int) $request['verified_at'] > 0) ? (int) $request['verified_at'] : time()),
    );

    if (((int) $request['assigned_user_id'] === $changes['assigned_user_id']) && ((int) $request['verified_at'] === $changes['verified_at'])) {
        return true;
    }

    return _pg_privacy_request_write($request, $changes, 'update');
}

/**
 * A request as others than who answers it read it: once the person is
 * erased and the answer alone is missing, without the name, the address, the
 * message and the answer's draft. Pure when the works are given.
 *
 * @param array           $row
 * @param stdClass[]|null $works  pg_privacy_erase_left_works(), null to read
 * @param string|null     $word   what stands for the name, null for the
 *                                screens' word
 * @return array
 */
function pg_privacy_request_held(array $row, $works = null, $word = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

    if ((($row['kind'] ?? '') !== 'erasure') || (($row['status'] ?? '') !== 'open') || !in_array((int) $row['id'], pg_privacy_erase_held_requests($works), true)) {
        return $row;
    }

    return array_intersect_key(array('name' => ($word === null) ? lang('Deleted customer') : $word, 'email' => '', 'message' => '', 'answer' => ''), $row) + $row;
}

/**
 * What becomes of the answer of an erasure under way, said after what is
 * left of it. Pure but for lang().
 *
 * @param stdClass $work
 * @return string
 */
function pg_privacy_request_answer_state($work)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

    if ($work->mailed) {
        return lang('The answer has gone and is not sent again.');
    }

    if ($work->unsent) {
        return lang('The request is closed without an answer.');
    }

    return pg_privacy_erase_answer_left($work)
        ? lang('Send it again, or finish without the answer when the person cannot be reached: the address is then emptied.')
        : lang('The answer goes when everything is erased.');
}

/**
 * How many records an erasure leaves out, by what its dry run found: those of
 * an earlier holder of the address or number, and those at an address or
 * number the person had before. Pure.
 *
 * @param array $found  pg_privacy_export_find()
 * @return int
 */
function pg_privacy_request_left_out(array $found)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_former.php');

    return (int) ($found['old']['left'] ?? 0) + (int) pg_privacy_former_left($found)['left'];
}

/**
 * The notice after an answer has gone. The person is not called erased
 * without a word while records are left out. Pure but for lang().
 *
 * @param string $kind
 * @param int    $left_out  pg_privacy_request_left_out()
 * @return string
 */
function pg_privacy_request_sent_text($kind, $left_out)
{
    if ($kind !== 'erasure') {
        return lang('The answer was sent.');
    }

    return ((int) $left_out > 0)
        ? lang('The answer was sent and the person\'s data erased, but some records are left out.')
        : lang('The answer was sent and the person\'s data erased.');
}

/**
 * Send the answer by e-mail and close the request. For an erasure the person
 * is erased first and the answer goes once every section has succeeded,
 * just before the request loses the address; then the answer is kept with
 * the anonymised request. An erasure that is not whole leaves the request
 * open, with the answer as staff wrote it, and the next call finishes it; an
 * answer that has gone is not sent again. Refusing sends the reason.
 * An erasure answers the person's other open erasure requests too: each is
 * closed as erased with the same answer; the mail goes once, to this
 * request's address.
 *
 * @param array  $request
 * @param string $text      the answer, plain text
 * @param array  $operator  role, id
 * @param bool   $refuse
 * @param array  $choice    who is meant when several people share the
 *                          address: people, address_only
 * @param bool   $unsent    finish an erasure whose answer cannot reach the
 *                          person: nothing is sent, the address goes
 * @param int    $left_out  set for an erasure to the records it leaves out
 * @return string  ok | open | unverified | empty | mail | choose (nobody is
 *                 ticked) | refused (the
 *                 erasure or the export was refused) | request (the person
 *                 has another open request that is not an erasure request:
 *                 it is answered first) | link (a download link not used
 *                 yet) | invoice (an order of theirs waits for its invoice) | file
 *                 (the export could not be written) | busy (another erasure
 *                 runs) | unfinished (sections of the erasure are left) |
 *                 answer (the person is erased, the answer could not be
 *                 sent) | begun (an erasure under way is not refused) | save
 *                 (done, but the request could not be closed)
 */
function pg_privacy_request_send(array $request, $text, array $operator, $refuse = false, array $choice = array(), $unsent = false, &$left_out = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

    $input = pg_privacy_request_input($request, $choice);
    $text = trim((string) $text);

    if (($request['status'] ?? '') !== 'open') {
        return 'open';
    }

    if (($text === '') && !$unsent) {
        return 'empty';
    }

    if (!$refuse && ((int) $request['verified_at'] <= 0)) {
        return 'unverified';
    }

    $erase = !$refuse && ($request['kind'] === 'erasure');

    // One erasure at a time, and the request as the one before left it.
    if ($request['kind'] === 'erasure') {
        if (!pg_privacy_erase_turn()) {
            return 'busy';
        }

        $request = pg_privacy_request_get((int) $request['id']);

        if (($request === null) || ($request['status'] !== 'open')) {
            return 'open';
        }

        if ($refuse && (pg_privacy_erase_left_answering((int) $request['id']) !== null)) {
            return 'begun';
        }
    }

    // Finishing without the answer is for a person who cannot be reached,
    // once their data is erased.
    $left = $erase ? pg_privacy_erase_left_of_request((int) $request['id']) : null;

    if ($unsent && (($left === null) || (!$left->unsent && !pg_privacy_erase_answer_left($left)))) {
        return 'unfinished';
    }

    $unsent = $unsent || (($left !== null) && $left->unsent);

    // An answer that has gone is kept as it went, whatever is written now.
    if (($left !== null) && $left->mailed && (trim((string) $request['answer']) !== '')) {
        $text = (string) $request['answer'];
    }

    // The kinds without an export or an erasure of their own check here who
    // this operator may see, as the drawer's disabled Send does.
    if (pg_privacy_request_send_gathers((string) $request['kind'], $refuse)) {
        $gathered = pg_privacy_request_gather($request, $operator, $choice);

        if (!pg_privacy_request_answer_steps($request, $gathered)['can_send']) {
            return ($gathered['status'] === 'choose') ? 'choose' : 'refused';
        }
    }

    if ($erase) {
        $dry = pg_privacy_erase($input, $operator, false, (int) $request['id']);

        if ($dry['status'] === 'request') {
            return 'request';
        }

        if ($dry['status'] === 'link') {
            return 'link';
        }

        if ($dry['status'] === 'invoice') {
            return 'invoice';
        }

        if ($dry['status'] === 'choose') {
            return 'choose';
        }

        if (!in_array($dry['status'], array('ok', 'unticked', 'not_found', 'empty'), true)) {
            return ($dry['status'] === 'address') ? 'unfinished' : 'refused';
        }

        if (!empty($dry['gifts']['refused'])) {
            return 'gifts';
        }

        if (!empty($dry['places']['refused'])) {
            return 'places';
        }

        $left_out = pg_privacy_request_left_out($dry['found'] ?? array());
    }

    // An information answer carries one signed link to the export, never
    // the file; the link stays out of the answer kept with the request.
    $link = null;

    if (!$refuse && ($request['kind'] === 'information')) {
        $link = pg_privacy_link_prepare($request, $operator, $choice);

        if (in_array($link['status'], array('refused', 'choose', 'places', 'file'), true)) {
            return $link['status'];
        }

        $link = ($link['status'] === 'ok') ? $link : null;
    }

    $site = pg_privacy_request_site();

    // What frames the answer is in the person's language, as its text is
    // offered to staff; asked before an erasure takes their orders away.
    $language = pg_privacy_request_language($request);
    list($subject, $body, $erased_word) = pg_tr_hold_language($language, function () use ($site, $text, $link) {
        return array(
            lang(array('string' => '{var:1}: your request about your personal data', 'vars' => array($site))),
            ($link !== null) ? $text . "\n\n" . pg_privacy_link_mail_lines($link['url']) : $text,
            lang('Deleted customer'),
        );
    });

    // By then the person is erased: a refused mail leaves no address and no
    // text in the site log.
    $unnamed = $erase ? array('unnamed' => $erased_word) : array();

    $send = function () use ($request, $site, $subject, $body, $link, $unnamed) {
        return (bool) email($unnamed + array(
            'to'                 => (string) $request['email'],
            'from_name'          => $site,
            'from_email_address' => EMAIL_ADDRESS,
            'subject'            => $subject,
            'format'             => 'plain_text',
            'body'               => $body,
            'type'               => 'system',
            'secret'             => ($link !== null),
        ));
    };

    // The person's other open erasure requests are answered by this one
    // erasure; they are read first, as the erasure anonymises them, and those
    // an earlier run found are known by their ids.
    $siblings = $erase ? pg_privacy_erase_sibling_erasures($dry['scope'] ?? pg_privacy_erase_scope($dry['found']), (int) $request['id']) : array();

    foreach (($left !== null) ? array_diff($left->siblings, array_map('intval', array_column($siblings, 'id'))) : array() as $id) {
        $sibling = pg_privacy_request_get($id);

        if (($sibling !== null) && ($sibling['status'] === 'open')) {
            $siblings[] = $sibling;
        }
    }

    // The answer to an erasure is kept without the person it greets.
    $kept = $unsent ? '' : mb_substr($erase ? pg_privacy_request_answer_kept($text, array_merge(array($request), $siblings), $erased_word) : $text, 0, 60000, 'UTF-8');
    $begun = $erase && ($dry['status'] === 'ok');

    if ($begun) {
        $write = function ($answer) use ($request) {
            return (db_q("UPDATE privacy_requests SET answer = ? WHERE id = ?", array($answer, (int) $request['id'])) !== false);
        };

        // Kept while the erasure is under way: whoever finishes it sends
        // what was written, and once it has gone, what is kept of it.
        $write(($unsent || $dry['work']->mailed) ? $kept : mb_substr($text, 0, 60000, 'UTF-8'));
        $input += array('answer' => $send, 'language' => $language, 'unsent' => $unsent, 'siblings' => array_column($siblings, 'id'), 'kept' => function () use ($write, $kept) { $write($kept); });
        $done = pg_privacy_erase($input, $operator, true, (int) $request['id']);

        if (!empty($done['gifts']['refused'])) {
            return 'gifts';
        }

        if (!empty($done['places']['refused'])) {
            return 'places';
        }

        if ($done['status'] !== 'ok') {
            return pg_privacy_erase_answer_left($done['work']) ? 'answer' : 'unfinished';
        }
    } elseif (!$send()) {
        if ($link !== null) {
            pg_privacy_link_discard($link);
        }

        return 'mail';
    }

    $closed = array(
        'status'    => $refuse ? 'refused' : 'answered',
        'result'    => $refuse ? 'refused' : ($erase ? 'erased' : 'sent'),
        'answer'    => $kept,
        'closed_at' => time(),
    );

    // An erasure's request closes together with its audit line, or stays
    // open: a closed one is not answered again.
    $close = function (array $row, $action) use ($closed, $begun) {
        if ($begun) {
            db_q("START TRANSACTION");
        }

        $written = _pg_privacy_request_write($row, $closed, $action);

        if ($begun) {
            db_q($written ? "COMMIT" : "ROLLBACK");
        }

        return $written || !$begun;
    };

    // The request the erasure is finished from closes last: until then
    // pressing again closes the others.
    foreach ($siblings as $sibling) {
        if (!$close($sibling, 'answer')) {
            return 'save';
        }
    }

    if (!$close($request, $refuse ? 'refuse' : 'answer')) {
        return 'save';
    }

    if ($begun) {
        pg_privacy_erase_forget($done['work']);
    }

    if ($link !== null) {
        pg_privacy_link_record($request, $link);
    }

    return 'ok';
}

/**
 * The language the person who sent a request is written to in: that of the
 * page they sent it from (kept with the request's first audit line), else
 * what the site knows of them (pg_outside_mail_language()). An erasure under
 * way keeps the one it began with.
 *
 * @param array $request
 * @return string
 */
function pg_privacy_request_language(array $request)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

    $work = (($request['kind'] ?? '') === 'erasure') ? pg_privacy_erase_left_of_request((int) ($request['id'] ?? 0)) : null;

    if (($work !== null) && ($work->language !== '')) {
        return $work->language;
    }

    $json = pg_schema_has('audit_log')
        ? db_value("SELECT after_json FROM audit_log WHERE (entity_type = 'privacy_request') AND (entity_id = '" . (int) ($request['id'] ?? 0) . "') AND (action = 'create') ORDER BY id LIMIT 1")
        : '';
    $first = is_string($json) ? json_decode($json, true) : null;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    return pg_outside_mail_language(array(
        'contact_id' => pg_privacy_request_contact($request),
        'user_id'    => $request['user_id'] ?? 0,
        'email'      => $request['email'] ?? '',
        'language'   => (is_array($first) && is_string($first['language'] ?? null)) ? $first['language'] : '',
    ));
}

/**
 * An erasure's answer as it is kept with the request once the person is
 * erased: the names and addresses of the requests it answers, whole words
 * whatever their case, become the word that replaces them. Pure.
 *
 * @param string  $text
 * @param array[] $requests  name, email
 * @param string  $word      what stands in their place
 * @return string
 */
function pg_privacy_request_answer_kept($text, array $requests, $word)
{
    $parts = array();

    foreach ($requests as $request) {
        foreach (array('email', 'name') as $key) {
            $value = trim((string) ($request[$key] ?? ''));

            if ($value !== '') {
                $parts[$value] = preg_quote($value, '/');
            }
        }
    }

    if (!$parts) {
        return (string) $text;
    }

    // The longest first: an address before the name it may start with.
    usort($parts, function ($a, $b) {
        return strlen($b) - strlen($a);
    });

    $kept = preg_replace_callback('/(?<![\p{L}\p{N}])(?:' . implode('|', $parts) . ')(?![\p{L}\p{N}])/iu', function () use ($word) {
        return (string) $word;
    }, (string) $text);

    return is_string($kept) ? $kept : (string) $text;
}

/**
 * Whether sending checks the gather step first: a correction, objection or
 * other answer, whose sending runs neither the erase dry run nor the export
 * that refuse a person of a higher role. A refusal sends only its reason.
 * Pure.
 *
 * @param string $kind
 * @param bool   $refuse
 * @return bool
 */
function pg_privacy_request_send_gathers($kind, $refuse)
{
    return !$refuse && !in_array((string) $kind, array('erasure', 'information'), true);
}

/**
 * The site's name an answer is signed with and its subject names.
 *
 * @return string
 */
function pg_privacy_request_site()
{
    return (defined('ORGANIZATION_NAME') && (trim((string) ORGANIZATION_NAME) !== '')) ? (string) ORGANIZATION_NAME : (defined('HOSTNAME_SETTING') ? (string) HOSTNAME_SETTING : '');
}

/**
 * The state of the four numbered steps of "Prepare the answer": check who
 * asks, gather, write the answer, send. Nothing is gathered before staff
 * has checked who asks; a gather that stops (a person of a higher role,
 * their own account, another open request) stays open, otherwise writing
 * the answer is open, so Send is never enabled under a folded text. Pure.
 *
 * @param array      $request   verified_at
 * @param array|null $gathered  pg_privacy_request_gather(), null when not run
 * @return array  steps (key => done | current | later), open (the step
 *                shown open), can_send
 */
function pg_privacy_request_answer_steps(array $request, $gathered)
{
    $checked = ((int) ($request['verified_at'] ?? 0) > 0);
    $ok = $checked && is_array($gathered) && in_array($gathered['status'] ?? '', array('ok', 'not_found', 'empty'), true);

    if (!$checked) {
        $steps = array('check' => 'current', 'gather' => 'later', 'write' => 'later', 'send' => 'later');
    } elseif (!$ok) {
        $steps = array('check' => 'done', 'gather' => 'current', 'write' => 'later', 'send' => 'later');
    } else {
        $steps = array('check' => 'done', 'gather' => 'done', 'write' => 'current', 'send' => 'later');
    }

    return array('steps' => $steps, 'open' => $checked ? ($ok ? 'write' : 'gather') : 'check', 'can_send' => $ok);
}

/**
 * What the gather step runs: the erase dry run for an erasure, the
 * personal data export for every other kind. Pure.
 *
 * @param string $kind
 * @return string  erase | export
 */
function pg_privacy_request_gather_mode($kind)
{
    return ($kind === 'erasure') ? 'erase' : 'export';
}

/**
 * The tables an erasure keeps because other people read or use the row, not
 * because a law asks for it: the answer to the person says so. Pure.
 *
 * @return string[] keys of pg_privacy_erase_tables()
 */
function pg_privacy_request_shared_tables()
{
    return array('comments', 'prototype_comments', 'prototype_verdicts', 'prototype_link_approvers',
        'ws_events', 'ws_own_lines', 'ws_channels', 'ws_guests', 'ws_personal_plans');
}

/**
 * The gather step's lists by their names: for the export the sections with
 * rows (found), in the pack's order; for the erase dry run the tables
 * deleted, those a law keeps and those other people use (shared), both with
 * their personal fields replaced. Two keys of
 * the same name add up. The request being answered is anonymised by its
 * own erasure and is left out of the erase lists ($own rows of
 * privacy_requests): counted, every erasure answer said "We have erased your
 * personal data" and listed that request as kept, also for a person the site
 * knew nothing else about. Pure but for lang().
 *
 * @param string $mode  export | erase
 * @param array  $raw   counts (section => rows), cut (the sections with more
 *                      rows than the pack holds) | tables
 *                      (pg_privacy_erase_run())
 * @param int    $own   rows of privacy_requests that are the request answered
 * @return array  found | deleted, kept, shared, answered: name => rows; cut
 *                where a section is: name => true
 */
function pg_privacy_request_gather_lists($mode, array $raw, $own = 0)
{
    $add = function (array &$list, $label, $rows) {
        $list[$label] = ($list[$label] ?? 0) + (int) $rows;
    };

    if ($mode === 'erase') {
        $labels = pg_privacy_erase_labels();
        $lists = array('deleted' => array(), 'kept' => array(), 'shared' => array(), 'answered' => array());

        foreach ((isset($raw['tables']) && is_array($raw['tables'])) ? $raw['tables'] : array() as $key => $table) {
            // A copy of the name the software made and cleaned is no record
            // kept of the person.
            if (in_array($key, array('site_log', 'product_audit', 'import_reports', 'import_items', 'import_files', 'waiting_imports', 'key_code_notes', 'erp_reconciliation_log', 'order_vat_ids', 'subscription_vat_checks', 'invoice_vat_notes', 'order_line_watchers', 'webhook_queue', 'ws_events_in_said', 'ws_scheduled_queue_said', 'ws_flow_runs_said', 'ws_assist_items', 'ws_assist_jobs', 'ws_ai_changes', 'public_addresses', 'erp_bank_ledger', 'erp_bank_cash', 'mail_failed_bells'), true)) {
                continue;
            }

            $rows = (int) ($table['rows'] ?? 0) - (($key === 'privacy_requests') ? max(0, (int) $own) : 0);

            // No law keeps a row another record keeps: "Where the name may still
            // stand" lists it. Nor one that is somebody else's.
            if (($rows > 0) && !in_array($key, array('shared_rows', 'other_bookings'), true)) {
                // A submission other people answered stays for them, not
                // because a law keeps it.
                $list = ($key === 'kept_forms') ? 'answered' : ((($table['action'] ?? '') === 'delete') ? 'deleted'
                    : (in_array($key, pg_privacy_request_shared_tables(), true) ? 'shared' : 'kept'));
                $add($lists[$list], (string) ($labels[$key] ?? $key), $rows);
            }
        }

        if (!empty($raw['order_places'])) {
            $add($lists['shared'], lang('Places in other people\'s orders'), $raw['order_places']);
        }

        return $lists;
    }

    $counts = (isset($raw['counts']) && is_array($raw['counts'])) ? $raw['counts'] : array();
    $found = array();
    $cut = array();

    foreach (pg_privacy_export_sections() as $key => $label) {
        if ((int) ($counts[$key] ?? 0) > 0) {
            $add($found, (string) $label, $counts[$key]);
        }

        if (in_array($key, (array) ($raw['cut'] ?? array()), true)) {
            $cut[(string) $label] = true;
        }
    }

    return array('found' => $found) + ($cut ? array('cut' => $cut) : array());
}

/**
 * How many rows a section has, as text: of one the pack is cut at only that
 * there are more. Pure but for lang().
 *
 * @param int  $rows
 * @param bool $cut
 * @return string
 */
function pg_privacy_request_rows_text($rows, $cut)
{
    $rows = pg_format_number((int) $rows, 0);

    return $cut ? lang(array('string' => 'more than {var:1}', 'vars' => array($rows))) : $rows;
}

/**
 * What a request looks its person up by, with who staff ticked.
 *
 * @param array $request
 * @param array $choice   people, address_only
 * @return array  see pg_privacy_export_find()
 */
function pg_privacy_request_input(array $request, array $choice = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    return array('email' => (string) $request['email'], 'contact_id' => pg_privacy_request_contact($request), 'user_id' => (int) $request['user_id'],
        'people' => $choice['people'] ?? null, 'address_only' => !empty($choice['address_only']), 'number_only' => !empty($choice['number_only']),
        'former_only' => !empty($choice['former_only']),
        'gift_recipients' => $choice['gift_recipients'] ?? array(), 'order_places' => $choice['order_places'] ?? array());
}

/**
 * Run the gather step: the erase dry run (nothing is written) or the
 * export's counts, under the export's rule of who may see whom.
 *
 * @param array $request
 * @param array $operator  role, id
 * @param array $choice    who is meant when several people share the
 *                         address: people, address_only
 * @return array  mode, status (ok | not_found | empty | refused | self |
 *                choose | request | link | invoice | address), people (pg_privacy_people(), none
 *                when the address is not shared), choice, left (records left
 *                out as they name nobody), accounts_left (ERP
 *                accounts left out, pg_privacy_person_accounts()), old_left
 *                (pg_privacy_old_left_text()), number_named (records of the
 *                number under another name), number_talks
 *                (pg_privacy_talks_said()), former_others
 *                (pg_privacy_former_others_text()), merged
 *                (pg_privacy_merged_text()), lists (pg_privacy_request_gather_lists()),
 *                raw and own (what the lists were made of: the answer names
 *                them again in the person's language),
 *                unsure_forms (pg_privacy_unsure_forms()), names_left (for
 *                an erasure, pg_privacy_names_left_html()), gifts (for an
 *                erasure, pg_privacy_gift_html()), places
 *                (pg_privacy_places_field()),
 *                requests (the other open requests, for an erasure), links
 *                (the requests whose live link holds it), to_invoice (the
 *                orders that hold it), work (for an
 *                erasure, pg_privacy_erase_work()): the lists then hold what
 *                an unfinished erasure has done, too
 */
function pg_privacy_request_gather(array $request, array $operator, array $choice = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

    $mode = pg_privacy_request_gather_mode((string) $request['kind']);
    $input = pg_privacy_request_input($request, $choice);

    // The request being answered is let through; another open request of
    // the person holds the erasure ('request', with those found).
    if ($mode === 'erase') {
        $dry = pg_privacy_erase($input, $operator, false, (int) $request['id']);
        $dry['tables'] = pg_privacy_erase_all_rows($dry['tables'], $dry['work']);

        if (isset($dry['ws_places'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_ws_records.php');
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_names_left.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_gift_recipients.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_order_places.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_number_talks.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_merged.php');
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_former.php');
        $dry['order_places'] = pg_privacy_places_count($dry);
        $dry['status'] = ($dry['status'] === 'unticked') ? 'not_found' : $dry['status'];

        return array('work' => $dry['work'], 'people' => $dry['found']['people'] ?? array(), 'choice' => $choice, 'left' => (int) ($dry['left'] ?? 0), 'accounts_left' => count($dry['scope']['left_account_ids'] ?? array()), 'old_left' => (int) ($dry['found']['old']['left'] ?? 0), 'number_named' => empty($dry['found']['choose']) ? (int) ($dry['found']['number']['named'] ?? 0) : 0, 'number_talks' => pg_privacy_talks_said($dry['found'] ?? array()), 'former_others' => pg_privacy_former_others_text($dry['found'] ?? array()), 'merged' => pg_privacy_merged_text($dry['found'] ?? array()), 'mode' => $mode, 'status' => $dry['status'], 'lists' => pg_privacy_request_gather_lists($mode, $dry, 1), 'raw' => array('tables' => $dry['tables'] ?? array(), 'order_places' => $dry['order_places']), 'own' => 1, 'requests' => isset($dry['requests']) ? $dry['requests'] : array(), 'links' => isset($dry['links']) ? $dry['links'] : array(),
            'to_invoice' => $dry['to_invoice'] ?? array(),
            'threads' => $dry['threads'], 'bookings' => $dry['bookings'], 'coming' => $dry['coming'], 'unsure_forms' => $dry['unsure_forms'],
            'gifts' => !empty($dry['gifts']) ? pg_privacy_gift_html($dry['gifts'], 'tick') : '',
            'places' => !empty($dry['places']) ? pg_privacy_places_field($dry['places'], 'erase') : '',
            'names_left' => (!empty($dry['names_left']) || !empty($dry['scope']['vat_unshown']) || !empty($dry['scope']['to_invoice']) || !empty($dry['scope']['held_deposits']) || !empty($dry['scope']['open_balances']) || !empty($dry['scope']['ws_conversations'])) ? pg_privacy_names_left_html($dry['names_left'], $dry['scope'], (int) ($operator['role'] ?? 3), array(), false) : '',
            'ws_places' => isset($dry['ws_places']) ? pg_privacy_ws_places_html($dry['ws_places']) : '');
    }

    $found = pg_privacy_export_find($input);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_merged.php');
    $out = array('people' => $found['people'] ?? array(), 'choice' => $choice, 'left' => 0, 'merged' => pg_privacy_merged_text($found), 'mode' => $mode, 'status' => 'ok', 'lists' => pg_privacy_request_gather_lists($mode, array()));

    if (pg_privacy_export_is_empty($found['person'])) {
        $out['status'] = 'empty';
    } elseif (!pg_privacy_export_allowed($operator['role'] ?? 3, $operator['id'] ?? 0, pg_privacy_export_check_users($found))) {
        $out['status'] = 'refused';
    } elseif (!empty($found['choose'])) {
        $out['status'] = 'choose';
    } else {
        // Only this kind's answer carries the file the ticks are for.
        if ($request['kind'] === 'information') {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_order_places.php');
            list('found' => $found, 'places' => $places) = pg_privacy_places_found($found, (array) $input['order_places']);
            $out['places'] = pg_privacy_places_field($places, 'export');
        }

        $collected = pg_privacy_export_collect($found, (int) ($operator['id'] ?? 0));
        $document = pg_privacy_export_document($found['person'], $collected, array());
        $out['accounts_left'] = (int) ($collected['accounts_left'] ?? 0);
        $out['old_left'] = (int) ($found['old']['left'] ?? 0);
        $out['number_named'] = (int) ($found['number']['named'] ?? 0);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_number_talks.php');
        $out['number_talks'] = pg_privacy_talks_said($found);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_former.php');
        $out['former_others'] = pg_privacy_former_others_text($found);
        $out['unsure_forms'] = $document['unsure_forms'] ?? array();
        $out['raw'] = array('counts' => pg_privacy_export_counts($document), 'cut' => array_keys(array_filter((array) ($document['sections'] ?? array()), function ($section) {
            return !empty($section['truncated']);
        })));
        $out['lists'] = pg_privacy_request_gather_lists($mode, $out['raw']);
        $out['status'] = $out['lists']['found'] ? 'ok' : 'not_found';
        $out['left'] = pg_privacy_address_left();
    }

    return $out;
}

/**
 * Whether the gather left out something that may be the person's: "nothing
 * was found" is then not what happened. Pure.
 *
 * @param array|null $gathered  pg_privacy_request_gather()
 * @return bool
 */
function pg_privacy_request_unsure($gathered)
{
    foreach (array('accounts_left', 'old_left', 'number_named', 'former_others', 'left', 'places', 'gifts', 'unsure_forms') as $key) {
        if (!empty($gathered[$key])) {
            return true;
        }
    }

    foreach (array('number', 'former') as $key) {
        $asked = $gathered['people'][$key] ?? null;

        if (is_array($asked) && !$asked['ticked'] && ((int) ($asked['left'] ?? 0) > 0)) {
            return true;
        }
    }

    return false;
}

/**
 * The gather step's line once it is done and folded: what it found. A
 * gather that stopped, did not run, or met sections that cannot run keeps
 * the step's own line ('').
 * Pure but for lang().
 *
 * @param array|null $gathered  pg_privacy_request_gather()
 * @return string
 */
function pg_privacy_request_gather_line($gathered)
{
    if (!is_array($gathered) || !in_array($gathered['status'] ?? '', array('ok', 'not_found', 'empty'), true)) {
        return '';
    }

    $records = 0;
    $sections = 0;

    foreach (array('found', 'deleted', 'kept', 'shared', 'answered') as $list) {
        foreach ((array) ($gathered['lists'][$list] ?? array()) as $rows) {
            $records += (int) $rows;
            $sections++;
        }
    }

    if ($records === 0) {
        if (!empty($gathered['work']->cannot)) {
            return '';
        }

        return pg_privacy_request_unsure($gathered) ? lang('Nothing was found that is surely this person\'s.') : lang('No record of this person');
    }

    if ($sections === 1) {
        return ($records === 1) ? lang('1 record in 1 section') : lang(array('string' => '{var:1} records in 1 section', 'vars' => array(pg_format_number($records, 0))));
    }

    return lang(array('string' => '{var:1} records in {var:2} sections', 'vars' => array(pg_format_number($records, 0) . (!empty($gathered['lists']['cut']) ? '+' : ''), pg_format_number($sections, 0))));
}

/**
 * A person's other open requests, each a link to its Answer tab: the kind,
 * the day it came and its due pill. Erasing the person waits for them.
 *
 * @param array $rows  pg_privacy_erase_open_requests()
 * @param int   $now
 * @return string  markup, '' for none
 */
function pg_privacy_request_open_links(array $rows, $now)
{
    if (!$rows) {
        return '';
    }

    $kinds = pg_privacy_request_labels()['kinds'];
    $html = '<ul class="list-unstyled mb-0 mt-3">';

    foreach ($rows as $row) {
        $html .= '<li class="d-flex flex-wrap align-items-center gap-3 mb-2">'
            . '<a href="privacy_centre.php?view=requests&amp;request=' . (int) $row['id'] . '&amp;tab=answer">' . h($kinds[$row['kind']] ?? (string) $row['kind']) . '</a>'
            . '<span class="pg-text-meta">' . h(lang(array('string' => 'Received {var:1}', 'vars' => array(date('Y-m-d', (int) $row['received_at']))))) . '</span>'
            . pg_privacy_request_due_pill(array('status' => 'open', 'due_at' => (int) $row['due_at']), $now)
            . '</li>';
    }

    return $html . '</ul>';
}

/**
 * A person's answered information requests whose link holds the erasure,
 * each a link to its Answer tab (where "Withdraw the link" is): the kind,
 * "Not downloaded yet" and the link's end.
 *
 * @param array $rows  pg_privacy_erase_live_links()
 * @param int   $now
 * @return string  markup, '' for none
 */
function pg_privacy_request_link_links(array $rows, $now)
{
    if (!$rows) {
        return '';
    }

    $kinds = pg_privacy_request_labels()['kinds'];
    $html = '<ul class="list-unstyled mb-0 mt-3">';

    foreach ($rows as $row) {
        $html .= '<li class="d-flex flex-wrap align-items-center gap-3 mb-2">'
            . '<a href="privacy_centre.php?view=requests&amp;request=' . (int) $row['id'] . '&amp;tab=answer">' . h($kinds[$row['kind']] ?? (string) $row['kind']) . '</a>'
            . '<span class="pg-text-meta">' . h(lang('Not downloaded yet')) . '</span>'
            . '<span class="pg-text-meta">' . h(lang(array('string' => 'Works until {var:1}', 'vars' => array(get_absolute_time(array('timestamp' => (int) $row['expires_at'], 'format' => 'plain_text')))))) . '</span>'
            . '</li>';
    }

    return $html . '</ul>';
}

/**
 * The answer's text from the kind's template, for staff to change before it
 * goes: a greeting, the kind's paragraphs with the gathered lists, the
 * site's name. Plain text. Pure but for lang().
 *
 * @param string $kind
 * @param string $name   the person's name, '' for none
 * @param string $site
 * @param array  $lists  pg_privacy_request_gather_lists()
 * @param int    $left   ERP accounts left out (pg_privacy_person_accounts()):
 *                       with one, the text does not say that nothing is kept
 *                       and asks for another name; never their number, which
 *                       is for staff: they may be somebody else's
 * @return string
 */
function pg_privacy_request_answer_text($kind, $name, $site, array $lists, $left = 0)
{
    $lines = function ($list) use ($lists) {
        $out = array();

        foreach ((array) $list as $label => $rows) {
            $out[] = '- ' . $label . ': ' . pg_privacy_request_rows_text($rows, isset($lists['cut'][$label]));
        }

        return implode("\n", $out);
    };

    $found = (array) ($lists['found'] ?? array());
    $deleted = (array) ($lists['deleted'] ?? array());
    $kept = (array) ($lists['kept'] ?? array());
    $shared = (array) ($lists['shared'] ?? array());
    $answered = (array) ($lists['answered'] ?? array());
    $again = ((int) $left > 0) ? lang('If you have used another name or a company name with us, please write it to us and we will look again.') : '';
    $parts = array(($name !== '') ? lang(array('string' => 'Hello {var:1},', 'vars' => array($name))) : lang('Hello,'));

    switch ($kind) {
        case 'information':
            if ($found) {
                $parts[] = lang('You asked which personal data we keep about you. We keep these records:');
                $parts[] = $lines($found);
                $parts[] = lang('We keep them for the purposes and periods in our privacy notice. A copy of the records themselves is linked at the end of this e-mail.');

                if ($again !== '') {
                    $parts[] = $again;
                }
            } else {
                $parts[] = lang('You asked which personal data we keep about you.') . ' '
                    . (($again !== '') ? lang('We found no record that we can tell is yours.') . ' ' . $again : lang('We keep no personal data about you.'));
            }
            break;

        case 'erasure':
            if (!$deleted && !$kept && !$shared && !$answered) {
                $parts[] = ($again !== '')
                    ? lang('You asked us to erase your personal data.') . ' ' . lang('We found no record that we can tell is yours, so nothing was erased.') . ' ' . $again
                    : lang('You asked us to erase your personal data. We keep no personal data about you, so there was nothing to erase.');
                break;
            }

            $parts[] = lang('You asked us to erase your personal data.') . ' ' . lang('We have erased your personal data.');

            if ($kept) {
                $parts[] = lang('The law obliges us to keep these records; your name and contact details in them have been replaced:');
                $parts[] = $lines($kept);
            }

            if ($shared) {
                $parts[] = lang('These records stay because other people read or use them; your name and contact details in them have been replaced:');
                $parts[] = $lines($shared);
            }

            if ($answered) {
                $parts[] = lang('What you wrote on a public page and other people answered keeps its place with their answers; your name, texts and files in it have been removed.');
            }

            if ($again !== '') {
                $parts[] = $again;
            }
            break;

        case 'correction':
            $parts[] = lang('You asked us to correct your personal data. We have corrected it as you asked.');
            break;

        case 'objection':
            $parts[] = lang('You objected to how we use your personal data. We have looked into it and stopped the use you objected to.');
            break;

        default:
            $parts[] = lang('Thank you for your request about your personal data.');
    }

    $parts[] = lang('Kind regards,') . "\n" . $site;

    return implode("\n\n", $parts);
}

/**
 * The Answer tab's numbered steps as Bootstrap 6's stepper with cards
 * (ui/step-rail.md): a done step green, the current one active and marked,
 * a later one plain; the number is the stepper's counter. Each step folds
 * in a <details> of one name, so one is open at a time, its summary ending
 * in the look's fold chevron; .theme-reset keeps
 * the item's theme out of the step's own buttons and fields. Pure.
 *
 * @param array  $steps  key => done | current | later
 * @param string $open   the step shown open
 * @param array  $items  key => title, line (one line of help), body (markup)
 * @return string
 */
function pg_privacy_request_answer_stepper(array $steps, $open, array $items)
{
    $html = '<ol class="stepper pg-stepper-cards mb-0">';

    foreach ($items as $key => $item) {
        $state = $steps[$key] ?? 'later';
        $class = ($state === 'done') ? ' active theme-success' : (($state === 'current') ? ' active' : '');

        $html .= '<li class="stepper-item' . $class . '"' . (($state === 'current') ? ' aria-current="step"' : '') . '>'
            . '<details name="privacy_answer_step" class="theme-reset"' . (($key === $open) ? ' open' : '') . '>'
            . '<summary class="list-unstyled d-flex align-items-start gap-3"><span class="flex-grow-1 min-w-0"><span class="pg-list-row-title">' . h($item['title']) . '</span><span class="pg-text-meta d-block">' . h($item['line']) . '</span></span>'
            . '<i class="bi bi-chevron-down pg-sub-fold-chevron" aria-hidden="true"></i></summary>'
            . '<div class="pt-4">' . $item['body'] . '</div>'
            . '</details></li>';
    }

    return $html . '</ol>';
}

/**
 * What the gather step of an erasure says under its lists: the answers of
 * other people that stay or go, and the bookings still to come it cancels.
 *
 * @param array $gathered pg_privacy_request_gather()
 * @return string markup, '' for none
 */
function _pg_privacy_request_gather_notes(array $gathered)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_kept_threads.php');

    $lines = array_values(array_filter(pg_privacy_thread_notes((array) ($gathered['threads'] ?? array())), 'strlen'));

    foreach ((array) ($gathered['bookings'] ?? array()) as $booking) {
        $lines[] = lang(array('string' => 'A coming booking will be cancelled: {var:1}', 'vars' => array(implode(' · ', array_filter(array(pg_booking_agenda_time($booking['start_at'], true), $booking['service'], $booking['staff'], (string) ($booking['deposit']['text'] ?? '')), 'strlen')))));
    }

    if (array_filter(array_column((array) ($gathered['bookings'] ?? array()), 'deposit'))) {
        $lines[] = pg_privacy_erase_deposit_words();
    }

    if (!empty($gathered['coming'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_public_addresses.php');

        foreach ($gathered['coming'] as $row) {
            $lines[] = lang(array('string' => 'Still to come: {var:1}', 'vars' => array($row['text'] . ' · ' . pg_format_number((int) $row['count'], 0) . ' · ' . pg_privacy_coming_label($row['kind']))));
        }

        $lines[] = pg_privacy_coming_words();
    }

    return $lines ? '<p class="pg-text-meta mt-3 mb-0">' . implode('<br>', array_map('h', $lines)) . '</p>' : '';
}

/**
 * A label and value list of the gather step.
 *
 * @param array $list  name => rows
 * @param array $cut   names of sections with more rows than that
 * @return string
 */
function _pg_privacy_request_gather_kv(array $list, array $cut = array())
{
    $html = '<dl class="pg-kv mb-5">';

    foreach ($list as $label => $rows) {
        $html .= '<dt>' . h($label) . '</dt><dd>' . h(pg_privacy_request_rows_text($rows, isset($cut[$label]))) . '</dd>';
    }

    return $html . '</dl>';
}

/**
 * How the address of a request sent from My Account is known. Pure.
 *
 * @param array       $request  email
 * @param string      $created  the status its first audit line gives, '' for none
 * @param string|null $email    the account's address now, null when it is gone
 * @param bool        $proven   the account's address is proven
 * @return string  link (its own proof link was opened), proven or unproven
 *                 (the account's address), changed (the account has another
 *                 address now, or is gone)
 */
function pg_privacy_request_account_proof_kind(array $request, $created, $email, $proven)
{
    if ($created === 'unproven') {
        return 'link';
    }

    if (($email === null) || (pg_privacy_normalize_email($email) !== pg_privacy_normalize_email($request['email'] ?? ''))) {
        return 'changed';
    }

    return $proven ? 'proven' : 'unproven';
}

/**
 * How a request's address is known, for pg_privacy_request_source_text().
 *
 * @param array $request
 * @return string  '' for a request that did not come from My Account
 */
function pg_privacy_request_account_proof(array $request)
{
    if (($request['source'] ?? '') !== 'account') {
        return '';
    }

    $first = pg_schema_has('audit_log') ? json_decode((string) db_value(
        "SELECT after_json FROM audit_log
        WHERE (entity_type = 'privacy_request') AND (entity_id = '" . (int) $request['id'] . "') AND (action = 'create')
        ORDER BY id LIMIT 1"), true) : null;
    $user_id = (int) ($request['user_id'] ?? 0);
    $user = ($user_id > 0) ? db_item("SELECT user_email FROM user WHERE user_id = '" . $user_id . "'") : null;
    $email = is_array($user) ? (string) $user['user_email'] : null;

    return pg_privacy_request_account_proof_kind(
        $request,
        is_array($first) ? (string) ($first['status'] ?? '') : '',
        $email,
        pg_proven_email_address($user_id, $email) !== '');
}

/**
 * How a request's address came, by where the request came from: the fact
 * on the request ('address') and the hint beside I checked who asks
 * ('hint', '' when the step's line says it). Pure.
 *
 * @param string $source
 * @param string $text   'address' or 'hint'
 * @param string $proof  pg_privacy_request_account_proof()
 * @return string
 */
function pg_privacy_request_source_text($source, $text, $proof = '')
{
    if (($source === 'account') && ($proof !== '') && ($proof !== 'link')) {
        $texts = array(
            'proven'   => array(lang('The account\'s address is proven'), lang('The account\'s address is proven. Ask for more only when the request is about somebody else.')),
            'unproven' => array(lang('The account\'s address was not proven'), lang('The account\'s address was not proven: check who asks before you answer.')),
            'changed'  => array(lang('The account no longer has this address'), lang('The account no longer has this address: check who asks before you answer.')),
        );

        return $texts[$proof][($text === 'address') ? 0 : 1] ?? '';
    }

    if ($source === 'staff') {
        // Step 1's own line says it already: no note under the box.
        return ($text === 'address') ? lang('Typed in by staff') : '';
    }

    if ($source === 'marketplace') {
        return ($text === 'address') ? lang('From the buyer\'s order or contact card') : lang('eBay sent this when its member closed their eBay account; the message says which orders here are theirs, if any. Erase what the orders no longer need.');
    }

    if ($source === 'api') {
        return ($text === 'address') ? lang('Sent by an application, not proven') : lang('An application sent this request. Nobody here checked who asks: check before you answer.');
    }

    return ($text === 'address') ? lang('Proven by its link') : lang('The address was proven by its link. Ask for more only when the request is about somebody else.');
}

/**
 * A text's mark, the same whichever line ends a browser sends it with. Pure.
 *
 * @param string $text
 * @return string
 */
function pg_privacy_request_text_mark($text)
{
    return sha1(trim(str_replace(array("\r\n", "\r"), "\n", (string) $text)));
}

/**
 * The box the answer is written in: the kind's text in the person's
 * language, with the gathered lists named in it, and under it which
 * language that is when it is not the panel's.
 *
 * @param array      $request
 * @param array|null $gathered  pg_privacy_request_gather()
 * @param string     $draft     the answer of a send that failed, '' for none
 * @param string     $language  pg_privacy_request_language()
 * @return string
 */
function pg_privacy_request_answer_box(array $request, $gathered, $draft, $language)
{
    $made = pg_tr_hold_language($language, function () use ($request, $gathered) {
        $lists = is_array($gathered) ? (array) $gathered['lists'] : array();

        if (isset($gathered['raw'])) {
            $lists = pg_privacy_request_gather_lists($gathered['mode'], $gathered['raw'], (int) ($gathered['own'] ?? 0));
        }

        // Where nothing was found, whatever was left out counts: the letter
        // never says that the site keeps nothing while the page says it may.
        $left = (int) ($gathered['accounts_left'] ?? 0);
        $left = (($left === 0) && !array_filter($lists) && pg_privacy_request_unsure($gathered)) ? 1 : $left;

        return pg_privacy_request_answer_text((string) $request['kind'], (string) $request['name'], pg_privacy_request_site(), $lists, $left);
    });
    $text = ((string) $draft !== '') ? (string) $draft : $made;

    // The software's words stay English in a site language that has no wording
    // of its own: the box and the line under it name what is written there.
    $written = pg_lang_map($language) ? $language : 'en';
    $attributes = pg_guest_page_html_attrs($written);
    $note = '';

    if ($written !== (string) lang(array('info' => ''))) {
        $note = '<div class="form-text" id="privacy_request_answer_language">' . h(lang(array('string' => 'The e-mail goes out in this language: {var:1}. Write your changes in it.', 'vars' => array(pg_tr_language_label($written))))) . '</div>';
    }

    return '<label class="visually-hidden" for="privacy_request_answer">' . h(lang('The answer')) . '</label>'
        . '<textarea class="pg-input" id="privacy_request_answer" name="answer" rows="12"' . $attributes . (($note !== '') ? ' aria-describedby="privacy_request_answer_language"' : '') . '>' . h($text) . '</textarea>'
        . '<input type="hidden" name="answer_made" value="' . h(pg_privacy_request_text_mark($made)) . '">' . $note;
}

/**
 * The erasure under way of the request gathered, null when none has begun.
 * Pure.
 *
 * @param array|null $gathered  pg_privacy_request_gather()
 * @return stdClass|null
 */
function pg_privacy_request_begun($gathered)
{
    return (is_array($gathered) && isset($gathered['work']) && ($gathered['work']->id !== '')) ? $gathered['work'] : null;
}

/**
 * The Answer tab, "Prepare the answer": four numbered steps, one open at a
 * time (check who asks, gather, write the answer, send). The send button is
 * the drawer's foot. A closed request shows the answer sent, read-only.
 *
 * @param array      $request
 * @param array|null $gathered  pg_privacy_request_gather(), null when not run
 * @param string     $draft     the answer of a send that failed, '' for none
 * @return string
 */
function pg_privacy_request_answer_pane(array $request, $gathered, $draft = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

    if ($request['status'] !== 'open') {
        return ((string) $request['answer'] !== '')
            ? '<h6 class="pg-title-status">' . h(lang('The answer sent')) . '</h6><p class="pg-text-2 text-break" dir="auto">' . nl2br(h((string) $request['answer'])) . '</p>'
            : '<p class="pg-text-2">' . h(lang('No answer was sent.')) . '</p>';
    }

    $state = pg_privacy_request_answer_steps($request, $gathered);
    $erase = (pg_privacy_request_gather_mode((string) $request['kind']) === 'erase');
    $lists = is_array($gathered) ? (array) $gathered['lists'] : array();
    $first = lang('Check who asks first.');
    $nothing = pg_privacy_request_unsure($gathered) ? lang('Nothing was found that is surely this person\'s.') : lang('Nothing of this person was found.');
    $work = pg_privacy_request_begun($gathered);

    // Whoever finishes the erasure sends what was written.
    if (($draft === '') && ($work !== null)) {
        $draft = (string) $request['answer'];
    }

    // 1. Who asks.
    $hint = pg_privacy_request_source_text((string) $request['source'], 'hint', pg_privacy_request_account_proof($request));
    $check = '<div class="form-field mb-4"><div class="d-flex align-items-center gap-3"><input type="checkbox" class="pg-checkbox" id="privacy_request_verified" name="verified" value="1"' . (((int) $request['verified_at'] > 0) ? ' checked' : '') . '><label class="pg-text-2" for="privacy_request_verified">' . h(lang('I checked who asks')) . '</label></div>'
        . (($hint !== '') ? '<div class="form-text">' . h($hint) . '</div>' : '') . '</div>'
        . '<button type="submit" name="action" value="save" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Save')) . '</button>';

    // 2. Gather.
    $problems = array(
        'refused' => lang('Your role may not see this person\'s data: someone with a higher role answers this request.'),
        'self'    => lang('This request is about your own account: another manager answers it.'),
    );

    // Several people share the address: the ticks, and again beside what
    // was gathered for them, so that they can be changed.
    $people = '';

    if (is_array($gathered) && !empty($gathered['people']) && !isset($problems[$gathered['status']])) {
        $people = '<div class="mb-5">' . pg_privacy_people_fields($gathered['people'], $gathered['choice']['people'] ?? null, !empty($gathered['choice']['address_only']), 'privacy_request')
            . '<button type="submit" name="action" value="people" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Show their records')) . '</button></div>';
    }

    $left = pg_privacy_address_left_text(is_array($gathered) ? (int) ($gathered['left'] ?? 0) : 0);
    $left = ($left !== '') ? '<div class="alert theme-warning small py-3">' . h($left) . '</div>' : '';

    // Said on both steps: the gather step is folded once it is done.
    $merged = (is_array($gathered) && (($gathered['merged'] ?? '') !== '')) ? '<div class="alert theme-info small py-3">' . h($gathered['merged']) . '</div>' : '';
    $left = $merged . $left;

    if (is_array($gathered) && !empty($gathered['accounts_left'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_accounts.php');
        $left .= '<div class="alert theme-warning small py-3">' . h(pg_privacy_accounts_left_text($gathered['accounts_left'])) . '</div>';
    }

    if (is_array($gathered) && !empty($gathered['old_left'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
        $left .= '<div class="alert theme-warning small py-3">' . h(pg_privacy_old_left_text($gathered['old_left'])) . '</div>';
    }

    // An erasure under way, and the sections that cannot run: said where the
    // answer is written, as the gather step is folded by then.
    $left = (($work !== null) ? '<div class="alert theme-warning small py-3">' . h(pg_privacy_erase_left_text($work) . ' ' . pg_privacy_request_answer_state($work)) . '</div>' : '')
        . pg_privacy_erase_cannot_html(is_array($gathered) && isset($gathered['work']) ? $gathered['work']->cannot : array(), 'small py-3') . $left;
    $number = is_array($gathered) ? ($gathered['people']['number'] ?? null) : null;

    // Said where the answer is written: the tick is in the folded step.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_numbers.php');

    if (is_array($number) && !$number['ticked']) {
        $left .= '<div class="alert theme-warning small py-3">' . h(pg_privacy_number_text($number) . ' ' . lang('Left out unless it is ticked under Gather.')) . '</div>';
    }

    $former = is_array($gathered) ? ($gathered['people']['former'] ?? null) : null;

    if (is_array($former) && !$former['ticked']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_former.php');
        $left .= '<div class="alert theme-warning small py-3">' . h(pg_privacy_former_text($former) . ' ' . lang('Left out unless it is ticked under Gather.')) . '</div>';
    }

    $left .= (is_array($gathered) && !empty($gathered['former_others'])) ? '<div class="alert theme-warning small py-3">' . h($gathered['former_others']) . '</div>' : '';
    $named = pg_privacy_number_named_text(is_array($gathered) ? (int) ($gathered['number_named'] ?? 0) : 0);
    $left .= ($named !== '') ? '<div class="alert theme-warning small py-3">' . h($named) . '</div>' : '';
    $left .= (is_array($gathered) && !empty($gathered['number_talks'])) ? '<div class="alert theme-warning small py-3">' . h($gathered['number_talks']) . '</div>' : '';

    // The submissions of a staff account that only the reader can place, said
    // where the answer is written: the gather step is folded by then.
    if (is_array($gathered) && !empty($gathered['unsure_forms'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_forms.php');
        $left .= '<div class="alert theme-warning small py-3">' . pg_privacy_unsure_forms_html($gathered['unsure_forms'], $erase ? 'erase' : 'export', time()) . '</div>';
    }

    // Where the name may still stand after "Erase and send"; the audit
    // trail's line of the erasure keeps the same list.
    if (is_array($gathered) && !empty($gathered['names_left'])) {
        $left .= '<div class="card overflow-hidden mb-5"><div class="card-header bg-reset border-0 pg-title-section">' . h(lang('Where the name may still stand')) . '</div>' . $gathered['names_left'] . '</div>';
    }

    // The Workspace conversation, which the erasure keeps.
    if (is_array($gathered) && !empty($gathered['ws_places'])) {
        $left .= '<div class="card overflow-hidden mb-5"><div class="card-header bg-reset border-0 pg-title-section">' . h(lang('What stays in the Workspace')) . '</div>' . $gathered['ws_places'] . '</div>';
    }

    // Other people's orders that went to the person, to tick before sending.
    if (is_array($gathered) && !empty($gathered['gifts'])) {
        $left .= '<div class="card overflow-hidden mb-5"><div class="card-header bg-reset border-0 pg-title-section">' . h(lang('Other people\'s orders sent to this person')) . '</div>' . $gathered['gifts'] . '</div>';
    }

    // So are the places that carry the address.
    $left .= is_array($gathered) ? (string) ($gathered['places'] ?? '') : '';

    // Said while "Erase and send" still erases somebody.
    if ($erase && is_array($gathered) && ($gathered['status'] === 'ok') && (($work === null) || !pg_privacy_erase_answer_left($work))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_webhook_queue.php');
        $left .= pg_privacy_webhook_not_told_html();
    }

    if (!is_array($gathered)) {
        $gather = '<p class="pg-text-2 mb-0">' . h($first) . '</p>';
    } elseif ($gathered['status'] === 'choose') {
        $gather = '';
    } elseif ($gathered['status'] === 'request') {
        // Another open request of the person holds the erasure: it is
        // answered first; this one can still be refused.
        $gather = '<div class="alert theme-warning small py-3 mb-0">' . h(lang('This person has another open privacy request. Answer or refuse it first, then erase.'))
            . pg_privacy_request_open_links((array) ($gathered['requests'] ?? array()), time()) . '</div>';
    } elseif ($gathered['status'] === 'link') {
        // The copy just sent has not been downloaded: erasing would withdraw
        // its link. The hold ends with the download, the link's end or
        // "Withdraw the link"; this request can still be refused.
        $gather = '<div class="alert theme-warning small py-3 mb-0">' . h(lang('The person has not downloaded the copy of their data sent to them yet. Erasing waits until it is downloaded, the link ends or the link is withdrawn.'))
            . pg_privacy_request_link_links((array) ($gathered['links'] ?? array()), time()) . '</div>';
    } elseif ($gathered['status'] === 'invoice') {
        // The order is invoiced or cancelled first; this request can still
        // be refused.
        $gather = '<div class="alert theme-warning small py-3 mb-0">' . h(pg_privacy_erase_invoice_text((array) ($gathered['to_invoice'] ?? array()))) . '</div>';
    } elseif (isset($problems[$gathered['status']])) {
        $gather = '<div class="alert theme-warning small py-3 mb-0">' . h($problems[$gathered['status']]) . '</div>';
    } elseif ($gathered['status'] === 'address') {
        // The erasure did not look: it needs the address to go on.
        $gather = '<div class="alert theme-warning small py-3">' . h(lang('Type the person\'s e-mail address again to finish it: the address itself is not kept.')) . '</div>'
            . '<a class="pg-button pg-button-quiet pg-button-sm" href="privacy_erase.php' . (($work !== null) ? '?unfinished=' . h(rawurlencode($work->id)) : '') . '"><i class="bi bi-person-x" aria-hidden="true"></i>' . h(lang('Personal data erasure')) . '</a>';
    } elseif ($erase) {
        $cannot = pg_privacy_erase_cannot_html(isset($gathered['work']) ? $gathered['work']->cannot : array(), 'small py-3 mb-0');
        $gather = (!empty($lists['deleted']) ? '<h6 class="pg-title-status">' . h(lang('What is erased')) . '</h6>' . _pg_privacy_request_gather_kv($lists['deleted']) : '')
            . (!empty($lists['kept']) ? '<h6 class="pg-title-status">' . h(lang('What the law keeps, with the personal fields replaced')) . '</h6>' . _pg_privacy_request_gather_kv($lists['kept']) : '')
            . (!empty($lists['shared']) ? '<h6 class="pg-title-status">' . h(lang('What stays for other people, with the personal fields replaced')) . '</h6>' . _pg_privacy_request_gather_kv($lists['shared']) : '')
            . (!empty($lists['answered']) ? '<h6 class="pg-title-status">' . h(lang('What stays with other people\'s answers, without the person\'s name, texts and files')) . '</h6>' . _pg_privacy_request_gather_kv($lists['answered']) : '')
            . _pg_privacy_request_gather_notes($gathered)
            . ((empty($lists['deleted']) && empty($lists['kept']) && empty($lists['shared']) && empty($lists['answered'])) ? (($cannot !== '') ? $cannot : '<p class="pg-text-2 mb-0">' . h($nothing) . '</p>') : '');
    } else {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');
        $contact_id = pg_privacy_request_contact($request);
        $ids = ($contact_id > 0) ? 'contact_id=' . $contact_id : (((int) $request['user_id'] > 0) ? 'user_id=' . (int) $request['user_id'] : '');
        $gather = (!empty($lists['found']) ? _pg_privacy_request_gather_kv($lists['found'], $lists['cut'] ?? array()) : '<p class="pg-text-2">' . h($nothing) . '</p>')
            . (($ids !== '') ? '<a class="pg-button pg-button-quiet pg-button-sm" href="privacy_export.php?' . $ids . '"><i class="bi bi-download" aria-hidden="true"></i>' . h(lang('Personal data export')) . '</a>' : '');
    }

    $gather = $merged . $people . $gather;

    // Done and folded, the gather says on its line what it found.
    $found = pg_privacy_request_gather_line($gathered);

    // 3. The answer, from the kind's text in the person's language.
    $write = $state['can_send']
        ? $left . pg_privacy_request_answer_box($request, $gathered, $draft, pg_privacy_request_language($request))
        : '<p class="pg-text-2 mb-0">' . h($first) . '</p>';

    // 4. Where it goes.
    $send = '<dl class="pg-kv mb-0"><dt>' . h(lang('To')) . '</dt><dd>' . h(pg_privacy_shown_address($request['email'], 'words')) . '</dd>'
        . ($erase ? '<dt>' . h(lang('Before it')) . '</dt><dd>' . h(lang('The person\'s data is erased')) . '</dd>' : '')
        . '<dt>' . h(lang('Then')) . '</dt><dd>' . h(lang('The request is closed')) . '</dd>'
        . ((($request['kind'] === 'information') && !empty($lists['found'])) ? '<dt>' . h(lang('The data')) . '</dt><dd>' . h(lang('A download link valid 7 days, under the answer; no attachment')) . '</dd>' : '')
        . '</dl>';

    return pg_privacy_request_answer_stepper($state['steps'], $state['open'], array(
        'check'  => array('title' => lang('Check who asks'), 'line' => lang('Make sure the request comes from the person whose data it is.'), 'body' => $check),
        'gather' => array('title' => lang('Gather'), 'line' => ($found !== '') ? $found : ($erase ? lang('What erasing this person removes. Nothing is erased yet.') : lang('What the site keeps about this person.')), 'body' => $gather),
        'write'  => array('title' => lang('Write the answer'), 'line' => lang('The e-mail from the kind\'s text; change it as needed.'), 'body' => $write),
        'send'   => array('title' => lang('Send'), 'line' => $erase ? lang('The data is erased first; the e-mail goes when every section is done.') : lang('The answer goes by e-mail and is kept with the request.'), 'body' => $send),
    ));
}

/**
 * Remove the requests never proven past their 7 days.
 *
 * @param int|null $now
 * @return int  rows removed
 */
function pg_privacy_requests_sweep($now = null)
{
    if (!pg_privacy_requests_ready()) {
        return 0;
    }

    $now = ($now === null) ? time() : (int) $now;

    return (db(pg_privacy_request_sweep_query($now, pg_privacy_request_limits()['batch'])) === false) ? 0 : max(0, (int) mysqli_affected_rows(db::$con));
}

/**
 * Tell the panel at 7 and 2 days left: a bell line for managers and up, and
 * an e-mail to who handles the request or, with nobody or with somebody who
 * can no longer open it, the site's address.
 *
 * @param int|null $now
 * @return int  reminders sent
 */
function pg_privacy_requests_remind($now = null)
{
    if (!pg_privacy_requests_ready()) {
        return 0;
    }

    $now = ($now === null) ? time() : (int) $now;
    $limits = pg_privacy_request_limits();
    $rows = db_items("SELECT r.id, r.kind, r.status, r.received_at, r.due_at, r.reminded, u.user_email
        FROM privacy_requests r
        LEFT JOIN user u ON (r.assigned_user_id > 0) AND (u.user_id = r.assigned_user_id) AND " . pg_privacy_request_handler_where('u') . "
        WHERE " . pg_privacy_request_remind_where($now) . "
        LIMIT 100");
    $sent = 0;

    foreach ($rows as $row) {
        $stage = pg_privacy_request_reminder_stage($row, $now);

        if ($stage === 0) {
            continue;
        }

        db(pg_privacy_request_remind_claim_query($row['id'], $row['reminded'], $stage));

        if (mysqli_affected_rows(db::$con) !== 1) {
            continue;
        }

        $left = pg_privacy_request_days_left($row['due_at'], $now);

        create_notification(array('action' => 'privacy_request', 'type' => 'warning', 'title' => (string) (int) $row['id'], 'order_total' => (string) max(0, $left), 'user' => 'system'));

        $to = (trim((string) ($row['user_email'] ?? '')) !== '') ? (string) $row['user_email'] : (defined('EMAIL_ADDRESS') ? (string) EMAIL_ADDRESS : '');

        if ($to !== '') {
            $line = pg_privacy_request_reminder_line($left);

            email(array(
                'to'                 => $to,
                'from_name'          => ORGANIZATION_NAME,
                'from_email_address' => EMAIL_ADDRESS,
                'subject'            => $line,
                'format'             => 'plain_text',
                'body'               => $line . "\n\n" . URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/privacy_centre.php?view=requests&request=' . (int) $row['id'],
                'type'               => 'system',
                'queue'              => true,
            ));
        }

        $sent++;
    }

    return $sent;
}

/**
 * The list's columns (P11): the person leads and opens the request.
 *
 * @return array  key => spec of pg_list_table_printed()
 */
function pg_privacy_request_list_columns()
{
    return array(
        'person'   => array('heading' => lang('Person')),
        'kind'     => array('heading' => lang('Kind'), 'card' => true),
        'received' => array('heading' => lang('Received'), 'kind' => 'date'),
        'due'      => array('heading' => lang('Due'), 'kind' => 'badge', 'card' => true),
        'handler'  => array('heading' => lang('Handled by')),
        'status'   => array('heading' => lang('Status'), 'kind' => 'badge', 'card' => true),
        'result'   => array('heading' => lang('Result')),
    );
}

/**
 * The due pill: days left in grey, amber from 7 days, red from 2 and when
 * overdue; a closed request shows nothing.
 *
 * @param array $row
 * @param int   $now
 * @return string  markup
 */
function pg_privacy_request_due_pill(array $row, $now)
{
    if ($row['status'] !== 'open') {
        return '';
    }

    $left = pg_privacy_request_days_left($row['due_at'], $now);
    $text = ($left < 0) ? lang(array('string' => '{var:1} days overdue', 'vars' => array(-$left))) : lang(array('string' => '{var:1} days left', 'vars' => array($left)));

    return '<span class="pg-pill pg-tone-' . pg_privacy_request_due_tone($left) . '">' . h($text) . '</span>';
}

/**
 * One row of the list.
 *
 * @param array $row     a row of pg_privacy_requests_list()
 * @param array $labels  pg_privacy_request_labels()
 * @param int   $now
 * @param stdClass[] $works  pg_privacy_erase_left_works()
 * @return array  key => pg_list_cell()
 */
function pg_privacy_request_list_cells(array $row, array $labels, $now, $works = array())
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

    $begun = pg_privacy_erase_left_answering((int) $row['id'], $works);
    $unanswered = ($begun !== null) && pg_privacy_erase_answer_left($begun);
    $id = (int) $row['id'];
    $row = pg_privacy_request_held($row, $works);
    $person = ($row['name'] !== '') ? $row['name'] : pg_privacy_shown_address($row['email'], 'words');
    $tones = array('open' => 'blue', 'answered' => 'teal', 'refused' => 'rose');

    return array(
        'person'   => pg_list_cell('<a href="privacy_centre.php?view=requests&amp;request=' . $id . '">' . h($person) . '</a>' . ((($row['name'] !== '') && ($row['email'] !== '')) ? '<div class="pg-text-meta">' . h(pg_privacy_shown_address($row['email'], 'words')) . '</div>' : '')),
        'kind'     => pg_list_cell(h($labels['kinds'][$row['kind']] ?? $row['kind'])),
        'received' => pg_list_table_when_cell((int) $row['received_at']),
        'due'      => pg_list_cell(pg_privacy_request_due_pill($row, $now), 'align-middle', array('data-pg-sort-value' => (int) $row['due_at'])),
        'handler'  => pg_list_cell(h((string) ($row['assigned_name'] ?? ''))),
        'status'   => pg_list_cell(($begun !== null)
            ? '<span class="pg-pill pg-tone-amber">' . h($unanswered ? lang('Answer not sent') : lang('Erasure not finished')) . '</span>' . (($begun->failed && !$unanswered) ? '<div class="pg-text-meta">' . h(pg_privacy_erase_section_names($begun->failed)) . '</div>' : '')
            : '<span class="pg-pill pg-tone-' . ($tones[$row['status']] ?? 'gray') . '">' . h($labels['statuses'][$row['status']] ?? $row['status']) . '</span>'),
        'result'   => pg_list_cell(h($labels['results'][$row['result']] ?? '')),
    );
}

/**
 * The request list's filter segments: Open, Answered, All. The ending
 * requests (the "end within 7 days" link) are open ones: Open stays current.
 * Pure but for lang().
 *
 * @param string $filter  open | ending | answered | all
 * @return string  markup
 */
function pg_privacy_request_filters($filter)
{
    $current = ($filter === 'ending') ? 'open' : $filter;
    $html = '<nav class="pg-seg" aria-label="' . h(lang('Filter')) . '">';

    foreach (array('open' => lang('Open'), 'answered' => lang('Answered'), 'all' => lang('All')) as $key => $label) {
        $active = ($key === $current);
        $html .= '<a class="pg-seg-item' . ($active ? ' is-active' : '') . '" href="privacy_centre.php?view=requests&amp;filter=' . $key . '"' . ($active ? ' aria-current="true"' : '') . '>' . h($label) . '</a>';
    }

    return $html . '</nav>';
}

/**
 * Who handled a closed request: the user name, a dash when nobody was
 * assigned or the account is gone. Pure.
 *
 * @param string|null $name
 * @return string
 */
function pg_privacy_request_handler_text($name)
{
    return (is_string($name) && ($name !== '')) ? $name : '–';
}

/**
 * The Privacy centre's views as link segments: Data inventory, Retention
 * rules, and Data requests with the count of open requests.
 *
 * @param string $active  inventory | rules | requests
 * @param int    $open
 * @return string  markup
 */
function pg_privacy_centre_views($active, $open)
{
    $views = array(
        'inventory' => array(lang('Data inventory'), 'privacy_centre.php'),
        'rules'     => array(lang('Retention rules'), 'privacy_centre.php?view=rules'),
        // Not the shared "Requests" (the bell's, Cloudflare's): a privacy
        // request has a word of its own.
        'requests'  => array(lang('Data requests'), 'privacy_centre.php?view=requests'),
    );
    $html = '<nav class="pg-seg pg-seg-wrap mb-5" aria-label="' . h(lang('Privacy centre')) . '">';

    foreach ($views as $key => $view) {
        $html .= '<a class="pg-seg-item' . (($key === $active) ? ' is-active' : '') . '" href="' . h($view[1]) . '"' . (($key === $active) ? ' aria-current="page"' : '') . '>' . h($view[0])
            . ((($key === 'requests') && ($open > 0)) ? '<span class="pg-seg-count">' . pg_format_number($open, 0) . '</span>' : '') . '</a>';
    }

    return $html . '</nav>';
}

/**
 * What a send or a refusal that failed keeps for the drawer that comes back:
 * the answer and the reason staff wrote. An answer nobody changed is not kept:
 * it is prepared again, from the records of the people ticked by then. Pure.
 *
 * @param int   $id     the request
 * @param array $input  answer, answer_made, reason (the post)
 * @return array|null  id, answer, reason; null without a request
 */
function pg_privacy_request_draft($id, array $input)
{
    if ((int) $id <= 0) {
        return null;
    }

    $text = function ($key) use ($input) {
        return (isset($input[$key]) && is_string($input[$key])) ? mb_substr($input[$key], 0, 60000, 'UTF-8') : '';
    };

    $answer = $text('answer');

    if (($answer !== '') && ($text('answer_made') === pg_privacy_request_text_mark($answer))) {
        $answer = '';
    }

    return array('id' => (int) $id, 'answer' => $answer, 'reason' => $text('reason'));
}

/**
 * A request's drawer, and the drawer that adds one: Bootstrap 6's drawer
 * built as Application Access' #api_new, opened through pgUI.
 *
 * @param string $id
 * @param string $head   markup under the title (a line, a pill)
 * @param string $title
 * @param string $body   the form's fields and panes
 * @param string $foot   the buttons
 * @param string $tabs   the tab strip, '' for none
 * @param bool   $open      opened with the screen
 * @param string $messages  the screen's errors and notices (markup): a drawer
 *                          opened with the screen covers the page's own
 * @return string
 */
function _pg_privacy_request_drawer_frame($id, $title, $head, $tabs, $body, $foot, $open, $messages = '')
{
    return '
    <dialog class="drawer drawer-end" id="' . h($id) . '" aria-labelledby="' . h($id) . '_title" style="width:min(480px,100%);--pg-drawer-height:88vh"' . ($open ? ' data-open="1"' : '') . '>
        <form method="post" action="privacy_centre.php?view=requests" class="d-flex flex-column h-100">
            ' . get_token_field() . '<input type="hidden" name="view" value="requests">
            <div class="drawer-header">
                <div class="flex-grow-1 min-w-0">
                    <h5 class="drawer-title mb-0" id="' . h($id) . '_title">' . h($title) . '</h5>
                    <p class="small fg-2 mb-0 mt-1 d-flex align-items-center gap-3">' . $head . '</p>
                </div>
                <button type="button" class="btn-close ms-auto" data-bs-dismiss="drawer" aria-label="' . h(lang('Close')) . '"></button>
            </div>
            ' . (($tabs !== '') ? '<div class="pg-sm-drawer-bar">' . $tabs . '</div>' : '') . '
            <div class="drawer-body flex-grow-1 overflow-auto">' . $messages . $body . '</div>
            <div class="drawer-footer d-flex align-items-center gap-3">' . $foot . '</div>
        </form>
    </dialog>';
}

/**
 * A labelled field of a drawer.
 *
 * @param string $id
 * @param string $label
 * @param string $control  markup
 * @param string $help
 * @return string
 */
function _pg_privacy_request_field($id, $label, $control, $help = '')
{
    return '<div class="form-field mb-5"><label class="form-label pg-field-label" for="' . h($id) . '">' . h($label) . '</label>' . $control
        . (($help !== '') ? '<div class="form-text">' . h($help) . '</div>' : '') . '</div>';
}

/**
 * The drawer that adds a request typed in by staff.
 *
 * @param bool   $open
 * @param string $messages  the screen's errors and notices when it opens
 * @return string
 */
function pg_privacy_request_add_drawer($open, $messages = '')
{
    $kinds = '';

    foreach (pg_privacy_request_labels()['kinds'] as $key => $label) {
        $kinds .= '<option value="' . h($key) . '">' . h($label) . '</option>';
    }

    $body = '<input type="hidden" name="action" value="add">'
        . _pg_privacy_request_field('privacy_request_add_kind', lang('Kind'), '<select class="pg-input" id="privacy_request_add_kind" name="kind">' . $kinds . '</select>')
        . _pg_privacy_request_field('privacy_request_add_email', lang('E-mail address'), '<input type="email" class="pg-input" id="privacy_request_add_email" name="email" maxlength="100" required>', lang('The answer goes to this address.'))
        . _pg_privacy_request_field('privacy_request_add_received', lang('Received on'), '<input type="date" data-pg-date class="pg-input" id="privacy_request_add_received" name="received_on" value="' . h(date('Y-m-d')) . '" max="' . h(date('Y-m-d')) . '" required>', lang('The day the request came; its 30 days start then.'))
        . _pg_privacy_request_field('privacy_request_add_name', lang('Name'), '<input type="text" class="pg-input" id="privacy_request_add_name" name="name" maxlength="100">')
        . _pg_privacy_request_field('privacy_request_add_message', lang('What the person asks'), '<textarea class="pg-input" id="privacy_request_add_message" name="message" rows="5"></textarea>');

    $foot = '<span class="flex-grow-1"></span>'
        . '<button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="drawer">' . h(lang('Cancel')) . '</button>'
        . '<button type="submit" class="pg-button pg-button-fill">' . h(lang('Add')) . '</button>';

    return _pg_privacy_request_drawer_frame('privacy_request_add', lang('Add a request'), h(lang('A request that came by e-mail, phone or post.')), '', $body, $foot, $open, $open ? $messages : '');
}

/**
 * A request's drawer: the person, the kind and the due pill; tabs Request,
 * Answer and History. The Request and History tabs end in Refuse, Cancel
 * and Save; the Answer tab in Cancel and Send the answer (Erase and send for
 * an erasure). A closed request shows its fields and the answer sent as
 * plain text with Close only.
 *
 * @param array      $request
 * @param array      $labels    pg_privacy_request_labels()
 * @param int        $now
 * @param string     $tab       request | answer | history: the tab shown
 * @param array|null $gathered  pg_privacy_request_gather(), null when not run
 * @param array|null $draft     pg_privacy_request_draft() of a send or a
 *                              refusal that failed, null for none
 * @param string     $messages  the screen's errors and notices (markup)
 * @return string
 */
function pg_privacy_request_drawer(array $request, array $labels, $now, $tab = 'request', $gathered = null, $draft = null, $messages = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_erase_state.php');

    $draft = (is_array($draft) && ((int) ($draft['id'] ?? 0) === (int) $request['id'])) ? $draft : array('answer' => '', 'reason' => '');

    $id = (int) $request['id'];
    $open = ($request['status'] === 'open');
    // Who handled it, whatever their role is now.
    $handler = ((int) $request['assigned_user_id'] > 0) ? db_value("SELECT user_username FROM user WHERE user_id = '" . (int) $request['assigned_user_id'] . "'") : '';

    $time = function ($at) {
        return ((int) $at > 0) ? h(get_absolute_time(array('timestamp' => (int) $at, 'format' => 'plain_text'))) : '–';
    };

    // Of a person already erased the drawer says no name and no address but
    // where the answer goes.
    $works = pg_privacy_erase_left_works();
    $shown = pg_privacy_request_held($request, $works);
    $work = pg_privacy_erase_left_answering($id, $works);

    $facts = '<dl class="pg-kv mb-5">'
        . '<dt>' . h(lang('E-mail address')) . '</dt><dd>' . h(($shown !== $request) ? lang('Kept only to send the answer') : pg_privacy_shown_address($request['email'], 'words')) . '</dd>'
        . '<dt>' . h(lang('Came from')) . '</dt><dd>' . h($labels['sources'][$request['source']] ?? $request['source']) . '</dd>'
        . '<dt>' . h(lang('Proof of the address')) . '</dt><dd>' . h(pg_privacy_request_source_text((string) $request['source'], 'address', pg_privacy_request_account_proof($request))) . '</dd>'
        . '<dt>' . h(lang('Who asks')) . '</dt><dd>' . h(((int) $request['verified_at'] > 0) ? lang('Checked') : lang('Not checked yet')) . '</dd>'
        . '<dt>' . h(lang('Received')) . '</dt><dd>' . $time($request['received_at']) . '</dd>'
        . '<dt>' . h(lang('Status')) . '</dt><dd>' . h($labels['statuses'][$request['status']] ?? $request['status']) . '</dd>'
        . ($open ? '' : '<dt>' . h(lang('Handled by')) . '</dt><dd>' . h(pg_privacy_request_handler_text($handler)) . '</dd>'
            . '<dt>' . h(lang('Result')) . '</dt><dd>' . h($labels['results'][$request['result']] ?? '') . ' · ' . $time($request['closed_at']) . '</dd>')
        . '</dl>'
        . (($shown !== $request) ? '' : '<h6 class="pg-title-status">' . h(lang('What the person asks')) . '</h6><p class="pg-text-2 text-break">' . nl2br(h((string) $request['message'])) . '</p>');

    if ($open) {
        $handlers = '<option value="0">' . h(lang('Nobody yet')) . '</option>';

        foreach (pg_privacy_request_handlers() as $user_id => $username) {
            $handlers .= '<option value="' . $user_id . '"' . (((int) $request['assigned_user_id'] === $user_id) ? ' selected' : '') . '>' . h($username) . '</option>';
        }

        $facts .= _pg_privacy_request_field('privacy_request_handler', lang('Handled by'), '<select class="pg-input" id="privacy_request_handler" name="assigned_user_id">' . $handlers . '</select>', lang('Reminders at 7 and 2 days go to this person.'))
            // An erasure under way is not refused.
            . ((($request['kind'] === 'erasure') && ($work !== null)) ? '' : _pg_privacy_request_field('privacy_request_reason', lang('Why it is refused'), '<textarea class="pg-input" id="privacy_request_reason" name="reason" rows="3">' . h((string) $draft['reason']) . '</textarea>', lang('Only when you refuse: the reason is sent to the person.')));
    }

    // History: the request's audit lines, newest first.
    $history = '';
    $lines = pg_privacy_request_history($id);

    foreach ($lines as $line) {
        $history .= '<div class="pg-list-row is-read"><div class="pg-list-row-main"><div class="pg-list-row-head"><span class="pg-list-row-title">'
            . h(pg_audit_view_labels('action')[$line['action']] ?? $line['action']) . '</span><span class="pg-list-row-time">' . get_relative_time(array('timestamp' => (int) $line['created_at'])) . '</span></div>'
            . '<div class="pg-list-row-text">' . h((string) $line['username']) . '</div></div></div>';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_order_places.php');
    $linked = (!$open && pg_privacy_link_applies($request)) ? pg_privacy_export_find(pg_privacy_request_input($request)) : array();
    $panes = array(
        'request' => array(lang('The request'), $facts),
        'answer'  => array(lang('Answer'), pg_privacy_request_answer_pane($request, $gathered, (string) $draft['answer']) . ($open ? '' : pg_privacy_link_card($request, $lines, $now, $linked['people'] ?? array(), $linked ? pg_privacy_places_linked($linked) : ''))),
        'history' => array(lang('History'), ($history !== '') ? '<div class="pg-look-rows">' . $history . '</div>' : '<p class="pg-text-2">' . h(lang('No step yet.')) . '</p>'),
    );
    $tab = isset($panes[$tab]) ? $tab : 'request';
    $tabs = '<span class="pg-seg" role="tablist" aria-label="' . h(lang('The request')) . '">';
    $body = '<input type="hidden" name="request" value="' . $id . '"><input type="hidden" name="tab" value="' . h($tab) . '">';

    foreach ($panes as $key => $pane) {
        $on = ($key === $tab);
        $tabs .= '<button type="button" class="pg-seg-item" role="tab" id="privacy_request_tab_' . $key . '" aria-selected="' . ($on ? 'true' : 'false') . '" aria-controls="privacy_request_pane_' . $key . '"' . ($on ? '' : ' tabindex="-1"') . '>' . h($pane[0]) . '</button>';
        $body .= '<div role="tabpanel" id="privacy_request_pane_' . $key . '" aria-labelledby="privacy_request_tab_' . $key . '"' . ($on ? '' : ' hidden') . '>' . $pane[1] . '</div>';
    }

    // The foot follows the tab: Save on Request and History, the answer's
    // own button on Answer; the drawer's script swaps them.
    $answer = ($tab === 'answer');
    $steps = pg_privacy_request_answer_steps($request, $gathered);
    $erase = ($request['kind'] === 'erasure');
    $held = is_array($gathered) && in_array($gathered['status'] ?? '', array('request', 'link', 'invoice'), true);
    $begun = $erase && ($work !== null);
    $unanswered = $begun && ($work->request === $id) && pg_privacy_erase_answer_left($work);
    $unreached = $unanswered
        ? '<button type="submit" name="action" value="finish_unsent" class="pg-button pg-button-quiet" data-privacy-foot="answer" data-confirm-content="' . h(lang('Nothing is sent. The address is emptied and the request is closed. This cannot be undone.')) . '"' . ($answer ? '' : ' hidden') . '>' . h(lang('Finish without the answer')) . '</button>'
        : '';
    $warns = $unanswered ? lang('The answer is sent to the address in the request, then the request is closed.') : lang('The person\'s data is erased, then the answer is sent. This cannot be undone.');

    // An erasure under way is finished, no longer refused.
    $foot = $open
        ? ($begun ? '' : '<button type="submit" name="action" value="refuse" class="pg-button pg-button-danger" data-privacy-foot="request" data-confirm-content="' . h(lang('The reason is sent to the person and the request is closed.')) . '"' . ($answer ? ' hidden' : '') . '>' . h(lang('Refuse')) . '</button>')
            . $unreached
            . '<span class="flex-grow-1"></span>'
            . '<button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="drawer">' . h(lang('Cancel')) . '</button>'
            . '<button type="submit" name="action" value="save" class="pg-button pg-button-fill" data-privacy-foot="request"' . ($answer ? ' hidden' : '') . '>' . h(lang('Save')) . '</button>'
            // While another open request, a live link or an order without its
            // invoice holds the erasure,
            // "Erase and send" is not offered: Refuse stays on the Request tab.
            . ($held ? '' : '<button type="submit" name="action" value="send" class="pg-button ' . ($erase ? 'pg-button-danger' : 'pg-button-fill') . '" data-privacy-foot="answer"'
                . ($erase ? ' data-confirm-content="' . h($warns) . '"' : '')
                . ($steps['can_send'] ? '' : ' disabled') . ($answer ? '' : ' hidden') . '>' . h($begun ? ($unanswered ? lang('Send again') : lang('Finish the erasure')) : ($erase ? lang('Erase and send') : lang('Send the answer'))) . '</button>')
        : '<span class="flex-grow-1"></span><button type="button" class="pg-button pg-button-quiet" data-bs-dismiss="drawer">' . h(lang('Close')) . '</button>';

    $person = ($shown['name'] !== '') ? $shown['name'] : pg_privacy_shown_address($shown['email'], 'words');
    $head = h($labels['kinds'][$request['kind']] ?? $request['kind']) . ' ' . pg_privacy_request_due_pill($request, $now);

    return _pg_privacy_request_drawer_frame('privacy_request', $person, $head, $tabs . '</span>', $body, $foot, true, $messages);
}
