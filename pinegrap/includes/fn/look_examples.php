<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Design examples screen's parts (design_examples.php): every recipe of
 * the panel's look drawn live with the classes that draw it, and what the
 * look does not cover yet. A screen copies its markup from here; the recipes
 * themselves live once in backend.src.css ("Look A").
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The settings pane pattern draws its rows with Site Settings' own fold
// helper and the Assistants and agents pane's own lines, so it cannot drift
// from the screen; both files hold only functions, the helper's behind this
// gate.
if (!defined('PG_SETTINGS_ENTRY')) {
    define('PG_SETTINGS_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/sub_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_list.php');

// The starting-point window takes its cards from Application Access' own
// registry (with the automation card's choices, app_access.php) and the
// numbered steps drawer its steps from Claude's set-up guide; the area tiles
// are drawn by that screen's own functions. These files hold only functions,
// the registry's and the areas' behind this gate.
if (!defined('PG_API_PANEL')) {
    define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/app_access.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_permissions_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_guides.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_agent_setup.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/app_drawer_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_app_reach.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude_setup.php');

/**
 * The recipes in the order the sheet shows them: each with its title, the
 * classes it is built from and its live markup. $prefix keeps the ids of the
 * fields apart when the examples are drawn twice (light and dark).
 *
 * @param string $prefix
 * @return array list of array('id', 'title', 'classes', 'html')
 */
function pg_look_examples($prefix = 'light')
{
    $p = preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $prefix));

    $sections = array();

    $sections[] = array(
        'id'      => 'type',
        'title'   => lang('Type and text'),
        'classes' => array('.pg-title-screen', '.pg-title-section', '.pg-title-status', '.pg-text-2', '.pg-text-meta', '.pg-tabular'),
        'html'    => '<div class="pg-look-stack">'
            . '<div class="pg-title-screen">' . h(lang('Screen title')) . ' <span class="pg-text-meta">24 / 650</span></div>'
            . '<div class="pg-title-section">' . h(lang('Section title')) . ' <span class="pg-text-meta">17 / 650</span></div>'
            . '<div class="pg-title-status">' . h(lang('Status column title')) . ' <span class="pg-text-meta">15 / 650</span></div>'
            . '<div><strong class="pg-list-row-title">' . h(lang('Row title')) . '</strong> <span class="pg-text-meta">14 / 550</span></div>'
            . '<div>' . h(lang('Text')) . ' <span class="pg-text-meta">14 / 400</span></div>'
            . '<div class="pg-text-2">' . h(lang('Second text')) . ' <span class="pg-text-meta">13 / 400</span></div>'
            . '<div class="pg-text-meta">' . h(lang('Time, place, help')) . ' · 12 / 400</div>'
            . '<div class="pg-tabular">1.044 · 2.015,50 · 389,00</div>'
            . '</div>',
    );

    $sections[] = array(
        'id'      => 'buttons',
        'title'   => lang('Buttons'),
        'classes' => array('.pg-button', '.pg-button-fill', '.pg-button-quiet', '.pg-button-ghost', '.pg-button-danger', '.pg-button-sm', '.pg-button-split', '.pg-button-split-more', '.pg-icon-button', '.pg-icon-button-sm', '.is-active', '.pg-count'),
        'html'    => '<div class="pg-look-line">'
            . '<button type="button" class="pg-button pg-button-fill">' . h(lang('Save')) . '</button>'
            . '<button type="button" class="pg-button pg-button-quiet">' . h(lang('Cancel')) . '</button>'
            . '<button type="button" class="pg-button pg-button-ghost">' . h(lang('More')) . '</button>'
            . '<button type="button" class="pg-button pg-button-danger">' . h(lang('Delete')) . '</button>'
            . '</div><div class="pg-look-line">'
            . '<button type="button" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Show')) . '</button>'
            . '<button type="button" class="pg-icon-button is-active" aria-label="' . h(lang('More actions')) . '"><span class="bi bi-three-dots" aria-hidden="true"></span></button>'
            . '<button type="button" class="pg-icon-button" aria-label="' . h(lang('Close')) . '"><span class="bi bi-x-lg" aria-hidden="true"></span></button>'
            . '<button type="button" class="pg-icon-button pg-icon-button-sm" aria-label="' . h(lang('Mark as read')) . '"><span class="bi bi-check2" aria-hidden="true"></span></button>'
            . '</div><div class="pg-look-line">'
            . '<span class="pg-button-split">'
            . '<button type="button" class="pg-button pg-button-fill">' . h(lang('Send the canvas')) . '</button>'
            . '<button type="button" class="pg-button pg-button-fill pg-button-split-more" aria-haspopup="menu" aria-expanded="false" aria-label="' . h(lang('More save options')) . '"><span class="bi bi-chevron-down" aria-hidden="true"></span></button>'
            . '</span>'
            . '<span class="pg-text-meta">' . h(lang('Split button: the chevron opens the action\'s own menu.')) . '</span>'
            . '</div><div class="pg-look-line">'
            . '<button type="button" class="pg-button pg-button-fill"><i class="bi bi-play-fill" aria-hidden="true"></i>' . h(lang('Translate pending')) . ' <span class="pg-count">128</span></button>'
            . '<button type="button" class="pg-button pg-button-fill" disabled><i class="bi bi-play-fill" aria-hidden="true"></i>' . h(lang('Translate pending')) . ' <span class="pg-count">128</span></button>'
            . '<button type="button" class="pg-button pg-button-quiet"><i class="bi bi-check2-all" aria-hidden="true"></i>' . h(lang('Approve all')) . ' <span class="pg-count">4</span></button>'
            . '<span class="pg-text-meta">' . h(lang('A count inside a filled button takes the button\'s own text colour.')) . '</span>'
            . '</div><p class="pg-text-meta">' . h(lang('At most one filled button in a view.')) . '</p>',
    );

    $sections[] = array(
        'id'      => 'choice',
        'title'   => lang('Segmented control and status'),
        'classes' => array('.pg-seg', '.pg-seg-item', '.pg-seg-count', '.pg-seg-count-late', 'spinner-border', 'aria-pressed', '.pg-pill', '.pg-tone-teal', '.pg-tone-amber', '.pg-tone-blue', '.pg-tone-rose', '.pg-tone-gray', '.pg-code-chip'),
        'html'    => '<div class="pg-look-line"><span class="pg-seg pg-list-seg" role="group" aria-label="' . h(lang('Filter')) . '">'
            . '<button type="button" class="pg-seg-item" aria-pressed="true">' . h(lang('All')) . '</button>'
            . '<button type="button" class="pg-seg-item" aria-pressed="false">' . h(lang('Waiting')) . ' <span class="pg-seg-count">6</span></button>'
            . '<button type="button" class="pg-seg-item" aria-pressed="false">' . h(lang('On the way')) . ' <span class="pg-seg-count">12</span></button>'
            . '<button type="button" class="pg-seg-item" aria-pressed="false">' . h(lang('Draft')) . ' <span class="pg-seg-count pg-seg-count-late pg-tabular"><span class="spinner-border" aria-hidden="true"></span><span class="visually-hidden">' . h(lang('Loading...')) . '</span></span></button>'
            . '</span></div><div class="pg-look-line">'
            . '<span class="pg-pill pg-tone-teal">' . h(lang('Paid')) . '</span>'
            . '<span class="pg-pill pg-tone-amber">' . h(lang('Waiting')) . '</span>'
            . '<span class="pg-pill pg-tone-blue">' . h(lang('On the way')) . '</span>'
            . '<span class="pg-pill pg-tone-rose">' . h(lang('Cancelled')) . '</span>'
            . '<span class="pg-pill pg-tone-gray">' . h(lang('Draft')) . '</span>'
            . '<span class="pg-code-chip">en</span>'
            . '</div>',
    );

    $tiles = array(
        array('team', 'bi-chat-dots', lang('Team')),
        array('shop', 'bi-bag', lang('Shop')),
        array('content', 'bi-file-text', lang('Content')),
        array('accounting', 'bi-receipt', lang('Accounting')),
        array('reports', 'bi-graph-up', lang('Reports')),
        array('system', 'bi-gear', lang('System')),
    );
    $tile_html = '';

    foreach ($tiles as $tile) {
        $tile_html .= '<span class="pg-look-tile"><span class="pg-icon-tile pg-tone-' . $tile[0] . '" aria-hidden="true"><span class="bi ' . $tile[1] . '"></span></span><span class="pg-text-meta">' . h($tile[2]) . '</span></span>';
    }

    $sections[] = array(
        'id'      => 'tiles',
        'title'   => lang('Icon tiles and people'),
        'classes' => array('.pg-icon-tile', '.pg-icon-tile-lg', '.pg-tone-team', '.pg-tone-shop', '.pg-tone-content', '.pg-tone-accounting', '.pg-tone-reports', '.pg-tone-system', '.pg-initials', '.pg-initials-2', '.pg-initials-3'),
        'html'    => '<div class="pg-look-line">' . $tile_html . '</div><div class="pg-look-line">'
            . '<span class="pg-icon-tile pg-icon-tile-lg pg-tone-team" aria-hidden="true"><span class="bi bi-bell"></span></span>'
            . '<span class="pg-initials" aria-hidden="true">AD</span><span class="pg-initials pg-initials-2" aria-hidden="true">MK</span><span class="pg-initials pg-initials-3" aria-hidden="true">EŞ</span>'
            . '</div><p class="pg-text-meta">' . h(lang('A tone names the module; a new module gets its tone in the token block, never a colour of its own.')) . '</p>',
    );

    $sections[] = array(
        'id'      => 'fields',
        'title'   => lang('Fields'),
        'classes' => array('.pg-field-label', '.pg-input', '.pg-input-end', '.pg-field-help', '.pg-field-error', 'aria-invalid', '.pg-switch', '.pg-checkbox'),
        'html'    => '<div class="pg-look-stack">'
            . '<div><label class="pg-field-label" for="' . $p . '_look_name">' . h(lang('Store name')) . '</label><input type="text" class="pg-input" id="' . $p . '_look_name" value="' . h(lang('Mug Shop')) . '"></div>'
            . '<div><label class="pg-field-label" for="' . $p . '_look_mail">' . h(lang('E-mail')) . '</label><input type="email" class="pg-input" id="' . $p . '_look_mail" value="orders@example.com" aria-describedby="' . $p . '_look_mail_help">'
            . '<div class="pg-field-help" id="' . $p . '_look_mail_help">' . h(lang('Order notices go to this address.')) . '</div></div>'
            . '<div><label class="pg-field-label" for="' . $p . '_look_tax">' . h(lang('Tax number')) . '</label><input type="text" class="pg-input" id="' . $p . '_look_tax" value="12345" aria-invalid="true" aria-describedby="' . $p . '_look_tax_help">'
            . '<div class="pg-field-help pg-field-error" id="' . $p . '_look_tax_help">' . h(lang('The tax number has 10 digits.')) . '</div></div>'
            . '<div><label class="pg-field-label" for="' . $p . '_look_price">' . h(lang('Price')) . '</label><span class="pg-input pg-look-narrow"><input type="text" id="' . $p . '_look_price" value="389,00"><span class="pg-input-end">₺</span></span></div>'
            . '<div class="pg-look-line">'
            . '<input type="checkbox" class="pg-switch" id="' . $p . '_look_switch_on" checked><label class="pg-text-2" for="' . $p . '_look_switch_on">' . h(lang('On')) . '</label>'
            . '<input type="checkbox" class="pg-switch" id="' . $p . '_look_switch_off"><label class="pg-text-2" for="' . $p . '_look_switch_off">' . h(lang('Off')) . '</label>'
            . '<input type="checkbox" class="pg-checkbox" id="' . $p . '_look_check" checked><label class="pg-text-2" for="' . $p . '_look_check">' . h(lang('Chosen')) . '</label>'
            . '</div></div>',
    );

    $sections[] = array(
        'id'      => 'cards',
        'title'   => lang('Cards'),
        'classes' => array('.pg-card', '.pg-card-sub', '.pg-card-inner', '.pg-card-inner-row', '.pg-floatbar'),
        'html'    => '<div class="pg-card pg-look-pad"><div class="pg-title-section">' . h(lang('Notifications')) . '</div><p class="pg-card-sub">' . h(lang('Choose how and when you are told.')) . '</p>'
            . '<div class="pg-card-inner">'
            . '<div class="pg-card-inner-row"><span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><span class="bi bi-bell"></span></span><div class="pg-look-grow"><strong class="pg-list-row-title">' . h(lang('Notifications on this device')) . '</strong><div class="pg-text-meta">' . h(lang('Tells you even when the tab is closed.')) . '</div></div><input type="checkbox" class="pg-switch" checked aria-label="' . h(lang('Notifications on this device')) . '"></div>'
            . '<div class="pg-card-inner-row"><span class="pg-icon-tile pg-icon-tile-lg pg-tone-teal" aria-hidden="true"><span class="bi bi-envelope"></span></span><div class="pg-look-grow"><strong class="pg-list-row-title">' . h(lang('E-mail summary')) . '</strong><div class="pg-text-meta">' . h(lang('Sends the unread ones together.')) . '</div></div><input type="checkbox" class="pg-switch" aria-label="' . h(lang('E-mail summary')) . '"></div>'
            . '</div></div>'
            . '<div class="pg-floatbar pg-look-bar"><span class="pg-text-2">' . h(lang('2 changes not saved')) . '</span><span class="pg-look-line"><button type="button" class="pg-button pg-button-ghost">' . h(lang('Undo')) . '</button><button type="button" class="pg-button pg-button-fill">' . h(lang('Save')) . '</button></span></div>'
            . '<p class="pg-text-meta">' . h(lang('A drawer or a sheet adds .pg-card-sheet: 20 px corners instead of 16.')) . '</p>',
    );

    $sections[] = array(
        'id'      => 'rows',
        'title'   => lang('Rows and gathered rows'),
        'classes' => array('.pg-list-row', '.is-read', '.pg-list-row-main', '.pg-list-row-head', '.pg-list-row-title', '.pg-list-row-title-verb', '.pg-list-row-time', '.pg-list-row-quick', '.pg-list-row-text', '.pg-list-row-actions', '.pg-list-row-place', '.pg-list-row-side', '.pg-unread-dot', '.pg-count', '.pg-gather', '.pg-gather-line', '.pg-gather-line-end', '.pg-gather-toggle'),
        'html'    => '<div class="pg-look-rows">'
            . '<div class="pg-list-row"><span class="pg-initials" aria-hidden="true">AD</span><div class="pg-list-row-main">'
            . '<div class="pg-list-row-head"><span class="pg-list-row-title">Ayşe Demir <span class="pg-list-row-title-verb">' . h(lang('mentioned you')) . '</span></span>'
            . '<span class="pg-list-row-quick"><button type="button" class="pg-icon-button" aria-label="' . h(lang('Mark as read')) . '"><span class="bi bi-check2" aria-hidden="true"></span></button><button type="button" class="pg-icon-button" aria-label="' . h(lang('More actions')) . '"><span class="bi bi-three-dots" aria-hidden="true"></span></button></span>'
            . '<span class="pg-list-row-time">' . h(lang('41 min')) . '</span></div>'
            . '<div class="pg-list-row-text">' . h(lang('Can you share the current price list for tomorrow\'s meeting? The customer asks about the wholesale discounts and delivery times.')) . '</div>'
            . '<div class="pg-list-row-actions"><button type="button" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Reply')) . '</button><span class="pg-list-row-place">#sales</span></div>'
            . '</div><div class="pg-list-row-side"><span class="pg-unread-dot"></span></div></div>'
            . '<div class="pg-list-row"><span class="pg-icon-tile pg-tone-shop" aria-hidden="true"><span class="bi bi-bag"></span></span><div class="pg-list-row-main">'
            . '<div class="pg-list-row-head"><span class="pg-list-row-title">' . h(lang('New order')) . '<span class="pg-count">2</span></span><span class="pg-list-row-time">' . h(lang('Yesterday')) . '</span></div>'
            . '<div class="pg-list-row-text"><b>2.404,50 ₺</b> · ' . h(lang('last order 16:20')) . '</div>'
            . '<div class="pg-gather"><div class="pg-gather-line"><b>#SP-1044</b><span>Mehmet Kaya · ' . h(lang('3 products')) . '</span><span class="pg-gather-line-end">2.015,50 ₺</span></div>'
            . '<div class="pg-gather-line"><b>#SP-1043</b><span>Elif Şahin · ' . h(lang('1 product')) . '</span><span class="pg-gather-line-end">389,00 ₺</span></div></div>'
            . '<button type="button" class="pg-gather-toggle" aria-expanded="true">' . h(lang('Hide')) . '<span class="bi bi-chevron-up" aria-hidden="true"></span></button>'
            . '</div><div class="pg-list-row-side"><span class="pg-unread-dot"></span></div></div>'
            . '<div class="pg-list-row is-read"><span class="pg-icon-tile pg-tone-gray" aria-hidden="true"><span class="bi bi-arrow-repeat"></span></span><div class="pg-list-row-main">'
            . '<div class="pg-list-row-head"><span class="pg-list-row-title">' . h(lang('Software update available')) . '</span><span class="pg-list-row-time">' . h(lang('9 Nov')) . '</span></div>'
            . '<div class="pg-list-row-text">Pinegrap 2026.11.0</div>'
            . '</div><div class="pg-list-row-side"></div></div>'
            . '</div><p class="pg-text-meta">' . h(lang('A title says what happened and with what: no greeting, no label with a colon. Hover shows the quick actions in place of the time.')) . '</p>',
    );

    $sections = array_merge($sections, pg_look_examples_no_bar_sections($p));

    $sections[] = pg_look_examples_drawer_section($p);

    $sections[] = array(
        'id'      => 'menus',
        'title'   => lang('Menus'),
        'classes' => array('.pg-menu-wrap', '.menu', '.pg-menu-end', '.menu-item', '.menu-divider'),
        'html'    => '<div class="pg-look-line">'
            . '<button type="button" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Edit')) . '</button>'
            . '<span class="pg-menu-wrap"><button type="button" class="pg-icon-button pg-icon-button-sm" data-bs-toggle="menu" aria-expanded="false" aria-label="' . h(lang('More actions')) . '"><i class="bi bi-three-dots" aria-hidden="true"></i></button>'
            . '<ul class="menu pg-menu-end">'
            . '<li><button type="button" class="menu-item"><i class="bi bi-files me-3" aria-hidden="true"></i>' . h(lang('Duplicate')) . '</button></li>'
            . '<li><hr class="menu-divider"></li>'
            . '<li><button type="button" class="menu-item fg-emphasis-danger"><i class="bi bi-trash me-3" aria-hidden="true"></i>' . h(lang('Delete')) . '</button></li>'
            . '</ul></span>'
            . '</div><p class="pg-text-meta">' . h(lang('A row\'s "more" menu sits last in its actions, after the quiet buttons; a danger item is last, under a divider, and asks a confirm.')) . '</p>',
    );

    $sections[] = pg_look_examples_toast_section();

    $sections[] = pg_look_examples_round_section($p);

    return $sections;
}

/**
 * The panel's drawer as every screen gets it (ui/panel-drawer-default.md):
 * a real dialog.drawer from the right and a sheet from the
 * bottom, each opened by its button, 12 px off the screen's edge (8 px on
 * a phone) with the dialog's corner and the card's surface. The head
 * carries the title and the close icon button, the body the form, the foot
 * a hint at the left and Cancel before the filled main button.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array array('id', 'title', 'phone', 'classes', 'html')
 */
function pg_look_examples_drawer_section($p)
{
    $close = '<button type="button" class="pg-icon-button ms-auto" data-bs-dismiss="drawer" aria-label="' . h(lang('Close')) . '" title="' . h(lang('Close')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>';
    $foot_end = '<button type="button" class="pg-button pg-button-ghost" data-bs-dismiss="drawer">' . h(lang('Cancel')) . '</button>';

    $end = '<dialog class="drawer drawer-end" id="' . $p . '_look_drawer_end" aria-labelledby="' . $p . '_look_drawer_end_title">'
        . '<div class="drawer-header"><h2 class="drawer-title pg-title-section" id="' . $p . '_look_drawer_end_title">' . h(lang('New shift')) . '</h2>' . $close . '</div>'
        . '<div class="drawer-body">'
        . '<div class="row g-4">'
        . '<div class="col-12"><label class="pg-field-label" for="' . $p . '_look_drawer_name">' . h(lang('Name')) . '</label><input type="text" class="pg-input" id="' . $p . '_look_drawer_name" value="' . h(lang('Saturday stall')) . '"></div>'
        . '<div class="col-6"><label class="pg-field-label" for="' . $p . '_look_drawer_day">' . h(lang('Day')) . '</label><input type="text" class="pg-input" id="' . $p . '_look_drawer_day" value="19.12.2026"></div>'
        . '<div class="col-6"><label class="pg-field-label" for="' . $p . '_look_drawer_start">' . h(lang('Starts')) . '</label><input type="text" class="pg-input" id="' . $p . '_look_drawer_start" value="10:00"></div>'
        . '<div class="col-12"><label class="pg-field-label" for="' . $p . '_look_drawer_place">' . h(lang('Place')) . '</label><select class="pg-input" id="' . $p . '_look_drawer_place"><option>' . h(lang('Market square')) . '</option></select></div>'
        . '<div class="col-12"><label class="pg-field-label" for="' . $p . '_look_drawer_people">' . h(lang('People needed')) . ' <span class="fg-2 fw-normal">' . h(lang('optional')) . '</span></label><input type="number" class="pg-input" id="' . $p . '_look_drawer_people" min="1" value="4"></div>'
        . '<div class="col-12"><div class="d-flex align-items-center gap-4 pt-4 border-top"><div class="flex-grow-1 min-w-0">'
        . '<label class="pg-list-row-title d-block" for="' . $p . '_look_drawer_pick">' . h(lang('Volunteers pick it themselves')) . '</label>'
        . '<div class="pg-text-meta">' . h(lang('Shown on the programme\'s page.')) . '</div></div>'
        . '<input type="checkbox" class="pg-switch" id="' . $p . '_look_drawer_pick" checked></div></div>'
        . '</div></div>'
        . '<div class="drawer-footer"><span class="pg-text-meta me-auto">' . h(lang('Esc closes')) . '</span>' . $foot_end
        . '<button type="button" class="pg-button pg-button-fill" data-bs-dismiss="drawer">' . h(lang('Add the shift')) . '</button></div>'
        . '</dialog>';

    $row = function ($id, $icon, $tone, $title, $text, $checked) use ($p) {
        $id = $p . '_look_sheet_' . $id;

        return '<div class="pg-list-row"><span class="pg-icon-tile ' . $tone . '" aria-hidden="true"><span class="bi ' . $icon . '"></span></span>'
            . '<div class="pg-list-row-main"><label class="pg-list-row-title d-block" for="' . $id . '">' . h($title) . '</label><div class="pg-list-row-text">' . h($text) . '</div></div>'
            . '<div class="pg-list-row-side"><input class="radio" type="radio" name="' . $p . '_look_sheet_way" id="' . $id . '"' . ($checked ? ' checked' : '') . '></div></div>';
    };

    $bottom = '<dialog class="drawer drawer-bottom pg-look-drawer-sheet" id="' . $p . '_look_drawer_bottom" aria-labelledby="' . $p . '_look_drawer_bottom_title">'
        . '<div class="drawer-header"><h2 class="drawer-title pg-title-section" id="' . $p . '_look_drawer_bottom_title">' . h(lang('Print a label')) . '</h2>' . $close . '</div>'
        . '<div class="drawer-body p-0">'
        . $row('standard', 'bi-truck', 'pg-tone-blue', lang('Standard parcel'), lang('1 to 3 days'), true)
        . $row('next', 'bi-lightning', 'pg-tone-teal', lang('Next day'), lang('Ordered before 14:00'), false)
        . $row('point', 'bi-box-seam', 'pg-tone-amber', lang('Pick-up point'), lang('The buyer collects it'), false)
        . '</div>'
        . '<div class="drawer-footer">' . $foot_end . '<button type="button" class="pg-button pg-button-fill" data-bs-dismiss="drawer">' . h(lang('Print')) . '</button></div>'
        . '</dialog>';

    return array(
        'id'      => 'drawer',
        'title'   => lang('Drawer'),
        'phone'   => true,
        'classes' => array('<dialog class="drawer', 'drawer-end', 'drawer-bottom', 'data-bs-toggle="drawer"', 'data-bs-dismiss="drawer"', 'drawer-header', 'drawer-title', '.pg-title-section', '.pg-icon-button', 'drawer-body', 'drawer-footer', '.pg-button-ghost', '.pg-button-fill', '.pg-list-row', '.pg-switch'),
        'html'    => '<div class="pg-look-line">'
            . '<button type="button" class="pg-button pg-button-quiet" data-bs-toggle="drawer" data-bs-target="#' . $p . '_look_drawer_end" aria-controls="' . $p . '_look_drawer_end">' . h(lang('Open a drawer')) . '</button>'
            . '<button type="button" class="pg-button pg-button-quiet" data-bs-toggle="drawer" data-bs-target="#' . $p . '_look_drawer_bottom" aria-controls="' . $p . '_look_drawer_bottom">' . h(lang('Open a sheet from the bottom')) . '</button>'
            . '</div>' . $end . $bottom
            . '<p class="pg-text-meta">' . h(lang('Every drawer floats 12 px off the screen\'s edge (8 px on a phone) with the dialog\'s corner and the card\'s surface; a screen sets only its width or height. The head has no line, the body alone scrolls, the foot sits under a line: a hint at the left, Cancel before the filled main button.')) . '</p>',
    );
}

/**
 * The three looks that replace a coloured bar on a card's or a row's left
 * edge: a chosen item, a card of a kind and a state badge
 * (plans/side-stripe-recipes.md). Each says its meaning by a word, an icon
 * or aria-current, never by colour alone.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array list of array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_no_bar_sections($p)
{
    $note = function ($title, $text, $time, $chosen) {
        return '<div class="pg-list-row' . ($chosen ? ' pg-chosen' : '') . '"' . ($chosen ? ' aria-current="true"' : '') . '>'
            . '<span class="pg-icon-tile pg-tone-blue" aria-hidden="true"><span class="bi bi-journal-text"></span></span><div class="pg-list-row-main">'
            . '<div class="pg-list-row-head"><span class="pg-list-row-title">' . h($title) . '</span><span class="pg-list-row-time">' . h($time) . '</span></div>'
            . '<div class="pg-list-row-text">' . h($text) . '</div></div></div>';
    };
    $link = function ($label, $icon, $chosen) {
        return '<a href="#" class="pg-list-row text-decoration-none fg-body' . ($chosen ? ' pg-chosen-fill' : '') . '"' . ($chosen ? ' aria-current="page"' : '') . '>'
            . '<span class="bi ' . $icon . '" aria-hidden="true"></span><span>' . h($label) . '</span></a>';
    };
    $kind = function ($tone, $icon, $label, $title, $text) {
        return '<div class="pg-kind-card ' . $tone . '"><div class="pg-kind-head">'
            . '<span class="pg-icon-tile" aria-hidden="true"><span class="bi ' . $icon . '"></span></span>'
            . '<div class="pg-kind-name"><span class="pg-kind-label">' . h($label) . '</span><strong class="pg-list-row-title">' . h($title) . '</strong></div></div>'
            . '<div class="pg-kind-body pg-text-2">' . h($text) . '</div></div>';
    };
    $state = function ($title, $badge) {
        return '<div class="pg-list-row"><div class="pg-list-row-main"><div class="pg-list-row-head">'
            . '<span class="pg-list-row-title">' . h($title) . '</span>' . $badge . '</div></div></div>';
    };
    $dot = function ($tone, $word, $title) {
        return '<div class="pg-look-line"><span class="pg-state-dot ' . $tone . '" role="img" aria-label="' . h($word) . '" title="' . h($word) . '"></span>'
            . '<span class="pg-text-2">' . h($title) . '</span></div>';
    };

    return array(
        array(
            'id'      => 'chosen',
            'title'   => lang('Chosen item'),
            'classes' => array('.pg-chosen', '.pg-chosen-fill', 'aria-current="true"', 'aria-current="page"', '.pg-list-row'),
            'html'    => '<div class="pg-look-rows">'
                . $note(lang('Price list for December'), lang('Wholesale discounts and delivery times.'), lang('41 min'), true)
                . $note(lang('Meeting notes'), lang('Who calls the supplier, and when.'), lang('Yesterday'), false)
                . '</div>'
                . '<nav class="pg-look-rows pg-look-narrow" aria-label="' . h(lang('Settings')) . '">'
                . $link(lang('General'), 'bi-sliders', false)
                . $link(lang('Notifications'), 'bi-bell', true)
                . $link(lang('Privacy'), 'bi-shield-lock', false)
                . '</nav>'
                . '<p class="pg-text-meta">' . h(lang('The chosen item takes a light fill of the accent and a 1 px frame in it; a side list\'s link takes the fill alone and a heavier name. It carries aria-current. No bar on its left edge.')) . '</p>',
        ),
        array(
            'id'      => 'kind',
            'title'   => lang('Card of a kind'),
            'classes' => array('.pg-kind-card', '.pg-kind-head', '.pg-kind-name', '.pg-kind-label', '.pg-kind-body', '.pg-icon-tile', '.pg-tone-violet', '.pg-tone-blue', '.pg-kind-strip', '.pg-kind-strip-text'),
            'html'    => '<div class="pg-look-stack">'
                . $kind('pg-tone-violet', 'bi-check2-circle', lang('Decision'), lang('We ship on Mondays and Thursdays'), lang('Orders after 14:00 go out on the next shipping day.'))
                . $kind('pg-tone-blue', 'bi-journal-text', lang('Shared note'), lang('Price list for December'), lang('Wholesale discounts and delivery times.'))
                . '<div class="pg-kind-strip pg-tone-amber"><span class="pg-icon-tile" aria-hidden="true"><span class="bi bi-pin-angle"></span></span>'
                . '<span class="pg-kind-strip-text pg-text-2"><strong>' . h(lang('Pinned')) . '</strong> · ' . h(lang('Price list for December')) . '</span>'
                . '<button type="button" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Show')) . '</button></div>'
                . '</div>'
                . '<p class="pg-text-meta">' . h(lang('A plain framed card; its kind is said by the icon tile and a short label in its head. A bar across a list\'s top is a strip on the quiet fill, the icon first.')) . '</p>',
        ),
        array(
            'id'      => 'state',
            'title'   => lang('State badge'),
            'classes' => array('.pg-pill', '.pg-tone-rose', '.pg-tone-amber', '.pg-state-dot', 'role="img"', '.pg-unread-dot', '.pg-unread-title', '.pg-status-line', '.pg-tone-teal'),
            'html'    => '<div class="pg-look-rows">'
                . $state(lang('Answer the customer about the refund'), '<span class="pg-pill pg-tone-rose">' . h(lang('Urgent')) . '</span>')
                . $state(lang('Update the shop\'s prices'), '<span class="pg-pill pg-tone-amber">' . h(lang('High')) . '</span>')
                . '</div><div class="pg-look-stack">'
                . $dot('pg-tone-rose', lang('Urgent'), lang('Call the supplier'))
                . '<div class="pg-look-line"><span class="pg-unread-title"><span class="pg-unread-dot" aria-hidden="true"></span>' . h(lang('New message from Ayşe Demir')) . '</span><span class="visually-hidden">' . h(lang('Unread')) . '</span></div>'
                . '<div class="pg-status-line pg-tone-teal"><span class="bi bi-check2-circle" aria-hidden="true"></span>' . h(lang('On track')) . '</div>'
                . '</div>'
                . '<p class="pg-text-meta">' . h(lang('A state is a badge with its word beside the title; with no room, an 8 px dot named by the word. Unread is the bolder title after the accent dot; a status line is quiet text with its icon first.')) . '</p>',
        ),
    );
}

/**
 * The rounder look of the Workspace's parts (board R0 of the rounder-look
 * drawing): the same recipes inside .pg-round, which turns their corner and
 * size tokens into pills and circles, and the corner tokens of the cards and
 * columns. The phone pane draws it too, with 40 px icon buttons.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array array('id', 'title', 'classes', 'html', 'phone')
 */
function pg_look_examples_round_section($p)
{
    $icon = function ($glyph, $name, $class = '', $attrs = '') {
        return '<button type="button" class="pg-icon-button' . $class . '"' . $attrs . ' title="' . h($name) . '" aria-label="' . h($name) . '"><i class="bi ' . $glyph . '" aria-hidden="true"></i></button>';
    };

    $tabs = '';

    foreach (array(lang('Messages'), lang('Board'), lang('Decisions'), lang('Files'), lang('Summary')) as $index => $tab) {
        $tabs .= '<button type="button" class="pg-seg-item" role="tab" aria-selected="' . ($index ? 'false' : 'true') . '"' . ($index ? ' tabindex="-1"' : '') . '>' . h($tab)
            . (($index === 3) ? '<em class="pg-seg-badge">4</em>' : '') . '</button>';
    }

    $corners = array(
        array('--pg-radius-bubble', lang('Message bubble'), ''),
        array('--pg-radius-chip', lang('Chip'), ''),
        array('--pg-radius-card', lang('Card'), ''),
        array('--pg-radius-task-card', lang('Task card'), ''),
        array('--pg-radius-column', lang('Board column'), ''),
        array('--pg-radius-menu', lang('Menu and popover'), ''),
        array('--pg-radius-dialog', lang('Dialog'), ''),
        array('--pg-radius-bottom-sheet', lang('Bottom sheet'), ' pg-look-corner-top'),
    );
    $swatches = '';

    foreach ($corners as $corner) {
        $swatches .= '<span class="pg-look-corner"><span class="pg-look-corner-box' . $corner[2] . '" style="--pg-look-corner: var(' . $corner[0] . ')" aria-hidden="true"></span>'
            . '<span class="pg-text-meta">' . h($corner[1]) . '</span></span>';
    }

    return array(
        'id'      => 'round',
        'title'   => lang('Rounder parts (Workspace)'),
        'phone'   => true,
        'classes' => array('.pg-round', '.pg-button', '.pg-button-fill', '.pg-button-quiet', '.pg-input', '.pg-input-sm', '.pg-seg', '.pg-list-seg', '.pg-seg-item', '.pg-seg-badge', 'role="tablist"', '.pg-icon-button', '.pg-icon-button-sm', '.pg-icon-button-fill', 'aria-pressed="true"', 'aria-expanded="true"', '.pg-look-375', '--pg-radius-bubble', '--pg-radius-chip', '--pg-radius-card', '--pg-radius-task-card', '--pg-radius-column', '--pg-radius-menu', '--pg-radius-dialog', '--pg-radius-bottom-sheet'),
        'html'    => '<div class="pg-round pg-look-stack">'
            . '<div class="pg-look-line">'
            . '<button type="button" class="pg-button pg-button-fill"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('New task')) . '</button>'
            . '<button type="button" class="pg-button pg-button-quiet"><i class="bi bi-funnel" aria-hidden="true"></i>' . h(lang('Filter')) . '</button>'
            . '<label class="pg-input pg-input-sm pg-look-narrow"><i class="bi bi-search" aria-hidden="true"></i><input type="search" placeholder="' . h(lang('Search tasks')) . '" aria-label="' . h(lang('Search tasks')) . '"></label>'
            . '<select class="pg-input pg-input-sm pg-look-narrow" id="' . $p . '_look_round_view" aria-label="' . h(lang('Which tasks')) . '"><option>' . h(lang('Mine')) . '</option><option>' . h(lang('Everyone')) . '</option></select>'
            . '</div>'
            . '<div class="pg-look-line"><span class="pg-seg" role="group" aria-label="' . h(lang('Filter')) . '">'
            . '<button type="button" class="pg-seg-item" aria-pressed="true">' . h(lang('All')) . '</button>'
            . '<button type="button" class="pg-seg-item" aria-pressed="false">' . h(lang('Waiting')) . ' <span class="pg-seg-count">6</span></button>'
            . '<button type="button" class="pg-seg-item" aria-pressed="false">' . h(lang('On the way')) . '</button>'
            . '</span></div>'
            . '<div class="pg-look-line"><span class="pg-seg pg-list-seg" role="tablist" aria-label="' . h(lang('Channel')) . '">' . $tabs . '</span></div>'
            . '<div class="pg-look-line">'
            . $icon('bi-search', lang('Search'))
            . $icon('bi-pin-angle', lang('Pin'), '', ' aria-pressed="true"')
            . $icon('bi-three-dots', lang('More actions'), '', ' aria-haspopup="menu" aria-expanded="true"')
            . $icon('bi-check2', lang('Mark as read'), ' pg-icon-button-sm')
            . $icon('bi-plus-lg', lang('New table'), ' pg-icon-button-fill')
            . '</div>'
            . '<div class="pg-look-stack pg-look-375">'
            . '<div class="pg-look-line">'
            . '<select class="pg-input pg-input-sm pg-look-grow" id="' . $p . '_look_round_state" aria-label="' . h(lang('State')) . '"><option>' . h(lang('Open')) . '</option></select>'
            . '<select class="pg-input pg-input-sm pg-look-grow" id="' . $p . '_look_round_who" aria-label="' . h(lang('Assignee')) . '"><option>' . h(lang('Nobody')) . '</option></select>'
            . '</div><div class="pg-look-line">'
            . '<button type="button" class="pg-button pg-button-quiet pg-look-grow">' . h(lang('Open it')) . '</button>'
            . '<button type="button" class="pg-button pg-button-quiet pg-look-grow">' . h(lang('Reply')) . '</button>'
            . $icon('bi-three-dots', lang('More actions'), '', ' aria-haspopup="menu" aria-expanded="false"')
            . '</div><div class="pg-look-line">'
            . $icon('bi-plus-lg', lang('New table'), ' pg-icon-button-fill')
            . '<label class="pg-input pg-input-sm pg-look-grow"><i class="bi bi-search" aria-hidden="true"></i><input type="search" placeholder="' . h(lang('Search')) . '" aria-label="' . h(lang('Search')) . '"></label>'
            . '<select class="pg-input pg-input-sm" id="' . $p . '_look_round_list" aria-label="' . h(lang('Show')) . '"><option>' . h(lang('All')) . ' (3)</option></select>'
            . $icon('bi-three-dots', lang('More actions'), '', ' aria-haspopup="menu" aria-expanded="false"')
            . '</div></div>'
            . '<div class="pg-look-line">' . $swatches . '</div>'
            . '</div><p class="pg-text-meta">' . h(lang('Inside .pg-round buttons, segmented controls, tabs and the search fields and selects in a row are pills; an icon button is a circle, 30 px from 576 px and 40 px under it, gray when pressed or open. A list bar under 576 px is the round filled "new", the search, the view select and "⋯". A row under 576 px holds what fits at 375 px; the rest goes to the "⋯" menu or a second line. Corners are tokens, never numbers in a rule.')) . '</p>',
    );
}

/**
 * A screen's own markup whose drawers this page does not draw: its buttons
 * look the same and open nothing. Bootstrap throws an error on a press that
 * names a drawer it cannot find.
 *
 * @param string $html
 * @return string
 */
function pg_look_examples_no_drawer($html)
{
    return preg_replace('/ data-bs-toggle="drawer" data-bs-target="#[^"]*" aria-controls="[^"]*"/', '', (string) $html);
}

/**
 * The patterns under the parts: whole pieces of a screen, each copied from
 * the screen that built it, with the classes it is put together from. $prefix
 * keeps the ids apart when they are drawn twice (light and dark). 'phone'
 * marks the patterns the phone pane draws as well.
 *
 * @param string $prefix
 * @return array list of array('id', 'title', 'classes', 'html', 'phone')
 */
function pg_look_examples_patterns($prefix = 'light')
{
    $p = preg_replace('/[^a-z0-9-]/', '', strtolower((string) $prefix));

    $patterns = array();

    $now = mktime(16, 30, 0, 11, 20, 2026);

    // Site Settings > Assistants and agents: the one list's row open, its
    // assistants with one state and one action each, "+ Add" on top.
    $assistants = array(
        ws_assistants_list_ai(array('enabled' => true, 'missing' => array())),
        ws_assistants_list_claude(array('enabled' => true, 'missing' => array(), 'last_run' => mktime(14, 5, 0, 11, 20, 2026)), $now),
        ws_assistants_list_server(array('id' => 0, 'name' => 'Docs', 'alias' => 'docs', 'url' => 'https://docs.example.com/mcp'), 'not_connected', ''),
    );
    $list = '';

    foreach ($assistants as $row) {
        $list .= ws_assistants_list_row_html($row, true, false);
    }

    $parts = array(
        'ws-agents' => ws_assistants_list_fold($assistants) + array('html' => pg_look_examples_no_drawer('<div class="d-flex justify-content-end mb-3">' . ws_assistants_list_add_html(true) . '</div><div class="pg-card-inner ws-agset-list">' . $list . '</div>')),
        'ws-mcp'    => ws_assistants_fold_mcp(array('total' => 2, 'sign_in' => 1, 'unreachable' => 0, 'ready' => 1)),
        // Switched off: what is missing is not shown then.
        'ws-voice'  => ws_assistants_fold_voice(array('enabled' => false, 'missing' => array('-'))),
    );
    $rows = array();
    $card = '<p class="pg-text-2">' . h(lang('The part\'s card opens here, its fields and buttons as they are.')) . '</p>';

    foreach ($parts as $key => $part) {
        $rows[$key] = array('key' => $p . '-' . $key) + ws_assistants_fold_face($key) + $part + array('html' => $card);
    }

    // The pane's own groups, each with the rows that are drawn here.
    $groups = array();

    foreach (ws_assistants_fold_groups() as $group) {
        $groups[] = array('key' => $p . '-' . $group['key'], 'label' => $group['label'], 'rows' => array_values(array_intersect_key($rows, array_flip($group['rows']))));
    }

    $patterns[] = array(
        'id'      => 'pattern-settings',
        'title'   => lang('Settings pane'),
        'phone'   => true,
        'classes' => array('.pg-sm-heading', '.pg-sm-desc', '.pg-set-fold-group', '.pg-group-label', '.pg-set-fold', '.pg-set-fold-item', '.is-open', '.pg-set-fold-head', '.pg-set-fold-text', '.pg-set-fold-name', '.pg-set-fold-line', '.pg-set-fold-chevron', '.pg-set-fold-body', '.ws-agset-row', '.ws-agset-face', '.ws-agset-main', '.ws-agset-name', '.ws-agset-state', '.ws-agset-edit'),
        'html'    => '<div class="pg-look-stack">'
            . '<div class="pg-sm-heading"><div class="pg-title-section">' . h(lang('Assistants and agents')) . '</div><p class="pg-sm-desc pg-text-2">' . h(lang('Who works on the site, what they may do and what runs by itself.')) . '</p></div>'
            . pg_settings_fold_groups($groups)
            . '</div><p class="pg-text-meta">' . h(lang('From Site Settings › Assistants and agents: pg_settings_fold_groups() draws the rows under their groups, and the row that needs attention arrives open.')) . '</p>',
    );

    // A part inside an opened row folded under its name and its state
    // (pg_sub_fold()): Site Settings › SEO › Search engines' two code fields.
    $patterns[] = array(
        'id'      => 'pattern-sub-fold',
        'title'   => lang('Folded sub-row'),
        'classes' => array('.pg-sub-fold', '.pg-sub-fold-head', '.pg-sub-fold-name', '.pg-sub-fold-state', '.pg-sub-fold-chevron', '.pg-sub-fold-body'),
        'html'    => '<div class="pg-look-stack">'
            . pg_sub_fold(lang('Additional sitemap.xml Content'), lang('Empty'), '<pre class="pg-text-2 mb-0"></pre>')
            . pg_sub_fold(lang('Additional robots.txt Content'), lang(array('string' => '{var:1} line{suffix:1}', 'vars' => 2, 'suffix' => 's')),
                '<pre class="pg-text-2 mb-0">User-agent: *' . "\n" . 'Disallow: /cart/</pre>', '', true)
            . '</div><p class="pg-text-meta">' . h(lang('From Site Settings › SEO › Search engines: what is rarely changed inside an opened row stays folded, its state said beside its name.')) . '</p>',
    );

    // The Connections screen's rows (connections.php): the state pill in its
    // words, the line saying what is still missing, Connect after Not connected.
    $connect = function ($icon, $tone, $name, $line, $pill, $button) {
        return '<a class="pg-card-inner-row connections-row" href="connections.php">'
            . '<span class="pg-icon-tile pg-icon-tile-lg pg-tone-' . $tone . '" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>'
            . '<span class="connections-row-main"><span class="connections-row-name">' . h($name) . '</span><span class="pg-text-meta d-block">' . h($line) . '</span></span>'
            . '<span class="connections-row-side"><span class="pg-pill pg-tone-' . $pill[0] . '">' . h($pill[1]) . '</span>'
            . '<span class="pg-button pg-button-sm pg-button-quiet">' . h($button) . '</span></span>'
            . '</a>';
    };

    $patterns[] = array(
        'id'      => 'pattern-connect',
        'title'   => lang('Connect row'),
        'classes' => array('.pg-card-inner', '.connections-list', '.pg-card-inner-row', '.connections-row', '.connections-row-main', '.connections-row-name', '.connections-row-side', '.pg-pill'),
        'html'    => '<div class="pg-card-inner connections-list">'
            . $connect('bi-google', 'blue', 'Google', lang('Site Settings') . ' › ' . lang('E-mail sending'), array('teal', lang('Connected')), lang('Manage'))
            . $connect('bi-microsoft', 'blue', 'Microsoft', lang('The account must sign in again.'), array('amber', lang('Needs attention')), lang('Manage'))
            . $connect('bi-whatsapp', 'teal', 'WhatsApp', lang('Site Settings') . ' › ' . lang('Communication'), array('gray', lang('Not connected')), lang('Connect'))
            . '</div><p class="pg-text-meta">' . h(lang('From the Connections screen: a state reads the same wherever the thing is named.')) . '</p>',
    );

    $patterns[] = array(
        'id'      => 'pattern-empty',
        'title'   => lang('A list\'s empty state'),
        'classes' => array('.pg-card-inner', '.ws-empty'),
        'html'    => '<div class="pg-card-inner"><div class="ws-empty py-5"><i class="bi bi-plug" aria-hidden="true"></i>' . h(lang('No MCP server yet.')) . '</div></div>'
            . '<p class="pg-text-meta">' . h(lang('From Site Settings › Assistants and agents › MCP servers.')) . '</p>',
    );

    // Application Access' New application window (includes/api/app_new_view.php),
    // each of its three steps in a standing frame at the window's width. The
    // step line is api_app_new_steps_html()'s.
    $window_steps = function ($current) {
        $labels = array(1 => lang('What connects'), 2 => lang('Details and permissions'), 3 => lang('Connect'));
        $html = '<ol class="stepper pg-steps" aria-label="' . h(lang('New Application')) . '">';

        foreach ($labels as $number => $label) {
            $done = $number < $current;
            $html .= '<li class="stepper-item' . ($done ? ' is-done' : '') . '"' . (($number === $current) ? ' aria-current="step"' : '') . '>'
                . '<span class="pg-steps-name">' . h($label) . ($done ? '<span class="visually-hidden"> (' . h(lang('done')) . ')</span>' : '') . '</span></li>';
        }

        return $html . '</ol>';
    };
    $window = function ($current, $tile, $title, $line, $body, $foot) use ($window_steps) {
        return '<div class="pg-card overflow-hidden d-flex flex-column" style="max-width:760px">'
            . '<div class="dialog-header p-5 d-block"><div class="d-flex align-items-start gap-3">' . $tile
            . '<div class="flex-grow-1 min-w-0"><h5 class="dialog-title mb-0">' . h($title) . '</h5>' . $line . '</div>'
            . (($current < 3) ? '<button type="button" class="btn-close ms-auto" aria-label="' . h(lang('Close')) . '"></button>' : '') . '</div></div>'
            . '<div class="px-5 pt-3 pb-5 border-bottom">' . $window_steps($current) . '</div>'
            . '<div class="dialog-body p-5">' . $body . '</div>'
            . '<div class="dialog-footer border-top p-5 d-flex align-items-center gap-3">' . $foot . '</div>'
            . '</div>';
    };

    // The cards of api_app_templates(), as api_app_new_card_html() draws them;
    // the site's OAuth application is there, so the first card says so.
    $cards = '';
    $first = true;

    foreach (api_app_templates(array(), array(), array(), array('id' => 1, 'name' => 'Claude')) as $card) {
        $id = $p . '_look_start_' . $card['id'];
        $secret = $card['secret']
            ? '<i class="bi bi-key" aria-hidden="true"></i>' . h(lang('Key and secret'))
            : '<i class="bi bi-shield-check" aria-hidden="true"></i>' . h(lang('No secret'));
        $cards .= '<div class="form-field form-field-card">'
            . '<input class="radio" type="radio" name="' . $p . '_look_start" value="' . h($card['id']) . '" id="' . $id . '" aria-describedby="' . $id . '_help ' . $id . '_acts"' . ($first ? ' checked' : '') . '>'
            . '<label class="pg-start-head" for="' . $id . '"><span class="pg-icon-tile pg-icon-tile-lg pg-tone-' . h($card['tone']) . '" aria-hidden="true"><i class="bi ' . h($card['icon']) . '"></i></span>'
            . '<span class="fw-bold">' . h($card['title']) . '</span>'
            . (($card['badge'] !== '') ? ' <span class="pg-pill pg-tone-teal">' . h($card['badge']) . '</span>' : '') . '</label>'
            . '<div class="form-text mt-1" id="' . $id . '_help">' . h($card['text']) . '</div>'
            . '<div class="pg-start-acts" id="' . $id . '_acts"><div>' . h(lang('Acts as:')) . ' <b>' . h($card['acts_as']) . '</b></div><div class="fg-2">' . $secret . '</div></div>'
            . '</div>';
        $first = false;
    }

    $head_tile = '<span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><i class="bi bi-plug"></i></span>';
    $cancel = '<button type="button" class="pg-button pg-button-ghost">' . h(lang('Cancel')) . '</button>';

    $start = $window(1, $head_tile, lang('New Application'),
        '<p class="small fg-2 mb-0 mt-1">' . h(lang('What connects to this site? Pick one and the rest is prepared for it.')) . '</p>',
        '<fieldset><legend class="visually-hidden">' . h(lang('What connects to this site?')) . '</legend><div class="pg-start">' . $cards . '</div>'
            . '<div class="alert theme-primary py-3 px-5 small mt-5 mb-0"><i class="bi bi-info-circle me-1" aria-hidden="true"></i><b>' . h(lang('Why does "Acts as" matter?')) . '</b> '
            . h(lang('A connection made by signing in writes as the person who signed in. A key writes as the application itself.')) . '</div></fieldset>',
        '<span class="small fg-2"><i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>' . h(lang('The choice is only a start; the permissions can be changed in the next step.')) . '</span>'
            . '<span class="flex-grow-1"></span>' . $cancel
            . '<button type="button" class="pg-button pg-button-fill">' . h(lang('Continue')) . '<i class="bi bi-arrow-right" aria-hidden="true"></i></button>');

    $details = $window(2, '<span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><i class="bi bi-code-slash"></i></span>', lang('New Application'),
        '<p class="small fg-2 mb-0 mt-1">' . h(lang('Own integration')) . ' &middot; <button type="button" class="pg-button pg-button-ghost pg-button-sm">' . h(lang('Change')) . '</button></p>',
        '<div class="row g-5 mb-5">'
            . '<div class="col-12 sm:col-6 form-field"><label class="form-label pg-field-label" for="' . $p . '_look_start_name">' . h(lang('Application name')) . '</label>'
            . '<input type="text" class="form-control form-control-sm" id="' . $p . '_look_start_name" placeholder="' . h(lang('For example: marketplace sync')) . '"></div>'
            . '<div class="col-12 sm:col-6 form-field"><label class="form-label pg-field-label" for="' . $p . '_look_start_description">' . h(lang('Description')) . ' <span class="fg-2 fw-normal">' . h(lang('optional')) . '</span></label>'
            . '<input type="text" class="form-control form-control-sm" id="' . $p . '_look_start_description" placeholder="' . h(lang('What is it used for?')) . '"></div>'
            . '</div>'
            . '<div class="mb-5"><div class="form-label pg-field-label"><i class="bi bi-shield-lock me-1" aria-hidden="true"></i>' . h(lang('Permissions')) . '</div>'
            . '<p class="pg-text-2">' . h(lang('The permission picker opens here, as Application Access draws it.')) . '</p></div>'
            . '<details class="pg-start-advanced"><summary class="small"><i class="bi bi-sliders me-1" aria-hidden="true"></i><b>' . h(lang('Advanced')) . '</b> <span class="small fg-2">' . h(lang('IP list and rate limit')) . '</span></summary>'
            . '<div class="form-field mt-3"><label class="form-label pg-field-label" for="' . $p . '_look_start_rate">' . h(lang('Requests per minute')) . '</label>'
            . '<input type="number" class="form-control form-control-sm" id="' . $p . '_look_start_rate" min="1" max="6000"></div></details>',
        '<button type="button" class="pg-button pg-button-ghost"><i class="bi bi-arrow-left" aria-hidden="true"></i>' . h(lang('Back')) . '</button>'
            . '<span class="flex-grow-1"></span><span class="small fg-2">' . h(lang('Nothing is saved before Create.')) . '</span>' . $cancel
            . '<button type="button" class="pg-button pg-button-fill">' . h(lang('Create')) . '</button>');

    // Step 3 is shown once (api_app_new_connect_html()): the one token masked
    // with its eye and the filled Copy, the pair in a closed fold, the guide as
    // numbered steps, and Close after the tick.
    $id = $p . '_look_start_token';
    $token = '<div class="pg-card-inner"><div class="pg-card-inner-row d-block">'
        . '<div class="d-flex align-items-center flex-wrap gap-3 mb-3"><span class="pg-list-row-title" id="' . $id . '_label">' . h(lang('One token')) . '</span><code>PINEGRAP_TOKEN</code></div>'
        . '<p class="pg-text-meta mb-3">' . h(lang('For a program that asks for a single token.')) . '</p>'
        . '<div class="pg-start-copy"><code>' . str_repeat('&bull;', 24) . '</code>'
        . '<button type="button" class="pg-icon-button pg-icon-button-sm" aria-label="' . h(lang('Show')) . '" aria-pressed="false"><i class="bi bi-eye" aria-hidden="true"></i></button>'
        . '<button type="button" class="pg-button pg-button-fill pg-button-sm" id="' . $id . '_copy" aria-labelledby="' . $id . '_copy ' . $id . '_label"><i class="bi bi-clipboard" aria-hidden="true"></i>' . h(lang('Copy')) . '</button></div>'
        . '<div class="mt-3"><button type="button" class="pg-button pg-button-quiet pg-button-sm" style="height:auto;min-height:28px;max-width:100%;padding-block:4px;line-height:1.3;white-space:normal"><i class="bi bi-clipboard" aria-hidden="true"></i>' . h(lang('Copy as an environment variable line')) . '</button></div>'
        . '</div></div>';

    $step = function ($title, $text, $value) {
        return '<li class="stepper-item"><div><div class="pg-list-row-title">' . h($title) . '</div><div class="pg-text-meta">' . h($text) . '</div>'
            . '<div class="pg-start-copy mt-2"><code>' . h($value) . '</code></div></div></li>';
    };

    $done = $window(3, '<span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><i class="bi bi-code-slash"></i></span>', 'Stock sync',
        '<p class="small fg-2 mb-0 mt-1"><b>' . h(lang('The application was created')) . '</b> &middot; ' . h(lang('Own integration')) . '</p>',
        $token
            . '<details class="pg-start-advanced mt-5"><summary class="small"><i class="bi bi-key me-1" aria-hidden="true"></i><b>' . h(lang('If you need the key and the secret apart')) . '</b> <span class="small fg-2">' . h(lang('For a program that asks for two values, such as a storefront.')) . '</span></summary>'
            . '<div class="pg-card-inner mt-3"><div class="pg-card-inner-row"><span class="pg-list-row-title">' . h(lang('Key')) . '</span><code>pg_live_4f1c9a20</code></div>'
            . '<div class="pg-card-inner-row"><span class="pg-list-row-title">' . h(lang('Secret')) . '</span><code>' . str_repeat('&bull;', 24) . '</code></div></div></details>'
            . '<ol class="stepper pg-stepper-cards mt-5 mb-0">'
            . $step(lang('Give the client the site address'), lang('The client finds the API from this address (/.well-known/pinegrap.json).'), 'https://example.com')
            . $step(lang('Send the token in this header'), lang('The token is the key and the secret in one. This line tries it: only the token is left to fill in.'), 'curl -H "Authorization: Bearer TOKEN" "https://example.com/pinegrap/integration.php/meta"')
            . '</ol>',
        '<div class="flex-grow-1 min-w-0"><div class="d-flex align-items-center gap-2"><input class="pg-checkbox" type="checkbox" id="' . $p . '_look_start_ack"><label for="' . $p . '_look_start_ack">' . h(lang('I copied the token')) . '</label></div>'
            . '<div class="small fg-2">' . h(lang('Once closed, the token is not shown again.')) . '</div></div>'
            . '<button type="button" class="pg-button pg-button-fill" disabled>' . h(lang('Close')) . '</button>');

    // Step 3 for an agent in a channel, drawn by its own function
    // (api_app_agent_setup_html()): where the agent runs, the steps beside a
    // sketch of the dialog the person fills elsewhere, one button that copies.
    $agent = $window(3, '<span class="pg-icon-tile pg-icon-tile-lg pg-tone-teal" aria-hidden="true"><i class="bi bi-robot"></i></span>', 'Stock agent',
        '<p class="small fg-2 mb-0 mt-1"><b>' . h(lang('The application was created')) . '</b> &middot; ' . h(lang('Agent in a channel')) . '</p>',
        api_app_agent_setup_html(api_app_agent_ways('https://example.com/pinegrap/integration.php', array('computer' => 'Site API: https://example.com/pinegrap/integration.php', 'cloud' => 'Site API: https://example.com/pinegrap/integration.php')), $p . '_look_agent'),
        '<span class="flex-grow-1"></span><button type="button" class="pg-button pg-button-fill">' . h(lang('Close')) . '</button>');

    $patterns[] = array(
        'id'      => 'pattern-start',
        'title'   => lang('Starting-point window'),
        'classes' => array('dialog-header', '.pg-steps', 'aria-current="step"', '.is-done', 'form-field-card', '.pg-start', '.pg-start-head', '.pg-start-acts', '.pg-start-advanced', '.pg-start-copy', '.pg-icon-tile', '.pg-pill', '.pg-stepper-cards', '.pg-seg', '.pg-seg-item', 'aria-pressed', '.pg-card-inner', '.pg-code-chip', '.pg-checkbox', '.pg-button-ghost', '.pg-button-fill', 'dialog-footer'),
        'html'    => '<div class="pg-look-stack">' . $start . $details . $done . $agent . '</div>'
            . '<p class="pg-text-meta">' . h(lang('From Application Access › New Application: starting points as cards with an icon and one line, then the details, then what is shown once. Nothing is saved before Create. For an agent the last step asks where it runs and shows the steps beside a sketch of the dialog to fill.')) . '</p>',
    );

    // Claude's "Set up on claude.ai" drawer (ws_claude_setup_drawer_html()):
    // the steps a person follows on another site, numbered by the stepper, a
    // title and one sentence each with the values to copy, in a drawer of
    // their own that one quiet button opens.
    $guide = ws_claude_setup_guide('example.com', "Site API: https://example.com/pinegrap/integration.php\n1. GET …/workspace/claude/instructions\n2. Follow them.", 'pg_live_example');
    // Both themes draw it: their own ids.
    $guide = str_replace(array('id="ws-claude-', 'for="ws-claude-', 'data-ws-copy-field="ws-claude-'), array('id="' . $p . '-ws-claude-', 'for="' . $p . '-ws-claude-', 'data-ws-copy-field="' . $p . '-ws-claude-'), $guide);

    $patterns[] = array(
        'id'      => 'pattern-steps',
        'title'   => lang('Numbered steps drawer'),
        'classes' => array('.pg-stepper-cards', 'stepper-item', '.ws-claude-setup-steps', '.ws-claude-step-title', '.ws-claude-code', '.pg-value-row', '.ws-claude-value-field', '.ws-agset-face-head', 'drawer-footer', '.pg-button-quiet'),
        'html'    => '<div class="pg-look-line"><button type="button" class="pg-button pg-button-quiet pg-button-sm"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>' . h(lang('Set up on claude.ai')) . '</button></div>'
            . '<div class="pg-card overflow-hidden d-flex flex-column" style="max-width:34rem">'
            . '<div class="drawer-header border-bottom gap-3 p-5">' . ws_agent_face_html(array('kind' => 'claude'), WS_AGENT_FACE_HEAD)
            . '<div class="flex-grow-1 min-w-0"><h5 class="drawer-title">' . h(lang('Set up on claude.ai')) . '</h5><p class="small fg-2 mb-0 mt-1">' . h(lang('Five steps; every value has Copy beside it.')) . '</p></div>'
            . '<button type="button" class="btn-close" aria-label="' . h(lang('Close')) . '"></button></div>'
            . '<div class="drawer-body p-5"><ol class="stepper pg-stepper-cards ws-claude-setup-steps">' . $guide . '</ol></div>'
            . '<div class="drawer-footer border-top p-5 d-flex"><button type="button" class="pg-button pg-button-quiet ms-auto">' . h(lang('Close')) . '</button></div>'
            . '</div><p class="pg-text-meta">' . h(lang('From Site Settings › Assistants and agents › Claude: steps done on another site are numbered steps in their own drawer, opened by one button, never paragraphs in the form.')) . '</p>',
    );

    $patterns[] = pg_look_examples_form_drawer_pattern($p);
    $patterns[] = pg_look_examples_form_window_pattern($p);
    // The Workspace's screens: the bar with "Filter" and the empty screen.
    $patterns = array_merge($patterns, pg_look_examples_ws_screen_patterns($p));
    $patterns[] = pg_look_examples_timeline_pattern();
    $patterns[] = pg_look_examples_channel_bar_pattern();
    $patterns[] = pg_look_examples_question_stack_pattern();
    $patterns[] = pg_look_examples_door_card_pattern();
    $patterns[] = pg_look_examples_ws_list_row_pattern($p);
    $patterns[] = pg_look_examples_people_picker_pattern($p);
    $patterns[] = pg_look_examples_reach_pattern($p);
    $patterns[] = pg_look_examples_area_tiles_pattern();
    $patterns = array_merge($patterns, pg_look_examples_record_patterns($p));
    $patterns[] = pg_look_examples_doc_head_pattern();
    $patterns[] = pg_look_examples_figure_grid_pattern();
    $patterns[] = pg_look_examples_address_pattern($p);
    $patterns[] = pg_look_examples_line_row_pattern($p);
    $patterns[] = pg_look_examples_file_group_pattern($p);
    $patterns[] = pg_look_examples_slides_pattern($p);
    $patterns[] = pg_look_examples_tools_dock_pattern($p);
    $patterns[] = pg_look_examples_flow_box_pattern($p);
    $patterns[] = pg_look_examples_assist_card_pattern($p);
    $patterns[] = pg_look_examples_assist_record_pattern();
    // The assistant talk's cards and writing box (pg_assistant_talk.js).
    $patterns[] = pg_look_examples_talk_pattern($p);
    $patterns[] = pg_look_examples_canvas_tools_pattern();
    $patterns[] = pg_look_examples_add_list_pattern();
    $patterns[] = pg_look_examples_flow_return_pattern($p);
    $patterns[] = pg_look_examples_flow_down_pattern($p);
    $patterns[] = pg_look_examples_flow_variables_pattern($p);
    $patterns[] = pg_look_examples_flow_trial_pattern();
    $patterns[] = pg_look_examples_flow_counts_pattern();
    $patterns[] = pg_look_examples_menu_icon_pattern();
    $patterns[] = pg_look_examples_person_status_pattern($p);
    $patterns[] = pg_look_examples_agent_marks_pattern();
    $patterns[] = pg_look_examples_picture_tiles_pattern();
    // The theme picker in its three widths (pg_theme_picker.js).
    $patterns[] = pg_look_examples_theme_picker_pattern($p);

    $patterns = array_merge($patterns, pg_look_examples_attribute_patterns($p));

    // The e-mail settings drawing (Site Settings › E-mail, boards A to E):
    // the parts the one E-mail category is built from.
    $patterns = array_merge($patterns, pg_look_examples_mail_patterns($p));

    return $patterns;
}

/**
 * The assistant talk as the panel's Assistant column draws it, twice: a
 * talk at rest (an answer with its work list, the leave card of its job,
 * the picture's, the design's, the video's and the document's cards, two
 * proposals and the "Apply all" row; a later answer with the leave's quiet
 * line and a decided card; the writing box with Send), and a talk while a
 * request runs (a video drawn in the background with its progress line, a
 * picture waiting for a tab, the box with Stop). Each holder is mounted by
 * the screen's script with pgAssistantTalk.mount() on the samples of
 * pg_look_examples_talk_samples(), so nothing of the markup is copied here.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_talk_pattern($p)
{
    $host = function ($sample, $label) use ($p) {
        return '<div class="pg-group-label">' . h($label) . '</div>'
            . '<div class="pg-look-talk" data-pg-look-talk="' . $sample . '" data-pg-look-talk-id="' . $p . '_look_talk_' . $sample . '">'
            . '<div class="pg-assistant-context" hidden></div>'
            . '<div class="pg-assistant-about" hidden></div>'
            . '<div class="pg-assistant-talk"></div>'
            . '<div class="pg-assistant-foot" hidden></div>'
            . '</div>';
    };

    return array(
        'id'      => 'pattern-assistant-talk',
        'title'   => lang('Assistant talk'),
        'classes' => array('.pg-look-talk', 'pgAssistantTalk.mount()', 'pgAssistantCards.under()', 'pgAssistantAsk.card()', 'pgAssistantChain.card()', 'pgAssistantCards.steps()', 'pgAssistantCards.picker()', 'pgAssistantContext.attach()', 'pgAssistantPermission.card()'),
        'html'    => '<div class="pg-look-stack">'
            . $host('rest', lang('At rest: the job\'s cards and Send'))
            . $host('running', lang('While a request runs: a piece drawn in the background and Stop'))
            . '</div>'
            . '<p class="pg-text-meta">' . h(lang('From the panel\'s Assistant column, also the Studio\'s and the Artifact Canvas\'s Assistant tab and the Workspace\'s talk. Under an answer: its steps folded, the leave card above the first proposal, the pictures, then the design, the video and the document, the proposals with "Apply all" while two or more wait; under a later answer the leave\'s quiet line. Every card that asks for a yes has one frame: the title, what a yes does, the facts, the yes first and the no last; decided, it is one line whose arrow opens it to read. The writing box: "+", the assistant\'s name that picks the other, the context ring and Send. While a request runs Stop stands beside Send, and a line written meanwhile carries its mark: waiting for the next step, then taken into the work. Its first three lines get a short answer at once, under their mark.')) . '</p>'
            . '<p class="pg-text-meta">' . h(lang('Drawn live by the talk\'s own script with sample answers: a button answers "A sample: nothing is sent." and reaches no talk.'))
            . ' <code>pgAssistantTalk.mount()</code> <code>pgAssistantCards.under()</code> <code>pgAssistantAsk.card()</code> <code>pgAssistantChain.card()</code> <code>pgAssistantCards.steps()</code> <code>pgAssistantCards.picker()</code> <code>pgAssistantContext.attach()</code> <code>pgAssistantPermission.card()</code></p>',
    );
}

/**
 * A chain of changes as its card shows it (ws_change_chain_talk_card()),
 * waiting for the yes; a press answers that it is a sample.
 *
 * @return array
 */
function pg_look_examples_chain_card()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_cards.php');

    $step = array('type' => '', 'type_label' => '', 'action' => '', 'action_label' => '', 'record_html' => '', 'record_label' => '', 'fields' => array(), 'reason' => '', 'warning' => '', 'hidden' => false,
        'marks' => array(), 'after' => array(), 'after_text' => '', 'state' => 'waiting', 'error' => '', 'already' => false, 'made_html' => '', 'choices' => array(), 'chosen' => array(), 'can_undo' => false, 'found' => null);
    $steps = array(
        array('position' => 1, 'change_id' => 1, 'title' => lang('Issue the Invoice'), 'marks' => array(array('key' => 'provider', 'text' => lang('Sent to the provider')), array('key' => 'lasting', 'text' => lang('Cannot be undone')))) + $step,
        array('position' => 2, 'change_id' => 2, 'title' => lang('Issue the Delivery Note'), 'after' => array(1), 'after_text' => lang(array('string' => 'after step {var:1}', 'vars' => 1))) + $step,
        array('position' => 3, 'change_id' => 3, 'title' => lang('Mark as shipped') . ' · ' . lang('Order'), 'fields' => array(array('label' => lang('Tracking number'), 'from' => '', 'to' => '1Z999', 'html' => '')), 'marks' => array(array('key' => 'mail', 'text' => lang('E-mails the customer')))) + $step,
    );

    return array('sample' => lang('A sample: nothing is sent.')) + ws_change_chain_talk_card(array('id' => 1, 'state' => 'waiting', 'total' => 3, 'applied' => 0, 'next' => 1, 'asker' => '', 'proposer' => '',
        'head' => array('html' => '', 'text' => lang('Order') . ' 1042', 'meta' => 'Ada · 1.250,00'), 'steps' => $steps, 'money' => array(),
        'files' => array('label' => lang('Put the PDFs in this channel'), 'text' => lang('Every member of the channel will be able to open them.'), 'chosen' => false), 'can_apply' => true, 'can_try' => false, 'can_leave' => true, 'decision_id' => 0, 'decided' => ''));
}

/**
 * The two sample talks the screen mounts, shaped by the talk's own server
 * functions as assistant_talk_open and ws_talk_extras() shape a real one:
 * ws_talk_line(), ws_talk_work_rows(), ws_talk_leave_state(),
 * ws_talk_picture_card(), ws_talk_design_card(), ws_talk_video_card(),
 * ws_talk_document_card(), ws_talk_change_card(), ws_talk_bulk(),
 * ws_talk_task_card(), pg_design_ai_talk_card(),
 * ws_talk_piece_rows(), ws_talk_context_view() and, for the card "Permission
 * needed", ws_ai_permission_card(). The pictures and the
 * video are the panel's own images; no file, talk or change is read.
 *
 * @param int $now
 * @return array rest, running (assistant_talk_open's data), said (the
 *               sentence a sample button answers)
 */
function pg_look_examples_talk_samples($now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_difference.php');

    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $images = $base . 'assets/images/';
    $assistants = pg_assistant_panel_assistants(array(
        'ai'     => array('avatar' => $images . 'pinegrap-ai-static.svg'),
        'claude' => array('avatar' => $base . pg_agent_mark_file('assistant', 'claude', 26), 'avatar_kind' => 'mark'),
    ));
    $line = function ($id, $mine, $text, $ago) use ($now) {
        return ws_talk_line(array('id' => $id, 'mine' => $mine, 'html' => '<p>' . h($text) . '</p>', 'time' => pg_short_time_text($now - $ago, 'time'), 'timestamp' => $now - $ago), '', $now, 'panel');
    };
    $change = function ($id, $name, $fields, $more) {
        // Its whole values on the card: "Compare" asks nobody for a sample's.
        $card = ws_talk_change_card($more + array(
            'id' => $id, 'type' => 'product', 'action' => 'update', 'status' => 'pending', 'type_label' => lang('Product'),
            'action_label' => lang('Update'), 'record_label' => $name, 'fields' => $fields, 'can_apply' => true, 'can_dismiss' => true,
        ), 'bi-box-seam') + array('asks' => '');

        return $card + array('whole' => array('create' => false, 'rows' => ws_change_compare_rows(array_map(function ($field) {
            return ($field['whole'] ?? array()) + $field;
        }, $fields), 'update')));
    };
    $render = function ($text) {
        return nl2br(h($text));
    };
    $context = function ($conversation) {
        return ws_talk_context_view(array('conversation' => $conversation, 'screen' => 1800, 'tools' => 9200, 'rules' => 1700), ws_talk_window('ai'), 0, ws_talk_limit_view(0, 'ai')['limit']) + array('usage' => null, 'cache' => null);
    };
    $talk = array(
        'words'      => pg_assistant_panel_words() + pg_assistant_panel_context_words(),
        'assistants' => $assistants,
        'assistant'  => 'ai',
        'earlier'    => false,
        'held'       => '',
        'max'        => defined('WS_MESSAGE_MAX') ? WS_MESSAGE_MAX : 4000,
        'upload_max' => 0,
        'library'    => false,
        'reactions'  => array(),
        'commands'   => pg_assistant_panel_commands(),
    );

    // A long text: its row on the card is cut around what changed.
    $told = ws_change_text_pair(
        '<p>' . lang('A mug of glazed stoneware, thrown by hand, that keeps the coffee warm through a long morning.') . '</p><p>' . lang('Safe in the dishwasher and in the microwave.') . '</p><p><a href="/delivery">' . lang('Delivery and returns') . '</a></p>',
        '<p>' . lang('A mug of glazed stoneware, thrown by hand, that keeps the coffee warm through a long morning.') . '</p><p>' . lang('Safe in the dishwasher, the microwave and the oven.') . '</p><p><a href="/winter-delivery">' . lang('Delivery and returns') . '</a></p>'
    );
    $about = array('label' => lang('Description'), 'whole' => $told) + ws_change_pair_line($told, 120);

    $cards = array(
        $change(1, lang('Ceramic mug'), array(array('label' => lang('Name'), 'from' => lang('Ceramic mug'), 'to' => lang('Ceramic mug · Winter edition'))), array()),
        $change(2, lang('Ceramic mug'), array(array('label' => lang('Price'), 'from' => '18.00', 'to' => '16.50'), $about), array()),
    );
    $answer = $line(2, false, lang('The mug is ready for the winter campaign: a picture, a banner, a short video and the plan, and two changes to the product.'), 600);
    $answer['steps'] = ws_talk_work_rows(array(
        array('tool' => 'read_record', 'ok' => true),
        array('tool' => 'draw_picture', 'ok' => true),
        array('tool' => 'draw_canvas', 'ok' => true),
        array('tool' => 'look', 'ok' => true, 'of' => 'canvas', 'n' => 2, 'tokens' => 4120, 'found' => array(
            array('kind' => 'wide', 'layer' => 'l1', 'name' => lang('Headline'), 'words' => '', 'scene' => null, 'other' => '', 'other_name' => '', 'by' => 48), array('kind' => 'outside', 'layer' => 'l2', 'name' => lang('Logo'), 'words' => '', 'scene' => null, 'other' => '', 'other_name' => '', 'by' => 0))),
        array('tool' => 'mend', 'ok' => true, 'n' => 2),
        array('tool' => 'look', 'ok' => true, 'of' => 'canvas', 'n' => 1, 'over' => true, 'found' => array(array('kind' => 'tall', 'layer' => 'l1', 'name' => lang('Headline'), 'words' => '', 'scene' => null, 'other' => '', 'other_name' => '', 'by' => 12))),
        array('tool' => 'piece_drawn_video', 'ok' => true),
        array('tool' => 'write_document', 'ok' => true),
        array('tool' => 'propose_change', 'ok' => true),
    ));
    $answer['leave'] = array('state' => ws_talk_leave_state(null, count($cards), false, count($cards)), 'request' => 1, 'once' => true);
    $answer['pictures'] = array(ws_talk_picture_card(array('file_id' => 1, 'width' => 1200, 'height' => 1200), 'pinegrap-mascot-still.webp', $base, $images));
    $answer['designs'] = array(ws_talk_design_card(array('file_id' => 2, 'message_id' => 2), 'pinegrap-mascot.svg', array('artboard' => array('width' => 1920, 'height' => 1080), 'scenes' => array(array(), array(), array(), array())), 1, $base, $images));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_look_rounds.php');
    $answer['designs'][0]['left'] = ws_look_said('canvas', array(array('kind' => 'tall', 'layer' => 'l1', 'name' => lang('Headline'), 'words' => '', 'scene' => null, 'other' => '', 'other_name' => '', 'by' => 12)), 1);
    $answer['videos'] = array(ws_talk_video_card(array('file_id' => 3, 'width' => 640, 'height' => 640, 'ms' => 12000, 'size' => 1572864, 'format' => 'mp4', 'source' => 2), 'pinegrap-mascot-loop.mp4', true, $base, $images));
    $answer['documents'] = array(ws_talk_document_card(ws_talk_document_clean(array('title' => lang('Winter campaign plan'), 'text' => '# ' . lang('Winter campaign plan') . "\n\n" . lang('Two weeks from the first of December: the mug at a winter price, the banner on the home page and the video in the newsletter.'))), $render, $base));
    // Its player without a file: the look alone.
    $answer['voices'] = array(array('message_id' => 0, 'name' => '', 'url' => '', 'text' => lang('The mug is ready for the winter campaign: a picture, a banner, a short video and the plan, and two changes to the product.')));
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_posts.php');

    // Two homes for posts: "Save as a draft post" opens a menu of them.
    if (function_exists('ws_ai_posts_document_offer')) {
        $answer['documents'][0]['post'] = ws_ai_posts_document_offer(array(array('id' => 1, 'name' => lang('Blog')), array('id' => 2, 'name' => lang('News'))));
    }

    $answer['cards'] = $cards;
    $answer['bulk'] = ws_talk_bulk($cards);
    $answer['go_on'] = 0;
    $answer['links'] = array();

    $later = $line(4, false, lang('Raised to 120 under the leave given for this job.'), 120);
    $later['steps'] = ws_talk_work_rows(array(array('tool' => 'propose_change', 'ok' => true)));
    $later['leave'] = array('state' => ws_talk_leave_state(array('choice' => 'job', 'back_at' => 0), 1, false, 0), 'request' => 3, 'once' => false);
    $later['cards'] = array($change(5, lang('Ceramic mug'), array(array('label' => lang('Stock'), 'from' => '40', 'to' => '120')), array('status' => 'applied', 'decided' => pg_short_time_text($now - 120, 'time'), 'can_undo' => true)));
    // An order's documents: named and linked for who may open them, by their
    // kind alone for the others.
    foreach (array(
        array(10, lang('Issue the Invoice'), array('text' => lang(array('string' => 'Invoice {var:1}', 'vars' => 'SAT2026000000012')), 'url' => '#')),
        array(11, lang('Issue the Delivery Note'), array('text' => lang('Delivery Note'), 'url' => '')),
    ) as $made) {
        $later['cards'][] = $change($made[0], lang(array('string' => 'Order #{var:1}', 'vars' => '1707')), array(), array('type' => 'order', 'type_label' => lang('Order'), 'icon' => 'bi-bag', 'action' => 'invoice', 'action_label' => $made[1], 'status' => 'applied', 'decided' => pg_short_time_text($now - 110, 'time'), 'made' => $made[2]));
    }

    $later['bulk'] = ws_talk_bulk($later['cards']);

    // The other kinds of the frame (pg_assistant_ask.js), waiting and one
    // of them decided.
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_ai.php');
    $asked = $line(8, false, lang('The home page, one setting, the reminder and the task are ready for your yes.'), 20);
    $page = array('id' => 1, 'page_name' => lang('Home page'), 'summary' => lang('A calmer top: one picture, one sentence and one button.'), 'ops_count' => 3, 'details' => array());
    $task = array('id' => 1, 'title' => lang('Photograph the winter mugs'), 'description' => '', 'people' => array(), 'due' => '', 'priority' => 'high', 'status' => 'pending', 'can_decide' => true, 'decided_by' => '', 'task_id' => 0, 'task_number' => '');
    $asked['cards'] = array(
        pg_design_ai_talk_card($page, false, '', $base . 'design_examples.php') + array('asks' => ''),
        $change(6, '', array(array('label' => lang('Site name'), 'from' => lang('Mug shop'), 'to' => lang('Winter mug shop'))), array('type' => 'setting', 'type_label' => lang('Site Settings'), 'icon' => 'bi-gear', 'action_label' => '', 'alone' => true)),
        // Asked every time, and taken back for 7 days.
        $change(8, lang('Ceramic mug'), array(array('label' => lang('On sale'), 'from' => lang('No'), 'to' => lang('Yes'))), array('alone' => true, 'takes_back' => true, 'words' => ws_change_asks_words(), 'for_good' => array('text' => lang('Allow for good'), 'help' => lang(array('string' => 'Allowed for good, {var:1} puts products on and off sale in your own work without asking.', 'vars' => 'Pinegrap AI'))))),
        $change(7, lang('Remind late payers'), array(array('label' => lang('Runs'), 'from' => '', 'to' => lang('Every day'))), array('type' => 'flow', 'type_label' => lang('Flow'), 'icon' => 'bi-diagram-3', 'action' => 'draft', 'action_label' => '', 'can_apply' => false, 'draft' => array('can_dismiss' => true))),
        ws_talk_task_card($task) + array('asks' => ''),
        pg_look_examples_chain_card(),
        pg_design_ai_talk_card(array('id' => 2, 'status' => 'applied', 'applied_to' => 'page', 'summary' => lang('The banner links to the winter mugs.'), 'ops_count' => 1) + $page, true, pg_short_time_text($now - 20, 'time'), '', true, 'Pinegrap') + array('asks' => ''),
    );
    $asked['bulk'] = null;

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_feedback.php');

    // A message to Kodpen the assistant drafted, for the person to send.
    if (function_exists('ws_ai_feedback_card')) {
        $later['feedback'] = ws_ai_feedback_card(3, array('text' => ws_ai_feedback_text(lang('The product list opens slowly after a stock change. Screen: Products.'), 'ai'), 'by' => 'ai', 'state' => 'draft', 'at' => $now), true, function () {
            return array();
        });
    }

    // An answer its application's missing permission stopped, with the card
    // that asks for it.
    $stopped = $line(6, false, lang('I cannot see the orders yet: the permission is missing, and the card below asks for it.'), 30);
    $stopped['permission'] = pg_look_examples_permission_card($now);

    $rest = $talk + array(
        'lines'   => array($line(1, true, lang('Get the ceramic mug ready for the winter campaign.'), 660), $answer, $line(3, true, lang('Raise its stock to 120.'), 180), $later,
            $line(5, true, lang('How many mugs were ordered today?'), 60), $stopped,
            $line(7, true, lang('Prepare the rest of the campaign.'), 25), $asked),
        'running' => false,
        'work'    => array(),
        'context' => $context(17000),
    );

    // Two lines written while the request runs, the first with the
    // assistant's short answer: one the work took in, one
    // that waits for its next step.
    $taken = $line(2, true, lang('Use the blue background.'), 40);
    $taken['added'] = 'taken';
    $taken['short'] = lang('The banner gets the blue background; the video is made with it.');
    $waits = $line(3, true, lang('End it with the logo.'), 5);
    $waits['added'] = 'waiting';

    // A video the server draws and a picture waiting for an open panel tab.
    $pieces = array(
        array('id' => 'a1', 'channel' => 1, 'state' => 'waiting', 'kind' => 'video', 'way' => 'server', 'done' => 124, 'count' => 300, 'made' => $now),
        array('id' => 'b2', 'channel' => 1, 'state' => 'waiting', 'kind' => 'picture', 'way' => 'tab', 'made' => $now),
    );
    $running = $talk + array(
        'lines'   => array($line(1, true, lang('Make a ten second video of the winter banner.'), 60), $taken, $waits),
        'running' => true,
        'work'    => array_merge(ws_talk_work_rows(array(array('tool' => 'read_canvas', 'ok' => true), array('tool' => 'make_video', 'ok' => true))), ws_talk_piece_rows($pieces, 1, $now)),
        'context' => $context(78000),
    );

    // The card of an assistant named with "@" that is not set up, above the
    // writing box of the talk at rest.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_setup.php');
    $setup = array(
        'row'   => array('label' => 'ChatGPT', 'note' => '', 'item' => array('key' => 'provider-openai', 'icon' => 'bi-stars', 'provider' => 'OpenAI', 'does' => ws_setup_provider_does('openai'), 'missing' => ws_setup_missing_words(array('key', 'model', 'test')), 'href' => '#pattern-assistant-talk')),
        'words' => ws_setup_words(),
    );

    return array('rest' => $rest, 'running' => $running, 'setup' => $setup, 'said' => lang('A sample: nothing is sent.'));
}

/**
 * The card "Permission needed" of the sample talk, as
 * ws_ai_permission_card() builds a real one: an application that lacks
 * "Orders · Read only", seen by a person who may give it. Reads no
 * application; the API's pure files alone name the permission.
 *
 * @param int $now
 * @return array
 */
function pg_look_examples_permission_card($now)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_gate.php');
    pg_api_panel_require('scopes');
    pg_api_panel_require('missing_permission');

    $app = array('id' => 1, 'name' => 'Pinegrap AI', 'status' => 'active', 'owner_user_id' => 1, 'scopes' => array('products:read'));
    $kept = array('scopes' => array('orders:read'), 'app_id' => 1, 'by' => 'ai', 'state' => 'asked', 'at' => $now);

    return ws_ai_permission_card(5, $kept, $app, api_scope_groups(), true);
}

/**
 * The sample talks, printed once as JSON for every holder of the screen.
 *
 * @return string a <script type="application/json"> element
 */
function pg_look_examples_talk_data()
{
    return '<script type="application/json" id="pg_look_talk_data">'
        . json_encode(pg_look_examples_talk_samples(time()), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . '</script>';
}

/**
 * The Pictures card of Add and Edit Product and Add and Edit Product Group
 * (pg_pb_render_image_picker()): the head with the title, the count and the
 * quiet buttons, the tiles with the cover first and twice the size, a tile
 * pointed at with its tools, the "Small" mark, the dashed Add tile and the
 * line under the tiles; a tile uploading with its bar, a refused tile and
 * the line's uploaded and removed sentences; then the empty card with its
 * buttons inside the dashed area.
 *
 * @return array id, title, classes, html
 */
function pg_look_examples_picture_tiles_pattern()
{
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/images/';
    $tile = function ($file, $marks = '', $tools = false) use ($base) {
        return '<div class="pg-pic"><img class="pg-pic-img" src="' . h($base . $file) . '" alt="" draggable="false">'
            . ($tools
                ? '<span class="pg-pic-tools pg-pic-tools-start"><button type="button" class="pg-pic-tool pg-pic-grip" aria-label="' . h(lang('Move photo')) . '"><i class="bi bi-grip-vertical" aria-hidden="true"></i></button></span>'
                . '<span class="pg-pic-tools pg-pic-tools-end"><button type="button" class="pg-pic-tool pg-pic-menu" aria-label="' . h(lang('Picture menu')) . '"><i class="bi bi-three-dots" aria-hidden="true"></i></button><button type="button" class="pg-pic-tool pg-pic-remove" aria-label="' . h(lang('Remove')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button></span>'
                : '')
            . '<span class="pg-pic-marks">' . $marks . '</span></div>';
    };
    $buttons = function ($size) {
        return '<button type="button" class="pg-button pg-button-quiet' . $size . '"><i class="bi bi-upload" aria-hidden="true"></i>' . h(lang('Upload')) . '</button>'
            . '<button type="button" class="pg-button pg-button-quiet' . $size . '"><i class="bi bi-images" aria-hidden="true"></i>' . h(lang('Choose from Files')) . '</button>';
    };
    $head = function ($count, $add) {
        return '<div class="pg-pics-head"><h4 class="pg-title-section">' . h(lang('Pictures')) . '</h4><span class="pg-pics-count">' . $count . '</span>'
            . ($add !== '' ? '<span class="pg-pics-head-add">' . $add . '</span>' : '')
            . '<button type="button" class="pg-icon-button pg-icon-button-sm" aria-label="' . h(lang('Upload options')) . '"><i class="bi bi-sliders" aria-hidden="true"></i></button></div>';
    };

    $html = '<div class="pg-card pg-pics pg-look-pad">' . $head(4, $buttons(' pg-button-sm'))
        . '<div class="pg-pics-grid">'
        . $tile('pinegrap-mascot-still.webp', '<span class="pg-pic-mark"><i class="bi bi-star-fill" aria-hidden="true"></i>' . h(lang('Cover')) . '</span>')
        . $tile('icon-512.png', '', true)
        . $tile('logo.png', '<span class="pg-pic-mark pg-pic-mark-warn"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>' . h(lang('Small')) . '</span>')
        . $tile('person1.png')
        . '<button type="button" class="pg-pic pg-pic-add"><span class="pg-pic-add-icon" aria-hidden="true"><i class="bi bi-plus-lg"></i></span>' . h(lang('Add')) . '</button>'
        . '</div>'
        . '<p class="pg-pics-foot"><i class="bi bi-arrows-move" aria-hidden="true"></i><span>' . h(lang('Drag to change the order. The first picture is the cover.')) . '</span></p>'
        . '</div>'
        // While files go up and after: a tile with its bar, a failed tile,
        // and the line's uploaded and removed sentences.
        . '<div class="pg-card pg-pics pg-look-pad mt-3"><div class="pg-pics-grid">'
        . $tile('pinegrap-mascot-still.webp', '<span class="pg-pic-mark"><i class="bi bi-star-fill" aria-hidden="true"></i>' . h(lang('Cover')) . '</span>')
        . '<div class="pg-pic pg-pic-busy"><img class="pg-pic-img" src="' . h($base . 'icon-512.png') . '" alt="" draggable="false">'
        . '<span class="pg-pic-prog" role="progressbar" aria-label="' . h(str_replace('{file}', 'mug-side.jpg', lang('Uploading {file}'))) . '" aria-valuemin="0" aria-valuemax="100" aria-valuenow="62">'
        . '<span class="pg-pic-prog-head"><span class="pg-pic-prog-name">mug-side.jpg</span><span class="pg-pic-prog-num">62%</span></span>'
        . '<span class="pg-pic-prog-track"><span class="pg-pic-prog-bar" style="width:62%"></span></span></span></div>'
        . '<div class="pg-pic pg-pic-fail" role="group" aria-label="' . h(lang('Not uploaded')) . '">'
        . '<b class="pg-pic-fail-title"><i class="bi bi-exclamation-circle" aria-hidden="true"></i><span>' . h(lang('Not uploaded')) . '</span></b>'
        . '<span class="pg-pic-fail-text">' . h(lang('Sorry, we could not accept your request.')) . '</span>'
        . '<button type="button" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Try again')) . '</button>'
        . '<button type="button" class="pg-icon-button pg-icon-button-sm pg-pic-fail-close" aria-label="' . h(lang('Close')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button></div>'
        . '<button type="button" class="pg-pic pg-pic-add"><span class="pg-pic-add-icon" aria-hidden="true"><i class="bi bi-plus-lg"></i></span>' . h(lang('Add')) . '</button>'
        . '</div>'
        . '<p class="pg-pics-foot is-ok"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span><b>' . h(str_replace(array('{count}', '{total}'), array('1', '2'), lang('{count} of {total} photos uploaded.'))) . '</b> ' . h(str_replace(array('{before}', '{after}'), array('4.1 MB', '1.2 MB'), lang('Compressed: {before} → {after}'))) . '</span></p>'
        . '<p class="pg-pics-foot"><i class="bi bi-x-lg" aria-hidden="true"></i><span><b>' . h(str_replace('{file}', 'plug.jpg', lang('{file} removed from this product.'))) . '</b> ' . h(lang('The file stays in the File Manager.')) . '</span>'
        . '<button type="button" class="pg-button pg-button-ghost pg-button-sm pg-pics-foot-action">' . h(lang('Undo')) . '</button></p>'
        . '</div>'
        // A picture's menu open on its tile, a picture kept as its address
        // and one whose file was deleted.
        . '<div class="pg-card pg-pics pg-look-pad mt-3"><div class="pg-pics-grid">'
        . str_replace('class="pg-pic"', 'class="pg-pic is-menu"', $tile('icon-512.png', '', true))
        . $tile('person1.png', '<span class="pg-pic-mark pg-pic-mark-address"><i class="bi bi-link-45deg" aria-hidden="true"></i>' . h(lang('Address')) . '</span>')
        . '<div class="pg-pic is-gone"><span class="pg-pic-gone" aria-hidden="true"><i class="bi bi-image-alt"></i></span><span class="pg-pic-marks"><span class="pg-pic-mark pg-pic-mark-bad"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>' . h(lang('File is gone')) . '</span></span></div>'
        . '</div>'
        . '<div class="menu show pg-pics-menu pg-pics-menu-example mt-3" role="menu" aria-label="' . h(lang('Picture menu')) . '">'
        . '<div class="pg-pics-menu-head"><b>desk-lamp-side.jpg</b><small>' . h(str_replace(array('{w}', '{h}'), array('4000', '3000'), lang('{w} × {h} px'))) . ' · 2.8 MB · JPEG</small></div>'
        . '<button type="button" class="menu-item" role="menuitem"><i class="bi bi-star" aria-hidden="true"></i><span>' . h(lang('Make cover')) . '</span></button>'
        . '<button type="button" class="menu-item" role="menuitem"><i class="bi bi-eye" aria-hidden="true"></i><span>' . h(lang('View')) . '</span></button>'
        . '<button type="button" class="menu-item" role="menuitem"><i class="bi bi-card-text" aria-hidden="true"></i><span>' . h(lang('Alt text')) . '</span><span class="pg-pics-menu-note">' . h(lang('not yet')) . '</span></button>'
        . '<button type="button" class="menu-item" role="menuitem"><i class="bi bi-pencil" aria-hidden="true"></i><span>' . h(lang('Edit in Artifact Canvas')) . '</span></button>'
        . '<div class="menu-divider" role="separator"></div>'
        . '<button type="button" class="menu-item" role="menuitem"><i class="bi bi-lightning-charge" aria-hidden="true"></i><span>' . h(lang('Optimize')) . '</span><span class="pg-pics-menu-note">' . h(lang('not yet')) . '</span></button>'
        . '<button type="button" class="menu-item" role="menuitem"><i class="bi bi-arrows-angle-contract" aria-hidden="true"></i><span>' . h(str_replace('{px}', '2400', lang('Scale down to {px} px'))) . '</span></button>'
        . '<button type="button" class="menu-item" role="menuitem"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i><span>' . h(lang('Rotate left')) . '</span></button>'
        . '<button type="button" class="menu-item" role="menuitem"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i><span>' . h(lang('Rotate right')) . '</span></button>'
        . '<div class="menu-divider" role="separator"></div>'
        . '<button type="button" class="menu-item" role="menuitem"><i class="bi bi-arrow-left-right" aria-hidden="true"></i><span>' . h(lang('Replace…')) . '</span></button>'
        . '<button type="button" class="menu-item" role="menuitem"><i class="bi bi-folder2-open" aria-hidden="true"></i><span>' . h(lang('Show in File Manager')) . '</span></button>'
        . '<div class="menu-divider" role="separator"></div>'
        . '<button type="button" class="menu-item fg-emphasis-danger" role="menuitem"><i class="bi bi-x-lg" aria-hidden="true"></i><span>' . h(lang('Remove from product')) . '</span></button>'
        . '</div>'
        // The sheet its Alt text opens.
        . '<div class="menu show pg-pics-menu pg-pics-menu-example pg-pics-vsheet mt-3" role="group" aria-label="' . h(lang('Alt text')) . '">'
        . '<h5 class="pg-title-status pg-pics-vsheet-title">' . h(lang('Alt text')) . '</h5><p class="pg-pics-vsheet-sub">desk-lamp-side.jpg</p>'
        . '<textarea class="pg-input" rows="3" maxlength="255" aria-label="' . h(lang('Alt text')) . '"></textarea>'
        . '<p class="pg-field-help mb-0">' . h(lang('Says what the picture shows to people who cannot see it and to search engines.')) . '</p>'
        . '<div class="pg-pics-vsheet-foot"><button type="button" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Done')) . '</button></div>'
        . '</div></div>'
        . '<div class="pg-card pg-pics is-empty pg-look-pad mt-3">' . $head(0, '')
        . '<div class="pg-pics-empty"><span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><i class="bi bi-images"></i></span>'
        . '<div class="pg-pics-empty-title">' . h(lang('No pictures yet')) . '</div>'
        . '<div class="pg-pics-empty-text">' . h(lang('Drop photos here. The first one becomes the cover.')) . '</div>'
        . '<div class="pg-pics-empty-actions">' . $buttons('') . '</div></div>'
        . '</div>';

    return array(
        'id'      => 'pattern-picture-tiles',
        'title'   => lang('Picture tiles'),
        'classes' => array('.pg-pics', '.is-empty', '.pg-pics-head', '.pg-pics-count', '.pg-pics-head-add', '.pg-pics-grid', '.pg-pic', '.pg-pic-img', '.pg-pic-tools', '.pg-pic-tools-start', '.pg-pic-tools-end', '.pg-pic-tool', '.pg-pic-grip', '.pg-pic-remove', '.pg-pic-marks', '.pg-pic-mark', '.pg-pic-mark-warn', '.pg-pic-add', '.pg-pic-add-icon', '.pg-pics-foot', '.pg-pics-empty', '.pg-pic-busy', '.pg-pic-prog', '.pg-pic-fail', '.pg-pic-fail-close', '.pg-pics-foot-action', '.pg-pic-menu', '.is-menu', '.pg-pic-mark-bad', '.is-gone', '.pg-pic-gone', '.pg-pics-menu', '.pg-pics-menu-head', '.pg-pics-menu-note'),
        'html'    => $html
            . '<p class="pg-text-meta">' . h(lang('From the product screen\'s Pictures card: six tiles across, four from 992 px down, three on a phone; the first is the cover, two by two. The tools show on the tile pointed at or in focus, always on a touch screen; files dropped on the card upload.')) . '</p>'
            . '<p class="pg-text-meta">' . h(lang('A picture\'s menu opens from its three dots or a right click; its head says the file\'s size, weight and kind. On a phone it is a sheet from the foot of the screen with Move earlier and Move later.')) . '</p>',
    );
}


/**
 * The words of the danger row of the form patterns: what Delete does.
 *
 * @return string HTML
 */
function pg_look_examples_form_delete_text()
{
    return '<div class="flex-grow-1 min-w-0"><div class="pg-list-row-title">' . h(lang('Delete the application')) . '</div>'
        . '<div class="pg-text-meta">' . h(lang('Any integration using this key stops working immediately. This cannot be undone.')) . '</div></div>';
}

/**
 * The first tab of the form patterns, the drawer's and the window's: its
 * groups under their labels, Advanced folded, the danger group last.
 *
 * @param string $id the prefix of its field ids
 * @return string HTML
 */
function pg_look_examples_form_body($id)
{
    $advanced = '<div class="form-field"><label class="form-label pg-field-label" for="' . $id . '_rate">' . h(lang('Requests per minute')) . '</label>'
        . '<input type="number" class="form-control form-control-sm" id="' . $id . '_rate" min="1" max="6000">'
        . '<div class="form-text">' . h(lang('When an application asks for more than this in one minute, the rest of that minute is refused and it is told how long to wait.')) . '</div></div>';

    return ''
        . '<div class="pg-text-meta mb-2">' . h(lang('Details')) . '</div>'
        . '<div class="row g-5 mb-5">'
        . '<div class="col-12 sm:col-6 form-field"><label class="form-label pg-field-label" for="' . $id . '_name">' . h(lang('Application name')) . '</label>'
        . '<input type="text" class="form-control form-control-sm" id="' . $id . '_name" value="Trendyol sync"></div>'
        . '<div class="col-12 sm:col-6 form-field"><label class="form-label pg-field-label" for="' . $id . '_description">' . h(lang('Description')) . ' <span class="fg-2 fw-normal">' . h(lang('optional')) . '</span></label>'
        . '<input type="text" class="form-control form-control-sm" id="' . $id . '_description"></div>'
        . '</div>'
        . '<div class="pg-card-inner mb-5"><div class="pg-card-inner-row"><div class="flex-grow-1 min-w-0">'
        . '<label class="pg-list-row-title d-block" for="' . $id . '_status">' . h(lang('Active')) . '</label>'
        . '<div class="pg-text-meta">' . h(lang('Turning it off refuses the key at once; the settings stay.')) . '</div></div>'
        . '<input type="checkbox" class="pg-switch" id="' . $id . '_status" checked></div></div>'
        . '<div class="pg-text-meta mb-2">' . h(lang('Summary')) . '</div>'
        . '<div class="pg-card-inner mb-5"><div class="pg-card-inner-row flex-wrap">'
        . '<span class="pg-icon-tile pg-tone-blue" aria-hidden="true"><i class="bi bi-shield-check"></i></span>'
        . '<div class="flex-grow-1 min-w-0"><div class="pg-list-row-title">' . h(lang('Permissions')) . '</div>'
        . '<div class="pg-text-meta">' . h(lang(array('string' => '{var:1} of {var:2} chosen', 'vars' => array(12, 31)))) . '</div></div>'
        . '<button type="button" class="pg-button pg-button-ghost pg-button-sm ms-auto">' . h(lang('Go to permissions')) . '<i class="bi bi-chevron-right" aria-hidden="true"></i></button></div>'
        . pg_settings_fold_row(array(
            'key'  => str_replace('_', '-', $id) . '-advanced',
            'name' => lang('Advanced'),
            'icon' => 'bi-sliders',
            'tone' => 'pg-tone-gray',
            'line' => lang('IP list, end date and rate limit'),
            'pill' => null,
            'html' => $advanced,
        ), false)
        . '</div>'
        . '<div class="pg-text-meta fg-danger mb-2">' . h(lang('Danger')) . '</div>'
        . '<div class="pg-card-inner"><div class="pg-card-inner-row">' . pg_look_examples_form_delete_text()
        . '<button type="button" class="pg-button pg-button-danger pg-button-sm"><i class="bi bi-trash" aria-hidden="true"></i>' . h(lang('Delete')) . '</button></div></div>';
}

/**
 * The form drawer, for a form that stays in a drawer: the head with its tile,
 * kind line and state pill, the tabs as the segmented control, the body of
 * pg_look_examples_form_body(), the foot with Cancel and the one filled Save.
 * Under it the in-place confirm the danger button opens. Drawn in the standing
 * frame at the drawer's width, without the dialog.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_form_drawer_pattern($p)
{
    $tab = function ($label, $selected, $count = '') use ($p) {
        return '<button type="button" class="pg-seg-item' . ($selected ? ' active' : '') . '" role="tab" aria-selected="' . ($selected ? 'true' : 'false') . '"'
            . ($selected ? ' id="' . $p . '_look_form_tab" aria-controls="' . $p . '_look_form_pane"' : ' tabindex="-1"') . '>'
            . h($label) . (($count !== '') ? ' <span class="pg-seg-count">' . h($count) . '</span>' : '') . '</button>';
    };

    $drawer = '<div class="pg-card overflow-hidden d-flex flex-column" style="max-width:760px">'
        . '<div class="drawer-header p-5 pb-1 d-block"><div class="d-flex align-items-start gap-3">'
        . '<span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><i class="bi bi-key"></i></span>'
        . '<div class="flex-grow-1 min-w-0"><h5 class="drawer-title mb-0">Trendyol sync</h5>'
        . '<p class="small fg-2 mb-0 mt-1">' . h(lang('Integration')) . ' &middot; ' . h(lang('key and secret')) . ' &middot; ' . h(lang('Acts as:')) . ' <b>' . h(lang('the application itself')) . '</b></p></div>'
        . '<span class="pg-pill pg-tone-teal">' . h(lang('Active')) . '</span>'
        . '<button type="button" class="btn-close" aria-label="' . h(lang('Close')) . '"></button></div></div>'
        . '<div class="px-5 pt-3"><div class="pg-seg pg-list-seg" role="tablist">'
        . $tab(lang('Overview'), true) . $tab(lang('Connect'), false) . $tab(lang('Permissions'), false, '12') . $tab((lang(array('string' => 'Events (technical)', 'if_known' => true)) ?? lang('Events')), false) . $tab(lang('Logs'), false)
        . '</div></div>'
        . '<div class="drawer-body p-5" role="tabpanel" id="' . $p . '_look_form_pane" aria-labelledby="' . $p . '_look_form_tab">'
        . pg_look_examples_form_body($p . '_look_form')
        . '</div>'
        . '<div class="drawer-footer border-top p-5 d-flex align-items-center gap-3">'
        . '<a class="pg-text-meta fg-2 text-decoration-none" href="connections.php"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i>' . h(lang('For the services the site reaches: Connections')) . '</a>'
        . '<span class="flex-grow-1"></span>'
        . '<button type="button" class="pg-button pg-button-quiet">' . h(lang('Cancel')) . '</button>'
        . '<button type="button" class="pg-button pg-button-fill">' . h(lang('Save')) . '</button></div>'
        . '</div>';

    // The danger row once Delete is pressed: the button gives way to Cancel
    // and the danger button that does it, in the same row.
    $confirm = '<div class="pg-card-inner" style="max-width:760px"><div class="pg-card-inner-row">' . pg_look_examples_form_delete_text()
        . '<span class="text-nowrap"><button type="button" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Cancel')) . '</button>'
        . '<button type="button" class="pg-button pg-button-danger pg-button-sm ms-2">' . h(lang('Yes, delete')) . '</button></span></div></div>';

    return array(
        'id'      => 'pattern-form',
        'title'   => lang('Form drawer'),
        'phone'   => true,
        'classes' => array('drawer-header', '.pg-seg', '.pg-list-seg', '.pg-seg-item', '.pg-seg-count', 'role="tablist"', 'role="tab"', 'aria-selected="true"', 'role="tabpanel"', '.pg-pill', '.pg-text-meta', '.pg-field-label', '.pg-card-inner', '.pg-card-inner-row', '.pg-switch', '.pg-set-fold-item', '.pg-set-fold-head', '.pg-set-fold-body', '.pg-button-danger', 'drawer-footer', '.pg-button-quiet', '.pg-button-fill'),
        'html'    => '<div class="pg-look-stack">' . $drawer . $confirm . '</div>'
            . '<p class="pg-text-meta">' . h(lang('A form that stays in a drawer: tabs as the segmented control, the first tab\'s groups under their labels, Advanced folded, the danger group last; Cancel and the one filled Save in the foot. Delete asks in its own row. A confirm that names what goes with it is "Confirm with its effects".')) . '</p>',
    );
}

/**
 * "Form window": an application's form in a dialog, the drawer's body in a
 * wider frame. The tab whose fields differ from what is stored carries a dot,
 * the foot says the count before Cancel and the one filled Save.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_form_window_pattern($p)
{
    $tab = function ($label, $selected, $count = '', $unsaved = false) use ($p) {
        return '<button type="button" class="pg-seg-item' . ($selected ? ' active' : '') . '" role="tab" aria-selected="' . ($selected ? 'true' : 'false') . '"'
            . ($selected ? ' id="' . $p . '_look_window_tab" aria-controls="' . $p . '_look_window_pane"' : ' tabindex="-1"') . '>'
            . h($label) . (($count !== '') ? ' <span class="pg-seg-count">' . h($count) . '</span>' : '')
            . ($unsaved ? ' <span class="d-inline-block rounded-circle ms-1" style="width:.4375rem;height:.4375rem;background:var(--pg-accent)" title="' . h(lang('Unsaved changes')) . '"><span class="visually-hidden">' . h(lang('Unsaved changes')) . '</span></span>' : '')
            . '</button>';
    };

    $window = '<div class="pg-card overflow-hidden d-flex flex-column" style="max-width:980px">'
        . '<div class="dialog-header p-5 align-items-start gap-3">'
        . '<span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><i class="bi bi-key"></i></span>'
        . '<div class="flex-grow-1 min-w-0"><h5 class="dialog-title mb-0">Trendyol sync</h5>'
        . '<p class="small fg-2 mb-0 mt-1">' . h(lang('Integration')) . ' &middot; ' . h(lang('key and secret')) . ' &middot; ' . h(lang('Acts as:')) . ' <b>' . h(lang('the application itself')) . '</b></p></div>'
        . '<span class="pg-pill pg-tone-teal">' . h(lang('Active')) . '</span>'
        . '<button type="button" class="btn-close" aria-label="' . h(lang('Close')) . '"></button></div>'
        . '<div class="pg-sm-drawer-bar"><div class="pg-seg pg-list-seg" role="tablist">'
        . $tab(lang('General'), true, '', true) . $tab(lang('Permissions'), false, '12') . $tab((lang(array('string' => 'Events (technical)', 'if_known' => true)) ?? lang('Events')), false) . $tab(lang('Connect'), false) . $tab(lang('Logs'), false)
        . '</div></div>'
        . '<div class="dialog-body p-5" role="tabpanel" id="' . $p . '_look_window_pane" aria-labelledby="' . $p . '_look_window_tab">'
        . pg_look_examples_form_body($p . '_look_window')
        . '</div>'
        . '<div class="dialog-footer border-top p-5 d-flex align-items-center gap-3">'
        . '<span class="pg-text-meta me-auto">' . h(lang(array('string' => '{var:1} of {var:2} permissions', 'vars' => array(12, 31)))) . '</span>'
        . '<button type="button" class="pg-button pg-button-quiet">' . h(lang('Cancel')) . '</button>'
        . '<button type="button" class="pg-button pg-button-fill">' . h(lang('Save')) . '</button></div>'
        . '</div>';

    return array(
        'id'      => 'pattern-form-window',
        'title'   => lang('Form window'),
        'phone'   => true,
        'classes' => array('dialog-header', 'dialog-title', '.pg-sm-drawer-bar', '.pg-seg', '.pg-list-seg', '.pg-seg-item', '.pg-seg-count', 'role="tab"', 'role="tabpanel"', 'dialog-body', 'dialog-footer', '.pg-text-meta', '.pg-button-quiet', '.pg-button-fill'),
        'html'    => $window
            . '<p class="pg-text-meta">' . h(lang('From Application Access: a form with tabs in a window of 980 px, a full sheet on a phone. A tab with a change that is not saved carries a dot, and closing then asks once. A tab with nothing to save shows Close alone.')) . '</p>',
    );
}

/**
 * What a product attribute's screens draw (product_attribute_sample.php): its
 * options small, and the color field of an option's row.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array list of array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_attribute_patterns($p)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_sample.php');

    $option = function ($label, $color = '', $color2 = '') {
        return array('label' => $label, 'color' => $color, 'color2' => $color2);
    };

    $patterns = array();

    $patterns[] = array(
        'id'      => 'pattern-option-samples',
        'title'   => lang('Option samples'),
        'classes' => array('.pg-option-samples', '.pg-option-sample', '.pg-option-sample-color', '.pg-option-sample-button', '.pg-text-meta'),
        'html'    => '<div class="pg-look-stack">'
            . '<div>' . pg_product_attribute_samples(PG_ATTRIBUTE_KIND_COLOR, array($option(lang('Red'), 'D32F2F'), $option(lang('White'), 'FFFFFF'), $option((lang(array('string' => 'Black (colour)', 'if_known' => true)) ?? lang('Black')), '101010'), $option(lang('Black and white'), '101010', 'FFFFFF'), $option(lang('No color yet')), $option(lang('Blue'), '1565C0'))) . '</div>'
            . '<div>' . pg_product_attribute_samples(PG_ATTRIBUTE_KIND_BUTTON, array($option('S'), $option('M'), $option('L'))) . '</div>'
            . '</div><p class="pg-text-meta">' . h(lang('From All Product Attributes: the first options as the site draws them, then how many more. A swatch is its picture in a 24 px square; an option without its color or picture is a button with its label.')) . '</p>',
    );

    $patterns[] = array(
        'id'      => 'pattern-color-field',
        'title'   => lang('Color field'),
        'classes' => array('.pg-color-field', '.pg-color-box', '.pg-color-hex', '.pg-input'),
        'html'    => '<div class="pg-look-line">' . pg_product_attribute_color_field($p . '_look_color', lang('Color'), 'D32F2F') . pg_product_attribute_color_field($p . '_look_color_none', lang('Second color')) . '</div>'
            . '<p class="pg-text-meta">' . h(lang('The text box is the field and may be empty; the color box beside it only writes into it.')) . '</p>',
    );

    return $patterns;
}

/**
 * The patterns of the approved e-mail settings drawing
 * (docs/memory/plans/mail-settings-one/email-settings.html, boards A to E):
 * tabs with a state, value rows, choice cards, the step line, the provider
 * sign-in, the result line and the confirm with its effects; then the
 * switch rows of the Features settings board. 'phone' marks
 * the patterns the phone pane draws as well.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array list of array('id', 'title', 'classes', 'html', 'phone')
 */
function pg_look_examples_mail_patterns($p)
{
    $patterns = array();

    // (A, C) The category's two tabs, each saying its state in its pill.
    $tab = function ($label, $tone, $state, $selected) {
        return '<button type="button" class="pg-seg-item" role="tab" aria-selected="' . ($selected ? 'true' : 'false') . '">' . h($label)
            . ' <span class="pg-pill pg-tone-' . $tone . '" title="' . h($state) . '"><span>' . h($state) . '</span></span></button>';
    };
    $tabs = function ($items) {
        return '<div class="pg-seg pg-seg-tall" role="tablist" aria-label="' . h(lang('E-mail')) . '">' . implode('', $items) . '</div>';
    };

    $patterns[] = array(
        'id'      => 'pattern-tabs',
        'title'   => lang('Tabs with a state'),
        'classes' => array('.pg-seg', '.pg-seg-tall', '.pg-seg-item', 'role="tablist"', 'role="tab"', 'aria-selected="true"', '.pg-pill', '.pg-tone-teal', '.pg-tone-amber', '.pg-tone-gray'),
        'html'    => '<div class="pg-look-stack">'
            . '<div>' . $tabs(array($tab(lang('E-mail sending'), 'teal', lang('Ready'), true), $tab(lang('Mailboxes'), 'amber', lang('Sign-in needed'), false))) . '</div>'
            . '<div>' . $tabs(array($tab(lang('E-mail sending'), 'amber', lang('Check the domain'), false), $tab(lang('Mailboxes'), 'gray', lang('No box'), true))) . '</div>'
            . '</div><p class="pg-text-meta">' . h(lang('From Site Settings › E-mail: each tab says its state in its pill; under 576 px the pill is its dot and the word its title. The tab is kept in the address.')) . '</p>',
    );

    // (A) How e-mail leaves: a row a kind of mail, what happens today in one
    // sentence, Change at the row's end.
    $value = function ($tone, $icon, $name, $line) {
        return '<div class="pg-value-row">'
            . '<span class="pg-icon-tile pg-tone-' . $tone . '" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>'
            . '<span class="pg-value-row-text"><span class="pg-value-row-name">' . h($name) . '</span><span class="pg-value-row-line">' . h($line) . '</span></span>'
            . '<button type="button" class="pg-button pg-button-quiet pg-button-sm" aria-label="' . h(lang('Change') . ': ' . $name) . '">' . h(lang('Change')) . '</button>'
            . '</div>';
    };

    $patterns[] = array(
        'id'      => 'pattern-values',
        'title'   => lang('Value rows'),
        'classes' => array('.pg-card-inner', '.pg-value-row', '.pg-value-row-text', '.pg-value-row-name', '.pg-value-row-line', '.pg-icon-tile', '.pg-button-quiet', '.pg-button-sm', '.pg-field-help'),
        'html'    => '<div><div class="pg-card-inner">'
            . $value('blue', 'bi-envelope-check', lang('System e-mail'), lang(array('string' => 'Leaves through the Google account {var:1}.', 'vars' => array('info@example.com'))))
            . $value('violet', 'bi-megaphone', lang('Campaigns'), lang('Leaves the same way as system e-mail.'))
            . '</div><div class="pg-field-help">' . h(lang('System e-mail is order, form, password and notice mail; campaigns are bulk sends.')) . '</div></div>'
            . '<p class="pg-text-meta">' . h(lang('From Site Settings › E-mail › How e-mail leaves: the sentence says what happens today, whatever decides it.')) . '</p>',
    );

    // (B, D1, D2) The starting-point cards as a radio group: the chosen
    // card's ring and mark, a note at a card's end, and under the group only
    // the chosen card's fields.
    $choice = function ($name, $value, $tone, $icon, $title, $text, $note, $checked) use ($p) {
        $id = $p . '_look_' . $name . '_' . $value;

        return '<div class="form-field form-field-card">'
            . '<input class="radio" type="radio" name="' . $p . '_look_' . $name . '" value="' . h($value) . '" id="' . $id . '" aria-describedby="' . $id . '_help"' . ($checked ? ' checked' : '') . '>'
            . '<label class="pg-start-head" for="' . $id . '">'
            . (($icon !== '') ? '<span class="pg-icon-tile pg-tone-' . $tone . '" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>' : '')
            . '<strong>' . h($title) . '</strong><span class="pg-start-mark" aria-hidden="true"><i class="bi bi-check"></i></span></label>'
            . '<div class="form-text" id="' . $id . '_help">' . h($text) . (($note !== '') ? '<span class="d-block pg-start-note">' . h($note) . '</span>' : '') . '</div>'
            . '</div>';
    };

    $ways = '<fieldset><legend class="visually-hidden">' . h(lang('How should system e-mail leave?')) . '</legend><div class="pg-start pg-start-choice">'
        . $choice('way', 'google', 'blue', 'bi-google', lang('A Google account'), lang('Leaves from your Gmail or Google Workspace address.'), '', true)
        . $choice('way', 'microsoft', 'teal', 'bi-microsoft', lang('A Microsoft account'), lang('Leaves from your Microsoft 365 or Outlook address.'), '', false)
        . $choice('way', 'service', 'violet', 'bi-lightning-charge', lang('A sending service'), lang('With the key of a service such as Brevo, Mailgun or Amazon SES.'), '', false)
        . $choice('way', 'server', 'gray', 'bi-hdd-rack', lang('Your own mail server'), lang('With the server name, a user and a password.'), '', false)
        . '</div>'
        . '<div class="pg-group-label">' . h(lang('A Google account')) . '</div>'
        . '<label class="pg-field-label" for="' . $p . '_look_way_account">' . h(lang('Account')) . '</label>'
        . '<span class="pg-input"><select id="' . $p . '_look_way_account" aria-describedby="' . $p . '_look_way_account_help"><option>info@example.com</option></select><span class="pg-input-end">' . h(lang('Connected for a mailbox')) . '</span></span>'
        . '<div class="pg-field-help" id="' . $p . '_look_way_account_help">' . h(lang('One account reads and sends; no second connection.')) . '</div>'
        . '<div class="pg-look-line mt-4"><button type="button" class="pg-button pg-button-quiet"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Connect another Google account')) . '</button></div>'
        . '</fieldset>';

    $setup = '<fieldset><legend class="visually-hidden">' . h(lang('How should the mailbox sign in?')) . '</legend><div class="pg-start pg-start-choice">'
        . $choice('setup', 'oauth', '', '', lang('Set up Google sign-in'), lang('Once; its steps open in a drawer.'), lang('About 10 minutes'), true)
        . $choice('setup', 'password', '', '', lang('Use an app password'), lang('The password is written to the site.'), lang('2 minutes'), false)
        . '</div></fieldset>';

    $patterns[] = array(
        'id'      => 'pattern-choice',
        'title'   => lang('Choice cards'),
        'phone'   => true,
        'classes' => array('.pg-start', '.pg-start-choice', 'form-field-card', '.pg-start-head', '.pg-start-mark', '.pg-start-note', '.pg-icon-tile', '.pg-group-label', '.pg-field-label', '.pg-input', '.pg-input-end', '.pg-field-help', '.pg-button-quiet'),
        'html'    => '<div class="pg-look-stack">' . $ways . $setup . '</div>'
            . '<p class="pg-text-meta">' . h(lang('From Site Settings › E-mail › Change and Add a mailbox: two a row, one on a phone; under the group only the chosen card\'s fields.')) . '</p>',
    );

    // (D1 to D3) The sheet's step line in its three states.
    $steps = function ($current) {
        $names = array(1 => lang('Choose'), 2 => lang('Sign in'), 3 => lang('Details'));
        $html = '<ol class="stepper pg-steps" aria-label="' . h(lang('Add a mailbox')) . '">';

        foreach ($names as $number => $name) {
            $done = $number < $current;
            $html .= '<li class="stepper-item' . ($done ? ' is-done' : '') . '"' . (($number === $current) ? ' aria-current="step"' : '') . '>'
                . '<span class="pg-steps-name">' . h($name) . ($done ? '<span class="visually-hidden"> (' . h(lang('done')) . ')</span>' : '') . '</span></li>';
        }

        return $html . '</ol>';
    };

    $patterns[] = array(
        'id'      => 'pattern-stepline',
        'title'   => lang('Step line'),
        'phone'   => true,
        'classes' => array('stepper', '.pg-steps', 'stepper-item', 'aria-current="step"', '.is-done', '.pg-steps-name'),
        'html'    => '<div class="pg-look-stack">' . $steps(1) . $steps(2) . $steps(3) . '</div>'
            . '<p class="pg-text-meta">' . h(lang('From Add a mailbox: a number and a name a step, the current one filled, a finished one with the green check; on a phone the other steps keep their numbers.')) . '</p>',
    );

    // (D2) The providers' own buttons, their brand values in both themes.
    $google = '<svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true" focusable="false">'
        . '<path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>'
        . '<path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>'
        . '<path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>'
        . '<path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>'
        . '</svg>';
    $microsoft = '<svg width="21" height="21" viewBox="0 0 21 21" aria-hidden="true" focusable="false">'
        . '<rect x="1" y="1" width="9" height="9" fill="#f25022"/><rect x="11" y="1" width="9" height="9" fill="#7fba00"/>'
        . '<rect x="1" y="11" width="9" height="9" fill="#00a4ef"/><rect x="11" y="11" width="9" height="9" fill="#ffb900"/>'
        . '</svg>';

    $patterns[] = array(
        'id'      => 'pattern-signin',
        'title'   => lang('Provider sign-in'),
        'classes' => array('.pg-card-inner', '.pg-signin', '.pg-signin-google', '.pg-signin-microsoft', '.pg-group-label'),
        'html'    => '<div class="pg-look-stack">'
            . '<div class="pg-card-inner pg-signin"><button type="button" class="pg-signin-google">' . $google . h(lang('Sign in with Google')) . '</button>'
            . '<p>' . h(lang('Pinegrap reads and answers this mailbox. Your password is not written to the site.')) . '</p></div>'
            . '<div class="pg-group-label">' . h(lang('When Microsoft is chosen')) . '</div>'
            . '<div class="pg-card-inner pg-signin"><button type="button" class="pg-signin-microsoft">' . $microsoft . h(lang('Sign in with Microsoft')) . '</button></div>'
            . '</div><p class="pg-text-meta">' . h(lang('From Add a mailbox › Sign in: the provider\'s own button as its brand rules draw it, the same in both themes, and one line under it.')) . '</p>',
    );

    // (D3) The green line after a sign-in or a test.
    $patterns[] = array(
        'id'      => 'pattern-result',
        'title'   => lang('Result line'),
        'classes' => array('.pg-result', '.pg-result-title', '.pg-result-line', '.pg-icon-tile', '.pg-tone-teal', 'role="status"'),
        'html'    => '<div class="pg-result" role="status"><span class="pg-icon-tile pg-tone-teal" aria-hidden="true"><i class="bi bi-check-lg"></i></span>'
            . '<div><span class="pg-result-title">' . h(lang(array('string' => '{var:1} connected', 'vars' => array('info@example.com')))) . '</span>'
            . '<span class="pg-result-line">' . h(lang('Connection tested: the inbox is read.')) . '</span></div></div>'
            . '<p class="pg-text-meta">' . h(lang('From Add a mailbox › Details: what the sign-in or the test found, two lines at most.')) . '</p>',
    );

    // (E) The removal's dialog: every effect the removal has, read when it
    // opens; Cancel quiet, the danger button last.
    $effect = function ($kind, $icon, $text, $line) {
        return '<li class="pg-effect pg-effect-' . $kind . '"><i class="bi ' . $icon . '" aria-hidden="true"></i>'
            . '<div>' . h($text) . (($line !== '') ? '<span class="pg-effect-line">' . h($line) . '</span>' : '') . '</div></li>';
    };

    $patterns[] = array(
        'id'      => 'pattern-confirm',
        'title'   => lang('Confirm with its effects'),
        'classes' => array('role="dialog"', '.pg-card-sheet', '.pg-icon-tile-lg', '.pg-tone-rose', '.pg-card-sub', '.pg-card-inner', '.pg-effects', '.pg-effect', '.pg-effect-keep', '.pg-effect-go', '.pg-effect-info', '.pg-effect-line', '.pg-button-quiet', '.pg-button-danger'),
        'html'    => '<div class="pg-card pg-card-sheet overflow-hidden" role="dialog" aria-labelledby="' . $p . '_look_confirm_title" style="max-width:470px">'
            . '<div class="d-flex align-items-start gap-3 p-5 pb-0"><span class="pg-icon-tile pg-icon-tile-lg pg-tone-rose" aria-hidden="true"><i class="bi bi-trash3"></i></span>'
            . '<div class="min-w-0"><div class="pg-title-section" id="' . $p . '_look_confirm_title">' . h(lang(array('string' => 'Remove the {var:1} mailbox?', 'vars' => array(lang('Support'))))) . '</div>'
            . '<p class="pg-card-sub">info@example.com</p></div></div>'
            . '<div class="p-5"><ul class="pg-card-inner pg-effects">'
            . $effect('keep', 'bi-check-circle-fill', lang('The conversations stay'), lang(array('string' => 'The {var:1} conversations of the #{var:2} channel are not deleted.', 'vars' => array(214, 'support'))))
            . $effect('go', 'bi-x-circle-fill', lang('Reading stops'), lang('New e-mail no longer reaches the site.'))
            . $effect('go', 'bi-x-circle-fill', lang(array('string' => 'Its {var:1} rules are deleted', 'vars' => array(3))), '')
            . $effect('info', 'bi-info-circle-fill', lang('The Google account stays connected'), lang('System e-mail leaves through this account.'))
            . '</ul></div>'
            . '<div class="border-top p-5 d-flex justify-content-end gap-3"><button type="button" class="pg-button pg-button-quiet">' . h(lang('Cancel')) . '</button>'
            . '<button type="button" class="pg-button pg-button-danger">' . h(lang('Remove mailbox')) . '</button></div>'
            . '</div><p class="pg-text-meta">' . h(lang('From Mailboxes › Remove mailbox: what stays green, what goes rose, what stays connected blue; the counts are read when the dialog opens.')) . '</p>',
    );

    // The same confirm for a change that History can take back: the tile
    // blue and the button filled, not the danger button.
    $patterns[] = array(
        'id'      => 'pattern-confirm-go',
        'title'   => lang('Confirm with its effects, undone by History'),
        'classes' => array('role="dialog"', '.pg-card-sheet', '.pg-icon-tile-lg', '.pg-tone-blue', '.pg-card-sub', '.pg-card-inner', '.pg-effects', '.pg-effect-keep', '.pg-effect-info', '.pg-effect-go', '.pg-effect-line', '.pg-button-quiet', '.pg-button-fill'),
        'html'    => '<div class="pg-card pg-card-sheet overflow-hidden" role="dialog" aria-labelledby="' . $p . '_look_confirm_go_title" style="max-width:470px">'
            . '<div class="d-flex align-items-start gap-3 p-5 pb-0"><span class="pg-icon-tile pg-icon-tile-lg pg-tone-blue" aria-hidden="true"><i class="bi bi-arrow-repeat"></i></span>'
            . '<div class="min-w-0"><div class="pg-title-section" id="' . $p . '_look_confirm_go_title">' . h(lang(array('string' => 'Build “{var:1}” again?', 'vars' => array('Page 7')))) . '</div>'
            . '<p class="pg-card-sub">' . h(lang('The sketch changed since the page was built.')) . '</p></div></div>'
            . '<div class="p-5"><ul class="pg-card-inner pg-effects">'
            . $effect('keep', 'bi-check-circle-fill', lang(array('string' => '{var:1} sections stay as they are', 'vars' => array(5))), 'Header, Intro, Cards, Blog list, Footer')
            . $effect('info', 'bi-info-circle-fill', lang(array('string' => '{var:1} is built again', 'vars' => array(lang('Features')))), lang(array('string' => 'It has {var:1} columns now and was not edited.', 'vars' => array(4))))
            . $effect('go', 'bi-x-circle-fill', lang(array('string' => '{var:1} is removed', 'vars' => array(lang('Text')))), lang('Its box was deleted in the sketch; what was written in it goes with it.'))
            . '</ul></div>'
            . '<div class="border-top p-5 d-flex align-items-center justify-content-end gap-3"><span class="pg-text-meta me-auto">' . h(lang('History keeps the page as it is now.')) . '</span>'
            . '<button type="button" class="pg-button pg-button-quiet">' . h(lang('Cancel')) . '</button>'
            . '<button type="button" class="pg-button pg-button-fill">' . h(lang('Build again')) . '</button></div>'
            . '</div><p class="pg-text-meta">' . h(lang('From the Sketch tool › Build again: History takes the change back, so the tile is blue and the button filled; rose and the danger button stay for what cannot be undone.')) . '</p>',
    );

    // The Features settings board (plans/features-switchboard-design.md):
    // a module a row, the switch at its end, its name the switch's label and
    // its line the switch's description. Settings opens the module's folded
    // row and shows whether the module is on or off; a module with its own
    // category has a state pill and Open instead of a switch.
    $switch_row = function ($key, $tone, $icon, $name, $line, $end, $state = '') use ($p) {
        $id = $p . '_look_switch_' . $key;

        if ($end === 'open') {
            $control = '<span class="pg-pill pg-tone-' . (($state === 'on') ? 'teal' : 'gray') . '">' . h(($state === 'on') ? lang('On') : lang('Off')) . '</span>'
                . '<button type="button" class="pg-button pg-button-quiet pg-button-sm" aria-label="' . h(lang('Open it') . ': ' . $name) . '">' . h(lang('Open it')) . '<i class="bi bi-arrow-right" aria-hidden="true"></i></button>';
        } else {
            $control = (($end === 'settings') ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm" aria-label="' . h(lang('Settings') . ': ' . $name) . '">' . h(lang('Settings')) . '</button>' : '')
                . '<input type="checkbox" class="pg-switch" id="' . $id . '" aria-describedby="' . $id . '_line"' . (($state !== 'off') ? ' checked' : '') . (($state === 'locked') ? ' disabled' : '') . '>';
        }

        $name_html = ($end === 'open')
            ? '<span class="pg-set-fold-name">' . h($name) . '</span>'
            : '<label class="pg-set-fold-name" for="' . $id . '">' . h($name) . '</label>';

        return '<div class="pg-set-switch-row' . ((($end === 'open') && ($state !== 'on')) ? ' is-off' : '') . (($state === 'locked') ? ' is-locked' : '') . '">'
            . '<span class="pg-icon-tile pg-icon-tile-lg pg-tone-' . $tone . '" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>'
            . '<span class="pg-set-fold-text">' . $name_html . '<span class="pg-set-fold-line" id="' . $id . '_line">' . h($line) . '</span></span>'
            . $control . '</div>';
    };

    $patterns[] = array(
        'id'      => 'pattern-switch',
        'title'   => lang('Switch rows'),
        'classes' => array('.pg-group-label', '.pg-group-label-count', '.pg-set-fold', '.pg-set-switch-row', '.is-off', '.is-locked', '.pg-set-fold-text', '.pg-set-fold-name', '.pg-set-fold-line', '.pg-icon-tile-lg', '.pg-switch', '.pg-pill', '.pg-button-quiet', '.pg-button-sm'),
        'html'    => '<div><div class="pg-group-label mb-2">' . h(lang('Modules')) . '<span class="pg-group-label-count">' . h(lang(array('string' => '{var:1} / {var:2} on', 'vars' => array(9, 12)))) . '</span></div>'
            . '<div class="pg-set-fold">'
            . $switch_row('forms', 'blue', 'bi-ui-checks', lang('Forms'), lang('Adds forms to pages; the submissions gather in the panel.'), 'switch')
            . $switch_row('calendars', 'teal', 'bi-calendar3', lang('Calendars'), lang('Event calendars and booking pages.'), 'switch')
            . $switch_row('courses', 'amber', 'bi-mortarboard', lang('Courses'), lang('Lessons, exams and certificates.'), 'settings')
            . $switch_row('ads', 'blue', 'bi-megaphone', lang('Ads'), lang('Off: ad areas do not show on pages or in the menu.'), 'switch', 'off')
            . $switch_row('share', 'violet', 'bi-share', lang('Social sharing'), lang('Adds share buttons to pages.'), 'settings')
            . $switch_row('commerce', 'teal', 'bi-bag', lang('Commerce'), lang('Products, cart and orders. Opens in its own category.'), 'open', 'on')
            . $switch_row('accounting', 'amber', 'bi-receipt', lang('Accounting'), lang('Invoices, accounts and e-documents. Opens in its own category.'), 'open', 'off')
            . $switch_row('approval', 'gray', 'bi-check2-square', lang('Content approval'), lang('Only an administrator can change this.'), 'switch', 'locked')
            . '</div></div>'
            . '<p class="pg-text-meta">' . h(lang('From Site Settings › Features: a module a row with its switch at the end; Settings opens its folded row, on or off; a module with its own category shows its state and Open.')) . '</p>',
    );

    return $patterns;
}


/**
 * The Workspace's conversation timeline as a still pattern: the well of a
 * channel's tabs row and the card of one message.
 *
 * @return array{id: string, title: string, classes: string[], html: string}
 */
function pg_look_examples_timeline_pattern()
{
    // The Workspace's conversation timeline, still: three days in the well
    // (a hairline and a date each, a run a bar of its writers' turns, the
    // decision a diamond, the part on the screen an accent line) and the
    // card of one message under it.
    $turns = array(
        array(6, 12, 0, 'first'), array(19, 7, 1, 'last'),
        array(43, 18, 0, 'first'), array(62, 7, 1, 'decision'), array(70, 11, 0, 'last'), array(101, 10, 3, 'both'),
        array(120, 6, 1, 'first'), array(127, 14, 0, 'last'),
        array(158, 12, 0, 'first'), array(171, 9, 2, ''), array(181, 16, 1, 'last'), array(211, 10, 0, 'first'), array(222, 8, 3, 'last'),
    );
    $strip = '';

    foreach ($turns as $turn) {
        $ends = ($turn[3] === 'both') ? ' is-first is-last' : (in_array($turn[3], array('first', 'last'), true) ? ' is-' . $turn[3] : '');
        $strip .= '<div class="ws-ctl-turn' . $ends . '" data-tone="' . $turn[2] . '"' . (($turn[3] === 'decision') ? ' data-mark="decision"' : '') . ' style="left:' . $turn[0] . 'px;width:' . $turn[1] . 'px"></div>';
    }

    $tool_row = function ($tone, $icon, $kind, $name, $result) {
        return '<button type="button" class="ws-ctl-row"><span class="pg-icon-tile pg-tone-' . $tone . '"><i class="bi ' . $icon . '" aria-hidden="true"></i></span>'
            . '<em class="ws-ctl-row-kind">' . h($kind) . '</em><span class="ws-ctl-row-name">' . h($name) . '</span>'
            . (($result !== '') ? '<small class="ws-ctl-row-result pg-tabular">' . h($result) . '</small>' : '')
            . '<i class="bi bi-chevron-right ws-ctl-row-go" aria-hidden="true"></i></button>';
    };

    return array(
        'id'      => 'pattern-timeline',
        'title'   => lang('Conversation timeline'),
        'classes' => array('.ws-ctl', '.ws-ctl-bar', '.ws-ctl-port', '.ws-ctl-track', '.ws-ctl-day', '.ws-ctl-date', '.is-now', '.ws-ctl-turn', '.is-first', '.is-last', 'data-mark="decision"', '.ws-ctl-here', '.ws-ctl-zoom', '.pg-icon-button-sm', '.ws-ctl-card', '.ws-ctl-card-head', '.pg-initials', '.ws-ctl-card-name', '.ws-ctl-card-time', '.ws-ctl-card-text', '.ws-ctl-card-mark', '.ws-ctl-rows', '.ws-ctl-row', '.ws-ctl-row-kind', '.ws-ctl-row-name', '.ws-ctl-row-result', '.ws-ctl-row-go', '.ws-ctl-card-foot', '.ws-ctl-card-wait', '.ws-ctl-card-go'),
        'html'    => '<div class="pg-look-stack">'
            . '<div class="ws-ctl d-flex"><div class="ws-ctl-bar"><div class="ws-ctl-port">'
            . '<div class="ws-ctl-track" role="slider" tabindex="0" aria-label="' . h(lang('Conversation timeline')) . '" aria-orientation="horizontal" aria-valuemin="1" aria-valuemax="13" aria-valuenow="13" style="width:238px">'
            . '<span class="ws-ctl-date" style="left:6px">19</span>'
            . '<div class="ws-ctl-day" style="left:34px"></div><span class="ws-ctl-date" style="left:43px">' . h(lang('Yesterday')) . '</span>'
            . '<div class="ws-ctl-day" style="left:149px"></div><span class="ws-ctl-date is-now" style="left:158px">' . h(lang('Today')) . '</span>'
            . $strip
            . '<div class="ws-ctl-here" style="left:158px;width:72px"></div>'
            . '</div></div><div class="ws-ctl-zoom">'
            . '<button type="button" class="pg-icon-button pg-icon-button-sm" title="' . h(lang('Zoom out (-, or Ctrl and the wheel)')) . '" aria-label="' . h(lang('Zoom out (-, or Ctrl and the wheel)')) . '"><i class="bi bi-zoom-out" aria-hidden="true"></i></button>'
            . '<button type="button" class="pg-icon-button pg-icon-button-sm" title="' . h(lang('Zoom in (+, or Ctrl and the wheel)')) . '" aria-label="' . h(lang('Zoom in (+, or Ctrl and the wheel)')) . '" disabled><i class="bi bi-zoom-in" aria-hidden="true"></i></button>'
            . '</div></div></div>'
            . '<div class="ws-ctl-card" data-tone="1">'
            . '<div class="ws-ctl-card-head"><span class="pg-initials">AD</span><span class="ws-ctl-card-name">Ayşe Demir</span><span class="ws-ctl-card-time pg-tabular">' . h(lang(array('string' => 'Yesterday {var:1}', 'vars' => array('16:40')))) . '</span></div>'
            . '<p class="ws-ctl-card-text">' . h(lang('The new prices start on Monday; the list and the task are below.')) . '</p>'
            . '<div class="ws-ctl-card-mark"><span class="pg-icon-tile pg-tone-amber"><i class="bi bi-bookmark-check" aria-hidden="true"></i></span><span>' . h(lang('Decision') . ' · ' . lang(array('string' => 'marked by {var:1}', 'vars' => array('Deniz Kaya')))) . '</span></div>'
            . '<div class="ws-ctl-rows">'
            . $tool_row('gray', 'bi-file-earmark', lang('File'), 'price-list.xlsx', '')
            . $tool_row('blue', 'bi-check2-square', lang('Task'), lang('Update the shop\'s prices'), '')
            . $tool_row('blue', 'bi-bar-chart', lang('Poll'), lang('Which day do we tell the customers?'), '4 / 6')
            . '</div>'
            . '<div class="ws-ctl-card-foot"><span class="ws-ctl-card-wait">' . h(lang(array('string' => '{var:1} after the message before', 'vars' => array(lang(array('string' => '{var:1} h {var:2} min', 'vars' => array(2, 14))))))) . '</span>'
            . '<button type="button" class="ws-ctl-card-go">' . h(lang('Open the message')) . '</button></div>'
            . '</div></div>'
            . '<p class="pg-text-meta">' . h(lang('From the Workspace: at the end of a channel\'s tabs, a day a column, a run of messages one bar, a writer a colour; pointing at a bar shows the card of its message, whose rows open what it carries.')) . '</p>',
    );
}

/**
 * A Workspace channel's bar, still: the tabs with the four status chips at
 * the row's end, the one panel the chips open, the catch-up chip pressed
 * (drawBar() in workspace.js), and the news pill that floats over the
 * conversation (drawNews()).
 *
 * @return array{id: string, title: string, classes: string[], html: string}
 */
function pg_look_examples_channel_bar_pattern()
{
    $icon = function ($name) {
        return '<i class="bi ' . $name . '" aria-hidden="true"></i>';
    };
    $chip = function ($name, $sentence, $inner, $classes = '', $open = false) use ($icon) {
        return '<button type="button" class="ws-chbar-chip' . $classes . '" aria-haspopup="dialog" aria-expanded="' . ($open ? 'true' : 'false') . '" title="' . h($sentence) . '" aria-label="' . h($sentence) . '">' . $icon($name) . $inner . '</button>';
    };
    $button = function ($name, $label, $rank = 'quiet') use ($icon) {
        return '<button type="button" class="pg-button pg-button-sm pg-button-' . $rank . '">' . (($name !== '') ? $icon($name) : '') . h($label) . '</button>';
    };
    $part = function ($name, $tone, $title, $line, $rest) use ($icon) {
        return '<section class="ws-chbar-part ' . $tone . '"><span class="pg-icon-tile" aria-hidden="true">' . $icon($name) . '</span><div class="ws-chbar-part-body">'
            . '<h6 class="ws-chbar-part-title">' . h($title) . '</h6><div class="ws-chbar-part-line">' . $line . '</div>' . $rest . '</div></section>';
    };
    $news = lang(array('string' => '{var:1} new messages', 'vars' => 14));
    $shared = lang(array('string' => 'This channel is shared outside the team: {var:1}. They read everything written in the conversation.', 'vars' => 'Deniz Kaya'));
    $open = lang(array('string' => '{var:1} open items', 'vars' => 2)) . ' · ' . lang('one waits for you');

    return array(
        'id'      => 'pattern-channel-bar',
        'title'   => lang('Channel bar'),
        'classes' => array('.ws-channel-card', '.ws-tabs', '.pg-seg', '.pg-seg-item', '.ws-chbar-chips', '.ws-chbar-chip', '.ws-chbar-amber', '.ws-chbar-count', '.ws-chbar-word', '.ws-chbar-at', '.ws-chbar-panel', '.ws-chbar-part', '.ws-chbar-part-body', '.ws-chbar-part-title', '.ws-chbar-part-line', '.ws-chbar-acts', '.ws-chbar-items', '.ws-chbar-item', '.ws-chbar-item-text', '.ws-chbar-item-words', '.ws-news', '.ws-news-pill', '.ws-news-go', '.ws-news-by', '.ws-news-name', '.ws-news-wide', '.ws-news-narrow'),
        'html'    => '<div class="pg-look-stack"><div class="ws-channel-card pg-round m-0">'
            . '<div class="ws-tabs pg-seg"><span class="pg-seg-item active" aria-current="true">' . h(lang('Messages')) . '</span><span class="pg-seg-item">' . h(lang('Files')) . '</span></div>'
            . '<div class="ws-chbar-chips">'
            . $chip('bi-eye', $shared, '<span class="ws-chbar-word">' . h(lang('Shared outside')) . '</span>', ' ws-chbar-amber')
            . $chip('bi-clock', lang('While you were away') . ': ' . $news, '<b class="ws-chbar-count">14</b><span class="ws-chbar-at">@</span>', '', true)
            . $chip('bi-pin-angle', lang('Pinned message'), '<b class="ws-chbar-count">1</b>')
            . $chip('bi-list-check', lang('Waiting for you') . ': ' . $open, '<b class="ws-chbar-count">1</b>', ' ws-chbar-amber')
            . '</div>'
            . '<div class="ws-chbar-panel ws-chbar-parts pg-look-chbar-panel">'
            . $part('bi-clock', 'pg-tone-gray', lang('While you were away'), h($news . ' · ' . lang('a mention')),
                '<div class="ws-chbar-acts">' . $button('bi-stars', lang('Sum up what I missed'), 'fill') . $button('bi-at', lang('Go to where you were mentioned')) . $button('bi-check2', lang('Done')) . '</div>')
            . $part('bi-list-check', 'pg-tone-amber', lang('Waiting for you'), h($open),
                '<ul class="ws-chbar-items"><li class="ws-chbar-item"><div class="ws-chbar-item-text"><div class="ws-chbar-item-words"><b>' . h(lang('Poll')) . ':</b> ' . h(lang('Which day do we tell the customers?')) . '</div><span class="pg-pill pg-tone-amber">' . h(lang('Waiting for you')) . '</span></div>' . $button('', lang('Go')) . '</li></ul>')
            . $part('bi-eye', 'pg-tone-amber', lang('Shared outside'), h($shared), '<div class="ws-chbar-acts">' . $button('bi-gear', lang('Manage')) . '</div>')
            . '</div></div>'
            . '<div class="ws-news pg-look-news"><div class="ws-news-pill pg-round" role="group" aria-label="' . h(lang('While you were away')) . '">'
            . '<button type="button" class="ws-news-go" title="' . h(lang('Go to where you were mentioned')) . '">' . $icon('bi-arrow-up') . '<b class="ws-news-wide">' . h($news) . '</b><b class="ws-news-narrow">' . h(lang(array('string' => '{var:1} new', 'vars' => 14))) . '</b>'
            . '<span class="ws-news-by ws-news-wide"><span>· </span><bdi class="ws-news-name">' . h(lang(array('string' => '{var:1} mentioned you', 'vars' => 'Deniz Kaya'))) . '</bdi></span><span class="ws-chbar-at ws-news-narrow">@</span></button>'
            . '<button type="button" class="pg-button pg-button-sm pg-button-fill">' . $icon('bi-stars') . '<span class="ws-news-wide">' . h(lang('Sum up what I missed')) . '</span><span class="ws-news-narrow">' . h(lang('Summarize')) . '</span></button>'
            . '<button type="button" class="pg-icon-button pg-icon-button-sm" aria-label="' . h(lang('Close')) . '" title="' . h(lang('Close')) . '">' . $icon('bi-x-lg') . '</button></div></div>'
            . '<p class="pg-text-meta">' . h(lang('From a Workspace channel: a chip only while it has something to say, amber only when something needs the reader. Every chip opens the one panel, its own part first; on a phone the panel is a sheet from the bottom.')) . ' ' . h(lang('News is a pill that floats at the top of the conversation and moves no message.')) . '</p></div>',
    );
}

/**
 * An asking card with the one field a card may have (pgAssistantAsk's field):
 * an agent asks for a push door, its address refused the token.
 *
 * @return array
 */
function pg_look_examples_door_card_pattern()
{
    // Drawn once a pane: its ids stay apart.
    static $drawn = 0;
    $id = 'pg_look_door_' . (++$drawn);
    $row = function ($label, $value) {
        return '<div class="pg-assistant-card-row"><span class="pg-assistant-card-label">' . h($label) . ': </span>' . $value . '</div>';
    };

    return array(
        'id'      => 'pattern-door-card',
        'title'   => lang('Card with a field'),
        'classes' => array('.pg-assistant-card-field', '.ws-door-asks', '.ws-door-host'),
        'html'    => '<div class="ws-door-asks"><div class="pg-card-inner pg-assistant-card"><div class="pg-assistant-card-title"><i class="bi bi-door-open" aria-hidden="true"></i><span>'
            . h(lang(array('string' => '{var:1} asks for a push door', 'vars' => lang('Shipping agent')))) . '</span></div>'
            . '<p class="pg-assistant-card-does">' . h(lang('It will be woken at this address. The token is your Claude routine\'s own: the agent never sees it.')) . '</p>'
            . $row(lang('Address'), '<strong class="ws-door-host">agent.example.com</strong><span class="ws-door-path">/fire</span>')
            . $row(lang('Reason'), '<span>' . h(lang('A parcel that waits for the morning leaves a day late.')) . '</span>')
            . '<div class="pg-assistant-card-field"><label class="pg-field-label" for="' . $id . '">' . h(lang('Token')) . '</label>'
            . '<input type="password" class="pg-input" id="' . $id . '" autocomplete="new-password" aria-invalid="true" aria-describedby="' . $id . '_error ' . $id . '_help">'
            . '<div class="pg-field-help" id="' . $id . '_help">' . h(lang('Saving wakes the routine once to try the address.')) . '</div>'
            . '<div class="pg-field-help pg-field-error" id="' . $id . '_error">' . h(lang('Enter the routine\'s token.')) . '</div></div>'
            . '<div class="pg-assistant-card-foot"><button type="button" class="pg-button pg-button-sm pg-button-fill">' . h(lang('Save')) . '</button>'
            . '<button type="button" class="pg-button pg-button-sm pg-button-ghost pg-assistant-card-dismiss">' . h(lang('Dismiss')) . '</button></div></div></div>',
    );
}

/**
 * The agent questions that wait for the reader, still: the card in front
 * over the layers of three more, the stack folded to its line, the card as a
 * phone's sheet holds it, and the line an answer leaves in the conversation, closed and opened (drawQuestions()
 * and answerLineNode() in workspace.js).
 *
 * @return array{id: string, title: string, classes: string[], html: string}
 */
function pg_look_examples_question_stack_pattern()
{
    $icon = function ($name) {
        return '<i class="bi ' . $name . '" aria-hidden="true"></i>';
    };
    $tool = function ($name, $label, $off = false) use ($icon) {
        return '<button type="button" class="pg-icon-button pg-icon-button-sm" title="' . h($label) . '" aria-label="' . h($label) . '"' . ($off ? ' disabled' : '') . '>' . $icon($name) . '</button>';
    };
    $waits = function ($words) {
        return '<span class="pg-pill pg-tone-amber">' . h($words) . '</span>';
    };
    $option = function ($number, $label, $description, $recommended = false) {
        return '<div class="ws-poll-option ws-qs-row"><button type="button" class="ws-qs-mark" aria-label="' . h($label) . '">' . (int) $number . '</button>'
            . '<span class="ws-poll-text"><span class="ws-poll-line"><span class="ws-poll-label">' . h($label) . '</span>'
            . ($recommended ? '<span class="pg-pill pg-tone-blue">' . h(lang('Recommended')) . '</span>' : '') . '</span>'
            . '<span class="ws-poll-desc">' . h($description) . '</span></span></div>';
    };
    $question = lang('Which courier takes the parcels to the islands?');
    $answer = lang('The one with a boat every day');
    $why = lang('It costs more and arrives two days earlier.');
    $agent = lang('Shipping agent');
    $tile = '<span class="ws-card-tile">' . $icon('bi-robot') . '</span>';
    $line = function ($open) use ($icon, $question, $answer, $why, $agent) {
        return '<div class="ws-answered' . ($open ? ' ws-answered-on' : '') . '"><div class="ws-answered-line"><button type="button" class="ws-answered-go" title="' . h(lang('Go to the question')) . '">'
            . '<span class="ws-answered-mark">' . $icon('bi-check-lg') . '</span><span class="ws-answered-who">' . h(lang(array('string' => '{var:1} answered', 'vars' => 'Ayşe Demir'))) . '</span>'
            . '<span class="ws-answered-question">' . h($question) . '</span><span class="ws-answered-answer">' . h($answer) . '</span></button>'
            . '<button type="button" class="pg-icon-button pg-icon-button-sm ws-answered-open" aria-expanded="' . ($open ? 'true' : 'false') . '" title="' . h(lang('Show the question and the answer')) . '" aria-label="' . h(lang('Show the question and the answer')) . '">' . $icon('bi-chevron-down') . '</button></div>'
            . ($open ? '<div class="ws-answered-body"><div class="ws-answered-whole">' . h($question) . '</div>'
                . '<div class="ws-poll-answer">' . $icon('bi-check-lg') . '<span class="ws-poll-text"><span class="ws-poll-label">' . h($answer) . '</span><span class="ws-poll-desc">' . h($why) . '</span></span></div>'
                . '<div class="ws-answered-foot"><span>' . h(lang(array('string' => '{var:1} asked', 'vars' => $agent)) . ' · 10:24 · ' . lang('The answer cannot be changed.')) . '</span>'
                . '<button type="button" class="pg-button pg-button-ghost pg-button-sm">' . h(lang('Open in the conversation')) . '</button></div></div>' : '') . '</div>';
    };

    return array(
        'id'      => 'pattern-question-stack',
        'title'   => lang('Question stack'),
        'classes' => array('.ws-qs', '.ws-qs-layer', '.ws-qs-card', '.ws-qs-pager', '.ws-qs-words', '.ws-qs-row', '.ws-qs-mark', '.ws-qs-send', '.ws-qs-foot', '.ws-qs-fold', '.ws-qs-sheet', '.ws-answered', '.ws-answered-body'),
        'html'    => '<div class="d-grid gap-5"><div class="ws-qs-host"><div class="ws-qs" style="--ws-qs-n:4">'
            . '<div class="ws-qs-layer" style="--ws-qs-k:3"></div><div class="ws-qs-layer" style="--ws-qs-k:2"></div><div class="ws-qs-layer" style="--ws-qs-k:1"></div>'
            . '<div class="ws-qs-card"><div class="ws-card-head">' . $tile . '<div class="ws-card-heading"><div class="ws-card-title">' . h(lang('Agent question')) . $waits(lang('Waiting for you')) . '</div>'
            . '<div class="ws-card-sub"><span>' . h(lang(array('string' => '{var:1} asks you', 'vars' => $agent))) . '</span><span>10:20</span></div></div>'
            . '<div class="ws-qs-pager">' . $tool('bi-chevron-left', lang('Previous question'), true) . '<span class="ws-qs-place">1 / 6</span>' . $tool('bi-chevron-right', lang('Next question')) . '</div>' . $tool('bi-chevron-down', lang('Fold the questions')) . '</div>'
            . '<div class="ws-qs-asks"><div class="ws-qs-words">' . h($question) . '</div></div>'
            . '<div class="ws-poll-options ws-qs-rows">' . $option(1, $answer, $why, true) . $option(2, lang('The one we use on the mainland'), lang('One contract; the islands wait for the weekly ship.')) . '</div>'
            . '<div class="ws-qs-send"><textarea class="pg-input pg-input-sm ws-words" rows="1" maxlength="255" placeholder="' . h(lang('Write your own answer')) . '" aria-label="' . h(lang('Write your own answer')) . '"></textarea><button type="button" class="pg-button pg-button-fill pg-button-sm">' . h(lang('Send')) . '</button></div>'
            . '<div class="ws-card-foot ws-qs-foot"><span class="ws-card-count">' . h(lang(array('string' => 'Only {var:1} can answer.', 'vars' => 'Ayşe Demir'))) . '</span><button type="button" class="pg-button pg-button-ghost pg-button-sm ws-card-push">' . h(lang('Open in the conversation')) . '</button></div></div></div></div>'
            . '<div class="ws-qs-host"><div class="ws-qs"><button type="button" class="ws-qs-fold" aria-expanded="false" title="' . h(lang('Open the questions')) . '">' . $tile . '<span class="ws-qs-fold-title">' . h(lang('Agent questions')) . '</span>' . $waits(lang(array('string' => '{var:1} questions wait for you', 'vars' => 6))) . $icon('bi-chevron-up') . '</button></div></div>'
            . '<div class="ws-qs-sheet" style="max-width:22rem"><div class="ws-qs" style="--ws-qs-n:2"><div class="ws-qs-layer" style="--ws-qs-k:1"></div>'
            . '<div class="ws-qs-card"><div class="ws-card-head">' . $tile . '<div class="ws-card-heading"><div class="ws-card-title"><span class="visually-hidden">' . h(lang('Agent question')) . '</span>' . $waits(lang('Waiting for you')) . '</div>'
            . '<div class="ws-card-sub"><span>' . h(lang(array('string' => '{var:1} asks you', 'vars' => $agent))) . '</span><span>10:20</span></div></div>'
            . '<div class="ws-qs-pager">' . $tool('bi-chevron-left', lang('Previous question'), true) . '<span class="ws-qs-place">1 / 2</span>' . $tool('bi-chevron-right', lang('Next question')) . '</div>' . $tool('bi-chevron-down', lang('Fold the questions')) . '</div>'
            . '<div class="ws-qs-asks"><div class="ws-qs-words">' . h($question) . '</div></div>'
            . '<div class="ws-poll-options ws-qs-rows">' . $option(1, $answer, $why, true) . $option(2, lang('The one we use on the mainland'), lang('One contract; the islands wait for the weekly ship.')) . '</div>'
            . '<div class="ws-card-foot ws-qs-foot"><span class="ws-card-count">' . h(lang('The option you choose is the answer.')) . '</span><button type="button" class="pg-button pg-button-ghost pg-button-sm ws-card-push">' . h(lang('Open in the conversation')) . '</button></div></div></div></div>'
            . '<div>' . $line(false) . $line(true) . '</div>'
            . '<p class="pg-text-meta">' . h(lang('From a Workspace channel: what an agent asks the reader stands over the message box, the oldest question in front and a thin layer for each further one, four in all at most. An answer leaves the stack and falls into the conversation as a line.')) . '</p></div>',
    );
}

/**
 * The rows of the Workspace list in the main menu (workspace_side.js, board
 * L3 of plans/workspace-interface), live: pointing at a pinnable row shows
 * its pin and menu in the place of its marks.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array{id: string, title: string, classes: string[], html: string}
 */
function pg_look_examples_ws_list_row_pattern($p)
{
    $tile = function ($icon) {
        return '<span class="pg-icon-tile ws-side-ch-tile ws-ch-icon" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>';
    };
    $row = function ($name, $hex, $icon, $classes, $marks, $tools) use ($tile) {
        return '<a href="#" class="ws-channel-link' . $classes . ($tools ? ' ws-side-has-tools' : '') . '"'
            . (($hex !== '') ? ' style="--ws-ch:' . $hex . '" data-ws-colored="1"' : '') . '>'
            . $tile($icon) . '<span class="ws-channel-name">' . h($name) . '</span>'
            . (($marks !== '') ? '<span class="ws-side-marks">' . $marks . '</span>' : '')
            . ($tools ? '<span class="ws-side-row-tools"><span class="ws-pin no-popover" aria-hidden="true" title="' . h(lang('Pin')) . '"><i class="bi bi-pin-angle"></i></span>'
                . '<span class="no-popover" aria-hidden="true" title="' . h(lang('More')) . '"><i class="bi bi-three-dots"></i></span></span>' : '')
            . '</a>';
    };
    // The quiet count is the unread messages; the accent one the reader's
    // notifications, read out with its word.
    $pill = function ($count, $notice) {
        if (!$notice) {
            return '<span class="ws-count">' . (int) $count . '</span>';
        }

        return '<span class="ws-count ws-count-mention"><span aria-hidden="true">' . (int) $count . '</span>'
            . '<span class="visually-hidden">' . h(lang(array('string' => '{var:1} notification(s)', 'vars' => (int) $count))) . '</span></span>';
    };

    return array(
        'id'      => 'pattern-ws-list-row',
        'title'   => lang('Workspace list row'),
        'classes' => array('.ws-menu-side', '.ws-side-title', '.ws-side-pinned', '.ws-channel-link', '.pg-icon-tile', '.ws-side-ch-tile', '.ws-channel-name', '.ws-side-marks', '.ws-count', '.ws-count-mention', '.ws-unread', '.ws-side-muted', '.ws-side-muted-bell', '.ws-side-dot', '.ws-side-draft', '.ws-side-has-tools', '.ws-side-row-tools', '.ws-pin', '.ws-side-join', '.ws-notjoined', '.ws-side-join-now'),
        'html'    => '<div id="ws-look-list-' . $p . '" class="ws-menu-side pg-look-ws-list">'
            . '<div class="ws-side-title">' . h(lang('Channels')) . '</div>'
            . '<div class="ws-side-pinned">'
            . $row('support', '#c9774a', 'bi-hash', ' active', '', true)
            . $row('general', '#b85c73', 'bi-hash', ' ws-unread', $pill(3, false), true)
            . '</div>'
            . $row('website-redesign', '#6b5ca5', 'bi-hash', ' ws-unread', $pill(2, true), true)
            . $row('announcements', '', 'bi-hash', ' ws-side-muted', '<i class="bi bi-bell-slash ws-side-muted-bell" aria-hidden="true"></i><span class="ws-side-dot"></span><span class="visually-hidden">' . h(lang('Unread messages')) . '</span>', true)
            . $row('accounting', '#b5534b', 'bi-hash', '', '<i class="bi bi-pencil ws-side-draft" aria-hidden="true"></i><span class="visually-hidden">' . h(lang('Unsent draft')) . '</span>', true)
            . $row('management', '#6b5ca5', 'bi-lock', '', '', true)
            . '<button type="button" class="ws-side-join" aria-expanded="true"><i class="bi bi-plus-circle-dotted ws-side-join-icon" aria-hidden="true"></i><span class="ws-channel-name">' . h(lang(array('string' => '{var:1} channels you could join', 'vars' => 2))) . '</span><i class="bi bi-chevron-down ws-side-join-chevron" aria-hidden="true"></i></button>'
            . $row('ideas', '', 'bi-hash', ' ws-notjoined', '<span class="ws-side-join-now no-popover" aria-hidden="true">' . h(lang('Join')) . '</span>', false)
            . '</div>'
            . '<p class="pg-text-meta">' . h(lang('From the Workspace list in the main menu: a 30 px row, the channel\'s tile in its colour, the marks at its end; pointing at a row shows its pin and menu in their place.')) . '</p>',
    );
}

/**
 * The Workspace people picker (workspace.js peoplePicker()), still: eight
 * people or fewer as rows only, and more than eight with the search row,
 * the count, a chip for each of the two chosen and the chosen rows tinted
 * where they stand.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_people_picker_pattern($p)
{
    $face = function ($initials, $tone, $presence = '') {
        return pg_avatar_markup(array('initials' => $initials, 'tone' => $tone, 'avatar_kind' => 'contact', 'presence' => $presence));
    };
    $row = function ($name, $initials, $tone, $department, $on, $presence = '') use ($face) {
        return '<button type="button" class="ws-pp-row' . ($on ? ' active' : '') . '" role="checkbox" aria-checked="' . ($on ? 'true' : 'false') . '" tabindex="-1">'
            . '<span class="ws-pp-check" aria-hidden="true"></span>' . $face($initials, $tone, $presence)
            . '<span class="ws-pp-name">' . h($name) . '</span>'
            . (($department !== '') ? '<span class="ws-pp-dept">' . h($department) . '</span>' : '')
            . '</button>';
    };
    $chip = function ($name, $initials, $tone) use ($face) {
        $out = lang(array('string' => 'Take out {var:1}', 'vars' => array($name)));

        return '<span class="ws-pp-chip">' . $face($initials, $tone) . '<span class="ws-pp-chip-name">' . h($name) . '</span>'
            . '<button type="button" class="ws-pp-chip-out" aria-label="' . h($out) . '" title="' . h($out) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button></span>';
    };
    $sales = lang('Sales');
    $few = '<div class="ws-people-select ws-pp" role="group" aria-label="' . h(lang('Eight people or fewer')) . '"><div class="ws-pp-list">'
        . $row('Elçin Yılmaz', 'EY', 1, $sales, true, 'online')
        . $row('Tuğba Açıkgöz', 'TA', 2, lang('Accounting'), false)
        . $row('Mehmet Kaya', 'MK', 3, lang('Warehouse'), false, 'away')
        . $row('Zeynep Arslan', 'ZA', 4, '', false)
        . '</div></div>';
    $many = '<div class="ws-people-select ws-pp" role="group" aria-label="' . h(lang('More than eight people')) . '">'
        . '<div class="ws-pp-find"><i class="bi bi-search" aria-hidden="true"></i>'
        . '<input type="search" class="ws-pp-search" id="' . $p . '_look_pp_search" placeholder="' . h(lang('Search people')) . '" aria-label="' . h(lang('Search people')) . '">'
        . '<span class="ws-pp-count">' . h(lang(array('string' => '{var:1} selected', 'vars' => array(2)))) . '</span></div>'
        . '<div class="ws-pp-chips">' . $chip('Ayhan Koç', 'AK', 1) . $chip('Canan Öztürk', 'CÖ', 3) . '</div>'
        . '<div class="ws-pp-list">'
        . $row('Ayşe Demir', 'AD', 0, $sales, false, 'online')
        . $row('Ayhan Koç', 'AK', 1, lang('Support'), true)
        . $row('Burak Tekin', 'BT', 2, '', false, 'online')
        . $row('Canan Öztürk', 'CÖ', 3, lang('Accounting'), true)
        . $row('Deniz Şahin', 'DŞ', 4, lang('Warehouse'), false, 'away')
        . $row('Elçin Yılmaz', 'EY', 1, $sales, false, 'online')
        . $row('Ferhat Ünal', 'FÜ', 5, lang('Support'), false)
        . $row('Gizem Polat', 'GP', 6, $sales, false)
        . $row('Hakan Çelik', 'HÇ', 7, '', false)
        . '</div></div>';

    return array(
        'id'      => 'pattern-people-picker',
        'title'   => lang('People picker'),
        'classes' => array('.ws-people-select', '.ws-pp', '.ws-pp-find', '.ws-pp-search', '.ws-pp-count', '.ws-pp-chips', '.ws-pp-chip', '.ws-pp-chip-out', '.ws-pp-list', '.ws-pp-row', 'role="checkbox"', '.ws-pp-check', '.ws-pp-name', '.ws-pp-dept'),
        'html'    => '<div class="pg-look-line pg-look-375">' . $few . '</div>'
            . '<div class="pg-look-line pg-look-375">' . $many . '</div>'
            . '<p class="pg-text-meta">' . h(lang('From the Workspace forms that choose people: a 40 px row a person with the check, the face, the name and the department; a search with the count and the chips once there are more than eight; six rows, then it scrolls inside and never shrinks.')) . '</p>',
    );
}

/**
 * The reach scale (pg_reach_scale()) in an access grid as a Data table's
 * Site access tab draws it: the stops' names once in the head, a row
 * closed, a row at "Named people" naming nobody, a row at Everyone, a
 * three-stop row at members. Each scale is live: a stop clicked, Left,
 * Right, Home and End move its knob (pg_data_site_tab.js).
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_reach_pattern($p)
{
    $labels = pg_data_site_level_labels();
    $icons = pg_data_site_level_icons();
    $row = function ($key, $icon, $name, $count, $value, $line, $missing = false) use ($p, $labels, $icons) {
        $stops = array();

        for ($level = 0; $level < $count; $level++) {
            $stops[] = array('value' => $level, 'label' => $labels[$level], 'icon' => $icons[$level]);
        }

        $id = $p . '_look_reach_' . $key;

        return '<div class="pg-access-row">'
            . '<span class="pg-access-what"><span class="pg-icon-tile pg-tone-gray"><i class="bi ' . $icon . '" aria-hidden="true"></i></span><span class="pg-access-name" id="' . $id . '">' . h($name) . '</span></span>'
            . pg_reach_scale($id . '_level', $stops, $value, $id)
            . (($line !== '') ? '<p class="pg-access-line' . ($missing ? ' is-missing' : '') . '">'
                . ($missing ? '<i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>' : '') . h($line) . '</p>' : '')
            . '</div>';
    };
    $head = '';

    foreach (pg_data_site_stop_names() as $name) {
        $head .= '<span>' . h($name) . '</span>';
    }

    $grid = '<div class="pg-card-inner pg-access">'
        . '<div class="pg-access-head" aria-hidden="true"><span></span><span class="pg-access-stops">' . $head . '</span></div>'
        . $row('view', 'bi-eye', lang('View'), 4, 0, '')
        . $row('add', 'bi-plus-square', lang('Add'), 4, 1, lang('No one is named: this permission opens to nobody.'), true)
        . $row('everyone', 'bi-eye', lang('View'), 4, 3, pg_data_site_price('view', 3))
        . $row('update', 'bi-pencil', lang('Update'), 3, 2, pg_data_site_price('update', 2))
        . '</div>';

    // One rail for several values that differ, and one without its middle stop.
    $choices = array(
        array('value' => '', 'label' => lang('None'), 'icon' => 'bi-lock-fill'),
        array('value' => 'read', 'label' => lang('Read'), 'icon' => 'bi-eye-fill'),
        array('value' => 'write', 'label' => lang('Write'), 'icon' => 'bi-pencil-fill'),
    );
    $id = $p . '_look_reach_mixed';
    $head = '';

    foreach ($choices as $choice) {
        $head .= '<span>' . h($choice['label']) . '</span>';
    }

    $grid .= pg_reach_style() . '<div class="pg-card-inner pg-access mt-3">'
        . '<div class="pg-access-head" aria-hidden="true"><span></span><span class="pg-access-stops">' . $head . '</span></div>'
        . '<div class="pg-access-row"><span class="pg-access-what"><span class="pg-icon-tile pg-tone-gray"><i class="bi bi-shop" aria-hidden="true"></i></span><span class="pg-access-name" id="' . $id . '">' . h(lang('Store')) . '</span></span>'
        . pg_reach_scale($id . '_level', $choices, null, $id, $id . '_line')
        . '<p class="pg-access-line" id="' . $id . '_line">' . h(lang(array('string' => 'Custom · {var:1} of {var:2}', 'vars' => array(3, 11)))) . '</p></div>'
        . '<div class="pg-access-row"><span class="pg-access-what"><span class="pg-icon-tile pg-tone-gray"><i class="bi bi-plus-square" aria-hidden="true"></i></span><span class="pg-access-name" id="' . $id . '_gap">' . h(lang('Add')) . '</span></span>'
        . pg_reach_scale($id . '_gap_level', array($choices[0], null, $choices[2]), 'write', $id . '_gap')
        . '</div></div>';

    $grid .= pg_look_examples_reach_locked($p);

    return array(
        'id'      => 'pattern-reach-scale',
        'title'   => lang('Reach scale'),
        'classes' => array('.pg-access-head', '.pg-access-stops', '.pg-access-row', '.pg-access-what', '.pg-access-name', '.pg-access-line', '.is-missing', '.pg-reach', 'role="radiogroup"', '--pg-reach-at', '--pg-reach-stops', '.is-closed', '.pg-reach-stop', '.is-passed', '.pg-reach-dot', '.pg-reach-knob', 'pg_reach_scale()'),
        'html'    => $grid
            . '<p class="pg-text-meta"><code>pg_reach_scale()</code> ' . h(lang('From a Data table\'s Site access tab: a radio group drawn as a rail, the chosen stop a knob with its icon and the rail filled up to it; closed, the knob is grey with a lock. A stop\'s full name is its tooltip. Left and Right move the stop, Home and End go to the ends. Three stops take three quarters of the width.')) . '</p>'
            . '<p class="pg-text-meta"><code>pg_reach_style()</code> <code>.is-mixed</code> <code>.pg-reach-gap</code> ' . h(lang('One rail over several values that differ has no stop chosen and is striped, with the mix in words under it. A stop that is not offered leaves its column empty.')) . '</p>'
            . '<p class="pg-text-meta"><code>.is-lock</code> ' . h(lang('From an assistant\'s permissions: a stop that cannot be chosen is a faint lock that takes no click, its reason the tooltip.')) . '</p>',
    );
}

/**
 * The track of four stops an assistant's permission window draws: one
 * permission at its last stop, one whose last stop is a lock, and an area of
 * several.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return string HTML
 */
function pg_look_examples_reach_locked($p)
{
    $stops = array(
        array('value' => '', 'label' => lang('Off'), 'icon' => 'bi-lock-fill'),
        array('value' => 'read', 'label' => lang('Reads'), 'icon' => 'bi-eye-fill'),
        array('value' => 'write', 'label' => lang('Proposes'), 'icon' => 'bi-pencil-fill'),
        array('value' => 'alone', 'label' => lang('Without asking'), 'icon' => 'bi-lightning-charge-fill'),
    );
    $locked = array(3 => array('lock' => true, 'label' => lang('This is always asked first.'))) + $stops;
    ksort($locked);
    $head = '';
    $rows = '';

    foreach ($stops as $stop) {
        $head .= '<span>' . h($stop['label']) . '</span>';
    }

    foreach (array(
        array('products', 'bi-box-seam', lang('Products'), $stops, 'alone', ''),
        array('orders', 'bi-receipt', lang('Orders'), $locked, 'write', ''),
        array('store', 'bi-shop', lang('Store'), $locked, null, lang(array('string' => 'Custom · {var:1} of {var:2}', 'vars' => array(4, 6)))),
    ) as $row) {
        $id = $p . '_look_reach_four_' . $row[0];
        $rows .= '<div class="pg-access-row"><span class="pg-access-what"><span class="pg-icon-tile pg-tone-gray"><i class="bi ' . $row[1] . '" aria-hidden="true"></i></span><span class="pg-access-name" id="' . $id . '">' . h($row[2]) . '</span></span>'
            . pg_reach_scale($id . '_level', $row[3], $row[4], $id, ($row[5] !== '') ? $id . '_line' : '')
            . (($row[5] !== '') ? '<p class="pg-access-line" id="' . $id . '_line">' . h($row[5]) . '</p>' : '') . '</div>';
    }

    return '<div class="pg-card-inner pg-access mt-3">'
        . '<div class="pg-access-head" aria-hidden="true"><span></span><span class="pg-access-stops">' . $head . '</span></div>' . $rows . '</div>';
}

/**
 * The area tiles of the Application Access list (api_app_reach_html()): an
 * application that reads, writes and moves money, one with nothing yet, the
 * details that open over the tiles, drawn open, and the legend.
 *
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_area_tiles_pattern()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistants_permissions.php');
    $levels = array(
        'store' => array('write', true, 5, 11), 'storefront' => array('read', false, 1, 4), 'content' => array('read', false, 3, 11),
        'design' => array('', false, 0, 2), 'workspace' => array('write', false, 2, 6), 'accounting' => array('read', false, 1, 2),
        'site' => array('', false, 0, 9)
    );
    $reach = array('areas' => array(), 'permissions' => 0, 'writes' => 4);
    $nothing = array('areas' => array(), 'permissions' => 0, 'writes' => 0);

    foreach ($levels as $key => $level) {
        $reach['areas'][$key] = array('level' => $level[0], 'money' => $level[1], 'on' => $level[2], 'total' => $level[3]);
        $reach['permissions'] += $level[2];
        $nothing['areas'][$key] = array('level' => '', 'money' => false, 'on' => 0, 'total' => $level[3]);
    }

    return array(
        'id'      => 'pattern-area-tiles',
        'title'   => lang('Area tiles'),
        'classes' => array('.pg-areas', '.pg-area-tiles', '.pg-area-tile', '.is-read', '.is-outline', '.is-write', '.has-money', '.pg-area-sum', '.pg-area-popover', '.pg-area-details-title', '.pg-area-details', '.is-none', '.pg-area-level', '.pg-area-count', '.pg-area-legend', 'api_app_reach_html()'),
        'html'    => '<div class="d-flex flex-column gap-3">' . api_app_reach_html($reach) . api_app_reach_html($nothing)
            . '<div class="popover show position-static pg-area-popover"><div class="popover-body">' . api_app_reach_details_html($reach) . '</div></div>'
            . api_app_reach_legend_html() . '</div>'
            . '<div class="d-flex flex-column gap-3">' . ws_assistants_permissions_tiles_html(array('store' => 'alone', 'content' => 'propose', 'workspace' => 'propose', 'accounting' => 'read', 'site' => 'read'),
                ws_assistants_permissions_count_text(array('permissions' => 31, 'alone' => 2))) . ws_assistants_permissions_legend_html() . '</div>'
            . '<p class="pg-text-meta"><code>api_app_reach_html()</code> ' . h(lang('From the Application Access list: a tile an area, grey for nothing, tinted where it reads, filled where it writes, a dot where a granted permission moves money. The tiles are one button; the details open over them on hover, focus and touch and close with Escape.')) . '</p>'
            . '<p class="pg-text-meta"><code>ws_assistants_permissions_tiles_html()</code> ' . h(lang('From Site Settings, Assistants and agents, Permissions: an outline where the assistant reads, filled where it proposes, a dot where it does something without asking.')) . '</p>',
    );
}

/**
 * The record head and the copy button (View Order's head): the record's
 * name with its copy button and state pills, the grey line, the screen's
 * toolbar at the right; and the copy button alone beside a value.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array list of array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_record_patterns($p)
{
    $toolbar = '<nav id="pg-look-record-bar-' . $p . '" class="pg-toolbar" aria-label="' . h(lang('Button Bar')) . '">'
        . '<button type="button" class="pg-button pg-button-ghost"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>' . h(lang('Refund')) . '</button>'
        . '<button type="button" class="pg-button pg-button-ghost"><i class="bi bi-printer" aria-hidden="true"></i>' . h(lang('Print')) . '</button>'
        . '<button type="button" class="pg-icon-button" aria-label="' . h(lang('More')) . '" title="' . h(lang('More')) . '"><i class="bi bi-three-dots-vertical" aria-hidden="true"></i></button>'
        . '</nav>';

    return array(
        array(
            'id'      => 'pattern-record-head',
            'title'   => lang('Record head'),
            'classes' => array('.pg-record-head', '.pg-record-head-main', '.pg-record-head-line', '.pg-record-head-title', '.pg-copy', '.pg-record-head-pills', '.pg-pill', '.pg-record-head-meta', '.pg-record-head-actions'),
            'html'    => pg_record_head(array(
                    'id' => 'pg-look-record-title-' . $p,
                    'title' => lang(array('string' => 'Order #{var:1}', 'vars' => array('1171'))),
                    'copy' => '1171',
                    'copy_label' => lang('Copy the order number'),
                    'pills' => array(array(lang('Complete'), 'teal'), array(lang('Paid'), 'teal'), array(lang('Not shipped'), 'gray')),
                    'meta' => array(h(get_absolute_time(array('timestamp' => 1587048060, 'format' => 'plain_text'))), h(lang('Online')), '<a class="pg-link-secondary" href="#">Ada Yılmaz</a>', h(pg_order_view_counts_text(2, 3))),
                    'actions' => $toolbar,
                ))
                . '<p class="pg-text-meta">' . h(lang('From View Order: under the breadcrumb, the record\'s name with its copy button and pills (done teal, on its way blue, waiting amber, cancelled rose, not begun grey), one grey line, the toolbar at the right. The top bar keeps the screen\'s title.')) . '</p>',
        ),
        array(
            'id'      => 'pattern-copy-button',
            'title'   => lang('Copy button'),
            'classes' => array('.pg-copy', '.pg-icon-button', '.pg-icon-button-sm'),
            'html'    => '<p class="d-flex align-items-center gap-2 mb-2"><span id="pg-look-copy-text-' . $p . '" class="pg-tabular">7340012288</span>'
                . '<span class="pg-copy">' . pg_copy_button('7340012288', lang('Copy the tracking number'), 'pg-look-copy-text-' . $p) . '</span></p>'
                . '<p class="pg-text-meta">' . h(lang('An icon button that copies the text as shown, named for a screen reader. For a moment its icon turns to a check and its tooltip reads Copied, and a polite status beside it says so; when the browser refuses, the text is selected.')) . '</p>',
        ),
    );
}



/**
 * The document head (assets/js/pg_doc_head.js) as the six windows of the
 * drawing fill it: a note, a Data table, the Artifact Canvas, a Word file,
 * an Excel file in a channel's Preview and Quick Look. Each host holds its
 * options as JSON and the script builds the head into it; the screen prints
 * pg_doc_head_includes(). Without callbacks the heads only show, rename in
 * place and open their menus.
 *
 * @return array the pattern's id, title, classes, html and phone flag
 */
function pg_look_examples_doc_head_pattern()
{
    $icon = function ($name, $label) {
        return '<button type="button" class="pg-icon-button" title="' . h($label) . '" aria-label="' . h($label) . '"><i class="bi ' . $name . '" aria-hidden="true"></i></button>';
    };
    $ghost = function ($name, $label, $count = '') {
        return '<button type="button" class="pg-button pg-button-ghost pg-button-sm"><i class="bi ' . $name . '" aria-hidden="true"></i>' . h($label) . $count . '</button>';
    };
    $seg = function ($first, $second) {
        return '<span class="pg-seg" role="group"><button type="button" class="pg-seg-item is-active" aria-pressed="true">' . h($first) . '</button>'
            . '<button type="button" class="pg-seg-item" aria-pressed="false">' . h($second) . '</button></span>';
    };
    $now = time() * 1000;
    $heads = array(
        array(
            'kind' => array('icon' => 'bi-journal-text', 'tone' => 'amber', 'label' => lang('Note')),
            'name' => lang('Launch checklist'), 'renamable' => true,
            'state' => 'saved', 'stateInfo' => array('time' => $now - 120000, 'ago' => true),
            'undo' => array('canUndo' => true, 'canRedo' => false),
            'faces' => array(array('initials' => 'TK', 'name' => 'Tuna Kaya'), array('initials' => 'EG', 'name' => 'Ece Gür')),
            'share' => true,
            'menu' => array('copyLink' => true, 'send' => true, 'print' => true, 'versions' => true, 'delete' => true),
        ),
        array(
            'back' => true,
            'kind' => array('icon' => 'bi-table', 'tone' => 'teal', 'label' => lang('Table')),
            'name' => lang('Leads'), 'renamable' => true,
            'meta' => lang(array('string' => '{var:1} rows', 'vars' => array(124))),
            'state' => 'saved',
            'slotHtml' => $seg(lang('Table'), lang('Board')) . $ghost('bi-funnel', lang('Filter')),
            'share' => true,
            'main' => array('label' => lang('New row'), 'icon' => 'bi-plus-lg'),
            'menu' => array('download' => true, 'own' => array(array('icon' => 'bi-layout-three-columns', 'label' => lang('Columns')), array('icon' => 'bi-box-arrow-in-down', 'label' => lang('Import'))), 'delete' => true),
        ),
        array(
            'kind' => array('icon' => 'bi-easel2', 'tone' => 'rose', 'label' => lang('Artifact Canvas')),
            'name' => lang('Campaign poster'), 'renamable' => true,
            'meta' => '1080 × 1350 px',
            'state' => 'unsaved',
            'undo' => array('canUndo' => true, 'canRedo' => true),
            'slotHtml' => $ghost('bi-clock-history', lang('Versions'), '<span class="pg-count">3</span>') . $icon('bi-box-arrow-in-down', lang('Import')) . $icon('bi-database', lang('Data')) . $icon('bi-translate', lang('Languages')) . $ghost('bi-play-fill', lang('Present')),
            'main' => array('label' => lang('Save')),
            'menu' => array('help' => true),
            'grow' => true,
            'close' => true,
        ),
        array(
            'kind' => array('icon' => 'bi-file-earmark-word', 'tone' => 'blue', 'label' => lang('Word file')),
            'name' => 'Proposal-2026.docx', 'renamable' => true,
            'meta' => '48 KB',
            'state' => 'unsaved',
            'undo' => array('canUndo' => true, 'canRedo' => false),
            'main' => array('label' => lang('Save'), 'gate' => true, 'dirty' => true),
            'menu' => array('open' => true, 'download' => true),
            'close' => true,
        ),
        array(
            'kind' => array('icon' => 'bi-file-earmark-excel', 'tone' => 'teal', 'label' => lang('Excel file')),
            'name' => 'Budget-2027.xlsx',
            'meta' => lang(array('string' => '{var:1} sheets', 'vars' => array(3))),
            'state' => 'saved',
            'undo' => array('canUndo' => false, 'canRedo' => false),
            'slotHtml' => $ghost('bi-table', lang('Save as data')),
            'download' => true,
            'main' => array('label' => lang('Save'), 'gate' => true),
            'menu' => array('open' => true, 'copyLink' => true),
            'close' => true,
        ),
        array(
            'kind' => array('icon' => 'bi-file-earmark-slides', 'tone' => 'amber', 'label' => lang('Presentation')),
            'name' => 'Investor deck.pptx',
            'meta' => lang(array('string' => '{var:1} slides', 'vars' => array(24))) . ' · 3.1 MB',
            'slotHtml' => $seg(lang('Slides'), lang('Text')) . $ghost('bi-play-fill', lang('Present')),
            'download' => true,
            'main' => array('label' => lang('Edit in Artifact Canvas'), 'icon' => 'bi-easel2', 'style' => 'quiet'),
            'menu' => array('open' => true, 'download' => true, 'copyLink' => true),
            'grow' => array('icon' => 'bi-arrows-angle-expand', 'label' => lang('Expand')),
            'close' => true,
        ),
    );
    $html = '';

    foreach ($heads as $options) {
        $html .= '<div class="pg-card pg-doc-head-host" data-pg-doc-head="' . h(json_encode($options, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"></div>';
    }

    return array(
        'id'      => 'pattern-doc-head',
        'title'   => lang('Document head'),
        'classes' => array('.pg-doc-head-host', 'data-pg-doc-head', 'pgDocHead.build()'),
        'phone'   => true,
        'html'    => $html
            . '<p class="pg-text-meta">' . h(lang('From pgDocHead.build(): one head for a note, a Data table, the Artifact Canvas, a file window and the view windows. Left the kind\'s tile, the name (click to rename), the meta and the save state; then Undo, Redo and the kind\'s own controls; at the right faces, Share, Download, the main button, the more menu, grow and Close.')) . '</p>'
            . '<p class="pg-text-meta">' . h(lang('The more menu keeps one order for every kind, a missing row not drawn: Open in a new tab, Full screen; Copy link, Send to a channel; Download, Export…, Print; Versions; the kind\'s own rows; Help, then Delete. A menu of one row stands as its icon. On a phone only Back, the name, the state\'s dot, the main button and the menu stay.')) . '</p>',
    );
}

/**
 * Edit Product's Performance card as the screen draws it
 * (pg_product_insights_card_html()), with a fixed year of sales: the figure
 * grid, the chart, "Carts and interest" and the foot.
 *
 * @return array id, title, classes, html
 */
function pg_look_examples_figure_grid_pattern()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_insights.php');

    $now = mktime(12, 0, 0, 11, 22, 2026);
    $chart = array();

    foreach (array(5, 7, 6, 9, 8, 10, 12, 10, 11, 14, 13, 17) as $index => $units) {
        $chart[] = array('start' => mktime(0, 0, 0, 12 + $index, 1, 2025), 'units' => $units);
    }

    $data = array(
        'unit' => 'month',
        'keep' => 600,
        'no_sales' => false,
        'figures' => array(
            'units' => 128, 'revenue' => 3454024, 'orders' => 97, 'views' => 4210, 'conversion' => 2.3,
            'returns' => 4, 'returns_share' => 3.1, 'margin' => 38.0, 'margin_state' => 'final', 'last_sale' => $now - (3 * 86400),
            'change' => array('units' => 12.0, 'revenue' => 8.0, 'orders' => -3.0, 'views' => 21.0),
        ),
        'chart' => $chart,
        'carts' => array('left_carts' => 23, 'left_units' => 31, 'open_carts' => 5, 'open_units' => 6, 'saved_carts' => 7),
        'interest' => array('favourites' => 41, 'waiting' => 12, 'rating_avg' => 4.6, 'rating_count' => 18),
    );

    return array(
        'id'      => 'pattern-figure-grid',
        'title'   => lang('Figure grid'),
        'classes' => array('.pg-figure-grid', '.pg-figure-grid-cell', '.pg-figure-label', '.pg-figure-value', '.pg-figure-late', '.pg-figure-note', '.pg-figure-grid-chart', '.pg-figure-grid-bars', '.pg-figure-grid-axis', '.pg-figure-grid-sub', '.pg-figure-grid-rows', '.pg-figure-grid-row', '.pg-figure-grid-row-link', '.pg-figure-grid-foot'),
        'html'    => '<div class="card">' . pg_product_insights_card_html($data, 0, '&#8378;', $now) . '</div>'
            . '<div class="pg-look-line"><div><div class="pg-figure-label">' . h(lang('Orders')) . '</div><div class="pg-figure-value"><span class="pg-figure-late"><span class="spinner-border" aria-hidden="true"></span><span class="visually-hidden">' . h(lang('Loading...')) . '</span></span></div></div></div>'
            . '<p class="pg-text-meta">' . h(lang('From Edit Product\'s Performance card: the figures as cells of the card, four across and two on a phone, a change line under the value (up teal, down rose), then a bar chart, rows of icon, text and count, and a foot.')) . '</p>',
    );
}

/**
 * The address block (View Order's Billing Information): the card's title
 * with the copy button, the address's lines with the name set apart, the
 * grey "Same as the shipping address" line, the rows under a hairline.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array id, title, classes, html
 */
function pg_look_examples_address_pattern($p)
{
    $address = array(
        'first_name' => 'Ada', 'last_name' => 'Yılmaz', 'company' => 'Test Ltd',
        'address_1' => 'Hürriyet Mah. Pamuk Sokak No:22', 'address_2' => '',
        'city' => 'Tire', 'state' => 'İzmir', 'zip_code' => '35960', 'country' => 'TR',
    );
    $id = 'pg-look-address-' . $p;

    return array(
        'id'      => 'pattern-address-block',
        'title'   => lang('Address block'),
        'classes' => array('.pg-address-block', '.pg-address', '.pg-address-name', '.pg-address-same', '.pg-kv', '.pg-copy'),
        'html'    => '<div class="card pg-card" style="max-width:22rem">'
            . '<div class="card-header bg-reset border-0 d-flex align-items-center gap-3"><h3 class="pg-title-section mb-0">' . h(lang('Billing Information')) . '</h3>'
            . '<span class="pg-copy ms-auto">' . pg_copy_button(implode("\n", pg_order_view_address_lines($address)), lang('Copy the billing address'), $id) . '</span></div>'
            . '<div class="card-body"><div class="pg-address-block">' . pg_order_view_address_block($address, $id)
            . '<p class="pg-address-same"><i class="bi bi-check2" aria-hidden="true"></i>' . h(lang('Same as the shipping address')) . '</p></div>'
            . '<dl class="pg-kv"><div><dt>' . h(lang('VKN / TCKN')) . '</dt><dd>1234567890</dd></div><div><dt>' . h(lang('Tax Office')) . '</dt><dd>Tire</dd></div></dl></div>'
            . '</div>'
            . '<p class="pg-text-meta">' . h(lang('From View Order: a postal address as its lines, an empty part left out, the name set apart; the copy button copies the lines. A grey line with a check under it; the rows that hold a value under a hairline.')) . '</p>',
    );
}

/**
 * Files sent together in a Workspace channel (ws_file_groups.php): the grid
 * of pictures with the "+N" veil and a tile's ⋯, a file row under it.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array id, title, classes, html
 */
function pg_look_examples_file_group_pattern($p)
{
    $more = '<button type="button" class="pg-icon-button pg-icon-button-sm ws-file-tile-more" aria-label="' . h(lang('More')) . '"><i class="bi bi-three-dots"></i></button>';
    $tiles = '';

    foreach (array('photo-1.jpg', 'photo-2.jpg', 'photo-3.jpg', 'photo-4.jpg') as $index => $name) {
        $veil = ($index === 3) ? '<span class="ws-file-tile-veil">+3</span>' : '';
        $label = ($index === 3) ? lang(array('string' => '{var:1} more files', 'vars' => 3)) : $name;

        $tiles .= '<div class="ws-file-tile" role="listitem">'
            . '<button type="button" class="ws-file-tile-open ws-file-tile-wait" title="' . h($name) . '" aria-label="' . h($label) . '">' . $veil . '</button>'
            . $more . '</div>';
    }

    return array(
        'id'      => 'pattern-file-group',
        'title'   => lang('Files sent together'),
        'classes' => array('.ws-msg-file', '.ws-file-set', '.ws-file-grid', '.ws-file-tile', '.ws-file-tile-open', '.ws-file-tile-wait', '.ws-file-tile-veil', '.ws-file-tile-more', '.ws-file-set-row', '.ws-file-card', '.ws-file-ext', '.ws-file-name'),
        'html'    => '<div id="ws-look-files-' . $p . '">'
            . '<div class="ws-msg-file ws-file-set" role="list" aria-label="' . h(lang(array('string' => '{var:1} files', 'vars' => 8))) . '">'
            . '<div class="ws-file-grid ws-file-grid-4">' . $tiles . '</div>'
            . '<div class="ws-file-set-row" role="listitem"><div class="ws-file-card"><span class="ws-file-ext ws-ext-pdf">pdf</span>'
            . '<a class="ws-file-name" href="#">offer.pdf</a></div>' . $more . '</div>'
            . '</div></div>'
            . '<p class="pg-text-meta">' . h(lang('From a Workspace channel: files sent together are one message. Its pictures are a grid as wide as a single picture, squares 4 px apart (two side by side, three in a row, four in two rows; the fourth under "+N" when there are more), a skeleton until read, a ⋯ on hover; the other files are rows under it.')) . '</p>',
    );
}

/**
 * The line row (View Order's shipment card): the card's title with the
 * address's pill, the heading row, a line that ships with its shipped
 * quantity over the ordered one, a line with a gift card box under it.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array id, title, classes, html
 */
function pg_look_examples_line_row_pattern($p)
{
    $field = 'pg-look-line-shipped-' . $p;
    $stepper = '<div class="input-group number-controls">'
        . '<button class="btn material-icons minus border border-end-0" type="button" aria-label="' . h(lang('Decrease')) . '">remove</button>'
        . '<input type="text" class="form-control text-center border-start-0 border-end-0" id="' . $field . '" value="1" inputmode="numeric" aria-label="' . h(lang('Shipped Qty')) . '">'
        . '<button class="btn material-icons plus border border-start-0" type="button" aria-label="' . h(lang('Increase')) . '">add</button></div>';
    $rows = pg_order_view_line(array(
            'name_html' => '<a href="#" class="pg-link-secondary">' . h(lang('Office chair')) . '</a>',
            'meta' => array('20M', h(lang('Taken from stock')) . ': 1'),
            'amount_html' => '2 × ' . pg_format_money(299.95, '$'),
            'shipped_html' => pg_order_view_line_shipped($stepper, 2),
            'total_html' => pg_format_money(599.90, '$'),
        ))
        . pg_order_view_line(array(
            'name_html' => h(lang('Gift Card')),
            'meta' => array('GC-250'),
            'amount_html' => '1 × ' . pg_format_money(250, '$'),
            'shipped_html' => pg_order_view_line_shipped('<span class="pg-tabular">0</span>', 1),
            'total_html' => pg_format_money(250, '$'),
            'parts_html' => pg_order_view_line_part(h(lang('Gift Card')), '<div class="order-line-facts">' . pg_order_view_line_fact(h(lang('Recipient Email')), 'ayse@example.com') . pg_order_view_line_fact(h(lang('Delivery Date')), h(lang('Immediate'))) . '</div>'),
        ));

    return array(
        'id'      => 'pattern-line-row',
        'title'   => lang('Line row'),
        'classes' => array('.pg-shipment-head', '.pg-line-list', '.pg-line-list-ship', '.pg-line-head', '.pg-line-row', '.pg-line-image', '.pg-line-title', '.pg-line-meta', '.pg-line-amount', '.pg-line-shipped', '.pg-line-of', '.pg-line-total', '.pg-line-parts'),
        'html'    => '<div class="card pg-card pg-shipment">'
            . '<div class="card-header bg-reset border-0 pg-shipment-head"><h3 class="pg-title-section mb-0">' . h(lang('Shipment')) . '</h3>'
            . pg_pill(lang('Partially shipped'), 'amber') . '</div>'
            . '<div class="card-body">' . pg_order_view_line_list($rows, true) . '</div>'
            . '</div>'
            . '<p class="pg-text-meta">' . h(lang('From View Order: one row per line, a picture, the name over a grey line, quantity × price, the shipped quantity over the ordered one, the total; a heading row names the columns once. Gift cards and form answers are boxes under the row. On a phone a line is two rows.')) . '</p>',
    );
}

/**
 * A presentation's Slides tab (pg_office_view.js, renderSlides()): the tabs
 * Slides and Text, the quiet line on what is left out, the strip of
 * numbered thumbs with the chosen one's edge, a hidden slide dimmed, one
 * not drawn yet as a skeleton in its ratio, the slide on the look's ground,
 * the line "2 / 3" with Previous and Next, Speaker notes folded; Present
 * and Edit in Artifact Canvas beside the tabs.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array id, title, classes, html
 */
function pg_look_examples_slides_pattern($p)
{
    $thumb = function ($n, $state) {
        $picture = '<span class="office-slides-picture' . (($state === 'skeleton') ? ' office-slides-skeleton' : ' office-slides-failed') . '" style="width:148px;height:83px"></span>';

        return '<li class="office-slides-thumb-item"><button type="button" class="office-slides-thumb' . (($state === 'hidden') ? ' office-slides-thumb-hidden' : '') . (($state === 'active') ? ' is-active' : '') . '"'
            . ' aria-current="' . (($state === 'active') ? 'true' : 'false') . '" tabindex="' . (($state === 'active') ? '0' : '-1') . '"'
            . ' aria-label="' . h(str_replace(array('{1}', '{2}'), array((string) $n, '3'), lang('Slide {1} of {2}'))) . '">'
            . '<span class="pg-text-meta office-slides-n">' . (int) $n . '</span>' . $picture
            . (($state === 'hidden') ? '<span class="pg-text-meta office-slides-hidden">' . h(lang('Hidden slide')) . '</span>' : '')
            . '</button></li>';
    };

    return array(
        'id'      => 'pattern-slides',
        'title'   => lang('Slides'),
        'classes' => array('.office-slides-view', '.office-slides-head', '.office-slides-actions', '.pg-seg', '.pg-seg-item', 'role="tablist"', 'role="tab"', '.office-slides-left', '.office-slides-strip', '.office-slides-thumb', '.is-active', '.office-slides-thumb-hidden', '.office-slides-skeleton', '.office-slides-stage', '.office-slides-nav', '.pg-icon-button', '.office-slides-notes-toggle'),
        'html'    => '<div class="office-view"><div class="office-slides-view">'
            . '<div class="office-slides-head"><div class="pg-seg office-slides-tabs" role="tablist" aria-label="' . h(lang('Slides')) . '">'
            . '<button type="button" class="pg-seg-item active" role="tab" aria-selected="true" id="' . $p . '_look_slides_tab">' . h(lang('Slides')) . '</button>'
            . '<button type="button" class="pg-seg-item" role="tab" aria-selected="false" tabindex="-1">' . h(lang('Text')) . '</button></div>'
            . '<div class="office-slides-actions"><button type="button" class="pg-button pg-button-sm"><span class="bi bi-play-fill" aria-hidden="true"></span> ' . h(lang('Present')) . '</button>'
            . '<button type="button" class="pg-button pg-button-quiet pg-button-sm"><span class="bi bi-easel" aria-hidden="true"></span> ' . h(lang('Edit in Artifact Canvas')) . '</button></div></div>'
            . '<div role="tabpanel" aria-labelledby="' . $p . '_look_slides_tab">'
            . '<p class="pg-text-meta office-slides-left">' . h(lang('Shown approximately.') . ' ' . str_replace('{1}', str_replace(array('{1}', '{2}'), array(lang('Charts'), '2'), lang('{1} ({2})')), lang('Not drawn: {1}.')) . ' ' . str_replace('{1}', '3', lang('{1} font(s) replaced.'))) . '</p>'
            . '<div class="office-slides-body"><ol class="office-slides-strip" aria-label="' . h(lang('Slides')) . '">'
            . $thumb(1, 'hidden') . $thumb(2, 'active') . $thumb(3, 'skeleton') . '</ol>'
            . '<div class="office-slides-main"><div class="office-slides-stage" tabindex="0" role="img" aria-label="' . h(str_replace(array('{1}', '{2}'), array('2', '3'), lang('Slide {1} of {2}'))) . '">'
            . '<span class="office-slides-picture office-slides-skeleton" style="width:320px;height:180px"></span></div>'
            . '<div class="office-slides-nav"><button type="button" class="pg-icon-button pg-icon-button-sm" aria-label="' . h(lang('Previous slide')) . '"><span class="bi bi-chevron-left" aria-hidden="true"></span></button>'
            . '<span class="pg-text-meta office-slides-position">2 / 3</span>'
            . '<button type="button" class="pg-icon-button pg-icon-button-sm" aria-label="' . h(lang('Next slide')) . '"><span class="bi bi-chevron-right" aria-hidden="true"></span></button></div>'
            . '<button type="button" class="pg-button pg-button-quiet pg-button-sm office-slides-notes-toggle" aria-expanded="false">' . h(lang('Speaker notes')) . '</button>'
            . '</div></div></div></div></div>'
            . '<p class="pg-text-meta">' . h(lang('From a presentation\'s preview: Slides opens first, Text is the list of the slides\' text. Beside the chosen slide, a strip as wide as its 148 px thumbs with their numbers and a scrollbar\'s room, which never scrolls sideways; the chosen thumb wears the selected edge, a hidden slide is dimmed, one not drawn yet is a skeleton in its ratio. Below 768 px the strip lies under the slide as one row. Present shows the slides full screen on black; Edit in Artifact Canvas is there for whoever may add a file to the folder.')) . '</p>',
    );
}

/**
 * The Workspace list's tools dock (boards L1, L2 of plans/workspace-interface):
 * the head line with "⋯", the cells four across with My Tasks' count of
 * tasks due (quiet) and the Notes cell's notifications (accent), and More
 * open as a card over the list.
 *
 * @param string $p the pane's prefix, keeping the ids of the two panes apart
 * @return array id, title, classes, html
 */
function pg_look_examples_tools_dock_pattern($p)
{
    $cell = function ($key, $name, $label, $icon, $active, $count, $notice = false) {
        return '<a href="#" class="ws-side-cell' . ($active ? ' active' : '') . '" data-ws-nav="' . $key . '" title="' . h($label) . '"'
            . ($active ? ' aria-current="page"' : '') . '>'
            . '<span class="pg-icon-tile ws-side-cell-tile" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>'
            . '<span class="ws-side-cell-name">' . h($name) . '</span>'
            . (($count > 0) ? '<span class="ws-side-cell-count' . ($notice ? ' ws-side-cell-notice' : '') . '">' . (int) $count . '</span>' : '')
            . '</a>';
    };
    $row = function ($key, $label, $icon) {
        return '<a href="#" class="ws-channel-link" data-ws-nav="' . $key . '"><i class="bi ' . $icon . '" aria-hidden="true"></i><span class="ws-channel-name">' . h($label) . '</span></a>';
    };

    return array(
        'id'      => 'pattern-tools-dock',
        'title'   => lang('Tools dock'),
        'classes' => array('.ws-menu-side', '.ws-side-dock', '.ws-side-dock-head', '.pg-icon-button', '.ws-side-more-card', '.ws-side-cells', '.ws-side-cell', '.ws-side-cell-tile', '.ws-side-cell-name', '.ws-side-cell-count', '.ws-side-cell-notice'),
        'html'    => '<div class="ws-menu-side pg-look-ws-list pg-look-ws-dock">'
            . '<div class="ws-side-dock" role="group" aria-label="' . h(lang('Tools')) . '">'
            . '<div class="ws-side-dock-head"><span>' . h(lang('Tools')) . '</span>'
            . '<button type="button" class="pg-icon-button pg-icon-button-sm ws-side-dock-more" aria-expanded="true" aria-controls="ws-look-more-' . $p . '" title="' . h(lang('More')) . '" aria-label="' . h(lang('More')) . '"><i class="bi bi-three-dots" aria-hidden="true"></i></button></div>'
            . '<div id="ws-look-more-' . $p . '" class="ws-side-more-card" role="group" aria-label="' . h(lang('More')) . '">'
            . $row('scheduled', lang('Scheduled actions'), 'bi-alarm')
            . $row('mcp', lang('My MCP connections'), 'bi-plug')
            . $row('calendar_feed', lang('Calendar subscription'), 'bi-calendar-plus')
            . $row('archived', lang('Archived channels'), 'bi-archive')
            . '</div>'
            . '<div class="ws-side-cells">'
            . $cell('tasks', lang('Tasks'), lang('My Tasks'), 'bi-check2-square', true, 3)
            . $cell('notes', lang('Notes'), lang('My Notes'), 'bi-journal-text', false, 2, true)
            . $cell('wtables', lang('Data'), lang('Data'), 'bi-table', false, 0)
            . $cell('flows', lang('Flows'), lang('Automation flows'), 'bi-diagram-3', false, 0)
            . $cell('calendar', lang('Calendar'), lang('Work Calendar'), 'bi-calendar3', false, 0)
            . $cell('my_calendar', lang('My calendar'), lang('My calendar'), 'bi-calendar-heart', false, 0)
            . $cell('board', lang('Board'), lang('Planning Board'), 'bi-calendar-week', false, 0)
            . $cell('timeline', lang('Decisions'), lang('Decision Timeline'), 'bi-clock-history', false, 0)
            . '</div></div></div>'
            . '<p class="pg-text-meta">' . h(lang('From the Workspace list in the main menu: the tools stay at the list\'s foot with their names, four across, never folded; "⋯" opens More as a card over the list.')) . '</p>',
    );
}

/**
 * A flow box as the canvas draws it (workspace_flow.js, cardFace()), at its
 * place on a still stage; $run is what paintRun() adds to its head in a run
 * (the state's badge, a returned box's pass).
 *
 * @param string $classes the group's and state's classes
 * @param int $x left
 * @param int $y top
 * @param string $icon the kind's icon
 * @param string $kind the kind's name
 * @param string $title the box's title
 * @param string $meta what it does, or its result in a run
 * @param bool $in whether it has an in port
 * @param bool $out whether it has an out port
 * @param bool $warn whether it carries the problem mark
 * @param string $run markup for the head in a run, '' outside one
 * @param string $run_words the run's words for the box's label
 * @return string
 */
function pg_look_examples_flow_card($classes, $x, $y, $icon, $kind, $title, $meta, $in, $out, $warn, $run = '', $run_words = '')
{
    return '<div class="pgc-node wsf-card ' . $classes . '" role="group" aria-label="' . h($kind . ': ' . $title . '. ' . $meta . ($run_words !== '' ? ' ' . $run_words : '')) . '" title="' . h($kind . "\n" . $title . "\n" . $meta) . '" style="left:' . $x . 'px;top:' . $y . 'px">'
        . ($in ? '<span class="pgc-port pgc-port-in" aria-hidden="true"></span>' : '')
        . '<span class="pg-icon-tile wsf-node-tile" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>'
        . '<div class="wsf-node-text"><div class="wsf-node-head"><span class="wsf-node-kind">' . h($kind) . '</span>'
        . ($warn ? '<i class="bi bi-exclamation-triangle-fill wsf-node-warn" aria-hidden="true"></i>' : '') . $run . '</div>'
        . '<div class="wsf-node-title">' . h($title) . '</div><div class="wsf-node-meta">' . h($meta) . '</div></div>'
        . ($out ? '<span class="pgc-port pgc-port-out" aria-hidden="true"></span>' : '')
        . '</div>';
}

/**
 * An arrow of a still flow stage: its line, with its outcome on a pill at
 * its middle when it names one (edgePill()). $d and the middle come from
 * pg_look_examples_flow_way() or a curve; a return arrow is dashed.
 *
 * @param string $d the path
 * @param float $mx the middle's x
 * @param float $my the middle's y
 * @param string $text the pill's words, '' for none
 * @param bool $back whether it leads back
 * @return string
 */
function pg_look_examples_flow_arrow($d, $mx, $my, $text, $back = false)
{
    $pill = '';

    if ($text !== '') {
        $width = (int) ceil(mb_strlen($text) * 6.2) + 14;
        $pill = '<rect class="pgc-edge-pill" x="' . ($mx - $width / 2) . '" y="' . ($my - 9) . '" width="' . $width . '" height="18" rx="9"/>'
            . '<text class="pgc-edge-label" x="' . $mx . '" y="' . ($my + 4) . '" text-anchor="middle">' . h($text) . '</text>';
    }

    return '<g class="pgc-edge' . ($back ? ' pgc-edge-dashed wsf-edge-back' : '') . '"><path class="pgc-edge-line" d="' . $d . '"' . ($back ? ' stroke-dasharray="6 4"' : '') . '/>' . $pill . '</g>';
}

/**
 * The way of a return arrow round its boxes, as the canvas core draws it
 * (pg_graph_canvas.js, around() rounded by path()): the corners rounded by
 * 8, the middle halfway along the way.
 *
 * @param array $points list of array(x, y)
 * @return array array('d', 'mx', 'my')
 */
function pg_look_examples_flow_way($points)
{
    $d = 'M' . $points[0][0] . ' ' . $points[0][1];
    $total = 0;
    $count = count($points);

    for ($i = 1; $i < $count; $i++) {
        $total += abs($points[$i][0] - $points[$i - 1][0]) + abs($points[$i][1] - $points[$i - 1][1]);
    }

    $sign = function ($n) {
        return ($n > 0) ? 1 : (($n < 0) ? -1 : 0);
    };

    for ($j = 1; $j < $count - 1; $j++) {
        list($ax, $ay) = $points[$j - 1];
        list($px, $py) = $points[$j];
        list($bx, $by) = $points[$j + 1];
        $k = min(8, (abs($px - $ax) + abs($py - $ay)) / 2, (abs($bx - $px) + abs($by - $py)) / 2);
        $d .= ' L' . ($px - $sign($px - $ax) * $k) . ' ' . ($py - $sign($py - $ay) * $k) . ' Q' . $px . ' ' . $py . ' ' . ($px + $sign($bx - $px) * $k) . ' ' . ($py + $sign($by - $py) * $k);
    }

    $d .= ' L' . $points[$count - 1][0] . ' ' . $points[$count - 1][1];
    $half = $total / 2;
    $mx = $points[0][0];
    $my = $points[0][1];

    for ($n = 1; $n < $count; $n++) {
        $length = abs($points[$n][0] - $points[$n - 1][0]) + abs($points[$n][1] - $points[$n - 1][1]);

        if ($half <= $length) {
            $mx = $points[$n - 1][0] + $sign($points[$n][0] - $points[$n - 1][0]) * $half;
            $my = $points[$n - 1][1] + $sign($points[$n][1] - $points[$n - 1][1]) * $half;
            break;
        }

        $half -= $length;
    }

    return array('d' => $d, 'mx' => $mx, 'my' => $my);
}

/**
 * The arrowhead marker of a still flow stage, its id the pane's own.
 *
 * @param string $id the marker's id
 * @return string
 */
function pg_look_examples_flow_marker($id)
{
    return '<defs><marker id="' . $id . '" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path class="pgc-arrowhead" d="M0 0L10 5L0 10z"/></marker></defs>';
}

/**
 * An arrow that leads back on the Flows canvas (#15787): drawn to a box
 * before, dashed round the boxes it runs again with "No · ↺ 3" on its pill,
 * and its count row "At most [n] times" on the arrow's form.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_flow_return_pattern($p)
{
    $marker = $p . '-flow-return-arrow';
    $count = $p . '-flow-back-count';
    // Boxes 196 x 72 at the canvas's column step (288); the return arrow
    // leaves the Condition's right edge, passes 24 under the boxes and
    // their data row (7) and comes into the reminder's left edge.
    $back = pg_look_examples_flow_way(array(array(524, 60), array(548, 60), array(548, 127), array(16, 127), array(16, 60), array(40, 60)));
    $yes = lang('Yes');
    $no = lang('No');

    return array(
        'id'      => 'pattern-flow-return',
        'title'   => lang('Return arrow'),
        'classes' => array('.pgc-stage', '.pg-look-flow', '.pgc-node', '.wsf-card', '.pgc-edge-dashed', '.wsf-edge-back', '.pgc-edge-line', '.pgc-edge-pill', '.pgc-edge-label', '.wsf-back-row', '.pg-field-label', '.pg-input', '.wsf-number', '.wsf-back-count'),
        'html'    => '<div class="pgc-stage wsf-embed pg-look-flow" style="--pgc-marker:url(#' . $marker . ');height:150px"><div class="pgc-layer" style="width:840px;height:150px">'
            . '<svg class="pgc-edges" width="840" height="150" aria-hidden="true">' . pg_look_examples_flow_marker($marker)
            . pg_look_examples_flow_arrow('M236 60 C284 60 280 60 328 60', 282, 60, '')
            . pg_look_examples_flow_arrow('M524 60 C572 60 568 60 616 60', 570, 60, $yes)
            . pg_look_examples_flow_arrow($back['d'], $back['mx'], $back['my'], $no . ' · ' . "\u{21ba}" . ' 3', true)
            . '</svg><div class="pgc-boxes">'
            . pg_look_examples_flow_card('wsf-group-message', 40, 24, 'bi-envelope', lang('Send an e-mail'), lang('Payment reminder'), lang('To the record\'s contact'), true, true, false)
            . pg_look_examples_flow_card('wsf-group-logic pgc-selected', 328, 24, 'bi-signpost-split', lang('Condition'), lang('Paid?'), lang('The order is paid'), true, true, false)
            . pg_look_examples_flow_card('wsf-group-people', 616, 24, 'bi-check2-square', lang('Task'), lang('Ship the order'), lang('To the warehouse team'), true, true, false)
            . '</div></div></div>'
            . '<div class="pg-card-inner p-4 mt-3" style="max-width:22.5rem">'
            . '<p class="small mb-3">' . h(lang(array('string' => 'This arrow leads back from {var:1} to {var:2}: the boxes from {var:2} to {var:1} run again, then the other arrows of {var:1} go on.', 'vars' => array(lang('Paid?'), lang('Payment reminder'))))) . '</p>'
            . '<div class="wsf-back-row"><label class="pg-field-label mb-0" for="' . $count . '">' . h(lang('At most')) . '</label>'
            . '<input class="pg-input pg-input-sm wsf-number wsf-back-count" type="number" min="1" max="50" step="1" required value="3" id="' . $count . '" aria-invalid="false">'
            . '<span class="small">' . h(lang('times')) . '</span></div></div>'
            . '<p class="pg-text-meta">' . h(lang('From the Flows canvas: an arrow drawn to a box before the one it leaves leads back. It is dashed in the arrows\' own colour round the boxes it runs again, under them left to right and beside them on the right top to bottom, never routed; its pill says "↺ n" after the outcome, "↺ ?" while it has no count. It takes no "+". Its form says what runs again and asks "At most [n] times", 1 to 50, required; its box\'s Next list says "then back to …, at most n times" with the same row.')) . '</p>',
    );
}

/**
 * A flow laid out top to bottom (#15605) in a run: the ports on the head
 * and the foot (.wsf-down), the arrows from foot to head, a return arrow
 * beside the boxes, and the pass of each returned box ("2 of 4").
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_flow_down_pattern($p)
{
    $marker = $p . '-flow-down-arrow';
    // Rows 176 apart (WS_FLOW_LAYOUT_DOWN_STEP). The return arrow leaves
    // the Condition's foot, goes 24 down, 24 right of the boxes, up 24
    // over the reminder and into its head.
    $back = pg_look_examples_flow_way(array(array(122, 288), array(122, 312), array(244, 312), array(244, 16), array(122, 16), array(122, 40)));
    $badge = function ($status, $icon, $word, $pass = '') {
        return '<span class="wsf-run-badge wsf-run-' . $status . '"><i class="bi ' . $icon . '" aria-hidden="true"></i>' . h($word) . '</span>'
            . (($pass !== '') ? '<span class="pg-pill wsf-run-pass">' . h($pass) . '</span>' : '');
    };
    $pass = lang(array('string' => '{var:1} of {var:2}', 'vars' => array(2, 4)));

    return array(
        'id'      => 'pattern-flow-down',
        'title'   => lang('Top to bottom'),
        'classes' => array('.wsf-down', '.wsf-run-view', '.pgc-port-in', '.pgc-port-out', '.wsf-run-badge', '.wsf-run-done', '.wsf-run-running', '.wsf-run-none', '.wsf-run-pass', '.pg-pill'),
        'html'    => '<div class="wsf-run-view"><div class="pgc-stage wsf-embed pg-look-flow wsf-down" style="--pgc-marker:url(#' . $marker . ');height:480px"><div class="pgc-layer" style="width:320px;height:480px">'
            . '<svg class="pgc-edges" width="320" height="480" aria-hidden="true">' . pg_look_examples_flow_marker($marker)
            . pg_look_examples_flow_arrow('M122 112 C122 160 122 168 122 216', 122, 164, '')
            . pg_look_examples_flow_arrow('M122 288 C122 336 122 344 122 392', 122, 340, lang('Yes'))
            . pg_look_examples_flow_arrow($back['d'], $back['mx'], $back['my'], lang('No') . ' · ' . "\u{21ba}" . ' 3', true)
            . '</svg><div class="pgc-boxes">'
            . pg_look_examples_flow_card('wsf-group-message wsf-run-done', 24, 40, 'bi-envelope', lang('Send an e-mail'), lang('Payment reminder'), lang('To the record\'s contact'), true, true, false,
                $badge('done', 'bi-check-circle-fill', lang('Done'), $pass), lang('Done') . '. ' . $pass . '.')
            . pg_look_examples_flow_card('wsf-group-logic wsf-run-running', 24, 216, 'bi-signpost-split', lang('Condition'), lang('Paid?'), lang('The order is paid'), true, true, false,
                $badge('running', 'bi-arrow-repeat', lang('Running'), $pass), lang('Running') . '. ' . $pass . '.')
            . pg_look_examples_flow_card('wsf-group-people wsf-run-none', 24, 392, 'bi-check2-square', lang('Task'), lang('Ship the order'), lang('To the warehouse team'), true, true, false,
                $badge('none', 'bi-circle', lang('Not reached yet')), lang('Not reached yet') . '.')
            . '</div></div></div></div>'
            . '<p class="pg-text-meta">' . h(lang('From the Flows canvas: "Top to bottom" beside Tidy lays a flow out in rows. The in port moves to the middle of a box\'s head, the out port to the middle of its foot; an arrow leaves the foot and comes into the next box\'s head, its pill at its middle. Switching asks once whether the boxes are laid out again.')) . '</p>'
            . '<p class="pg-text-meta">' . h(lang('In a run, a box a return arrow runs again shows its pass beside its state, on the canvas and in the List view: "2 of 4" is its second time of at most four, the first run and the arrow\'s three returns.')) . '</p>',
    );
}

/**
 * "Variables" in the flow name's window (#15760): a row a variable with its
 * value now, the pencil that corrects it and ×; one the live version does
 * not hold yet says what it starts at; "Add a variable" under them.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_flow_variables_pattern($p)
{
    $help = $p . '-flow-var-name-help';
    $icon = function ($icon, $label) {
        return '<button type="button" class="pg-icon-button pg-icon-button-sm" title="' . h($label) . '" aria-label="' . h($label) . '"><i class="bi ' . $icon . '" aria-hidden="true"></i></button>';
    };
    $row = function ($name, $kind_icon, $kind, $line, $stored) use ($icon) {
        $words = $name . ' · ' . $kind;

        return '<div class="wsf-link-row"><i class="bi ' . $kind_icon . '" aria-hidden="true"></i>'
            . '<div class="flex-grow-1 min-w-0" title="' . h($words . $line) . '"><div class="text-truncate">' . h($words) . '</div>'
            . '<div class="pg-text-meta fg-secondary text-truncate">' . h($line) . '</div></div>'
            . ($stored ? $icon('bi-pencil', lang(array('string' => 'Correct the value of {var:1}', 'vars' => $name))) : '')
            . $icon('bi-x-lg', lang(array('string' => 'Remove the variable {var:1}', 'vars' => $name)))
            . '</div>';
    };

    return array(
        'id'      => 'pattern-flow-variables',
        'title'   => lang('Flow variables'),
        'classes' => array('.wsf-pop', '.wsf-variables', '.wsf-side-sub', '.wsf-link-row', '.wsf-link-add', '.wsf-connect', '.pg-icon-button', '.pg-input', '.pg-field-help'),
        'html'    => '<section class="wsf-pop wsf-pop-flow" role="dialog" aria-label="' . h(lang('About this flow')) . '" style="position: relative; top: auto"><div class="wsf-variables mb-5">'
            . '<h3 class="wsf-side-sub">' . h(lang('Variables')) . '</h3>'
            . '<p class="pg-text-meta fg-secondary mb-2">' . h(lang('Values kept on the flow between its runs. Every box can read one; a Set a variable box changes it.')) . '</p>'
            . $row('reminders_sent', 'bi-123', lang('Number'), lang(array('string' => 'Now {var:1}', 'vars' => 12)) . ' · 17.12.2026 09:40 · Ayşe Demir', true)
            . $row('last_code', 'bi-fonts', lang('Text'), lang(array('string' => 'Starts at {var:1} when the flow is published', 'vars' => '—')), false)
            . '<div class="wsf-link-add flex-wrap">'
            . '<input type="text" class="pg-input pg-input-sm wsf-connect" maxlength="32" placeholder="' . h(lang('Name')) . '" aria-label="' . h(lang('Name')) . '" aria-describedby="' . $help . '">'
            . '<select class="pg-input pg-input-sm" aria-label="' . h(lang('Kind')) . '"><option value="number" selected>' . h(lang('Number')) . '</option><option value="text">' . h(lang('Text')) . '</option></select>'
            . '<input type="text" class="pg-input pg-input-sm wsf-connect" maxlength="255" placeholder="' . h(lang('Start value')) . '" aria-label="' . h(lang('Start value')) . '">'
            . '<button type="button" class="pg-button pg-button-ghost pg-button-sm"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('Add a variable')) . '</button>'
            . '<p class="pg-field-help w-100 mb-0" id="' . $help . '">' . h(lang('Small letters, digits and _, starting with a letter, at most 32 characters.')) . '</p>'
            . '</div></div></section>'
            . '<p class="pg-text-meta">' . h(lang('From the flow name\'s window, after Leaving the flow: one row a variable, its name and kind, then its value now with when and by whom it last changed. The pencil, on a variable the live version holds, asks for a new value and writes a Site Log line; × removes it from the draft. One the live version does not hold yet says what it starts at. "Add a variable" takes a name, a kind and a start value, up to 20.')) . '</p>',
    );
}

/**
 * The Flows canvas's box as a card (workspace_flow.js, cardFace()), still: a
 * chosen Condition whose two arrows carry their outcome on a pill, an End,
 * an e-mail box with a problem and a value box, at the canvas's own sizes.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_flow_box_pattern($p)
{
    $box = 'pg_look_examples_flow_card';
    // An arrow from the Condition's out port (212, 100) to a box's left
    // edge, its outcome on a pill at its middle, as edgePill() measures it.
    $arrow = function ($y, $outcome) {
        $width = (int) ceil(mb_strlen($outcome) * 6.2) + 14;
        $middle = (100 + $y) / 2;

        return '<g class="pgc-edge"><path class="pgc-edge-line" d="M212 100 C260 100 240 ' . $y . ' 288 ' . $y . '"/>'
            . '<rect class="pgc-edge-pill" x="' . (250 - $width / 2) . '" y="' . ($middle - 9) . '" width="' . $width . '" height="18" rx="9"/>'
            . '<text class="pgc-edge-label" x="250" y="' . ($middle + 4) . '" text-anchor="middle">' . h($outcome) . '</text></g>';
    };
    $marker = $p . '-flow-arrow';

    return array(
        'id'      => 'pattern-flow-box',
        'title'   => lang('Flow box'),
        'classes' => array('.pgc-stage', '.pg-look-flow', '.pgc-node', '.wsf-card', '.pg-icon-tile', '.wsf-node-tile', '.wsf-node-text', '.wsf-node-head', '.wsf-node-kind', '.wsf-node-title', '.wsf-node-meta', '.wsf-node-warn', '.wsf-bad', '.pgc-selected', '.wsf-group-logic', '.wsf-group-message', '.wsf-group-values', '.pgc-port-in', '.pgc-port-out', '.pgc-edge-line', '.pgc-edge-pill', '.pgc-edge-label'),
        'html'    => '<div class="pgc-stage wsf-embed pg-look-flow" style="--pgc-marker:url(#' . $marker . ')"><div class="pgc-layer" style="width:500px;height:266px">'
            . '<svg class="pgc-edges" width="500" height="266" aria-hidden="true"><defs><marker id="' . $marker . '" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path class="pgc-arrowhead" d="M0 0L10 5L0 10z"/></marker></defs>'
            . $arrow(52, lang('Yes')) . $arrow(172, lang('No')) . '</svg>'
            . '<div class="pgc-boxes">'
            . $box('wsf-group-logic pgc-selected', 16, 64, 'bi-signpost-split', lang('Condition'), lang('Placed an order?'), lang('An order in the last 3 days'), true, true, false)
            . $box('wsf-group-logic', 288, 16, 'bi-flag', lang('End'), lang('Placed an order'), lang('The run ends'), true, false, false)
            . $box('wsf-group-message wsf-bad', 288, 136, 'bi-envelope', lang('Send an e-mail'), lang('Discount code'), lang('To the record\'s contact'), true, true, true)
            . $box('wsf-group-values', 16, 178, 'bi-braces', lang('Constants'), lang('Shop links'), lang('Three values'), false, false, false)
            . '</div></div></div>'
            . '<p class="pg-text-meta">' . h(lang('From the Flows canvas: a box is a card with its kind on a tile in its group\'s colour, then the kind, the title and what it does, each cut to the width with the whole text in its tooltip. The out port is a dot on the right edge; the in port shows on pointing. Chosen: the ring. A problem keeps its red line, a value box its dashed border; an arrow of a box with several outcomes carries the outcome on a pill. The List view, the run view and the read-only card draw the same box.')) . '</p>',
    );
}

/**
 * The work card of a "Complete with an assistant" box (assist_card.php): the
 * one message its job keeps up to date in the report channel, drawn by the
 * same function as in the channel, Working, Waiting and Done.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_assist_card_pattern($p)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    $now = 100000;
    $job = function ($id, $status, $outcome, $fields = array()) use ($now) {
        return $fields + array(
            'id' => $id, 'flow_id' => 1, 'run_id' => $id, 'node_id' => 'job', 'mode' => 'list', 'status' => $status, 'outcome' => $outcome, 'error' => '',
            'config' => json_encode(array('box_title' => lang('Blog upkeep'), 'flow_name' => lang('Daily upkeep'))), 'log' => '', 'summary' => '',
            'decide_until' => 0, 'started_at' => $now - 252, 'finished_at' => 0, 'tokens_in' => 0, 'tokens_out' => 0, 'left_over' => 0,
        );
    };
    $titles = array('Winter garden care guide', '2026 shipping rates', 'About us', 'Summer campaign 2024', 'Contact', 'Opening hours');
    $items = function ($statuses) use ($titles) {
        $list = array();

        foreach ($statuses as $i => $status) {
            $list[] = array('id' => $i + 1, 'position' => $i + 1, 'record_type' => 'page', 'record_id' => $i + 1, 'title' => $titles[$i % count($titles)] . ($i >= count($titles) ? ' ' . ($i + 1) : ''),
                'status' => $status[0], 'note' => '', 'question' => $status[1] ?? '');
        }

        return $list;
    };
    $change = function ($record, $status, $can, $by = '') {
        return array(
            array('id' => $record, 'record_type' => 'page', 'record_id' => $record, 'status' => $status, 'error' => ''),
            array('id' => $record, 'type_label' => lang('Page'), 'reason' => lang('Shorter meta description'), 'can_apply' => $can, 'can_dismiss' => $can, 'decided_by' => $by),
        );
    };
    // A change the job applied itself, Undo open; or undone by a person.
    $applied = function ($record, $status) {
        return array(
            array('id' => $record, 'record_type' => 'page', 'record_id' => $record, 'status' => $status, 'error' => ''),
            array('id' => $record, 'type_label' => lang('Page'), 'reason' => lang('Shorter meta description'), 'by_agent' => true, 'can_undo' => ($status === 'applied'),
                'decided_by' => 'Ayşe', 'undone_by' => ($status === 'undone') ? 'Erdal' : '', 'undone' => ($status === 'undone') ? '09:41' : ''),
        );
    };
    $card = function ($row, $statuses, $pairs, $made = array(), $pictures = array()) use ($items, $now) {
        $changes = array();
        $entries = array();

        foreach ($pairs as $pair) {
            $changes[] = $pair[0];
            $entries[$pair[0]['id']] = $pair[1];
        }

        $reader = array('told' => true, 'sees' => array('page' => true), 'may_stop' => true, 'run_url' => '#', 'actor' => 'Ayşe', 'stopped_by' => '');

        $data = ws_assist_card_data($row, $items($statuses), $changes, $entries, $reader, $now);

        // The first proposal of the waiting card puts pictures on its record.
        if ($made && $pictures) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_card.php');
            $data['rows'][0]['pictures_html'] = ws_assist_picture_row_html($pictures);
            // An article the Site keeper researched names its pages.
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_research_record.php');
            $data['rows'][0]['sources_html'] = ws_keeper_research_sources_html(array('https://garden.example/winter/pruning', 'https://weather.example/archive/2026/first-frost-dates-of-the-region-by-district-and-altitude'));
        }

        return ws_assist_card_html(array('made' => $made, 'base' => '') + $data);
    };
    $question = json_encode(array('text' => lang('The campaign is over. Take the page out of search?'), 'choices' => array(lang('Take out'), lang('Add a note'))));
    $long = array_fill(0, 12, array('nothing'));
    // The second proposal of the waiting card was cut off while it was written.
    $cut = ws_assist_log_line(array('t' => $now, 'kind' => 'not_applied', 'values' => array('change' => 2, 'why' => 'cut'), 'tokens' => 0, 'item' => 2));
    // What the run made: a picture, a design with a long name that its reader
    // may change, and one whose folder is closed to them.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_making.php');
    $thumb = 'data:image/svg+xml,' . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 56 40"><path fill="#7c9cbf" d="M0 0h56v40H0z"/><path fill="#dfe8f1" d="m0 40 18-20 12 12 10-8 16 16z"/></svg>');
    $made = array();

    foreach (array(array('picture', 'winter-garden.png', false), array('design', 'winter-garden-care-guide-cover-for-the-blog-and-the-newsletter.png', true)) as $i => $one) {
        $made[] = array('thumb' => $thumb, 'url' => '#', 'edit' => $one[2] ? '#' : '')
            + ws_assist_made_row(array('kind' => $one[0], 'file_id' => $i + 1, 'width' => 1200, 'height' => 675), array('name' => $one[1], 'edit' => $one[2]), '');
    }

    $made[] = ws_assist_made_row(array('kind' => 'design', 'file_id' => 3), null, 'folder');

    // A proposal that puts one of them and a free photo in place of a picture.
    $picture = function ($title, $alt, $credit, $new) use ($thumb) {
        return array('id' => '', 'title' => $title, 'alt' => $alt, 'credit' => $credit, 'thumb' => $thumb, 'note' => '', 'new' => $new);
    };
    $pictures = array(array('from' => array($picture('winter.jpg', '', '', false)), 'to' => array(
        $picture('winter-garden.png', lang('Snow on a garden fence'), '', true),
        $picture('garden.jpg', lang('A garden in winter'), lang(array('string' => 'Photo by {var:1} via Openverse', 'vars' => 'Ada Example')) . ' · ' . lang('CC0 (no rights reserved)'), true),
    )));

    // A page design it proposes stands under the card, drawn by designNode().
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');
    $button = function ($look, $icon, $text) {
        return '<button type="button" class="pg-button ' . $look . ' pg-button-sm"><i class="bi ' . $icon . '" aria-hidden="true"></i>' . h($text) . '</button>';
    };
    $design = $card($job(4, 'waiting', '', array('decide_until' => $now + 20 * 3600)), array(array('proposed')),
            array(array(ws_assist_design_row(array('id' => 1, 'page_id' => 1, 'status' => 'pending', 'error' => '', 'assist_job_id' => 4)), array())))
        . '<div class="ws-drafts ws-changes ws-design ws-assist-designs"><div class="ws-drafts-title">' . h(lang('Page change Pinegrap AI proposes')) . '</div>'
        . '<div class="ws-draft ws-change ws-change-pending pg-card-inner"><div class="ws-draft-head"><i class="bi bi-palette" aria-hidden="true"></i><b class="ws-change-record">' . h($titles[0]) . '</b></div>'
        . '<div class="ws-draft-text">' . h(lang('A larger heading and a new section on what is on offer.')) . '</div><div class="ws-draft-actions">' . $button('pg-button-ghost', 'bi-eye', lang('Preview in the editor'))
        . $button('pg-button-fill', 'bi-check2', lang('Apply to the page')) . $button('pg-button-ghost', 'bi-x-lg', lang('Dismiss')) . '</div></div></div>';

    return array(
        'id'      => 'pattern-assist-card',
        'title'   => lang('Assistant work card'),
        'classes' => array('.pg-card-inner', '.ws-assist-card', '.ws-assist-head', '.ws-assist-mark', '.ws-assist-title', '.ws-assist-pill', '.ws-assist-progress', '.ws-assist-line', '.ws-assist-made-head', '.ws-assist-made-row', '.ws-assist-made-thumb', '.ws-assist-pics', '.ws-assist-pic', '.ws-assist-sources', '.ws-assist-rows', '.ws-assist-row', '.ws-assist-row-text', '.ws-assist-row-title', '.ws-assist-row-side', '.ws-assist-question', '.ws-assist-question-head', '.ws-assist-question-text', '.ws-assist-choices', '.ws-assist-stats', '.ws-assist-foot', '.ws-assist-note', '.ws-assist-time', '.ws-assist-designs', '.pg-pill', '.pg-icon-tile', '.pg-icon-button'),
        'html'    => '<div class="d-flex flex-column gap-3">' . $card($job(1, 'running', ''), array(array('applied'), array('proposed'), array('nothing'), array('running'), array('queued'), array('queued')), array($change(1, 'applied', true, 'Erdal'), $change(2, 'pending', true)))
            . $card($job(2, 'waiting', '', array('decide_until' => $now + 23 * 3600, 'log' => $cut)), array_merge(array(array('proposed'), array('proposed'), array('nothing'), array('question', $question), array('skipped')), $long), array($change(1, 'pending', true), $change(2, 'pending', true)), $made, $pictures)
            . $card($job(3, 'done', 'changed', array('finished_at' => $now, 'tokens_in' => 18000, 'tokens_out' => 200)), array_merge(array(array('applied'), array('rejected'), array('applied'), array('applied')), $long),
                array($change(1, 'applied', false, 'Erdal'), $change(2, 'dismissed', false), $applied(3, 'applied'), $applied(4, 'undone'))) . '<div>' . $design . '</div></div>'
            . '<p class="pg-text-meta">' . h(lang('From a flow\'s report channel: the one message of an assistant\'s job, kept up to date while it works. Working shows the bar and the record in hand; Waiting a row a proposal with See the difference, Approve and Dismiss, the questions and Approve all; Done what was applied and the run\'s figures. A reader sees only the buttons of what they may decide.')) . '</p>'
            . '<p class="pg-text-meta">' . h(lang('A change the job applied itself where its area is at Applies has Undo for 7 days, then reads Undone with who and when; Undo this run puts back every change of the run still open.')) . '</p>'
            . '<p class="pg-text-meta">' . h(lang('A page design the job proposes is decided under the card, in the same look: its row in the card only says where it stands.')) . '</p>',
    );
}

/**
 * The job record of a "Complete with an assistant" box in a flow's run view
 * (assist_record.php, assistRecord() in workspace_flow.js): a finished list
 * job with a line of each kind, and a job that never started.
 *
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_assist_record_pattern()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    $start = mktime(9, 0, 0, 12, 3, 2026);
    $line = function ($at, $kind, $values = array(), $item = 0, $advisor = 0) use ($start) {
        return ws_assist_log_line(array('t' => $start + $at, 'kind' => $kind, 'values' => $values, 'tokens' => 0, 'item' => $item, 'advisor' => $advisor));
    };
    $page = function ($id) {
        return array('record_type' => 'page', 'record_id' => $id);
    };
    $titles = array(lang('Winter garden care guide'), lang('2026 shipping rates'), lang('About us'), lang('Opening hours'), lang('Summer campaign 2024'));
    $items = array();

    foreach (array(array('applied', 1240), array('skipped', 0), array('skipped', 0), array('rejected', 910), array('question', 420)) as $i => $item) {
        $items[] = array('id' => $i + 1, 'position' => $i + 1, 'record_type' => 'page', 'record_id' => $i + 1, 'title' => $titles[$i], 'status' => $item[0], 'tokens' => $item[1]);
    }

    $log = $line(2, 'started', array('assistant' => 'ai', 'mode' => 'list', 'taken' => 5, 'left_over' => 3)) . $line(4, 'memory_read', array('ids' => array(1, 2)))
        . $line(9, 'record_read', $page(1), 1, 24000) . $line(40, 'proposed', $page(1) + array('change' => 5121), 1) . $line(70, 'skipped', $page(2), 2) . $line(70, 'skipped', $page(3), 3)
        . $line(80, 'record_read', $page(4), 4, 17000) . $line(96, 'proposed', $page(4) + array('change' => 5122), 4)
        . $line(104, 'refused', array('tool' => 'propose_change', 'record_type' => 'product', 'action' => 'update', 'record_id' => 8))
        . $line(130, 'record_read', $page(5), 5) . $line(150, 'question', $page(5), 5) . $line(254, 'waiting', array('pending' => 2))
        . $line(2463, 'decided', array('change' => 5121, 'status' => 'applied'))
        . $line(2465, 'not_applied', $page(4) + array('change' => 5122, 'error' => lang(array('string' => 'The record changed after {var:1} proposed this, so it was not applied. Ask {var:1} again.', 'vars' => 'Pinegrap AI'))), 4) . $line(2470, 'decided', array('change' => 5122, 'status' => 'dismissed')) . $line(2471, 'ended', array('outcome' => 'changed'));
    $job = array('id' => 1, 'mode' => 'list', 'status' => 'done', 'outcome' => 'changed', 'error' => '', 'config' => '{"advisor_tokens":{"1":24000,"2":17000}}', 'log' => $log, 'started_at' => $start, 'finished_at' => $start + 252,
        'tokens_in' => 18000, 'tokens_out' => 200);
    $changes = array(array('id' => 5121, 'record_type' => 'page', 'record_id' => 1, 'status' => 'applied'), array('id' => 5122, 'record_type' => 'page', 'record_id' => 4, 'status' => 'dismissed'));
    $reader = array('told' => true, 'sees' => array('page' => true), 'assistant' => 'Pinegrap AI', 'memory' => array(lang('Blog writing rules'), lang('Brand voice')), 'names' => array(), 'errors' => true, 'card_url' => '#', 'undo_run' => 1);
    $kicker = lang(array('string' => 'Job record · {var:1} · version {var:2}', 'vars' => array(pg_short_time_text($start), 4)));
    // A run of the Site keeper that searched the web before it wrote.
    $passes = $line(2, 'started', array('assistant' => 'ai', 'mode' => 'one')) . $line(3, 'pass', array('part' => 'research')) . $line(9, 'pass_read', array('source' => 'search', 'name' => lang('Winter garden care guide')))
        . $line(21, 'pass_read', array('source' => 'web', 'name' => 'garden.example/winter/pruning', 'facts' => 4)) . $line(30, 'pass_read', array('source' => 'web', 'name' => 'old.example/frost', 'refused' => 'refused'))
        . $line(38, 'left_out', array('name' => 'garden.example/winter/pruning', 'why' => 'undecided'))
        . $line(44, 'pass', array('part' => 'writing', 'facts' => 4)) . $line(52, 'source_read', array('source' => 'web', 'name' => 'garden.example/winter/pruning', 'bytes' => 1430, 'cut' => false))
        . $line(90, 'pass', array('part' => 'check')) . $line(90, 'second_asked', array('changes' => array(1), 'name' => 'Pinegrap AI')) . $line(104, 'second', array('ok' => 1, 'name' => 'Pinegrap AI')) . $line(105, 'waiting', array('pending' => 1));
    $researched = ws_assist_record_data(array('id' => 3, 'mode' => 'one', 'status' => 'waiting', 'outcome' => '', 'error' => '', 'config' => '', 'log' => $passes, 'started_at' => $start, 'finished_at' => 0, 'tokens_in' => 21000, 'tokens_out' => 900),
        array(array('status' => 'proposed') + $items[0]), array(array('id' => 5123, 'record_type' => 'page', 'record_id' => 1, 'status' => 'pending')), array('undo_run' => 0, 'card_url' => '') + $reader, $start + 105);
    $never = ws_assist_record_data(array('id' => 2, 'mode' => 'list', 'status' => 'failed', 'outcome' => 'failed', 'error' => lang('The assistant cannot write in the report channel.'), 'log' => '',
        'started_at' => $start, 'finished_at' => $start), array(), array(), array('card_url' => '') + $reader, $start);

    return array(
        'id'      => 'pattern-assist-record',
        'title'   => lang('Assistant job record'),
        'classes' => array('.wsf-assist-record', '.wsf-assist-record-head', '.wsf-assist-record-words', '.wsf-assist-record-kicker', '.wsf-assist-record-title', '.wsf-assist-figures', '.wsf-assist-advisor', '.wsf-assist-log', '.wsf-assist-line', '.wsf-assist-line-under', '.wsf-assist-pass', '.wsf-assist-line-time', '.wsf-assist-line-tile', '.wsf-assist-line-text', '.wsf-assist-line-tokens', '.wsf-assist-line-advisor', '.wsf-assist-record-empty', '.wsf-assist-record-foot', '.pg-figure-grid', '.pg-pill', '.pg-icon-tile'),
        'html'    => '<div class="d-flex flex-wrap gap-3 align-items-start"><div style="width: 320px; max-width: 100%">' . ws_assist_record_html(ws_assist_record_data($job, $items, $changes, $reader, $start), $kicker) . '</div>'
            . '<div style="width: 320px; max-width: 100%">' . ws_assist_record_html($never, $kicker) . '</div>'
            . '<div style="width: 320px; max-width: 100%">' . ws_assist_record_html($researched, $kicker) . '</div></div>'
            . '<p class="pg-text-meta">' . h(lang('From a flow\'s run view, under an assistant box\'s result: the job\'s figures, then its log a row a line with the time, a tile by the line\'s kind, the sentence and the tokens it cost. A refusal is rose, a question violet, a proposal amber, an applied change teal. A job that never started says why in place of the log.')) . '</p>'
            . '<p class="pg-text-meta">' . h(lang('A run that searched the web first has a line of its own for the research, the writing and the check; what the research searched and read stands under it.')) . '</p>',
    );
}

/**
 * The main menu's row icon (pg_menu_icon(), pg_menu_icon_tile()): a tile in
 * each category's colour with one of its rows' drawings. Pointing at an item
 * or focusing it plays the icon's move, as on a menu row; the Automation
 * flows item carries data-pg-flows-running, so its dot runs the connector.
 *
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_menu_icon_pattern()
{
    $rows = array(
        array('top', 'flows', lang('Automation flows')),
        array('content', 'calendars', lang('Calendars')),
        array('design', 'design', lang('Page Design Studio')),
        array('ecommerce', 'products', lang('Products')),
        array('accounting', 'erp', lang('Resource planning (ERP)')),
        array('marketing', 'communication', lang('Communication')),
        array('system', 'tools', lang('System tools')),
    );
    $items = '';

    foreach ($rows as $row) {
        $tile = str_replace('pg-mi-tile me-3', 'pg-mi-tile', pg_menu_icon_tile(pg_menu_icon($row[1], '', ''), $row[0]));
        $items .= '<span class="pg-look-tile pg-look-mi-item" tabindex="0"' . (($row[1] === 'flows') ? ' data-pg-flows-running' : '') . '>'
            . $tile . '<span class="pg-text-meta">' . h($row[2]) . '</span></span>';
    }

    // A row at rest beside the open row: the open one's tile is filled with
    // the tone and the row takes the quiet fill, as in the menu.
    $open = '';

    foreach (array('', ' pg-look-mi-open') as $state) {
        $open .= '<span class="pg-look-mi-row' . $state . '">'
            . pg_menu_icon_tile(pg_menu_icon('products', '', ''), 'ecommerce')
            . '<span>' . h(lang('Products')) . '</span></span>';
    }

    return array(
        'id'      => 'pattern-menu-icon',
        'title'   => lang('Menu row icon'),
        'classes' => array('.pg-look-mi', '.pg-look-mi-item', '.pg-look-mi-row', '.pg-look-mi-open', '.pg-mi', '.pg-mi-tile', '.pg-mi-f', '.pg-mi-h', '.pg-mi-date'),
        'html'    => '<div class="pg-look-line pg-look-mi">' . $items . '</div>'
            . '<div class="pg-look-line pg-look-mi">' . $open . '</div>'
            . '<p class="pg-text-meta">' . h(lang('From the main menu: one line drawing on a tile in the colour of the row\'s category. Pointing at a row or focusing it plays its icon\'s one move, half a second; nothing loops but a live part, the running flow\'s dot. With less motion asked for, nothing moves.')) . '</p>'
            . '<p class="pg-text-meta">' . h(lang('The open row, second beside a row at rest: its tile filled with the colour and the drawing white (the menu\'s ground in the dark theme), the row a quiet grey fill with dark words. A panel\'s current entry is drawn the same way; pointing never fills a tile.')) . '</p>',
    );
}

/**
 * A person's own status (person_status_screen.php, workspace.js): the Status
 * dialog's six kinds as the choice cards three across, a name with the mark
 * of its status beside it, and the person card's line under the title.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_person_status_pattern($p)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/person_status_screen.php');

    $looks = ws_person_status_looks();
    $cards = '';

    foreach (pg_person_status_kinds() as $kind => $label) {
        $id = $p . '_look_status_' . $kind;
        $cards .= '<div class="form-field form-field-card">'
            . '<input class="radio" type="radio" name="' . $p . '_look_status" value="' . h($kind) . '" id="' . $id . '"' . (($kind === 'out') ? ' checked' : '') . '>'
            . '<label class="pg-start-head" for="' . $id . '"><span class="pg-icon-tile pg-tone-' . $looks[$kind][1] . '" aria-hidden="true"><i class="bi ' . $looks[$kind][0] . '"></i></span>'
            . '<strong>' . h($label) . '</strong><span class="pg-start-mark" aria-hidden="true"><i class="bi bi-check"></i></span></label>'
            . '</div>';
    }

    $kinds = pg_person_status_kinds();
    $words = $kinds['out'] . ' ' . lang(array('string' => 'until {var:1} today', 'vars' => array('18:00')));
    $mark = '<span class="ws-person-status-mark pg-tone-amber" title="' . h($words) . '"><i class="bi bi-door-open ws-person-status-ink" aria-hidden="true"></i><span class="visually-hidden"> (' . h($words) . ')</span></span>';

    return array(
        'id'      => 'pattern-person-status',
        'title'   => lang('Status'),
        'classes' => array('.ws-person-status-dialog', '.pg-start-choice', '.ws-person-status-mark', '.ws-person-status-ink', '.ws-person-status-line'),
        'html'    => '<div class="ws-person-status-dialog"><fieldset><legend class="visually-hidden">' . h(lang('Your status')) . '</legend><div class="pg-start pg-start-choice">' . $cards . '</div></fieldset></div>'
            . '<div class="pg-look-line"><strong>' . h(lang('A team member')) . '</strong>' . $mark . '</div>'
            . '<div class="ws-person-status-line">' . $mark . '<span>' . h($words) . '</span><button type="button" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Change')) . '</button></div>'
            . '<p class="pg-text-meta">' . h(lang('A person\'s own status: the kind\'s icon in its tone beside a name, its words in the tooltip and for screen readers; the dot on the face stays the heartbeat.')) . '</p>',
    );
}

/**
 * The agent marks (agent_marks.php): a line a size, each with a person's
 * round face first and every mark after it, in the cut that size takes.
 * The largest line names them.
 *
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_agent_marks_pattern()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_marks.php');

    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $lines = '';

    foreach (array(56, 34, 26, 18) as $size) {
        // The largest line writes each name under its picture; the others
        // give it as the picture's own text.
        $named = ($size === 56);
        $under = function ($picture, $name) use ($named) {
            return $named ? '<span class="pg-look-tile">' . $picture . '<span class="pg-text-meta">' . h($name) . '</span></span>' : $picture;
        };
        $person = pg_avatar_markup(array('initials' => 'AD', 'tone' => 1, 'avatar_kind' => 'contact', 'name' => $named ? '' : lang('A person')));
        $items = $under(str_replace('<span class="avatar', '<span style="--bs-avatar-size:' . $size . 'px" class="avatar', $person), lang('A person'));

        foreach (pg_agent_marks() as $mark => $name) {
            $items .= $under('<img src="' . h($base . pg_agent_mark_path($mark, $size)) . '" width="' . $size . '" height="' . $size . '" alt="' . ($named ? '' : h(lang($name))) . '">', lang($name));
        }

        $lines .= '<div class="pg-look-line">' . $items . '</div>';
    }

    return array(
        'id'      => 'pattern-agent-marks',
        'title'   => lang('Agent marks'),
        'classes' => array('.pg-look-line', '.pg-look-tile', '.avatar', 'pg_agent_mark_file()'),
        'html'    => $lines
            . '<p class="pg-text-meta">' . h(lang('Round is a person; a hexagon is another company\'s model or an agent. 56 px on a card, 34 at the head of a line, 26 in a list, 18 before a model\'s name; from 34 px down without the light facet.')) . '</p>'
            . '<p class="pg-text-meta">' . h(lang('The file always comes from one function:')) . ' <code>pg_agent_mark_file()</code></p>',
    );
}

/**
 * The Flows canvas's tools (workspace_flow.js, drawPalette() and
 * drawStrip()), still: the add rail at the top left with the list open as
 * a card beside it, one group unfolded and one folded, and the bottom strip
 * with Undo, Redo, the zoom, Fit and the data threads.
 *
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_canvas_tools_pattern()
{
    $icon = function ($icon, $label, $classes = 'pg-icon-button pg-icon-button-sm') {
        return '<button type="button" class="' . $classes . '" title="' . h($label) . '" aria-label="' . h($label) . '"><i class="bi ' . $icon . '" aria-hidden="true"></i></button>';
    };
    $group = function ($group, $name, $label) use ($icon) {
        return $icon($name, $label, 'pg-icon-button wsf-palette-rail-group wsf-group-' . $group);
    };
    $row = function ($group, $icon, $name) {
        return '<button type="button" class="wsf-palette-item wsf-group-' . $group . '" title="' . h($name) . '">'
            . '<span class="pg-icon-tile wsf-palette-tile"><i class="bi ' . $icon . '" aria-hidden="true"></i></span>'
            . '<span class="wsf-palette-name">' . h($name) . '</span></button>';
    };
    $divider = '<span class="wsf-strip-divider" aria-hidden="true"></span>';
    $map = '<div class="wsf-map" role="img" aria-label="' . h(lang('Map of the flow')) . '"><div class="wsf-map-boxes">'
        . '<span class="wsf-map-box" style="left: 10px; top: 40px; width: 18px; height: 7px"></span>'
        . '<span class="wsf-map-box" style="left: 40px; top: 40px; width: 18px; height: 7px"></span>'
        . '<span class="wsf-map-box" style="left: 70px; top: 30px; width: 18px; height: 7px"></span>'
        . '<span class="wsf-map-box" style="left: 70px; top: 52px; width: 18px; height: 7px"></span>'
        . '<span class="wsf-map-box" style="left: 100px; top: 30px; width: 18px; height: 7px"></span>'
        . '<span class="wsf-map-box" style="left: 130px; top: 52px; width: 18px; height: 7px"></span>'
        . '</div><div class="wsf-map-view" style="left: 6px; top: 20px; width: 90px; height: 54px"></div></div>';
    // A row of the narrow strip's More menu; a checked row carries its tick.
    $more_row = function ($icon, $label, $checked = null) {
        return '<li role="none"><button type="button" class="menu-item pg-link-body-emphasis' . ($checked ? ' selected' : '') . '" role="' . (($checked === null) ? 'menuitem' : 'menuitemcheckbox') . '"'
            . (($checked === null) ? '' : ' aria-checked="' . ($checked ? 'true' : 'false') . '"') . '>'
            . '<i class="bi ' . $icon . ' me-1" aria-hidden="true"></i>' . h($label)
            . (($checked === null) ? '' : '<i class="bi bi-check-lg menu-item-check" aria-hidden="true"></i>') . '</button></li>';
    };

    // The layout beside Tidy (layoutChoice()): two icon segments, the
    // flow's own pressed, their names as tooltips and for screen readers.
    $layout = '<div class="pg-seg pg-seg-icons wsf-layout" role="group" aria-label="' . h(lang('Layout')) . '">';

    foreach (array(array(lang('Left to right'), 'bi-arrow-right', 'right', true), array(lang('Top to bottom'), 'bi-arrow-down', 'down', false)) as $item) {
        $layout .= '<button type="button" class="pg-seg-item" title="' . h($item[0]) . '" data-layout="' . $item[2] . '" aria-pressed="' . ($item[3] ? 'true' : 'false') . '">'
            . '<i class="bi ' . $item[1] . '" aria-hidden="true"></i><span class="pg-seg-label">' . h($item[0]) . '</span></button>';
    }

    $layout .= '</div>';

    return array(
        'id'      => 'pattern-canvas-tools',
        'title'   => lang('Canvas tools'),
        'classes' => array('.wsf-palette', '.wsf-palette-rail', '.wsf-palette-rail-open', '.wsf-palette-rail-group', '.wsf-palette-panel', '.wsf-palette-top', '.wsf-palette-search', '.wsf-palette-groups', '.wsf-palette-head', '.wsf-palette-item', '.wsf-palette-tip', '.wsf-strip', '.wsf-strip-row', '.wsf-strip-narrow', '.wsf-strip-more', '.wsf-strip-divider', '.wsf-layout', '.pg-seg-icons', '.pg-seg-label', '.wsf-zoom-label', '.wsf-map', '.wsf-map-boxes', '.wsf-map-box', '.wsf-map-view', '.pg-button-fill', '.pg-icon-button'),
        'html'    => '<div class="pg-look-tools-pair"><div class="pgc-stage pg-look-tools">'
            . '<div class="wsf-palette"><div class="wsf-palette-rail" role="group" aria-label="' . h(lang('Add a box')) . '">'
            . $icon('bi-plus-lg', lang('Add a box'), 'pg-button pg-button-fill wsf-palette-rail-open')
            . $group('message', 'bi-chat-left-text', lang('Message'))
            . $group('people', 'bi-person-check', lang('People and tasks'))
            . $group('logic', 'bi-signpost-split', lang('Logic'))
            . $group('system', 'bi-table', lang('Records and tables'))
            . $group('system', 'bi-plug', lang('System'))
            . $group('values', 'bi-braces', lang('Values'))
            . '</div>'
            . '<div class="wsf-palette-panel" role="region" aria-label="' . h(lang('Add a box')) . '">'
            . '<div class="wsf-palette-top"><h4 class="wsf-palette-title">' . h(lang('Add a box')) . '</h4>' . $icon('bi-x-lg', lang('Close the list of boxes'), 'pg-icon-button pg-icon-button-sm wsf-palette-close') . '</div>'
            . '<input type="search" class="pg-input pg-input-sm wsf-palette-search" placeholder="' . h(lang('Search boxes')) . '" aria-label="' . h(lang('Search boxes')) . '">'
            . '<div class="wsf-palette-groups"><div class="wsf-palette-stage">'
            . '<div class="wsf-palette-stage-head"><span class="wsf-palette-stage-num" aria-hidden="true">2</span><span>' . h(lang('Steps')) . '</span></div>'
            . '<div class="wsf-palette-group"><button type="button" class="wsf-palette-head" aria-expanded="true"><i class="bi bi-chevron-down wsf-palette-chevron" aria-hidden="true"></i><span>' . h(lang('Message')) . '</span></button>'
            . '<div class="wsf-palette-rows">' . $row('message', 'bi-chat-square', lang('Post a message')) . $row('message', 'bi-envelope', lang('Send an e-mail')) . '</div></div>'
            . '<div class="wsf-palette-group"><button type="button" class="wsf-palette-head" aria-expanded="false"><i class="bi bi-chevron-right wsf-palette-chevron" aria-hidden="true"></i><span>' . h(lang('Logic')) . '</span><span class="wsf-palette-count">6</span></button></div>'
            . '</div></div>'
            . '<p class="wsf-palette-tip pg-text-meta"><i class="bi bi-hand-index me-1" aria-hidden="true"></i>' . h(lang('Click or drag onto the canvas')) . '</p>'
            . '</div></div>'
            . '<div class="wsf-strip" role="group" aria-label="' . h(lang('Canvas tools')) . '"><div class="wsf-strip-row">'
            . $icon('bi-arrow-counterclockwise', lang('Undo')) . $icon('bi-arrow-clockwise', lang('Redo change')) . $divider
            . $icon('bi-dash-lg', lang('Zoom out')) . '<span class="wsf-zoom-label">100%</span>' . $icon('bi-plus-lg', lang('Zoom in')) . $icon('bi-arrows-fullscreen', lang('Fit to the screen')) . $divider
            . '<button type="button" class="pg-button pg-button-ghost pg-button-sm wsf-tidy" title="' . h(lang('Place the boxes in columns by the order of their steps; with several boxes chosen, only those')) . '"><i class="bi bi-magic" aria-hidden="true"></i>' . h(lang('Tidy')) . '</button>'
            . $layout
            . str_replace('<button type="button"', '<button type="button" aria-pressed="true"', $icon('bi-bezier2', lang('Data threads')))
            . $icon('bi-sticky', lang('Note'))
            . str_replace('<button type="button"', '<button type="button" aria-pressed="true"', $icon('bi-map', lang('Map of the flow')))
            . '</div></div>'
            . $map
            . '</div>'
            // The narrow shape, on a canvas under 480 px: More open over it,
            // the map above the strip.
            . '<div class="pgc-stage pg-look-tools pg-look-tools-narrow">'
            . '<div class="wsf-strip wsf-strip-narrow" role="group" aria-label="' . h(lang('Canvas tools')) . '"><div class="wsf-strip-row">'
            . $icon('bi-arrow-counterclockwise', lang('Undo')) . $icon('bi-arrow-clockwise', lang('Redo change')) . $divider
            . '<span class="wsf-zoom-label">100%</span>' . $icon('bi-arrows-fullscreen', lang('Fit to the screen')) . $divider
            . $icon('bi-magic', lang('Tidy'), 'pg-icon-button pg-icon-button-sm wsf-tidy')
            . '</div><div class="pg-menu-wrap wsf-strip-more show">'
            . str_replace('<button type="button"', '<button type="button" aria-expanded="true"', $icon('bi-three-dots', lang('More canvas tools')))
            . '<ul class="menu pg-menu-end show pg-look-strip-menu" role="menu" aria-label="' . h(lang('More canvas tools')) . '">'
            . $more_row('bi-plus-lg', lang('Zoom in')) . $more_row('bi-dash-lg', lang('Zoom out'))
            . $more_row('bi-bezier2', lang('Data threads'), true) . $more_row('bi-sticky', lang('Add a note'))
            . $more_row('bi-arrow-down', lang('Top to bottom'), false)
            . $more_row('bi-map', lang('Map of the flow'), true)
            . '</ul></div></div>'
            . $map
            . '</div></div>'
            . '<p class="pg-text-meta">' . h(lang('From the Flows canvas: the add rail floats at the canvas\'s top left, a filled "+" and an icon for each group with its name as tooltip; "+" opens the list as a card beside the rail, a group\'s icon opens it at that group. Esc, a box added or a click on the canvas closes it. The bottom strip, centred over the canvas, holds Undo, Redo, the zoom, Fit, Tidy with the layout beside it ("Left to right", "Top to bottom", the flow\'s own pressed) and the data threads; a pressed tool shows the quiet fill.')) . '</p>'
            . '<p class="pg-text-meta">' . h(lang('Tidy on the strip places the boxes again in columns by the order of their steps, frames round their boxes. The map at the bottom left shows the whole flow small with the part on screen framed; a drag on it moves the canvas. It shows by itself from 12 boxes, or when Map is pressed.')) . '</p>'
            . '<p class="pg-text-meta">' . h(lang('On a canvas under 480 px the strip keeps Undo, Redo, the percent, Fit and Tidy as an icon; Zoom in, Zoom out, Data threads, Add a note, a checked "Top to bottom" and Map go under More, which opens upwards. The map then stands above the strip. At every width the strip stays 8 px inside the canvas and scrolls sideways if a long word still does not fit.')) . '</p>',
    );
}

/**
 * The Flows canvas's add list at an arrow (board B1): the arrow's "+",
 * the dashed "+" after a box, the card with its search, "Often next" and
 * the groups as chips.
 *
 * @return array the pattern's id, title, classes and markup
 */
function pg_look_examples_add_list_pattern()
{
    $row = function ($group, $icon, $name) {
        return '<button type="button" class="wsf-palette-item wsf-add-item wsf-group-' . $group . '" title="' . h($name) . '">'
            . '<span class="pg-icon-tile wsf-palette-tile"><i class="bi ' . $icon . '" aria-hidden="true"></i></span>'
            . '<span class="wsf-palette-name">' . h($name) . '</span></button>';
    };
    $chip = function ($name, $count, $pressed = false) {
        return '<button type="button" class="pg-button pg-button-quiet pg-button-sm wsf-add-chip" aria-pressed="' . ($pressed ? 'true' : 'false') . '">'
            . h($name) . '<span class="wsf-palette-count">' . (int) $count . '</span></button>';
    };
    $plus = function ($class, $label) {
        return '<button type="button" class="wsf-plus ' . $class . '" title="' . h($label) . '" aria-label="' . h($label) . '" style="position: static"><i class="bi bi-plus-lg" aria-hidden="true"></i></button>';
    };

    return array(
        'id'      => 'pattern-add-list',
        'title'   => lang('Add list'),
        'classes' => array('.wsf-plus', '.wsf-out-plus', '.wsf-add-pop', '.wsf-add-find', '.wsf-add-search', '.wsf-add-key', '.wsf-add-list', '.wsf-add-chips', '.wsf-add-chip', '.wsf-palette-stage-head', '.wsf-palette-tip'),
        'html'    => '<div class="d-flex flex-wrap align-items-start gap-4">'
            . '<div class="d-flex gap-3 align-items-center">' . $plus('wsf-edge-plus', lang('Add a box on this arrow')) . $plus('wsf-out-plus', lang('Add a box after {var:1}')) . '</div>'
            . '<div class="wsf-add-pop" role="dialog" aria-label="' . h(lang('Add a box here')) . '" style="position: relative">'
            . '<div class="wsf-add-find"><input type="search" class="pg-input pg-input-sm wsf-add-search" placeholder="' . h(lang('Search boxes')) . '" aria-label="' . h(lang('Search boxes')) . '"><kbd class="wsf-add-key" aria-hidden="true">/</kbd></div>'
            . '<div class="wsf-add-list">'
            . '<h3 class="wsf-palette-stage-head">' . h(lang('Often next')) . '</h3>'
            . $row('logic', 'bi-hourglass-split', lang('Wait')) . $row('logic', 'bi-signpost-split', lang('Condition')) . $row('people', 'bi-check2-square', lang('Task'))
            . '<h3 class="wsf-palette-stage-head">' . h(lang('All')) . '</h3>'
            . '<div class="wsf-add-chips" role="group" aria-label="' . h(lang('All')) . '">' . $chip(lang('Message'), 6, true) . $chip(lang('People and tasks'), 6) . $chip(lang('Logic'), 5) . $chip(lang('System'), 7) . '</div>'
            . '<div class="wsf-palette-rows">' . $row('message', 'bi-chat-square', lang('Post a message')) . $row('message', 'bi-envelope', lang('Send an e-mail')) . '</div>'
            . '</div>'
            . '<p class="wsf-palette-tip pg-text-meta">' . h(lang('Dropping an arrow\'s end on empty space opens this list too.')) . '</p>'
            . '</div></div>'
            . '<p class="pg-text-meta">' . h(lang('From the Flows canvas: pointing at an arrow shows a "+" at its middle; a dashed "+" stands after a box with a free outcome. Either opens this list there: the search ("/" reaches it), "Often next" by the box before, then the groups as chips with their counts. The box chosen cuts the arrow in two; the boxes after it move one column right when there is no room. A on the canvas opens it at the arrow or box chosen.')) . '</p>',
    );
}

/**
 * The Flows canvas's trial (board C1): the bar while the draft is tried,
 * boxes marked as walked and in turn, the panel's steps with Next step and
 * To the end.
 *
 * @return array the pattern's id, title, classes and markup
 */
function pg_look_examples_flow_trial_pattern()
{
    $badge = function ($state, $icon, $word) {
        return '<span class="wsf-run-badge wsf-run-' . $state . '"><i class="bi ' . $icon . '" aria-hidden="true"></i>' . h($word) . '</span>';
    };
    $button = function ($class, $icon, $label) {
        return '<button type="button" class="pg-button pg-button-sm ' . $class . '"><i class="bi ' . $icon . '" aria-hidden="true"></i>' . h($label) . '</button>';
    };

    return array(
        'id'      => 'pattern-flow-trial',
        'title'   => lang('Try the flow'),
        'classes' => array('.wsf-trial', '.wsf-run-badge', '.wsf-run-done', '.wsf-run-skipped', '.wsf-run-running', '.wsf-run-failed', '.pg-button-fill', '.pg-button-quiet', '.pg-button-ghost'),
        'html'    => '<div class="d-flex flex-column gap-4 wsf-trial">'
            . '<div class="d-flex flex-wrap align-items-center gap-3"><span class="small fw-semibold fg-primary"><i class="bi bi-eye me-1" aria-hidden="true"></i>' . h(lang('Trial · nothing is sent')) . '</span>'
            . $button('pg-button-fill', 'bi-x-lg', lang('End the trial')) . '</div>'
            . '<div class="d-flex flex-wrap gap-2">' . $badge('done', 'bi-check-circle-fill', lang('Tried')) . $badge('skipped', 'bi-skip-forward', lang('Passed'))
            . $badge('done', 'bi-check-circle-fill', lang('Yes')) . $badge('failed', 'bi-x-octagon-fill', lang('Would fail')) . $badge('running', 'bi-arrow-right-circle', lang('Next')) . '</div>'
            . '<ol class="list-unstyled small mb-0">'
            . '<li class="mb-3"><div class="d-flex align-items-center gap-2 mb-1">' . $badge('done', 'bi-check-circle-fill', lang('Tried')) . '<span class="fw-semibold">' . h(lang('Send an e-mail')) . '</span></div>'
            . '<div>' . h(lang('To the record\'s contact')) . '</div>' . $button('pg-button-ghost mt-1', 'bi-envelope-open', lang('Preview')) . '</li>'
            . '<li class="d-flex align-items-center gap-2 fg-secondary">' . $badge('running', 'bi-arrow-right-circle', lang('Next')) . '<span>' . h(lang('Task')) . '</span></li>'
            . '</ol>'
            . '<div class="d-flex flex-wrap gap-2">' . $button('pg-button-fill', 'bi-arrow-right', lang('Next step')) . $button('pg-button-quiet', 'bi-skip-end', lang('To the end')) . '</div>'
            . '</div>'
            . '<p class="pg-text-meta">' . h(lang('From the Flows canvas: Try in the bar walks the draft from its start with a record, read-only; the bar says nothing is sent and offers End the trial. The panel lists the steps walked in their Try words, the box in turn, Next step and To the end. On the canvas a walked box wears a tick (a Wait "Passed", a condition its outcome), the box in turn "Next"; the arrows taken are green, the others faint.')) . '</p>',
    );
}

/**
 * The Flows canvas's counts: Counts and the days in the bar, the pills over
 * a box (look A's .pg-pill as buttons), the list of a pill's runs.
 *
 * @return array id, title, classes, html
 */
function pg_look_examples_flow_counts_pattern()
{
    $pill = function ($tone, $label, $pressed) {
        return '<button type="button" class="pg-pill pg-tone-' . $tone . ' wsf-count" aria-pressed="' . ($pressed ? 'true' : 'false') . '">' . h($label) . '</button>';
    };
    $days = function ($n, $pressed) {
        return '<button type="button" class="pg-seg-item" aria-pressed="' . ($pressed ? 'true' : 'false') . '">' . h(lang(array('string' => 'Last {var:1} days', 'vars' => $n))) . '</button>';
    };

    return array(
        'id'      => 'pattern-flow-counts',
        'title'   => lang('Counts'),
        'classes' => array('.wsf-counts', '.wsf-count', '.pg-pill', '.pg-tone-amber', '.pg-tone-gray', '.pg-tone-rose', '.pg-seg', '.wsf-run-item'),
        'html'    => '<div class="d-flex flex-column gap-4">'
            . '<div class="d-flex flex-wrap align-items-center gap-3"><button type="button" class="pg-button pg-button-quiet pg-button-sm fg-primary" aria-pressed="true"><i class="bi bi-bar-chart" aria-hidden="true"></i>' . h(lang('Counts')) . '</button>'
            . '<div class="pg-seg" role="group">' . $days(7, false) . $days(30, true) . '</div></div>'
            . '<div class="d-flex flex-wrap gap-2 wsf-counts-sample">' . $pill('amber', lang(array('string' => '{var:1} waiting', 'vars' => 12)), true)
            . $pill('gray', lang(array('string' => '{var:1} passed', 'vars' => 116)), false) . $pill('rose', lang(array('string' => '{var:1} failed', 'vars' => 3)), false) . '</div>'
            . '<ul class="list-unstyled mb-0 wsf-run-list"><li><button type="button" class="wsf-run-item"><span class="wsf-run-item-top"><span class="fw-semibold">Ayşe Demir</span><i class="bi bi-chevron-right ms-auto fg-secondary" aria-hidden="true"></i></span>'
            . '<span class="wsf-run-item-line">' . h(lang(array('string' => 'Waits until {var:1}', 'vars' => '24.11.2026 15:40'))) . '</span></button></li></ul>'
            . '</div>'
            . '<p class="pg-text-meta">' . h(lang('From the Flows canvas: Counts in the bar of a published flow, with the days beside it, puts pills over each box: runs waiting there now in amber, passes in the days plain, failures in rose; a start says how many started. A pill lists its runs in the panel, each opening the run, and Open all in Flow runs narrows the runs list to them.')) . '</p>',
    );
}

/**
 * What the look does not cover yet, for a step that meets it: parts the
 * sheet draws that are no recipe yet, and parts the sheet has not drawn.
 *
 * @return array list of array('title', 'items')
 */
function pg_look_examples_not_done()
{
    return array(
        array(
            'title' => lang('Drawn in the sheet, not a recipe yet'),
            'items' => array(
                lang('Figure cards with a trend line (the list page\'s head)'),
                lang('The 12-column field grid of an add or edit screen (add and edit screens step)'),
                lang('The bell row\'s avatar and verb for a person (the server sends one title)'),
            ),
        ),
        array(
            'title' => lang('Not drawn yet'),
            'items' => array(
                lang('Dialogs'),
                lang('Dashboard cards'),
                lang('Report screens'),
                lang('Workspace: channel screen'),
            ),
        ),
    );
}

/**
 * The theme picker (assets/js/pg_theme_picker.js) in its three widths, each
 * a host the screen's script mounts with PGThemePicker.mount(): wide (a
 * dialog or a page, the fold open), column (the installer's Design step,
 * the fold closed) and drawer (the designer, 380 px, the fold open with the
 * dashed tiles). The dark pane draws the cards dark. What every host shares
 * (the catalogue, the words, the Restaurant template's pairs) is printed
 * once by pg_look_examples_theme_picker_data().
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_theme_picker_pattern($p)
{
    $frames = array(
        array('wide', lang('Wide: a dialog or a screen of its own'), '', true, false),
        array('column', lang('Column: the installer\'s Design step'), 'max-width:440px', false, false),
        array('drawer', lang('Drawer: the designer, 380 px'), 'max-width:380px', true, true),
    );
    $html = '<div class="pg-look-stack">';

    foreach ($frames as $frame) {
        $options = array('width' => $frame[0], 'open' => $frame[3], 'own' => $frame[4], 'mode' => ($p === 'dark') ? 'dark' : 'light');
        $html .= '<div class="pg-group-label">' . h($frame[1]) . '</div>'
            . '<div class="pg-card pg-look-pad"' . ($frame[2] !== '' ? ' style="' . $frame[2] . '"' : '')
            . ' data-pg-theme-picker="' . h(json_encode($options)) . '"></div>';
    }

    return array(
        'id'      => 'pattern-theme-picker',
        'title'   => lang('Theme picker'),
        'classes' => array('.pg-group-label', '.pg-card', 'data-pg-theme-picker', 'PGThemePicker.mount()'),
        'html'    => $html . '</div>'
            . '<p class="pg-text-meta"><code>PGThemePicker.mount()</code> ' . h(lang('The Restaurant template\'s ready themes first, then the other ready themes, then the looks and the palettes one by one. The host sets the colours of its frame and wears what is picked.')) . '</p>',
    );
}

/**
 * What every theme picker of the screen shares, printed once as JSON: the
 * built-in catalogue, the words and the Restaurant template's pairs.
 *
 * @return string a <script type="application/json"> element
 */
function pg_look_examples_theme_picker_data()
{
    if (!function_exists('pg_design_template_pairs')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
    }

    $tpl = _pg_tpl_include(PG_FUNCTIONS_DIR . '/includes/design_templates/pinegrap-restaurant.php');
    $data = array(
        'catalog'       => pg_design_theme_builtin_catalog(),
        'texts'         => pg_design_theme_picker_texts(),
        'templatePairs' => pg_design_template_pairs($tpl),
    );

    return '<script type="application/json" id="pg_look_theme_picker_data">'
        . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) . '</script>';
}

/**
 * One theme's pane: every recipe with its class names.
 *
 * @param string $theme light or dark
 * @return string
 */
function pg_look_examples_pane($theme)
{
    $theme = ($theme === 'dark') ? 'dark' : 'light';
    $out = '<div class="pg-look-pane" data-bs-theme="' . $theme . '">'
        . '<h2 class="pg-title-section pg-look-pane-title">' . h(($theme === 'dark') ? lang('Dark') : lang('Light')) . '</h2>';

    foreach (pg_look_examples($theme) as $section) {
        $out .= pg_look_examples_section($section, $theme);
    }

    // The patterns: whole pieces put together from the parts above.
    $out .= '<h3 class="pg-title-section pg-look-pane-title" id="pg_look_' . $theme . '_patterns">' . h(lang('Patterns')) . '</h3>';

    foreach (pg_look_examples_patterns($theme) as $section) {
        $out .= pg_look_examples_section($section, $theme);
    }

    return $out . '</div>';
}

/**
 * One example: its title, its live markup and the classes that draw it.
 *
 * @param array $section array('id', 'title', 'classes', 'html')
 * @param string $prefix the pane's id prefix
 * @return string
 */
function pg_look_examples_section($section, $prefix)
{
    return '<section class="pg-look-example" aria-labelledby="pg_look_' . $prefix . '_' . $section['id'] . '">'
        . '<h3 class="pg-title-status" id="pg_look_' . $prefix . '_' . $section['id'] . '">' . h($section['title']) . '</h3>'
        . $section['html']
        . '<p class="pg-look-classes pg-text-meta">' . implode(' ', array_map(function ($name) {
            return '<code>' . h($name) . '</code>';
        }, $section['classes'])) . '</p>'
        . '</section>';
}

/**
 * The phone pane: the parts and patterns marked 'phone', drawn on their own page
 * (design_examples.php?phone=1) that the screen shows in a 390 px frame.
 * A frame, not a narrow box, because the panel's phone rules are media
 * queries on the window's width.
 *
 * @return string
 */
function pg_look_examples_phone_pane()
{
    $out = '<div class="pg-look-pane pg-look-phone-pane">';

    foreach (array_merge(pg_look_examples('phone'), pg_look_examples_patterns('phone')) as $section) {
        if (!empty($section['phone'])) {
            $out .= pg_look_examples_section($section, 'phone');
        }
    }

    return $out . '</div>';
}

/**
 * The frame the screen shows the phone pane in: a phone's 390 px wide.
 *
 * @return string
 */
function pg_look_examples_phone_frame()
{
    return '<section class="pg-look-phone" aria-labelledby="pg_look_phone_title">'
        . '<h2 class="pg-title-section pg-look-pane-title" id="pg_look_phone_title">' . h(lang('Phone')) . '</h2>'
        . '<p class="pg-text-2 pg-look-phone-line">' . h(lang('The rounder parts, the settings pane, the form drawer, the document head, the choice cards and the step line at 390 px, as a phone draws them.')) . '</p>'
        . '<iframe class="pg-look-phone-frame" src="design_examples.php?phone=1" width="390" height="844" loading="lazy" title="' . h(lang('Design examples at 390 px')) . '"></iframe>'
        . '</section>';
}

/**
 * A Workspace screen's bar and its empty screen (boards S1 and S3 of
 * plans/workspace-interface; barViews(), barFilter(), barSearch() and
 * emptyScreen() in workspace.js): My Tasks' one line with "Filter" open,
 * the tags of what is set under it; the empty screen with and without its
 * main action.
 *
 * @param string $p the pane's id prefix, already cleaned
 * @return array list of array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_ws_screen_patterns($p)
{
    $views = array(lang('Mine'), lang('Given by me'), lang('My departments'), lang('Everyone'), lang('My time'));
    $seg = '';
    $options = '';

    foreach ($views as $index => $view) {
        $seg .= '<button type="button" class="pg-seg-item" aria-pressed="' . ($index ? 'false' : 'true') . '">' . h($view)
            . ($index ? '' : '<em class="pg-seg-count">6</em>') . '</button>';
        $options .= '<option' . ($index ? '' : ' selected') . '>' . h($view) . '</option>';
    }

    $select = function ($id, $label, $choices) {
        $out = '<div class="ws-plan-field"><label class="pg-field-label" for="' . $id . '">' . h($label) . '</label><select class="pg-input pg-input-sm" id="' . $id . '">';

        foreach ($choices as $choice) {
            $out .= '<option>' . h($choice) . '</option>';
        }

        return $out . '</select></div>';
    };
    $tag = function ($text) {
        return '<span class="ws-bar-tag">' . h($text) . '<button type="button" class="ws-bar-tag-remove" title="' . h(lang(array('string' => 'Remove the filter: {var:1}', 'vars' => array($text)))) . '" aria-label="' . h(lang(array('string' => 'Remove the filter: {var:1}', 'vars' => array($text)))) . '"><i class="bi bi-x" aria-hidden="true"></i></button></span>';
    };

    $bar = '<div class="ws-bar-frame"><nav class="pg-toolbar ws-bar">'
        . '<button type="button" class="pg-button pg-button-fill"><i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('New task')) . '</button>'
        . '<div class="ws-bar-views"><div class="pg-seg ws-bar-views-seg" role="group" aria-label="' . h(lang('Which tasks')) . '">' . $seg . '</div>'
        . '<select class="pg-input pg-input-sm ws-bar-views-select" aria-label="' . h(lang('Which tasks')) . '">' . $options . '</select></div>'
        . '<div class="pg-toolbar-grow"></div>'
        . '<span class="ws-bar-filter"><button type="button" class="pg-button pg-button-quiet ws-bar-filter-button" aria-haspopup="dialog" aria-expanded="true" aria-label="' . h(lang(array('string' => 'Filter, {var:1} set', 'vars' => array(2)))) . '">'
        . '<i class="bi bi-funnel" aria-hidden="true"></i><span class="ws-bar-filter-label">' . h(lang('Filter')) . '</span><span class="ws-bar-count" aria-hidden="true">2</span></button></span>'
        . '<label class="pg-input pg-input-sm ws-bar-search"><i class="bi bi-search" aria-hidden="true"></i><input type="search" placeholder="' . h(lang('Search tasks')) . '" aria-label="' . h(lang('Search tasks')) . '"></label>'
        . '</nav></div>'
        . '<div class="ws-bar-tags">' . $tag(lang('Finished tasks')) . $tag(lang('Pressing, coming up'))
        . '<button type="button" class="pg-button pg-button-ghost pg-button-sm">' . h(lang('Clear')) . '</button></div>';

    $box = '<div class="pg-card ws-bar-box" role="dialog" aria-label="' . h(lang('Filter')) . '"><div class="ws-bar-box-body">'
        . $select($p . '-ws-bar-status', lang('Task status'), array(lang('Finished tasks'), lang('Open tasks'), lang('All tasks')))
        . $select($p . '-ws-bar-dept', lang('Department'), array(lang('All departments')))
        . $select($p . '-ws-bar-priority', lang('Task priority'), array(lang('All priorities')))
        . $select($p . '-ws-bar-made', lang('Made by agents'), array(lang('Made by anyone')))
        . '<label class="ws-plan-switch"><input type="checkbox" class="pg-switch" checked><i class="bi bi-fire fg-danger" aria-hidden="true"></i>' . h(lang('Pressing, coming up')) . '</label>'
        . '</div><div class="ws-bar-box-foot"><button type="button" class="pg-button pg-button-ghost pg-button-sm">' . h(lang('Clear')) . '</button>'
        . '<button type="button" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Close')) . '</button></div></div>';

    $empty = function ($tone, $icon, $title, $text, $action) {
        return '<div class="pg-card"><div class="ws-empty-screen"><span class="pg-icon-tile ws-empty-screen-tile pg-tone-' . $tone . '" aria-hidden="true"><i class="bi ' . $icon . '"></i></span>'
            . '<div class="pg-title-section ws-empty-screen-title">' . h($title) . '</div><p class="pg-text-2 ws-empty-screen-text">' . h($text) . '</p>'
            . (($action !== '') ? '<button type="button" class="pg-button pg-button-quiet pg-button-sm">' . $action . '</button>' : '')
            . '</div></div>';
    };

    return array(
        array(
            'id'      => 'pattern-ws-screen-bar',
            'title'   => lang('Screen bar with filters'),
            'classes' => array('.ws-bar-frame', '.pg-toolbar', '.ws-bar', '.pg-button-fill', '.ws-bar-views', '.pg-seg', '.ws-bar-views-seg', '.pg-seg-count', '.ws-bar-views-select', '.pg-toolbar-grow', '.ws-bar-filter', '.ws-bar-filter-label', '.ws-bar-count', '.ws-bar-search', '.ws-bar-tags', '.ws-bar-tag', '.ws-bar-tag-remove', '.ws-bar-box', '.ws-bar-box-body', '.ws-bar-box-foot', '.pg-switch'),
            'html'    => '<div class="pg-look-stack">' . $bar . $box
                . '<p class="pg-text-meta">' . h(lang('From the Workspace\'s screens: one line, never a second row. The main action and the views, then the switches, "Filter" and the search; more than three filters go behind "Filter", what is set is a tag under the bar. Below 1100 px the views are one select; on a phone the bar keeps the main action and the search.')) . '</p></div>',
        ),
        array(
            'id'      => 'pattern-ws-empty-screen',
            'title'   => lang('Empty screen'),
            'classes' => array('.ws-empty-screen', '.pg-icon-tile', '.ws-empty-screen-tile', '.pg-title-section', '.ws-empty-screen-text'),
            'html'    => '<div class="pg-look-stack">'
                . $empty('blue', 'bi-clock-history', lang('No decisions yet'), lang('A message marked as a decision in a channel shows here.'), '')
                . $empty('teal', 'bi-check2-square', lang('No tasks'), lang('All clear - no tasks here.'), '<i class="bi bi-plus-lg" aria-hidden="true"></i>' . h(lang('New task')))
                . $empty('gray', 'bi-funnel', lang('Nothing found'), lang('No task matches the filters or the search.'), '<i class="bi bi-x-lg" aria-hidden="true"></i>' . h(lang('Clear')))
                . '<p class="pg-text-meta">' . h(lang('In the content\'s card: a tile in the screen\'s tone, a title that says what is missing, the sentence, the main action; a list its filters narrowed to nothing offers Clear.')) . '</p></div>',
        ),
    );
}

/**
 * The panel's toast as pgToast() draws it (ui/panel-toasts.md): the
 * variant's icon tile, the text, an optional link or action, and Close at the
 * end edge, vertically centred, whatever the text's length. Drawn shown and
 * in place here; on a screen it stands in its corner's stack.
 *
 * @return array array('id', 'title', 'classes', 'html')
 */
function pg_look_examples_toast_section()
{
    $close = '<button type="button" class="pg-icon-button pg-icon-button-sm pg-toast-close" aria-label="' . h(lang('Close')) . '"><span class="bi bi-x-lg" aria-hidden="true"></span></button>';
    $toast = function ($variant, $tone, $glyph, $text, $extra = '') use ($close) {
        return '<div class="toast toast-instant show pg-toast pg-toast-' . $variant . '" role="status">'
            . '<span class="pg-icon-tile pg-tone-' . $tone . '" aria-hidden="true"><span class="bi ' . $glyph . '"></span></span>'
            . '<div class="pg-toast-text">' . $text . '</div>' . $extra . $close . '</div>';
    };

    return array(
        'id'      => 'toasts',
        'title'   => lang('Toasts'),
        'classes' => array('pgToast()', '.pg-toast', '.pg-toast-success', '.pg-toast-danger', '.pg-toast-warning', '.pg-toast-info', '.pg-toast-neutral', '.pg-icon-tile', '.pg-toast-text', '.pg-toast-link', '.pg-toast-action', '.pg-toast-close'),
        'html'    => '<div class="pg-look-stack">'
            . $toast('success', 'teal', 'bi-check-lg', h(lang('Saved.')))
            . $toast('info', 'blue', 'bi-info-lg', h(lang('The order was sent.')) . ' <a class="pg-toast-link" href="#">' . h(lang('Open the order')) . '</a>')
            . $toast('neutral', 'gray', 'bi-bell', h(lang('The task moved to Done.')), '<button type="button" class="pg-button pg-button-quiet pg-button-sm pg-toast-action">' . h(lang('Undo')) . '</button>')
            . $toast('warning', 'amber', 'bi-exclamation-triangle', h(lang('Autosave is not working: save to keep your changes.')))
            . $toast('danger', 'rose', 'bi-exclamation-octagon', h(lang('The file could not be saved:')) . ' /files/uploads/2026/12/product-image-final-version-02.png')
            . '</div><p class="pg-text-meta">' . h(lang('Every toast comes from pgToast(): a danger or warning one stays until it is closed, the others hide after a few seconds. Close stays at the end edge, whatever the text.')) . '</p>',
    );
}
