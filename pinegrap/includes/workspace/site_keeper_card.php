<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Settings > Assistants and agents, the row "Site keeper": what
 * the keeper does and, where it is not offered, whom to write to for it
 * (site_keeper.php). Drawn for an administrator, once the keeper is open.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');

/**
 * The row's part as the pane takes it, null where no row is drawn. A keeper
 * that was allowed something has its duties and its day read when the row
 * first opens (includes/settings/later.php).
 *
 * @param array  $viewer
 * @param string $later the address of its body, pg_settings_later_url()
 * @param int    $now
 * @return array|null html, line, pill, attention, guide (whether "How does this work?" stands in it)
 */
function ws_site_keeper_part($viewer, $later, $now)
{
    if (!WS_SITE_KEEPER_OPEN || !ws_site_keeper_ready() || !ws_site_keeper_may($viewer)) {
        return null;
    }

    $offered = ws_site_keeper_offered();
    $facts = $offered ? ws_site_keeper_row_facts($now) : null;

    if ($facts === null) {
        return array('html' => ws_site_keeper_card_html($offered ? ws_site_keeper_new_html() : '<p class="pg-field-help m-0">' . ws_site_keeper_sentence_html(false) . '</p>'),
            'line' => lang('One assistant for the site\'s daily work'), 'pill' => null, 'attention' => false, 'guide' => $offered);
    }

    return array('html' => ws_site_keeper_card_html(pg_settings_later_html($later)), 'guide' => false) + ws_site_keeper_fold($facts);
}

/**
 * What the row says of a keeper that was allowed something; null for one
 * that is not set up: none, one that ended, and one whose set-up was left
 * before anything was allowed.
 *
 * @param int  $now
 * @param bool $use whether a paused keeper's allowance is read too
 * @return array|null keeper (ws_site_keeper()), duties (of what is allowed), on, allowance (ws_keeper_allowance(),
 *                    null while it is paused and $use is not asked), reason (text, settings: why one that is on starts
 *                    nothing, as the band of its screen says it; '' for none)
 */
function ws_site_keeper_row_facts($now, $use = false)
{
    $keeper = ws_site_keeper();

    if (!$keeper || !$keeper['living']) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_running.php');
    $allowed = ws_keeper_permission($keeper)['allowed'];

    if ($allowed === null) {
        return null;
    }

    $on = $keeper['state'] === 'set_up';
    $allowance = ($on || $use) ? ws_keeper_allowance($keeper, $now) : null;
    $reason = array('text' => '', 'settings' => '');

    // Asked in the order of the keeper screen's band (ws_keeper_running_html()).
    if ($on) {
        $unfit = ws_site_keeper_assistant_refusal((string) $keeper['assistant']) !== '';
        $reason = ws_keeper_running_lack((string) $keeper['assistant'])
            ?: array('text' => ws_keeper_running_stop($unfit ? 'assistant_unfit' : ws_keeper_start_code($keeper, $allowance, 0, $now), $allowance), 'settings' => '');
    }

    return array('keeper' => $keeper, 'duties' => $allowed['duties'], 'on' => $on, 'allowance' => $allowance, 'reason' => $reason);
}

/**
 * The shut row's line and pill. Pure but for lang().
 *
 * @param array $facts ws_site_keeper_row_facts()
 * @return array line, pill, attention
 */
function ws_site_keeper_fold($facts)
{
    $count = count($facts['duties']);
    $said = ($count === 1) ? lang('1 duty') : lang(array('string' => '{var:1} duties', 'vars' => $count));

    if (!$facts['on']) {
        return array('line' => $said, 'pill' => array(lang('Paused'), 'pg-tone-gray'), 'attention' => false);
    }

    // On, but nothing starts: amber, so that it does not read as at work.
    $stops = $facts['reason']['text'] !== '';

    return array('line' => $stops ? $facts['reason']['text'] : $said, 'pill' => array(lang('On'), $stops ? 'pg-tone-amber' : 'pg-tone-teal'), 'attention' => $stops);
}

/**
 * The body of a keeper that was allowed something, for settings_pane.php:
 * null for anybody who may not see it and once it is not set up any more.
 *
 * @param array  $viewer
 * @param string $form   the settings form's id
 * @param int    $now
 * @return string|null HTML
 */
function ws_site_keeper_row_part($viewer, $form, $now)
{
    if (!ws_site_keeper_ready() || !ws_site_keeper_may($viewer) || !ws_site_keeper_offered()) {
        return null;
    }

    $facts = ws_site_keeper_row_facts($now, true);

    if ($facts === null) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_summary.php');
    $stops = ws_keeper_stops($facts['keeper']['id'])['stops'];
    $last = ws_keeper_last_runs();
    $week = ws_keeper_figures(PG_SITE_KEEPER_ID, (int) $now - 7 * 86400, $now);
    $rows = array();

    foreach ($facts['duties'] as $duty) {
        $paused = ws_keeper_paused_by($stops, $duty['key']);
        $ran = $last[$duty['key']] ?? null;
        $rows[] = array(
            'icon' => ws_keeper_ready_duties()[$duty['ready']]['icon'] ?? 'bi-list-check',
            'name' => ws_keeper_duty_called($duty),
            'line' => $duty['can'] ? ws_keeper_duty_rhythm($viewer, $duty) : (string) ($duty['cannot'][0] ?? ''),
            'last' => $ran ? lang(array('string' => 'Last run: {var:1}', 'vars' => ws_seen_ago_words($ran['at'], $now))) : '',
            'pill' => ws_keeper_duty_pill($duty, $ran, $week[$duty['key']] ?? null, $paused),
        );
    }

    return ws_site_keeper_row_html($facts, $rows, $form);
}

/**
 * What the keeper does, in one sentence. Pure but for lang().
 *
 * @return string plain text
 */
function ws_site_keeper_sentence()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');

    return WS_SITE_KEEPER_ALONE ? lang('The Site keeper does the daily work you give it by itself and writes to you about what it did.')
        : lang('The Site keeper does the daily work you give it, asks you on a card before each change and writes to you about what it did.');
}

/**
 * What the keeper does and, where the site cannot have one now, the contact
 * page. Pure but for lang().
 *
 * @param bool $offered ws_site_keeper_offered()
 * @return string HTML
 */
function ws_site_keeper_sentence_html($offered)
{
    $said = h(ws_site_keeper_sentence());

    if (!$offered) {
        $said .= ' ' . lang(array(
            'string' => 'To have it on this site, write to us at {var:1}.',
            'vars'   => '<a href="https://www.kodpen.com/iletisim" target="_blank" rel="noopener">www.kodpen.com/iletisim</a>',
        ));
    }

    return $said;
}

/**
 * The card's markup. Pure but for lang().
 *
 * @param string $body HTML
 * @return string HTML
 */
function ws_site_keeper_card_html($body)
{
    return '
    <div id="pgset-ws-keeper" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">' . h(lang('Site keeper')) . '</div>
            <div class="card-body">' . $body . '</div>
        </div>
    </div>';
}

/**
 * The body of a site that can have a keeper and has none: what it does, the
 * duties it can be given and the way to its set-up. Pure but for lang().
 *
 * @return string HTML
 */
function ws_site_keeper_new_html()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_help.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_ready.php');
    $chips = '';

    foreach (ws_keeper_ready_duties() as $duty) {
        $chips .= '<li class="pg-pill pg-tone-gray"><i class="bi ' . h($duty['icon']) . '" aria-hidden="true"></i>' . h($duty['label']) . '</li>';
    }

    return ws_assistants_help_html('ws-keeper') . '
                <ul class="ws-keeper-chips list-unstyled mb-0" aria-label="' . h(lang('Ready duties')) . '">' . $chips . '</ul>
                <a class="pg-button pg-button-quiet pg-button-sm mt-4" href="site_keeper.php"><i class="bi bi-house-check" aria-hidden="true"></i>' . h(lang('Set up the Site keeper')) . '</a>';
}

/**
 * The body of a keeper that was allowed something: why nothing starts, its
 * duties, the day's use, and the way to its screen beside Pause or Go on.
 * Everything else of it stays on its own screen. Pure but for lang().
 *
 * @param array   $facts ws_site_keeper_row_facts(), with its allowance
 * @param array[] $rows  icon, name, line (when it wakes, or why it cannot be done), last, pill (label, tone) of each duty
 * @param string  $form  the settings form's id
 * @return string HTML
 */
function ws_site_keeper_row_html($facts, $rows, $form)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_list.php');
    $note = '';
    $list = '';

    if (!$facts['on']) {
        $note = '<div class="alert theme-secondary small py-3 mb-0">' . h(lang('Paused: no duty starts and one at work stops. Its permission stays as it is.')) . '</div>';
    } elseif ($facts['reason']['text'] !== '') {
        $note = '<div class="alert theme-warning small py-3 mb-0 ws-keeper-note"><span>' . h($facts['reason']['text']) . '</span>'
            . (($facts['reason']['settings'] !== '') ? '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($facts['reason']['settings']) . '">' . h(lang('Settings')) . '</a>' : '') . '</div>';
    }

    foreach ($rows as $row) {
        $list .= '<div class="ws-agset-row ws-keeper-duty-row"><span class="pg-icon-tile ws-agset-face pg-tone-blue" aria-hidden="true"><i class="bi ' . h($row['icon']) . '"></i></span>'
            . '<div class="ws-agset-main"><div class="ws-agset-name"><strong class="pg-list-row-title">' . h($row['name']) . '</strong></div>'
            . (($row['line'] !== '') ? '<div class="pg-text-meta">' . h($row['line']) . '</div>' : '')
            . (($row['last'] !== '') ? '<div class="pg-text-meta">' . h($row['last']) . '</div>' : '') . '</div>'
            . '<span class="pg-pill ws-agset-state pg-tone-' . h($row['pill']['tone']) . '">' . h($row['pill']['label']) . '</span></div>';
    }

    return '<div class="d-grid gap-4">' . $note
        . (($list !== '') ? '<div class="pg-card-inner ws-agset-list">' . $list . '</div>' : '<p class="pg-text-2 mb-0">' . h(lang('It has no duty now, so it does nothing.')) . '</p>')
        . ws_keeper_use_html($facts['allowance'])
        . '<div class="d-flex flex-wrap gap-2"><a class="pg-button pg-button-quiet pg-button-sm" href="site_keeper.php"><i class="bi bi-house-check" aria-hidden="true"></i>' . h(lang('Open the Site keeper')) . '</a>'
        . ($facts['on'] ? ws_assistant_own_button($form, 'keeper_pause', 'pg-button pg-button-quiet pg-button-sm', '<i class="bi bi-pause" aria-hidden="true"></i>' . h(lang('Pause')))
            : ws_assistant_own_button($form, 'keeper_go_on', 'pg-button pg-button-quiet pg-button-sm', '<i class="bi bi-play" aria-hidden="true"></i>' . h(lang('Go on')))) . '</div></div>';
}

/**
 * The row's Pause and Go on, by the move of the keeper's own switch. Which
 * one was pressed says where to: a page drawn before somebody else moved it
 * is refused by the move itself.
 *
 * @param array    $viewer
 * @param bool     $on       Go on
 * @param liveform $liveform takes the notice
 * @param callable $warn     takes a refusal's sentence
 * @param int      $now
 * @return void
 */
function ws_site_keeper_row_post($viewer, $on, $liveform, $warn, $now)
{
    $done = ws_site_keeper_move($viewer, $on ? 'set_up' : 'paused', $now);

    if (!$done['ok']) {
        $warn(h($done['error']));

        return;
    }

    $liveform->add_notice($on ? lang('The Site keeper goes on.') : lang('Paused: no duty starts and one at work stops. Its permission stays as it is.'));
}
