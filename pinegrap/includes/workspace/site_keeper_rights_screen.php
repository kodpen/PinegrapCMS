<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - "Not used" in the card "Permission" of the Site keeper's
 * screen: each right no run used since the last look, with "Remove". What is
 * unused comes from site_keeper_rights_look.php; taking a right away needs no
 * new permission (ws_keeper_narrow()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_rights_look.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allow.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan_difference.php');

/**
 * The unused rights one by one, each as ws_keeper_narrow() takes it. Pure.
 *
 * @param array $unused ws_keeper_rights_unused()
 * @return array the button's key => duties => one duty => one right, or true for the whole duty
 */
function ws_keeper_rights_apart($unused)
{
    $out = array();

    foreach ($unused['duties'] ?? array() as $duty => $off) {
        if ($off === true) {
            $out[$duty . '|'] = array('duties' => array($duty => true));
            continue;
        }

        foreach ($off as $kind => $rights) {
            foreach (is_array($rights) ? $rights : array('' => true) as $at => $right) {
                // The areas are named by their key, the lists by their value.
                $name = ($kind === 'areas') ? $at : (($right === true) ? '' : $right);
                $one = ($kind === 'areas') ? array($at => $right) : (($right === true) ? true : array($right));
                $out[$duty . '|' . $kind . '|' . $name] = array('duties' => array($duty => array($kind => $one)));
            }
        }
    }

    return $out;
}

/**
 * The unused rights as the screen lists them. One that taking away would
 * change nothing of is left out.
 *
 * @param array $viewer
 * @param array $plan   what is allowed
 * @param array $unused ws_keeper_rights_unused()
 * @return array[] key, duty (its name), text
 */
function ws_keeper_rights_lines($viewer, $plan, $unused)
{
    $out = array();

    foreach (ws_keeper_rights_apart($unused) as $key => $off) {
        $of = (string) key($off['duties']);
        $duty = ws_keeper_plan_duty($plan, $of);

        if (!$duty) {
            continue;
        }

        if ($off['duties'][$of] === true) {
            $out[] = array('key' => $key, 'duty' => ws_keeper_duty_called($duty), 'text' => lang('The whole duty; it was paused all this time.'));
            continue;
        }

        $less = ws_keeper_plan_narrow($plan, $off);
        // A duty that may do nothing any more is taken away with its last right.
        $ends = !ws_keeper_plan_duty($less, $of);
        $texts = array();

        // What the plan has and the smaller one would not: all that goes with it.
        foreach ($ends ? array() : ws_keeper_plan_difference($less, $plan) as $item) {
            $texts[] = ws_keeper_difference_text($viewer, $item);
        }

        if ($ends) {
            $texts[] = lang('All it may do; the duty goes with it.');
        }

        $texts = array_values(array_unique(array_filter($texts, 'strlen')));

        if ($texts) {
            $out[] = array('key' => $key, 'duty' => ws_keeper_duty_called($duty), 'text' => implode(' · ', $texts));
        }
    }

    return $out;
}

/**
 * "Not used in the last 90 days"; '' when there is none, or the permission is
 * younger than that.
 *
 * @param array $viewer
 * @param array $keeper ws_site_keeper()
 * @param array $plan   what is allowed
 * @param int   $now
 * @return string HTML
 */
function ws_keeper_rights_html($viewer, $keeper, $plan, $now)
{
    $look = ws_keeper_rights_look($keeper, $now);
    $lines = ws_keeper_rights_lines($viewer, $plan, $look['unused']);
    $rows = '';

    foreach ($lines as $line) {
        $rows .= '<li class="ws-keeper-note-row"><div class="ws-keeper-note-text"><div>' . h($line['text']) . '</div><div class="pg-text-meta">' . h($line['duty']) . '</div></div>'
            . '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-keeper-do="ws_site_keeper_right_remove" data-key="' . h($line['key']) . '" data-title="' . h(lang('Take this right away?')) . '" data-message="'
            . h($line['duty'] . ' · ' . $line['text'] . ' · ' . lang('To give it back you allow the plan again.')) . '" data-confirm="' . h(lang('Remove')) . '" data-variant="danger" aria-label="' . h(lang('Remove') . ': ' . $line['duty'] . ', ' . $line['text']) . '">' . h(lang('Remove')) . '</button></li>';
    }

    return ($rows === '') ? '' : pg_sub_fold(lang(array('string' => 'Not used in the last {var:1} days', 'vars' => $look['days'])), (string) count($lines),
        '<p class="pg-text-2 mb-0">' . h(lang('It keeps these until you take them away. The addresses it reads outside, the servers and the times to wake are not counted.')) . '</p><ul class="ws-keeper-note-list">' . $rows . '</ul>', 'ws-keeper-unused');
}

/**
 * "Remove" beside one: only what is still unused goes.
 *
 * @param array  $viewer
 * @param string $key    ws_keeper_rights_apart()
 * @param int    $now
 * @return array ok, error
 */
function ws_keeper_right_remove($viewer, $key, $now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    $open = ws_keeper_permission_open($viewer);

    if (!$open['keeper']) {
        return array('ok' => false, 'error' => $open['error']);
    }

    $apart = ws_keeper_rights_apart(ws_keeper_rights_look($open['keeper'], $now)['unused']);

    if (!isset($apart[$key])) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    $done = ws_keeper_narrow($viewer, $apart[$key], $now);

    if ($done['ok']) {
        ws_keeper_rights_looked($open['keeper'], $now);
    }

    return $done;
}
