<?php

/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: the lock a run of an assistant's requests holds.
 *
 * One run works on an assistant's requests at a time, under a named lock of
 * the database. The lock belongs to the connection: a model that thinks
 * longer than the database keeps an idle connection open loses both, and the
 * connection is opened again without the lock (pg_db_guard_wait_back()).
 * Another run may have taken the same request meanwhile, so before an answer
 * is written the run asks here whether the request is still its own: the
 * lock is taken again when nobody else has it, and the run ends without a
 * word when somebody has.
 *
 * While the model still thinks, nothing in the database says that the run is
 * alive: each poll would take its request for one that was cut off, ask the
 * model once more and, after the third time, give it up with the answer on
 * its way. So the run holds a file too (data/assistant_talk/<lock>.lock),
 * which needs no connection and is let go when the process ends, however it
 * ends. Loaded by its callers, never by bootstrap.php.
 *
 * Each of these runs keeps a worker of the web server waiting for somebody
 * else's machine, up to minutes. A small host gives a site five workers: one
 * run each for Pinegrap AI and a few model assistants, a few people's
 * questions to MCP agents, or a few pressed AI buttons would take them all,
 * and no visitor's page opened until one was answered. So at most
 * WS_RUN_SLOTS of them wait in web requests at a time, whoever they wait for;
 * the next one is told "busy", as when another screen holds the lock, and its
 * screen asks again. A pressed button is refused with a sentence
 * (pg_ai_place_take(), includes/translate/engine_ai.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    header('HTTP/1.1 403 Forbidden');
    exit;
}

// How many web requests may wait for an assistant or an agent at a time.
// Three of a small host's five workers; two stay for the site's own pages.
define('WS_RUN_SLOTS', 3);

/**
 * Takes a place among the web requests that wait for an assistant or an
 * agent, without waiting for one. A process holds one place however often it
 * asks, and gives it back as often (ws_run_slot_leave()); one that dies gives
 * it back with itself. Where the folder cannot be written or its disk knows no
 * locks nobody is held back. The command line has a process of its own, not
 * one of the web server's: a job there needs no place, under LiteSpeed's own
 * binary too (pg_command_line()).
 *
 * @param bool|null $web false for the command line, null to ask
 * @return bool false while every place is taken
 */
function ws_run_slot_take($web = null)
{
    $slot = ws_run_slot();

    if (!(($web === null) ? !pg_command_line() : $web)) {
        return true;
    }

    if ($slot) {
        ws_run_slot(array('file' => $slot['file'], 'times' => $slot['times'] + 1));

        return true;
    }

    $dir = PG_FUNCTIONS_DIR . '/data/assistant_talk';
    $taken = 0;

    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    for ($number = 1; $number <= WS_RUN_SLOTS; $number++) {
        $file = @fopen($dir . '/run-slot-' . $number . '.lock', 'c');

        if (!$file) {
            continue;
        }

        $held = 0;

        if (@flock($file, LOCK_EX | LOCK_NB, $held)) {
            ws_run_slot(array('file' => $file, 'times' => 1));

            return true;
        }

        fclose($file);
        $taken += ($held === 1) ? 1 : 0;
    }

    return $taken < WS_RUN_SLOTS;
}

/**
 * Gives the place back, once for each time it was taken.
 *
 * @return void
 */
function ws_run_slot_leave()
{
    $slot = ws_run_slot();

    if (!$slot) {
        return;
    }

    if ($slot['times'] > 1) {
        ws_run_slot(array('file' => $slot['file'], 'times' => $slot['times'] - 1));

        return;
    }

    flock($slot['file'], LOCK_UN);
    fclose($slot['file']);
    ws_run_slot(array());
}

/**
 * The place this process holds.
 *
 * @param array|null $set file, times; empty for none; null to read it
 * @return array
 */
function ws_run_slot($set = null)
{
    static $slot = array();

    if ($set !== null) {
        $slot = $set;
    }

    return $slot;
}

/**
 * The locks this process holds, by name: true once one had to be taken again
 * on a new connection.
 *
 * @param array|null $set the new list, null to read it
 * @return bool[]
 */
function ws_run_locks($set = null)
{
    static $locks = array();

    if ($set !== null) {
        $locks = $set;
    }

    return $locks;
}

/**
 * Pinegrap AI's lock ('ai') or a model assistant's ('model:<id>'). The names
 * are one server's, not one database's: the database is in them.
 *
 * @param string $agent
 * @param string $database
 * @return string at most 64 characters, as MySQL takes it
 */
function ws_run_lock_name($agent, $database)
{
    return 'pg_ws_' . (($agent === 'ai') ? 'ai' : 'model') . '_run_'
        . (($agent === 'ai') ? '' : (int) substr((string) $agent, 6) . '_') . md5((string) $database);
}

/**
 * The open file of each lock this process holds, by the lock's name.
 *
 * @param array|null $set the new list, null to read it
 * @return resource[]
 */
function ws_run_lock_files($set = null)
{
    static $files = array();

    if ($set !== null) {
        $files = $set;
    }

    return $files;
}

/**
 * Takes a lock's file without waiting. Where the folder cannot be written or
 * its disk knows no locks, the lock of the database stands alone.
 *
 * @param string $name ws_run_lock_name()
 * @return bool false while another process holds it
 */
function ws_run_lock_file_take($name)
{
    $files = ws_run_lock_files();

    if (isset($files[$name])) {
        return true;
    }

    $dir = PG_FUNCTIONS_DIR . '/data/assistant_talk';
    $file = (is_dir($dir) || @mkdir($dir, 0755, true) || is_dir($dir)) ? @fopen($dir . '/' . $name . '.lock', 'c') : false;

    if (!$file) {
        return true;
    }

    $held = 0;

    if (!@flock($file, LOCK_EX | LOCK_NB, $held)) {
        fclose($file);

        return ($held !== 1);
    }

    ws_run_lock_files(array($name => $file) + $files);

    return true;
}

/**
 * Lets a lock's file go.
 *
 * @param string $name ws_run_lock_name()
 * @return void
 */
function ws_run_lock_file_leave($name)
{
    $files = ws_run_lock_files();

    if (isset($files[$name])) {
        flock($files[$name], LOCK_UN);
        fclose($files[$name]);
        unset($files[$name]);
        ws_run_lock_files($files);
    }
}

/**
 * Takes an assistant's lock without waiting: the file first, so no other run
 * of this server ever holds the database's lock for a moment while a run
 * that lost its connection takes it again.
 *
 * @param string $agent ai | model:<id>
 * @return bool false while another run holds it
 */
function ws_run_lock_take($agent)
{
    $name = ws_run_lock_name($agent, (string) db_value("SELECT DATABASE()"));

    if (!ws_run_lock_file_take($name)) {
        return false;
    }

    if ((int) db_value("SELECT GET_LOCK('" . e($name) . "', 0)") !== 1) {
        ws_run_lock_file_leave($name);

        return false;
    }

    ws_run_locks(array($name => false) + ws_run_locks());

    return true;
}

/**
 * Lets an assistant's lock go.
 *
 * @param string $agent ai | model:<id>
 * @return void
 */
function ws_run_lock_leave($agent)
{
    $name = ws_run_lock_name($agent, (string) db_value("SELECT DATABASE()"));
    $locks = ws_run_locks();
    unset($locks[$name]);
    ws_run_locks($locks);
    db_value("SELECT RELEASE_LOCK('" . e($name) . "')");
    ws_run_lock_file_leave($name);
}

/**
 * Is the request still this run's own: every lock the run took is held by
 * this connection, or was free to be taken again and the request is where the
 * run left it. A process that took no lock answers yes, with no query.
 *
 * @param array $row ws_ai_requests, as the run took it
 * @return bool
 */
function ws_run_lock_kept($row)
{
    $locks = ws_run_locks();

    if (!$locks) {
        return true;
    }

    foreach ($locks as $name => $again) {
        if ((int) db_value("SELECT IS_USED_LOCK('" . e($name) . "') = CONNECTION_ID()") === 1) {
            continue;
        }

        if ((int) db_value("SELECT GET_LOCK('" . e($name) . "', 0)") !== 1) {
            return false;
        }

        $locks[$name] = true;
        ws_run_locks($locks);
    }

    // Taken again: another run may have come and gone in between.
    return !in_array(true, $locks, true)
        || ((int) db_value("SELECT ai_steps FROM ws_ai_requests WHERE id = '" . (int) $row['id'] . "'") === (int) ($row['ai_steps'] ?? 0));
}
