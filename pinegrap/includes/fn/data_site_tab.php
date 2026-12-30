<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site access tab of a Data table's Share window (workspace_wtables.php):
 * the access grid, a row a permission with its reach scale, the sentence of
 * the chosen level, the people picker and the captcha switch; the column
 * lists and the folded Fixed values, Checks and Limits. Its script is
 * assets/js/pg_data_site_tab.js; what it saves is data_site.php's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: data_site_tab.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * The short names of the four levels, written once in the access grid's
 * head over the stops of every scale.
 *
 * @return array level => name
 */
function pg_data_site_stop_names()
{
    return array(
        PG_DATA_SITE_NOBODY   => lang('Nobody'),
        PG_DATA_SITE_NAMED    => lang('Named'),
        PG_DATA_SITE_MEMBERS  => lang('Members'),
        PG_DATA_SITE_EVERYONE => lang('Everyone'),
    );
}

/**
 * The icon of each level, worn by the scale's knob at the chosen stop.
 * Pure.
 *
 * @return array level => Bootstrap icon class
 */
function pg_data_site_level_icons()
{
    return array(
        PG_DATA_SITE_NOBODY   => 'bi-lock-fill',
        PG_DATA_SITE_NAMED    => 'bi-person-check-fill',
        PG_DATA_SITE_MEMBERS  => 'bi-people-fill',
        PG_DATA_SITE_EVERYONE => 'bi-globe2',
    );
}

/**
 * The icon of each permission's row in the access grid. Pure.
 *
 * @return array action => Bootstrap icon class
 */
function pg_data_site_action_icons()
{
    return array(
        'view'   => 'bi-eye',
        'add'    => 'bi-plus-square',
        'update' => 'bi-pencil',
        'delete' => 'bi-trash',
    );
}

/**
 * The ready set-ups of the Site access tab: the four levels each sets at
 * once, in the order the cards stand. "custom" has none: it is what levels
 * that fit no other card read as. Pure.
 *
 * @return array key => array(action => level) or null
 */
function pg_data_site_preset_levels()
{
    return array(
        'closed'  => array('view' => PG_DATA_SITE_NOBODY, 'add' => PG_DATA_SITE_NOBODY, 'update' => PG_DATA_SITE_NOBODY, 'delete' => PG_DATA_SITE_NOBODY),
        'list'    => array('view' => PG_DATA_SITE_EVERYONE, 'add' => PG_DATA_SITE_NOBODY, 'update' => PG_DATA_SITE_NOBODY, 'delete' => PG_DATA_SITE_NOBODY),
        'signups' => array('view' => PG_DATA_SITE_NOBODY, 'add' => PG_DATA_SITE_EVERYONE, 'update' => PG_DATA_SITE_NOBODY, 'delete' => PG_DATA_SITE_NOBODY),
        'members' => array('view' => PG_DATA_SITE_MEMBERS, 'add' => PG_DATA_SITE_MEMBERS, 'update' => PG_DATA_SITE_MEMBERS, 'delete' => PG_DATA_SITE_MEMBERS),
        'board'   => array('view' => PG_DATA_SITE_EVERYONE, 'add' => PG_DATA_SITE_MEMBERS, 'update' => PG_DATA_SITE_MEMBERS, 'delete' => PG_DATA_SITE_MEMBERS),
        'custom'  => null,
    );
}

/**
 * Which ready set-up four levels are: the card whose levels they equal,
 * else "custom". Nothing of it is stored; the tab reads it from the
 * levels. Pure; twin of presetOf() in pg_data_site_tab.js.
 *
 * @param array $levels action => level
 * @param array $presets pg_data_site_preset_levels()
 * @return string
 */
function pg_data_site_preset_of($levels, $presets)
{
    foreach ($presets as $key => $set) {
        if (!is_array($set)) {
            continue;
        }

        $same = true;

        foreach ($set as $action => $level) {
            if ((int) ($levels[$action] ?? 0) !== (int) $level) {
                $same = false;
            }
        }

        if ($same) {
            return (string) $key;
        }
    }

    return 'custom';
}

/**
 * The words the summary card is built of, the same for the page and the
 * tab's script: subjects, a sentence for each run of permissions one
 * audience holds ("{var:1}" the subject), the closed permissions' names,
 * the list's joins, the missing lines and the pill.
 *
 * @return array key => text
 */
function pg_data_site_summary_words()
{
    return array(
        'everyone'     => lang('Everyone'),
        'members'      => lang('Members'),
        'person'       => lang('1 person'),
        'people'       => lang('{var:1} people'),
        'v'            => lang('{var:1} can see.'),
        'a'            => lang('{var:1} can add rows.'),
        'u'            => lang('{var:1} can update every row.'),
        'u_own'        => lang('{var:1} can update their own rows.'),
        'd'            => lang('{var:1} can delete every row.'),
        'd_own'        => lang('{var:1} can delete their own rows.'),
        'va'           => lang('{var:1} can see and add rows.'),
        'au'           => lang('{var:1} can add rows and update every row.'),
        'au_own'       => lang('{var:1} can add rows and update their own rows.'),
        'ud'           => lang('{var:1} can update and delete every row.'),
        'ud_own'       => lang('{var:1} can update and delete their own rows.'),
        'vau'          => lang('{var:1} can see, add rows and update every row.'),
        'vau_own'      => lang('{var:1} can see, add rows and update their own rows.'),
        'aud'          => lang('{var:1} can add rows, update and delete every row.'),
        'aud_own'      => lang('{var:1} can add rows, update and delete their own rows.'),
        'vaud'         => lang('{var:1} can see, add rows, update and delete every row.'),
        'vaud_own'     => lang('{var:1} can see, add rows, update and delete their own rows.'),
        'closed_view'   => lang('seeing'),
        'closed_add'    => lang('adding'),
        'closed_update' => lang('updating'),
        'closed_delete' => lang('deleting'),
        'closed_one'   => lang('{var:1} is closed.'),
        'closed_many'  => lang('{var:1} are closed.'),
        'comma'        => lang('{var:1}, {var:2}'),
        'and'          => lang('{var:1} and {var:2}'),
        'all_closed'   => lang('No page can use this table.'),
        'label_view'   => lang('View'),
        'label_add'    => lang('Add'),
        'label_update' => lang('Update'),
        'label_delete' => lang('Delete'),
        'no_people'    => lang('{var:1}: no one is named'),
        'no_sees'      => lang('View is open, no column to show is chosen'),
        'no_fills_add'    => lang('Add is open, no column to fill in is chosen'),
        'no_fills_update' => lang('Update is open, no column to fill in is chosen'),
        'no_fills_both'   => lang('Add and Update are open, no column to fill in is chosen'),
        'fixed_stale'  => lang('{var:1}: its fixed value no longer fits the column, the site does not set it; Save clears it'),
        'pill_closed'  => lang('Closed'),
        'pill_open'    => lang('Open'),
        'pill_missing' => lang('{var:1} missing'),
    );
}

/**
 * A word list's template with its values put in ({var:1}, {var:2}). Pure.
 *
 * @param string $template
 * @param array  $values
 * @return string
 */
function pg_data_site_words_fill($template, $values)
{
    foreach (array_values($values) as $index => $value) {
        $template = str_replace('{var:' . ($index + 1) . '}', (string) $value, $template);
    }

    return $template;
}

/**
 * The summary of the Site access tab from what is chosen, before any save:
 * one sentence of who may do what, the state (closed, open, or something
 * missing), the pill, and the missing lines. A run of permissions one
 * audience holds is one sentence; "Named people" with nobody named counts
 * as closed and as missing; the closed permissions are named last, in one
 * sentence. Pure; twin of summary() in pg_data_site_tab.js.
 *
 * @param array $levels action => level
 * @param array $named  action => user ids named on it
 * @param int   $sees   columns ticked for the site to see
 * @param int   $fills  columns ticked for the site to fill in
 * @param array $words  pg_data_site_summary_words()
 * @param array $stale  names of the columns whose stored fixed value they
 *                      can no longer hold (pg_data_site_fixed_kept())
 * @return array state (closed, open, missing), icon, tone, pill, sentence,
 *               missing: list of array(key, text); key people:<action>,
 *               sees, fills or fixed
 */
function pg_data_site_summary($levels, $named, $sees, $fills, $words, $stale = array())
{
    $actions = array('view' => 'v', 'add' => 'a', 'update' => 'u', 'delete' => 'd');
    $audience = array();
    $any = false;

    foreach (array_keys($actions) as $action) {
        $level = (int) ($levels[$action] ?? 0);
        $ids = array_values(array_unique(array_map('intval', (array) ($named[$action] ?? array()))));
        sort($ids);
        $any = $any || ($level !== PG_DATA_SITE_NOBODY);

        if ($level === PG_DATA_SITE_EVERYONE) {
            $audience[$action] = 'everyone';
        } elseif ($level === PG_DATA_SITE_MEMBERS) {
            $audience[$action] = 'members';
        } elseif (($level === PG_DATA_SITE_NAMED) && $ids) {
            $audience[$action] = 'named:' . implode(',', $ids);
        } else {
            $audience[$action] = '';
        }
    }

    $join = function ($items) use ($words) {
        $text = (string) array_shift($items);
        $last = array_pop($items);

        foreach ($items as $item) {
            $text = pg_data_site_words_fill($words['comma'], array($text, $item));
        }

        return ($last === null) ? $text : pg_data_site_words_fill($words['and'], array($text, $last));
    };

    $sentences = array();
    $closed = array();
    $run = array();
    $runs = array();

    foreach ($actions as $action => $letter) {
        if ($audience[$action] === '') {
            $closed[] = $words['closed_' . $action];
            $run = array();
            continue;
        }

        if ($run && ($audience[$run[0]] === $audience[$action])) {
            $runs[count($runs) - 1][] = $action;
        } else {
            $runs[] = array($action);
        }

        $run = array($action);
    }

    foreach ($runs as $actions_run) {
        $who = $audience[$actions_run[0]];
        $code = '';

        foreach ($actions_run as $action) {
            $code .= $actions[$action];
        }

        if (($who === 'members') && preg_match('/[ud]/', $code)) {
            $code .= '_own';
        }

        if (strpos($who, 'named:') === 0) {
            $count = count(explode(',', substr($who, 6)));
            $subject = ($count === 1) ? $words['person'] : pg_data_site_words_fill($words['people'], array($count));
        } else {
            $subject = $words[$who];
        }

        $sentences[] = pg_data_site_words_fill($words[$code], array($subject));
    }

    if (!$sentences) {
        $sentences[] = $words['all_closed'];
    } elseif ($closed) {
        $list = $join($closed);
        $first = function_exists('mb_substr') ? mb_strtoupper(mb_substr($list, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($list, 1, null, 'UTF-8') : ucfirst($list);
        $sentences[] = pg_data_site_words_fill($words[(count($closed) === 1) ? 'closed_one' : 'closed_many'], array($first));
    }

    $missing = array();

    foreach (array_keys($actions) as $action) {
        if (((int) ($levels[$action] ?? 0) === PG_DATA_SITE_NAMED) && ($audience[$action] === '')) {
            $missing[] = array('key' => 'people:' . $action, 'text' => pg_data_site_words_fill($words['no_people'], array($words['label_' . $action])));
        }
    }

    if (((int) ($levels['view'] ?? 0) !== PG_DATA_SITE_NOBODY) && ((int) $sees === 0)) {
        $missing[] = array('key' => 'sees', 'text' => $words['no_sees']);
    }

    $add = ((int) ($levels['add'] ?? 0) !== PG_DATA_SITE_NOBODY);
    $update = ((int) ($levels['update'] ?? 0) !== PG_DATA_SITE_NOBODY);

    if (($add || $update) && ((int) $fills === 0)) {
        $missing[] = array('key' => 'fills', 'text' => $words[$add ? ($update ? 'no_fills_both' : 'no_fills_add') : 'no_fills_update']);
    }

    foreach ((array) $stale as $name) {
        $missing[] = array('key' => 'fixed', 'text' => pg_data_site_words_fill($words['fixed_stale'], array((string) $name)));
    }

    $state = $missing ? 'missing' : ($any ? 'open' : 'closed');

    return array(
        'state'    => $state,
        'icon'     => ($state === 'closed') ? 'bi-lock' : 'bi-globe2',
        'tone'     => array('closed' => 'pg-tone-gray', 'open' => 'pg-tone-teal', 'missing' => 'pg-tone-amber')[$state],
        'pill'     => ($state === 'missing') ? pg_data_site_words_fill($words['pill_missing'], array(count($missing))) : $words['pill_' . $state],
        'sentence' => implode(' ', $sentences),
        'missing'  => $missing,
    );
}

/**
 * The reach scale: a radio group drawn as a rail, one stop a value, the
 * chosen stop a knob wearing its icon and the rail filled up to it. Stop 0
 * is the closed end: no fill, a grey knob. Each stop's full name is its
 * tooltip and the radio's name for a screen reader. Fewer than four stops
 * take as many quarters of the width, from the left.
 *
 * A null stop is an empty column: it keeps the stops after it under their
 * heads. A stop that cannot be chosen is array('lock' => true, 'label' => why):
 * a faint lock in its column, no radio, so no click and no key reaches it.
 * A null $value is the mixed state: no stop chosen, the rail striped
 * (pg_reach_style()); $describedby then names what is mixed.
 *
 * @param string          $name        the radios' field name
 * @param array           $stops       list of array('value' => int|string, 'label' => full name, 'icon' => bi-…, 'data' => array(attribute => value)), a lock, or null
 * @param int|string|null $value       the chosen value
 * @param string          $labelledby  id of the element that names the group
 * @param string          $describedby id of the element that describes it, or ''
 * @return string HTML
 */
function pg_reach_scale($name, $stops, $value, $labelledby, $describedby = '')
{
    $stops = array_values($stops);
    $at = ($value === null) ? -1 : 0;

    foreach ($stops as $index => $stop) {
        if (($stop !== null) && empty($stop['lock']) && ($value !== null) && ((string) $stop['value'] === (string) $value)) {
            $at = $index;
        }
    }

    $html = '';

    foreach ($stops as $index => $stop) {
        $passed = ($index < $at) ? ' is-passed' : '';

        if ($stop === null) {
            $html .= '<span class="pg-reach-gap' . $passed . '" aria-hidden="true"></span>';
            continue;
        }

        if (!empty($stop['lock'])) {
            $html .= '<span class="pg-reach-gap is-lock' . $passed . '" title="' . h($stop['label']) . '" aria-hidden="true"><i class="bi bi-lock"></i></span>';
            continue;
        }

        $data = '';

        foreach ((array) ($stop['data'] ?? array()) as $attribute => $text) {
            $data .= ' ' . $attribute . '="' . h((string) $text) . '"';
        }

        $html .= '<label class="pg-reach-stop' . $passed . '" title="' . h($stop['label']) . '">'
            . '<input type="radio" name="' . h($name) . '" value="' . h((string) $stop['value']) . '"' . (($index === $at) ? ' checked' : '') . $data . '>'
            . '<span class="pg-reach-dot" aria-hidden="true"></span>'
            . '<span class="pg-reach-knob" aria-hidden="true"><i class="bi ' . h($stop['icon']) . '"></i></span>'
            . '<span class="visually-hidden">' . h($stop['label']) . '</span></label>';
    }

    return '<span class="pg-reach' . (($at === 0) ? ' is-closed' : '') . (($at === -1) ? ' is-mixed' : '') . '" role="radiogroup" aria-labelledby="' . h($labelledby) . '"'
        . (($describedby !== '') ? ' aria-describedby="' . h($describedby) . '"' : '')
        . ' style="--pg-reach-at: ' . max(0, $at) . '; --pg-reach-stops: ' . count($stops) . ';" data-pg-reach>' . $html . '</span>';
}

/**
 * The rules of the mixed state and of a locked stop, for a page that draws
 * one: the rail striped, and a ring on the dot that holds the focus, since no
 * knob shows; the lock faint in the middle of its column.
 *
 * @return string HTML
 */
function pg_reach_style()
{
    return '
<style>
@layer custom {
    .pg-reach.is-mixed::before { inset: 3px; width: auto;
        background: repeating-linear-gradient(135deg, color-mix(in srgb, var(--pg-accent) 26%, transparent) 0 5px, transparent 5px 10px);
        box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--pg-accent) 34%, transparent); }
    .pg-reach-stop > input:focus-visible:not(:checked) ~ .pg-reach-dot { outline: 2px solid var(--pg-accent); outline-offset: 4px; }
    .pg-reach-gap.is-lock { position: relative; display: grid; place-items: center; color: var(--pg-fg-3); font-size: 12px; line-height: 1; cursor: not-allowed; }
    .pg-reach-stop:has(> input:disabled) { cursor: not-allowed; }
}
</style>';
}

/**
 * The reach scale's script tag (assets/js/pg_reach.js): the keys and the
 * look after a change. Printed once a page, wherever a scale is drawn.
 *
 * @return string HTML, '' after the first call
 */
function pg_reach_script_tag()
{
    static $printed = false;

    if ($printed) {
        return '';
    }

    $printed = true;

    return '<script src="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_reach.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_reach.js')) . '"></script>';
}

/**
 * One permission's reach scale on the Site access tab: its levels as
 * stops, posted as site_level[action] with the levels' values, each radio
 * carrying the sentence its level says under the row.
 *
 * @param string $action     view, add, update or delete
 * @param int    $level      the stored level
 * @param string $labelledby id of the row's name
 * @return string HTML
 */
function pg_data_site_reach($action, $level, $labelledby)
{
    $labels = pg_data_site_level_labels();
    $icons = pg_data_site_level_icons();
    $stops = array();

    foreach (pg_data_site_action_levels($action) as $value) {
        $stops[] = array(
            'value' => $value,
            'label' => $labels[$value],
            'icon'  => $icons[$value],
            'data'  => array('data-ws-site-level' => '', 'data-ws-site-price' => pg_data_site_price($action, $value)),
        );
    }

    return pg_reach_scale('site_level[' . $action . ']', $stops, $level, $labelledby);
}

/**
 * Is a permission at "Named people" with nobody named? It then opens to
 * nobody, and its row warns in place of the sentence. Pure.
 *
 * @param int $level
 * @param int $named how many people are named on it
 * @return bool
 */
function pg_data_site_people_missing($level, $named)
{
    return ((int) $level === PG_DATA_SITE_NAMED) && ((int) $named === 0);
}

/**
 * The line under a permission's row: the chosen level's sentence, or the
 * warning while "Named people" names nobody; a closed row has none.
 *
 * @param string $action
 * @param int    $level
 * @param int    $named how many people are named on it
 * @return string HTML
 */
function pg_data_site_access_line($action, $level, $named)
{
    $missing = pg_data_site_people_missing($level, $named);

    return '<p class="pg-access-line' . ($missing ? ' is-missing' : '') . '" data-ws-site-price-line' . (((int) $level === PG_DATA_SITE_NOBODY) ? ' hidden' : '') . '>'
        . ($missing
            ? '<i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>' . h(lang('No one is named: this permission opens to nobody.'))
            : h(pg_data_site_price($action, $level)))
        . '</p>';
}

/**
 * The access grid: the stops' names once in the head, then a row a
 * permission with its icon, its name and its reach scale; under an open
 * row its sentence, under "Named people" the people picker, under Add at
 * Everyone the captcha switch.
 *
 * @param array  $table      ws_wtable() row with site_*
 * @param array  $named      pg_data_site_people_named()
 * @param string $search_url user_search_action.php, '' when the person may
 *                           not search the site's users
 * @param array  $rules      pg_data_site_rules_read()
 * @param string $provider   pg_data_site_captcha_provider()
 * @return string HTML
 */
function pg_data_site_access_grid($table, $named, $search_url, $rules, $provider)
{
    $icons = pg_data_site_action_icons();
    $head = '';

    foreach (pg_data_site_stop_names() as $name) {
        $head .= '<span>' . h($name) . '</span>';
    }

    $rows = '';

    foreach (pg_data_site_action_labels() as $action => $label) {
        $level = pg_data_site_level($table, $action);
        $field_id = 'ws_wt_site_' . $action;
        $chosen = '';

        foreach ((array) ($named[$action] ?? array()) as $user_id => $text) {
            $chosen .= '<option value="' . (int) $user_id . '" selected>' . h($text) . '</option>';
        }

        $picker = '<select class="pg-input pg-input-sm" name="site_people[' . $action . '][]" id="' . $field_id . '_people" multiple data-pg-combobox'
            . ' data-placeholder="' . h(lang('Choose people…')) . '" aria-label="' . h(lang(array('string' => 'People who may: {var:1}', 'vars' => $label))) . '"'
            . (($search_url !== '') ? ' data-pg-source="' . h($search_url) . '" data-pg-min-length="2"' : '') . '>' . $chosen . '</select>'
            . (($search_url === '') ? '<div class="pg-field-help">' . h(lang('Only someone who may see the site\'s users can name more people.')) . '</div>' : '');

        $rows .= '
                <div class="pg-access-row" data-ws-site-action="' . $action . '">
                    <span class="pg-access-what"><span class="pg-icon-tile pg-tone-gray"><i class="bi ' . $icons[$action] . '" aria-hidden="true"></i></span><span class="pg-access-name" id="' . $field_id . '_name">' . h($label) . '</span></span>
                    ' . pg_data_site_reach($action, $level, $field_id . '_name') . '
                    ' . pg_data_site_access_line($action, $level, count((array) ($named[$action] ?? array()))) . '
                    <div class="pg-access-more" data-ws-site-people' . (($level === PG_DATA_SITE_NAMED) ? '' : ' hidden') . '>' . $picker . '</div>'
                    . (($action === 'add') ? pg_data_site_captcha_field(!empty($rules['captcha']), $level, $provider) : '') . '
                </div>';
    }

    return '<div class="pg-group-label">' . h(lang('Who may do what')) . '</div>
                        <div class="pg-card-inner pg-access mb-5" data-ws-site-grid data-ws-site-missing="' . h(lang('No one is named: this permission opens to nobody.')) . '">
                <div class="pg-access-head" aria-hidden="true"><span></span><span class="pg-access-stops">' . $head . '</span></div>' . $rows . '
                        </div>';
}

/**
 * The captcha switch under the Add row of the Site access tab, shown while
 * Add is open to Everyone (the screen's script turns it with the level). Its
 * line names the site's provider; with none it is off and cannot be turned
 * on, and the line says where one is set up. Pure but for lang().
 *
 * @param bool   $on       the stored rules' captcha
 * @param int    $level    the Add level
 * @param string $provider pg_data_site_captcha_provider()
 * @return string HTML
 */
function pg_data_site_captcha_field($on, $level, $provider)
{
    $definition = (($provider !== '') && function_exists('pg_captcha_provider_definition')) ? pg_captcha_provider_definition($provider) : null;
    $line = ($definition !== null)
        ? lang(array('string' => 'Asked with {var:1}, the captcha of the site\'s forms.', 'vars' => (string) $definition['label']))
        : lang('No captcha provider is set up: set one up in Site Settings to ask for it.');

    return '<div class="pg-access-more" data-ws-site-captcha' . (($level === PG_DATA_SITE_EVERYONE) ? '' : ' hidden') . '><div class="d-flex align-items-start gap-3">'
        . '<input type="checkbox" class="pg-switch" role="switch" name="site_captcha" value="1" id="ws_wt_site_captcha" aria-describedby="ws_wt_site_captcha_help"'
        . (($on && ($definition !== null)) ? ' checked' : '') . (($definition === null) ? ' disabled' : '') . '>'
        . '<div class="min-w-0"><label class="pg-text-2" for="ws_wt_site_captcha">' . h(lang('Ask visitors who are not signed in for the captcha')) . '</label>'
        . '<p class="pg-field-help mb-0" id="ws_wt_site_captcha_help">' . h($line) . '</p></div></div></div>';
}

/**
 * The ready set-ups' cards: their icons, names and lines, in the order of
 * pg_data_site_preset_levels().
 *
 * @return array key => array(icon, name, line)
 */
function pg_data_site_presets()
{
    return array(
        'closed'  => array('bi-lock', lang('Closed'), lang('The site cannot use it')),
        'list'    => array('bi-card-list', lang('List'), lang('Everyone sees')),
        'signups' => array('bi-inbox', lang('Sign-ups'), lang('Everyone adds, nobody sees')),
        'members' => array('bi-person-badge', lang('Members\' area'), lang('Members see and add')),
        'board'   => array('bi-megaphone', lang('Notice board'), lang('Everyone sees, members add')),
        'custom'  => array('bi-sliders', lang('Custom'), lang('Set by hand')),
    );
}

/**
 * The words of the tab's column list, its Advanced rows' sub-lines and its
 * foot, the same for the page and the tab's script.
 *
 * @return array key => text
 */
function pg_data_site_more_words()
{
    $separators = function_exists('pg_number_separators') ? pg_number_separators() : array('thousands' => ',');

    return array(
        'note_closed'        => lang('Columns are chosen once a permission opens; a ready set-up fills an empty list itself.'),
        'note_view_closed'   => lang('"View" is closed: no column is shown, ticked or not.'),
        'note_write_closed'  => lang('"Add" and "Update" are closed: no column is filled in, ticked or not.'),
        'sees_missing'       => lang('"View" is open but no column is shown.'),
        'fills_missing_add'    => lang('"Add" is open but no column is filled in.'),
        'fills_missing_update' => lang('"Update" is open but no column is filled in.'),
        'fills_missing_both'   => lang('"Add" and "Update" are open but no column is filled in.'),
        'cure_sees'          => lang('Tick every column the site may read'),
        'cure_fills'         => lang('Tick every column the site may write'),
        'column'             => lang('{var:1} column: {var:2}'),
        'columns'            => lang('{var:1} columns: {var:2}'),
        'list'               => lang('{var:1}, {var:2}'),
        'nothing_set'        => lang('Nothing set'),
        'no_limits'          => lang('No limits set'),
        'per_member'         => lang('{var:1} rows a member'),
        'per_day'            => lang('{var:1} rows a day'),
        'rows'               => lang('at most {var:1} in the table'),
        'thousands'          => (string) $separators['thousands'],
        'fixed_value'        => lang('Fixed value: {var:1}'),
        'fixed_now'          => lang('Fixed value: the moment it is added'),
        'fixed_elapsed'      => lang('Fixed value: seconds since the page opened'),
        'unsaved'            => lang('Unsaved changes'),
        'close_title'        => lang('Close without saving?'),
        'close_text'         => lang('What you changed in this window is lost.'),
        'close_discard'      => lang('Discard the changes'),
        'cancel'             => lang('Cancel'),
    );
}

/**
 * How the column list stands with the levels chosen: a box column is dim
 * while its permission is closed (View for "Sees", Add and Update for
 * "Fills in"), its head amber while its permission is open and nothing is
 * ticked; and the notes under the list, in order. Pure; twin of
 * colsState() in pg_data_site_tab.js.
 *
 * @param array $levels action => level
 * @param int   $sees   columns ticked for the site to see
 * @param int   $fills  columns ticked for the site to fill in
 * @return array sees_dim, fills_dim, sees_missing, fills_missing (bool),
 *               notes: list of pg_data_site_more_words() keys
 */
function pg_data_site_cols_state($levels, $sees, $fills)
{
    $open = array();

    foreach (array('view', 'add', 'update', 'delete') as $action) {
        $open[$action] = ((int) ($levels[$action] ?? 0) !== PG_DATA_SITE_NOBODY);
    }

    $state = array(
        'sees_dim'      => !$open['view'],
        'fills_dim'     => !$open['add'] && !$open['update'],
        'sees_missing'  => $open['view'] && ((int) $sees === 0),
        'fills_missing' => ($open['add'] || $open['update']) && ((int) $fills === 0),
        'notes'         => array(),
    );

    if (!in_array(true, $open, true)) {
        $state['notes'][] = 'note_closed';

        return $state;
    }

    if ($state['sees_missing']) {
        $state['notes'][] = 'sees_missing';
    }

    if ($state['fills_missing']) {
        $state['notes'][] = 'fills_missing_' . ($open['add'] ? ($open['update'] ? 'both' : 'add') : 'update');
    }

    if ($state['sees_dim']) {
        $state['notes'][] = 'note_view_closed';
    }

    if ($state['fills_dim']) {
        $state['notes'][] = 'note_write_closed';
    }

    return $state;
}

/**
 * The sub-lines of the tab's Advanced rows: what is set ("1 column: Price",
 * "5 rows a member, 50 rows a day"), else "Nothing set" / "No limits set".
 * Pure; twin of advancedLines() in pg_data_site_tab.js.
 *
 * @param string[] $fixed  names of the columns with a fixed value
 * @param string[] $checks names of the columns with a check
 * @param array    $limits rows_per_member, adds_per_day, rows (0: none)
 * @param array    $words  pg_data_site_more_words()
 * @return array fixed, checks, limits => text
 */
function pg_data_site_advanced_lines($fixed, $checks, $limits, $words)
{
    $names = function ($list) use ($words) {
        $list = array_values(array_map('strval', (array) $list));

        if (!$list) {
            return $words['nothing_set'];
        }

        $text = $list[0];

        foreach (array_slice($list, 1) as $name) {
            $text = pg_data_site_words_fill($words['list'], array($text, $name));
        }

        return pg_data_site_words_fill($words[(count($list) === 1) ? 'column' : 'columns'], array(count($list), $text));
    };

    $parts = array();

    foreach (array('rows_per_member' => 'per_member', 'adds_per_day' => 'per_day', 'rows' => 'rows') as $key => $word) {
        $count = max(0, (int) ($limits[$key] ?? 0));

        if ($count > 0) {
            $parts[] = pg_data_site_words_fill($words[$word], array(pg_data_site_group_digits($count, $words['thousands'])));
        }
    }

    $limit = $words['no_limits'];

    if ($parts) {
        $limit = $parts[0];

        foreach (array_slice($parts, 1) as $part) {
            $limit = pg_data_site_words_fill($words['list'], array($limit, $part));
        }

        $limit = function_exists('mb_substr') ? mb_strtoupper(mb_substr($limit, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($limit, 1, null, 'UTF-8') : ucfirst($limit);
    }

    return array('fixed' => $names($fixed), 'checks' => $names($checks), 'limits' => $limit);
}

/**
 * A whole number with its thousands grouped ("2.000" in Turkish). Pure.
 *
 * @param int    $number
 * @param string $separator
 * @return string
 */
function pg_data_site_group_digits($number, $separator)
{
    return number_format((int) $number, 0, '', (string) $separator);
}

/**
 * Whether a column's check rule sets anything. Pure.
 *
 * @param mixed $check site_rules checks[id], or the posted site_check[id]
 * @return bool
 */
function pg_data_site_check_set($check)
{
    foreach ((array) $check as $value) {
        if (is_array($value) ? (count(array_filter(array_map('trim', array_map('strval', $value)), 'strlen')) > 0) : (trim((string) $value) !== '')) {
            return true;
        }
    }

    return false;
}

/**
 * A limit typed into Lowest or Highest, read as a cell of the table is
 * (ws_wtable_screen_figure()): 0,05 and 0.05 alike, 1.500 by the panel's
 * decimal mark. What is no figure stays the text it is, for the save's
 * check to refuse. Pure but for the site's separators.
 *
 * @param string $text
 * @return int|float|string
 */
function pg_data_site_figure_read($text)
{
    $text = trim((string) $text);

    if (preg_match('/^-?\d{1,15}$/', $text)) {
        return (int) $text;
    }

    $figure = ws_wtable_screen_figure($text);

    if ($figure === null) {
        return is_numeric($text) ? (float) $text : $text;
    }

    return ((floor($figure) === $figure) && (abs($figure) < 1e15)) ? (int) $figure : $figure;
}

/**
 * A stored figure as its box shows it: the site's decimal mark, no
 * thousands marks, so that pg_data_site_figure_read() gives it back.
 *
 * @param mixed $value a number, or a number kept as text
 * @return string
 */
function pg_data_site_figure_field($value)
{
    if (!is_numeric($value)) {
        return is_scalar($value) ? (string) $value : '';
    }

    return ws_wtable_screen_figure_text(ws_wtable_screen_number_text(is_string($value) ? (float) $value : $value), false);
}

/**
 * A limit as the sentence to the visitor names it: as the column's cell is
 * shown, an amount with its currency.
 *
 * @param array     $column
 * @param int|float $limit
 * @return string
 */
function pg_data_site_limit_text($column, $limit)
{
    if (($column['type'] ?? '') === 'money') {
        return ws_wtable_screen_cell_text($column, $limit);
    }

    return ws_wtable_screen_figure_text(ws_wtable_screen_number_text($limit));
}

/**
 * The fixed values typed on the tab, read by their columns as a cell is and
 * kept as text in the form the row store takes: a number with a point,
 * money in minor units, a date with a space before its time. Any other
 * value, and one that cannot be read, stays as typed.
 *
 * @param array $fixed   column id => value (the rules' fixed)
 * @param array $columns ws_wtable_columns()
 * @return array column id => value
 */
function pg_data_site_fixed_read($fixed, $columns)
{
    foreach ($fixed as $id => $value) {
        $column = (array) ($columns[(string) $id] ?? array());
        $type = (string) ($column['type'] ?? '');

        if (!is_string($value) || ($value === '') || in_array($value, array('now', 'elapsed'), true)) {
            continue;
        }

        if (($type === 'list') && (ws_wtable_list_of($column) === 'number')) {
            $read = pg_data_site_figure_read($value);
        } elseif (in_array($type, array('number', 'money', 'date'), true)) {
            $read = ws_wtable_screen_cell_from_form($column, $value);
        } else {
            continue;
        }

        if (is_scalar($read)) {
            $fixed[$id] = ws_wtable_screen_number_text($read);
        }
    }

    return $fixed;
}

/**
 * A stored fixed value as its box shows it: the reverse of
 * pg_data_site_fixed_read().
 *
 * @param array $column
 * @param mixed $value
 * @return string
 */
function pg_data_site_fixed_field($column, $value)
{
    $type = (string) ($column['type'] ?? '');

    if (($type === 'number') || (($type === 'list') && (ws_wtable_list_of($column) === 'number'))) {
        return pg_data_site_figure_field($value);
    }

    if (($type === 'money') && is_numeric($value)) {
        return ws_wtable_screen_cell_to_form($column, (int) $value);
    }

    if ($type === 'date') {
        return ws_wtable_screen_cell_to_form($column, $value);
    }

    return is_scalar($value) ? (string) $value : '';
}

/**
 * The one column list of the Site access tab: a column a row, its name and
 * kind, a box for what the site sees (site_columns[]) and one for what it
 * fills in (site_write[]). A column with a fixed value wears a pin that
 * opens "Fixed values" in place of its "Fills in" box (the box stays,
 * hidden and clear, for the script to bring back); a formula a dash; a
 * kind closed to the site stays in the list, dim and locked. The heads
 * tick or clear their column; a box column is dim while its permission is
 * closed, its head amber while open with nothing ticked, the cure and the
 * notes under the list.
 *
 * @param array  $columns ws_wtable_columns()
 * @param array  $rules   pg_data_site_rules_read()
 * @param array  $levels  action => level
 * @param array  $kinds   column type => its name
 * @return string HTML
 */
function pg_data_site_columns_list($columns, $rules, $levels, $kinds)
{
    $words = pg_data_site_more_words();
    $read = pg_data_site_open_kinds(false);
    $write = pg_data_site_open_kinds(true);
    $state = pg_data_site_cols_state($levels, count($rules['columns']), count($rules['write']));
    $fixed_words = array('now' => $words['fixed_now'], 'elapsed' => $words['fixed_elapsed']);
    $rows = '';

    foreach ($columns as $id => $column) {
        $id = (int) $id;
        $type = (string) $column['type'];
        $name = (string) $column['name'];
        $label = '<span class="pg-cols-name"><span class="text-truncate">' . h($name) . '</span><span class="pg-text-meta">' . h((string) ($kinds[$type] ?? $type)) . '</span></span>';

        if (!in_array($type, $read, true)) {
            $rows .= '<div class="pg-cols-row is-locked">' . $label . '<span class="pg-cols-locked"><i class="bi bi-lock" aria-hidden="true"></i>' . h(lang('Closed to the site')) . '</span></div>';
            continue;
        }

        $sees = '<span class="pg-cols-cell' . ($state['sees_dim'] ? ' is-dim' : '') . '" data-ws-site-cell="sees"><input type="checkbox" class="pg-checkbox" name="site_columns[]" value="' . $id . '" id="ws_wt_site_columns_' . $id . '"'
            . ' aria-label="' . h(lang(array('string' => '{var:1}: a visitor sees', 'vars' => $name))) . '"' . (in_array($id, $rules['columns'], true) ? ' checked' : '') . '></span>';

        if (in_array($type, $write, true)) {
            $stored = array_key_exists($id, $rules['fixed']) ? $rules['fixed'][$id] : null;
            $tip = ($stored === null) ? '' : ($fixed_words[(string) $stored] ?? pg_data_site_words_fill($words['fixed_value'], array(($type === 'date') ? (string) $stored : pg_data_site_fixed_field($column, $stored))));
            $fills = '<span class="pg-cols-cell' . ($state['fills_dim'] ? ' is-dim' : '') . '" data-ws-site-cell="fills">'
                . '<input type="checkbox" class="pg-checkbox" name="site_write[]" value="' . $id . '" id="ws_wt_site_write_' . $id . '"'
                . ' aria-label="' . h(lang(array('string' => '{var:1}: a visitor fills in', 'vars' => $name))) . '"' . ((($stored === null) && in_array($id, $rules['write'], true)) ? ' checked' : '') . (($stored === null) ? '' : ' hidden') . '>'
                . '<button type="button" class="pg-icon-button pg-icon-button-sm pg-cols-fixed" data-ws-site-fixed-pin="' . $id . '" title="' . h($tip) . '" aria-label="' . h($tip) . '"' . (($stored === null) ? ' hidden' : '') . '><i class="bi bi-pin-angle-fill" aria-hidden="true"></i></button></span>';
        } else {
            $fills = '<span class="pg-cols-cell' . ($state['fills_dim'] ? ' is-dim' : '') . '" data-ws-site-cell="fills"><span class="pg-cols-none" title="' . h(lang('A formula is worked out, not filled in')) . '">–</span></span>';
        }

        $rows .= '<div class="pg-cols-row">' . $label . $sees . $fills . '</div>';
    }

    $head = function ($key, $icon, $text) use ($state) {
        return '<button type="button" class="pg-cols-all' . ($state[$key . '_dim'] ? ' is-dim' : '') . ($state[$key . '_missing'] ? ' is-missing' : '') . '" data-ws-site-all="' . $key . '" title="' . h(lang('Tick all or clear them')) . '">'
            . '<i class="bi ' . $icon . '" aria-hidden="true"></i>' . h($text) . '</button>';
    };

    return '<div class="pg-group-label mb-2" id="ws_wt_site_cols_label">' . h(lang('Table columns')) . '</div>
                        <div class="pg-card-inner pg-cols" data-ws-site-columns aria-labelledby="ws_wt_site_cols_label" role="group">
                            <div class="pg-cols-head"><span>' . h(lang('Column')) . '</span>' . $head('sees', 'bi-eye', lang('Sees')) . $head('fills', 'bi-pencil', lang('Fills in')) . '</div>'
        . (($rows !== '') ? $rows : '<div class="pg-cols-row"><span class="pg-text-meta">' . h(lang('No column of a kind that opens to the site.')) . '</span></div>') . '
                        </div>
                        <div class="mb-5" data-ws-site-cols-notes>' . pg_data_site_cols_notes($state['notes'], $words) . '</div>';
}

/**
 * The notes under the column list: a missing case amber with its cure in
 * one press, the others plain. The script draws the same.
 *
 * @param string[] $notes pg_data_site_cols_state() notes
 * @param array    $words pg_data_site_more_words()
 * @return string HTML
 */
function pg_data_site_cols_notes($notes, $words)
{
    $html = '';

    foreach ($notes as $key) {
        if (strpos($key, 'note_') === 0) {
            $html .= '<p class="pg-text-meta mt-2 mb-0">' . h($words[$key]) . '</p>';
            continue;
        }

        $cure = (strpos($key, 'sees') === 0) ? 'sees' : 'fills';
        $html .= '<p class="pg-text-meta mt-2 mb-0 pg-site-missing"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>' . h($words[$key])
            . ' <a href="#" data-ws-site-cure="' . $cure . '">' . h($words['cure_' . $cure]) . '</a></p>';
    }

    return $html;
}

/**
 * "To use on the site", shown while the table is open: the Data system
 * widget shows it; a page that adds, updates or deletes is a developer's.
 *
 * @param bool $open
 * @return string HTML
 */
function pg_data_site_use_card($open)
{
    $widget = '%%PG_WIDGET%%';
    $show = str_replace(h($widget), '<strong>' . h(lang('Data')) . '</strong>', h(lang(array('string' => 'To show it, add the {var:1} system widget to a page.', 'vars' => $widget))));
    $write = str_replace(h($widget), '<code>pg_data.js</code>', h(lang(array('string' => 'A page that adds, updates and deletes rows is written by a developer ({var:1}).', 'vars' => $widget))));

    return '<div data-ws-site-use' . ($open ? '' : ' hidden') . '>
                        <div class="pg-group-label mb-2">' . h(lang('To use on the site')) . '</div>
                        <div class="pg-card-inner pg-site-use">
                            <div class="pg-card-inner-row"><span class="pg-icon-tile pg-tone-gray" aria-hidden="true"><i class="bi bi-bar-chart"></i></span><span class="pg-text-2">' . $show . '</span></div>
                            <div class="pg-card-inner-row"><span class="pg-icon-tile pg-tone-gray" aria-hidden="true"><i class="bi bi-code-slash"></i></span><span class="pg-text-2">' . $write . '</span></div>
                        </div>
                    </div>';
}

/**
 * The foot of the Share window while Site access is shown: "Unsaved
 * changes" with its amber dot at the left once something changed, and
 * Save, which the tab's script shuts till then.
 *
 * @return string HTML
 */
function pg_data_site_foot_html()
{
    return '<div class="drawer-footer" data-ws-share-foot data-ws-site-foot hidden>'
        . '<span class="pg-site-unsaved flex-grow-1" role="status" data-ws-site-unsaved></span>'
        . '<button type="submit" form="ws_wt_site_form" class="pg-button pg-button-fill" data-ws-site-save>' . h(lang('Save')) . '</button></div>';
}

/**
 * The top of the Site access tab: the summary card (a tile, the sentence of
 * who may do what, its scope, the pill, then a line for each thing
 * missing, a link to its place) and the six ready set-ups as choice cards.
 * The script turns both with every choice; nothing of them is posted (they
 * stand outside the form).
 *
 * @param array $levels  action => level
 * @param array $named   pg_data_site_people_named()
 * @param int   $sees    columns ticked for the site to see
 * @param int   $fills   columns ticked for the site to fill in
 * @param array $targets missing key => the id its line leads to
 * @param array $stale   names of the columns whose stored fixed value is
 *                       dropped (pg_data_site_fixed_kept())
 * @return string HTML
 */
function pg_data_site_summary_card($levels, $named, $sees, $fills, $targets, $stale = array())
{
    $words = pg_data_site_summary_words();
    $presets = pg_data_site_preset_levels();
    $ids = array();

    foreach ($named as $action => $people) {
        $ids[$action] = array_map('intval', array_keys((array) $people));
    }

    $stale = array_values(array_map('strval', (array) $stale));
    $sum = pg_data_site_summary($levels, $ids, $sees, $fills, $words, $stale);
    $issues = '';

    foreach ($sum['missing'] as $missing) {
        $issues .= '<li><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><a href="#' . h($targets[$missing['key']] ?? 'ws-wt-site-access') . '" data-ws-site-goto="' . h($missing['key']) . '">' . h($missing['text']) . '</a></li>';
    }

    $chosen = pg_data_site_preset_of($levels, $presets);
    $cards = '';

    foreach (pg_data_site_presets() as $key => $card) {
        $id = 'ws_wt_site_preset_' . $key;
        $cards .= '<div class="form-field form-field-card">'
            . '<input class="radio" type="radio" name="ws_site_preset" value="' . h($key) . '" id="' . $id . '" aria-describedby="' . $id . '_help"' . (($key === $chosen) ? ' checked' : '') . '>'
            . '<label class="pg-start-head" for="' . $id . '"><i class="bi ' . h($card[0]) . '" aria-hidden="true"></i><strong>' . h($card[1]) . '</strong><span class="pg-start-mark" aria-hidden="true"><i class="bi bi-check"></i></span></label>'
            . '<div class="form-text" id="' . $id . '_help">' . h($card[2]) . '</div></div>';
    }

    return '<div class="pg-card-inner pg-site-sum mb-5" data-ws-site-summary data-ws-site-words="' . h(json_encode($words, JSON_UNESCAPED_UNICODE)) . '" data-ws-site-stale="' . h(json_encode($stale, JSON_UNESCAPED_UNICODE)) . '">
                        <div class="pg-card-inner-row align-items-start">
                            <span class="pg-icon-tile pg-icon-tile-lg ' . $sum['tone'] . '" aria-hidden="true" data-ws-site-sum-tile><i class="bi ' . $sum['icon'] . '"></i></span>
                            <div class="flex-grow-1 min-w-0">
                                <div class="pg-site-sum-text" data-ws-site-sum-text aria-live="polite">' . h($sum['sentence']) . '</div>
                                <div class="pg-text-meta mt-1">' . h(lang('It affects only the pages of the site; the table in the panel and its team sharing stay as they are.')) . '</div>
                            </div>
                            <span class="pg-pill ' . $sum['tone'] . '" data-ws-site-sum-pill>' . h($sum['pill']) . '</span>
                        </div>
                        <div class="pg-card-inner-row pg-site-sum-issues" data-ws-site-sum-issues' . ($issues === '' ? ' hidden' : '') . '><ul class="list-unstyled mb-0 flex-grow-1">' . $issues . '</ul></div>
                    </div>
                    <div class="pg-group-label" id="ws_wt_site_preset_label">' . h(lang('Ready set-up')) . '</div>
                    <div class="pg-start pg-start-choice pg-preset mb-5" role="radiogroup" aria-labelledby="ws_wt_site_preset_label" data-ws-site-presets="' . h(json_encode($presets)) . '">' . $cards . '</div>';
}

/**
 * The stored rules as the tab draws them, which is what its Save stores
 * again: "Sees" ids of columns the table still has and the site may read;
 * "Fills in" ids of columns it may write that have no fixed value; a fixed
 * value only where pg_data_site_fixed_kept() keeps it (a mode its kind
 * offers, a value its column holds), which is what the site sets; a check only on a
 * written text or number column, with the fields its kind shows. A column
 * deleted or given another kind after it was chosen would otherwise count
 * in the summary, the column list's state and the Advanced sub-lines while
 * no box or field shows it, and the next Save would drop it unsaid. Pure.
 *
 * @param array $rules   pg_data_site_rules_read()
 * @param array $columns ws_wtable_columns()
 * @return array the same keys
 */
function pg_data_site_rules_drawn($rules, $columns)
{
    $kinds = pg_data_site_column_kinds($columns);
    $read = pg_data_site_open_kinds(false);
    $write = pg_data_site_open_kinds(true);
    $check_keys = array('number' => array('min', 'max'), 'text' => array('max_length', 'pattern', 'one_of'));
    $kind_of = function ($id) use ($kinds) {
        return isset($kinds[(int) $id]) ? $kinds[(int) $id] : '';
    };

    $fixed = pg_data_site_fixed_kept((array) ($rules['fixed'] ?? array()), $columns)['kept'];

    $columns_seen = array();
    $written = array();

    foreach ((array) ($rules['columns'] ?? array()) as $id) {
        if (in_array($kind_of($id), $read, true)) {
            $columns_seen[] = (int) $id;
        }
    }

    foreach ((array) ($rules['write'] ?? array()) as $id) {
        if (in_array($kind_of($id), $write, true) && !array_key_exists((int) $id, $fixed)) {
            $written[] = (int) $id;
        }
    }

    $checks = array();

    foreach ((array) ($rules['checks'] ?? array()) as $id => $check) {
        $keys = $check_keys[$kind_of($id)] ?? array();

        if (!$keys || !is_array($check) || !in_array((int) $id, $written, true)) {
            continue;
        }

        $kept = array_intersect_key($check, array_flip($keys));

        if ($kept) {
            $checks[(int) $id] = $kept;
        }
    }

    return array('columns' => $columns_seen, 'write' => $written, 'fixed' => $fixed, 'checks' => $checks) + (array) $rules;
}

/**
 * The Site access tab of a table's Share window, for whoever manages it:
 * the summary card and ready set-ups (pg_data_site_summary_card()), the
 * access grid (pg_data_site_access_grid()), the
 * columns the site sees and writes, then Fixed values, Checks and Limits
 * folded. The form is posted by the Save of the window's foot
 * (its form attribute names this form).
 *
 * @param array  $table      ws_wtable() row with site_* and revision
 * @param array  $columns    ws_wtable_columns()
 * @param array  $named      pg_data_site_people_named()
 * @param string $action_url the screen's address the form posts to
 * @param string $search_url user_search_action.php, '' when the person
 *                           may not search the site's users
 * @return string HTML
 */
function pg_data_site_access_pane($table, $columns, $named, $action_url, $search_url)
{
    // Only what the tab can show, and so what its Save keeps. A fixed value
    // its column can no longer hold is named as missing: Save clears it.
    $stored = pg_data_site_rules_read($table['site_rules'] ?? null);
    $rules = pg_data_site_rules_drawn($stored, $columns);
    $stale = array();

    foreach (pg_data_site_fixed_kept((array) ($stored['fixed'] ?? array()), $columns)['stale'] as $stale_id) {
        $stale[] = (string) ($columns[(string) $stale_id]['name'] ?? '');
    }

    $provider = pg_data_site_captcha_provider();
    $open_read = pg_data_site_open_kinds(false);
    $open_write = pg_data_site_open_kinds(true);
    $types = function_exists('ws_wtable_column_types') ? ws_wtable_column_types() : array();
    // Fixed values: a column the site does not write may be set by the
    // server, to a value, the moment of the add or the seconds since the
    // page opened.
    $fixed = '';
    $checks = '';

    foreach ($columns as $id => $column) {
        $type = (string) $column['type'];

        if (!in_array($type, $open_write, true)) {
            continue;
        }

        $id = (int) $id;
        $stored = array_key_exists($id, $rules['fixed']) ? $rules['fixed'][$id] : null;
        $mode = ($stored === null) ? '' : (in_array($stored, array('now', 'elapsed'), true) ? $stored : 'value');
        $modes = array('' => lang('Not fixed'), 'value' => lang('This value'));

        if ($type === 'date') {
            $modes['now'] = lang('The moment it is added');
        } elseif ($type === 'number') {
            $modes['elapsed'] = lang('Seconds since the page opened');
        }

        $mode_options = '';

        foreach ($modes as $value => $label) {
            $mode_options .= '<option value="' . h($value) . '"' . (($value === $mode) ? ' selected' : '') . '>' . h($label) . '</option>';
        }

        $fixed .= '<div class="mb-3" data-ws-site-fixed>
                        <label class="pg-field-label" for="ws_wt_site_fixed_' . $id . '">' . h($column['name']) . '</label>
                        <div class="d-flex flex-wrap gap-2">
                            <select class="pg-input pg-input-sm w-auto" name="site_fixed[' . $id . ']" id="ws_wt_site_fixed_' . $id . '">' . $mode_options . '</select>
                            <input type="' . (($type !== 'date') ? 'text' : (empty($column['options']['time']) ? 'date' : 'datetime-local')) . '" class="pg-input pg-input-sm flex-grow-1" name="site_fixed_value[' . $id . ']" value="' . h(($mode === 'value') ? pg_data_site_fixed_field($column, $stored) : '') . '"' . (($type !== 'date') ? ' maxlength="500"' : '') . ' aria-label="' . h(lang(array('string' => 'Value of {var:1}', 'vars' => $column['name']))) . '"' . (($mode === 'value') ? '' : ' hidden') . '>
                        </div>
                    </div>';

        if (!in_array($type, array('text', 'number'), true)) {
            continue;
        }

        $check = (array) ($rules['checks'][$id] ?? array());
        $input = function ($key, $label, $kind = 'text', $width = 'col-12 sm:col-6') use ($id, $check) {
            $value = $check[$key] ?? '';
            $value = is_array($value) ? implode("\n", $value) : (in_array($key, array('min', 'max'), true) ? pg_data_site_figure_field($value) : (string) $value);
            $field_id = 'ws_wt_site_check_' . $id . '_' . $key;
            $name = 'site_check[' . $id . '][' . $key . ']';

            return '<div class="' . $width . '"><label class="pg-field-label" for="' . $field_id . '">' . h($label) . '</label>'
                . (($kind === 'lines')
                    ? '<textarea class="pg-input pg-input-sm" name="' . $name . '" id="' . $field_id . '" rows="3">' . h($value) . '</textarea>'
                    : '<input type="' . $kind . '" class="pg-input pg-input-sm" name="' . $name . '" id="' . $field_id . '" value="' . h($value) . '"' . (($kind === 'number') ? ' min="0" step="1"' : '') . '>')
                . '</div>';
        };

        $checks .= '<div class="mb-5" data-ws-site-check="' . $id . '"><div class="pg-text-meta mb-2">' . h($column['name']) . '</div><div class="row g-3">'
            . (($type === 'number')
                ? $input('min', lang('Lowest'), 'text') . $input('max', lang('Highest'), 'text')
                : $input('max_length', lang('Longest, in characters'), 'number') . $input('pattern', lang('Pattern'))
                    . $input('one_of', lang('One of, a value a line'), 'lines', 'col-12'))
            . '</div></div>';
    }

    $limit_labels = array(
        'rows_per_member' => lang('Rows a member may add'),
        'adds_per_day'    => lang('Rows added a day'),
        'rows'            => lang('Rows the table may hold'),
    );
    $limits = '<div class="row g-3">';

    foreach ($limit_labels as $key => $label) {
        $limits .= '<div class="col-12 sm:col-4"><label class="pg-field-label" for="ws_wt_site_limit_' . $key . '">' . h($label) . '</label>'
            . '<input type="number" class="pg-input pg-input-sm" name="site_limit[' . $key . ']" id="ws_wt_site_limit_' . $key . '" min="0" step="1"' . (($key === 'rows') ? ' max="' . PG_DATA_SITE_ROWS_MAX . '"' : '')
            . ' value="' . h(isset($rules['limits'][$key]) ? (string) $rules['limits'][$key] : '') . '"></div>';
    }

    $limits .= '</div><div class="pg-field-help">' . h(lang(array('string' => 'Empty or 0 is no limit of its own; a table holds at most {var:1} rows.', 'vars' => PG_DATA_SITE_ROWS_MAX))) . '</div>';

    // Each Advanced row's sub-line says what is set; the script turns it
    // as its fields change.
    $fixed_names = array();
    $check_names = array();

    foreach ($columns as $id => $column) {
        if (array_key_exists((int) $id, $rules['fixed'])) {
            $fixed_names[] = (string) $column['name'];
        }

        if (pg_data_site_check_set($rules['checks'][(int) $id] ?? array())) {
            $check_names[] = (string) $column['name'];
        }
    }

    $lines = pg_data_site_advanced_lines($fixed_names, $check_names, $rules['limits'], pg_data_site_more_words());
    $folds = '';

    if (function_exists('pg_settings_fold_row')) {
        $folds = '<div class="pg-group-label mb-2">' . h(lang('Advanced')) . '</div><div class="pg-card-inner mb-5">'
            . pg_settings_fold_row(array(
                'key'  => 'ws-wt-site-fixed',
                'name' => lang('Fixed values'),
                'icon' => 'bi-pin-angle',
                'tone' => 'pg-tone-gray',
                'line' => $lines['fixed'],
                'html' => ($fixed !== '') ? $fixed : '<p class="pg-text-meta mb-0">' . h(lang('No column of a kind that opens to the site.')) . '</p>',
            ), false)
            . pg_settings_fold_row(array(
                'key'  => 'ws-wt-site-checks',
                'name' => lang('Checks on values'),
                'icon' => 'bi-check2-square',
                'tone' => 'pg-tone-gray',
                'line' => $lines['checks'],
                'html' => (($checks !== '') ? $checks : '<p class="pg-text-meta mb-0">' . h(lang('No text or number column.')) . '</p>')
                    . '<div class="pg-field-help">' . h(lang('A check holds only on a column the site writes.')) . '</div>',
            ), false)
            . pg_settings_fold_row(array(
                'key'  => 'ws-wt-site-limits',
                'name' => lang('Limits'),
                'icon' => 'bi-speedometer2',
                'tone' => 'pg-tone-gray',
                'line' => $lines['limits'],
                'html' => $limits,
            ), false)
            . '</div>';
    }

    // The summary card and the ready set-ups stand before the form: the
    // set-ups' radios are not posted. A missing line leads to the field
    // that cures it: the picker, or the first box of its column list.
    $levels = array();
    $targets = array();

    foreach (array_keys(pg_data_site_action_labels()) as $action) {
        $levels[$action] = pg_data_site_level($table, $action);
        $targets['people:' . $action] = 'ws_wt_site_' . $action . '_people';
    }

    $targets['fixed'] = 'ws-wt-site-fixed';

    foreach (array('sees' => array('columns', $open_read), 'fills' => array('write', $open_write)) as $key => $list_of) {
        foreach ($columns as $id => $column) {
            if (in_array((string) $column['type'], $list_of[1], true)) {
                $targets[$key] = 'ws_wt_site_' . $list_of[0] . '_' . (int) $id;
                break;
            }
        }
    }

    $named_ids = array();

    foreach ((array) $named as $action => $people) {
        $named_ids[$action] = (array) $people;
    }

    return '
                    ' . pg_data_site_summary_card($levels, $named_ids, count($rules['columns']), count($rules['write']), $targets, $stale) . '
                    <form method="post" action="' . h($action_url) . '" id="ws_wt_site_form" class="disable_shortcut" data-ws-site-more-words="' . h(json_encode(pg_data_site_more_words(), JSON_UNESCAPED_UNICODE)) . '">
                        ' . get_token_field() . '
                        <input type="hidden" name="wt_action" value="site_save">
                        <input type="hidden" name="wt_table" value="' . (int) $table['id'] . '">
                        <input type="hidden" name="revision" value="' . (int) $table['revision'] . '">
                        ' . pg_data_site_access_grid($table, $named, $search_url, $rules, $provider) . '
                        ' . pg_data_site_columns_list($columns, $rules, $levels, $types) . '
                        ' . $folds . '
                        ' . pg_data_site_use_card(in_array(true, array_map(function ($level) { return $level !== PG_DATA_SITE_NOBODY; }, $levels), true)) . '
                    </form>';
}

/**
 * The tab's script tags (assets/js/pg_data_site_tab.js after the reach
 * scale's), printed beside the tab and on the Design examples screen, which
 * draws the scale.
 *
 * @return string HTML
 */
function pg_data_site_tab_script()
{
    return pg_reach_script_tag() . '<script src="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_data_site_tab.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_data_site_tab.js')) . '"></script>';
}
