<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A personal data erasure that can be finished: every section of
 * pg_privacy_erase_run() runs on its own, the sections the person is found
 * by (the 'last' mark of pg_privacy_erase_tables()) only after all the
 * others, and what is left is kept in config_text until the erasure is
 * whole. Of the person only ids and person tokens are kept, no name and no
 * address.
 *
 * Loaded by includes/fn/privacy.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * What one run of the erase entries knows of itself. An object, so that the
 * scope that carries it ('work') and its copies are one.
 *
 * @param array $kept  the lists read back from config_text, or given by the
 *                     caller
 * @return stdClass  id ('' : not kept in config_text), request (0 for none),
 *                   at, by, tokens, contact_ids, user_ids, choice (the ticks
 *                   of who is meant), language (the answer's), ids (scope
 *                   key => ids), done (entry => rows already counted), part
 *                   (entry => rows of a section begun and not finished),
 *                   owed (entry => action, rows: no audit line says them
 *                   yet), failed (entries), roots (the sections the person is
 *                   found by have begun), sending (the answer was being sent
 *                   when the last run ended), mailed (the answer has gone),
 *                   unsent (it is finished without the answer), told
 *                   (a partial audit line is written), whole, siblings (the
 *                   person's other erasure requests, answered together),
 *                   names_left (pg_privacy_names_left() of every run), gifts
 *                   (pg_privacy_gift_kept()); and of
 *                   this run alone cannot (entries the dry run saw fail),
 *                   tried (entries it has called),
 *                   steps (entry => callable, run before the person's
 *                   contact and account go), answer (callable or null, run
 *                   before the person's requests lose their address), kept
 *                   (callable or null, run once the answer has gone)
 */
function pg_privacy_erase_work(array $kept = array())
{
    $work = new stdClass();

    foreach (array('id' => '', 'request' => 0, 'at' => 0, 'by' => 0, 'tokens' => array(), 'contact_ids' => array(), 'user_ids' => array(), 'choice' => array(), 'language' => '',
        'ids' => array(), 'done' => array(), 'part' => array(), 'owed' => array(), 'failed' => array(), 'roots' => false, 'sending' => false, 'mailed' => false, 'unsent' => false, 'told' => false,
        'whole' => false, 'siblings' => array(), 'names_left' => array(), 'gifts' => array()) as $key => $empty) {
        $value = array_key_exists($key, $kept) ? $kept[$key] : $empty;
        $work->$key = (gettype($value) === gettype($empty)) ? $value : $empty;
    }

    $work->cannot = array();
    $work->tried = array();
    $work->steps = array();
    $work->answer = null;
    $work->kept = null;

    return $work;
}

/**
 * The erase entries in the order they run: those without a mark as they are
 * listed, then the marked ones by their mark. Pure.
 *
 * @param array $tables  pg_privacy_erase_tables()
 * @return array
 */
function pg_privacy_erase_order(array $tables)
{
    $ranks = array();

    foreach ($tables as $key => $spec) {
        $ranks[(int) ($spec['last'] ?? 0)][$key] = $spec;
    }

    ksort($ranks);
    $order = array();

    foreach ($ranks as $entries) {
        $order += $entries;
    }

    return $order;
}

/**
 * Call a part and throw when a statement was refused in it: db_q() answers
 * false and lets its caller go on.
 *
 * @param callable $part
 * @return mixed  what the part answers
 */
function pg_privacy_erase_sure(callable $part)
{
    $refused = pg_db_refused();
    $answer = $part();

    if (pg_db_refused() > $refused) {
        throw new \RuntimeException('a statement was refused');
    }

    return $answer;
}

/**
 * Run a part of an erasure on its own: a failed query throws here instead
 * of ending the request, one a function went on after counts as failed too,
 * whatever is thrown is caught, a transaction left
 * open is rolled back, and the section is put on the list of the failed
 * ones (of a dry run: of those that cannot run). The technical reason goes
 * to the server's log without the statement or a value.
 *
 * @param stdClass $work
 * @param string   $key    the entry the part belongs to
 * @param callable $part
 * @param bool     $apply
 * @return bool  whether it ran to its end
 */
function pg_privacy_erase_guard($work, $key, callable $part, $apply = true)
{
    $throws = pg_error_throws();
    pg_error_throws(true);
    $ran = false;

    try {
        pg_privacy_erase_sure($part);
        $ran = true;
    } catch (\Throwable $error) {
        $list = $apply ? 'failed' : 'cannot';

        if (!in_array($key, $work->$list, true)) {
            $work->{$list}[] = $key;
        }

        $work->whole = false;
        error_log('Pinegrap: personal data erasure, section ' . $key . ': ' . get_class($error) . ' at ' . basename($error->getFile()) . ':' . $error->getLine()
            . (($error instanceof \Error) ? ' (' . $error->getMessage() . ')' : ''));

        try {
            db("ROLLBACK");
        } catch (\Throwable $gone) {
            error_log('Pinegrap: personal data erasure, section ' . $key . ': no rollback');
        }
    }

    pg_error_throws($throws);

    return $ran;
}

/**
 * Whether an entry with this mark may run now. The marked ones wait until
 * every section before them has succeeded, and stop at the first that does
 * not. Before the first of them the closing steps run, which need the
 * address and the numbers of the person's records; before their requests the
 * answer goes, which needs the request's address. A request keeps its
 * address until its answer has gone or is given up.
 *
 * @param stdClass $work
 * @param int      $mark  the entry's 'last', 0 for none
 * @return bool
 */
function pg_privacy_erase_goes($work, $mark)
{
    if ($mark < 1) {
        return true;
    }

    if (!$work->failed) {
        $steps = $work->steps;
        $work->steps = array();

        foreach ($steps as $step) {
            pg_privacy_erase_guard($work, $step[0], $step[1]);
        }
    }

    if ($mark >= 3) {
        $work->roots = $work->roots || !$work->failed;
    }

    if (!$work->failed && ($mark >= 4) && ($work->request > 0) && !$work->mailed && !$work->unsent) {
        $sent = false;
        $answer = $work->answer;
        $work->sending = $work->sending || ($answer !== null);
        pg_privacy_erase_keep($work);
        pg_privacy_erase_guard($work, 'answer', function () use ($answer, &$sent) {
            $sent = ($answer !== null) && $answer();
        });

        if ($sent) {
            $work->mailed = true;
        } elseif (!in_array('answer', $work->failed, true)) {
            $work->failed[] = 'answer';
        }

        $work->sending = $work->sending && ($answer === null);
        pg_privacy_erase_keep($work);

        if ($sent && ($work->kept !== null)) {
            pg_privacy_erase_guard($work, 'privacy_requests', $work->kept);
        }
    }

    return !$work->failed;
}

/**
 * The closing steps of an erasure. They read the person's address and
 * number, so they run before the contact and the account go. Asking to be
 * erased is a no to marketing, written once the engine is through the
 * consent log, or it would work on these rows too.
 *
 * @param array    $scope
 * @param string[] $marks  the marks the audit line keeps
 * @return array[]  the entry a step belongs to, its callable
 */
function pg_privacy_erase_steps(array $scope, array $marks)
{
    return array(
        array('webhook_queue', function () use ($scope) {
            _pg_privacy_erase_apply_webhook_queue('', array(), $scope, '');
        }),
        array('privacy_requests', function () use ($scope) {
            _pg_privacy_erase_unproven_requests($scope);
        }),
        array('consent_log', function () use ($scope, $marks) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent_staff.php');
            pg_consent_log_erasure($scope, $marks);
        }),
    );
}

/**
 * Note that a section begins, before its first write: a request that ends
 * inside it leaves its rows to be counted by the next run.
 *
 * @param stdClass $work
 * @param string   $key
 * @param int      $rows  the rows found
 */
function pg_privacy_erase_begin($work, $key, $rows)
{
    $work->part[$key] = max((int) $rows, (int) ($work->part[$key] ?? 0));
    pg_privacy_erase_keep($work);
}

/**
 * Note that a section is done and answer the rows it counts for, each once
 * however often the erasure is run: a row that stays without its personal
 * fields is found again, a deleted one is not, and a section that stopped
 * half way counts what it had begun with. Pure.
 *
 * @param stdClass $work
 * @param string   $key
 * @param array    $spec  the entry
 * @param int      $rows  the rows found by this run
 * @return int
 */
function pg_privacy_erase_settle_section($work, $key, array $spec, $rows)
{
    $rows = pg_privacy_erase_new_rows($work, $key, $spec, $rows);
    unset($work->part[$key]);

    if ($rows > 0) {
        $work->done[$key] = (int) ($work->done[$key] ?? 0) + $rows;
        $work->owed[$key] = array('action' => $spec['action'], 'rows' => (int) ($work->owed[$key]['rows'] ?? 0) + $rows);
    }

    return $rows;
}

/**
 * The rows of a section not counted yet: a deleted row is not found again;
 * one that stays is, and so may be what an entry's own function finds (an
 * address closed on a paper that stays). Pure.
 *
 * @param stdClass $work
 * @param string   $key
 * @param array    $spec
 * @param int      $rows
 * @return int
 */
function pg_privacy_erase_new_rows($work, $key, array $spec, $rows)
{
    $rows = max((int) $rows, (int) ($work->part[$key] ?? 0));

    return max(0, $rows - ((($spec['action'] === 'delete') && !isset($spec['files'])) ? 0 : (int) ($work->done[$key] ?? 0)));
}

/**
 * The rows of every section of an erasure: those a run under way has done
 * and those still to come. Pure.
 *
 * @param array    $tables  what is left, see pg_privacy_erase_run()
 * @param stdClass $work
 * @return array  key => action, rows, in the entries' order
 */
function pg_privacy_erase_all_rows(array $tables, $work)
{
    $all = array();

    foreach (pg_privacy_erase_tables() as $key => $spec) {
        $rows = (int) ($tables[$key]['rows'] ?? 0) + (int) ($work->done[$key] ?? 0);

        if ($rows > 0) {
            $all[$key] = array('action' => $spec['action'], 'rows' => $rows);
        }
    }

    return $all;
}

/**
 * A scope that finds nobody: every list empty. A dry run calls the
 * sections with it.
 *
 * @param array $scope
 * @return array
 */
function pg_privacy_erase_empty_scope(array $scope)
{
    foreach ($scope as $key => $value) {
        if (is_array($value)) {
            // Lists by a name (copied, own, threads) keep their names.
            $named = array_filter($value, function ($inner, $name) { return is_string($name) && is_array($inner); }, ARRAY_FILTER_USE_BOTH);
            $scope[$key] = array_map(function () { return array(); }, $named);
        }
    }

    $scope['meant'] = null;

    return $scope;
}

/**
 * Whether a section would run: its function is loaded and called over no
 * row, inside a transaction that is undone. Once an entry in a run.
 *
 * @param stdClass $work
 * @param string   $key
 * @param callable $part
 */
function pg_privacy_erase_try($work, $key, callable $part)
{
    if (isset($work->tried[$key])) {
        return;
    }

    $work->tried[$key] = true;
    pg_privacy_erase_guard($work, $key, function () use ($part) {
        db("START TRANSACTION");
        $part();
        db("ROLLBACK");
    }, false);
}

/* ---------------------------------------------------------------------------
   What is kept until the erasure is whole
   --------------------------------------------------------------------------- */

/**
 * The scope's lists of ids, as they are kept: numbers only. Pure.
 *
 * @param array $scope
 * @return array  scope key => ids
 */
function pg_privacy_erase_scope_ids(array $scope)
{
    $ids = array();

    foreach ($scope as $key => $list) {
        if (is_array($list) && $list && (substr((string) $key, -4) === '_ids') && ($list === array_filter($list, function ($id) {
            return is_int($id) || (is_string($id) && ctype_digit($id));
        }))) {
            $ids[$key] = array_values(array_unique(array_map('intval', $list)));
        }
    }

    return $ids;
}

/**
 * A scope with the ids an earlier run of the same erasure had found, so
 * that a record whose finder is gone is still found. Pure.
 *
 * @param array    $scope
 * @param stdClass $work
 * @return array
 */
function pg_privacy_erase_scope_kept(array $scope, $work)
{
    foreach ($work->ids as $key => $ids) {
        $now = (isset($scope[$key]) && is_array($scope[$key])) ? $scope[$key] : array();

        // A submission stays or goes as it was decided the first time.
        $other = array('gone_form_ids' => 'kept_form_ids', 'kept_form_ids' => 'gone_form_ids');

        if (isset($other[$key])) {
            $now = array_diff($now, (array) ($work->ids[$other[$key]] ?? array()));
        }

        $scope[$key] = array_values(array_unique(array_merge(array_map('intval', $now), array_map('intval', $ids))));
    }

    $scope['tokens'] = array_values(array_unique(array_merge($scope['tokens'], $work->tokens)));

    return $scope;
}

/**
 * Keep an erasure's state. One that is not kept yet (no id) is a dry run's
 * or a retention rule's and writes nothing. What does not fit is left out:
 * first the links of the names left, then the ids, as the marks still keep
 * the person findable.
 *
 * @param stdClass $work
 */
function pg_privacy_erase_keep($work)
{
    if ($work->id === '') {
        return;
    }

    $kept = array();

    foreach (array('request', 'at', 'by', 'tokens', 'contact_ids', 'user_ids', 'choice', 'language', 'done', 'part', 'owed', 'failed', 'roots', 'sending', 'mailed', 'unsent', 'told', 'whole', 'siblings', 'names_left', 'gifts', 'ids') as $key) {
        $kept[$key] = $work->$key;
    }

    $json = (string) json_encode($kept);

    foreach (array(100, 0) as $links) {
        if (strlen($json) > 60000) {
            $kept['names_left'] = array_map(function ($found) use ($links) {
                return array('ids' => array_slice((array) $found['ids'], 0, $links)) + $found;
            }, $kept['names_left']);
            $kept['gifts'] = array_filter($kept['gifts'], function ($gift) {
                return $gift['is'] !== 'left';
            });
            $json = (string) json_encode($kept);
        }
    }

    if (strlen($json) > 60000) {
        $json = (string) json_encode(array('ids' => array()) + $kept);
    }

    pg_config_text_save('privacy_erase_' . $work->id, $json);
}

/**
 * Forget an erasure's state.
 *
 * @param stdClass $work
 */
function pg_privacy_erase_forget($work)
{
    if ($work->id !== '') {
        pg_config_text_save('privacy_erase_' . $work->id, '');
    }
}

/**
 * The erasures not finished yet, oldest first. Read anew each time: a run
 * changes them.
 *
 * @return stdClass[]  pg_privacy_erase_work() by id
 */
function pg_privacy_erase_left_works()
{
    if (!pg_schema_has('config_text')) {
        return array();
    }

    $works = array();

    foreach ((array) db_items("SELECT name, value FROM config_text WHERE name LIKE 'privacy!_erase!_%' ESCAPE '!' LIMIT 200") as $row) {
        $kept = json_decode((string) $row['value'], true);

        if (is_array($kept)) {
            $id = substr((string) $row['name'], strlen('privacy_erase_'));
            $work = pg_privacy_erase_work(array('id' => $id) + $kept);

            // Whole, and its request closed: nothing is left of it.
            if ($work->whole && ($work->request > 0) && in_array(db_value("SELECT status FROM privacy_requests WHERE id = '" . $work->request . "'"), array('answered', 'refused'), true)) {
                pg_privacy_erase_forget($work);
                continue;
            }

            $works[$id] = $work;
        }
    }

    uasort($works, function ($a, $b) {
        return $a->at - $b->at;
    });

    return $works;
}

/**
 * The unfinished erasure of a request.
 *
 * @param int             $request  0 for none
 * @param stdClass[]|null $works    pg_privacy_erase_left_works(), null to read
 * @return stdClass|null
 */
function pg_privacy_erase_left_of_request($request, $works = null)
{
    foreach (((int) $request > 0) ? (($works === null) ? pg_privacy_erase_left_works() : $works) : array() as $work) {
        if ($work->request === (int) $request) {
            return $work;
        }
    }

    return null;
}

/**
 * The unfinished erasure a request is answered by: its own, or that of
 * another request of the same person. Such a request is not refused.
 *
 * @param int             $request  0 for none
 * @param stdClass[]|null $works    pg_privacy_erase_left_works(), null to read
 * @return stdClass|null
 */
function pg_privacy_erase_left_answering($request, $works = null)
{
    $works = ($works === null) ? pg_privacy_erase_left_works() : $works;
    $own = pg_privacy_erase_left_of_request($request, $works);

    foreach (($own === null) ? $works : array() as $work) {
        if (in_array((int) $request, $work->siblings, true)) {
            return $work;
        }
    }

    return $own;
}

/**
 * The requests whose person is erased and that are open for the answer
 * alone: their name and address serve nothing else and are read by nobody
 * else, no list, export or API.
 *
 * @param stdClass[]|null $works  pg_privacy_erase_left_works(), null to read
 * @return int[]
 */
function pg_privacy_erase_held_requests($works = null)
{
    $held = array();

    foreach (($works === null) ? pg_privacy_erase_left_works() : $works as $work) {
        if ($work->roots && ($work->request > 0)) {
            $held = array_merge($held, array($work->request), $work->siblings);
        }
    }

    return array_values(array_unique(array_map('intval', $held)));
}

/**
 * Whether the answer is all that is missing of an erasure. Pure.
 *
 * @param stdClass $work
 * @return bool
 */
function pg_privacy_erase_answer_left($work)
{
    return !$work->mailed && !$work->unsent && !$work->whole && (($work->failed === array('answer')) || ($work->sending && !$work->failed));
}

/**
 * Where the name may still stand, over every run of an erasure: a later run
 * finds less, as the name itself is gone by then. Pure.
 *
 * @param array $kept   the runs before
 * @param array $found  pg_privacy_names_left() of this run
 * @return array
 */
function pg_privacy_erase_names_left(array $kept, array $found)
{
    foreach ($kept as $kind => $before) {
        $now = $found[$kind] ?? array('rows' => 0, 'more' => false, 'ids' => array());
        $all = array('rows' => max((int) $before['rows'], (int) $now['rows']), 'more' => $before['more'] || $now['more'], 'ids' => array_values(array_unique(array_merge($before['ids'], $now['ids']))));
        $goes = max((int) ($before['goes'] ?? 0), (int) ($now['goes'] ?? 0));
        $found[$kind] = $all + (($goes > 0) ? array('goes' => $goes) : array());
    }

    return $found;
}

/**
 * The unfinished erasure of the person found: the one asked for by its id,
 * the request's, or one that shares an account or a contact with them. An
 * address alone tells the person only where nobody had to be ticked. Pure.
 *
 * @param stdClass[] $works    pg_privacy_erase_left_works()
 * @param array      $found    pg_privacy_export_find()
 * @param array      $tokens   the person tokens of the addresses found
 * @param string     $id       '' for none
 * @param int        $request  0 for none
 * @return stdClass|null
 */
function pg_privacy_erase_left_match(array $works, array $found, array $tokens, $id = '', $request = 0)
{
    if (($id !== '') && isset($works[$id])) {
        return $works[$id];
    }

    $of_request = pg_privacy_erase_left_of_request($request, $works);

    if ($of_request !== null) {
        return $of_request;
    }

    foreach ($works as $work) {
        // Done, its request about to be closed.
        if ($work->whole) {
            continue;
        }

        $shared = array_intersect($work->contact_ids, array_map('intval', $found['person']['contact_ids']))
            || array_intersect($work->user_ids, array_map('intval', $found['person']['user_ids']));
        $by_address = empty($found['meant']) && empty($work->choice['people']) && empty($work->choice['address_only']) && array_intersect($work->tokens, $tokens);

        if ($shared || $by_address) {
            return $work;
        }
    }

    return null;
}

/**
 * Whether finishing needs the person's address typed again: it was the only
 * thing that found them, no address is kept, and sections found by it are
 * still to run. Pure.
 *
 * @param stdClass $work
 * @param array    $tokens  the person tokens of the addresses found now
 * @return bool
 */
function pg_privacy_erase_needs_address($work, array $tokens)
{
    return ($work->id !== '') && !$work->roots && (bool) array_diff($work->tokens, $tokens);
}

/**
 * Begin an erasure or go on with an unfinished one: what is known of it is
 * written before the first section runs.
 *
 * @param stdClass $work
 * @param array    $scope
 * @param array    $input     people, address_only, number_only; answer (a
 *                            callable that sends the answer), kept (a
 *                            callable run once it has gone), language,
 *                            siblings (request ids), unsent, names_left,
 *                            gifts
 * @param int      $by        the user who erases
 * @param int      $request
 */
function pg_privacy_erase_start($work, array $scope, array $input, $by, $request)
{
    if ($work->id === '') {
        $work->id = bin2hex(random_bytes(8));
        $work->at = time();
        $work->by = (int) $by;
        $work->choice = array('people' => is_array($input['people'] ?? null) ? array_values($input['people']) : array(), 'address_only' => !empty($input['address_only']), 'number_only' => !empty($input['number_only']));
    }

    $work->request = ((int) $request > 0) ? (int) $request : $work->request;
    $work->language = ($work->language !== '') ? $work->language : (string) ($input['language'] ?? '');
    $work->answer = $input['answer'] ?? null;
    $work->kept = $input['kept'] ?? null;
    $work->unsent = $work->unsent || !empty($input['unsent']);
    $work->siblings = array_values(array_unique(array_merge($work->siblings, array_map('intval', (array) ($input['siblings'] ?? array())))));
    $work->names_left = (array) ($input['names_left'] ?? $work->names_left);
    $work->gifts = (array) ($input['gifts'] ?? $work->gifts);
    $work->tokens = $scope['tokens'];
    $work->ids = pg_privacy_erase_scope_ids($scope);
    $work->contact_ids = $work->ids['contact_ids'] ?? array();
    $work->user_ids = $work->ids['user_ids'] ?? array();
    $work->failed = array();
    pg_privacy_erase_keep($work);
}

/**
 * Close a run whose audit line is written: a whole erasure is forgotten,
 * the one a request asks for once that request is closed; the rest stays to
 * be finished.
 *
 * @param stdClass $work
 */
function pg_privacy_erase_close($work)
{
    $work->owed = array();
    $work->told = $work->told || !$work->whole;

    if ($work->whole && ($work->request === 0)) {
        pg_privacy_erase_forget($work);
    } else {
        pg_privacy_erase_keep($work);
    }
}

/**
 * Take the erasures' turn: two people who press at once run one after the
 * other, not over each other. Held until the request ends. The run goes on
 * when its page is closed, and has time.
 *
 * @return bool  false while another erasure runs
 */
function pg_privacy_erase_turn()
{
    if ((int) db_value("SELECT GET_LOCK(CONCAT('pg_privacy_erase_', LEFT(MD5(DATABASE()), 16)), 2)") !== 1) {
        return false;
    }

    pg_ignore_user_abort(true);
    pg_time_limit(600);

    return true;
}

/* ---------------------------------------------------------------------------
   Said on the screens
   --------------------------------------------------------------------------- */

/**
 * The names of sections, as the erasure's lists say them. Pure but for
 * lang().
 *
 * @param string[] $keys
 * @return string  '' for none
 */
function pg_privacy_erase_section_names(array $keys)
{
    $labels = pg_privacy_erase_labels() + array('answer' => lang('The answer by e-mail'));

    return implode(', ', array_unique(array_map(function ($key) use ($labels) {
        return (string) ($labels[$key] ?? $key);
    }, $keys)));
}

/**
 * What the screens say of an unfinished erasure. Pure but for lang().
 *
 * @param stdClass $work
 * @return string
 */
function pg_privacy_erase_left_text($work)
{
    if (pg_privacy_erase_answer_left($work)) {
        return ($work->sending
                ? lang('The person\'s data is erased. The server stopped while the answer was being sent: it may have gone.')
                : lang('The person\'s data is erased. The answer has not been sent.'))
            . ' ' . lang('The request keeps the address only to send it.');
    }

    return (($work->failed)
            ? lang(array('string' => 'These sections could not be erased: {var:1}.', 'vars' => array(pg_privacy_erase_section_names($work->failed))))
            : lang('The erasure stopped before its end.'))
        . ' ' . lang('What is done stays done; finishing the erasure goes on with what is left.');
}

/**
 * The sections a dry run saw fail, as a warning; '' for none.
 *
 * @param string[] $keys
 * @param string   $class  more classes of the alert
 * @return string  markup
 */
function pg_privacy_erase_cannot_html(array $keys, $class = '')
{
    return $keys
        ? '<div class="alert theme-warning' . (($class !== '') ? ' ' . $class : '') . '">' . h(lang(array('string' => 'These sections cannot be erased now: {var:1}. The erasure would stay unfinished until they can.', 'vars' => array(pg_privacy_erase_section_names($keys))))) . '</div>'
        : '';
}

/**
 * The erase screen's card of the unfinished erasures: the day and who began
 * it, what is left, and the way to finish it. The person is not named, as
 * nothing of them is kept.
 *
 * @param stdClass[] $works  pg_privacy_erase_left_works()
 * @return string  markup, '' for none
 */
function pg_privacy_erase_left_card(array $works)
{
    $rows = '';

    foreach ($works as $work) {
        if ($work->whole) {
            continue;
        }

        $by = ($work->by > 0) ? (string) db_value("SELECT user_username FROM user WHERE user_id = '" . $work->by . "'") : '';
        $url = ($work->request > 0) ? 'privacy_centre.php?view=requests&request=' . $work->request . '&tab=answer' : 'privacy_erase.php?unfinished=' . $work->id;
        $rows .= '<div class="pg-list-row is-read"><div class="pg-list-row-main"><div class="pg-list-row-head"><span class="pg-list-row-title">'
            . h(get_absolute_time(array('timestamp' => $work->at, 'format' => 'plain_text')) . (($by !== '') ? ' · ' . $by : '')) . '</span></div>'
            . '<div class="pg-text-meta">' . h(pg_privacy_erase_left_text($work)) . '</div>'
            . '<div class="mt-3"><a class="pg-button pg-button-quiet pg-button-sm" href="' . h($url) . '">' . h(($work->request > 0) ? lang('Open the request') : lang('Finish the erasure')) . '</a></div></div></div>';
    }

    return ($rows !== '')
        ? '
            <div class="card overflow-hidden mb-12">
                <div class="card-header bg-reset border-0 pg-title-section">' . h(lang('Unfinished erasures')) . '</div>
                <div class="card-body"><div class="pg-look-rows">' . $rows . '</div></div>
            </div>'
        : '';
}
