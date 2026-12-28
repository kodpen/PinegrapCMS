<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's set-up as its screen draws it: the step line
 * and the steps "Assistant" and "Duties". Both stand in the page and the
 * screen's script (assets/js/site_keeper.js) shows one at a time, so going
 * back loses no text. The step "Permission" is drawn from the proposal the
 * site keeps, never from what the browser sends.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');

/**
 * The set-up at one of its steps.
 *
 * @param array      $viewer
 * @param array|null $keeper ws_site_keeper()
 * @param int        $step   1 | 2 | 3
 * @param array|null $question ws_keeper_question_last(), whose duties are drawn again
 * @param string     $said   why it gave no plan
 * @return string HTML
 */
function ws_keeper_setup_html($viewer, $keeper, $step, $question = null, $said = '')
{
    $living = $keeper && $keeper['living'];
    $permission = ws_keeper_permission($living ? $keeper : null);
    $plan = $permission['proposed']['plan'] ?? $permission['allowed'];

    if ($step === 3) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');

        return ws_keeper_setup_frame_html(3, ws_keeper_allow_html($viewer, $keeper));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_ready.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_card.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_removed.php');

    $chosen = (string) ($plan['assistant'] ?? ($living ? $keeper['assistant'] : ''));
    $assistants = ws_keeper_setup_assistants($viewer);
    $duties = array();

    // One that is allowed is taken away on the list of duties, at once; left
    // out here it would stay allowed.
    $kept = $permission['allowed'] ? array_column($permission['allowed']['duties'], 'key') : array();

    foreach ($plan ? $plan['duties'] : array() as $duty) {
        $duties[] = array('key' => $duty['key'], 'ready' => $duty['ready'], 'text' => $duty['text'], 'kept' => in_array($duty['key'], $kept, true), 'sources' => $duty['web'], 'pictures' => $duty['pictures']);
    }

    // Asked of an agent and not answered yet, or not with a plan.
    if ($question) {
        $duties = ws_keeper_question_of($question)['duties'];
        $chosen = (string) $question['agent'];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making_server.php');

    return ws_keeper_setup_frame_html($step,
        '<section data-ws-keeper-step="1"' . (($step === 1) ? '' : ' hidden') . '>' . ws_keeper_setup_assistant_html($assistants, $chosen) . '</section>'
        . '<section data-ws-keeper-step="2"' . (($step === 2) ? '' : ' hidden') . '>' . ws_keeper_setup_duties_html(ws_keeper_ready_duties(), $duties, ws_keeper_quiet_hours(pg_config_text(WS_KEEPER_QUIET_ROW)), $said, ws_keeper_setup_lacking(),
            ws_keeper_setup_again_html(ws_keeper_setup_again(ws_keeper_removed_rows(time())[0] ?? null, $duties)), ws_assist_making_cause(pg_image_draw_can())) . '</section>')
        . ws_model_test_card_script();
}

/**
 * The step line over the steps. Pure but for lang().
 *
 * @param int    $step
 * @param string $body HTML
 * @return string HTML
 */
function ws_keeper_setup_frame_html($step, $body)
{
    $items = '';

    foreach (array(1 => lang('Assistant'), 2 => lang('Duties'), 3 => lang('Permission')) as $number => $label) {
        $items .= '<li class="stepper-item' . (($number < $step) ? ' is-done' : '') . '"' . (($number === $step) ? ' aria-current="step"' : '') . '><span class="pg-steps-name">' . h($label) . '</span></li>';
    }

    return '<div class="ws-keeper-setup" data-ws-keeper-setup>'
        . '<ol class="stepper pg-steps" aria-label="' . h(lang('Set up the site keeper')) . '">' . $items . '</ol>' . $body . '</div>';
}

/**
 * A step's card: its question, one line of help, its body, the line its
 * script speaks in and its foot. Pure.
 *
 * @param string $title
 * @param string $help
 * @param string $body HTML
 * @param string $foot HTML
 * @return string HTML
 */
function ws_keeper_setup_card_html($title, $help, $body, $foot)
{
    return '<div class="pg-card ws-keeper-card">'
        . '<div><h2 class="pg-title-section mb-0" tabindex="-1">' . h($title) . '</h2><p class="pg-text-2 mb-0 mt-1">' . h($help) . '</p></div>'
        . $body . '<div role="status" data-ws-keeper-says></div><div class="ws-keeper-foot">' . $foot . '</div></div>';
}

/**
 * The site's assistants as the first step tells them: those that can be the
 * keeper, then those that cannot now and why.
 *
 * @param array $viewer
 * @return array[] key, name, avatar, line, passed, refused, test (a model
 *                 assistant's raw row, or ws_model_test_house(), whose test can
 *                 be run, or null), cost (what that test spends),
 *                 settings (the address where what it lacks is set), notes
 *                 (sentences under its card), cannot (ready duties)
 */
function ws_keeper_setup_assistants($viewer)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/delegation.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_card.php');

    // What the rows and the tests' cards read, read once for all of them.
    $rows = ws_model_agents();
    $months = ws_model_test_months($rows);
    $read = ws_model_agents_read($rows);
    $models = array();

    foreach ($rows as $row) {
        $models['model:' . (int) $row['id']] = array('month' => $months[(int) $row['id']] ?? array('limit' => 0, 'tokens' => 0)) + $row;
    }

    $can = array();
    $cannot = array();

    foreach (ws_assistants() as $key => $assistant) {
        // An alias of Pinegrap AI with one server's tools is no assistant of
        // its own.
        if ((strpos((string) $key, 'mcp:') === 0) && !ws_assistant_is_agent($key)) {
            continue;
        }

        $model = $models[$key] ?? null;
        $lacks = $model && (ws_model_agent_lack($model, $read) !== '');
        $agent = (strpos((string) $key, 'agent:') === 0);
        $house = ((string) $key === 'ai');
        $house_lacks = $house ? (string) (ws_ai_missing()[0] ?? '') : '';
        $one = array(
            'key'     => (string) $key,
            'name'    => (string) $assistant['name'],
            'avatar'  => (string) ($assistant['avatar'] ?? ''),
            'line'    => $model ? implode(' · ', array_filter(array(ws_model_provider_name((string) $model['provider']), (string) $model['model']), 'strlen')) : ($house ? lang('The site\'s own assistant') : ($agent ? lang('Application agent') : '')),
            'passed'  => ($model || $house) && ws_model_test_passed((string) $key),
            'refused' => $lacks ? ws_model_agent_missing($model) : (($house_lacks !== '') ? $house_lacks : ws_site_keeper_assistant_refusal($key)),
            'test'    => ($model && !$lacks) ? $model : (($house && ($house_lacks === '')) ? ws_model_test_house() : null),
            'cost'    => $house ? ws_model_test_house_cost() : '',
            // What it lacks is set there, among the agents.
            'settings' => $lacks ? pg_settings_return_url('workspace_assistants', 'pgset-ws-agents') : '',
        );
        $one['settings'] = ($house_lacks !== '') ? pg_settings_return_url('workspace_assistants', 'pgset-ws-ai') : $one['settings'];
        // An agent's mark and its test are set there too.
        $one['settings'] = ($agent && ($one['refused'] !== '')) ? pg_settings_return_url('workspace_assistants', 'pgset-ws-agents') : $one['settings'];

        $one += array('notes' => array(), 'cannot' => array());

        // What an agent of an application cannot do is said before it is chosen.
        if ($agent && ($one['refused'] === '')) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_outside.php');
            // Only one whose test holds is not refused.
            $one['passed'] = true;
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second.php');
            $one['notes'] = ws_keeper_outside_notes(ws_keeper_second_assistant((string) $key, time()) !== '');
            $one['cannot'] = ws_keeper_outside_ready_not(array_keys(ws_keeper_outside_readable((string) $key, $viewer)));
        }

        if ($one['refused'] === '') {
            $can[] = $one;
        } else {
            $cannot[] = $one;
        }
    }

    return array_merge($can, $cannot);
}

/**
 * The step "Assistant".
 *
 * @param array[] $assistants ws_keeper_setup_assistants()
 * @param string  $chosen
 * @return string HTML
 */
function ws_keeper_setup_assistant_html($assistants, $chosen)
{
    return ws_keeper_setup_card_html(lang('Which assistant does the work?'), lang('It works while nobody is signed in, so it has to pass its test first.'),
        '<div data-ws-keeper-assistants>' . ws_keeper_setup_assistants_html($assistants, $chosen) . '</div>',
        '<a class="pg-button pg-button-ghost" href="site_keeper.php">' . h(lang('Cancel')) . '</a><button type="button" class="pg-button pg-button-fill" data-ws-keeper-go="2" data-none="' . h(lang('Choose an assistant of this site.')) . '">' . h(lang('Continue')) . '<i class="bi bi-arrow-right" aria-hidden="true"></i></button>');
}

/**
 * The assistants: choice cards for those that can be the keeper, under them
 * a row each for the others with the reason and what helps.
 *
 * @param array[] $assistants ws_keeper_setup_assistants()
 * @param string  $chosen     the first that can stands chosen when this one cannot
 * @return string HTML
 */
function ws_keeper_setup_assistants_html($assistants, $chosen)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/model_test_card.php');

    $face = function ($one) {
        return '<span class="pg-icon-tile ws-agset-face pg-tone-violet" aria-hidden="true"><i class="bi bi-stars"></i>'
            . (($one['avatar'] !== '') ? '<img class="ws-agset-picture" src="' . h($one['avatar']) . '" alt="" onerror="this.remove()">' : '') . '</span>';
    };
    $can = array_values(array_filter($assistants, function ($one) {
        return $one['refused'] === '';
    }));
    $chosen = in_array($chosen, array_column($can, 'key'), true) ? $chosen : ($can[0]['key'] ?? '');
    $cards = '';
    $rows = '';

    foreach ($can as $at => $one) {
        $cards .= '<div class="form-field form-field-card"><input class="radio" type="radio"' . (empty($one['cannot']) ? '' : ' data-cannot="' . h(implode(' ', $one['cannot'])) . '"') . ' name="ws_keeper_assistant" id="ws-keeper-assistant-' . $at . '" value="' . h($one['key']) . '"' . (($one['key'] === $chosen) ? ' checked' : '') . '>'
            . '<label class="pg-start-head" for="ws-keeper-assistant-' . $at . '">' . $face($one) . '<strong class="ws-keeper-name">' . h($one['name']) . '</strong><span class="pg-start-mark" aria-hidden="true"><i class="bi bi-check"></i></span></label>'
            . (($one['line'] !== '') ? '<div class="pg-text-2">' . h($one['line']) . '</div>' : '')
            . '<div><span class="pg-pill ' . ($one['passed'] ? 'pg-tone-teal">' . h(lang('Test passed')) : 'pg-tone-gray">' . h(lang('No test yet'))) . '</span></div>'
            . (empty($one['notes']) ? '' : '<ul class="pg-field-help mb-0 ps-4"><li>' . implode('</li><li>', array_map('h', $one['notes'])) . '</li></ul>') . '</div>';
    }

    foreach ($assistants as $one) {
        if ($one['refused'] === '') {
            continue;
        }

        $id = $one['test'] ? (int) $one['test']['id'] : -1;
        $rows .= '<div class="ws-agset-row">' . $face($one) . '<div class="ws-agset-main"><div class="ws-agset-name"><strong class="pg-list-row-title">' . h($one['name']) . '</strong></div>'
            . '<div class="pg-text-meta">' . h($one['refused'] . (($one['test'] && !empty($one['cost'])) ? ' ' . $one['cost'] : '')) . '</div></div>'
            . (($id >= 0) ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm ws-agset-edit" data-ws-keeper-test="' . $id . '" aria-expanded="false" aria-controls="ws-keeper-test-' . $id . '" aria-label="' . h($one['name'] . ': ' . lang('Run the test')) . '">' . h(lang('Run the test')) . '</button>' : '')
            . (($one['settings'] !== '') ? '<a class="pg-button pg-button-quiet pg-button-sm ws-agset-edit" href="' . h($one['settings']) . '" aria-label="' . h($one['name'] . ': ' . lang('Settings')) . '">' . h(lang('Settings')) . '</a>' : '')
            . '</div>' . (($id >= 0) ? '<div class="ws-keeper-test" id="ws-keeper-test-' . $id . '" data-settings="' . h(pg_settings_return_url('workspace_assistants', 'pgset-ws-agents')) . '" hidden>' . ws_model_test_card($one['test'], true) . '</div>' : '');
    }

    return (($cards !== '') ? '<fieldset><legend class="visually-hidden">' . h(lang('Which assistant does the work?')) . '</legend><div class="pg-start pg-start-choice">' . $cards . '</div></fieldset>'
            : '<p class="pg-text-2 mb-0">' . h(lang('No assistant of this site can be the Site keeper yet.')) . ' <a href="settings_workspace_assistants.php">' . h(lang('Assistants and agents')) . '</a></p>')
        . (($rows !== '') ? '<div class="pg-group-label mt-5 mb-3">' . h(lang('Cannot be chosen now')) . '</div><div class="pg-card-inner ws-agset-list">' . $rows . '</div>' : '');
}

/**
 * The step "Duties": the ready ones as chips, a box a duty and the quiet
 * hours. Pure but for lang().
 *
 * @param array      $ready  ws_keeper_ready_duties()
 * @param array[]    $duties key, ready, text
 * @param array|null $quiet  ws_keeper_quiet_hours()
 * @param string     $said   why the plan asked before did not come
 * @param string     $lacks  ws_keeper_setup_lacking_html()
 * @param string     $again  ws_keeper_setup_again_html()
 * @param string     $cause  why this server draws nothing, ws_assist_making_cause()
 * @return string HTML
 */
function ws_keeper_setup_duties_html($ready, $duties, $quiet, $said = '', $lacks = '', $again = '', $cause = '')
{
    $chips = '';
    $boxes = '';
    $taken = array_column($duties, 'ready');

    foreach ($ready as $key => $one) {
        $chips .= '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-keeper-ready="' . h($key) . '" data-text="' . h($one['text']) . '" aria-pressed="' . (in_array($key, $taken, true) ? 'true' : 'false') . '"><i class="bi ' . h($one['icon']) . '" aria-hidden="true"></i>' . h($one['label']) . '</button>';
    }

    foreach ($duties as $at => $duty) {
        $boxes .= ws_keeper_setup_duty_html($duty, $ready[$duty['ready']]['label'] ?? '', (string) $at);
    }

    $time = function ($name, $label, $value) {
        return '<div><label class="pg-field-label" for="ws-keeper-' . $name . '">' . h($label) . '</label><input type="time" data-pg-time="hh:mm" class="pg-input" id="ws-keeper-' . $name . '" value="' . h($value) . '"></div>';
    };

    return ws_keeper_setup_card_html(lang('What should it do?'), lang('Pick ready duties or write your own. Say what it does and when. In the next step you see exactly what it may do; nothing starts before you allow it.'),
        (($said !== '') ? '<div class="alert theme-warning small py-3 mb-0">' . h($said) . '</div>' : '')
            . '<div class="ws-keeper-chips" role="group" aria-label="' . h(lang('Ready duties')) . '">' . $chips . '</div>'
            . (($cause === '') ? '' : '<p class="pg-field-help mb-0">' . h(($cause === 'paused') ? lang('This server has paused drawing and tries again by itself within a day. Until then a post is made without a cover.') : lang('This server draws no covers: a post is made without one.')) . '</p>')
            . $again
            . '<p class="pg-field-help mb-0" data-ws-keeper-cannot data-text="' . h(lang('The chosen assistant cannot do: {duties}. It does not read what these are about.')) . '" hidden></p>'
            . '<div role="status" class="ws-keeper-lacks">' . $lacks . '</div>'
            . '<div class="ws-keeper-duties" data-ws-keeper-duties data-max="' . WS_KEEPER_DUTIES_MAX . '">' . $boxes . '</div>'
            . '<template data-ws-keeper-blank>' . ws_keeper_setup_duty_html(array('key' => '', 'ready' => '', 'text' => ''), '', 'NEW') . '</template>'
            . '<template data-ws-keeper-sources-blank>' . ws_keeper_setup_ending_html($ready[WS_KEEPER_NEWS]['text'] ?? '', 'NEW') . ws_keeper_setup_sources_html(array(), array(), 'NEW') . '</template>'
            . '<div><button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-keeper-own><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Write a duty of your own')) . '</button></div>'
            . pg_sub_fold(lang('Quiet hours'), $quiet ? $quiet['start'] . ' – ' . $quiet['end'] : lang('None'),
                '<div class="ws-keeper-times">' . $time('quiet-start', lang('Start time'), $quiet['start'] ?? '') . $time('quiet-end', lang('End time'), $quiet['end'] ?? '') . '</div>'
                . '<p class="pg-field-help mb-0">' . h(lang('In these hours it puts nothing new online and writes to no customer; a text on a page that is online already may still change. It still tells you at once when something is wrong. Leave both empty for none.')) . '</p>'),
        '<button type="button" class="pg-button pg-button-ghost" data-ws-keeper-go="1"><i class="bi bi-arrow-left" aria-hidden="true"></i>' . h(lang('Back')) . '</button><button type="button" class="pg-button pg-button-fill" data-ws-keeper-ask data-working="' . h(lang('The assistant is working out what it needs for these duties. This can take a minute.')) . '" data-empty="' . h(lang('Write what the site keeper should do.')) . '" data-source="' . h(lang('Write at least one address for “Follow the news”.')) . '" data-lost="' . h(lang('The connection was lost. Try again.')) . '">' . h(lang('Continue')) . '<i class="bi bi-arrow-right" aria-hidden="true"></i></button>');
}

/**
 * The duties of the keeper removed last, while they are kept, each with its
 * old key: a page of its notebook is matched by it, and a new key would
 * leave the page to nobody. Pure but for lang().
 *
 * @param array|null $old    a row of ws_keeper_removed_rows(), null for none
 * @param array[]    $duties the boxes drawn already: key
 * @return array[] key, ready, name, text, taken, sources and pictures (its addresses)
 */
function ws_keeper_setup_again($old, $duties)
{
    $allowed = $old ? ws_keeper_permission($old)['allowed'] : null;
    $ready = ws_keeper_ready_duties();
    $out = array();

    foreach ($allowed ? $allowed['duties'] : array() as $duty) {
        if ($duty['can']) {
            $out[] = array('key' => $duty['key'], 'ready' => isset($ready[$duty['ready']]) ? $duty['ready'] : '', 'name' => ($duty['name'] !== '') ? $duty['name'] : mb_substr($duty['text'], 0, 80),
                'text' => $duty['text'], 'taken' => in_array($duty['key'], array_column($duties, 'key'), true),
                'sources' => $duty['web'], 'pictures' => $duty['pictures'] ?? array());
        }
    }

    return $out;
}

/**
 * The chips of ws_keeper_setup_again(), each with the box it brings, drawn
 * as the boxes of the step are. Pure but for lang().
 *
 * @param array[] $again
 * @return string HTML, '' for none
 */
function ws_keeper_setup_again_html($again)
{
    $chips = '';
    $boxes = '';

    foreach ($again as $duty) {
        $boxes .= '<template id="ws-keeper-again-' . h($duty['key']) . '">' . ws_keeper_setup_duty_html($duty, $duty['name'], 'again-' . $duty['key']) . '</template>';
        $chips .= '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-keeper-again="' . h($duty['key']) . '" data-ready="' . h($duty['ready']) . '" aria-pressed="' . ($duty['taken'] ? 'true' : 'false') . '"><i class="bi bi-clock-history" aria-hidden="true"></i><span>' . h($duty['name']) . '</span></button>';
    }

    return ($chips === '') ? '' : '<div><div class="pg-group-label mb-3" id="ws-keeper-again">' . h(lang('Duties of the keeper you removed')) . '</div><div class="ws-keeper-chips" role="group" aria-labelledby="ws-keeper-again">' . $chips . '</div>'
        . '<p class="pg-field-help mb-0 mt-1">' . h(lang('Take one from here to go on with its page of the notebook.')) . '</p>' . $boxes . '</div>';
}

/**
 * What the ready watch duties cannot read on this site yet. Pinegrap AI and
 * the site's model assistants read with one application; an agent of another
 * one is offered neither duty.
 *
 * @return string HTML, '' where nothing is missing
 */
function ws_keeper_setup_lacking()
{
    $app = ws_ai_app();

    if (!$app) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_gate.php');
    pg_api_panel_require('scopes');

    return ws_keeper_setup_lacking_html(ws_keeper_ready_lacking($app['scopes'], api_scope_groups()), (string) $app['name']);
}

/**
 * The lines of ws_keeper_setup_lacking(), each shown by the script once its
 * duty is picked. Pure but for lang().
 *
 * @param array  $lacking ws_keeper_ready_lacking()
 * @param string $app     the application's name
 * @return string HTML
 */
function ws_keeper_setup_lacking_html($lacking, $app)
{
    $html = '';

    foreach ($lacking as $duty => $one) {
        $html .= '<div class="alert theme-warning small py-3 mb-0" data-ws-keeper-lacks="' . h($duty) . '" hidden><strong>' . h(ws_keeper_ready_duties()[$duty]['label']) . '</strong><br>'
            . h(lang(array('string' => 'It cannot read these yet: {var:1}. The application “{var:2}” lacks the permission{suffix:1}: {var:3}.', 'vars' => array(implode(', ', $one['reads']), $app, implode(', ', $one['permissions'])), 'suffix' => (count($one['permissions']) === 1) ? '' : 's')))
            . ' <a href="api_settings.php" target="_blank" rel="noopener">' . h(lang('Application Access')) . '</a></div>';
    }

    return $html;
}

/**
 * A duty's box. Pure but for lang().
 *
 * @param array  $duty  key, ready, text, kept (it is allowed already), sources, pictures
 * @param string $label the ready duty's name, '' for one of the person's own
 * @param string $at    what makes its ids its own
 * @return string HTML
 */
function ws_keeper_setup_duty_html($duty, $label, $at)
{
    $id = 'ws-keeper-duty-' . $at;

    return '<div class="ws-keeper-duty" data-ws-keeper-duty data-key="' . h($duty['key']) . '" data-ready="' . h($duty['ready']) . '"' . (empty($duty['kept']) ? '' : ' data-kept') . '>'
        . '<div class="ws-keeper-duty-head"><label class="pg-field-label" for="' . h($id) . '">' . h(($label !== '') ? $label : lang('A duty of your own')) . '</label>'
        . (!empty($duty['kept']) ? '<span class="pg-text-meta">' . h(lang('Remove it in the list of duties')) . '</span></div>' : '<button type="button" class="pg-icon-button pg-icon-button-sm" data-ws-keeper-remove aria-label="' . h(lang('Remove this duty')) . '" title="' . h(lang('Remove this duty')) . '"><i class="bi bi-trash" aria-hidden="true"></i></button></div>')
        . '<textarea class="pg-input" id="' . h($id) . '" rows="3" maxlength="' . WS_KEEPER_DUTY_TEXT_MAX . '" placeholder="' . h(lang('For example: every morning, look at the new orders and tell me about the unpaid ones.')) . '">' . h($duty['text']) . '</textarea>'
        . (($duty['ready'] === WS_KEEPER_NEWS) ? ws_keeper_setup_ending_html((string) $duty['text'], $at) . ws_keeper_setup_sources_html((array) ($duty['sources'] ?? array()), (array) ($duty['pictures'] ?? array()), $at) : '') . '</div>';
}

/**
 * Who publishes an article of "Follow the news": a choice that writes the
 * last sentence of the duty's words. Drawn only where the right to publish
 * after reading the web can be given. Pure but for lang().
 *
 * @param string $text the duty's words
 * @param string $at   what makes its ids its own
 * @return string HTML
 */
function ws_keeper_setup_ending_html($text, $at)
{
    if (!ws_keeper_after_web_apart(array('ready' => WS_KEEPER_NEWS))) {
        return '';
    }

    $id = 'ws-keeper-ending-' . $at;
    $held = ws_keeper_ready_ending($text);
    $items = '';

    foreach (ws_keeper_ready_endings() as $key => $one) {
        $items .= '<label class="pg-seg-item"><input type="radio" class="visually-hidden" name="' . h($id) . '" value="' . h($key) . '" data-text="' . h($one['text']) . '"' . (($held === $key) ? ' checked' : '') . '>' . h($one['label']) . '</label>';
    }

    return '<div class="ws-keeper-ending" role="radiogroup" aria-label="' . h(lang('Who publishes an article?')) . '" data-ws-keeper-ending><div class="pg-field-label mb-0">' . h(lang('Who publishes an article?')) . '</div>'
        . '<div class="pg-seg pg-seg-wrap">' . $items . '</div>'
        . '<p class="pg-field-help mb-0">' . h(lang('The choice writes the last sentence of the duty. To let it publish, name in the duty the collection it writes in as well; without that each article waits for you.')) . '</p></div>';
}

/**
 * The addresses the duty "Follow the news" looks at: a row each, with the
 * tick that its pictures may be used, and always one row to write in. Pure
 * but for lang().
 *
 * @param string[] $sources
 * @param string[] $pictures those of them that are ticked
 * @param string   $at       what makes its ids its own
 * @return string HTML
 */
function ws_keeper_setup_sources_html($sources, $pictures, $at)
{
    $rows = '';

    foreach ($sources ?: array('') as $n => $url) {
        $id = 'ws-keeper-source-' . $at . '-' . (int) $n;
        $rows .= '<div class="ws-keeper-source" data-ws-keeper-source><label class="visually-hidden" for="' . h($id) . '">' . h(lang('Web address')) . '</label>'
            . '<input type="text" inputmode="url" class="pg-input" id="' . h($id) . '" maxlength="' . WS_ASSIST_OUTSIDE_URL_MAX . '" placeholder="https://" value="' . h($url) . '">'
            . '<button type="button" class="pg-icon-button pg-icon-button-sm" data-ws-keeper-source-remove aria-label="' . h(lang('Remove this address')) . '" title="' . h(lang('Remove this address')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>'
            . '<label class="ws-keeper-source-tick" for="' . h($id) . '-pictures"><input type="checkbox" class="pg-checkbox" id="' . h($id) . '-pictures"' . (in_array($url, $pictures, true) ? ' checked' : '') . '>' . h(lang('Its pictures may be used')) . '</label></div>';
    }

    return '<div class="ws-keeper-sources" role="group" aria-label="' . h(lang('Addresses it follows')) . '" data-ws-keeper-sources data-max="' . WS_ASSIST_OUTSIDE_WEB_MAX . '">'
        . '<div class="pg-field-label mb-0">' . h(lang('Addresses it follows')) . '</div>'
        . '<p class="pg-field-help mb-0">' . h(lang(array('string' => 'News pages or their feeds (RSS, Atom), up to {var:1}. A feed is the better source. With the tick, pictures of an article read from this source may be used, when they lie on the source\'s own address; tick it only where you have the right to use them.', 'vars' => WS_ASSIST_OUTSIDE_WEB_MAX))) . '</p>'
        . $rows
        . '<div><button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-keeper-source-add><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Add an address')) . '</button></div></div>';
}
