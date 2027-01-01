<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - setting up a model assistant (the list Assistants and agents of
 * Site Settings): the names its form proposes for a provider, the
 * application made with it, and the models its provider lists, read by the
 * panel action ws_model_list when a button of the form is pressed.
 *
 * Loaded only by that form, its save and the action.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The most names of a provider's list that are shown.
define('WS_MODEL_LIST_MAX', 1000);

// Parts of a name that say the model writes no answer to a conversation.
define('WS_MODEL_LIST_NOT_CHAT', '/embed|rerank|moderation|whisper|transcri|speech|(^|[^a-z])(tts|ocr|audio|image|video|realtime)([^a-z]|$)/i');

/* ---------------------------------------------------------------------------
   Names
   --------------------------------------------------------------------------- */

/**
 * A provider as the form's list writes it: its name, and in brackets the
 * name people know its assistant by where that is another one.
 *
 * @param string $provider
 * @return string
 */
function ws_model_setup_label($provider)
{
    $row = ws_model_providers()[(string) $provider] ?? array();
    $name = ws_model_provider_name($provider);

    return empty($row['known']) ? $name : $name . ' (' . $row['known'] . ')';
}

/**
 * The name and handle a new assistant of each provider is proposed, the
 * handle one that nobody holds yet. None for an address of one's own:
 * nothing is known of what answers there. Pure.
 *
 * @param string[] $taken handles in use
 * @return array[] name, handle by provider
 */
function ws_model_setup_names($taken)
{
    $out = array();

    foreach (ws_model_providers() as $id => $provider) {
        if ($id === 'custom') {
            continue;
        }

        $plain = substr(ws_model_name_plain($provider['names'][0]), 0, 28);
        $handle = $plain;

        for ($i = 2; in_array($handle, (array) $taken, true); $i++) {
            $handle = $plain . $i;
        }

        $out[$id] = array('name' => $provider['names'][0], 'handle' => $handle);
    }

    return $out;
}

/* ---------------------------------------------------------------------------
   The application it writes through
   --------------------------------------------------------------------------- */

/**
 * The application a model assistant keeps: the one on its row, also while
 * that one is switched off; 0 when it has none or its row was deleted.
 *
 * @param array|null $current ws_agent_shape(), null for a new one
 * @return int
 */
function ws_model_setup_app_kept($current)
{
    $id = (int) ($current['app_id'] ?? 0);

    return (($id > 0) && ws_claude_app($id)) ? $id : 0;
}

/**
 * Makes the application a model assistant writes through: no secret, so it
 * signs in nowhere, and the scopes of the other assistants' keys, cut to
 * what the person who saves may hand on.
 *
 * @param array  $user   validate_user() of the administrator who saves
 * @param string $name   the assistant's name
 * @param array  $scopes ws_assistant_key_scopes()
 * @return int 0 when it could not be made
 */
function ws_model_setup_app_make($user, $name, $scopes)
{
    pg_api_panel_require('keys');

    $made = api_app_create($name, lang('Made in Site Settings for an assistant that runs on a model. It has no secret and cannot sign in.'), $scopes, (int) $user['id'], false, (string) ($_SESSION['sessionusername'] ?? ''));

    return $made ? (int) $made['id'] : 0;
}

/* ---------------------------------------------------------------------------
   The provider's own list of models
   --------------------------------------------------------------------------- */

/**
 * The path a provider lists its models at; '' for one whose models are
 * called by a name of the customer's own (Azure's deployments). Pure.
 *
 * @param string $provider
 * @return string
 */
function ws_model_list_path($provider)
{
    $providers = ws_model_providers();

    return isset($providers[$provider]) ? ($providers[$provider]['list'] ?? '/models') : '';
}

/**
 * The model names in a provider's answer, sorted: what plainly writes no
 * answer, or is marked as no chat model or as calling no tools, is left
 * out. The ability test judges the rest. Pure.
 *
 * @param mixed $json the decoded answer
 * @return string[]
 */
function ws_model_list_names($json)
{
    $items = is_array($json) ? ($json['data'] ?? ($json['models'] ?? $json)) : array();
    $names = array();

    foreach (is_array($items) ? $items : array() as $item) {
        $name = is_array($item) ? ($item['id'] ?? ($item['name'] ?? '')) : $item;

        if (!is_string($name)) {
            continue;
        }

        // Gemini writes its names with their collection before them.
        $name = (string) preg_replace('/^models\//', '', trim($name));
        $can = (is_array($item) && is_array($item['capabilities'] ?? null)) ? $item['capabilities'] : array();

        if (!preg_match('/^[\x21-\x7e]{1,100}$/', $name) || preg_match(WS_MODEL_LIST_NOT_CHAT, $name)
            || (($can['completion_chat'] ?? true) === false) || (($can['function_calling'] ?? true) === false)) {
            continue;
        }

        $names[$name] = $name;
    }

    natcasesort($names);

    return array_slice(array_values($names), 0, WS_MODEL_LIST_MAX);
}

/**
 * The assistant a list is read for, as ws_model_http() takes one. A stored
 * key of its own goes only to the provider and address it is stored for.
 * Pure.
 *
 * @param array|null $stored   the assistant's raw row, null for a new one
 * @param string     $provider the provider chosen on the form
 * @param string     $base     the address typed on the form
 * @param string     $key      the key typed on the form
 * @return array
 */
function ws_model_list_asker($stored, $provider, $base, $key)
{
    $typed = (ws_model_providers()[$provider]['base'] ?? '') === '';
    $agent = array('id' => 0, 'name' => ws_model_provider_name($provider), 'provider' => (string) $provider, 'model' => '', 'door_url' => $typed ? trim((string) $base) : '', 'key_sealed' => '');

    if ($stored && ((string) $stored['provider'] === $agent['provider']) && ((string) $stored['door_url'] === $agent['door_url'])) {
        $agent['key_sealed'] = (string) ($stored['key_sealed'] ?? '');
    }

    // Only a provider without a connection takes a key on the form.
    if ((trim((string) $key) !== '') && !pg_ai_connection_known($provider)) {
        $agent['key_plain'] = trim((string) $key);
    }

    return $agent;
}

/**
 * The panel action ws_model_list: the names of the models the chosen
 * provider lists, for an administrator.
 *
 * @param array $request agent_id (0 for a new one), provider, base, key
 * @return array models, or the reason the list could not be read
 */
function ws_model_list_action($request)
{
    if (!ws_enabled()) {
        return ws_action_error(lang('The workspace is not switched on.'));
    }

    $viewer = ws_viewer(validate_user());
    session_write_close();

    if (!ws_agents_ready() || !$viewer['member'] || ((int) $viewer['role'] !== 0)) {
        return ws_action_error(lang('Only an administrator can change the agents.'));
    }

    $text = function ($field) use ($request) {
        return is_scalar($request[$field] ?? null) ? (string) $request[$field] : '';
    };
    $provider = $text('provider');
    $problem = ws_model_base_problem($provider, $text('base'));

    if ($problem !== '') {
        return ws_action_error($problem);
    }

    $path = ws_model_list_path($provider);

    if ($path === '') {
        return ws_action_error(lang('This provider gives no list: type the name.'));
    }

    $agent = ws_model_list_asker(ws_model_agent_row((int) ($request['agent_id'] ?? 0)), $provider, $text('base'), $text('key'));

    if (ws_model_providers()[$provider]['key'] && (ws_model_agent_key($agent) === '')) {
        return ws_action_error(lang(array('string' => 'Connect {var:1} in Connections first.', 'vars' => $agent['name'])));
    }

    $response = ws_model_http($agent, 'GET', $path, null, 20);

    if ($response['http'] !== 200) {
        return ws_action_error(rtrim(ws_model_http_error($agent, $response), '. ') . '. ' . lang('The model\'s name can also be typed.'));
    }

    $names = ws_model_list_names($response['json']);

    if (empty($names)) {
        return ws_action_error(lang('This provider gives no list: type the name.'));
    }

    return ws_action_ok(array('models' => $names));
}

/* ---------------------------------------------------------------------------
   The form
   --------------------------------------------------------------------------- */

/**
 * The column beside the Model field: a button that reads the provider's own
 * list, and the place its list and what came of it stand in. A new
 * assistant's carries the names proposed for each provider too.
 *
 * @param int    $id     the agent's id, 0 for a new one
 * @param string $chosen the provider the form is drawn with
 * @param bool   $shown  false while a new agent's kind is an application
 * @return string HTML
 */
function ws_model_setup_list_html($id, $chosen, $shown)
{
    $listing = array_values(array_filter(array_keys(ws_model_providers()), function ($provider) {
        return ws_model_list_path($provider) !== '';
    }));
    $p = 'ws-agent-' . (int) $id . '-models';
    $names = '';

    if ((int) $id === 0) {
        $taken = ws_agent_handles(0);

        foreach (ws_mcp_servers() as $server) {
            $taken[] = mb_strtolower((string) $server['alias']);
        }

        $names = ' data-ws-agent-names="' . h(json_encode(ws_model_setup_names($taken))) . '"';
    }

    return '<div class="md:col-6' . (($shown && in_array($chosen, $listing, true)) ? '' : ' d-none') . '" data-ws-agent-when="provider=' . h(implode('|', $listing)) . '" data-ws-model-list="' . (int) $id . '"' . $names . '>'
        . '<label class="pg-field-label" id="' . $p . '-label" for="' . $p . '">' . h(lang('The provider\'s models')) . '</label>'
        . '<div data-ws-model-list-place></div>'
        . '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-model-list-read>' . h(lang('Show the list')) . '</button>'
        . '<div class="pg-field-help" role="status" data-ws-model-list-says></div></div>' . pg_fields_script();
}

/**
 * The script of a model assistant's fields: Add an assistant opens the
 * drawer with its kind, a new one is proposed its provider's name, and the
 * provider's models are read when the button is pressed. Delegated to the
 * document, as the dialog draws its forms again with every pane.
 *
 * @return string HTML
 */
function ws_model_setup_script()
{
    $words = json_encode(array(
        'choose'  => lang('Choose a model'),
        'reading' => lang('Reading the list…'),
        'one'     => lang('1 model. The one you choose is written into Model.'),
        'many'    => lang('{1} models. The one you choose is written into Model.'),
        'lost'    => lang('The list could not be read. Type the model\'s name, or try again.'),
    ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    return <<<HTML

        <script>
        (function () {
            if (window.pgWsModelSetupBound) {
                return;
            }

            window.pgWsModelSetupBound = true;

            var words = {$words};

            function field(box, name) {
                return box.querySelector('[data-ws-agent-field="' + name + '"]');
            }

            function typed(id, name) {
                return document.getElementById('ws-agent-' + id + '-' + name);
            }

            // The dialog puts back a value nobody typed, as a password
            // manager's: one written here is said to be the form's own.
            function write(input, value) {
                if (input.value === value) {
                    return;
                }

                input.value = value;

                if (window.pgSettingsAdopt) {
                    window.pgSettingsAdopt([input]);
                }
            }

            // A model assistant's name and handle are proposed while they are empty or still the ones
            // proposed before.
            function propose(box) {
                var kind = field(box, 'kind');
                var column = box.querySelector('[data-ws-agent-names]');

                if (!kind || !column) {
                    return;
                }

                var names = JSON.parse(column.getAttribute('data-ws-agent-names'));
                var now = ((kind.value === 'model') && names[field(box, 'provider').value]) || { name: '', handle: '' };

                ['name', 'handle'].forEach(function (key) {
                    var input = typed(0, key);

                    if (input && ((input.value === '') || (input.value === input.getAttribute('data-ws-proposed')))) {
                        input.setAttribute('data-ws-proposed', now[key]);
                        write(input, now[key]);
                    }
                });
            }

            function first(select) {
                return Math.max(0, Array.prototype.findIndex.call(select.options, function (option) { return option.defaultSelected; }));
            }

            // A new agent's drawer shut with nothing chosen or typed in it is
            // as it was before: a look at it is no change to be saved.
            function leave(box) {
                var kind = field(box, 'kind');
                var changed = Array.prototype.some.call(box.querySelectorAll('input[name], select[name], textarea[name]'), function (control) {
                    if (control === kind) {
                        return false;
                    }

                    if (control.tagName === 'SELECT') {
                        return control.selectedIndex !== first(control);
                    }

                    if ((control.type === 'checkbox') || (control.type === 'radio')) {
                        return control.checked !== control.defaultChecked;
                    }

                    return control.value !== (control.getAttribute('data-ws-proposed') || control.defaultValue);
                });

                if (!changed && (kind.selectedIndex !== first(kind))) {
                    kind.selectedIndex = first(kind);
                    kind.setAttribute('data-ws-leaving', '');
                    kind.dispatchEvent(new Event('change', { bubbles: true }));
                    kind.removeAttribute('data-ws-leaving');

                    if (window.pgSettingsAdopt) {
                        window.pgSettingsAdopt([kind]);
                    }
                }
            }

            // Cancel gives the new agent up: its fields are as they were
            // drawn, so the window's Save adds nothing.
            function empty(box) {
                var kind = field(box, 'kind');
                var controls = Array.prototype.slice.call(box.querySelectorAll('input[name], select[name], textarea[name]'));

                controls.forEach(function (control) {
                    if (control.tagName === 'SELECT') {
                        control.selectedIndex = first(control);
                    } else if ((control.type === 'checkbox') || (control.type === 'radio')) {
                        control.checked = control.defaultChecked;
                    } else {
                        control.value = control.defaultValue;
                    }

                    control.removeAttribute('data-ws-proposed');
                });

                // The Add window goes back to its cards (assistants_add.php).
                kind.setAttribute('data-ws-leaving', '');
                controls.forEach(function (control) {
                    if ((control.type !== 'radio') || control.checked) {
                        control.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });
                kind.removeAttribute('data-ws-leaving');

                if (window.pgSettingsAdopt) {
                    window.pgSettingsAdopt(controls);
                }
            }

            function watch(kind) {
                var drawer = kind.closest('#pgset-ws-agent-0');

                if (!drawer || drawer.wsWatched) {
                    return;
                }

                drawer.wsWatched = true;
                new MutationObserver(function () {
                    if (!drawer.open && !drawer.classList.contains('is-open')) {
                        leave(kind.closest('.ws-agent-form'));
                    }
                }).observe(drawer, { attributes: true, attributeFilter: ['class', 'open'] });
            }

            // Back to the button: the list belongs to the provider, the
            // address and the key it was read with.
            function forget(column) {
                column.wsAsked = (column.wsAsked || 0) + 1;
                column.querySelector('[data-ws-model-list-place]').replaceChildren();
                column.querySelector('[data-ws-model-list-says]').textContent = '';

                var button = column.querySelector('[data-ws-model-list-read]');

                button.classList.remove('d-none');
                button.disabled = false;
                button.removeAttribute('aria-busy');
            }

            function show(column, id, models) {
                var select = document.createElement('select');
                var input = typed(id, 'model');
                var button = column.querySelector('[data-ws-model-list-read]');
                var held = document.activeElement === button || document.activeElement === document.body;

                select.className = 'pg-input pg-input-sm';
                select.id = 'ws-agent-' + id + '-models';
                select.setAttribute('data-pg-combobox', '');
                select.add(new Option(words.choose, ''));
                models.forEach(function (name) {
                    select.add(new Option(name, name));
                });
                select.value = (input && (models.indexOf(input.value) !== -1)) ? input.value : '';
                select.addEventListener('change', function (event) {
                    // The list itself is no field of the form.
                    event.stopPropagation();

                    if (input && select.value) {
                        write(input, select.value);
                        input.dispatchEvent(new Event('input', { bubbles: true }));
                        input.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                });
                column.querySelector('[data-ws-model-list-place]').replaceChildren(select);

                if (window.pgFields) {
                    window.pgFields.init(column);
                }

                button.classList.add('d-none');

                if (held) {
                    (select.parentNode.querySelector('button, input') || select).focus({ preventScroll: true });
                }
            }

            document.addEventListener('click', function (event) {
                var add = event.target.closest ? event.target.closest('[data-ws-assistants-add]') : null;
                var button = event.target.closest ? event.target.closest('[data-ws-model-list-read]') : null;
                var cancel = event.target.closest ? event.target.closest('#pgset-ws-agent-0 [data-ws-add-cancel]') : null;

                if (cancel) {
                    var form = document.querySelector('#pgset-ws-agent-0 .ws-agent-form');

                    if (form) {
                        empty(form);
                    }

                    return;
                }

                if (add) {
                    var kind = document.querySelector('#pgset-ws-agent-0 [data-ws-agent-field="kind"]');

                    if (kind) {
                        watch(kind);
                    }

                    return;
                }

                if (!button || button.disabled || !window.pgTokenFetch) {
                    return;
                }

                var column = button.closest('[data-ws-model-list]');
                var says = column.querySelector('[data-ws-model-list-says]');
                var id = column.getAttribute('data-ws-model-list');
                var asked = column.wsAsked = (column.wsAsked || 0) + 1;

                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
                says.textContent = words.reading;

                function ended(message) {
                    button.disabled = false;
                    button.removeAttribute('aria-busy');
                    says.textContent = message;
                }

                window.pgTokenFetch({
                    action: 'ws_model_list',
                    agent_id: id,
                    provider: field(column.closest('.ws-agent-form'), 'provider').value,
                    base: typed(id, 'base') ? typed(id, 'base').value : '',
                    key: typed(id, 'key') ? typed(id, 'key').value : ''
                }).then(function (answer) {
                    var models = (answer && answer.data && answer.data.models) || [];

                    // Another provider was chosen meanwhile.
                    if ((column.wsAsked !== asked) || !column.isConnected) {
                        return;
                    }

                    if (!models.length) {
                        ended((answer && answer.message) || words.lost);
                        return;
                    }

                    ended((models.length === 1) ? words.one : words.many.replace('{1}', models.length));
                    show(column, id, models);
                }, function () {
                    if (column.wsAsked === asked) {
                        ended(words.lost);
                    }
                });
            });

            document.addEventListener('change', function (event) {
                var box = event.target.closest ? event.target.closest('.ws-agent-form') : null;

                if (!box) {
                    return;
                }

                var column = box.querySelector('[data-ws-model-list]');

                if (column && ((event.target === field(box, 'provider')) || /-(base|key)$/.test(event.target.id))) {
                    forget(column);
                }

                if ((event.target === field(box, 'kind')) || (event.target === field(box, 'provider'))) {
                    propose(box);
                }
            });
        })();
        </script>
HTML;
}

/**
 * Opens the drawer of the assistant the save before this draw added, where
 * its test stands, once the pane and its drawers are drawn.
 *
 * @param int $id
 * @return string HTML
 */
function ws_model_setup_open_script($id)
{
    $id = (int) $id;

    return <<<HTML

        <script>
        (function () {
            var press = function () {
                var button = document.querySelector('#pgset-ws-agent-row-{$id} [data-bs-target="#pgset-ws-agent-{$id}"]');

                if (button) {
                    if (window.pgSettingsFoldReveal) {
                        window.pgSettingsFoldReveal(button);
                    }

                    button.click();
                }
            };

            if (document.readyState === 'complete') {
                window.setTimeout(press, 0);
            } else {
                window.addEventListener('load', press);
            }
        })();
        </script>
HTML;
}
