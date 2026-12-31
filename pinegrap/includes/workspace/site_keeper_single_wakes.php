<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the single wakes a run of the Site keeper sets for its own
 * duty (the tool set_wake): one row of ws_site_keeper_wakes each. The site
 * writes the duty, the chain's length and whether the note was written after
 * words from outside; the assistant gives the time, what it is about and a
 * note. `living` is 1 while one waits and NULL after, and its unique key
 * lets one wait for a matter. The general job takes each once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes.php');

/** The row of config_text with the limits an administrator changed. */
define('WS_SITE_KEEPER_WAKES_ROW', 'ws_site_keeper_wakes');

/** Characters of a wake's note, and of what it is about. */
define('WS_SITE_KEEPER_WAKE_NOTE', 500);
define('WS_SITE_KEEPER_WAKE_MATTER', 80);

/**
 * What the site's own wake for a run that a ceiling cut is about, and its
 * note. No assistant can name it: a tool's words have no control character.
 */
define('WS_SITE_KEEPER_WAKE_CARRY', "\x1Ecarried on");
define('WS_SITE_KEEPER_WAKE_CARRY_NOTE', 'The site goes on with a run that was cut.');

/** How long overdue a wake may be after a pause, which is also how long its run may take to end; and how long an ended wake is kept, in seconds. */
define('WS_SITE_KEEPER_WAKE_LATE', 86400);
define('WS_SITE_KEEPER_WAKE_KEEP', 90 * 86400);

/**
 * Whether the table is there.
 *
 * @return bool
 */
function ws_site_keeper_wakes_ready()
{
    return pg_schema_has('ws_site_keeper_wakes');
}

/**
 * The limits, each with its default and the range it may be set in: the
 * least minutes and the most days ahead, how many wait at once, and how many
 * single wakes may follow one another before a duty waits for its own time.
 * Pure.
 *
 * @return array name => array(default, least, most)
 */
function ws_site_keeper_wake_ranges()
{
    return array('minutes' => array(5, 5, 1440), 'days' => array(90, 1, 365), 'waiting' => array(20, 1, 200), 'chain' => array(10, 0, 100));
}

/**
 * The limits as they are set. Pure.
 *
 * @param string $stored the row of config_text, '' while nobody set them
 * @return array name => int
 */
function ws_site_keeper_wake_limits($stored)
{
    $set = json_decode((string) $stored, true);
    $out = array();

    foreach (ws_site_keeper_wake_ranges() as $name => $range) {
        $value = (is_array($set) && is_int($set[$name] ?? null)) ? $set[$name] : $range[0];
        $out[$name] = max($range[1], min($range[2], $value));
    }

    return $out;
}

/**
 * Keeps the limits an administrator chose; one not given keeps what it was.
 *
 * @param array|null $viewer
 * @param array      $given
 * @return array ok, error
 */
function ws_site_keeper_wake_limits_save($viewer, $given)
{
    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets up or changes the Site keeper.'));
    }

    $limits = ws_site_keeper_wake_limits(pg_config_text(WS_SITE_KEEPER_WAKES_ROW));

    foreach ($limits as $name => $value) {
        $limits[$name] = is_numeric($given[$name] ?? null) ? (int) $given[$name] : $value;
    }

    $text = (string) json_encode(ws_site_keeper_wake_limits((string) json_encode($limits)));

    return pg_config_text_save(WS_SITE_KEEPER_WAKES_ROW, $text) ? array('ok' => true, 'error' => '') : array('ok' => false, 'error' => lang('The Site keeper could not be saved. Try again.'));
}

/**
 * The tool as a keeper's run is given it. Pure.
 *
 * @param array $limits ws_site_keeper_wake_limits()
 * @return array
 */
function ws_site_keeper_wake_tool($limits)
{
    return array('type' => 'function', 'function' => array(
        'name'        => 'set_wake',
        'description' => 'Wake this duty once more at a time you choose, to look again at one matter (an order that should have shipped by then). Not for the duty\'s own rhythm, which goes on by itself. '
            . 'From ' . $limits['minutes'] . ' minutes to ' . $limits['days'] . ' days ahead; one wake waits for a matter.',
        'parameters'  => array('type' => 'object', 'properties' => (object) array(
            'at'     => array('type' => 'string', 'description' => 'YYYY-MM-DD HH:MM, by the site\'s clock.'),
            'matter' => array('type' => 'string', 'description' => 'What it is about in a few words, the same each time for the same matter ("order 1042 shipped"). Up to ' . WS_SITE_KEEPER_WAKE_MATTER . ' characters.'),
            'note'   => array('type' => 'string', 'description' => 'What that run should look at. Up to ' . WS_SITE_KEEPER_WAKE_NOTE . ' characters; record numbers, no person\'s details.'),
        ), 'required' => array('at', 'matter', 'note')),
    ));
}

/**
 * The key of a matter: the duty and its name with the spaces folded, in
 * lower case, so that the same one written another way is the same. '' for
 * no name. Pure.
 *
 * @param string $duty
 * @param mixed  $name
 * @return string md5
 */
function ws_site_keeper_wake_matter($duty, $name)
{
    $name = is_scalar($name) ? mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $name))) : '';

    return ($name === '') ? '' : md5($duty . "\n" . $name);
}

/**
 * Whether a wake is the site's own, which goes on with a run that was cut
 * (site_keeper_carry_on.php). Pure.
 *
 * @param array $row duty, matter
 * @return bool
 */
function ws_site_keeper_wake_carries($row)
{
    return (string) ($row['matter'] ?? '') === ws_site_keeper_wake_matter((string) ($row['duty'] ?? ''), WS_SITE_KEEPER_WAKE_CARRY);
}

/**
 * The runs (r, of ws_assist_jobs) a single wake made for one matter alone, as
 * a condition: not those that go on with their duty's list
 * (ws_keeper_wake_in_list()).
 *
 * @return string SQL
 */
function ws_site_keeper_wake_apart_sql()
{
    return "(r.start_key LIKE 'wake:%' AND COALESCE(ws_assist_jobs.config, '') NOT LIKE '%\"in_list\":true%')";
}

/**
 * The moment a run asked for, by the site's clock; 0 for what is none. An
 * hour the clock skips becomes the next one. Pure but for the clock's zone.
 *
 * @param mixed $at YYYY-MM-DD HH:MM
 * @return int unix time
 */
function ws_site_keeper_wake_time($at)
{
    if (!is_string($at) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})[ T]([01]\d|2[0-3]):([0-5]\d)\z/', trim($at), $part) || !checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
        return 0;
    }

    return (int) mktime((int) $part[4], (int) $part[5], 0, (int) $part[2], (int) $part[3], (int) $part[1]);
}

/**
 * Sets a wake for the duty whose run asks. What it answers is the
 * assistant's to read, so it is not translated.
 *
 * @param array  $keeper  ws_site_keeper()
 * @param string $duty    the key of the run's own duty, never the assistant's word
 * @param array  $job     ws_assist_jobs: id, run_id
 * @param array  $args    at, matter, note
 * @param bool   $outside the run knows words from outside (ws_outside_words_read())
 * @param int    $now
 * @param bool   $keep    false judges it all, answers the same and writes nothing
 * @return array ok, note; or error, with wanted where the wake was refused for
 *               no fault of what was asked
 */
function ws_site_keeper_wake_set($keeper, $duty, $job, $args, $outside, $now, $keep = true)
{
    $limits = ws_site_keeper_wake_limits(pg_config_text(WS_SITE_KEEPER_WAKES_ROW));
    $at = ws_site_keeper_wake_time($args['at'] ?? null);
    $name = is_scalar($args['matter'] ?? null) ? (string) $args['matter'] : '';
    $matter = ws_site_keeper_wake_matter($duty, $name);
    $note = is_scalar($args['note'] ?? null) ? trim((string) $args['note']) : '';

    if (!ws_site_keeper_wakes_ready() || !ws_site_keeper_acts($keeper) || ($duty === '')) {
        return array('error' => 'No wake can be set now. Go on without one.');
    }

    if (($at < (int) $now + $limits['minutes'] * 60) || ($at > (int) $now + $limits['days'] * 86400)) {
        return array('error' => 'Give a time from ' . $limits['minutes'] . ' minutes to ' . $limits['days'] . ' days ahead as YYYY-MM-DD HH:MM. It is ' . date('Y-m-d H:i', (int) $now) . ' now.');
    }

    if (($matter === '') || (mb_strlen($name) > WS_SITE_KEEPER_WAKE_MATTER) || ($note === '') || (mb_strlen($note) > WS_SITE_KEEPER_WAKE_NOTE)) {
        return array('error' => 'Give matter (up to ' . WS_SITE_KEEPER_WAKE_MATTER . ' characters) and note (up to ' . WS_SITE_KEEPER_WAKE_NOTE . ' characters).');
    }

    // How many single wakes led to this run: the wake that made it says.
    $woke = ws_site_keeper_wake_of((int) $job['run_id']);
    $chain = $woke ? $woke['chain'] + 1 : 0;

    if ($chain > $limits['chain']) {
        return array('error' => 'This run was woken by ' . $limits['chain'] . ' single wakes in a row already. The duty goes on at its own time.', 'wanted' => true);
    }

    $full = array('error' => $limits['waiting'] . ' wakes wait already, the most there may be. Go on without one.', 'wanted' => true);
    $of_matter = function () use ($keeper, $matter) {
        return (int) db_value("SELECT due_at FROM ws_site_keeper_wakes WHERE keeper_id = '" . (int) $keeper['id'] . "' AND matter = '" . e($matter) . "' AND living = 1");
    };
    $waits = $of_matter();

    if (!$waits && !$keep && ((int) db_value("SELECT COUNT(*) FROM ws_site_keeper_wakes WHERE keeper_id = '" . (int) $keeper['id'] . "' AND status = 'waiting'") >= $limits['waiting'])) {
        return $full;
    }

    // Of two runs at the same moment the write itself decides: it reads the
    // count, and the key refuses a second wake for the matter.
    $written = $waits ? false : (!$keep || db_q("INSERT INTO ws_site_keeper_wakes (keeper_id, duty, matter, living, note, outside, chain, due_at, status, job_id, created_at)
        SELECT ?, ?, ?, 1, ?, ?, ?, ?, 'waiting', ?, ? FROM (SELECT COUNT(*) AS many FROM ws_site_keeper_wakes WHERE keeper_id = ? AND status = 'waiting') w WHERE w.many < " . $limits['waiting'],
        array((int) $keeper['id'], $duty, $matter, $note, $outside ? 1 : 0, $chain, $at, (int) $job['id'], (int) $now, (int) $keeper['id'])));

    if (!$written) {
        $waits = $waits ?: $of_matter();

        return array('error' => $waits ? 'A wake for this matter waits already: ' . date('Y-m-d H:i', $waits) . '. Go on.' : 'The wake could not be set. Go on without one.', 'wanted' => true);
    }

    if ($keep && ((int) mysqli_affected_rows(db::$con) !== 1)) {
        return $full;
    }

    return array('ok' => true, 'note' => 'This duty wakes on ' . date('Y-m-d H:i', $at) . ' for it.');
}

/**
 * The tool set_wake of a run (from ws_assist_tool_run()). The note keeps the
 * rule of a notebook's line: no secret, no person, nothing of the duty's own
 * text.
 *
 * @param array $job  ws_assist_jobs
 * @param array $args at, matter, note
 * @param int   $now
 * @param bool  $keep false judges it all, answers the same and writes nothing
 * @return array ok, note; or error
 */
function ws_site_keeper_wake_run($job, $args, $now, $keep = true)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_written.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
    $duty = ws_keeper_job_is($job) ? ws_keeper_job_duty($job) : null;

    if (!$duty) {
        return array('error' => 'This job sets no wake. Go on without one.');
    }

    // One character over its most is left on, for the refusal by length.
    $named = $read = true;
    $args['matter'] = ws_keeper_one_line($args['matter'] ?? '', WS_SITE_KEEPER_WAKE_MATTER + 1, $named);
    $args['note'] = ws_keeper_one_line($args['note'] ?? '', WS_SITE_KEEPER_WAKE_NOTE + 1, $read);
    $names = ws_keeper_opened_names(ws_keeper_run_kept((int) $job['id'])['opened']);
    $refused = ws_keeper_line_refusal(array('about' => $args['matter'], 'text' => $args['note']), (string) $duty['text'], $names, $named && $read);

    if ($refused !== '') {
        // Refused without the note too: then it is the matter's.
        $matter = ws_keeper_line_refusal(array('about' => $args['matter'], 'text' => ''), '', $names, $named) !== '';

        return array('error' => 'Refused: ' . $refused, 'field' => $matter ? 'matter' : 'note');
    }

    $said = ws_site_keeper_wake_set(ws_site_keeper(), $duty['key'], $job, $args, ws_outside_words_read($job), $now, $keep);

    if ($keep && isset($said['ok'])) {
        ws_assist_log((int) $job['id'], 'wake_set', array('at' => ws_site_keeper_wake_time($args['at']), 'note' => mb_substr($args['note'], 0, 160)));
    }

    // A run that goes through its duty's list and asks for a wake leaves the
    // list open (ws_keeper_pass()), also where no more wakes may follow.
    if ($keep && (isset($said['ok']) || isset($said['wanted']))) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_goes_on.php');

        if (ws_keeper_goes_through($job, in_array('at', array_column($duty['wakes'], 'type'), true))) {
            ws_assist_config_change((int) $job['id'], function ($config) {
                $config['keeper'] = array('more' => 1) + (array) ($config['keeper'] ?? array());

                return $config;
            });
        }
    }

    unset($said['wanted']);

    return $said;
}

/**
 * The note a run was woken with, '' for any other start. One written after a
 * reading from outside comes without its words to a duty that publishes after
 * reading the web, as a line of the notebook does.
 *
 * @param int  $run_id
 * @param bool $bare   the duty has that right
 * @return string
 */
function ws_site_keeper_wake_note($run_id, $bare = false)
{
    $woke = ws_site_keeper_wake_of($run_id);

    // What the site goes on with stands in the run's brief (ws_keeper_pass_said()).
    if (!$woke || !$bare || $woke['carries'] || !$woke['outside'] || ($woke['note'] === '')) {
        return ($woke && !$woke['carries']) ? $woke['note'] : '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');

    return trim(implode(', ', ws_keeper_pointers($woke['note'])) . ' (written after a reading from outside, so its words are left out)');
}

/**
 * Whether the run of a single wake begins with words from outside: its note
 * was written after some and is given with its words. A row that cannot be
 * read counts as one.
 *
 * @param int  $run_id
 * @param bool $bare   the duty publishes after reading the web
 * @return bool false for a run no single wake made
 */
function ws_site_keeper_wake_marks($run_id, $bare = false)
{
    $woke = ws_site_keeper_wake_of($run_id);

    return $woke ? ($woke['outside'] && !$bare) : (strpos((string) db_value("SELECT start_key FROM ws_flow_runs WHERE id = '" . (int) $run_id . "'"), 'wake:') === 0);
}

/**
 * How many wakes the site dropped, as they were overdue after a pause or
 * their run did not end; not those a person took away with a duty.
 *
 * @param int $keeper_id
 * @param int $from after this moment
 * @param int $to
 * @return int
 */
function ws_site_keeper_wakes_dropped($keeper_id, $from, $to)
{
    return ws_site_keeper_wakes_ready() ? (int) db_value("SELECT COUNT(*) FROM ws_site_keeper_wakes WHERE keeper_id = '" . (int) $keeper_id . "' AND status = 'dropped' AND ended_by = 0
        AND ended_at > '" . (int) $from . "' AND ended_at <= '" . (int) $to . "'") : 0;
}

/**
 * The single wake that made a run, null for a run of the duty's own time or
 * of an event.
 *
 * @param int $run_id
 * @return array|null id, job_id, note, outside, chain, due_at, carries
 */
function ws_site_keeper_wake_of($run_id)
{
    $key = ws_site_keeper_wakes_ready() ? (string) db_value("SELECT start_key FROM ws_flow_runs WHERE id = '" . (int) $run_id . "'") : '';
    $id = (strncmp($key, 'wake:', 5) === 0) ? (string) substr($key, 5) : '';
    $row = (ctype_digit($id) && ($id[0] !== '0')) ? db_item("SELECT id, job_id, duty, matter, note, outside, chain, due_at FROM ws_site_keeper_wakes WHERE id = '" . (int) $id . "'") : null;

    return is_array($row) ? array('id' => (int) $row['id'], 'note' => (string) $row['note'], 'outside' => ((int) $row['outside'] === 1), 'chain' => (int) $row['chain'], 'due_at' => (int) $row['due_at'],
        'job_id' => (int) $row['job_id'], 'carries' => ws_site_keeper_wake_carries($row)) : null;
}

/**
 * Takes the wakes whose time has come, the oldest first, and starts the
 * duty's flow for each. A wake whose duty works, or may not spend now, waits
 * for a later time; one is taken once and never again by itself.
 *
 * @param array $viewer ws_site_keeper_viewer(): with none, nothing is taken
 * @param int   $now
 * @return int how many runs it made
 */
function ws_site_keeper_wakes_run($viewer, $now)
{
    ws_site_keeper_wakes_close($now);

    if (!$viewer) {
        return 0;
    }

    $keeper = ws_site_keeper();
    $flows = ws_site_keeper_live_flows();
    $made = 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_wake.php');

    foreach ((array) db_items("SELECT id, duty, matter, note, job_id FROM ws_site_keeper_wakes WHERE keeper_id = '" . (int) $keeper['id'] . "' AND status = 'waiting' AND due_at <= '" . (int) $now . "' ORDER BY due_at, id LIMIT 10") as $wake) {
        $flow = $flows[(string) $wake['duty']] ?? null;
        $until = $flow ? ws_site_keeper_start_until($flow, $now) : (int) $now + WS_SITE_KEEPER_SPENT_LOOK;
        // The site's own wake for an article waits for the hour that takes it.
        $until = ($until > (int) $now) ? $until : ws_keeper_article_until($wake, $now);

        // One that goes on with a run is asked again whether it may.
        if (($until <= (int) $now) && ws_site_keeper_wake_carries($wake)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_carry_on.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
            $cut = ws_assist_job((int) $wake['job_id']);
            $until = ws_keeper_carry_may($cut, $cut ? ws_keeper_job_duty($cut) : null) ? $until : -1;
        }

        if ($until < 0) {
            db("UPDATE ws_site_keeper_wakes SET status = 'removed', living = NULL, ended_at = '" . (int) $now . "' WHERE id = '" . (int) $wake['id'] . "' AND status = 'waiting'");
            continue;
        }

        // A duty that is paused by itself is looked at again; the wakes of
        // one that was taken away ended with it (ws_site_keeper_wakes_drop()).
        if ($until > (int) $now) {
            db("UPDATE ws_site_keeper_wakes SET due_at = '" . (int) $until . "' WHERE id = '" . (int) $wake['id'] . "' AND status = 'waiting'");
            continue;
        }

        $made += ws_site_keeper_wake_take((int) $wake['id'], $flow, $now) ? 1 : 0;
    }

    return $made;
}

/**
 * Takes one wake and starts its duty's flow under a key that names it. Of
 * two jobs at once one changes the row and starts it.
 *
 * @param int   $id
 * @param array $flow the duty's live flow
 * @param int   $now
 * @return bool whether a run was made
 */
function ws_site_keeper_wake_take($id, $flow, $now)
{
    db("UPDATE ws_site_keeper_wakes SET status = 'taken', living = NULL, taken_at = '" . (int) $now . "' WHERE id = '" . (int) $id . "' AND status = 'waiting'");

    if ((int) mysqli_affected_rows(db::$con) !== 1) {
        return false;
    }

    $anchor = ws_flow_anchor((int) $flow['id']);

    if ($anchor) {
        ws_scheduled_execute((int) $anchor['id'], false, array('trigger' => true, 'start_key' => 'wake:' . (int) $id));
    }

    $run_id = (int) db_value("SELECT id FROM ws_flow_runs WHERE flow_id = '" . (int) $flow['id'] . "' AND start_key = 'wake:" . (int) $id . "'");

    // No run was written: the start box's row was busy, or the duty was
    // paused in this second. The wake waits again, unless another one for
    // its matter has been set since.
    db_q("UPDATE ws_site_keeper_wakes SET " . ($run_id ? "run_id = ?" : "status = 'waiting', living = 1, taken_at = 0, due_at = ?") . " WHERE id = ? AND status = 'taken'",
        array($run_id ?: (int) $now + 60, (int) $id));

    return $run_id > 0;
}

/**
 * Closes the taken wakes whose run ended, and as dropped those whose run did
 * not end within a day or never began; and sweeps the old ones.
 *
 * @param int $now
 */
function ws_site_keeper_wakes_close($now)
{
    $late = (int) $now - WS_SITE_KEEPER_WAKE_LATE;

    foreach ((array) db_items("SELECT w.id, w.taken_at, COALESCE(r.status, '') AS run FROM ws_site_keeper_wakes w LEFT JOIN ws_flow_runs r ON r.id = w.run_id AND w.run_id > 0
        WHERE w.status = 'taken' LIMIT 100") as $wake) {
        $ended = ($wake['run'] !== '') && !ws_flow_run_open($wake['run']);

        if ($ended || ((int) $wake['taken_at'] <= $late)) {
            db("UPDATE ws_site_keeper_wakes SET status = '" . ($ended ? 'ran' : 'dropped') . "', ended_at = '" . (int) $now . "' WHERE id = '" . (int) $wake['id'] . "' AND status = 'taken'");
        }
    }

    db("DELETE FROM ws_site_keeper_wakes WHERE ended_at > 0 AND ended_at < '" . ((int) $now - WS_SITE_KEEPER_WAKE_KEEP) . "' LIMIT 500");
}

/**
 * Ends the waiting wakes of duties the keeper no longer has: those of every
 * key that is not named. Called in the transaction of the write that takes
 * the duty away.
 *
 * @param int      $keeper_id
 * @param string[] $keys the duties that stay, none for an ended keeper
 * @param int      $by   who took it away
 * @param int      $now
 */
function ws_site_keeper_wakes_drop($keeper_id, $keys, $by, $now)
{
    if (!ws_site_keeper_wakes_ready()) {
        return;
    }

    db("UPDATE ws_site_keeper_wakes SET status = 'dropped', living = NULL, ended_at = '" . (int) $now . "', ended_by = '" . (int) $by . "'
        WHERE keeper_id = '" . (int) $keeper_id . "' AND status = 'waiting'" . ($keys ? " AND duty NOT IN ('" . implode("','", array_map('e', $keys)) . "')" : ''));
}

/**
 * Takes waiting wakes away as a person ended the work they go on with.
 *
 * @param int[] $ids ws_site_keeper_carries_waiting() or ws_keeper_chain_waiting()
 * @param int   $by  the person
 * @param int   $now
 * @return int how many
 */
function ws_site_keeper_waiting_remove($ids, $by, $now)
{
    $removed = 0;

    foreach ($ids as $id) {
        db("UPDATE ws_site_keeper_wakes SET status = 'removed', living = NULL, ended_at = '" . (int) $now . "', ended_by = '" . (int) $by . "' WHERE id = '" . (int) $id . "' AND status = 'waiting'");
        $removed += ((int) mysqli_affected_rows(db::$con) === 1) ? 1 : 0;
    }

    return $removed;
}

/**
 * The waiting wakes of the site's own (ws_site_keeper_wake_carries()), which
 * would go on with a run that was cut.
 *
 * @return int[]
 */
function ws_site_keeper_carries_waiting()
{
    $rows = ws_site_keeper_wakes_ready() ? (array) db_items("SELECT id, duty, matter FROM ws_site_keeper_wakes WHERE status = 'waiting'") : array();

    return array_map('intval', array_column(array_filter($rows, 'ws_site_keeper_wake_carries'), 'id'));
}

/**
 * At the end of a pause: a wake more than a day overdue is dropped and not
 * run, as what it was to look at has passed.
 *
 * @param int $keeper_id
 * @param int $now
 */
function ws_site_keeper_wakes_resume($keeper_id, $now)
{
    if (ws_site_keeper_wakes_ready()) {
        db("UPDATE ws_site_keeper_wakes SET status = 'dropped', living = NULL, ended_at = '" . (int) $now . "'
            WHERE keeper_id = '" . (int) $keeper_id . "' AND status = 'waiting' AND due_at < '" . ((int) $now - WS_SITE_KEEPER_WAKE_LATE) . "'");
    }
}

/**
 * "Waiting wakes" for the screen, the next first; none for who is no
 * administrator.
 *
 * @param array|null $viewer
 * @param array      $names duty key => name (ws_keeper_report_duties())
 * @return array[] id, duty, name, due_at, note, outside, chain, set_at, carries
 */
function ws_site_keeper_wakes_waiting($viewer, $names)
{
    $out = array();

    if (!ws_site_keeper_may($viewer) || !ws_site_keeper_wakes_ready()) {
        return $out;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_wake.php');

    foreach ((array) db_items("SELECT w.* FROM ws_site_keeper_wakes w INNER JOIN ws_site_keepers k ON k.id = w.keeper_id AND k.living = 1 WHERE w.status = 'waiting' ORDER BY w.due_at, w.id LIMIT 200") as $row) {
        $out[] = array('id' => (int) $row['id'], 'duty' => (string) $row['duty'], 'name' => (string) ($names[$row['duty']] ?? ''), 'due_at' => (int) $row['due_at'],
            'note' => (ws_keeper_article_of($row) > 0) ? lang('To publish the article it wrote, once the second check has read it.') : (string) $row['note'], 'outside' => ((int) $row['outside'] === 1), 'chain' => (int) $row['chain'], 'set_at' => (int) $row['created_at'],
            'carries' => ws_site_keeper_wake_carries($row));
    }

    return $out;
}

/**
 * An administrator takes a waiting wake away.
 *
 * @param array|null $viewer
 * @param int        $id
 * @param int        $now
 * @return array ok, error
 */
function ws_site_keeper_wake_remove($viewer, $id, $now)
{
    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets up or changes the Site keeper.'));
    }

    if (ws_site_keeper_wakes_ready()) {
        db("UPDATE ws_site_keeper_wakes SET status = 'removed', living = NULL, ended_at = '" . (int) $now . "', ended_by = '" . (int) $viewer['id'] . "' WHERE id = '" . (int) $id . "' AND status = 'waiting'");

        if ((int) mysqli_affected_rows(db::$con) === 1) {
            log_activity(lang('a waiting wake of the Site keeper was removed'));

            return array('ok' => true, 'error' => '');
        }
    }

    return array('ok' => false, 'error' => lang('This wake does not wait any more.'));
}
