<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Integrations as folded rows (includes/settings/fold.php):
 * the rows' order, names and icons, each part's one line of state with its
 * pill, and "Related screens" as a group of quiet links under the rows. The
 * functions are pure but for lang(); includes/settings/api.php reads the
 * facts they take.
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
 * The rows' keys in reading order. A key is its card's id without pgset-.
 * Related screens is no row: it follows the rows as a group of links.
 *
 * @return string[]
 */
function pg_integrations_fold_order()
{
    return array('api', 'api-storage', 'google-reviews');
}

/**
 * A row's name, icon and tone.
 *
 * @param string $key one of pg_integrations_fold_order()
 * @return array name, icon, tone
 */
function pg_integrations_fold_face($key)
{
    switch ($key) {
        case 'api':
            return array('name' => lang('Application API'), 'icon' => 'bi-plug', 'tone' => 'pg-tone-teal');
        case 'api-storage':
            return array('name' => lang('Uploads and logs'), 'icon' => 'bi-cloud-arrow-up', 'tone' => 'pg-tone-blue');
        default:
            return array('name' => lang('Google reviews'), 'icon' => 'bi-star', 'tone' => 'pg-tone-amber');
    }
}

/**
 * Application API's line: On with what else is on, or Off. No pill: the line
 * says the state.
 *
 * @param bool $ready   the 2026.4.4 columns exist
 * @param bool $on      the Enable the application API switch
 * @param bool $https   the Require HTTPS switch
 * @param bool $devices the Team devices switch
 * @return array line, pill, attention
 */
function pg_integrations_fold_api($ready, $on, $https, $devices)
{
    if (!$ready) {
        return array('line' => lang('Arrives with the 2026.4.4 upgrade'), 'pill' => null, 'attention' => false);
    }

    if (!$on) {
        return array('line' => lang('Off'), 'pill' => null, 'attention' => false);
    }

    $parts = array(lang('On'));

    if ($https) {
        $parts[] = lang('HTTPS required');
    }

    if ($devices) {
        $parts[] = lang('team devices may sign in');
    }

    return array('line' => implode(' · ', $parts), 'pill' => null, 'attention' => false);
}

/**
 * Uploads and logs' line: the folder uploads go to and how long the log is
 * kept. A folder moved into the Recycle Bin or the Workspace after it was
 * chosen is refused by the pane's save, and one in the bin takes no uploads
 * (pg_default_upload_folder()), so the row does not say that they go there:
 * it names the folder as no longer offered and asks attention.
 *
 * @param bool   $ready       the 2026.4.4 columns exist
 * @param string $folder_name the upload folder's name, '' when none is chosen
 *                            or it is gone
 * @param int    $days        the log retention in days; under 1 the daily
 *                            purge keeps 30 (includes/api/maintenance.php)
 * @param bool   $offered     pg_settings_folder_choice_ok() of the folder
 * @return array line, pill, attention
 */
function pg_integrations_fold_storage($ready, $folder_name, $days, $offered = true)
{
    if (!$ready) {
        return array('line' => lang('Arrives with the 2026.4.4 upgrade'), 'pill' => null, 'attention' => false);
    }

    $days = ((int) $days < 1) ? 30 : (int) $days;
    $folder_name = trim((string) $folder_name);
    $refused = ($folder_name !== '') && !$offered;

    $line = ($folder_name !== '')
        ? lang(array('string' => 'Uploads go to {var:1}', 'vars' => '"' . $folder_name . '"'))
        : lang('No upload folder chosen');

    if ($refused) {
        $line = '"' . $folder_name . '" ' . lang('(no longer offered)');
    }

    $line .= ' · ' . lang(array('string' => 'the log is kept {var:1} day{suffix:1}', 'vars' => $days, 'suffix' => array(($days === 1) ? '' : 's')));

    return array(
        'line'      => $line,
        'pill'      => $refused ? array(lang('Choose another folder'), 'pg-tone-amber') : null,
        'attention' => $refused,
    );
}

/**
 * Whether Google's last answer for a language the site keeps was a failure:
 * a failed read marks its entry logged, a read that works clears the mark
 * (pg_grev_refresh()). Pure.
 *
 * @param array $cache pg_grev_state()['cache'], language => entry
 * @return bool
 */
function pg_integrations_fold_reviews_failing($cache)
{
    foreach ((array) $cache as $entry) {
        if (is_array($entry) && !empty($entry['logged'])) {
            return true;
        }
    }

    return false;
}

/**
 * Google reviews' line and pill: whether the key typed in Connections feeds
 * the widget. Not connected asks no attention: the widget may be unused. Set
 * up but failing does: the widget shows nothing new.
 *
 * @param bool $connected pg_grev_configured()
 * @param bool $failing   pg_integrations_fold_reviews_failing()
 * @return array line, pill, attention
 */
function pg_integrations_fold_reviews($connected, $failing = false)
{
    if ($connected && $failing) {
        return array('line' => lang('Google could not be read: see the activity log'), 'pill' => array(lang('Cannot be read'), 'pg-tone-amber'), 'attention' => true);
    }

    if ($connected) {
        return array('line' => lang('Shown by the Google Reviews widget'), 'pill' => array(lang('Connected'), 'pg-tone-teal'), 'attention' => false);
    }

    return array('line' => lang('Type the Places API key in Connections'), 'pill' => array(lang('Not connected'), 'pg-tone-gray'), 'attention' => false);
}

/**
 * Related screens under the rows: a group label and one quiet button a
 * screen, inside the card id the search index and the anchors know.
 *
 * @param array $links list of label, icon, url (pg_settings_integration_links())
 * @return string HTML, '' when the user may open none of them
 */
function pg_integrations_settings_links_html($links)
{
    $buttons = '';

    foreach ((array) $links as $link) {
        $buttons .= '
            <a class="pg-button pg-button-quiet pg-button-sm" href="' . h($link['url']) . '"><i class="bi ' . h($link['icon']) . '" aria-hidden="true"></i><span class="pg-btn-label">' . h($link['label']) . '</span></a>';
    }

    if ($buttons === '') {
        return '';
    }

    return '
    <div id="pgset-integration-links" class="pg-set-card mt-5">
        <h4 class="pg-group-label">' . h(lang('Related screens')) . '</h4>
        <div class="d-flex flex-wrap gap-2">' . $buttons . '
        </div>
    </div>';
}
