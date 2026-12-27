<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the kinds of change whose record stands alone: there is one
 * of it, always under the same id, so none is searched for or read before a
 * change of it is proposed (ws_ai_propose_refusal()). The site's settings are
 * the only one. What a proposal of a setting is told beside its answer: the
 * settings as they stand and the screen they are on. Loaded where a change is
 * proposed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The one id of a kind whose record stands alone, 0 for every other kind:
 * its id is found by reading. Pure.
 *
 * @param string $type a kind of ws_change_types()
 * @return int
 */
function ws_ai_standing_id($type)
{
    return in_array((string) $type, array('setting', 'maintenance_page'), true) ? 1 : 0;
}

/**
 * The fields of the site's settings a propose_change call names, whether it
 * holds one change or a chain, by their keys. Pure but for the catalogue.
 *
 * @param array $args the tool's arguments
 * @return string[]
 */
function ws_ai_standing_names($args)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_fields.php');
    $names = array();

    if (!empty($args['chain'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');

        foreach (ws_ai_chain_steps($args['chain']) as $step) {
            if ($step['type'] === 'setting') {
                $names = array_merge($names, array_keys($step['fields']));
            }
        }
    } elseif (strtolower(trim(is_scalar($args['type'] ?? null) ? (string) $args['type'] : '')) === 'setting') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_fields.php');
        $names = array_keys((array) ws_ai_fields_sent($args));
    }

    return array_values(array_unique(array_map(function ($name) {
        return ws_change_field_key('setting', $name);
    }, $names)));
}

/**
 * The screens of Site Settings that hold a setting a change may name, by the
 * names of pg_settings_categories(), whose large file is not loaded for them.
 *
 * @return array pane => name
 */
function ws_ai_standing_screens()
{
    return array('general' => lang('General'), 'seo' => 'SEO', 'contact' => lang('Communication'));
}

/**
 * What the tool's answer adds for a change of the site's settings: each card
 * the call names, with its screen, the address and its settings as they
 * stand, so "it is already so" can be said and the right screen named. Only
 * for a person who may open those screens; nothing for any other change.
 *
 * @param array $asker ws_ai_viewer()
 * @param array $args  the tool's arguments
 * @return array empty, or settings and settings_note
 */
function ws_ai_standing_told($asker, $args)
{
    $names = ws_ai_standing_names($args);

    if (!$names || !ws_change_allowed($asker, 'setting', 1)) {
        return array();
    }

    $fields = pg_settings_fields_offered();
    $cards = array();

    foreach ($names as $name) {
        if (isset($fields[$name])) {
            $cards[$fields[$name]['card']] = $fields[$name]['pane'];
        }
    }

    $told = array();
    $panes = ws_ai_standing_screens();
    $labels = pg_settings_field_cards();

    foreach ($cards as $card => $pane) {
        $values = array();

        foreach (pg_settings_fields_read(array_keys(array_filter($fields, function ($field) use ($card) {
            return $field['card'] === $card;
        }))) as $name => $value) {
            $values[$fields[$name]['label']] = (($value === '') && ($fields[$name]['kind'] !== 'bool')) ? '' : ws_change_show('setting', $name, $value);
        }

        $told[] = array(
            'screen'  => lang('Site Settings') . ' > ' . ($panes[$pane] ?? $pane) . ' > ' . $labels[$card],
            'address' => ws_talk_screens_base() . 'settings_' . $pane . '.php' . '#' . $card,
            'now'     => $values,
        );
    }

    return $told ? array(
        'settings'      => $told,
        'settings_note' => 'now is each setting as it stands, before any change. One that already holds what was asked needs no change: say so. The person changes it by hand on this screen: name it as written here, as a link to its address, and no other screen (these are not the Workspace\'s settings).',
    ) : array();
}
