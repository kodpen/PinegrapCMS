<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - "Use by person" in Site Settings > Assistants and agents: how
 * many requests each person asked of the assistants in a period, how many
 * tokens they spent, their share and their last question's time, with the
 * switch "May use assistants" beside each. Figures, names and times only:
 * nothing of a request's words, answer or place is read.
 *
 * Shut, the row costs nothing: its figures come from api.php
 * assistant_use_by_person (includes/panel/assistant_use.php) when the row
 * is opened or its period changes. Administrators only.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

// People drawn at once; "Show more" draws as many again.
define('WS_ASSISTANT_USE_PAGE', 25);

/**
 * The periods of the row's segment, in its order.
 *
 * @return array key => label
 */
function ws_assistant_use_periods()
{
    return array(
        '7d'    => lang('Last 7 days'),
        '30d'   => lang('Last 30 days'),
        'month' => lang('This month'),
    );
}

/**
 * Who may read the figures and turn the switches: a signed-in
 * Administrator, as the row is drawn for. Pure.
 *
 * @param mixed $viewer ws_viewer() or a user row: id, role
 * @return bool
 */
function ws_assistant_use_may($viewer)
{
    if (!is_array($viewer) || ((int) ($viewer['id'] ?? 0) <= 0)) {
        return false;
    }

    // A missing or null role is no role 0.
    $role = $viewer['role'] ?? null;

    return (is_int($role) || (is_string($role) && ctype_digit($role))) && ((int) $role === 0);
}

/**
 * A period's bounds: the last 7 or 30 days up to now, or this month from
 * its first midnight. An unknown period is the last 30 days. Pure.
 *
 * @param mixed $period
 * @param int   $now
 * @return array period, from, to
 */
function ws_assistant_use_bounds($period, $now)
{
    $now = (int) $now;
    $period = (is_string($period) && array_key_exists($period, array('7d' => 1, '30d' => 1, 'month' => 1))) ? $period : '30d';

    if ($period === 'month') {
        return array('period' => 'month', 'from' => mktime(0, 0, 0, (int) date('n', $now), 1, (int) date('Y', $now)), 'to' => $now);
    }

    $days = ($period === '7d') ? 7 : 30;

    return array('period' => $period, 'from' => $now - $days * 86400, 'to' => $now);
}

/**
 * The one query of a read: each person's requests, tokens and last
 * question in the period. Every status is named so the period is bounded
 * on idx_status (status, created_at) as a range of each; the hint keeps
 * MariaDB from scanning the table, which it chose even for a week of two
 * years' rows (3.8 ms against 48 ms on 100,000). What no person asked is
 * left out: a flow's assistant job (a rehearsal of the Site keeper's duty is
 * the person's who started it), a record change an application proposed
 * by itself (ws_proposal_where()) and a wake of an agent no person caused
 * (ws_agent_wake_cause()). An assistant woken by the answer to its own
 * question goes on with what it was asked before: its tokens count, a
 * request it is not. Pure.
 *
 * @param int  $from
 * @param int  $to
 * @param bool $has_job_column      ws_ai_requests.assist_job_id exists
 * @param bool $has_cached_column   ws_ai_requests.tokens_cached exists
 * @param bool $has_question_column ws_polls.agent_question exists
 * @return string SQL
 */
function ws_assistant_use_sql($from, $to, $has_job_column, $has_cached_column = false, $has_question_column = false)
{
    // The message of an agent's question is the agent's own: a request on it
    // is the agent woken by the answer. ws_polls.message_id is unique.
    $asked = $has_question_column ? "p.id IS NULL" : "1 = 1";

    // A run of the Site keeper that a person asked for is theirs: its mark
    // names them (ws_keeper_person_mark()), on the keeper's own rows alone.
    $theirs = "(r.requested_by = " . PG_SITE_KEEPER_ID . " AND r.mcp_task_note LIKE 'person:%')";
    $who = $has_job_column ? "CASE WHEN " . $theirs . " THEN CAST(SUBSTR(r.mcp_task_note, 8) AS UNSIGNED) ELSE r.requested_by END" : "r.requested_by";

    return "SELECT " . $who . " AS requested_by, SUM(CASE WHEN " . $asked . " THEN 1 ELSE 0 END) AS requests, SUM(r.tokens_in + r.tokens_out) AS tokens, "
        . ($has_cached_column ? "SUM(r.tokens_cached)" : "0") . " AS cached, MAX(CASE WHEN " . $asked . " THEN r.created_at ELSE 0 END) AS last_at
        FROM ws_ai_requests r USE INDEX (idx_status)" . ($has_question_column ? "
        LEFT JOIN ws_polls p ON p.message_id = r.message_id AND p.agent_question = 1 AND r.message_id > 0" : "") . "
        WHERE r.status IN ('queued', 'sent', 'running', 'answered', 'failed', 'cancelled')
            AND r.created_at >= " . (int) $from . "
            AND r.created_at <= " . (int) $to . "
            AND r.requested_by > 0
            AND " . ws_proposal_where('r', false) . "
            AND NOT ((r.agent LIKE 'agent:%' OR r.agent LIKE 'model:%' OR r.agent LIKE 'await:%' OR r.agent LIKE 'mwait:%') AND r.mcp_task_note <> 'person'" . ($has_job_column ? " AND NOT " . $theirs : "") . ")" . ($has_job_column ? "
            AND (r.assist_job_id = 0 OR " . $theirs . " OR EXISTS (SELECT 1 FROM ws_assist_jobs j WHERE j.id = r.assist_job_id AND j.trial = 1 AND j.node_id LIKE '~k%'))" : "") . "
        GROUP BY " . $who;
}

/**
 * Each person's share of the period's tokens in whole percents that add up
 * to 100: the floors, then a point each to the largest remainders, the
 * first of equals first. All 0 when nobody spent a token. Pure.
 *
 * @param array $tokens id => tokens
 * @return array id => percent
 */
function ws_assistant_use_shares($tokens)
{
    $total = 0;

    foreach ((array) $tokens as $value) {
        $total += max(0, (int) $value);
    }

    $shares = array();
    $rests = array();
    $order = 0;

    foreach ((array) $tokens as $id => $value) {
        $exact = ($total > 0) ? max(0, (int) $value) * 100 / $total : 0;
        $shares[$id] = (int) floor($exact);
        $rests[] = array('id' => $id, 'rest' => $exact - floor($exact), 'order' => $order++);
    }

    if ($total <= 0) {
        return $shares;
    }

    usort($rests, function ($a, $b) {
        if ($a['rest'] == $b['rest']) {
            return $a['order'] - $b['order'];
        }

        return ($a['rest'] < $b['rest']) ? 1 : -1;
    });

    for ($i = 0, $left = 100 - array_sum($shares); ($left > 0) && ($i < count($rests)); $i++, $left--) {
        $shares[$rests[$i]['id']]++;
    }

    return $shares;
}

/**
 * The table: every member of the team, and a person who left while the
 * period holds a request of theirs; by tokens, then by requests, then by
 * name. Pure but for lang().
 *
 * @param array $rows     ws_assistant_use_sql() rows
 * @param int[] $team     ws_team_ids()
 * @param array $people   ws_people() of the team and the rows
 * @param array $switches id => ws_user_may_use_assistants() of the team
 * @param int   $now
 * @return array total (people, requests, tokens, cached), people
 */
function ws_assistant_use_table($rows, $team, $people, $switches, $now)
{
    $figures = array();

    foreach ((array) $rows as $row) {
        $id = (int) ($row['requested_by'] ?? 0);

        if ($id > 0) {
            $figures[$id] = array('requests' => (int) $row['requests'], 'tokens' => (int) $row['tokens'], 'cached' => max(0, (int) ($row['cached'] ?? 0)), 'last_at' => (int) $row['last_at']);
        }
    }

    $team = array_map('intval', (array) $team);
    $ids = array_values(array_unique(array_merge($team, array_keys($figures))));
    $list = array();

    foreach ($ids as $id) {
        $member = in_array($id, $team, true);
        $figure = $figures[$id] ?? array('requests' => 0, 'tokens' => 0, 'cached' => 0, 'last_at' => 0);

        if (!$member && ($figure['requests'] <= 0)) {
            continue;
        }

        $person = $people[$id] ?? array();
        $list[] = array(
            'id'       => $id,
            'name'     => (string) ($person['name'] ?? lang('Former member')),
            'avatar'   => (string) ($person['avatar'] ?? ''),
            'requests' => $figure['requests'],
            'tokens'   => $figure['tokens'],
            'cached'   => $figure['cached'],
            'share'    => 0,
            'last_at'  => $figure['last_at'],
            'last'     => ($figure['last_at'] > 0) ? ws_seen_ago_words($figure['last_at'], $now) : lang('Never asked'),
            'left'     => !$member,
            'on'       => $member ? !empty($switches[$id]) : null,
        );
    }

    usort($list, function ($a, $b) {
        if ($a['tokens'] !== $b['tokens']) {
            return ($a['tokens'] < $b['tokens']) ? 1 : -1;
        }

        if ($a['requests'] !== $b['requests']) {
            return ($a['requests'] < $b['requests']) ? 1 : -1;
        }

        return pg_geo_label_compare($a['name'], $b['name']);
    });

    $shares = ws_assistant_use_shares(array_column($list, 'tokens'));

    foreach ($list as $index => $entry) {
        $list[$index]['share'] = $shares[$index];
    }

    return array(
        'total'  => array('people' => count($list), 'requests' => array_sum(array_column($list, 'requests')), 'tokens' => array_sum(array_column($list, 'tokens')), 'cached' => array_sum(array_column($list, 'cached'))),
        'people' => $list,
    );
}

/**
 * The action's answer: the period and the table, each key named, so
 * nothing but figures, names and times can reach it. Pure.
 *
 * @param array $bounds ws_assistant_use_bounds()
 * @param array $table  ws_assistant_use_table()
 * @return array
 */
function ws_assistant_use_answer($bounds, $table)
{
    $people = array();

    foreach ((array) $table['people'] as $entry) {
        $people[] = array(
            'id'       => (int) $entry['id'],
            'name'     => (string) $entry['name'],
            'avatar'   => (string) $entry['avatar'],
            'requests' => (int) $entry['requests'],
            'tokens'   => (int) $entry['tokens'],
            'cached'   => (int) ($entry['cached'] ?? 0),
            'share'    => (int) $entry['share'],
            'last_at'  => (int) $entry['last_at'],
            'last'     => (string) $entry['last'],
            'left'     => (bool) $entry['left'],
            'on'       => ($entry['on'] === null) ? null : (bool) $entry['on'],
        );
    }

    return array(
        'status' => 'success',
        'period' => (string) $bounds['period'],
        'from'   => (int) $bounds['from'],
        'to'     => (int) $bounds['to'],
        'total'  => array(
            'people'   => (int) $table['total']['people'],
            'requests' => (int) $table['total']['requests'],
            'tokens'   => (int) $table['total']['tokens'],
            'cached'   => (int) ($table['total']['cached'] ?? 0),
        ),
        'people' => $people,
    );
}

/**
 * Reads the period's figures: one query of the requests, the team's briefs
 * and their switches, read by one query of the user rows.
 *
 * @param array $bounds ws_assistant_use_bounds()
 * @param int   $now
 * @return array ws_assistant_use_table()
 */
function ws_assistant_use_read($bounds, $now)
{
    $rows = (array) db_items(ws_assistant_use_sql($bounds['from'], $bounds['to'], pg_schema_has('ws_ai_requests', 'assist_job_id'), pg_schema_has('ws_ai_requests', 'tokens_cached'), ws_agent_question_ready()));
    $team = ws_team_ids();
    $people = ws_people(array_merge($team, array_map('intval', array_column($rows, 'requested_by'))));
    $switches = array();

    if (!empty($team) && pg_schema_has('user', 'use_assistants')) {
        foreach ((array) db_items("SELECT user_id AS id, use_assistants FROM user WHERE user_id IN (" . implode(',', array_map('intval', $team)) . ")") as $row) {
            $switches[(int) $row['id']] = ws_user_may_use_assistants($row);
        }
    } else {
        foreach ($team as $id) {
            $switches[(int) $id] = ws_user_may_use_assistants((int) $id);
        }
    }

    return ws_assistant_use_table($rows, $team, $people, $switches, $now);
}

/**
 * Turns a member's switch "May use assistants" on or off, through the SQL
 * Edit User's save writes it with, audited as that save is.
 *
 * @param array $editor ws_viewer() of the Administrator
 * @param int   $user_id
 * @param bool  $on
 * @return bool written
 */
function ws_assistant_use_set($editor, $user_id, $on)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/user_permissions.php');

    $user_id = (int) $user_id;

    if (($user_id <= 0) || !ws_is_team_member($user_id)) {
        return false;
    }

    $set = pg_user_permission_assistants_sql('set', array('use_assistants_drawn' => '1', 'use_assistants' => $on ? '1' : '0'));

    if ($set === '') {
        return false;
    }

    $before = pg_audit_fetch('user', $user_id);

    db("UPDATE user SET " . $set . " user_user = '" . (int) $editor['id'] . "', user_timestamp = UNIX_TIMESTAMP() WHERE user_id = '" . $user_id . "'");

    pg_audit_record('update', 'user', $user_id, $before);

    return true;
}

/**
 * "Largest context a person may set" as typed: empty or 0 leaves each
 * assistant's own ceiling; otherwise a whole number of tokens (separators
 * allowed) from WS_TALK_LIMIT_MIN to 10,000,000. Pure but for lang().
 *
 * @param mixed $value
 * @return array ok, tokens, error
 */
function ws_assistant_use_cap_input($value)
{
    // A separator only between groups of three digits: "1000.5" or "50,00"
    // is no whole number of tokens and is refused, not read as 10005 or 5000.
    $digits = pg_whole_number_digits($value);

    if (($digits === '') || ($digits === '0')) {
        return array('ok' => true, 'tokens' => 0, 'error' => '');
    }

    if (($digits === null) || !preg_match('/^[0-9]{1,8}$/', $digits) || ((int) $digits < WS_TALK_LIMIT_MIN) || ((int) $digits > 10000000)) {
        return array('ok' => false, 'tokens' => 0, 'error' => lang(array('string' => 'Write a number of tokens from {var:1} to {var:2}, or leave it empty.', 'vars' => array(pg_format_number(WS_TALK_LIMIT_MIN, 0), pg_format_number(10000000, 0)))));
    }

    return array('ok' => true, 'tokens' => (int) $digits, 'error' => '');
}

/**
 * Stores the largest context a person may set (config_text, the config
 * row takes no new column), with its Site Log line.
 *
 * @param int $tokens 0 for each assistant's own ceiling
 * @return bool written
 */
function ws_assistant_use_cap_save($tokens)
{
    if (!pg_config_text_save('ws_talk_max_tokens', ((int) $tokens > 0) ? (string) (int) $tokens : '')) {
        return false;
    }

    log_activity(((int) $tokens > 0)
        ? lang(array('string' => 'the largest context a person may set for an assistant is now {var:1} tokens', 'vars' => pg_format_number((int) $tokens, 0)))
        : lang('the largest context a person may set for an assistant is now each assistant\'s own'), (string) ($_SESSION['sessionusername'] ?? ''));

    return true;
}

/**
 * The field under the table: "Largest context a person may set", saved
 * with the pane's Save; drawn once config_text is there.
 *
 * @return string HTML
 */
function ws_assistant_use_cap_html()
{
    if (!pg_schema_has('config_text')) {
        return '';
    }

    $cap = ws_talk_site_cap();

    return '
                <div class="ws-use-cap">
                    <input type="hidden" name="ws_use_card" value="1">
                    <div class="row"><div class="md:col-6">
                        <label class="pg-field-label" for="ws_talk_max_tokens">' . h(lang('Largest context a person may set')) . '</label>
                        <span class="pg-input pg-input-sm"><input type="text" inputmode="numeric" name="ws_talk_max_tokens" id="ws_talk_max_tokens" value="' . (($cap > 0) ? (int) $cap : '') . '" size="10" aria-describedby="ws_talk_max_tokens-help"><span class="pg-input-end">' . h(lang('tokens')) . '</span></span>
                        <div class="pg-field-help" id="ws_talk_max_tokens-help">' . h(lang('Empty: each assistant\'s own ceiling. A person\'s talk is compressed by itself at no more than this.')) . '</div>
                    </div></div>
                </div>';
}

/**
 * The row's card: the period, the search, the table's place, "Show more",
 * the two quiet lines and the largest context's field. The table is drawn by the script when the row
 * opens.
 *
 * @return string HTML
 */
function ws_assistant_use_card_html()
{
    $segment = '';

    foreach (ws_assistant_use_periods() as $key => $label) {
        $segment .= '<button type="button" class="pg-seg-item" data-ws-use-period="' . h($key) . '" aria-pressed="' . (($key === '30d') ? 'true' : 'false') . '">' . h($label) . '</button>';
    }

    $config = array(
        'page'    => WS_ASSISTANT_USE_PAGE,
        'strings' => array(
            'person'   => lang('Person'),
            'requests' => lang('Requests'),
            'tokens'   => lang('Tokens'),
            'share'    => lang('Share of tokens'),
            'last'     => lang('Last question'),
            'switch'   => lang('May use assistants'),
            'total'    => lang('Total'),
            'people'   => lang(array('string' => '{var:1} people', 'vars' => '#')),
            'person_one' => lang('1 person'),
            'cached'   => lang(array('string' => '{var:1} from the cache', 'vars' => '#')),
            'percent'  => lang(array('string' => '{var:1}%', 'vars' => '#')),
            'cached_hint' => lang('Input tokens the provider read from its prompt cache, counted in Tokens'),
            'hint'     => lang('Counts the requests people asked; those of applications and flows are left out.'),
            'left'     => lang('Left the team'),
            'empty'    => lang('Nobody asked an assistant in this period.'),
            'none'     => lang('Nobody matches the search.'),
            'loading'  => lang('Loading…'),
            'failed'   => lang('The figures could not be read. Try again.'),
            'not_saved' => lang('The change was not saved, so the switch was turned back. Try again.'),
            'saved'    => lang('Saved'),
        ),
    );

    // The inputs carry no name: the settings form neither posts nor counts them.
    return '
    <div id="pgset-ws-use" class="pg-set-card">
        <div class="card">
            <div class="card-body ws-use" data-ws-use="' . h(json_encode($config)) . '">
                <div class="ws-use-tools">
                    <span class="pg-seg" role="group" aria-label="' . h(lang('Period')) . '">' . $segment . '</span>
                    <input type="search" class="pg-input pg-input-sm ws-use-search" data-ws-use-search placeholder="' . h(lang('Find a person')) . '" aria-label="' . h(lang('Find a person')) . '" autocomplete="off">
                </div>
                <div class="ws-use-body" data-ws-use-body aria-live="polite"></div>
                <div class="ws-use-more" data-ws-use-more hidden>
                    <button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-use-more-button>' . h(lang('Show more')) . '</button>
                </div>
                <p class="ws-use-note"><i class="bi bi-lock" aria-hidden="true"></i>' . h(lang('Only figures are shown. Nobody\'s talk can be read here.')) . '</p>
                <p class="ws-use-note"><i class="bi bi-info-circle" aria-hidden="true"></i>' . h(lang('Tokens are counted for Pinegrap AI and model assistants; Claude and application agents count requests only.')) . '</p>' . ws_assistant_use_cap_html() . '
            </div>
        </div>
    </div>' . ws_assistant_use_script();
}

/**
 * The row's script: reads the figures the first time the row is open and
 * when the period changes, draws the table, searches and pages it in the
 * browser, and saves a switch at once. Delegated to the document: the
 * settings dialog draws its panes again.
 *
 * @return string HTML
 */
function ws_assistant_use_script()
{
    return '
    <script>
    (function () {
        function boxes() {
            return document.querySelectorAll(\'[data-ws-use]\');
        }

        function num(value) {
            return Number(value || 0).toLocaleString(document.documentElement.lang || undefined);
        }

        function el(tag, cls, text) {
            var node = document.createElement(tag);

            if (cls) {
                node.className = cls;
            }

            if (text !== undefined) {
                node.textContent = text;
            }

            return node;
        }

        function api(body) {
            body.action = \'assistant_use_by_person\';

            return window.pgTokenFetch(body);
        }

        function state(box) {
            if (!box.wsUse) {
                box.wsUse = { config: JSON.parse(box.getAttribute(\'data-ws-use\') || \'{}\'), period: \'30d\', answer: null, shown: 0, asked: 0 };
            }

            return box.wsUse;
        }

        function line(box, text) {
            var body = box.querySelector(\'[data-ws-use-body]\');

            body.textContent = \'\';
            body.appendChild(el(\'p\', \'pg-text-meta mb-0 ws-use-line\', text));
            box.querySelector(\'[data-ws-use-more]\').hidden = true;
        }

        function load(box) {
            var s = state(box);
            var asked = ++s.asked;

            line(box, s.config.strings.loading);

            api({ period: s.period }).then(function (answer) {
                if (asked !== s.asked) {
                    return;
                }

                if (!answer || answer.status !== \'success\') {
                    line(box, (answer && answer.message) ? answer.message : s.config.strings.failed);
                    return;
                }

                s.answer = answer;
                s.shown = s.config.page;
                draw(box);
            }).catch(function () {
                if (asked === s.asked) {
                    line(box, s.config.strings.failed);
                }
            });
        }

        function share(box, entry) {
            var wrap = el(\'span\', \'ws-use-share\');
            var bar = el(\'span\', \'ws-use-bar\');
            var fill = el(\'span\', \'ws-use-bar-fill\');

            fill.style.width = Math.max(0, Math.min(100, entry.share)) + \'%\';
            bar.appendChild(fill);
            wrap.appendChild(bar);
            wrap.appendChild(el(\'span\', \'ws-use-figure\', state(box).config.strings.percent.replace(\'#\', num(entry.share))));

            return wrap;
        }

        // The tokens, and under them what the provider read from its cache.
        function tokensCell(strings, figures) {
            var cell = el(\'td\', \'ws-use-num pg-embedded-table-tight\', num(figures.tokens));

            if (figures.cached > 0) {
                var cached = el(\'span\', \'ws-use-cached\', strings.cached.replace(\'#\', num(figures.cached)));

                cached.title = strings.cached_hint;
                cell.appendChild(cached);
            }

            return cell;
        }

        function toggle(box, entry) {
            var s = state(box);
            var input = el(\'input\', \'pg-switch\');

            input.type = \'checkbox\';
            input.checked = !!entry.on;
            input.setAttribute(\'aria-label\', s.config.strings.switch + \': \' + entry.name);
            input.setAttribute(\'data-ws-use-switch\', String(entry.id));

            return input;
        }

        function draw(box) {
            var s = state(box);
            var strings = s.config.strings;
            var body = box.querySelector(\'[data-ws-use-body]\');
            var more = box.querySelector(\'[data-ws-use-more]\');
            var search = box.querySelector(\'[data-ws-use-search]\');
            var answer = s.answer;

            if (!answer) {
                return;
            }

            if (!answer.total.requests) {
                line(box, strings.empty);
                return;
            }

            var words = window.pgFoldTR((search.value || \'\').trim());
            var people = answer.people.filter(function (entry) {
                return !words || (window.pgFoldTR(entry.name).indexOf(words) !== -1);
            });

            if (!people.length) {
                line(box, strings.none);
                return;
            }

            var wrap = el(\'div\', \'table-responsive\');
            var table = el(\'table\', \'table table-hover mb-0 pg-embedded-table ws-use-table\');
            var head = el(\'tr\');

            [[strings.person, \'\'], [strings.requests, \'ws-use-num\'], [strings.tokens, \'ws-use-num\'], [strings.share, \'ws-use-wide\'], [strings.last, \'ws-use-wide\'], [strings.switch, \'ws-use-wide\']].forEach(function (cell) {
                var th = el(\'th\', cell[1], cell[0]);

                th.scope = \'col\';
                head.appendChild(th);
            });

            table.appendChild(el(\'thead\')).appendChild(head);

            var rows = el(\'tbody\');
            var total = el(\'tr\', \'ws-use-total\');
            var name = el(\'td\', \'ws-use-name\', strings.total + \' · \' + (answer.total.people === 1 ? strings.person_one : strings.people.replace(\'#\', num(answer.total.people))));

            name.title = strings.hint;
            total.appendChild(name);
            total.appendChild(el(\'td\', \'ws-use-num pg-embedded-table-tight\', num(answer.total.requests)));
            total.appendChild(tokensCell(strings, answer.total));
            total.appendChild(el(\'td\', \'ws-use-wide\'));
            total.appendChild(el(\'td\', \'ws-use-wide\'));
            total.appendChild(el(\'td\', \'ws-use-wide\'));
            rows.appendChild(total);

            people.slice(0, s.shown).forEach(function (entry) {
                var row = el(\'tr\', (entry.on === false || entry.left) ? \'ws-use-off\' : \'\');
                var person = el(\'td\', \'ws-use-name\');
                var who = el(\'span\', \'ws-use-person\');
                var picture = el(\'img\', \'ws-use-avatar\');
                var text = el(\'span\', \'ws-use-person-text\');

                picture.src = entry.avatar;
                picture.alt = \'\';
                picture.width = 28;
                picture.height = 28;
                who.appendChild(picture);
                text.appendChild(el(\'span\', \'ws-use-person-name\', entry.name));

                if (entry.left) {
                    text.appendChild(el(\'span\', \'ws-use-person-sub\', strings.left));
                }

                // Under 768 px the share, the last question and the switch
                // fold under the name.
                var folded = el(\'span\', \'ws-use-narrow\');

                folded.appendChild(share(box, entry));
                folded.appendChild(el(\'span\', \'ws-use-person-sub\', entry.last));

                if (entry.on !== null) {
                    folded.appendChild(toggle(box, entry));
                }

                text.appendChild(folded);
                who.appendChild(text);
                person.appendChild(who);
                row.appendChild(person);
                row.appendChild(el(\'td\', \'ws-use-num pg-embedded-table-tight\', num(entry.requests)));
                row.appendChild(tokensCell(strings, entry));

                var shareCell = el(\'td\', \'ws-use-wide\');
                shareCell.appendChild(share(box, entry));
                row.appendChild(shareCell);

                var lastCell = el(\'td\', \'ws-use-wide ws-use-when\', entry.last);
                row.appendChild(lastCell);

                var switchCell = el(\'td\', \'ws-use-wide\');

                if (entry.on !== null) {
                    switchCell.appendChild(toggle(box, entry));
                }

                row.appendChild(switchCell);
                rows.appendChild(row);
            });

            table.appendChild(rows);
            wrap.appendChild(table);
            body.textContent = \'\';
            body.appendChild(wrap);
            more.hidden = people.length <= s.shown;
        }

        function open(box) {
            var item = box.closest(\'.pg-set-fold-body\');

            return !item || !item.hidden;
        }

        function wake() {
            Array.prototype.forEach.call(boxes(), function (box) {
                var s = state(box);

                if (!s.asked && open(box)) {
                    load(box);
                }
            });
        }

        // The settings dialog draws its panes again: the listeners once.
        if (window.pgWsUseBound) {
            wake();
            return;
        }

        window.pgWsUseBound = true;

        document.addEventListener(\'click\', function (event) {
            var target = event.target;
            var box = target.closest ? target.closest(\'[data-ws-use]\') : null;

            if (!box) {
                return;
            }

            var s = state(box);
            var period = target.closest(\'[data-ws-use-period]\');

            if (period) {
                box.querySelectorAll(\'[data-ws-use-period]\').forEach(function (button) {
                    button.setAttribute(\'aria-pressed\', button === period ? \'true\' : \'false\');
                });

                s.period = period.getAttribute(\'data-ws-use-period\');
                load(box);
                return;
            }

            if (target.closest(\'[data-ws-use-more-button]\')) {
                s.shown += s.config.page;
                draw(box);
            }
        });

        document.addEventListener(\'change\', function (event) {
            var input = event.target;
            var box = (input.closest && input.hasAttribute(\'data-ws-use-switch\')) ? input.closest(\'[data-ws-use]\') : null;

            if (!box) {
                return;
            }

            // Kept out of the settings form\'s own change handling.
            event.stopPropagation();

            var s = state(box);
            var id = Number(input.getAttribute(\'data-ws-use-switch\'));
            var on = input.checked;

            input.disabled = true;

            api({ period: s.period, person: id, on: on ? 1 : 0 }).then(function (answer) {
                input.disabled = false;

                if (!answer || answer.status !== \'success\') {
                    input.checked = !on;
                    window.alert((answer && answer.message) ? answer.message : s.config.strings.not_saved);
                    return;
                }

                // The period changed while the switch was saved: its own
                // read draws the table, never this older period\'s figures.
                if (answer.period !== s.period) {
                    return;
                }

                s.answer = answer;
                draw(box);

                // The table is drawn again: the focus goes back to the
                // switch shown for this person, as a keyboard left it.
                Array.prototype.some.call(box.querySelectorAll(\'[data-ws-use-switch="\' + id + \'"]\'), function (node) {
                    if (node.offsetParent !== null) {
                        node.focus();
                        return true;
                    }

                    return false;
                });
            }).catch(function () {
                input.disabled = false;
                input.checked = !on;
                window.alert(s.config.strings.not_saved);
            });
        }, true);

        document.addEventListener(\'input\', function (event) {
            var box = (event.target.closest && event.target.hasAttribute(\'data-ws-use-search\')) ? event.target.closest(\'[data-ws-use]\') : null;

            if (box) {
                state(box).shown = state(box).config.page;
                draw(box);
            }
        });

        // Enter in the search field must not send the settings form.
        document.addEventListener(\'keydown\', function (event) {
            if ((event.key === \'Enter\') && event.target.hasAttribute && event.target.hasAttribute(\'data-ws-use-search\')) {
                event.preventDefault();
            }
        });

        // The row opened, by its head, an anchor, a search hit or a field a
        // save marked: its figures are read then.
        if (window.MutationObserver) {
            new window.MutationObserver(wake).observe(document.documentElement, { attributes: true, attributeFilter: [\'hidden\'], subtree: true });
        }

        if (document.readyState === \'loading\') {
            document.addEventListener(\'DOMContentLoaded\', wake);
        } else {
            wake();
        }
    })();
    </script>';
}
