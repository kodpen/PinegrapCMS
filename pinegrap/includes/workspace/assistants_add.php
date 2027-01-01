<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Add window of Site Settings › Assistants and agents: four
 * starting cards, then the same three steps whatever is added (Who,
 * Connection, Try), drawn for a model or an outside agent in the window
 * itself and for Claude and an MCP server in their own drawers over it; the
 * application and key an outside agent is given with it, shown once.
 *
 * Loaded only by that pane, its save and Claude's and the servers' drawers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/* ---------------------------------------------------------------------------
   The steps
   --------------------------------------------------------------------------- */

/**
 * The three steps every kind is added in, by key.
 *
 * @return string[]
 */
function ws_assistants_add_steps()
{
    return array('who' => lang('Who'), 'connection' => lang('Connection'), 'try' => lang('Try'));
}

/**
 * The step line at the top of a window that adds, on the step it opens with;
 * the script of ws_assistants_add_script() moves it. Pure but for lang().
 *
 * @param string $current who | connection | try; anything else hides the line
 *                        (the starting cards are shown)
 * @return string HTML
 */
function ws_assistants_add_line_html($current)
{
    $steps = ws_assistants_add_steps();
    $at = array_search($current, array_keys($steps), true);
    $html = '';
    $number = 0;

    foreach ($steps as $key => $name) {
        $done = ($at !== false) && ($number < $at);
        $html .= '<li class="stepper-item' . ($done ? ' is-done' : '') . '" data-ws-step-name="' . $key . '"' . (($number === $at) ? ' aria-current="step"' : '') . '><span class="pg-steps-name">' . h($name)
            . '<span class="visually-hidden" data-ws-step-done' . ($done ? '' : ' hidden') . '> (' . h(lang('done')) . ')</span></span></li>';
        $number++;
    }

    return '<ol class="stepper pg-steps mb-5' . (($at === false) ? ' d-none' : '') . '" data-ws-step-line aria-label="' . h(lang('Steps')) . '">' . $html . '</ol>';
}

/**
 * One step's part of a window; the other steps' are hidden.
 *
 * @param string $step    start | who | connection | try
 * @param string $current the step the window opens with
 * @param string $html
 * @return string HTML
 */
function ws_assistants_add_step_html($step, $current, $html)
{
    return '<div data-ws-step="' . h($step) . '"' . (($step === $current) ? '' : ' class="d-none"') . '>' . $html . '</div>';
}

/**
 * The foot of a window that adds: Cancel and Back, quiet, and one filled
 * button, Continue or the last step's own. Pure but for lang().
 *
 * @param string $current   the step the window opens with
 * @param string $first     the first step: it has no Back
 * @param string $last      HTML of the last step's button
 * @param bool   $in_dialog pg_settings_drawer()'s
 * @param string $extra     HTML before them, '' for none
 * @return string HTML
 */
function ws_assistants_add_foot_html($current, $first, $last, $in_dialog, $extra = '')
{
    $hide = function ($hidden) {
        return $hidden ? ' d-none' : '';
    };

    return $extra
        . '<button type="button" class="pg-button pg-button-quiet pg-button-sm ms-auto" data-ws-add-cancel ' . ($in_dialog ? 'data-pgdrawer-close' : 'data-bs-dismiss="drawer"') . '>' . h(lang('Cancel')) . '</button>'
        . '<button type="button" class="pg-button pg-button-quiet pg-button-sm' . $hide($current === $first) . '" data-ws-step-back>' . h(lang('Back')) . '</button>'
        . '<button type="button" class="pg-button pg-button-fill pg-button-sm' . $hide($current === 'try') . '" data-ws-step-next>' . h(lang('Continue')) . '</button>'
        . '<span class="' . (($current === 'try') ? '' : 'd-none') . '" data-ws-step-last>' . $last . '</span>';
}

/* ---------------------------------------------------------------------------
   The starting cards
   --------------------------------------------------------------------------- */

/**
 * What can be added, a card each: its face, or an icon and tone where no
 * assistant is named yet, its name, one line and what it needs. $offer says
 * which are offered and whether Claude is added already. Pure but for lang().
 *
 * @param array $offer agents, claude, server (bool); claude_added (bool)
 * @return array[] face (the agent of ws_agent_face()) or icon and tone, name, line, needs, added, drawer by key
 */
function ws_assistants_add_cards($offer)
{
    $cards = array();

    if (!empty($offer['agents'])) {
        $cards['model'] = array('icon' => 'bi-key', 'tone' => 'blue', 'name' => lang('A model on your own key'), 'line' => lang('An assistant that runs on a service\'s model and answers in the channels.'), 'needs' => lang('The service\'s API key'), 'added' => false, 'drawer' => '');
    }

    if (!empty($offer['claude'])) {
        $added = !empty($offer['claude_added']);
        $cards['claude'] = array('face' => array('kind' => 'claude'), 'name' => lang('Claude'), 'line' => lang('Answers as @claude, from a routine on your claude.ai account.'), 'needs' => lang('A claude.ai account with routines'), 'added' => $added, 'drawer' => $added ? 'pgset-ws-claude' : 'pgset-ws-claude-setup');
    }

    if (!empty($offer['agents'])) {
        $cards['app'] = array('face' => array('kind' => 'app'), 'name' => lang('An agent that connects from outside'), 'line' => lang('An AI session on a computer or in the cloud that reads its requests from this site.'), 'needs' => lang('Nothing: its application and key are made here'), 'added' => false, 'drawer' => '');
    }

    if (!empty($offer['server'])) {
        $cards['mcp'] = array('icon' => 'bi-plug', 'tone' => 'amber', 'name' => lang('An MCP server'), 'line' => lang('Another service\'s tools, for the assistants to use.'), 'needs' => lang('The server\'s address'), 'added' => false, 'drawer' => 'pgset-ws-mcp-add');
    }

    return $cards;
}

/**
 * The cards as one radio group. The radios belong to no form: they are no
 * setting, and a look at them is no change to be saved.
 *
 * @param array[] $cards     ws_assistants_add_cards()
 * @param bool    $in_dialog pg_settings_drawer()'s
 * @return string HTML
 */
function ws_assistants_add_cards_html($cards, $in_dialog)
{
    $html = '';
    $openers = '';

    foreach ($cards as $key => $card) {
        $id = 'ws-add-' . $key;
        $html .= '<div class="form-field form-field-card">'
            . '<input class="radio" type="radio" name="ws_add_kind" value="' . h($key) . '" id="' . $id . '" data-ws-add-card data-ws-add-name="' . h($card['name']) . '" data-ws-add-next="' . h($card['added'] ? lang('Open it') : lang('Continue')) . '" aria-describedby="' . $id . '-line ' . $id . '-needs"' . (($html === '') ? ' checked' : '') . '>'
            . '<label class="pg-start-head" for="' . $id . '">'
            . (isset($card['face']) ? ws_agent_face_html($card['face'], WS_AGENT_FACE_HEAD) : '<span class="pg-icon-tile pg-icon-tile-lg pg-tone-' . h($card['tone']) . '" aria-hidden="true"><i class="bi ' . h($card['icon']) . '"></i></span>')
            . '<strong>' . h($card['name']) . '</strong>' . ($card['added'] ? '<span class="pg-pill pg-tone-teal">' . h(lang('Added')) . '</span>' : '')
            . '<span class="pg-start-mark" aria-hidden="true"><i class="bi bi-check-lg"></i></span></label>'
            . '<div class="pg-text-2 fg-2" id="' . $id . '-line">' . h($card['line']) . '</div>'
            . '<div class="pg-start-acts fg-2 mt-auto w-100" id="' . $id . '-needs">' . h(lang('Needs:')) . ' ' . h($card['needs']) . '</div></div>';

        if ($card['drawer'] !== '') {
            $openers .= '<button type="button" class="d-none" tabindex="-1" aria-hidden="true" data-ws-add-open="' . h($key) . '" ' . ($in_dialog ? 'data-pgdrawer="open"' : 'data-bs-toggle="drawer"') . ' data-bs-target="#' . h($card['drawer']) . '"></button>';
        }
    }

    return '<div class="pg-start pg-start-choice" role="radiogroup" aria-labelledby="pgset-ws-agent-0_title">' . $html . '</div>' . $openers;
}

/* ---------------------------------------------------------------------------
   The window
   --------------------------------------------------------------------------- */

/**
 * The Add window: the cards, then a model's or an outside agent's three
 * steps. Claude's and a server's stand in their own drawers, opened over it.
 *
 * @param array  $offer     ws_assistants_add_cards()'s
 * @param array  $viewer
 * @param array[] $apps     ws_agents_settings_apps()
 * @param string $form      the settings form's id
 * @param bool   $in_dialog pg_settings_drawer()'s
 * @return string HTML, '' when nothing can be added
 */
function ws_settings_assistants_add_drawer($offer, $viewer, $apps, $form, $in_dialog)
{
    $cards = ws_assistants_add_cards($offer);

    if (empty($cards) || ((int) $viewer['role'] !== 0)) {
        return '';
    }

    $title = lang('What do you want to add?');
    $steps = '';
    $last = '';
    $script = '';

    if (!empty($offer['agents'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_setup.php');
        $steps = ws_agents_settings_form(null, $apps, true, $form);
        $last = '<button type="submit" name="ws_agent_save" value="0" form="' . h($form) . '" class="pg-button pg-button-fill pg-button-sm"><i class="bi bi-play" aria-hidden="true"></i>' . h(lang('Add and try')) . '</button>';
        $script = ws_model_setup_script();
    }

    $body = '<div data-ws-steps="start" data-ws-steps-title="' . h($title) . '">'
        . ws_assistants_add_line_html('start')
        . ws_assistants_add_step_html('start', 'start', ws_assistants_add_cards_html($cards, $in_dialog))
        . $steps . '</div>' . $script . ws_assistants_add_script();

    return pg_settings_drawer('pgset-ws-agent-0', '<span data-ws-steps-name>' . h($title) . '</span>', $body, $in_dialog, ws_assistants_add_foot_html('start', 'start', $last, $in_dialog));
}

/**
 * The step "Try" of a new model or outside agent: what the button does.
 *
 * @return string HTML
 */
function ws_assistants_add_try_html()
{
    $line = function ($kind, $title, $sentence) {
        return '<div class="pg-card-inner p-5' . (($kind === 'app') ? '' : ' d-none') . '" data-ws-agent-when="kind=' . $kind . '"><strong>' . h($title) . '</strong><p class="pg-text-2 fg-2 mt-2 mb-0">' . h($sentence) . '</p></div>';
    };

    return $line('model', lang('The model takes its ability test'), lang('The assistant is saved, then tested on a made-up site: about 35,000 tokens on its provider\'s key. What it can and cannot do stands in its own window. It is in no channel until you add it in a channel\'s settings.'))
        . $line('app', lang('Its key is shown, then it is tested'), lang('The agent is saved and the secret of a new application is shown once. Its security test waits in its own window until it connects. It is in no channel until you add it in a channel\'s settings.'));
}

/**
 * Where an outside agent's application comes from: a new one, made with a
 * key as the agent is saved, or one that is there already.
 *
 * @param string $name     the field's name in the form
 * @param string $prefix   the ids' prefix
 * @param string $attrs    the controls' attributes (form, disabled)
 * @param bool   $existing there is an application to choose
 * @return string HTML
 */
function ws_assistants_add_app_html($name, $prefix, $attrs, $existing)
{
    $choices = array(
        '1' => array(lang('A new application and key'), lang('Made as you add the agent. It may read and write the Workspace alone; Application Access gives it more.')),
        '0' => array(lang('An application that is there already'), $existing ? lang('It keeps its key and its permissions.') : lang('There is none that could be chosen.')),
    );
    $html = '';

    foreach ($choices as $value => $words) {
        $id = $prefix . 'app_make-' . $value;
        $html .= '<label class="ws-cha-choice" for="' . h($id) . '"><input class="ws-cha-radio" type="radio" name="' . h($name) . '" value="' . $value . '" id="' . h($id) . '" data-ws-agent-field="app_make"'
            . (((string) $value === '1') ? ' checked' : ($existing ? '' : ' disabled')) . $attrs . '>'
            . '<span class="ws-cha-choice-text"><span class="ws-cha-choice-title">' . h($words[0]) . '</span><span class="pg-text-meta">' . h($words[1]) . '</span></span></label>';
    }

    return '<div class="col-12" data-ws-agent-when="kind=app"><fieldset class="ws-cha-choices"><legend class="pg-field-label">' . h(lang('Application')) . '</legend>' . $html . '</fieldset></div>';
}

/* ---------------------------------------------------------------------------
   The application and its key
   --------------------------------------------------------------------------- */

/**
 * The scopes of the application made with an outside agent: what the
 * starting point "Agent in a channel" of Application Access ticks, cut to
 * what the person who saves may hand on.
 *
 * @param array $user validate_user()
 * @return string[] none when the person may hand on none of them
 */
function ws_assistants_add_app_scopes($user)
{
    pg_api_panel_require('scopes');
    pg_api_panel_require('app_access');

    $scopes = array_values(array_intersect(api_app_posted_scopes(api_scope_groups(), array('workspace' => 'write')), api_owner_scopes($user)));

    return in_array('workspace:write', $scopes, true) ? $scopes : array();
}

/**
 * Makes that application, with a key and a secret.
 *
 * @param array    $user   validate_user() of the administrator who saves
 * @param string   $name   the agent's name
 * @param string[] $scopes ws_assistants_add_app_scopes()
 * @return array|null api_app_create()'s: id, key, secret, kind
 */
function ws_assistants_add_app_make($user, $name, $scopes)
{
    pg_api_panel_require('keys');

    return api_app_create($name, lang('Made in Site Settings for an agent that connects from outside.'), $scopes, (int) $user['id'], true, (string) ($_SESSION['sessionusername'] ?? ''));
}

/**
 * Hands the new key and secret to the pane drawn after this save, which
 * takes them out of the session as it reads them.
 *
 * @param int    $agent_id
 * @param string $name
 * @param array  $made     ws_assistants_add_app_make()
 */
function ws_assistants_add_hand_over($agent_id, $name, $made)
{
    $_SESSION['software']['ws_assistant_credentials'] = array(
        'agent'   => 'agent',
        'id'      => (int) $agent_id,
        'name'    => (string) $name,
        'key'     => (string) $made['key'],
        'secret'  => (string) $made['secret'],
        'rotated' => false,
    );
}

/**
 * The credentials the save before this draw handed over for a new agent,
 * taken out of the session; none for anybody but an administrator, and
 * never for the dialog's search index.
 *
 * @param array $viewer
 * @param bool  $search the search index is drawn
 * @return array|null id, name, key, secret
 */
function ws_assistants_add_take($viewer, $search)
{
    $held = $_SESSION['software']['ws_assistant_credentials'] ?? null;

    if ($search || !is_array($held) || (($held['agent'] ?? '') !== 'agent') || ((int) $viewer['role'] !== 0)) {
        return null;
    }

    unset($_SESSION['software']['ws_assistant_credentials']);

    if (!headers_sent()) {
        header('Cache-Control: no-store');
    }

    return $held;
}

/**
 * The drawer that shows them once, over the new agent's own.
 *
 * @param array $held      ws_assistants_add_take()
 * @param bool  $in_dialog pg_settings_drawer()'s
 * @return string HTML
 */
function ws_settings_agent_secret_drawer($held, $in_dialog)
{
    $p = 'pgset-ws-agent-secret';
    return pg_settings_drawer($p, h(lang('The application was created')) . ' · ' . h((string) ($held['name'] ?? '')), ws_claude_credentials_drawer_html($held, $p, 'data-ws-agent-secret-open'), $in_dialog, ws_claude_credentials_drawer_foot_html($p));
}

/**
 * The line on the new agent's own drawer that opens the secret's.
 *
 * @param bool $in_dialog
 * @return string HTML
 */
function ws_assistants_add_secret_open_html($in_dialog)
{
    return '<div class="mt-3"><button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-agent-secret-open ' . ($in_dialog ? 'data-pgdrawer="open"' : 'data-bs-toggle="drawer"') . ' data-bs-target="#pgset-ws-agent-secret" aria-controls="pgset-ws-agent-secret"><i class="bi bi-key" aria-hidden="true"></i>' . h(lang('Show the new secret')) . '</button></div>';
}

/**
 * After the save that added one: its own drawer opens
 * (ws_model_setup_open_script()), then a new application's secret over it,
 * or a model's Try is pressed, once.
 *
 * @param int $id the agent's
 * @return string HTML
 */
function ws_assistants_add_after_script($id)
{
    $id = (int) $id;

    return <<<HTML

        <script>
        (function () {
            var left = 40;

            // Its slide has ended: a card scrolled to before that would drag
            // the whole dialog sideways.
            function still(drawer) {
                return drawer.getBoundingClientRect().right <= window.innerWidth + 1 && window.getComputedStyle(drawer).transform.replace('matrix(1, 0, 0, 1, 0, 0)', 'none') === 'none';
            }

            function go() {
                var drawer = document.getElementById('pgset-ws-agent-{$id}');
                var next = drawer ? (drawer.querySelector('[data-ws-agent-secret-open]') || drawer.querySelector('[data-ws-agent-kind="model"][data-ws-model-test-for]')) : null;

                if (drawer && (drawer.open || drawer.classList.contains('is-open')) && still(drawer)) {
                    if (next && !next.disabled) {
                        next.click();
                    }

                    return;
                }

                if (left--) {
                    window.setTimeout(go, 100);
                }
            }

            window.setTimeout(go, 100);
        })();
        </script>
HTML;
}

/* ---------------------------------------------------------------------------
   The script
   --------------------------------------------------------------------------- */

/**
 * Moves every window that adds (data-ws-steps) through its steps, and the
 * Add window from its cards. Delegated to the document and bound once, as
 * the dialog draws its forms again with every pane.
 *
 * @return string HTML
 */
function ws_assistants_add_script()
{
    $words = json_encode(array(
        'next'   => lang('Continue'),
        'name'   => lang('Give it a name.'),
        'handle' => lang('Give it a @name.'),
        'url'    => lang('Enter the server\'s address.'),
    ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    return <<<HTML

        <script>
        (function () {
            if (window.pgWsStepsBound) {
                return;
            }

            window.pgWsStepsBound = true;

            var words = {$words};
            var moving = false;
            var ORDER = ['start', 'who', 'connection', 'try'];

            function holderOf(el) {
                var holder = (el && el.closest) ? el.closest('.pg-sm-drawer, .pg-set-drawer') : null;

                return (holder && holder.querySelector('[data-ws-steps]')) ? holder : null;
            }

            function stepsOf(holder) {
                return ORDER.filter(function (step) { return holder.querySelector('[data-ws-step="' + step + '"]'); });
            }

            function now(holder) {
                return holder.querySelector('[data-ws-steps]').getAttribute('data-ws-steps');
            }

            function card(holder) {
                return holder.querySelector('[data-ws-add-card]:checked');
            }

            function hide(holder, selector, hidden) {
                holder.querySelectorAll(selector).forEach(function (el) {
                    el.classList.toggle('d-none', hidden);
                });
            }

            function show(holder, step, focus) {
                var steps = stepsOf(holder);
                var at = steps.indexOf(step);
                var root = holder.querySelector('[data-ws-steps]');
                var name = holder.querySelector('[data-ws-steps-name]');
                var next = holder.querySelector('[data-ws-step-next]');
                var chosen = card(holder);

                if (at === -1) {
                    return;
                }

                root.setAttribute('data-ws-steps', step);
                holder.querySelectorAll('[data-ws-step]').forEach(function (part) {
                    part.classList.toggle('d-none', part.getAttribute('data-ws-step') !== step);
                });
                hide(holder, '[data-ws-step-line]', step === 'start');
                holder.querySelectorAll('[data-ws-step-name]').forEach(function (item) {
                    var place = steps.indexOf(item.getAttribute('data-ws-step-name'));

                    item.classList.toggle('is-done', place < at);
                    item.querySelector('[data-ws-step-done]').hidden = place >= at;

                    if (place === at) {
                        item.setAttribute('aria-current', 'step');
                    } else {
                        item.removeAttribute('aria-current');
                    }
                });
                hide(holder, '[data-ws-step-back]', at === 0);
                hide(holder, '[data-ws-step-next]', at === steps.length - 1);
                hide(holder, '[data-ws-step-last]', at !== steps.length - 1);

                if (next) {
                    next.textContent = ((step === 'start') && chosen) ? chosen.getAttribute('data-ws-add-next') : words.next;
                }

                if (name) {
                    name.textContent = ((step === 'start') || !chosen) ? root.getAttribute('data-ws-steps-title') : chosen.getAttribute('data-ws-add-name');
                }

                if (focus) {
                    var part = holder.querySelector('[data-ws-step="' + step + '"]');
                    var target = Array.prototype.find.call(part.querySelectorAll('input:not([type="hidden"]), select, textarea, a[href], button'), function (el) {
                        return !el.disabled && el.getClientRects().length;
                    }) || holder.querySelector('[data-ws-step-last] button');

                    if (target) {
                        target.focus({ preventScroll: true });
                    }

                    root.parentNode.scrollTop = 0;
                }
            }

            // The marked fields of this step that are still empty: the
            // server checks the rest at the save.
            function missing(holder) {
                var first = null;

                holder.querySelectorAll('[data-ws-step="' + now(holder) + '"] [data-ws-needs]').forEach(function (input) {
                    var empty = input.getClientRects().length && !input.value.trim();

                    if (window.pgFieldInvalid) {
                        window.pgFieldInvalid(input, !!empty, empty ? words[input.getAttribute('data-ws-needs')] : '');
                    }

                    first = first || (empty ? input : null);
                });

                if (first) {
                    first.focus();
                }

                return !!first;
            }

            function kindOf(holder) {
                return holder.querySelector('[data-ws-agent-field="kind"]');
            }

            function next(holder) {
                var steps = stepsOf(holder);
                var step = now(holder);
                var chosen = card(holder);

                if (step === 'start') {
                    var open = chosen ? holder.querySelector('[data-ws-add-open="' + chosen.value + '"]') : null;
                    var kind = kindOf(holder);

                    if (open) {
                        open.click();
                        return;
                    }

                    if (!chosen || !kind) {
                        return;
                    }

                    kind.value = chosen.value;
                    moving = true;
                    kind.dispatchEvent(new Event('change', { bubbles: true }));
                    moving = false;
                    show(holder, 'who', true);
                    return;
                }

                if (!missing(holder)) {
                    show(holder, steps[steps.indexOf(step) + 1], true);
                }
            }

            // A save the server refused marks its field, in the dialog and on
            // the page drawn again: the window stands on that field's step.
            function watch(holder) {
                if (holder.wsStepsWatched) {
                    return;
                }

                holder.wsStepsWatched = true;
                new MutationObserver(function (records) {
                    var bad = null;

                    records.forEach(function (record) {
                        var fresh = (record.attributeName === 'class')
                            ? (record.target.classList.contains('is-invalid') && !/(^|\\s)is-invalid(\\s|$)/.test(record.oldValue || ''))
                            : record.target.hasAttribute('data-pg-sm-marked');

                        bad = bad || (fresh ? record.target : null);
                    });

                    var part = bad ? bad.closest('[data-ws-step]') : null;

                    if (part && part.classList.contains('d-none')) {
                        chooseKind(holder);
                        show(holder, part.getAttribute('data-ws-step'), false);
                        bad.focus({ preventScroll: true });
                    }
                }).observe(holder, { attributes: true, attributeOldValue: true, attributeFilter: ['data-pg-sm-marked', 'class'], subtree: true });
            }

            // The card of the kind the form holds.
            function chooseKind(holder) {
                var kind = kindOf(holder);
                var mine = kind ? holder.querySelector('[data-ws-add-card][value="' + kind.value + '"]') : null;

                if (mine) {
                    mine.checked = true;
                }
            }

            document.addEventListener('click', function (event) {
                var at = event.target.closest ? event.target : null;
                var add = at && at.closest('[data-ws-assistants-add]');
                var forward = at && at.closest('[data-ws-step-next]');
                var back = at && at.closest('[data-ws-step-back]');
                var holder = add ? holderOf(document.querySelector('#pgset-ws-agent-0 [data-ws-steps]')) : holderOf(forward || back);

                if (!holder || !(add || forward || back)) {
                    return;
                }

                watch(holder);

                if (add) {
                    show(holder, 'start', false);
                } else if (forward) {
                    next(holder);
                } else {
                    var steps = stepsOf(holder);

                    show(holder, steps[Math.max(0, steps.indexOf(now(holder)) - 1)], true);
                }
            });

            // Enter in a field goes on; the form's first button is no answer.
            document.addEventListener('keydown', function (event) {
                var holder = (event.key === 'Enter') && !event.isComposing && event.target.matches && event.target.matches('input') ? holderOf(event.target) : null;

                if (holder && event.target.closest('[data-ws-step]')) {
                    event.preventDefault();

                    if (now(holder) !== 'try') {
                        next(holder);
                    }
                }
            });

            document.addEventListener('change', function (event) {
                var holder = holderOf(event.target);

                if (!holder || !event.target.matches) {
                    return;
                }

                if (event.target.matches('[data-ws-add-card]')) {
                    show(holder, 'start', false);
                    return;
                }

                if (moving || (event.target !== kindOf(holder))) {
                    return;
                }

                // Closed with nothing typed: the next look starts at the cards.
                if (event.target.hasAttribute('data-ws-leaving')) {
                    show(holder, 'start', false);
                    return;
                }

                // A link to a service's card, or a trip to Connections that
                // came back, sets the kind itself: its steps are shown, at
                // Connection when who it is was written before.
                var filled = Array.prototype.every.call(holder.querySelectorAll('[data-ws-step="who"] [data-ws-needs]'), function (input) { return input.value.trim() !== ''; });

                chooseKind(holder);
                watch(holder);
                show(holder, filled ? 'connection' : 'who', false);
            });

            function drawn() {
                document.querySelectorAll('[data-ws-steps]').forEach(function (root) {
                    if (holderOf(root)) {
                        watch(holderOf(root));
                    }
                });
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', drawn);
            } else {
                drawn();
            }
        })();
        </script>
HTML;
}
