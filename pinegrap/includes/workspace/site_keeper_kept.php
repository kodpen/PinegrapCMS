<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's screen, what a person has settled about it:
 * "Permission" (what is allowed, by whom, every change of it, the keeper's
 * end) and "Report" (who gets it, when the summary goes). It draws what
 * site_keeper_permission.php and site_keeper_report.php keep.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rights_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_readers.php');

/** Changes of the permission the screen shows, the newest first. */
define('WS_KEEPER_HISTORY_SHOWN', 20);

/**
 * What a duty does by itself, by the plan's names. Pure.
 *
 * @param array $duty ws_keeper_duty()
 * @return string[]
 */
function ws_keeper_kept_acts($duty)
{
    return array_merge(array_keys($duty['areas'], 'apply', true), $duty['publish'] ? array('publish') : array(), $duty['after_web'] ? array('after_web') : array(), $duty['at_night'] ? array('at_night') : array(), $duty['tier3'], $duty['outside_texts'] ? array('outside_texts') : array());
}

/**
 * What each duty does by itself once its permission is a yes to that, as one
 * line a duty. Reads the catalogues.
 *
 * @param array $plan ws_keeper_plan(), what is allowed
 * @return array[] name, line
 */
function ws_keeper_older_duties($plan)
{
    $out = array();

    foreach ($plan['duties'] as $duty) {
        if ($duty['can']) {
            $acts = array_merge(array_map('ws_keeper_named', ws_keeper_kept_acts($duty)), array_map('ws_keeper_alone_text', $duty['alone']));
            $out[] = array('name' => ws_keeper_duty_called($duty), 'line' => $acts ? lang(array('string' => 'By itself: {var:1}', 'vars' => implode(', ', $acts))) : lang('Changes nothing by itself.'));
        }
    }

    return $out;
}

/**
 * The one yes a permission asks for that was given while the keeper only
 * proposed, with what each of its duties then does.
 *
 * @param array $permission ws_keeper_permission(), one that allows something
 * @param bool  $offered    whether a right can be given here
 * @return string HTML, '' where nothing is asked
 */
function ws_keeper_older_html($permission, $offered)
{
    $duties = ($offered && WS_SITE_KEEPER_ALONE && !$permission['alone']) ? ws_keeper_older_duties($permission['allowed']) : array();
    $rows = '';

    foreach ($duties as $duty) {
        $rows .= '<div class="ws-keeper-fact"><dt>' . h($duty['name']) . '</dt><dd>' . h($duty['line']) . '</dd></div>';
    }

    return ($rows === '') ? '' : '<section class="pg-card ws-keeper-card" id="ws-keeper-older" aria-labelledby="ws-keeper-older-name"><h2 class="pg-title-section mb-0" id="ws-keeper-older-name">' . h(lang('May it work by itself now?')) . '</h2>'
        . '<p class="pg-text-2 mb-0">' . h(lang('You allowed these duties when the Site keeper only proposed. Until you say yes once, every change goes on waiting for you on a card.')) . '</p>'
        . '<dl class="ws-keeper-facts">' . $rows . '</dl>'
        . '<p class="pg-text-meta mb-0">' . h(lang('It may also hand a matter over to a person as a task. To allow less, change the permission below.')) . '</p>'
        . '<div><button type="button" class="pg-button pg-button-fill" data-ws-keeper-do="ws_site_keeper_alone" data-key="' . h(ws_keeper_alone_mark($permission['allowed'])) . '">' . h(lang('Yes, let it work by itself')) . '</button></div></section>';
}

/**
 * "Permission".
 *
 * @param array $viewer
 * @param array $keeper     ws_site_keeper()
 * @param array $permission ws_keeper_permission(), one that allows something
 * @param bool  $offered    whether it can be changed here
 * @return string HTML
 */
function ws_keeper_kept_html($viewer, $keeper, $permission, $offered)
{
    $history = array_slice(array_reverse($permission['history']), 0, WS_KEEPER_HISTORY_SHOWN);
    $people = ws_people(array_values(array_unique(array_filter(array_merge(array($keeper['allowed_by']), array_column($history, 'by'))))));
    $names = array_column($people, 'name', 'id');
    $duties = '';
    $applies = false;
    $alone = ws_keeper_acts_alone($keeper);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_emergency.php');

    foreach ($permission['allowed']['duties'] as $duty) {
        if ($duty['can']) {
            $applies = $applies || ws_keeper_kept_acts($duty);
            $duty = $alone ? $duty : ws_keeper_duty_proposing($duty);
            $acts = ws_keeper_kept_acts($duty);
            $state = $acts ? lang('Applies') : ((in_array('propose', $duty['areas'], true) || !empty($duty['asks'])) ? lang('Proposes') : lang('Reads'));
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_services.php');
            $state .= ws_keeper_services_wait($duty) ? ' · ' . lang('A service waits for your tick') : '';
            $duties .= pg_sub_fold(ws_keeper_duty_called($duty), $state, ws_keeper_allow_facts_html($viewer, $duty, $acts) . ws_keeper_page_fact($duty));
        }
    }

    return '<section class="pg-card ws-keeper-card" aria-labelledby="ws-keeper-kept"><div class="ws-keeper-may-head"><h2 class="pg-title-section mb-0" id="ws-keeper-kept">' . h(lang('Permission')) . '</h2>'
        . ($offered ? '<a class="pg-button pg-button-quiet pg-button-sm" href="site_keeper.php?step=2"><i class="bi bi-pencil" aria-hidden="true"></i>' . h(lang('Change')) . '</a>' : '') . '</div>'
        . '<p class="pg-text-2 mb-0">' . h(lang(array('string' => 'Allowed by {var:1}, {var:2}.', 'vars' => array($names[$keeper['allowed_by']] ?? lang('Former member'), pg_short_time_text($keeper['allowed_at']))))) . '</p>'
        . ($applies ? ws_keeper_allow_waits_html($alone) : '')
        . (($duties !== '') ? '<div class="ws-keeper-allow ws-keeper-kept">' . $duties . '</div>' : '')
        . ws_keeper_emergency_kept_html($keeper, $permission['allowed'])
        . ($offered ? ws_keeper_rights_html($viewer, $keeper, $permission['allowed'], time()) : '')
        . ($history ? pg_sub_fold(lang('History'), (string) count($permission['history']), ws_keeper_history_html($viewer, $history, $names, count($permission['history']))) : '')
        . '<div><button type="button" class="pg-button pg-button-quiet" data-ws-keeper-do="ws_site_keeper_remove" data-title="' . h(lang('Remove the keeper?')) . '" data-message="'
        . h(lang('Every run stops at once and its permission ends. What it changed stays, and what it left can be read here for 30 days. To have a keeper again you set up a new one.')) . '" data-confirm="' . h(lang('Remove the keeper')) . '" data-variant="danger"><i class="bi bi-trash" aria-hidden="true"></i>' . h(lang('Remove the keeper')) . '</button></div></section>';
}

/**
 * The permission's changes: who, when, what came and what went.
 *
 * @param array   $viewer
 * @param array[] $history of ws_keeper_permission(), the newest first
 * @param array   $names   user id => name
 * @param int     $all     how many are kept
 * @return string HTML
 */
function ws_keeper_history_html($viewer, $history, $names, $all)
{
    $html = '';

    foreach ($history as $entry) {
        $lines = '';

        foreach ($entry['lines'] as $item) {
            $went = ($item['side'] ?? '') === 'went';
            $text = ws_keeper_history_text($viewer, $item, $went);
            $lines .= ($text !== '') ? '<li class="pg-effect ' . ($went ? 'pg-effect-go' : 'pg-effect-info') . '"><i class="bi ' . ($went ? 'bi-dash-circle-fill' : 'bi-plus-circle-fill') . '" aria-hidden="true"></i><div>' . h($text)
                . (((string) ($item['duty'] ?? '') !== '') ? '<span class="pg-effect-line">' . h($item['duty']) . '</span>' : '') . '</div></li>' : '';
        }

        $html .= '<li><div class="pg-text-meta">' . h(pg_short_time_text($entry['at']) . ' · ' . ($names[$entry['by']] ?? lang('Former member'))) . '</div>'
            . (($lines !== '') ? '<ul class="pg-card-inner pg-effects">' . $lines . '</ul>' : '<div class="pg-text-2">' . h(lang('Allowed again as it stood.')) . '</div>') . '</li>';
    }

    return '<ol class="ws-keeper-history">' . $html . '</ol>'
        . (($all > count($history)) ? '<p class="pg-text-meta mb-0">' . h(lang(array('string' => 'The newest {var:1} of {var:2} changes.', 'vars' => array(count($history), $all)))) . '</p>' : '');
}

/**
 * One line of the history in words; '' for one that says nothing. What went
 * is told by its name, as it stood.
 *
 * @param array $viewer
 * @param array $item   ws_keeper_plan_difference() as kept
 * @param bool  $went
 * @return string
 */
function ws_keeper_history_text($viewer, $item, $went)
{
    $item = array('code' => (string) ($item['code'] ?? ''), 'about' => $item['about'] ?? '', 'to' => (string) ($item['to'] ?? ''));

    // The other one that came in its place says it.
    if ($item['code'] === 'assistant') {
        return $went ? '' : ws_keeper_difference_text($viewer, $item, ws_assistant_name((string) $item['about']));
    }

    if (!$went) {
        return ws_keeper_difference_text($viewer, $item);
    }

    switch ($item['code']) {
        case 'duty':
            return lang('A duty was taken away');

        case 'level':
        case 'wake':
            $text = ($item['code'] === 'level') ? ws_keeper_difference_text($viewer, $item) : ws_keeper_wake_text($viewer, $item['about']);
            break;

        case 'scope':
            return lang(array('string' => '{var:1}: in fewer places than before', 'vars' => ws_keeper_named($item['about'])));

        case 'service':
        case 'template':
            $text = ws_keeper_difference_text($viewer, $item);
            break;

        case 'channel':
            $text = ws_scheduled_channel_said($viewer, ws_channel((int) $item['about']));
            break;

        case 'alone':
        case 'emergency':
            $text = ws_keeper_difference_text($viewer, $item);
            break;

        case 'publish':
        case 'after_web':
        case 'at_night':
        case 'outside_texts':
        case 'web_search':
            $text = ws_keeper_named($item['code']);
            break;

        default:
            // A kind of entry that is more than a name says itself.
            $text = is_array($item['about']) ? ws_keeper_difference_text($viewer, $item) : (in_array($item['code'], array('address', 'web', 'mcp'), true) ? (string) $item['about'] : ws_keeper_named($item['about']));
    }

    return ($text !== '') ? lang(array('string' => 'Taken away: {var:1}', 'vars' => $text)) : '';
}

/**
 * "Report".
 *
 * @param array $viewer
 * @param array $keeper  ws_site_keeper()
 * @param array $plan    what is allowed
 * @param bool  $offered whether the addresses can be changed here
 * @return string HTML
 */
function ws_keeper_report_card_html($viewer, $keeper, $plan, $offered)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_asks.php');
    $report = ws_keeper_report($keeper['report']);
    $to = ws_keeper_report_to($keeper);
    $readers = ws_keeper_readers(ws_keeper_report_named($keeper), $keeper['report']['whose'] ?? null);
    $channel = ($plan['report_channel'] > 0) ? ws_scheduled_channel_said($viewer, ws_channel($plan['report_channel'])) : '';
    $hours = array();

    foreach (range(0, 23) as $hour) {
        $hours[$hour] = date(pg_time_format_code(), mktime($hour, 0, 0, 1, 1, 2026));
    }

    $select = function ($name, $label, $options, $chosen, $hidden = false) {
        $html = '';

        foreach ($options as $value => $text) {
            $html .= '<option value="' . h($value) . '"' . (((string) $value === (string) $chosen) ? ' selected' : '') . '>' . h($text) . '</option>';
        }

        return '<div data-ws-keeper-of="' . $name . '"' . ($hidden ? ' hidden' : '') . '><label class="pg-field-label" for="ws-keeper-summary-' . $name . '">' . h($label) . '</label><select class="pg-input" id="ws-keeper-summary-' . $name . '" name="' . $name . '">' . $html . '</select></div>';
    };

    return '<section class="pg-card ws-keeper-card" aria-labelledby="ws-keeper-report"><h2 class="pg-title-section mb-0" id="ws-keeper-report">' . h(lang('Report')) . '</h2>'
        . '<dl class="ws-keeper-facts"><div class="ws-keeper-fact"><dt>' . h(lang('E-mail addresses')) . '</dt><dd>' . ws_keeper_readers_html($readers) . '</dd></div>'
        . (($channel !== '') ? '<div class="ws-keeper-fact"><dt>' . h(lang('Workspace channel')) . '</dt><dd>' . h($channel) . '</dd></div>' : '') . '</dl>'
        . ($to ? '' : '<div class="alert theme-warning small py-3 mb-0">' . h($readers ? lang('None of these addresses may get the Site keeper\'s mails, so nobody gets them.') : lang('The Site keeper has no report address, so nobody gets its mails.')) . '</div>')
        . ($offered ? '<p class="pg-field-help mb-0">' . h(lang('Where it reports is part of the permission. To change it, press “Change” and go on to the last step.')) . '</p>' : '')
        . '<div class="ws-keeper-summary" data-ws-keeper-form>'
        . $select('every', lang('Summary by e-mail'), array('daily' => lang('Every day'), 'weekly' => lang('Every week')), $report['every'])
        . $select('day', lang('Weekday'), ws_recurrence_weekday_names(), $report['day'], $report['every'] === 'daily')
        . $select('hour', lang('Hour'), $hours, $report['hour'])
        . '<button type="button" class="pg-button pg-button-quiet" data-ws-keeper-do="ws_site_keeper_report">' . h(lang('Save')) . '</button></div>'
        . ($to ? '<div><button type="button" class="pg-button pg-button-quiet" data-ws-keeper-do="ws_site_keeper_test_mail"><i class="bi bi-envelope" aria-hidden="true"></i>' . h(lang('Send a test mail')) . '</button></div>' : '')
        . ws_keeper_seen_html($to, ws_keeper_seen_read(pg_config_text(WS_KEEPER_SEEN_ROW), $keeper['id']), time())
        . ws_keeper_beat_html($to, pg_keeper_beat_state(pg_config_text(PG_KEEPER_BEAT_ROW))['on']) . '</section>';
}
