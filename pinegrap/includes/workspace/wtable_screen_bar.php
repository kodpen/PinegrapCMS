<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the head of one Data table's screen (workspace_wtables.php?id=N):
 * the shared document head (assets/js/pg_doc_head.js, built by
 * assets/js/pg_wtable_head.js) with what the server draws for it: the Table
 * and Board views and "Filter" holding the query bar (wtable_query.php) with
 * the count of what is set in its slot, a tag line under the head, and the
 * rows of its "⋯", which run an action or open the screen's drawers
 * (columns, shares, the table's channel, deleted rows). Nothing here reads
 * the database.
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
 * How many things the query sets, for the count on "Filter": each condition
 * typed, and the order when it is not the table's own. Pure.
 *
 * @param array $screen ws_wtable_query_from_get()
 * @return int
 */
function ws_wtable_screen_query_count($screen)
{
    $sorted = ((int) ($screen['sort'] ?? 0) > 0) || ((string) ($screen['dir'] ?? 'asc') === 'desc');

    return count((array) ($screen['typed'] ?? array())) + ($sorted ? 1 : 0);
}

/**
 * What the query sets, as the tags under the bar: one a condition, in the
 * column's words ("Status is Done", a status by its label, a person by name,
 * a checkbox ticked or not), then the order; each with the address that takes
 * it away and keeps the rest (the totals switch included). Pure.
 *
 * @param array  $columns     ws_wtable_columns()
 * @param array  $screen      ws_wtable_query_from_get()
 * @param array  $team        list of array('id', 'name')
 * @param string $table_url   the table's address (…?id=N)
 * @param bool   $totals_all  whether the totals are over every row
 * @param array  $row_choices row link column id => array(row id => text)
 * @return array list of array('text', 'url')
 */
function ws_wtable_screen_query_tags($columns, $screen, $team, $table_url, $totals_all, $row_choices = array())
{
    $typed = array_values((array) ($screen['typed'] ?? array()));
    $screen['typed'] = $typed;
    $operators = ws_wtable_where_operators();
    $extra = $totals_all ? array('totals' => 'all') : array();
    $url = function ($kept) use ($table_url, $extra) {
        $params = ws_wtable_query_params($kept) + $extra;

        return $table_url . (empty($params) ? '' : '&' . http_build_query($params)) . '#ws-wt-rows';
    };
    $tags = array();

    foreach ($typed as $place => $line) {
        $column = $columns[(string) (int) $line['column']] ?? null;
        $name = is_array($column) ? (string) $column['name'] : lang('Column');
        $type = is_array($column) ? (string) $column['type'] : '';
        $value = (string) $line['value'];

        if ($type === 'status') {
            $key = ws_wtable_query_screen_value($column, $value);

            foreach ((array) ($column['options']['choices'] ?? array()) as $choice) {
                if ((string) $choice['key'] === (string) $key) {
                    $value = (string) $choice['label'];
                }
            }
        } elseif ($type === 'checkbox') {
            $value = array('1' => lang('Ticked'), '0' => lang('Not ticked'))[(string) ws_wtable_query_screen_value($column, $value)] ?? $value;
        } elseif ($type === 'date') {
            // The month in words: in digits a typed 01/08 would not say
            // which day it was read as.
            $iso = ws_wtable_query_screen_value($column, $value, array(), pg_typed_date_site_order());

            if (preg_match('/^(\d{4}-\d{2}-\d{2})(?: (([01]\d|2[0-3]):[0-5]\d))?$/D', $iso, $parts) && (pg_typed_date($parts[1], '') !== '')) {
                $value = ws_day_words($parts[1]) . (isset($parts[2]) ? ' ' . ws_scheduled_clock_text($parts[2]) : '');
            }
        } elseif ($type === 'person') {
            foreach ((array) $team as $person) {
                if ((string) (int) $person['id'] === $value) {
                    $value = (string) $person['name'];
                }
            }
        } elseif (($type === 'row') && isset($row_choices[(string) (int) $line['column']][$value])) {
            $value = (string) $row_choices[(string) (int) $line['column']][$value];
        }

        $op = (string) $line['op'];
        $words = array($name, $operators[$op] ?? '…');

        if (!in_array($op, array('empty', 'not_empty'), true)) {
            $words[] = ($value !== '') ? $value : '…';
        }

        $kept = $screen;
        unset($kept['typed'][$place]);
        $tags[] = array('text' => implode(' ', $words), 'url' => $url($kept));
    }

    if (((int) ($screen['sort'] ?? 0) > 0) || ((string) ($screen['dir'] ?? 'asc') === 'desc')) {
        $sort = (int) ($screen['sort'] ?? 0);
        $by = ($sort > 0) ? (string) ($columns[(string) $sort]['name'] ?? lang('Column')) : lang('Table order');
        $kept = $screen;
        $kept['sort'] = 0;
        $kept['dir'] = 'asc';
        $tags[] = array(
            'text' => lang(array('string' => 'Sorted by {var:1}, {var:2}', 'vars' => array($by, ((string) ($screen['dir'] ?? 'asc') === 'desc') ? lang('Descending') : lang('Ascending')))),
            'url'  => $url($kept),
        );
    }

    return $tags;
}

/**
 * The line of tags under the bar, each with its "×" (a link that takes it
 * away), then Clear; empty when nothing is set.
 *
 * @param array  $tags      ws_wtable_screen_query_tags()
 * @param string $clear_url the table with no query
 * @return string HTML
 */
function ws_wtable_screen_tags_html($tags, $clear_url)
{
    if (empty($tags)) {
        return '';
    }

    $out = '';

    foreach ($tags as $tag) {
        $remove = lang(array('string' => 'Remove the filter: {var:1}', 'vars' => array((string) $tag['text'])));
        $out .= '<span class="ws-bar-tag">' . h((string) $tag['text'])
            . '<a class="ws-bar-tag-remove" href="' . h((string) $tag['url']) . '" title="' . h($remove) . '" aria-label="' . h($remove) . '"><i class="bi bi-x" aria-hidden="true"></i></a></span>';
    }

    return '<div class="ws-bar-tags">' . $out
        . '<a class="pg-button pg-button-ghost pg-button-sm" href="' . h($clear_url) . '">' . h(lang('Clear')) . '</a></div>';
}

/**
 * The table's head: the shared document head (assets/js/pg_doc_head.js),
 * built in the page by assets/js/pg_wtable_head.js from the options this
 * host holds. The server draws what the head takes as it stands: the slot
 * (Table and Board as a segmented control, "Filter" with its count and its
 * box), the rows of "⋯" (ws_wtable_screen_menu()) and the link New row
 * follows. Until the script runs the slot shows alone. A part left empty is
 * not drawn.
 *
 * @param array $bar new_row (address or ''), views (list of array('label',
 *                   'icon', 'url', 'here')), filter (the box's form or ''),
 *                   count, menu (ws_wtable_screen_menu() or ''), tags (HTML),
 *                   head (ws_wtable_screen_head_options())
 * @return string HTML
 */
function ws_wtable_screen_bar($bar)
{
    $slot = '';

    if (!empty($bar['views'])) {
        $seg = '';

        foreach ($bar['views'] as $view) {
            $here = !empty($view['here']);
            $seg .= '<a class="pg-seg-item' . ($here ? ' is-active' : '') . '" href="' . h((string) $view['url']) . '"' . ($here ? ' aria-current="page"' : '') . '>'
                . '<i class="bi ' . h((string) $view['icon']) . '" aria-hidden="true"></i>' . h((string) $view['label']) . '</a>';
        }

        $slot .= '<div class="pg-seg ws-wt-head-views" role="group" aria-label="' . h(lang('View')) . '">' . $seg . '</div>';
    }

    if ((string) ($bar['filter'] ?? '') !== '') {
        $count = (int) ($bar['count'] ?? 0);
        $named = ($count > 0) ? lang(array('string' => 'Filter, {var:1} set', 'vars' => array($count))) : lang('Filter');
        $slot .= '<span class="ws-bar-filter ws-wt-filter">'
            . '<button type="button" class="pg-button pg-button-ghost pg-button-sm ws-bar-filter-button" id="ws-wt-filter-button" aria-haspopup="dialog" aria-expanded="false" aria-controls="ws-wt-filter-box" aria-label="' . h($named) . '">'
            . '<i class="bi bi-funnel" aria-hidden="true"></i><span>' . h(lang('Filter')) . '</span>'
            . '<span class="ws-bar-count" aria-hidden="true"' . (($count > 0) ? '' : ' hidden') . '>' . $count . '</span></button>'
            . '<div class="pg-card ws-bar-box ws-wt-filter-box" id="ws-wt-filter-box" role="dialog" aria-label="' . h(lang('Filter')) . '" hidden>' . $bar['filter'] . '</div>'
            . '</span>';
    }

    $new_row = ((string) ($bar['new_row'] ?? '') !== '')
        ? '<a class="ws-wt-head-new" href="' . h((string) $bar['new_row']) . '" hidden tabindex="-1">' . h(lang('New row')) . '</a>'
        : '';
    $options = (array) ($bar['head'] ?? array());
    $options['newRow'] = ($new_row !== '');
    $json = json_encode($options, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    return '<div class="ws-bar-frame ws-wt-bar-frame"><div class="ws-wt-head pg-round" data-ws-wt-head="' . h((string) $json) . '">'
        . '<span class="pg-doc-head-slot-items ws-wt-head-slot">' . $slot . '</span>'
        . (string) ($bar['menu'] ?? '') . $new_row . '</div>'
        . (string) ($bar['tags'] ?? '') . '</div>';
}

/**
 * The head's own rules under 576 px (board L3 of the rounder look),
 * printed with the head on a table's page only: the tile and the row count
 * stay, New row is the round filled plus (its name in the label and the
 * tooltip), Table / Board and "Filter" stand as pills on a line of their own
 * under the head (pg_wtable_head.js moves them there), one row that scrolls
 * sideways, and the filter box opens under the whole line. The page's name
 * line "Data" is not drawn: the trail and the head say it.
 *
 * @return string HTML
 */
function ws_wtable_screen_head_style()
{
    return '<style>
@layer custom {
    .ws-wt-head-line[hidden],
    .pg-doc-head-menu-slot:has(> .ws-wt-head-holder:empty) {
      display: none;
    }
    @media (max-width: 575.98px) {
      .ws-wt-table-page .pg-phone-name {
        display: none;
      }
      .ws-wt-head .pg-doc-head-tile {
        display: grid;
      }
      .ws-wt-head .pg-doc-head-meta {
        display: inline;
      }
      .ws-wt-head .pg-doc-head-main {
        justify-content: center;
        width: var(--pg-icon-button-touch);
        height: var(--pg-icon-button-touch);
        padding: 0;
        border-radius: var(--pg-radius-round);
      }
      .ws-wt-head .pg-doc-head-main > .pg-btn-label {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
        white-space: nowrap;
      }
      .ws-wt-head-line {
        position: relative;
        padding: 8px 12px;
        border-bottom: 1px solid var(--pg-border-color-translucent);
      }
      .ws-wt-head-line > .ws-wt-head-slot {
        flex-wrap: nowrap;
        gap: 8px;
        overflow-x: auto;
        scrollbar-width: none;
      }
      .ws-wt-head-line > .ws-wt-head-slot::-webkit-scrollbar {
        display: none;
      }
      .ws-wt-head-line > .ws-wt-head-slot > * {
        flex: none;
      }
      .ws-wt-head-line .ws-wt-filter {
        position: static;
      }
      .ws-wt-head-line .ws-wt-filter-box {
        left: 12px;
        right: 12px;
        width: auto;
        max-width: none;
      }
    }
}
</style>';
}

/**
 * What the head of a table's page is given beside its slot and rows: the
 * kind's tile, the name, the row count, and the state the page opens in
 * (saved when a save's toast was taken in, failed with the first refusal).
 * No Back: the page shell's arrow and breadcrumb already lead to the list.
 * Pure but for lang().
 *
 * @param string $name    the table's name
 * @param int    $rows    its row count
 * @param array  $toasts  ws_screen_toasts() of the page
 * @return array
 */
function ws_wtable_screen_head_options($name, $rows, $toasts)
{
    $state = '';
    $reason = '';

    foreach ((array) $toasts as $toast) {
        if ((string) ($toast['variant'] ?? '') === 'danger') {
            $state = 'failed';
            $reason = (string) $toast['message'];
            break;
        }

        if (((string) ($toast['variant'] ?? '') === 'success') && empty($toast['link'])) {
            $state = 'saved';
        }
    }

    return array(
        'kind'   => array('icon' => 'bi-table', 'tone' => 'teal', 'label' => lang('Table')),
        'name'   => (string) $name,
        'meta'   => lang(array('string' => '{var:1} row{suffix:1}', 'vars' => array((int) $rows), 'suffix' => ((int) $rows === 1) ? '' : 's')),
        'state'  => $state,
        'reason' => $reason,
    );
}

/**
 * The toasts a table's page still shows: a save's success without a link
 * is told by the head's state instead ("Saved"); refusals, warnings and a
 * notice with a link stay. Pure.
 *
 * @param array $toasts ws_screen_toasts()
 * @return array
 */
function ws_wtable_screen_head_toasts($toasts)
{
    $kept = array();

    foreach ((array) $toasts as $toast) {
        if (((string) ($toast['variant'] ?? '') === 'success') && empty($toast['link'])) {
            continue;
        }

        $kept[] = $toast;
    }

    return $kept;
}

/**
 * The rows of the head's "⋯", printed hidden for the head to read (the
 * script runs each row by clicking its entry, so the screen's own handlers
 * still do the work). An item is a header (array('header' => text): the
 * rows under it carry it in their words), a divider (array('divider' =>
 * true)) or an entry: label, icon, and one of drawer (the id it opens),
 * href (with download when it is a file), attrs (attributes as they stand,
 * already escaped) or action (a .ws-wt-action post with its data and
 * confirm); danger marks the last, red entry; key (download, delete, share)
 * puts the entry in the head's place of that name.
 * Empty when no entry is left.
 *
 * @param array $items
 * @return string HTML
 */
function ws_wtable_screen_menu($items)
{
    $out = ws_wtable_screen_menu_entries($items);

    if ($out === '') {
        return '';
    }

    return '<ul class="ws-wt-head-rows" hidden>' . $out . '</ul>';
}

/**
 * The entries of a menu of the table's screen, as ws_wtable_screen_menu()
 * takes them (an entry marked current is drawn active); '' when no entry
 * is left but headers and dividers. Pure but for lang().
 *
 * @param array $items
 * @return string HTML, the menu's li elements
 */
function ws_wtable_screen_menu_entries($items)
{
    $out = '';
    $entries = 0;

    foreach ($items as $item) {
        if (isset($item['header'])) {
            $out .= '<li><h6 class="menu-header">' . h((string) $item['header']) . '</h6></li>';
            continue;
        }

        if (!empty($item['divider'])) {
            $out .= '<li><hr class="menu-divider"></li>';
            continue;
        }

        $entries++;
        $key_attr = isset($item['key']) ? ' data-ws-wt-key="' . h((string) $item['key']) . '"' : '';
        $class = 'menu-item' . (!empty($item['danger']) ? ' fg-emphasis-danger' : '') . (!empty($item['current']) ? ' active' : '');
        $inner = '<i class="bi ' . h((string) $item['icon']) . ' me-3" aria-hidden="true"></i>' . h((string) $item['label']);

        if (isset($item['href'])) {
            $out .= '<li><a class="' . $class . '"' . $key_attr . ' href="' . h((string) $item['href']) . '"' . (!empty($item['download']) ? ' download' : '') . (!empty($item['current']) ? ' aria-current="true"' : '') . '>' . $inner . '</a></li>';
        } elseif (isset($item['drawer'])) {
            $out .= '<li><button type="button" class="' . $class . '"' . $key_attr . ' data-bs-toggle="drawer" data-bs-target="#' . h((string) $item['drawer']) . '" aria-controls="' . h((string) $item['drawer']) . '">' . $inner . '</button></li>';
        } elseif (isset($item['action'])) {
            $data = '';

            foreach ((array) ($item['data'] ?? array()) as $key => $value) {
                $data .= ' data-' . h((string) $key) . '="' . h((string) $value) . '"';
            }

            $out .= '<li><button type="button" class="' . $class . ' ws-wt-action"' . $key_attr . ' data-action="' . h((string) $item['action']) . '"' . $data
                . ((string) ($item['confirm'] ?? '') !== '' ? ' data-confirm="' . h((string) $item['confirm']) . '"' : '') . '>' . $inner . '</button></li>';
        } else {
            $out .= '<li><button type="button" class="' . $class . '"' . $key_attr . ' ' . (string) ($item['attrs'] ?? '') . '>' . $inner . '</button></li>';
        }
    }

    return ($entries === 0) ? '' : $out;
}

/**
 * A drawer of the table's screen, opened from "⋯" or by the address's hash
 * (its id, or the id of something inside it): the icon tile and title in its
 * head, the close cross, the body as given and a foot when one is given.
 *
 * @param string $id    the drawer's id, the old card's anchor
 * @param string $icon  a bi-* icon
 * @param string $tone  a pg-tone-* name (blue, teal, violet, amber, gray, rose)
 * @param string $title
 * @param string $body  HTML
 * @param string $foot  the drawer's .drawer-footer, '' for none
 * @return string HTML
 */
function ws_wtable_screen_drawer($id, $icon, $tone, $title, $body, $foot = '')
{
    return '
    <dialog class="drawer drawer-end ws-wt-drawer" id="' . h($id) . '" aria-labelledby="' . h($id) . '-title">
        <div class="drawer-header">
            <span class="pg-icon-tile pg-tone-' . h($tone) . '" aria-hidden="true"><i class="bi ' . h($icon) . '"></i></span>
            <h5 class="drawer-title flex-grow-1 mb-0" id="' . h($id) . '-title">' . h($title) . '</h5>
            <button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="' . h(lang('Close')) . '"></button>
        </div>
        <div class="drawer-body">' . $body . '</div>' . $foot . '
    </dialog>';
}

/**
 * The place a save of the Share window is said in, under the window's
 * title (the Site Settings dialog's recipe, .pg-sm-saved): the sentence of
 * what the save did, by the key its way back gave (?said=), drawn as a
 * toast by the screen's script once the window is open. '' for a key it
 * does not know. Pure but for lang().
 *
 * @param string $key site_saved, shared or share_removed
 * @return string HTML
 */
function ws_wtable_screen_said_html($key)
{
    $texts = array(
        'site_saved'    => lang('The site access was saved.'),
        'shared'        => lang('The table was shared.'),
        'share_removed' => lang('The share was taken back.'),
    );

    if (!isset($texts[(string) $key])) {
        return '';
    }

    return '<div class="pg-sm-saved" data-ws-wt-said="' . h($texts[(string) $key]) . '"></div>';
}

/**
 * The rows card with nothing to show, as the Workspace's empty screen (the
 * markup of ws_empty_screen_html() inside the card it already stands in):
 * no column yet ("columns"; a writer gets the sentence and New column,
 * which opens the Columns drawer at the new column's name), no row meeting
 * the query ("query"), or no row yet ("rows"; New row is the head's main
 * button). Pure.
 *
 * @param string $kind      'columns', 'query' or 'rows'
 * @param bool   $can_write whether the viewer may change the table
 * @return string HTML
 */
function ws_wtable_screen_rows_empty($kind, $can_write)
{
    $states = array(
        'columns' => array('bi-layout-three-columns', lang('No column yet')),
        'query'   => array('bi-funnel', lang('No row meets the conditions')),
        'rows'    => array('bi-table', lang('No row yet')),
    );
    $state = $states[(string) $kind] ?? $states['rows'];
    $text = '';
    $action = '';

    if (((string) $kind === 'columns') && $can_write) {
        $text = '<p class="pg-text-2 ws-empty-screen-text">' . h(lang('Add the table\'s columns first: their names and what each holds.')) . '</p>';
        $action = '<button type="button" class="pg-button pg-button-quiet pg-button-sm" data-ws-wt-goto="ws-wt-new-column" data-ws-wt-focus="ws_wt_new_column_name">'
            . '<i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('New column')) . '</button>';
    }

    return '<div class="ws-empty-screen">'
        . '<span class="pg-icon-tile ws-empty-screen-tile pg-tone-teal" aria-hidden="true"><i class="bi ' . h($state[0]) . '"></i></span>'
        . '<div class="pg-title-section ws-empty-screen-title">' . h($state[1]) . '</div>'
        . $text . $action . '</div>';
}
