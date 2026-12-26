<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - Settings > Assistants and agents, "Changes without asking":
 * for each assistant two switches, a product's "on sale" and an offer's
 * status, that allow it for the whole site (standing_leave.php). Roles 0 to
 * 2 see and change them. A permission that does not hold now is drawn on,
 * with its reason; the switch of a change the reader may not make cannot be
 * switched on.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');

/**
 * What the card shows, null for whoever may not switch it.
 *
 * @param array $viewer
 * @return array|null assistants (key, name, handle, switches: kind => label,
 *                    on, rests, may, line)
 */
function ws_standing_site_card_values($viewer)
{
    if (!ws_standing_site_may($viewer) || !ws_standing_ready()) {
        return null;
    }

    $rows = ws_standing_site_rows();
    $may = array();

    foreach (array_keys(ws_change_standing_kinds()) as $kind) {
        $may[$kind] = ws_change_allowed($viewer, $kind);
    }

    $out = array();
    // One drawing of the card looks at a giver and a kind once.
    $holds = array();

    foreach (ws_assistants() as $key => $assistant) {
        if (!ws_standing_key_is($key)) {
            continue;
        }

        $switches = array();

        foreach ($may as $kind => $allowed) {
            $leave = $rows[$key][$kind] ?? null;
            $by = is_array($leave) ? (int) $leave['given_by'] . ' ' . $kind : '';

            if (($by !== '') && !isset($holds[$by])) {
                $holds[$by] = array(ws_standing_holds($leave, $kind), ws_standing_person_name((int) $leave['given_by']));
            }

            // One whose giver may no longer give it is drawn as given: it would
            // hold again with their right, and is taken back by its switch.
            $on = ($by !== '');
            $rests = $on && !$holds[$by][0];
            $line = '';

            if ($rests) {
                $line = lang(array('string' => 'Not in force now: {var:1} allowed it and may not make this change any more. Switch it off to take it back.', 'vars' => $holds[$by][1]));
            } elseif ($on) {
                $line = lang(array('string' => 'Allowed by {var:1} on {var:2}', 'vars' => array($holds[$by][1], ws_standing_day((int) $leave['given_at']))));
            } elseif (!$allowed) {
                $line = lang('You may not make this change yourself.');
            }

            $switches[$kind] = array(
                'label' => ws_standing_kind_label($kind),
                'on'    => $on,
                'rests' => $rests,
                // Switched off by any of them; switched on by who may make it.
                'may'   => $on || $allowed,
                'line'  => $line,
            );
        }

        $out[] = array('key' => (string) $key, 'name' => (string) $assistant['name'], 'switches' => $switches);
    }

    return array('assistants' => $out);
}

/**
 * The card's markup. Pure but for lang().
 *
 * @param array $v ws_standing_site_card_values()
 * @return string HTML
 */
function ws_standing_site_card_html($v)
{
    $groups = '';

    foreach ((array) $v['assistants'] as $assistant) {
        $rows = '';
        $slug = str_replace(':', '-', $assistant['key']);

        foreach ($assistant['switches'] as $kind => $switch) {
            $id = 'ws_standing_' . $slug . '_' . $kind;
            $name = '[' . $assistant['key'] . '][' . $kind . ']';
            $rows .= '
                    <div class="pg-value-row">
                        <span class="pg-value-row-text"><label class="pg-value-row-name" for="' . h($id) . '">' . h($switch['label']) . '</label>'
                . (($switch['line'] !== '') ? '<span class="pg-value-row-line" id="' . h($id) . '-help">' . h($switch['line']) . '</span>' : '') . '</span>
                        ' . ($switch['may'] ? '<input type="hidden" name="ws_standing_was' . h($name) . '" value="' . ($switch['on'] ? '1' : '0') . '">' : '')
                . '<input class="pg-switch" type="checkbox" name="ws_standing' . h($name) . '" value="1" id="' . h($id) . '"'
                . (($switch['line'] !== '') ? ' aria-describedby="' . h($id) . '-help"' : '') . ($switch['on'] ? ' checked' : '') . ($switch['may'] ? '' : ' disabled') . '>
                    </div>';
        }

        $groups .= '
                <div class="pg-field-label mt-5" id="ws_standing_' . h($slug) . '">' . h($assistant['name']) . '</div>
                <div class="pg-card-inner" role="group" aria-labelledby="ws_standing_' . h($slug) . '">' . $rows . '
                </div>';
    }

    if ($groups === '') {
        $groups = '
                <div class="pg-card-inner mt-5"><div class="pg-value-row pg-text-meta">' . h(lang('No assistant is switched on.')) . '</div></div>';
    }

    return '
    <div id="pgset-ws-standing" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">' . h(lang('Changes without asking')) . '</div>
            <div class="card-body">
                <p class="pg-field-help m-0">' . h(lang('Switched on, the assistant makes the change without asking in the work of everybody who may make it themself. What it may do in a channel still decides there, and the change can be undone for 7 days.')) . '</p>' . $groups . '
            </div>
        </div>
    </div>';
}

/**
 * Writes the switches that were moved: a switch posted as it was drawn
 * changes nothing, so a permission given or taken back meanwhile stays.
 * Each is checked anew for the person saving.
 *
 * @param array $viewer
 * @param mixed $was    ws_standing_was, as drawn: assistant => kind => 0|1
 * @param mixed $posted ws_standing: assistant => kind => 1
 * @return bool false when one was refused
 */
function ws_standing_site_card_save($viewer, $was, $posted)
{
    if (!is_array($was) || !$was) {
        return true;
    }

    if (!ws_standing_site_may($viewer) || !ws_standing_ready()) {
        return false;
    }

    $rows = ws_standing_site_rows();
    $assistants = ws_assistants();
    $posted = is_array($posted) ? $posted : array();
    $kept = true;

    foreach ($was as $key => $kinds) {
        foreach (is_array($kinds) ? $kinds : array() as $kind => $drawn) {
            $on = is_array($posted[$key] ?? null) && !empty($posted[$key][$kind]);

            if ($on === (is_scalar($drawn) && ((string) $drawn === '1')) || !isset(ws_change_standing_kinds()[(string) $kind])) {
                continue;
            }

            $leave = $rows[(string) $key][(string) $kind] ?? null;

            if (!$on) {
                $kept = (!$leave || ws_standing_take_back($viewer, (int) $leave['id'])) && $kept;
            } elseif (!isset($assistants[(string) $key]) || !ws_change_allowed($viewer, (string) $kind)) {
                $kept = false;
            } elseif (!$leave || !ws_standing_holds($leave, (string) $kind)) {
                $kept = ws_standing_give($viewer, 0, 0, (string) $key, (string) $kind) && $kept;
            }
        }
    }

    return $kept;
}

/**
 * The card's folded row: how many permissions stand. Pure but for lang().
 *
 * @param array $v ws_standing_site_card_values()
 * @return array line, pill, attention
 */
function ws_assistants_fold_standing($v)
{
    $on = 0;

    foreach ((array) $v['assistants'] as $assistant) {
        foreach ($assistant['switches'] as $switch) {
            $on += ($switch['on'] && empty($switch['rests'])) ? 1 : 0;
        }
    }

    return array(
        'line'      => ($on > 0) ? lang(array('string' => 'Allowed for the whole site: {var:1}', 'vars' => $on)) : lang('Putting a product on sale and switching an offer are asked every time'),
        'pill'      => null,
        'attention' => false,
    );
}
