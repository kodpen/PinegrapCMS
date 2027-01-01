<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's card grid and the configuration its script starts
 * from: the cards the person may see with their titles, icons, categories,
 * widths and periods, and the texts the script shows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

/**
 * The cards the grid draws, in order: the stored layout's cards the person
 * may see (unknown ids, repeats and bad values dropped or set to the card's
 * default), or every card they may see when nothing is stored (not an
 * array). An empty list is a dashboard emptied on purpose and draws no card.
 * A stored card the person may not see stays stored and is only skipped here.
 *
 * @param mixed $stored  the layout's cards list, null when none is stored
 * @param array $visible id => card, the cards the person may see
 * @return array list of id, w, per, cmp, badge
 */
function pg_dashboard_v2_grid_layout($stored, $visible)
{
    $out = array();
    $seen = array();

    $entries = is_array($stored) ? $stored : array();

    if (!is_array($stored)) {
        foreach (array_keys($visible) as $id) {
            $entries[] = array('id' => $id);
        }
    }

    foreach ($entries as $entry) {
        if (!is_array($entry) || !isset($entry['id']) || !is_string($entry['id']) || !isset($visible[$entry['id']]) || isset($seen[$entry['id']])) {
            continue;
        }

        $id = $entry['id'];
        $card = $visible[$id];
        $seen[$id] = true;

        $per = (isset($entry['per']) && is_int($entry['per']) && ($entry['per'] >= 0) && ($entry['per'] <= 2)) ? $entry['per'] : (int) $card['period'];

        $drawn = array(
            'id'    => $id,
            'w'     => (isset($entry['w']) && in_array($entry['w'], array('S', 'M', 'L'), true)) ? $entry['w'] : $card['width'],
            'per'   => ($card['period'] === null) ? null : $per,
            'cmp'   => (isset($entry['cmp']) && is_int($entry['cmp']) && ($entry['cmp'] >= 0) && ($entry['cmp'] <= 2)) ? $entry['cmp'] : 0,
            'badge' => isset($entry['badge']) ? (int) (bool) $entry['badge'] : 1,
        );

        // The parts the person switched; the page takes the default for
        // the others (config.cards[id].parts).
        $parts = pg_dashboard_v2_parts_clean($id, $entry['parts'] ?? null);
        if ($parts) {
            $drawn['parts'] = $parts;
        }

        $out[] = $drawn;
    }

    return $out;
}

/**
 * The script's configuration: the cards, the drawn layout, and what the edit
 * mode needs (the presets, the shortcuts and figures the person may pick,
 * the stored greeting settings and the texts). With nothing stored the
 * layout is the first default preset's.
 *
 * @param array      $user
 * @param array|null $row  the person's dashboard_layout row
 * @param array|null $look pg_dashboard_v2_look()'s answer; the defaults when null
 * @return array
 */
function pg_dashboard_v2_config($user, $row = null, $look = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/presets.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/figures.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/gallery.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/page_status.php');

    if (!is_array($look)) {
        $look = pg_dashboard_v2_look('', null);
    }

    $gallery = pg_dashboard_v2_gallery_cards();

    $visible = pg_dashboard_v2_cards_for($user);
    $shop = defined('ECOMMERCE') && (ECOMMERCE === true);
    $cards = array();

    $menu_icons = pg_dashboard_v2_card_menu_icons();

    foreach ($visible as $id => $card) {
        $cards[$id] = array(
            'title'    => $card['title'],
            'icon'     => $card['icon'],
            'category' => $card['category'],
            'period'   => $card['period'],
            // Its own period names where they differ from the common ones.
            'periods'  => ($card['period'] === null) ? null : pg_dashboard_v2_card_periods($id),
            'compare'  => $card['compare'],
            'width'    => $card['width'],
            'desc'     => isset($gallery[$id]) ? $gallery[$id]['desc'] : '',
            'new'      => isset($gallery[$id]) ? $gallery[$id]['new'] : 0,
            'sketch'   => isset($gallery[$id]) ? $gallery[$id]['sketch'] : 'boxes',
            // A card that stands for a main menu row draws the row's icon.
            'svg'      => (isset($menu_icons[$id]) && function_exists('pg_menu_icon_cite')) ? pg_menu_icon_cite($menu_icons[$id]) : '',
            // The parts switched in the card's settings.
            'parts'    => pg_dashboard_v2_parts_config($id),
        );
    }

    $json = (is_array($row) && isset($row['layout']) && is_string($row['layout'])) ? $row['layout'] : '';
    $layout = json_decode($json, true);
    $settings = pg_dashboard_v2_greeting_settings($json, $shop);

    $stored = (is_array($layout) && isset($layout['cards']) && is_array($layout['cards']))
        ? $layout['cards']
        : pg_dashboard_v2_preset_cards($settings['preset']);

    // An unknown preset has no cards: every visible card is drawn instead.
    if (!(is_array($layout) && isset($layout['cards']) && is_array($layout['cards'])) && empty($stored)) {
        $stored = null;
    }

    $presets = array();
    foreach (pg_dashboard_v2_presets() as $key => $preset) {
        $greeting = pg_dashboard_v2_greeting_preset($key, $shop);
        $presets[$key] = array(
            'title'       => $preset['title'],
            'cards'       => pg_dashboard_v2_grid_layout(pg_dashboard_v2_preset_cards($key), $visible),
            'actions'     => $greeting['actions'],
            'tiles'       => $greeting['tiles'],
            'recommended' => pg_dashboard_v2_recommended($preset['recommended'], $visible),
        );
    }

    $shortcuts = array();
    $pool = pg_dashboard_v2_shortcuts();
    foreach (pg_dashboard_v2_shortcuts_allowed($user) as $key) {
        $shortcuts[$key] = array('label' => $pool[$key]['label'], 'icon' => $pool[$key]['icon']);
    }

    $figures = array();
    $all = pg_dashboard_v2_figures();
    foreach (pg_dashboard_v2_figures_allowed($user) as $key) {
        $figures[$key] = $all[$key]['label'];
    }

    $stored = pg_dashboard_v2_launch_first($stored, $visible);

    return array(
        'cards'      => $cards,
        'layout'     => pg_dashboard_v2_grid_layout($stored, $visible),
        'timing'     => pg_dashboard_v2_card_timing(),
        'categories' => pg_dashboard_v2_gallery_categories(pg_dashboard_v2_categories(), $visible),
        'periods'    => pg_dashboard_v2_periods(),
        'timezone'   => date_default_timezone_get(),
        'refresh'    => pg_dashboard_refresh_seconds($_SESSION['software']['welcome']['widget']['refresh'] ?? '', 60),
        'edit'       => array(
            'locked'    => pg_dashboard_v2_locked_for($user),
            'share'     => pg_dashboard_v2_share_config($user),
            'preset'    => $settings['preset'],
            'top'       => $settings['top'],
            'actions'   => pg_dashboard_v2_shortcuts_pick($settings['actions'], array_keys($shortcuts)),
            'tiles'     => pg_dashboard_v2_tiles_resolve($settings['tiles'], array_keys($figures)),
            'presets'   => $presets,
            'shortcuts' => $shortcuts,
            'offer'     => pg_dashboard_v2_shortcut_offer(),
            'figures'   => $figures,
            'look'      => array(
                'style'    => $look['style'],
                'backdrop' => $look['backdrop'],
                'dense'    => $look['dense'] ? 1 : 0,
                'calm'     => $look['calm'] ? 1 : 0,
            ),
            'choices'   => pg_dashboard_v2_look_choices(),
        ),
        'strings'    => array(
            'empty'   => lang('No cards on your dashboard yet.'),
            'error'   => lang('This card could not be loaded.'),
            'retry'   => lang('Try again'),
            'loading' => lang('Loading…'),
            'period'  => lang('Period: {var:1}. Choose to change.'),
            'all'     => lang('See all'),
        ) + pg_dashboard_v2_edit_strings() + pg_dashboard_v2_gallery_strings(),
    );
}

/**
 * The edit mode's texts.
 *
 * @return array
 */
function pg_dashboard_v2_edit_strings()
{
    return array(
        'editing'     => lang('You are editing the dashboard'),
        'editing_short' => lang('Editing'),
        'hint'        => lang('Drag a card, or move it with the arrow keys on its grip. Changes are only on your dashboard.'),
        'unsaved'     => lang('Unsaved changes'),
        'preset'      => lang('Preset'),
        'default'     => lang('Back to default'),
        'cancel'      => lang('Cancel'),
        'save'        => lang('Save'),
        'saved'       => lang('Saved'),
        'failed'      => lang('The change could not be saved.'),
        'leave'       => lang('Your dashboard changes are not saved yet.'),
        'move'        => lang('Move {var:1}'),
        'moved'       => lang('Moved to place {var:1} of {var:2}'),
        'card_menu'   => lang('More for {var:1}'),
        'card_settings' => lang('Card settings'),
        'width'       => lang('Width'),
        'narrow'      => lang('Narrow'),
        'medium'      => lang('Medium'),
        'full'        => lang('Full'),
        'settings'    => lang('Settings'),
        'forward'     => lang('Bring forward'),
        'back'        => lang('Move back'),
        'removed'     => lang('{var:1} removed'),
        'remove_card' => lang('Remove from dashboard'),
        'undo'        => lang('Undo'),
        'per_title'   => lang('Period'),
        'cmp_title'   => lang('Compare'),
        'cmp'         => array(lang('Previous period'), lang('Last year'), lang('Off')),
        'badge'       => lang('Show the "New" badge'),
        'parts'       => lang('Card parts'),
        'done'        => lang('Done'),
        'close'       => lang('Close'),
        'add_action'  => lang('Add shortcut'),
        'remove_item' => lang('Remove {var:1} from the dashboard'),
        'tile'        => lang('Tile {var:1}'),
        'hide'        => lang('Hide'),
        'show'        => lang('Show'),
        'status_hidden' => lang('System Status hidden'),
        'edit'        => lang('Edit dashboard'),
    );
}

/**
 * The grid, empty until the script draws the cards, and its configuration.
 *
 * Not a live region: every card drawn or refreshed would be read out whole.
 * Moves, additions and removals are announced one sentence at a time
 * through pgAnnounce().
 *
 * @param array      $user
 * @param array|null $row
 * @param array|null $look
 * @return string HTML
 */
function pg_dashboard_v2_grid($user, $row = null, $look = null)
{
    return '
        <div class="pg-dash-grid" id="pg_dash_grid"></div>
        <script type="application/json" id="pg_dash_config">' . pg_dashboard_v2_json(pg_dashboard_v2_config($user, $row, $look)) . '</script>';
}

/**
 * The Assistant column's script, whose picker the Assistant card's writing box
 * uses, where the top bar did not print it: on a site whose only assistants
 * are application agents there is nobody to open the column on
 * (pg_assistant_panel_offered()), but there are some to give a job.
 *
 * @param array $user validate_user()
 * @return string HTML
 */
function pg_dashboard_v2_assistant_script($user)
{
    if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED || !function_exists('ws_talk_ready') || !ws_talk_ready()
        || !ws_user_may_use_assistants($user)) {
        return '';
    }

    $rights = ws_rights($user);
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');

    if (empty($rights['member']) || pg_assistant_panel_offered($rights, waf_config_row(), false)
        || !pg_schema_has('ws_agents', 'kind')
        || !db_value("SELECT id FROM ws_agents WHERE kind = 'app' AND status = 'active' LIMIT 1")) {
        return '';
    }

    return pg_js_bundle_tags_once('assets/js/pg_assistant.min.js');
}

/**
 * JSON safe inside a <script> element: no "</" can close it early.
 *
 * @param mixed $value
 * @return string
 */
function pg_dashboard_v2_json($value)
{
    return (string) json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
}
