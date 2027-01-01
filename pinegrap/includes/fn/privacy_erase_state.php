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
 * Loaded by the functions that erase, or that read what is left of an
 * erasure, each with its own require_once: no other request needs it.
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
 *                   (pg_privacy_gift_kept()), places
 *                   (pg_privacy_places_kept()), fediverse (listed: the ids
 *                   hold the records of a Fediverse account; none: no
 *                   account was given; '': not known); and of
 *                   this run alone cannot (entries the dry run saw fail),
 *                   tried (entries it has called),
 *                   steps (pg_privacy_erase_steps(), run before the person's
 *                   contact and account go), answer (callable or null, run
 *                   before the person's requests lose their address), kept
 *                   (callable or null, run once the answer has gone)
 */
function pg_privacy_erase_work(array $kept = array())
{
    $work = new stdClass();

    foreach (array('id' => '', 'request' => 0, 'at' => 0, 'by' => 0, 'tokens' => array(), 'contact_ids' => array(), 'user_ids' => array(), 'choice' => array(), 'language' => '',
        'ids' => array(), 'done' => array(), 'part' => array(), 'owed' => array(), 'failed' => array(), 'roots' => false, 'sending' => false, 'mailed' => false, 'unsent' => false, 'told' => false,
        'whole' => false, 'siblings' => array(), 'names_left' => array(), 'gifts' => array(), 'places' => array(), 'fediverse' => '') as $key => $empty) {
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
            if ($mark < $step[2]) {
                $work->steps[] = $step;
            } else {
                pg_privacy_erase_guard($work, $step[0], $step[1]);
            }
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
 * @return array[]  the entry a step belongs to, its callable, the mark it
 *                  runs before
 */
function pg_privacy_erase_steps(array $scope, array $marks)
{
    $queue = function () use ($scope) {
        _pg_privacy_erase_apply_webhook_queue('', array(), $scope, '');
    };

    return array(
        array('webhook_queue', $queue, 1),
        array('privacy_requests', function () use ($scope) {
            _pg_privacy_erase_unproven_requests($scope);
        }, 1),
        array('consent_log', function () use ($scope, $marks) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/consent_staff.php');
            pg_consent_log_erasure($scope, $marks);
        }, 1),
        // Once more while the contact still says who is meant, for the events
        // announced meanwhile: one stopped after it has gone could not look
        // for them.
        array('webhook_queue', $queue, 3),
        array('ws_events_in', function () use ($scope) {
            pg_privacy_erase_flows_again($scope);
        }, 3),
    );
}

/**
 * What the flows hold of the person, read and written once more: an event
 * announced after their sections ran waits there with the name, and a flow
 * would start from it later. Rows already emptied are not found again.
 *
 * @param array $scope  see pg_privacy_flow_scope()
 */
function pg_privacy_erase_flows_again(array $scope)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_flows.php');

    $scope = pg_privacy_flow_scope(array_filter($scope, function ($key) {
        return strpos((string) $key, 'flow_') !== 0;
    }, ARRAY_FILTER_USE_KEY));
    $work = pg_privacy_erase_work();
    $scope['work'] = $work;

    pg_privacy_erase_run($scope, true, pg_privacy_erase_flow_entries(pg_privacy_erase_tables()));

    if ($work->failed) {
        throw new RuntimeException('What the flows hold could not be written');
    }
}

/**
 * The entries found by what pg_privacy_flow_scope() lists. Pure.
 *
 * @param  array $tables  pg_privacy_erase_tables()
 * @return string[]
 */
function pg_privacy_erase_flow_entries(array $tables)
{
    return array_keys(array_filter($tables, function (array $spec) {
        return strpos((string) reset($spec['find']), 'flow_') === 0;
    }));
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

    if (isset($scope['number_meant'])) {
        $scope['number_meant'] = null;
    }

    // Nobody is meant, so nothing that waits is judged.
    unset($scope['waiting']);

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
 * The lists of ids nothing else finds again: what led to them is not kept,
 * or has gone before their section runs. Pure.
 *
 * @return string[]  scope keys
 */
function pg_privacy_erase_lone_ids()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_old_numbers.php');

    $by_number = array_map(function ($entry) {
        return 'number_' . $entry . '_ids';
    }, array_keys(pg_privacy_erase_number_finds(pg_privacy_erase_tables())));

    // The trail's line that led to a deleted contact's records goes with them.
    // So do the lines that led to the addresses they had before.
    $former = array('former_orders_ids', 'former_chat_conversations_ids');

    foreach (pg_privacy_erase_tables() as $entry => $spec) {
        if (array_intersect($spec['find'], array('emails', 'tokens', 'phones', 'feedback_hashes', 'bounce_keys'))) {
            $former[] = 'former_' . ($spec['table'] ?? $entry) . '_ids';
        }
    }

    return array_merge(array('remote_comment_ids', 'ap_follower_ids', 'ap_reaction_ids', 'request_ids'), $by_number, array_keys(pg_privacy_old_scope(array())), array_values(array_unique($former)));
}

/**
 * The lists a state that is too large leaves out, in this order: the longest
 * first, the contacts and accounts the others are read again by last. Pure.
 *
 * @param  array $ids  scope key => ids
 * @return string[]
 */
function pg_privacy_erase_ids_to_drop(array $ids)
{
    $sizes = array_map(function ($list) {
        return strlen((string) json_encode($list));
    }, array_diff_key($ids, array_flip(pg_privacy_erase_lone_ids())));
    arsort($sizes);
    $roots = array_intersect_key($sizes, array('contact_ids' => 0, 'user_ids' => 0));

    return array_keys(array_diff_key($sizes, $roots) + $roots);
}

/**
 * The person's privacy requests by their ids: their section runs last, when
 * the contact, the account and the address that lead to them have gone.
 *
 * @param array $scope  see pg_privacy_erase_scope()
 * @return int[]
 */
function pg_privacy_erase_request_ids(array $scope)
{
    $where = pg_privacy_erase_where(pg_privacy_erase_tables()['privacy_requests']['find'], $scope, 'privacy_requests');

    return (($where !== '') && pg_schema_has('privacy_requests', 'received_at'))
        ? _pg_privacy_export_ids(db_values("SELECT id FROM privacy_requests WHERE " . $where . " ORDER BY id")) : (array) $scope['request_ids'];
}

/**
 * The entries that find a row by a phone number alone, or by a mark made
 * from one: the state keeps no number, and nobody is asked for it again.
 * Pure.
 *
 * @param  array $tables  pg_privacy_erase_tables()
 * @return array[]  entry => its find columns of that kind
 */
function pg_privacy_erase_number_finds(array $tables)
{
    return array_filter(array_map(function (array $spec) {
        return array_intersect($spec['find'], array('phones', 'feedback_hashes'));
    }, $tables));
}

/**
 * The rows those entries find, by their ids: number_<entry>_ids.
 *
 * @param array $scope  see pg_privacy_erase_scope()
 * @return array[]
 */
function pg_privacy_erase_number_ids(array $scope)
{
    $tables = pg_privacy_erase_tables();
    $ids = array();

    foreach (pg_privacy_erase_number_finds($tables) as $entry => $find) {
        $table = $tables[$entry]['table'] ?? $entry;
        $where = pg_schema_has($table, (string) key($find)) ? pg_privacy_erase_where($find, $scope, $table) : '';
        $ids['number_' . $entry . '_ids'] = ($where === '') ? array() : _pg_privacy_export_ids(db_values("SELECT id FROM `" . $table . "` WHERE " . $where . " ORDER BY id"));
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

        // A submission, and an account, stays or goes as it was decided the
        // first time.
        $other = array('gone_form_ids' => 'kept_form_ids', 'kept_form_ids' => 'gone_form_ids', 'account_ids' => 'left_account_ids', 'left_account_ids' => 'account_ids');

        if (isset($other[$key])) {
            $now = array_diff($now, (array) ($work->ids[$other[$key]] ?? array()));
        }

        $scope[$key] = array_values(array_unique(array_merge(array_map('intval', $now), array_map('intval', $ids))));
    }

    // An erasure begun before the accounts left out were kept knows only
    // those it takes.
    if (!empty($scope['left_account_ids'])) {
        $scope['left_account_ids'] = array_values(array_diff($scope['left_account_ids'], $scope['account_ids'] ?? array()));
    }

    $scope['tokens'] = array_values(array_unique(array_merge($scope['tokens'], $work->tokens)));

    return $scope;
}

/**
 * Keep an erasure's state. One that is not kept yet (no id) is a dry run's
 * or a retention rule's and writes nothing. What does not fit is left out:
 * first the links of the names left, then the ids of records the marks still
 * keep findable, the others last.
 *
 * @param stdClass $work
 */
function pg_privacy_erase_keep($work)
{
    if ($work->id === '') {
        return;
    }

    $kept = array();

    foreach (array('request', 'at', 'by', 'tokens', 'contact_ids', 'user_ids', 'choice', 'language', 'done', 'part', 'owed', 'failed', 'roots', 'sending', 'mailed', 'unsent', 'told', 'whole', 'siblings', 'names_left', 'gifts', 'places', 'fediverse', 'ids') as $key) {
        $kept[$key] = $work->$key;
    }

    pg_config_text_save('privacy_erase_' . $work->id, pg_privacy_erase_kept_json($kept));
}

/**
 * What an erasure keeps, as text of at most 60,000 bytes. What is too large
 * goes in this order: the names left, the gifts and the places, the lists of ids another
 * reading finds again one by one until it fits, every list; a Fediverse account whose list went counts
 * as not known.
 *
 * @param  array $kept
 * @return string
 */
function pg_privacy_erase_kept_json(array $kept)
{
    $json = (string) json_encode($kept);

    foreach (array(100, 0) as $links) {
        if (strlen($json) > 60000) {
            $kept['names_left'] = array_map(function ($found) use ($links) {
                return array('ids' => array_slice((array) $found['ids'], 0, $links)) + $found;
            }, $kept['names_left']);

            foreach (array('gifts', 'places') as $list) {
                $kept[$list] = array_filter($kept[$list] ?? array(), function ($one) {
                    return $one['is'] !== 'left';
                });
            }

            $json = (string) json_encode($kept);
        }
    }

    foreach (pg_privacy_erase_ids_to_drop($kept['ids']) as $list) {
        if (strlen($json) <= 60000) {
            break;
        }

        unset($kept['ids'][$list]);
        $json = (string) json_encode($kept);
    }

    if (strlen($json) > 60000) {
        $json = (string) json_encode(array('ids' => array(), 'fediverse' => ($kept['fediverse'] === 'none') ? 'none' : '') + $kept);
    }

    return $json;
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

        // A number given to somebody else since is not the same contact.
        $contact_ids = array_filter(array_map('intval', $found['person']['contact_ids']), function ($id) use ($found, $work) {
            $held = $found['old']['held'][$id] ?? null;

            return ($held === null) || !$held['live'] || ($held['at'] < $work->at);
        });
        $shared = array_intersect($work->contact_ids, $contact_ids)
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
 * @param array    $input     people, address_only, number_only, former_only; answer (a
 *                            callable that sends the answer), kept (a
 *                            callable run once it has gone), language,
 *                            siblings (request ids), unsent, names_left,
 *                            gifts, places
 * @param int      $by        the user who erases
 * @param int      $request
 */
function pg_privacy_erase_start($work, array $scope, array $input, $by, $request)
{
    // An account given only when a known list is finished joins it; one whose
    // list is not known stays so.
    if (($work->id === '') || ($work->fediverse !== '')) {
        $work->fediverse = (!empty($scope['actors']) || ($work->fediverse === 'listed')) ? 'listed' : 'none';
    }

    if ($work->id === '') {
        $work->id = bin2hex(random_bytes(8));
        $work->at = time();
        $work->by = (int) $by;
        $work->choice = array('people' => is_array($input['people'] ?? null) ? array_values($input['people']) : array(), 'address_only' => !empty($input['address_only']), 'number_only' => !empty($input['number_only']), 'former_only' => !empty($input['former_only']));
    }

    $work->request = ((int) $request > 0) ? (int) $request : $work->request;
    $work->language = ($work->language !== '') ? $work->language : (string) ($input['language'] ?? '');
    $work->answer = $input['answer'] ?? null;
    $work->kept = $input['kept'] ?? null;
    $work->unsent = $work->unsent || !empty($input['unsent']);
    $work->siblings = array_values(array_unique(array_merge($work->siblings, array_map('intval', (array) ($input['siblings'] ?? array())))));
    $work->names_left = (array) ($input['names_left'] ?? $work->names_left);
    $work->gifts = (array) ($input['gifts'] ?? $work->gifts);
    $work->places = (array) ($input['places'] ?? $work->places);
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
 * What finishing an erasure does not reach of a Fediverse account, whose
 * address is not kept. Pure.
 *
 * @param stdClass $work
 * @param string[] $actors  the accounts typed now: their records are read anew
 * @return string  '' when nothing is to be said
 */
function pg_privacy_erase_fediverse_text($work, array $actors)
{
    // The state of one begun from a request names no account.
    if (($work->id === '') || ($work->request > 0) || $actors) {
        return '';
    }

    if ($work->fediverse === 'listed') {
        return lang('What the person\'s Fediverse account sent after the erasure began is not in it.');
    }

    return ($work->fediverse === '') ? lang('If a Fediverse account was given when the erasure began, erase it by its own address too.') : '';
}

/**
 * What the screens say of an erasure an order without its invoice holds:
 * which one and what to do first. Pure but for lang().
 *
 * @param array $waiting  pg_contact_orders_to_invoice()
 * @return string
 */
function pg_privacy_erase_invoice_text(array $waiting)
{
    $named = array(pg_contact_orders_named_text($waiting));

    return (array_sum(array_column($waiting, 'count')) === 1)
        ? lang(array('string' => 'Order {var:1} of this person has no invoice yet, and nobody could invoice it once the person is erased. Invoice the order, mark it as invoiced outside Pinegrap or cancel it first, then erase.', 'vars' => $named))
        : lang(array('string' => 'Orders {var:1} of this person have no invoice yet, and nobody could invoice them once the person is erased. Invoice the orders, mark them as invoiced outside Pinegrap or cancel them first, then erase.', 'vars' => $named));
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

/**
 * The stamp by which a program that keeps a copy of the shop finds what
 * changed (GET /orders, /returns and /withdrawals with modified_since,
 * GET /subscriptions with updated_since). Pure but for the schema probe.
 *
 * @param string $table
 * @return string an assignment of an UPDATE of the table, '' for a table
 *                without one
 */
function pg_privacy_erase_stamp_sql($table)
{
    if ($table === 'orders') {
        return pg_order_touch_placed_sql();
    }

    return (in_array($table, array('order_returns', 'order_withdrawals', 'subscriptions'), true) && pg_schema_has($table, 'updated_at'))
        ? 'updated_at = UNIX_TIMESTAMP()' : '';
}

/**
 * Runs the write of one section of an erasure and stamps its rows as changed,
 * so a program with a copy of them reads them again and loses the person too.
 * The ids are read first: once written, a row may no longer be found by the
 * person's address. Stamped last, so nobody reads the new stamp beside the
 * person's data.
 *
 * @param string   $table
 * @param string   $where the rows, as before the write
 * @param callable $write
 * @return void
 */
function pg_privacy_erase_stamped($table, $where, callable $write)
{
    $stamp = pg_privacy_erase_stamp_sql($table);
    $ids = ($stamp !== '') ? array_map('intval', (array) db_values("SELECT id FROM `" . $table . "` WHERE " . $where)) : array();

    $write();

    foreach (array_chunk($ids, 500) as $chunk) {
        db("UPDATE `" . $table . "` SET " . $stamp . " WHERE id IN (" . implode(', ', $chunk) . ")");
    }
}

/**
 * Count what erasing a person does to each table, and do it when $apply.
 * A table or a find column the site does not have yet is passed over, and
 * only the replaced columns it has are written. Each entry runs on its own:
 * one that fails is noted in the scope's 'work' and does not stop those
 * beside it, only the marked ones (pg_privacy_erase_goes()). The dry run
 * calls the same sections over no row, so one that cannot run is seen
 * before anything is erased.
 *
 * @param array      $scope  see pg_privacy_erase_scope(); work
 *                           (pg_privacy_erase_work()) when the caller reads
 *                           what failed or goes on with an earlier run
 * @param bool       $apply  false for the dry run
 * @param array|null $only   the entries to run (a retention rule's), null for all
 * @return array  key => action, rows (the rows found and not counted by an
 *                earlier run), for the entries with rows only
 */
function pg_privacy_erase_run(array $scope, $apply, $only = null)
{
    $name = lang('Deleted customer');
    $result = array();
    $work = $scope['work'] ?? pg_privacy_erase_work();

    // One entry: its rows counted, and written over.
    $section = function ($key, array $spec) use ($scope, $apply, $name, $work, &$result) {
        if (isset($spec['files'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_import_erase.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_import_run_erase.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_public_addresses.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_waiting_imports.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_notes.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_tables.php');
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_talks.php');

            // Only a retention rule names conversations.
            if ($key === 'ws_mail_conversations') {
                if (empty($scope['mail_conversation_ids'])) {
                    return;
                }

                require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_mail_conversations.php');
            }

            // Called with nothing to find too: an erasure ends the previews
            // that wait, whose new lines name no record.
            $files = function ($apply) use ($spec, $scope) {
                return (int) pg_privacy_erase_sure(function () use ($spec, $scope, $apply) {
                    return $spec['files']((array) ($scope[reset($spec['find'])] ?? array()), $apply);
                });
            };

            if ($apply) {
                pg_privacy_erase_begin($work, $key, $files(false));
            }

            $rows = $files($apply);

            $rows = $apply ? pg_privacy_erase_settle_section($work, $key, $spec, $rows) : pg_privacy_erase_new_rows($work, $key, $spec, $rows);

            if ($rows > 0) {
                $result[$key] = array('action' => $spec['action'], 'rows' => $rows);
            }

            return;
        }

        $table = isset($spec['table']) ? $spec['table'] : $key;

        if (!pg_schema_has($table)) {
            return;
        }

        $spec['find'] = array_filter($spec['find'], function ($column) use ($table) {
            return pg_schema_has($table, $column);
        }, ARRAY_FILTER_USE_KEY);

        $spec['fields'] = array_filter($spec['fields'], function ($column) use ($table) {
            return pg_schema_has($table, $column);
        }, ARRAY_FILTER_USE_KEY);

        $where = pg_privacy_erase_where($spec['find'], $scope, $table);

        // The rows a number led to when the erasure began.
        if (!empty($scope['number_' . $key . '_ids'])) {
            $where = _pg_privacy_export_any(array($where, _pg_privacy_export_in('id', $scope['number_' . $key . '_ids'])));
        }

        // An entry may narrow the rows its find columns match.
        if (($where !== '') && isset($spec['where'])) {
            $where = '(' . $where . ') AND ' . $spec['where'];
        }

        if (($where === '') || (($spec['action'] === 'anonymise') && !$spec['fields'])) {
            return;
        }

        $rows = (int) db_value("SELECT COUNT(*) FROM `" . $table . "` WHERE " . $where);

        // Nothing found. A section an earlier run stopped inside runs all
        // the same: its rows may be gone, and what hangs on them not.
        if (($rows === 0) && empty($work->part[$key])) {
            return;
        }

        $write = function ($where, array $scope) use ($key, $spec, $table, $name) {
            $hook = '_pg_privacy_erase_apply_' . $key;

            if (function_exists($hook)) {
                $hook($where, $spec['fields'], $scope, $name);
            } else {
                _pg_privacy_erase_write($table, $where, $spec['fields'], $name);
            }
        };

        if ($apply) {
            pg_privacy_erase_begin($work, $key, $rows);
            pg_privacy_erase_sure(function () use ($write, $where, $scope, $table) {
                pg_privacy_erase_stamped($table, $where, function () use ($write, $where, $scope) {
                    $write($where, $scope);
                });
            });
            $rows = pg_privacy_erase_settle_section($work, $key, $spec, $rows);
        } else {
            $rows = pg_privacy_erase_new_rows($work, $key, $spec, $rows);
            pg_privacy_erase_try($work, $key, function () use ($write, $where, $scope) {
                $write('(' . $where . ') AND (1 = 0)', pg_privacy_erase_empty_scope($scope));
            });
        }

        if ($rows > 0) {
            $result[$key] = array('action' => $spec['action'], 'rows' => $rows);
        }
    };

    foreach (pg_privacy_erase_order(pg_privacy_erase_tables()) as $key => $spec) {
        if (is_array($only) && !in_array($key, $only, true)) {
            continue;
        }

        if ($apply && !pg_privacy_erase_goes($work, (int) ($spec['last'] ?? 0))) {
            break;
        }

        pg_privacy_erase_guard($work, $key, function () use ($section, $key, $spec) {
            $section($key, $spec);
        }, $apply);
    }

    // A dry run leaves a whole one whole: only its request is still open.
    $work->whole = $apply ? !$work->failed : $work->whole;

    // The pages kept drawn still show what was just replaced.
    if ($apply && $result && function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    // An erasure answers every row no audit line says yet, those of a run
    // that ended before its line too.
    return ($apply && ($work->id !== '')) ? $work->owed : $result;
}

/**
 * Erase a person, or count what erasing them would do. Who may erase whom is
 * the export's rule (pg_privacy_export_allowed()); nobody erases their own
 * account. An erasure writes one audit line with the person token and the
 * counts, and no line per row: a row's before side would keep what was
 * just erased.
 *
 * A person with an open privacy request is not erased: the request is
 * answered or refused first (status 'request', with the requests found); an
 * erasure request erases through its own answer, the one let through. Nor
 * is a person whose information answer's download link still works and has
 * not been downloaded (status 'link', with those requests): the erasure
 * would delete the file the person was just sent.
 *
 * An erasure whose sections did not all succeed is not done (status
 * 'unfinished'): what is left is kept (includes/fn/privacy_erase_state.php),
 * and the same call goes on with it. Its audit line says partial, and a
 * second line comes when it is whole, each with its own rows. The caller
 * takes the erasures' turn first (pg_privacy_erase_turn()).
 *
 * @param array $input        see pg_privacy_export_find(); unfinished (the id
 *                            of the erasure to finish), answer (a callable
 *                            that sends the answer of the request let
 *                            through, asked once the person's data is gone
 *                            and before the request's address goes) and
 *                            language (that answer's)
 * @param array $operator     role, id
 * @param bool  $apply        false for the dry run
 * @param int   $let_through  the id of the request that asks for this
 *                            erasure, 0 for none
 * @param array|null $held    what the first reading held back of the imports
 *                            (pg_privacy_imports_hold()); given by itself
 * @return array  status (empty | refused | self | choose | request |
 *                link | invoice | not_found | address (finishing needs the person's
 *                address typed again) | unfinished | ok), work
 *                (pg_privacy_erase_work(), with an id when an erasure of
 *                this person is not finished), found, left (records left out as
 *                they name nobody), tables (see pg_privacy_erase_run()),
 *                wtables (the Data table rows linked to the submissions, see
 *                pg_privacy_wtable_form_tables()), threads (see
 *                pg_privacy_kept_threads()), bookings (those still to come,
 *                pg_privacy_erase_coming_bookings()), coming (what else is
 *                still to come for them, pg_privacy_coming()), unsure_forms (the
 *                submissions of an account that is or was staff, left as
 *                they are, pg_privacy_unsure_forms()),
 *                requests (the open ones that hold the erasure), links (see
 *                pg_privacy_erase_live_links()), to_invoice (the orders
 *                that wait for their invoice and hold the erasure,
 *                pg_contact_orders_to_invoice()), erp_audit_left (the ERP
 *                audit trail lines that keep a shared address), names_left
 *                (pg_privacy_names_left()), ws_places (the Workspace places
 *                that tag the contact, pg_privacy_ws_places()), scope (what it was read with),
 *                gifts (pg_privacy_gifts(); with refused in it nothing was
 *                erased), places (pg_privacy_places(), the same; with
 *                them alone and none ticked the status is unticked), ran (the erasure was written, whole or not)
 */
function pg_privacy_erase(array $input, array $operator, $apply = false, $let_through = 0, $held = null)
{
    // Asked before the first reading: an import may end while it is done.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_waiting_imports.php');
    $waits = $apply && ($held === null) && pg_privacy_imports_wait();
    $left_works = pg_privacy_erase_left_works();
    $begun = $left_works[(string) ($input['unfinished'] ?? '')] ?? pg_privacy_erase_left_of_request($let_through, $left_works);

    // Who was meant is known from the first time.
    if (($begun !== null) && !is_array($input['people'] ?? null) && !empty($begun->choice)) {
        $input = $begun->choice + $input;
    }

    $found = pg_privacy_export_find($input);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');
    $tokens = pg_person_marks($found['person']['emails']);
    $work = pg_privacy_erase_left_match($left_works, $found, $tokens, ($begun !== null) ? $begun->id : '') ?? pg_privacy_erase_work();
    $result = array('status' => 'ok', 'work' => $work, 'found' => $found, 'tables' => array(), 'wtables' => array(), 'threads' => array(), 'bookings' => array(), 'coming' => array(), 'unsure_forms' => array());

    // The rows of imports taken out before this reading are found no more.
    foreach ($held['tables'] ?? array() as $key => $rows) {
        $work->part[$key] = max((int) $rows, (int) ($work->part[$key] ?? 0));
    }

    // The checks also cover the accounts that hold one of the person's
    // addresses without being tied to them (a contact opened by id that has an
    // administrator's address): their orders, consents and mail would go.
    // Those accounts are checked, not erased.
    $users = $found['users'];

    if ($found['person']['emails']) {
        $users += _pg_privacy_export_users(_pg_privacy_export_in('user_email', $found['person']['emails']));
    }

    if ($work->user_ids) {
        $users += _pg_privacy_export_users(_pg_privacy_export_in('user_id', $work->user_ids));
    }

    if (pg_privacy_export_is_empty($found['person']) && ($work->id === '')) {
        $result['status'] = 'empty';
    } elseif (!pg_privacy_export_allowed($operator['role'] ?? 3, $operator['id'] ?? 0, $users)) {
        $result['status'] = 'refused';
    } elseif (isset($users[(int) ($operator['id'] ?? 0)])) {
        $result['status'] = 'self';
    }

    // Several people share the address and nobody is ticked.
    if (($result['status'] === 'ok') && !empty($found['choose'])) {
        $result['status'] = 'choose';
    } elseif (($result['status'] === 'ok') && pg_privacy_erase_needs_address($work, $tokens)) {
        $result['status'] = 'address';
    }

    if ($result['status'] !== 'ok') {
        return $result;
    }

    $scope = pg_privacy_erase_scope_kept(pg_privacy_erase_scope($found), $work);
    $scope['work'] = $work;

    // The request that asks for this erasure is the person's, whatever
    // contact it was tied to.
    if (is_array($scope['meant']) && ((int) $let_through > 0)) {
        $scope['request_ids'] = array_values(array_unique(array_merge((array) $scope['request_ids'], array((int) $let_through))));
    }

    $scope['request_ids'] = pg_privacy_erase_request_ids($scope);
    $scope = pg_privacy_erase_number_ids($scope) + $scope;

    $result['requests'] = pg_privacy_erase_open_requests($scope, $let_through);

    // One begun from another request that is still open is finished there:
    // its answer was written there.
    if (($work->request > 0) && ($work->request !== (int) $let_through)) {
        $asked = db_items("SELECT id, kind, status, received_at, due_at FROM privacy_requests WHERE (id = '" . $work->request . "') AND (status = 'open')");
        $result['requests'] = array_merge($asked, array_values(array_filter($result['requests'], function ($open) use ($work) {
            return (int) $open['id'] !== $work->request;
        })));
        $work->request = $asked ? $work->request : 0;
    }

    if ($result['requests']) {
        $result['status'] = 'request';

        return $result;
    }

    // The copy of their data the person was just sent waits to be taken:
    // erasing now would withdraw its link.
    $result['links'] = pg_privacy_erase_live_links($scope);

    if ($result['links']) {
        $result['status'] = 'link';

        return $result;
    }

    // A finished order without its invoice needs the contact as its buyer.
    // An erasure that has begun is finished all the same.
    $result['to_invoice'] = ($work->id === '') ? pg_contact_orders_to_invoice($scope['contact_ids'], pg_privacy_scope_held_except('orders', $scope, 'orders.')) : array();

    if ($result['to_invoice']) {
        $result['status'] = 'invoice';

        return $result;
    }

    // Read here and not with the scope, which the export and the retention
    // rules build too: it looks through the whole trail.
    $trail = _pg_privacy_erase_erp_audit_changes($scope, lang('Deleted customer'));
    $scope['erp_audit_ids'] = array_keys($trail['changes']);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_copied_texts.php');
    $scope = pg_privacy_copied_scope($scope, $found, $trail);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_imports.php');
    $scope = pg_privacy_import_scope($scope);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_sent_copies.php');
    $scope = pg_privacy_sent_copies_scope($scope);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_order_texts.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_vat_ids.php');
    $scope = pg_privacy_vat_scope($scope);
    // What the books still hold open with them.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_open_books.php');
    $scope = pg_privacy_open_books_scope($scope);
    $scope['line_watcher_ids'] = pg_privacy_line_watcher_ids(array_merge(pg_email_spellings($scope['plain_emails']), $scope['usernames']));

    // So is what the flows hold of them.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_flows.php');
    $scope = pg_privacy_waiting_scope($scope, $found, $input);
    $scope = pg_privacy_flow_scope($scope);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_webhook_queue.php');
    $scope = pg_privacy_webhook_scope($scope);
    // What waits under a shared number is asked about beside its records.
    $found = pg_privacy_number_with_waiting($found, $scope['waiting']->numbers, !empty($input['number_only']));
    $result['found'] = $found;
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_ws_records.php');
    $scope = pg_privacy_ws_scope($scope, (int) ($operator['id'] ?? 0));
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_public_addresses.php');
    // These lists too: a flow run that was emptied names nobody any more.
    $scope = pg_privacy_erase_scope_kept($scope, $work);
    $scope['public_addresses'] = pg_privacy_public_addresses($scope);
    $result['coming'] = pg_privacy_coming($scope['public_addresses'], $scope, time());
    $result['erp_audit_left'] = $trail['left'];
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_names_left.php');
    $scope = pg_privacy_ws_names_scope($scope);
    $result['names_left'] = pg_privacy_erase_names_left($work->names_left, pg_privacy_names_left($scope));
    // Asked while the contact is there: the tags name it by its number.
    $result['ws_places'] = pg_privacy_ws_places($scope, (int) ($operator['id'] ?? 0));
    // Other people's orders that went to them; a tick that is none of these
    // stops the erasure before anything is written.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_gift_recipients.php');
    $result['gifts'] = pg_privacy_gifts($scope, $found, (array) ($input['gift_recipients'] ?? array()));
    $apply = $apply && !$result['gifts']['refused'];
    // So is a tick that is no place of their orders with the address.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_order_places.php');
    $result['places'] = pg_privacy_places($scope, (array) ($input['order_places'] ?? array()));
    $apply = $apply && !$result['places']['refused'];
    $result['scope'] = $scope;
    $result['wtables'] = $scope['wtable_form_rows'];
    $result['threads'] = $scope['threads'];
    $result['bookings'] = pg_privacy_erase_coming_bookings($scope, time());
    $result['coming'] = array_merge($result['coming'], pg_privacy_coming_bookings($scope, time()));
    $result['unsure_forms'] = pg_privacy_unsure_forms($scope);
    $result['tables'] = pg_privacy_erase_run($scope, false);
    $result['left'] = pg_privacy_address_left();
    $marks = is_array($scope['meant']) ? pg_privacy_address_marks($scope['emails'], $scope['meant']['own'], pg_privacy_address_left_by()) : array();

    // The records of a shared number, left out without their tick or under
    // another name: the line counts them, the screens say them beside the
    // tick.
    $of_number = pg_privacy_number_left($found);
    $left = $result['left'] + $of_number['left'] + pg_privacy_former_left($found)['left'];
    $marks = array_merge($marks, pg_privacy_former_marks($found), array_values(array_filter(array_map('pg_privacy_number_token', $of_number['numbers']), 'strlen')));

    if ($apply && $waits) {
        // Everything is read once more: a running import wrote until now. An
        // import that could not be held is tried again by its section.
        $held = array('marks' => array(), 'tables' => array());
        pg_privacy_erase_guard($work, 'waiting_imports', function () use ($scope, &$held) {
            $held = pg_privacy_imports_hold($scope);
        });
        $result = pg_privacy_erase($input, $operator, true, $let_through, $held);

        if (empty($result['ran'])) {
            pg_privacy_imports_let_go($held);
        }

        return $result;
    }

    $work->steps = pg_privacy_erase_steps($scope, $marks);

    if ($apply && ($result['tables'] || $work->cannot || ($work->id !== '') || $result['places']['chosen'])) {
        // Done and said already, or said to be left and still so: no second
        // line of the same.
        $closing = $work->whole && !$work->owed;
        $told = $work->told;
        pg_privacy_erase_start($work, $scope, array('names_left' => $result['names_left'], 'gifts' => pg_privacy_gift_kept($work->gifts, $result['gifts']), 'places' => pg_privacy_places_kept($work->places, $result['places'])) + $input, (int) ($operator['id'] ?? 0), $let_through);
    }

    if (!$result['tables'] && !$work->cannot && ($work->id === '') && !$result['places']['chosen']) {
        $result['status'] = $result['places']['rows'] ? 'unticked' : 'not_found';
    } elseif ($apply) {
        $result['ran'] = true;
        pg_privacy_erase_guard($work, 'ship_tos', function () use ($work) {
            pg_privacy_gift_write(pg_privacy_gift_kept_ids($work->gifts, 'chosen'), true, lang('Deleted customer'));
            $work->gifts = pg_privacy_gift_kept_mark($work->gifts, 'chosen', 'replaced');
        });
        pg_privacy_erase_guard($work, 'form_data', function () use ($work) {
            pg_privacy_place_write(array_map('strval', pg_privacy_gift_kept_ids($work->places, 'chosen')), lang('Deleted customer'));
            $work->places = pg_privacy_gift_kept_mark($work->places, 'chosen', 'replaced');
        });
        $result['tables'] = pg_privacy_erase_run($scope, true);
        pg_privacy_erase_guard($work, 'webhook_queue', function () use ($scope) {
            _pg_privacy_erase_apply_webhook_queue('', array(), $scope, '');
        });
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/lone_box_people.php');
        pg_lone_box_forget($scope);

        // The line and the state that says it is written, together.
        db_q("START TRANSACTION");

        if ($result['tables'] || pg_privacy_gift_kept_ids($work->places, 'replaced') || !($work->whole ? $closing : $told)) {
            pg_audit('erase', 'person', 0, array(), pg_privacy_erase_audit_entry($scope, $result['tables'], $left, $marks, pg_privacy_names_left_entry($result['names_left']) + pg_privacy_ws_places_entry($result['ws_places']) + pg_privacy_gift_entry($work->gifts) + pg_privacy_places_entry($work->places), pg_privacy_old_left_entry($found)), '');
            $work->gifts = pg_privacy_gift_kept_mark($work->gifts, 'replaced', 'told');
            $work->places = pg_privacy_gift_kept_mark($work->places, 'replaced', 'told');
        }

        pg_privacy_erase_close($work);
        db_q("COMMIT");
        $result['gifts'] = pg_privacy_gift_result($work->gifts, $result['gifts']);
        $result['places'] = pg_privacy_places_result($work->places, $result['places']);
    }

    if (empty($result['ran'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_own_memory.php');
        $result['names_left'] = pg_privacy_own_memory_unsaid($result['names_left']);
    }

    if ($apply && ($result['status'] === 'ok')) {
        $result['status'] = $work->whole ? 'ok' : 'unfinished';
    }

    return $result;
}
