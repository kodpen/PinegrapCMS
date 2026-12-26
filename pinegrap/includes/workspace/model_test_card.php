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
define('WS_MODEL_TEST_TOKENS', 30000);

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
 * The card.
 *
 * @param array      $agent   the raw row or ws_agent_shape(); month: its part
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
    $rows = '';

    foreach (ws_model_test_jobs_run() as $key => $job) {
        $came = $done[$key] ?? null;

        if ($came === null) {
            // Not judged yet: a spinner in a run, else no mark at all.
            $mark = $run
                ? '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span class="visually-hidden">' . h(lang('Running')) . '</span>'
                : '<i class="bi bi-dot" aria-hidden="true"></i>';
        } elseif ($came === '') {
            $mark = '<i class="bi bi-check2 is-passed" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Passed')) . '</span>';
        } else {
            $mark = '<i class="bi bi-x-lg is-failed" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Did not pass')) . '</span>';
        }

        $rows .= '<li><span class="ws-agset-test-mark">' . $mark . '</span><span class="ws-agset-test-text"><span class="pg-text-2">' . h($job['name']) . '</span>'
            . ((is_string($came) && ($came !== '')) ? '<span class="pg-text-meta">' . h(ws_model_test_came_words($came)) . '</span>' : '') . '</span></li>';
    }

    $pill = '';
    $says = array();

    if (!$run && $result) {
        $pill = $passed
            ? '<span class="pg-pill pg-tone-teal">' . h(lang('Passed')) . '</span>'
            : '<span class="pg-pill pg-tone-rose">' . h(lang('Did not pass')) . '</span>';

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

    if (!$run && $admin && ws_agent_token_limit_ready()) {
        $limit = $agent['month']['limit'] ?? ws_agent_token_limit((int) $agent['id']);

        if (($limit > 0) && ws_agent_token_limit_reached($agent['month']['tokens'] ?? ws_agent_month_tokens((int) $agent['id']), $limit)) {
            $says[] = lang('This month\'s token limit is reached: the test still runs, and what it spends is counted over it.');
        }
    }

    if (!$admin) {
        $says[] = lang('An administrator can set this up.');
    }

    $lines = '';

    foreach ($says as $line) {
        $lines .= '<p class="pg-text-2 mb-0">' . h($line) . '</p>';
    }

    // Always there, so a screen reader hears what is put into it.
    $lines .= '<div role="status" data-ws-model-test-says>' . (($message !== '') ? '<div class="alert theme-danger small py-3 mb-0">' . h($message) . '</div>' : '') . '</div>';
    $buttons = '';

    if ($admin) {
        $label = !$result ? lang('Run the test') : ($passed ? lang('Run again') : lang('Try again'));
        $buttons = '<div class="ws-agset-test-buttons"><button type="button" class="pg-button ' . ($passed ? 'pg-button-quiet' : 'pg-button-fill') . ' pg-button-sm" data-ws-model-test-do="run"' . ($run ? ' disabled aria-busy="true"' : '') . '>' . h($label) . '</button>'
            . ((!$run && $result && !$passed) ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-model-test-do="model">' . h(lang('Choose another model')) . '</button>' : '') . '</div>';
    }

    return '<div class="pg-card-inner ws-agset-test" data-ws-model-test="' . (int) $agent['id'] . '"' . ($run ? ' data-ws-model-test-running' : '') . '>'
        . '<div class="ws-agset-test-head"><span class="pg-icon-tile pg-tone-violet" aria-hidden="true"><i class="bi bi-clipboard-check"></i></span><h4 class="pg-title-section ws-agset-test-text mb-0">' . h(lang('Ability test')) . '</h4>' . $pill . '</div>'
        . '<p class="pg-text-2 mb-0">' . h(lang(array(
            'string' => 'It runs on a made-up site: no record of this site is read or changed. It spends the site\'s own allowance, roughly {var:1} tokens; a model that thinks spends more.',
            'vars'   => number_format(WS_MODEL_TEST_TOKENS),
        ))) . '</p>'
        . '<ul class="ws-agset-test-jobs">' . $rows . '</ul>' . $lines . $buttons . '</div>';
}

/**
 * The card's script. Delegated to the document: the dialog draws its panes
 * again. A run is stopped when its card or the page goes away; while it runs
 * a click outside does not close the drawer.
 *
 * @return string HTML
 */
function ws_model_test_card_script()
{
    $words = json_encode(array(
        'lost' => lang('The connection was lost, so the test was stopped. Run it again.'),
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

            function card(id) {
                return document.querySelector('[data-ws-model-test="' + id + '"]');
            }

            function draw(id, html) {
                var old = card(id);

                if (!old || !html) {
                    return;
                }

                var held = old.contains(document.activeElement);

                old.outerHTML = html;

                if (held) {
                    var button = card(id).querySelector('[data-ws-model-test-do="run"]:not([disabled])');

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

                window.pgTokenFetch({ action: 'ws_model_test_step', agent_id: id, run: run }).then(function (answer) {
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

            document.addEventListener('click', function (event) {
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

                var idle = box.outerHTML;

                button.disabled = true;
                button.setAttribute('aria-busy', 'true');

                window.pgTokenFetch({ action: 'ws_model_test_start', agent_id: id }).then(function (answer) {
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
            });

            // The drawer's cover, or the dialog itself where its backdrop is
            // clicked.
            ['mousedown', 'click'].forEach(function (type) {
                document.addEventListener(type, function (event) {
                    var cover = event.target;

                    if (!cover || !cover.matches || !cover.matches('.pg-sm-dscrim, #pg_settings_modal_scrim, dialog.drawer')) {
                        return;
                    }

                    var running = Array.prototype.some.call(document.querySelectorAll('[data-ws-model-test-running]'), function (box) {
                        return box.getClientRects().length > 0;
                    });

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
