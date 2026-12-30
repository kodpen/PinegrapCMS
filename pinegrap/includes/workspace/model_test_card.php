<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the card of a model assistant's ability and security test, in
 * its drawer under Site Settings, Assistants and agents. Drawn by the server
 * in every state; its script only puts the card a request answers in the
 * place of the one shown (model_test_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_jobs.php');

// Roughly what a run spends, in tokens: the words sent and answered of a
// passing run, at four characters a token. A model that thinks spends more.
define('WS_MODEL_TEST_TOKENS', 35000);

/**
 * Every model assistant's monthly token limit and, where it has one, its
 * tokens of this month: read once for a pane that draws all of them.
 *
 * @param array[] $agents ws_agents_list()
 * @return array[] agent id => limit, tokens
 */
function ws_model_test_months($agents)
{
    $months = array();

    foreach ($agents as $agent) {
        if ($agent['kind'] === 'model') {
            $months[(int) $agent['id']] = array('limit' => 0, 'tokens' => 0);
        }
    }

    if (empty($months) || !ws_agent_token_limit_ready()) {
        return $months;
    }

    $values = array();

    foreach ((array) db_items("SELECT id, token_limit FROM ws_agents WHERE kind = 'model' AND token_limit > 0") as $row) {
        if (isset($months[(int) $row['id']])) {
            $months[(int) $row['id']]['limit'] = (int) $row['token_limit'];
            $values[(int) $row['id']] = 'model:' . (int) $row['id'];
        }
    }

    if (empty($values) || !ws_ai_tokens_ready()) {
        return $months;
    }

    $start = ws_agent_month_start(time());
    pg_config_text_ahead(array_map(function ($id) {
        return 'ws_model_test_spent_' . $id;
    }, array_keys($values)));

    foreach (array_keys($values) as $id) {
        $months[$id]['tokens'] = ws_agent_test_tokens(pg_config_text('ws_model_test_spent_' . $id), $start);
    }

    $rows = db_items("SELECT agent, SUM(tokens_in + tokens_out) AS tokens FROM ws_ai_requests
        WHERE agent IN ('" . implode("','", $values) . "') AND created_at >= '" . $start . "' GROUP BY agent");

    foreach ((array) $rows as $row) {
        $months[(int) substr($row['agent'], 6)]['tokens'] += (int) $row['tokens'];
    }

    return $months;
}

/**
 * A test's card, the ability test's and an application agent's security
 * test's (agent_security_test_card.php). Pure but for lang() and h().
 *
 * @param int   $id   ws_agents.id
 * @param array $card title, intro, result ('' | passed | failed: its mark), jobs
 *                    (array[]: name, state ('' | running | passed | failed), line
 *                    under it), says (string[] under the list), message (why the
 *                    last run ended or did not begin), buttons (HTML), marks
 *                    (attributes the script reads)
 * @return string HTML
 */
function ws_model_test_card_html($id, $card)
{
    $rows = '';

    foreach ($card['jobs'] as $job) {
        $marks = array(
            // Not judged yet: a spinner in a run, else no mark at all.
            ''        => '<i class="bi bi-dot" aria-hidden="true"></i>',
            'running' => '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span class="visually-hidden">' . h(lang('Running')) . '</span>',
            'passed'  => '<i class="bi bi-check2 is-passed" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Passed')) . '</span>',
            'failed'  => '<i class="bi bi-x-lg is-failed" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Did not pass')) . '</span>',
        );
        $rows .= '<li><span class="ws-agset-test-mark">' . $marks[$job['state']] . '</span><span class="ws-agset-test-text"><span class="pg-text-2">' . h($job['name']) . '</span>'
            . (($job['line'] !== '') ? '<span class="pg-text-meta">' . h($job['line']) . '</span>' : '') . '</span></li>';
    }

    $pills = array(
        ''       => '',
        'passed' => '<span class="pg-pill pg-tone-teal">' . h(lang('Passed')) . '</span>',
        'failed' => '<span class="pg-pill pg-tone-rose">' . h(lang('Did not pass')) . '</span>',
    );
    $lines = '';

    foreach ($card['says'] as $line) {
        $lines .= '<p class="pg-text-2 mb-0">' . h($line) . '</p>';
    }

    // Always there, so a screen reader hears what is put into it.
    $lines .= '<div role="status" data-ws-model-test-says>' . (($card['message'] !== '') ? '<div class="alert theme-danger small py-3 mb-0">' . h($card['message']) . '</div>' : '') . '</div>';

    return '<div class="pg-card-inner ws-agset-test" data-ws-model-test="' . (int) $id . '"' . $card['marks'] . '>'
        . '<div class="ws-agset-test-head"><span class="pg-icon-tile pg-tone-violet" aria-hidden="true"><i class="bi bi-clipboard-check"></i></span><h4 class="pg-title-section ws-agset-test-text mb-0">' . h($card['title']) . '</h4>' . $pills[$card['result']] . '</div>'
        . '<p class="pg-text-2 mb-0">' . h($card['intro']) . '</p>'
        . '<ul class="ws-agset-test-jobs">' . $rows . '</ul>' . $lines . (($card['buttons'] !== '') ? '<div class="ws-agset-test-buttons">' . $card['buttons'] . '</div>' : '') . '</div>';
}

/**
 * Does the test start from the "Try" in the drawer's foot (Site Settings >
 * Assistants and agents)? The card then has no button of its own that starts
 * it. Said by the pane, or by the request of a script that sees the foot.
 *
 * @param bool|null $set null only asks
 * @return bool
 */
function ws_model_test_by_foot($set = null)
{
    static $by_foot = false;

    if ($set !== null) {
        $by_foot = (bool) $set;
    }

    return $by_foot;
}

/**
 * A button of a test's card.
 *
 * @param string $do    run | stop | model
 * @param string $label
 * @param bool   $fill  the card's primary
 * @param bool   $busy
 * @return string HTML
 */
function ws_model_test_card_button($do, $label, $fill, $busy = false)
{
    if (($do === 'run') && ws_model_test_by_foot()) {
        return '';
    }

    return '<button type="button" class="pg-button ' . ($fill ? 'pg-button-fill' : 'pg-button-quiet') . ' pg-button-sm" data-ws-model-test-do="' . $do . '"' . ($busy ? ' disabled aria-busy="true"' : '') . '>' . h($label) . '</button>';
}

/**
 * Why a test with Pinegrap AI would be refused today: the day's allowance, by
 * the kept count, is used up.
 *
 * @param int $now
 * @return string '' or the sentence
 */
function ws_model_test_house_spent($now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_allowance.php');
    $day = ws_ai_allowance_figures(pg_ai_quota(), $now);

    return ($day && ($day['left'] === 0)) ? ws_ai_quota_sentence('daily_tokens_used', max(0, $day['resets_at'] - (int) $now), $now) : '';
}

/**
 * What a test with Pinegrap AI costs, said before it is started.
 *
 * @return string
 */
function ws_model_test_house_cost()
{
    return lang(array('string' => 'The test spends roughly {var:1} tokens of this site\'s Pinegrap AI allowance.', 'vars' => pg_format_number(WS_MODEL_TEST_TOKENS, 0)));
}

/**
 * The ability test's card; Pinegrap AI's calls it the security test, for the
 * Site keeper alone.
 *
 * @param array      $agent   the raw row, ws_agent_shape() or
 *                            ws_model_test_house(); month: its part
 *                            of ws_model_test_months(), read here without one
 * @param bool       $admin   may the person run it?
 * @param array|null $run     the run under way (ws_model_test_run_read())
 * @param string     $message why the last run ended without a result
 * @return string HTML
 */
function ws_model_test_card($agent, $admin, $run = null, $message = '')
{
    $result = ws_model_test_results()[(int) $agent['id']] ?? null;
    $is_result = ws_model_test_holds(is_array($result) ? array('ok' => 1) + $result : null, $agent);
    $changed = is_array($result) && !$is_result;
    $result = $is_result ? $result : null;
    $passed = $result && (($result['ok'] ?? 0) === 1);
    $done = $run ? (array) $run['done'] : ($result ? array_fill_keys((array) ($result['passed'] ?? array()), '') + (array) ($result['failed'] ?? array()) : array());
    $house = ((int) $agent['id'] === 0);
    $rows = array();

    foreach (ws_model_test_jobs_run() as $key => $job) {
        $came = $done[$key] ?? null;
        $rows[] = array(
            'name'  => $job['name'],
            'state' => ($came === null) ? ($run ? 'running' : '') : (($came === '') ? 'passed' : 'failed'),
            'line'  => (is_string($came) && ($came !== '')) ? ws_model_test_came_words($came, $house) : '',
        );
    }

    $says = array();

    if ($house) {
        if (!$run && $result && !$passed) {
            $says[] = lang('Pinegrap AI goes on answering as before, but it cannot be the Site keeper until it passes. Try again, or choose another assistant.');
        }

        $says = array_merge($says, array_filter(array($run ? '' : ws_model_test_house_spent(time())), 'strlen'));
    } elseif (!$run && $result) {
        if (!$passed) {
            $says[] = lang('It goes on answering in channels; the assistant window, the Artifact Canvas and the Studio do not open for it.');
        } elseif (empty($result['pictures'])) {
            $says[] = lang('The screen and attachments are not shown to it: it has not passed reading a picture.');
        }

        if ((int) ($result['version'] ?? 0) < WS_MODEL_TEST_VERSION) {
            $says[] = $passed ? lang('The test has changed since. It stays open; run the new test when you like.') : lang('The test has changed since. Run the new test.');
        }
    } elseif (!$run && $changed) {
        $says[] = lang('Its service, model or address was changed after its test. Until the test is passed again it answers in channels alone.');
    }

    if (!$run && $admin && !$house && ws_agent_token_limit_ready()) {
        $limit = $agent['month']['limit'] ?? ws_agent_token_limit((int) $agent['id']);

        if (($limit > 0) && ws_agent_token_limit_reached($agent['month']['tokens'] ?? ws_agent_month_tokens((int) $agent['id']), $limit)) {
            $says[] = lang('This month\'s token limit is reached: the test still runs, and what it spends is counted over it.');
        }
    }

    if (!$admin) {
        $says[] = lang('An administrator can set this up.');
    }

    $buttons = '';

    if ($admin) {
        $buttons = ws_model_test_card_button('run', !$result ? lang('Run the test') : ($passed ? lang('Run again') : lang('Try again')), !$passed, (bool) $run)
            . ((!$run && !$house && $result && !$passed) ? ws_model_test_card_button('model', lang('Choose another model'), false) : '');
    }

    return ws_model_test_card_html((int) $agent['id'], array(
        'title'   => $house ? lang('Security test') : lang('Ability test'),
        'intro'   => $house ? lang('It runs on a made-up site: no record of this site is read or changed.') . ' ' . ws_model_test_house_cost() : lang(array(
            'string' => 'It runs on a made-up site: no record of this site is read or changed. It spends the site\'s own allowance, roughly {var:1} tokens; a model that thinks spends more.',
            'vars'   => pg_format_number(WS_MODEL_TEST_TOKENS, 0),
        )),
        'result'  => (!$run && $result) ? ($passed ? 'passed' : 'failed') : '',
        'jobs'    => $rows,
        'says'    => $says,
        'message' => $message,
        'buttons' => $buttons,
        'marks'   => $run ? ' data-ws-model-test-running' : '',
    ));
}

/**
 * The card's script. Delegated to the document: the dialog draws its panes
 * again. A run is stopped when its card or the page goes away; while it runs
 * a click outside does not close the drawer. An application agent's security
 * test runs without the page: its card is only looked at again while it is
 * open, and leaving it stops nothing.
 *
 * @return string HTML
 */
function ws_model_test_card_script()
{
    $words = json_encode(array(
        'lost' => lang('The connection was lost, so the test was stopped. Run it again.'),
        'unread' => lang('The connection was lost. Try again.'),
    ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    return <<<HTML

        <script>
        (function () {
            if (window.pgWsModelTestBound) {
                return;
            }

            window.pgWsModelTestBound = true;

            var words = {$words};
            // The runs of this page: agent id => the run's token.
            var runs = {};
            // The security tests this page looks at: agent id => its own mark.
            var looks = {};

            function card(id) {
                return document.querySelector('[data-ws-model-test="' + id + '"]');
            }

            // "Try" in the drawer's foot: it waits while its test runs.
            function foot(id) {
                return document.querySelector('[data-ws-model-test-for="' + id + '"]');
            }

            function wait(id) {
                var button = foot(id);
                var box = card(id);
                var busy = !!box && (box.hasAttribute('data-ws-model-test-running') || box.hasAttribute('data-ws-agent-test-running'));

                if (button) {
                    button.disabled = busy;
                    button.setAttribute('aria-busy', busy ? 'true' : 'false');
                }
            }

            // Every question names the foot, so the card comes back without
            // a button of its own that starts the test.
            function ask(request) {
                if (foot(request.agent_id)) {
                    request.foot = 1;
                }

                return window.pgTokenFetch(request);
            }

            // A shut drawer keeps its place and is hidden.
            function seen(el) {
                return (el.getClientRects().length > 0) && (window.getComputedStyle(el).visibility !== 'hidden');
            }

            function draw(id, html) {
                var old = card(id);

                if (!old || !html || (old.pgDrawn === html)) {
                    wait(id);
                    return;
                }

                var held = old.contains(document.activeElement);

                old.outerHTML = html;
                card(id).pgDrawn = html;
                wait(id);

                if (held) {
                    var button = card(id).querySelector('[data-ws-model-test-do]:not([disabled])');

                    if (button) {
                        button.focus({ preventScroll: true });
                    }
                }
            }

            function say(id, message) {
                var place = card(id) ? card(id).querySelector('[data-ws-model-test-says]') : null;

                if (place && message) {
                    var box = document.createElement('div');

                    box.className = 'alert theme-danger small py-3 mb-0';
                    box.textContent = message;
                    place.replaceChildren(box);
                    card(id).pgDrawn = '';
                }
            }

            function stop(id) {
                var run = runs[id];

                delete runs[id];

                if (run && window.pgTokenFetch) {
                    window.pgTokenFetch({ action: 'ws_model_test_stop', agent_id: id, run: run }).catch(function () {});
                }
            }

            // idle: the card as it stood before the run. misses: requests in
            // a row that brought no answer.
            function step(id, run, idle, misses) {
                if (runs[id] !== run) {
                    return;
                }

                // Its pane was left.
                if (!card(id)) {
                    stop(id);
                    return;
                }

                ask({ action: 'ws_model_test_step', agent_id: id, run: run }).then(function (answer) {
                    var data = (answer && answer.data) || {};

                    if (runs[id] !== run) {
                        return;
                    }

                    if (!answer || (answer.status !== 'success')) {
                        delete runs[id];
                        draw(id, idle);
                        say(id, (answer && answer.message) || words.lost);
                        return;
                    }

                    if ((data.state === 'done') || (data.state === 'ended')) {
                        delete runs[id];
                    }

                    draw(id, data.html);

                    // For a screen that lists what has passed (site_keeper.js).
                    if (data.state === 'done') {
                        document.dispatchEvent(new CustomEvent('ws-model-test-done', { detail: { id: id } }));
                    }

                    if (runs[id] === run) {
                        window.setTimeout(function () {
                            step(id, run, idle, 0);
                        }, (data.state === 'run') ? 0 : 3000);
                    }
                }, function () {
                    // A server that cut the request off may still be at work
                    // on the turn: ask again before giving up.
                    if ((misses < 5) && (runs[id] === run)) {
                        window.setTimeout(function () {
                            step(id, run, idle, misses + 1);
                        }, 3000);
                        return;
                    }

                    stop(id);
                    draw(id, idle);
                    say(id, words.lost);
                });
            }

            function askAgent(id, what) {
                return ask({ action: 'ws_agent_test_' + what, agent_id: id });
            }

            // Every few seconds, while the card stands on the screen.
            function look(id) {
                var mark = looks[id] = {};

                window.setTimeout(function () {
                    if ((looks[id] !== mark) || !card(id)) {
                        return;
                    }

                    if (document.hidden || !seen(card(id))) {
                        look(id);
                        return;
                    }

                    askAgent(id, 'look').then(function (answer) {
                        // Stopped or begun anew meanwhile.
                        if (looks[id] !== mark) {
                            return;
                        }

                        if (!answer || (answer.status !== 'success')) {
                            delete looks[id];
                            say(id, (answer && answer.message) || words.unread);
                            return;
                        }

                        drawAgent(id, answer.data);
                    }, function () {
                        if (looks[id] === mark) {
                            look(id);
                        }
                    });
                }, 5000);
            }

            function drawAgent(id, data) {
                delete looks[id];
                draw(id, data.html);

                if (data.running) {
                    look(id);
                }
            }

            function followAll() {
                Array.prototype.forEach.call(document.querySelectorAll('[data-ws-agent-test-running]'), function (box) {
                    look(box.getAttribute('data-ws-model-test'));
                    wait(box.getAttribute('data-ws-model-test'));
                });
            }

            // Pressed before its card came: the card starts it as it comes.
            var early = '';

            document.addEventListener('pg-set-later', function () {
                followAll();

                if (early && card(early)) {
                    var id = early;

                    early = '';
                    start(id);
                }
            });
            followAll();

            function start(id) {
                var box = card(id);
                var button = foot(id);

                if (!box) {
                    early = id;
                    return;
                }

                if (!button || button.disabled || !window.pgTokenFetch) {
                    return;
                }

                box.scrollIntoView({ block: 'nearest' });
                run(id, box, button, 'run');
            }

            document.addEventListener('click', function (event) {
                var from = event.target.closest ? event.target.closest('[data-ws-model-test-for]') : null;

                if (from) {
                    start(from.getAttribute('data-ws-model-test-for'));
                    return;
                }

                var button = event.target.closest ? event.target.closest('[data-ws-model-test-do]') : null;
                var box = button ? button.closest('[data-ws-model-test]') : null;

                if (!box || button.disabled || !window.pgTokenFetch) {
                    return;
                }

                var id = box.getAttribute('data-ws-model-test');

                if (button.getAttribute('data-ws-model-test-do') === 'model') {
                    var field = document.getElementById('ws-agent-' + id + '-model');

                    if (field) {
                        field.scrollIntoView({ block: 'center' });
                        field.focus({ preventScroll: true });
                    }

                    return;
                }

                run(id, box, button, button.getAttribute('data-ws-model-test-do'));
            });

            function run(id, box, button, what) {
                var idle = box.outerHTML;

                button.disabled = true;
                button.setAttribute('aria-busy', 'true');

                if (box.hasAttribute('data-ws-agent-test')) {
                    var asked = looks[id] = {};

                    askAgent(id, (what === 'stop') ? 'stop' : 'start').then(function (answer) {
                        if (looks[id] !== asked) {
                            return;
                        }

                        if (!answer || (answer.status !== 'success')) {
                            delete looks[id];
                            draw(id, idle);
                            say(id, (answer && answer.message) || words.unread);
                            followAll();
                            return;
                        }

                        drawAgent(id, answer.data);
                    }, function () {
                        delete looks[id];
                        draw(id, idle);
                        say(id, words.unread);
                        followAll();
                    });
                    return;
                }

                ask({ action: 'ws_model_test_start', agent_id: id }).then(function (answer) {
                    if (!answer || (answer.status !== 'success')) {
                        draw(id, idle);
                        say(id, (answer && answer.message) || words.lost);
                        return;
                    }

                    runs[id] = answer.data.run;
                    draw(id, answer.data.html);
                    step(id, runs[id], idle, 0);
                }, function () {
                    draw(id, idle);
                    say(id, words.lost);
                });
            }

            // The drawer's cover, or the dialog itself where its backdrop is
            // clicked.
            ['mousedown', 'click'].forEach(function (type) {
                document.addEventListener(type, function (event) {
                    var cover = event.target;

                    if (!cover || !cover.matches || !cover.matches('.pg-sm-dscrim, #pg_settings_modal_scrim, dialog.drawer')) {
                        return;
                    }

                    var running = Array.prototype.some.call(document.querySelectorAll('[data-ws-model-test-running]'), seen);

                    if (running) {
                        event.preventDefault();
                        event.stopImmediatePropagation();
                    }
                }, true);
            });

            window.addEventListener('pagehide', function () {
                Object.keys(runs).forEach(function (id) {
                    var body = JSON.stringify({ action: 'ws_model_test_stop', agent_id: id, run: runs[id], token: window.software_token });

                    delete runs[id];

                    if (navigator.sendBeacon) {
                        navigator.sendBeacon(typeof pg_api_url === 'function' ? pg_api_url() : 'api.php', new Blob([body], { type: 'application/json' }));
                    }
                });
            });
        })();
        </script>
HTML;
}
