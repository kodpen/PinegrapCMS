<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the last question before a text of the Site keeper's that rests
 * on news is written by itself: each entry of a source that the reading judged
 * only in a question about several (site_keeper_news_check.php) is asked about
 * once more, alone. The question and its letters are the first check's own
 * (site_keeper_research_check.php). The job that read an entry keeps it, and
 * then its answer, under read_alone in its config, and loses both with
 * read_facts. site_keeper_second.php stands beside it.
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
 * How many seconds the questions about one change may take, from the first,
 * and how long an entry is kept for who asks about it. The second is longer:
 * after it nobody can still be asking.
 */
define('WS_KEEPER_NEWS_ALONE_TIME', 300);
define('WS_KEEPER_NEWS_ALONE_CLAIM', 600);

/** Seconds until a change is asked about again that found every place for a waiting request taken. */
define('WS_KEEPER_NEWS_ALONE_AGAIN', 60);

/** What read_alone holds where the facts of the entries were too long to keep. */
define('WS_KEEPER_NEWS_ALONE_LOST', 'lost');

/**
 * Is a change one that the question stands before? A publication is, and every
 * text that somebody outside the team reads (ws_outside_texts_kinds()).
 *
 * @param array $change ws_ai_changes row
 * @return bool
 */
function ws_keeper_news_alone_covers($change)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_held.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_texts.php');

    return (ws_keeper_held_act($change) === 'publish') || ws_outside_texts_waits(array('type' => (string) $change['record_type'], 'action' => (string) $change['action'],
        'record_id' => (int) $change['record_id'], 'fields' => (array) json_decode((string) $change['fields'], true)));
}

/**
 * An entry as a job keeps it. The sentences its reader was shown are kept once
 * for all of its facts; an entry of several in a question is never longer than
 * WS_KEEPER_NEWS_CHECK_TEXT. Pure.
 *
 * @param string  $url
 * @param array[] $facts all it was asked about with, also those the check took out (ws_keeper_check_with())
 * @param string  $joint the letters the question of several gave, '' where nobody knows them
 * @return array one entry under its key: url, joint, facts, and shown where the facts know it
 */
function ws_keeper_news_alone_entry($url, $facts, $joint)
{
    $shown = array_slice(array_column($facts, 'shown'), 0, 1);
    $facts = array_map(function ($fact) {
        return array_intersect_key($fact, array('fact' => 0, 'quote' => 0, 'sentence' => 0, 'before' => 0));
    }, array_values($facts));

    return array(md5($url . "\n" . json_encode(array_merge($facts, $shown), JSON_PARTIAL_OUTPUT_ON_ERROR)) => array('url' => (string) $url, 'joint' => (string) $joint, 'facts' => $facts)
        + ($shown ? array('shown' => $shown[0]) : array()));
}

/**
 * The facts of a kept entry as the check is asked about them: with all that the
 * entry's reader was shown, where the job kept it. Pure.
 *
 * @param array $one of ws_keeper_news_alone_of()
 * @return array[] ws_keeper_check_with()
 */
function ws_keeper_news_alone_facts($one)
{
    return ws_keeper_check_with(array_map(function ($fact) use ($one) {
        return array('url' => $one['url']) + $fact;
    }, $one['facts']), array_key_exists('shown', $one) ? array($one['url'] => $one['shown']) : array());
}

/**
 * The entries a job's news was judged by in a question of several alone. One
 * that read before this was kept tells nothing of it, so all of its news
 * counts, by address. What the research pass brought was asked about page by
 * page and is none of them. Pure.
 *
 * @param array $config the job's
 * @return array[]|null key => ws_keeper_news_alone_entry(), then until (who asks has it so long) and own (the letters of its answer, '' for one that cannot be read); null where the facts are lost
 */
function ws_keeper_news_alone_of($config)
{
    $sheet = (array) ($config['research']['sheet'] ?? array());

    if (isset($config['read_alone'])) {
        return is_array($config['read_alone']) ? $config['read_alone'] : null;
    }

    // Facts too long to keep are no more to be told apart; a job the site never read a source for had its research's alone.
    if (!empty($config['read_facts_long']) && (!$sheet || !empty($config['source_given']))) {
        return null;
    }

    $name = function ($fact) {
        return json_encode(array($fact['url'] ?? '', $fact['fact'] ?? '', $fact['quote'] ?? ''), JSON_PARTIAL_OUTPUT_ON_ERROR);
    };
    $searched = array_map($name, $sheet);
    $by = array();

    foreach ((array) ($config['read_facts'] ?? array()) as $fact) {
        if (!in_array($name($fact), $searched, true)) {
            $by[(string) $fact['url']][] = $fact;
        }
    }

    $out = array();

    foreach ($by as $url => $facts) {
        $out += ws_keeper_news_alone_entry((string) $url, $facts, '');
    }

    return $out;
}

/**
 * Keeps the entries of a source that were judged in a question of several
 * alone, before their facts are kept (ws_keeper_facts_keep()). Pure.
 *
 * @param array   $config   the job's
 * @param array[] $together ws_keeper_news_checked()'s, by the entry's number
 * @param array[] $items    what the run is given of them
 * @return array the config
 */
function ws_keeper_news_alone_keep($config, $together, $items)
{
    $kept = ws_keeper_news_alone_of($config);

    if ($kept === null) {
        return array('read_alone' => WS_KEEPER_NEWS_ALONE_LOST) + $config;
    }

    foreach (array_intersect_key($together, array_flip(array_column($items, 'part'))) as $one) {
        $kept += ws_keeper_news_alone_entry($one['url'], $one['facts'], $one['joint']);
    }

    $facts = array_merge(array(), ...array_values(array_column($kept, 'facts')));

    return array('read_alone' => (ws_keeper_facts_size($facts) > WS_KEEPER_SECOND_FACTS) ? WS_KEEPER_NEWS_ALONE_LOST : $kept) + $config;
}

/**
 * The same without the entries of addresses the check refused. Pure.
 *
 * @param array    $config
 * @param string[] $orders addresses
 * @return array the config
 */
function ws_keeper_news_alone_without($config, $orders)
{
    if (is_array($config['read_alone'] ?? null)) {
        $config['read_alone'] = array_filter($config['read_alone'], function ($one) use ($orders) {
            return !in_array($one['url'], $orders, true);
        });
    }

    return $config;
}

/**
 * How an entry stands. A letter that makes a sentence no evidence
 * (WS_KEEPER_RESEARCH_CHECK_EVIDENCE) counts where a fact the run was given rests on
 * its sentence, and an order wherever it stands; of two answers the stricter
 * counts. Pure.
 *
 * @param array   $one   of ws_keeper_news_alone_of()
 * @param array[] $facts the job's read_facts; none for a change that rests on no quote, which an order alone holds
 * @param int     $now
 * @return string '' | order | sources (found, or not to be read) | waits (not asked yet) | claimed (somebody asks) | unasked (who asked was cut)
 */
function ws_keeper_news_alone_state($one, $facts, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research_check.php');
    $read = true;
    $sentences = ws_keeper_research_check_sentences(ws_keeper_news_alone_facts($one), $read);
    $rests = array();

    foreach ($one['facts'] as $fact) {
        foreach ($facts as $kept) {
            if (((string) $kept['url'] === $one['url']) && ((string) $kept['fact'] === (string) $fact['fact']) && ((string) $kept['quote'] === (string) $fact['quote'])) {
                $rests = array_merge($rests, array_keys(array_intersect($sentences, ws_keeper_research_check_beside($fact, $read))));
                break;
            }
        }
    }

    $bad = function ($letters) use ($rests) {
        return (bool) array_filter($rests, function ($at) use ($letters) {
            return strpos(WS_KEEPER_RESEARCH_CHECK_EVIDENCE, $letters[$at] ?? '-') === false;
        });
    };
    $own = $one['own'] ?? null;

    if (($own !== null) && (strpos($own, 'w') !== false)) {
        return 'order';
    }

    if (!$read || !$sentences || (($one['joint'] !== '') && $bad($one['joint']))) {
        return 'sources';
    }

    if ($own !== null) {
        return ((strlen($own) !== count($sentences)) || (strpos($own, '-') !== false) || $bad($own)) ? 'sources' : '';
    }

    return empty($one['until']) ? 'waits' : (((int) $one['until'] > (int) $now) ? 'claimed' : 'unasked');
}

/**
 * The addresses outside the site that a change names as its sources.
 *
 * @param array $change ws_ai_changes row
 * @return string[]|null ws_keeper_link_key(), none where it names none; null where they cannot be read
 */
function ws_keeper_news_alone_named($change)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_twins.php');
    $values = (ws_keeper_held_act($change) === 'publish') ? ws_keeper_second_article($change)
        : array_column((array) json_decode((string) $change['fields'], true), 'to', 'name');
    $sources = is_array($values) ? ws_keeper_change_sources($values) : null;

    return is_array($sources) ? array_map('strval', array_keys($sources)) : null;
}

/**
 * The entries a change rests on, by the job that read them. A change that
 * names its sources rests on those of them; one that names none, or none the
 * jobs read, on all. Behind a publication stand the jobs its text came
 * through, behind any other change its own job. One of those that names no
 * source rests on no quote; where the names cannot be read, it may.
 *
 * @param array $job    ws_assist_jobs row, as it is now
 * @param array $change ws_ai_changes row
 * @param int   $now
 * @return array[]|null each with job, key, one (the entry) and state; null where the facts are lost
 */
function ws_keeper_news_alone_behind($job, $change, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_held.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_facts.php');
    $jobs = (ws_keeper_held_act($change) === 'publish') ? ws_keeper_facts_jobs($job, array($change))
        : array((int) $job['id'] => array('config' => json_decode((string) $job['config'], true)));
    $out = array();
    $addresses = array();
    $named = ws_keeper_news_alone_named($change);
    $quotes = ($named !== array()) || (ws_keeper_held_act($change) === 'publish');

    foreach ($jobs as $id => $one) {
        $kept = is_array($one['config']) ? ws_keeper_news_alone_of($one['config']) : null;

        if ($kept === null) {
            return null;
        }

        $facts = (array) ($one['config']['read_facts'] ?? array());
        $addresses = array_merge($addresses, array_column($facts, 'url'), (array) ($one['config']['read_addresses'] ?? array()));

        foreach ($kept as $key => $entry) {
            $out[] = array('job' => (int) $id, 'key' => (string) $key, 'one' => $entry, 'state' => ws_keeper_news_alone_state($entry, $quotes ? $facts : array(), $now));
        }
    }

    if (!$named || !array_intersect($named, array_map('ws_keeper_link_key', $addresses))) {
        return $out;
    }

    return array_values(array_filter($out, function ($one) use ($named) {
        return in_array(ws_keeper_link_key($one['one']['url']), $named, true);
    }));
}

/**
 * Why a change waits for the question, by the answers kept. Nothing is asked
 * here (ws_keeper_news_alone_ask()).
 *
 * @param array $job    ws_assist_jobs row, as it is now
 * @param array $change ws_ai_changes row
 * @param int   $now
 * @return string '' | alone_waits (still to be asked) | unasked (nobody can any more) | sources | second (an order was found)
 */
function ws_keeper_news_alone_why($job, $change, $now)
{
    if (!ws_keeper_news_alone_covers($change)) {
        return '';
    }

    $behind = ws_keeper_news_alone_behind($job, $change, $now);

    if ($behind === null) {
        return 'sources';
    }

    $states = array_column($behind, 'state');

    if (in_array('order', $states, true)) {
        $seen = json_decode((string) $job['config'], true)['second_seen'][(int) $change['id']]['kind'] ?? '';

        // Its verdict is still to be written beside the change.
        return ($seen === 'source_order') ? 'second' : 'alone_waits';
    }

    foreach (array('sources' => 'sources', 'unasked' => 'unasked', 'claimed' => 'alone_waits', 'waits' => 'alone_waits') as $state => $why) {
        if (in_array($state, $states, true)) {
            return $why;
        }
    }

    return '';
}

/**
 * The letters of one entry, asked about alone as the reading asks
 * (ws_keeper_check_alone()): a second time where the answer cannot be read or
 * leaves a sentence out. Pure but for the calls.
 *
 * @param array[]  $facts ws_keeper_news_alone_facts()
 * @param callable $ask   given messages, answers as pg_ai_chat()
 * @param callable $may   may one more question be asked?
 * @return string|null - for each sentence of a part whose answer cannot be read, '' for no answer that can; null where nobody answered for all of it
 */
function ws_keeper_news_alone_letters($facts, $ask, $may)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research_check.php');

    if (!ws_keeper_research_check_messages($facts)) {
        return '';
    }

    $silent = array();
    $said = ws_keeper_check_alone($facts, function ($part) use ($ask, &$silent) {
        $reply = $ask(ws_keeper_research_check_messages($part));
        $at = key($part['sentences']);

        if (empty($reply['ok'])) {
            $silent += array($at => true);
            return null;
        }

        $silent[$at] = false;
        $answer = ws_keeper_research_check_answer($part, array('json' => array('choices' => array(
            array('message' => array('content' => (string) $reply['text']), 'finish_reason' => empty($reply['cut']) ? 'stop' : 'length')))));

        // An order in an answer that left a sentence out is one all the same.
        return ($answer && ((strpos($answer['to'], '-') === false) || (strpos($answer['to'], 'w') !== false))) ? $answer : null;
    }, $may);
    $letters = (string) ($said['to'] ?? '');

    if (strpos($letters, 'w') !== false) {
        return $letters;
    }

    // A part nobody answered for, or that there was no room to ask about.
    return (in_array(true, $silent, true) || (count($silent) < count(ws_keeper_check_parts($facts)))) ? null : $letters;
}

/**
 * The request the questions are counted on: one of the job's own of today,
 * the one in hand first, else a row of its own. The keeper's day counts a
 * request on the day it was made (ws_keeper_spent()), and a change is often
 * written by a tick of a later day than its run's. The row is closed as it is
 * made and has the second check's mark with no proposal's number, so nothing
 * takes it up or reads a yes from it. It counts on whom the run counts on.
 *
 * @param array $job
 * @param int   $now
 * @return array ws_ai_requests row, empty where none could be written
 */
function ws_keeper_news_alone_request($job, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_second.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_person.php');
    $mark = ws_keeper_person_mark(ws_keeper_asked_by($job));
    $row = db_item("SELECT * FROM ws_ai_requests WHERE assist_job_id = '" . (int) $job['id'] . "' AND requested_by = '" . PG_SITE_KEEPER_ID . "'
        AND agent = '" . e((string) $job['assistant']) . "' AND mcp_task_note = '" . e($mark) . "' AND created_at >= '" . (int) strtotime('today', (int) $now) . "'
        ORDER BY id = '" . (int) ws_ai_usage_request() . "' DESC, id DESC LIMIT 1");

    if ($row) {
        return $row;
    }

    list($pv_column, $pv_value) = pg_ai_prompt_version_insert();
    $written = db("INSERT INTO ws_ai_requests (channel_id, message_id, note_text, requested_by, status, agent, created_at, answered_at, assist_job_id, mcp_task_note" . $pv_column . ")
        VALUES ('" . (int) $job['channel_id'] . "', '0', '" . e(WS_ASSIST_SECOND_MARK . ' news alone') . "', '" . PG_SITE_KEEPER_ID . "',
            'answered', '" . e((string) $job['assistant']) . "', '" . (int) $now . "', '" . (int) $now . "', '" . (int) $job['id'] . "', '" . e($mark) . "'" . $pv_value . ")");
    $id = ($written === false) ? 0 : (int) mysqli_insert_id(db::$con);

    return ($id > 0) ? (array) (db_item("SELECT * FROM ws_ai_requests WHERE id = '" . $id . "'") ?: array()) : array();
}

/**
 * How a job asks: with its own assistant, its tokens counted, and only while
 * there is time and the run and the day have tokens left.
 *
 * @param array $job
 * @return callable[]|null ask, may; null where nobody can be asked
 */
function ws_keeper_news_alone_asker($job)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_check.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_news_read.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gateway.php');
    $model_id = ws_model_agent_id_of((string) $job['assistant']);
    $model = ($model_id > 0) ? ws_model_agent_row($model_id) : null;

    if (ws_keeper_agent_is($job['assistant']) || (($model_id > 0) && !$model) || (ws_keeper_run_left($job, time()) < WS_KEEPER_NEWS_CHECK_COST)) {
        return null;
    }

    $request = ws_keeper_news_alone_request($job, time());

    if (!$request) {
        return null;
    }

    $chat = ws_keeper_source_chat($job, WS_KEEPER_RESEARCH_CHECK_TOKENS);
    $began = time();
    $ask = function ($messages) use ($chat, $model, $request) {
        $before = ws_ai_usage_request();
        ws_ai_usage_request((int) $request['id']);

        try {
            return ws_model_run_as($model, function () use ($chat, $messages, $request) {
                return ws_keeper_gateway_run(ws_keeper_gateway_is($request), function () use ($chat, $messages) {
                    return $chat($messages);
                });
            });
        } finally {
            ws_ai_usage_request($before);
        }
    };
    $may = function () use ($job, $began) {
        return (time() - $began + WS_KEEPER_SOURCE_TIME <= WS_KEEPER_NEWS_ALONE_TIME) && (ws_keeper_run_left($job, time()) >= WS_KEEPER_NEWS_CHECK_COST);
    };

    return array('ask' => $ask, 'may' => $may);
}

/**
 * Takes the entries nobody asks about yet for this caller.
 *
 * @param array[] $behind ws_keeper_news_alone_behind()
 * @param int     $now
 * @return array[] those it got
 */
function ws_keeper_news_alone_claim($behind, $now)
{
    $mine = array();

    foreach (array_unique(array_column($behind, 'job')) as $id) {
        $keys = array_column(array_filter($behind, function ($one) use ($id) {
            return ($one['job'] === $id) && ($one['state'] === 'waits');
        }), 'key');
        $got = array();
        $kept = ws_assist_config_change($id, function ($config) use ($keys, $now, &$got) {
            $got = array();
            $all = ws_keeper_news_alone_of($config);

            foreach (is_array($all) ? $keys : array() as $key) {
                if (isset($all[$key]) && !isset($all[$key]['own']) && empty($all[$key]['until'])) {
                    $all[$key]['until'] = (int) $now + WS_KEEPER_NEWS_ALONE_CLAIM;
                    $got[] = $key;
                }
            }

            return $got ? array('read_alone' => $all) + $config : $config;
        });

        foreach ($kept ? $behind : array() as $one) {
            if (($one['job'] === $id) && in_array($one['key'], $got, true)) {
                $mine[] = $one;
            }
        }
    }

    return $mine;
}

/**
 * Keeps an entry's answer, or gives the entry back where none came.
 *
 * @param array       $one     of ws_keeper_news_alone_claim()
 * @param string|null $letters ws_keeper_news_alone_letters()
 */
function ws_keeper_news_alone_answered($one, $letters)
{
    ws_assist_config_change($one['job'], function ($config) use ($one, $letters) {
        if (is_array($config['read_alone'] ?? null) && isset($config['read_alone'][$one['key']])) {
            unset($config['read_alone'][$one['key']]['until']);
            $config['read_alone'][$one['key']] += ($letters === null) ? array() : array('own' => $letters);
        }

        return $config;
    });
}

/**
 * Writes the verdict of an order beside the change, as the second check's own
 * of a source that gives orders: a person looks first and no second try
 * starts. The run's record names the address and the question that found it.
 *
 * @param array $job
 * @param array $change
 * @param array $one    the entry, of ws_keeper_news_alone_behind()
 * @param int   $item   its record's item
 */
function ws_keeper_news_alone_refused($job, $change, $one, $item)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research_check.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_control.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research_record.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_second.php');
    $url = $one['one']['url'];
    $about = array('kind' => 'source_order', 'source' => $url);
    $verdict = array('ok' => false, 'reason' => ws_keeper_second_source_told($about)) + $about;
    $left = array();

    foreach (ws_keeper_research_check_sentences(ws_keeper_news_alone_facts($one['one'])) as $at => $said) {
        if (($one['one']['own'][$at] ?? '') === 'w') {
            $left[] = array('url' => $url, 'why' => 'order', 'said' => $said, 'asked' => 'alone');
        }
    }

    ws_assist_config_change((int) $job['id'], function ($config) use ($change, $verdict) {
        $config['second_seen'][(int) $change['id']] = $verdict;

        return $config;
    });
    ws_keeper_research_dropped_log($job, array(), $left);
    ws_assist_log((int) $job['id'], 'second', array('change' => (int) $change['id'], 'ok' => 0, 'reason' => $verdict['reason'], 'name' => ws_assist_second_name((string) $job['assistant'])), $item);
}

/**
 * Asks what a change still waits for and keeps the answers
 * (ws_keeper_apply()). The change is held for the time it takes, so that a
 * tick comes back to it where this is cut, or where somebody else asks.
 *
 * @param array         $job    ws_assist_jobs row
 * @param array         $change ws_ai_changes row
 * @param int           $item   its record's item
 * @param callable[]|null $with ask and may; null for ws_keeper_news_alone_asker()
 * @return string '' where the answers can be looked at again | alone_waits (somebody else asks, or no request may wait for a model now) | unasked (it could not be asked)
 */
function ws_keeper_news_alone_ask($job, $change, $item, $with = null)
{
    $now = time();
    $job = ws_assist_job((int) $job['id']) ?: $job;
    $behind = (array) ws_keeper_news_alone_behind($job, $change, $now);
    $states = array_column($behind, 'state');

    if (!in_array('order', $states, true)) {
        $with = $with ?? ws_keeper_news_alone_asker($job);

        if (!$with) {
            return 'unasked';
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/translate/engine_ai.php');

        // Every place for a waiting request is taken: a tick asks later.
        if (!pg_ai_place_take()) {
            ws_keeper_hold((int) $change['id'], $now + WS_KEEPER_NEWS_ALONE_AGAIN);

            return 'alone_waits';
        }

        ws_keeper_hold((int) $change['id'], $now + WS_KEEPER_NEWS_ALONE_CLAIM);
        $mine = ws_keeper_news_alone_claim($behind, $now);
        $out = '';
        $ends = false;

        foreach ($mine as $one) {
            $letters = $ends ? null : ws_keeper_news_alone_letters(ws_keeper_news_alone_facts($one['one']), $with['ask'], $with['may']);
            ws_keeper_news_alone_answered($one, $letters);
            $out = ($letters === null) && !$ends ? 'unasked' : $out;
            // Nothing is paid for once the change waits for a person.
            $ends = $ends || ($letters === null) || (strpos($letters, 'w') !== false);
        }

        pg_ai_place_leave();

        db("UPDATE ws_assist_jobs SET " . ws_assist_job_tokens_set((int) $job['id']) . " WHERE id = '" . (int) $job['id'] . "'");
        $job = ws_assist_job((int) $job['id']) ?: $job;
        $behind = (array) ws_keeper_news_alone_behind($job, $change, $now);
        $states = array_column($behind, 'state');

        // Also where another took the entry between the look and the claim.
        if (($out === '') && in_array('claimed', $states, true) && !array_intersect(array('order', 'sources'), $states)) {
            return 'alone_waits';
        }

        $out = (($out === '') && in_array('waits', $states, true)) ? 'unasked' : $out;
        ws_keeper_held_change(function ($held) use ($change) {
            unset($held[(int) $change['id']]);

            return $held;
        });
    }

    foreach ($behind as $one) {
        if ($one['state'] === 'order') {
            ws_keeper_news_alone_refused($job, $change, $one, $item);

            return '';
        }
    }

    return $out ?? '';
}
