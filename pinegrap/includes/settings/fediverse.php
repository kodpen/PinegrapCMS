<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - the Fediverse cards: the site's account (switch, handle,
 * profile, "Look me up"), what is published, the followers and blocks, and
 * the delivery log with "Try again".
 *
 * Each part is one folded row (includes/settings/fold.php) holding its card;
 * the rows' order, names and lines are includes/fn/fediverse_settings_fold.php.
 * Fills $pg_settings_cards with the rows, in reading order. Which
 * cards belong here is said once, in includes/settings/registry.php; this file
 * holds them, and fediverse.save.php writes what they edit. The buttons that
 * do a job beside the save (look up, block, lift, try again) are named
 * submit buttons the save module asks for.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/activitypub_settings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/fediverse_settings_fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/settings/fold.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

$ap_card = function ($id, $title, $body) {
    return '
    <div id="' . $id . '" class="pg-set-card">
        <div class="card">
            <div class="card-header bg-reset border-0 pg-title-section">
                ' . $title . '
            </div>
            <div class="card-body">
                <div class="row gy-5">' . $body . '
                </div>
            </div>
        </div>
    </div>';
};

// Before the 2026.11.0 tables the pane holds this note alone, no row, and
// the save writes nothing (fediverse.save.php).
if (!pg_ap_outbox_ready() || !pg_schema_has('ap_blocks') || !pg_schema_has('config_text')) {

    $pg_settings_cards[] = $ap_card('pgset-fediverse', lang('Fediverse account'), '
                    <div class="col-12">
                        <div class="alert theme-secondary mb-0 py-3 small">' . lang('These settings arrive with the 2026.11.0 upgrade, which this site has not run yet.') . '</div>
                    </div>');

    return;
}

$ap_stored = pg_ap_settings_read(json_encode(pg_ap_settings_stored()));
$ap_publish = $ap_stored['publish'];
$ap_host = HOSTNAME_SETTING;

// ── Fediverse account ──
// Each part's card and its line of state, by row key; drawn as rows at the
// end in pg_fediverse_fold_order().
$ap_parts = array();

// Account type as a pg-seg posting the values the select did.
$ap_type_options = '';

foreach (array('Organization' => lang('Organization'), 'Person' => lang('Person')) as $ap_value => $ap_label) {
    $ap_type_options .= '
                                <label class="pg-seg-item" for="ap_type_' . strtolower($ap_value) . '"><input value="' . $ap_value . '" class="visually-hidden" type="radio" id="ap_type_' . strtolower($ap_value) . '" name="ap_type"' . (($ap_stored['type'] === $ap_value) ? ' checked="checked"' : '') . '/>' . h($ap_label) . '</label>';
}

// The avatar is shown to everyone, so the picker field searches only
// pictures every visitor may open (kind public_image,
// settings-public-image-pickers).
$ap_icon_field = pg_picker_field('public_image', 'ap_icon', $ap_stored['icon'], array('title' => lang('Choose a picture'), 'placeholder' => lang('Choose a picture'), 'describedby' => 'ap_icon_help'));

$ap_on = $ap_stored['enabled'] && pg_ap_handle_valid($ap_stored['handle']);

$ap_parts['fediverse'] = array('html' => $ap_card('pgset-fediverse', lang('Fediverse account'), '
                    <div class="col-12">
                        <div class="pg-set-switch-row px-0 pt-0">
                            <span class="pg-set-fold-text"><label class="pg-field-label mb-0" for="ap_enabled">' . h(lang('Let the site be followed from the Fediverse')) . '</label>
                                <span class="pg-set-fold-line" id="ap_enabled_help">' . h(lang('People on Mastodon and other Fediverse services can follow the site; what it publishes reaches them and their replies become comments.')) . '</span></span>
                            <input type="checkbox" class="pg-switch" value="1"' . ($ap_stored['enabled'] ? ' checked="checked"' : '') . ' id="ap_enabled" name="ap_enabled" aria-describedby="ap_enabled_help"/>
                        </div>
                    </div>
                    <div class="col-12"><h3 class="pg-group-label mb-0">' . h(lang('Profile')) . '</h3></div>
                    <div class="pg-f-md">
                        <label for="ap_handle" class="form-label">' . lang('Handle') . '</label>
                        <label class="form-control form-adorn form-adorn-end">
                            <span class="form-adorn-text" aria-hidden="true">@' . h($ap_host) . '</span>
                            <input type="text" name="ap_handle" id="ap_handle" class="form-ghost" value="' . h($ap_stored['handle']) . '" maxlength="64" autocomplete="off" spellcheck="false" pattern="[A-Za-z0-9_]{1,64}"/>
                        </label>
                        <div class="form-text">' . lang('Letters, digits and underscores. It cannot be a panel user\'s name, and changing it later loses the followers.') . '</div>
                    </div>
                    <div class="col-12">
                        <fieldset><legend class="form-label pg-field-label">' . h(lang('Account type')) . '</legend>
                            <div class="pg-seg flex-wrap">' . $ap_type_options . '
                            </div>
                        </fieldset>
                    </div>
                    <div class="pg-f-lg">
                        <label for="ap_name" class="form-label">' . lang('Profile name') . '</label>
                        <input type="text" name="ap_name" id="ap_name" class="form-control" value="' . h($ap_stored['name']) . '" maxlength="' . PG_AP_NAME_MAX . '" placeholder="' . h((string) ORGANIZATION_NAME) . '"/>
                        <div class="form-text">' . lang('Empty: the organization name.') . '</div>
                    </div>
                    <div class="col-12">
                        <label for="ap_summary" class="form-label">' . lang('Profile summary') . '</label>
                        <textarea name="ap_summary" id="ap_summary" class="form-control" rows="3" maxlength="' . PG_AP_SUMMARY_MAX . '">' . h($ap_stored['summary']) . '</textarea>
                        <div class="form-text">' . lang('Plain text. Empty: the site\'s meta description.') . '</div>
                    </div>
                    <div class="pg-f-lg">
                        <label for="ap_icon" class="form-label">' . lang('Avatar') . '</label>
                        ' . $ap_icon_field . '
                        <div class="form-text" id="ap_icon_help">' . lang('Empty: the organization logo.') . '</div>
                    </div>
                    <div class="col-12">' . ($ap_on ? '
                        <button type="submit" name="ap_lookup" value="1" class="pg-button pg-button-quiet pg-button-sm" aria-describedby="ap_lookup_help"><i class="bi bi-search" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Look me up') . '</span></button>
                        <div class="form-text" id="ap_lookup_help">' . lang('Saves, then asks the site\'s own WebFinger through its public address, as a Fediverse server would.') . '</div>' : '
                        <div class="form-text">' . lang('While this is off the site has no Fediverse address.') . '</div>') . '
                    </div>')) + pg_fediverse_fold_account($ap_on, $ap_stored['handle'], $ap_host);

// ── What is published ──
$ap_form_options = '';
$ap_form_ids = array();
$ap_form_count = 0;
$ap_folder_count = 0;

foreach ((array) db_items("SELECT page_id, page_name FROM page WHERE page_type = 'custom form' ORDER BY page_name") as $ap_form) {
    $ap_form_ids[] = (int) $ap_form['page_id'];
    $ap_form_chosen = in_array((int) $ap_form['page_id'], array_map('intval', isset($ap_publish['forms']) ? (array) $ap_publish['forms'] : array()), true);
    $ap_form_count += $ap_form_chosen ? 1 : 0;
    $ap_form_options .= '<option value="' . (int) $ap_form['page_id'] . '"' . ($ap_form_chosen ? ' selected="selected"' : '') . '>' . h(pg_row_own_name($ap_form['page_name'], $ap_form['page_id'])) . '</option>';
}

$ap_folder_options = '';
$ap_open = array_flip(pg_ap_open_folders(array_column((array) db_items("SELECT folder_id FROM folder WHERE folder_archived = '0'"), 'folder_id')));
$ap_chosen_folders = array_map('intval', isset($ap_publish['folders']) ? (array) $ap_publish['folders'] : array());

foreach ((array) db_items("SELECT folder_id, folder_name FROM folder WHERE folder_archived = '0' ORDER BY folder_name") as $ap_folder) {
    $ap_folder_id = (int) $ap_folder['folder_id'];

    if (!pg_settings_folder_choice_ok($ap_folder_id) || (!isset($ap_open[$ap_folder_id]) && !in_array($ap_folder_id, $ap_chosen_folders, true))) {
        continue;
    }

    // A chosen folder that is not public publishes nothing, so the row
    // does not count it.
    $ap_folder_count += (isset($ap_open[$ap_folder_id]) && in_array($ap_folder_id, $ap_chosen_folders, true)) ? 1 : 0;
    $ap_folder_options .= '<option value="' . $ap_folder_id . '"' . (in_array($ap_folder_id, $ap_chosen_folders, true) ? ' selected="selected"' : '') . '>' . h(pg_row_own_name($ap_folder['folder_name'], $ap_folder_id)) . (isset($ap_open[$ap_folder_id]) ? '' : ' ' . lang('(not public: not published)')) . '</option>';
}

$ap_parts['fediverse-publish'] = array('html' => $ap_card('pgset-fediverse-publish', lang('What is published'), '
                    <div class="col-12">
                        <label for="ap_forms" class="form-label">' . lang('Records of these forms') . '</label>
                        <select multiple data-pg-combobox name="ap_forms[]" id="ap_forms" class="form-control" data-placeholder="' . h(lang('Choose the forms')) . '">' . $ap_form_options . '</select>
                        <div class="form-text">' . lang('A complete record goes out once a public page shows it to everyone.') . '</div>
                    </div>
                    <div class="col-12">
                        <label for="ap_folders" class="form-label">' . lang('Pages in these folders') . '</label>
                        <select multiple data-pg-combobox name="ap_folders[]" id="ap_folders" class="form-control" data-placeholder="' . h(lang('Choose the folders')) . '">' . $ap_folder_options . '</select>
                        <div class="form-text">' . lang('Standard pages directly in a public folder; subfolders are not included. What was published before the switch was turned on is not sent.') . '</div>
                    </div>
                    <div class="d-none">' . pg_fields_script() . pg_picker_script() . '</div>')) + pg_fediverse_fold_publish($ap_on, $ap_form_count, $ap_folder_count);

// ── Followers and blocks ──
// The rows' buttons name the settings form, so their copies in a drawer,
// drawn outside it, post it too.
$ap_form = !empty($pg_settings_in_dialog) ? 'pg_settings_modal_form' : 'pg_settings_page_form';
$ap_followers = pg_ap_followers_list(200);
$ap_follower_count = (int) db_value("SELECT COUNT(*) FROM ap_followers");
$ap_follower_rows = array();

foreach ($ap_followers as $ap_index => $ap_follower) {
    $ap_follower_rows[$ap_index] = pg_fediverse_fold_follower_row($ap_follower, (int) $ap_follower['followed_at'] ? get_absolute_time(array('timestamp' => (int) $ap_follower['followed_at'], 'format' => 'plain_text')) : '');
}

// Five followers in the row, every listed one in the drawer "Show all N".
$ap_follower_shown = '';

foreach (pg_fediverse_fold_list_cut(array_fill_keys(array_keys($ap_follower_rows), false)) as $ap_index) {
    $ap_follower_shown .= $ap_follower_rows[$ap_index];
}

if (count($ap_follower_rows) > 5) {
    $pg_settings_modals[] = pg_settings_drawer('pgset-fediverse-followers-all', h(lang('Followers')), implode('', $ap_follower_rows), !empty($pg_settings_in_dialog), '', ($ap_follower_count > count($ap_followers)) ? h(lang(array('string' => '(the newest {var:1} are listed)', 'vars' => count($ap_followers)))) : '');
}

$ap_block_rows = '';
$ap_blocks = pg_ap_block_list();

foreach ($ap_blocks as $ap_block) {
    $ap_block_rows .= pg_fediverse_fold_block_row($ap_block, $ap_form);
}

$ap_parts['fediverse-followers'] = array('html' => $ap_card('pgset-fediverse-followers', lang('Followers and blocks'), '
                    <div class="col-12">' . ($ap_follower_shown !== '' ? '
                        <div>' . $ap_follower_shown . '
                        </div>' . pg_fediverse_fold_show_all_html('fediverse-followers', count($ap_follower_rows)) : '
                        <div class="form-text">' . lang('No followers yet') . '</div>') . '
                    </div>
                    <div class="col-12">
                        <h3 class="pg-group-label">' . lang('Blocked accounts and servers') . '</h3>' . ($ap_block_rows !== '' ? '
                        <div>' . $ap_block_rows . '
                        </div>' : '
                        <div class="form-text">' . lang('Nothing is blocked.') . '</div>') . '
                    </div>
                    <div class="col-12">
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <label for="ap_block_kind" class="visually-hidden">' . lang('Block') . '</label>
                            <select name="ap_block_kind" id="ap_block_kind" class="form-control w-auto">
                                <option value="actor">' . lang('Account') . '</option>
                                <option value="domain">' . lang('Server') . '</option>
                            </select>
                            <label for="ap_block_value" class="visually-hidden">' . lang('Account address or server') . '</label>
                            <input type="text" name="ap_block_value" id="ap_block_value" class="form-control flex-grow-1 w-auto" value="" autocomplete="off" spellcheck="false" placeholder="https://mastodon.example/users/name"/>
                            <button type="submit" name="ap_block_add" value="1" class="pg-button pg-button-danger pg-button-sm" onclick="return confirm(' . h(json_encode(lang('Block it? Its followers, reactions and comments are removed and do not come back when the block is lifted.'))) . ');"><i class="bi bi-slash-circle" aria-hidden="true"></i><span class="pg-btn-label">' . lang('Block') . '</span></button>
                        </div>
                    </div>')) + pg_fediverse_fold_followers($ap_follower_count, count($ap_blocks));

// ── Deliveries ──
$ap_delivery_counts = pg_ap_delivery_counts();
$ap_delivery_rows = array();
$ap_delivery_asks = array();

foreach (pg_ap_delivery_log(50) as $ap_index => $ap_delivery) {
    $ap_delivery_rows[$ap_index] = pg_fediverse_fold_delivery_row($ap_delivery, $ap_delivery['created_at'] ? get_absolute_time(array('timestamp' => $ap_delivery['created_at'], 'format' => 'plain_text')) : '', $ap_form);
    $ap_delivery_asks[$ap_index] = ($ap_delivery['state'] === 'failed');
}

// Failed ones first, five in the row; every one in "Show all N".
$ap_delivery_shown = '';

foreach (pg_fediverse_fold_list_cut($ap_delivery_asks) as $ap_index) {
    $ap_delivery_shown .= $ap_delivery_rows[$ap_index];
}

$ap_delivery_help = lang('Failures first, then the newest 50. A delivery is tried six times over about eight and a half hours; sent and failed rows are removed after 30 days.');

if (count($ap_delivery_rows) > 5) {
    $pg_settings_modals[] = pg_settings_drawer('pgset-fediverse-deliveries-all', h(lang('Deliveries')), implode('', $ap_delivery_rows), !empty($pg_settings_in_dialog), '', h($ap_delivery_help));
}

$ap_parts['fediverse-deliveries'] = array('html' => $ap_card('pgset-fediverse-deliveries', lang('Deliveries'), '
                    <div class="col-12">' . ($ap_delivery_shown !== '' ? '
                        <div>' . $ap_delivery_shown . '
                        </div>' . pg_fediverse_fold_show_all_html('fediverse-deliveries', count($ap_delivery_rows)) . '
                        <div class="form-text mt-3">' . $ap_delivery_help . '</div>' : '
                        <div class="form-text">' . h(pg_fediverse_fold_deliveries_empty()) . '</div>') . '
                    </div>')) + pg_fediverse_fold_deliveries($ap_delivery_counts['queued'], $ap_delivery_counts['failed'], $ap_delivery_counts['sent'], $ap_on);

// ── The rows ──
$ap_rows = array();

foreach (pg_fediverse_fold_order() as $ap_key) {
    if (isset($ap_parts[$ap_key])) {
        $ap_rows[] = array('key' => $ap_key) + pg_fediverse_fold_face($ap_key) + $ap_parts[$ap_key];
    }
}

$pg_settings_cards[] = pg_settings_fold($ap_rows);
