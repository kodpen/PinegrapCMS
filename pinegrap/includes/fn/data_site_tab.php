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
 * @return array state (closed, open, missing), icon, tone, pill, sentence,
 *               missing: list of array(key, text); key people:<action>,
 *               sees or fills
 */
function pg_data_site_summary($levels, $named, $sees, $fills, $words)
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
 * @param string $name       the radios' field name
 * @param array  $stops      list of array('value' => int, 'label' => full name, 'icon' => bi-…, 'data' => array(attribute => value))
 * @param int    $value      the chosen value
 * @param string $labelledby id of the element that names the group
 * @return string HTML
 */
function pg_reach_scale($name, $stops, $value, $labelledby)
{
    $at = 0;

    foreach (array_values($stops) as $index => $stop) {
        if ((int) $stop['value'] === (int) $value) {
            $at = $index;
        }
    }

    $html = '';

    foreach (array_values($stops) as $index => $stop) {
        $data = '';

        foreach ((array) ($stop['data'] ?? array()) as $attribute => $text) {
            $data .= ' ' . $attribute . '="' . h((string) $text) . '"';
        }

        $html .= '<label class="pg-reach-stop' . (($index < $at) ? ' is-passed' : '') . '" title="' . h($stop['label']) . '">'
            . '<input type="radio" name="' . h($name) . '" value="' . (int) $stop['value'] . '"' . (($index === $at) ? ' checked' : '') . $data . '>'
            . '<span class="pg-reach-dot" aria-hidden="true"></span>'
            . '<span class="pg-reach-knob" aria-hidden="true"><i class="bi ' . h($stop['icon']) . '"></i></span>'
            . '<span class="visually-hidden">' . h($stop['label']) . '</span></label>';
    }

    return '<span class="pg-reach' . (($at === 0) ? ' is-closed' : '') . '" role="radiogroup" aria-labelledby="' . h($labelledby) . '"'
        . ' style="--pg-reach-at: ' . $at . '; --pg-reach-stops: ' . count($stops) . ';" data-pg-reach>' . $html . '</span>';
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
 * @return string HTML
 */
function pg_data_site_summary_card($levels, $named, $sees, $fills, $targets)
{
    $words = pg_data_site_summary_words();
    $presets = pg_data_site_preset_levels();
    $ids = array();

    foreach ($named as $action => $people) {
        $ids[$action] = array_map('intval', array_keys((array) $people));
    }

    $sum = pg_data_site_summary($levels, $ids, $sees, $fills, $words);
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

    return '<div class="pg-card-inner pg-site-sum mb-5" data-ws-site-summary data-ws-site-words="' . h(json_encode($words, JSON_UNESCAPED_UNICODE)) . '">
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
    $rules = pg_data_site_rules_read($table['site_rules'] ?? null);
    $provider = pg_data_site_captcha_provider();
    $open_read = pg_data_site_open_kinds(false);
    $open_write = pg_data_site_open_kinds(true);
    $types = function_exists('ws_wtable_column_types') ? ws_wtable_column_types() : array();
    $kind_label = function ($column) use ($types) {
        return (string) ($types[(string) $column['type']] ?? $column['type']);
    };

    $list = function ($name, $open, $chosen) use ($columns, $kind_label) {
        $items = '';

        foreach ($columns as $id => $column) {
            if (!in_array((string) $column['type'], $open, true)) {
                continue;
            }

            $field_id = 'ws_wt_site_' . $name . '_' . (int) $id;
            $items .= '<div class="pg-card-inner-row">'
                . '<input type="checkbox" class="pg-checkbox" name="site_' . $name . '[]" value="' . (int) $id . '" id="' . $field_id . '"' . (in_array((int) $id, $chosen, true) ? ' checked' : '') . '>'
                . '<label class="pg-text-2 flex-grow-1 min-w-0 text-truncate" for="' . $field_id . '">' . h($column['name']) . '</label>'
                . '<span class="pg-text-meta">' . h($kind_label($column)) . '</span></div>';
        }

        return ($items !== '') ? '<div class="pg-card-inner mb-5">' . $items . '</div>'
            : '<p class="pg-text-meta mb-5">' . h(lang('No column of a kind that opens to the site.')) . '</p>';
    };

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
                            <input type="text" class="pg-input pg-input-sm flex-grow-1" name="site_fixed_value[' . $id . ']" value="' . h(($mode === 'value') ? (string) $stored : '') . '" maxlength="500" aria-label="' . h(lang(array('string' => 'Value of {var:1}', 'vars' => $column['name']))) . '"' . (($mode === 'value') ? '' : ' hidden') . '>
                        </div>
                    </div>';

        if (!in_array($type, array('text', 'number'), true)) {
            continue;
        }

        $check = (array) ($rules['checks'][$id] ?? array());
        $input = function ($key, $label, $kind = 'text', $width = 'col-12 sm:col-6') use ($id, $check) {
            $value = $check[$key] ?? '';
            $value = is_array($value) ? implode("\n", $value) : (string) $value;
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

    $folds = '';

    if (function_exists('pg_settings_fold_row')) {
        $folds = '<div class="pg-card-inner mb-5">'
            . pg_settings_fold_row(array(
                'key'  => 'ws-wt-site-fixed',
                'name' => lang('Fixed values'),
                'icon' => 'bi-pin-angle',
                'tone' => 'pg-tone-gray',
                'line' => lang('Values the server sets on a row added from the site'),
                'pill' => empty($rules['fixed']) ? null : array((string) count($rules['fixed']), 'pg-tone-blue'),
                'html' => ($fixed !== '') ? $fixed : '<p class="pg-text-meta mb-0">' . h(lang('No column of a kind that opens to the site.')) . '</p>',
            ), false)
            . pg_settings_fold_row(array(
                'key'  => 'ws-wt-site-checks',
                'name' => lang('Checks on values'),
                'icon' => 'bi-check2-square',
                'tone' => 'pg-tone-gray',
                'line' => lang('What a value written from the site must meet'),
                'pill' => empty($rules['checks']) ? null : array((string) count($rules['checks']), 'pg-tone-blue'),
                'html' => (($checks !== '') ? $checks : '<p class="pg-text-meta mb-0">' . h(lang('No text or number column.')) . '</p>')
                    . '<div class="pg-field-help">' . h(lang('A check holds only on a column the site writes.')) . '</div>',
            ), false)
            . pg_settings_fold_row(array(
                'key'  => 'ws-wt-site-limits',
                'name' => lang('Limits'),
                'icon' => 'bi-speedometer2',
                'tone' => 'pg-tone-gray',
                'line' => lang('How many rows the site may add'),
                'pill' => empty(array_filter($rules['limits'])) ? null : array((string) count(array_filter($rules['limits'])), 'pg-tone-blue'),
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
                    ' . pg_data_site_summary_card($levels, $named_ids, count($rules['columns']), count($rules['write']), $targets) . '
                    <form method="post" action="' . h($action_url) . '" id="ws_wt_site_form" class="disable_shortcut">
                        ' . get_token_field() . '
                        <input type="hidden" name="wt_action" value="site_save">
                        <input type="hidden" name="wt_table" value="' . (int) $table['id'] . '">
                        <input type="hidden" name="revision" value="' . (int) $table['revision'] . '">
                        ' . pg_data_site_access_grid($table, $named, $search_url, $rules, $provider) . '
                        <div class="pg-text-meta mb-2">' . h(lang('Columns the site sees')) . '</div>
                        ' . $list('columns', $open_read, $rules['columns']) . '
                        <div class="pg-text-meta mb-2">' . h(lang('Columns the site writes')) . '</div>
                        ' . $list('write', $open_write, $rules['write']) . '
                        <p class="pg-text-meta mb-5">' . h(lang('A person, a row link, a record link, a lookup and a rollup column stay closed to the site.')) . '</p>
                        ' . $folds . '
                    </form>';
}

/**
 * The tab's script tag (assets/js/pg_data_site_tab.js), printed beside the
 * tab and on the Design examples screen, which draws the reach scale.
 *
 * @return string HTML
 */
function pg_data_site_tab_script()
{
    return '<script src="' . h(OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_data_site_tab.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_data_site_tab.js')) . '"></script>';
}
