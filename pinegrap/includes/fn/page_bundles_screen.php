<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Bundles screen's read side (page_bundles.php): the labels and themes
 * of a bundle's status, the pages a bundle may take (live pages for "Add a
 * copy of a page", drafts for "Add a draft"), a bundle's pages as the screen
 * lists them with "changed since" and who changed what, the publish time read from the form, and
 * the Publish and Take back buttons with what their dialogs post back.
 * The rules and the writes are in page_bundles.php.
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
 * A bundle status's label on the screen.
 *
 * @param string $status
 * @return string
 */
function pg_page_bundle_status_label($status)
{
    switch ((string) $status) {
        case 'open':
            return lang('Open');
        case 'scheduled':
            return lang('Scheduled');
        case 'published':
            return lang('Published');
        case 'partial':
            return lang('Partly published');
        case 'reverted':
            return lang('Taken back');
        default:
            return lang('Closed');
    }
}

/**
 * A bundle status's badge theme; '' draws the neutral badge. Pure.
 *
 * @param string $status
 * @return string
 */
function pg_page_bundle_status_theme($status)
{
    $themes = array('scheduled' => 'info', 'published' => 'success', 'partial' => 'danger', 'reverted' => 'secondary');

    return isset($themes[$status]) ? $themes[$status] : '';
}

/**
 * The words for where a bundle's page stands, by its item's status.
 *
 * @param string $status        page_bundle_item.status
 * @param string $bundle_status
 * @return string
 */
function pg_page_bundle_item_status_label($status, $bundle_status)
{
    switch ((string) $status) {
        case 'waiting':
            return pg_page_bundle_holds($bundle_status) ? lang('Waiting') : lang('Not published');
        case 'left_out':
            return lang('Left out');
        case 'kept':
            return lang('Stays as it is');
        case 'reverted':
            return lang('Taken back');
        default:
            return lang('Written to the site');
    }
}

/**
 * What stands under a "Changed since" page: who changed what on the site
 * since the copy, the way to see it, and the answer "I have carried the
 * changes over", which posts the page's state as it is shown here.
 *
 * @param array  $item    pg_page_bundle_screen_items() row
 * @param array  $changes pg_page_bundle_changes()
 * @param string $edit    the page's address in the editor, '' for none
 * @return string
 */
function pg_page_bundle_screen_changes($item, $changes, $edit)
{
    if ($changes['seen'] === '') {
        return '<div class="pg-text-2">' . h(lang(array('string' => 'The page "{var:1}" is no longer on the site.', 'vars' => array((string) $item['live_name'])))) . '</div>';
    }

    $rows = '';

    foreach (array_slice($changes['changes'], 0, 5) as $change) {
        $rows .= '<li class="text-break"><strong>' . h(($change['user'] !== '') ? $change['user'] : lang('Unknown')) . '</strong> &middot; '
            . get_relative_time(array('timestamp' => (int) $change['at'])) . ' &middot; ' . h(pg_page_bundle_change_words($change['parts'])) . '</li>';
    }

    // History's comparison shows the layout; a change of the title or the
    // settings alone is read on the page itself.
    $layout = false;

    foreach ($changes['changes'] as $change) {
        $layout = $layout || in_array('layout', $change['parts'], true);
    }

    $compare = $layout && ($changes['base_no'] > 0);
    $see = ($edit === '') ? '' : '<a class="pg-button pg-button-sm" href="' . h($edit . ($compare ? '&compare=' . (int) $changes['base_no'] : '')) . '"><i class="bi ' . ($compare ? 'bi-arrow-left-right' : 'bi-box-arrow-up-right') . '" aria-hidden="true"></i>'
        . h($compare ? lang('See the changes') : lang('Open the page')) . '</a>';

    $more = count($changes['changes']) - 5;

    if ($more > 0) {
        $rows .= '<li>' . h(lang(array('string' => 'and {var:1} earlier changes', 'vars' => array($more)))) . '</li>';
    }

    return '<div class="pg-text-2">' . h(lang(array('string' => 'Changed on "{var:1}" since the copy was made:', 'vars' => array((string) $item['live_name'])))) . '</div>'
        . (($rows !== '') ? '<ul class="list-unstyled my-2">' . $rows . '</ul>' : '<div class="my-2">' . h(lang('Its History does not hold who changed what.')) . '</div>')
        . '<div class="pg-text-2 mb-3">' . h(lang('Publishing puts the draft in its place. Make the same changes in the draft first, then say so here.')) . '</div>'
        . '<div class="d-flex flex-wrap gap-2">'
        . $see
        . '<input type="hidden" form="page_bundle_carried" name="seen[' . (int) $item['id'] . ']" value="' . h($changes['seen']) . '">'
        . '<button type="submit" form="page_bundle_carried" name="item_id" value="' . (int) $item['id'] . '" class="pg-button pg-button-quiet pg-button-sm"><i class="bi bi-check2" aria-hidden="true"></i>' . h(lang('I have carried the changes over')) . '</button>'
        . '</div>';
}

/**
 * The live designer pages "Add a copy of a page" offers: on the site, not in
 * the Recycle Bin, without an open experiment and without a replacement in
 * an open bundle.
 *
 * @return array page_id, page_name
 */
function pg_page_bundle_copy_choices()
{
    if (!pg_page_bundles_ready()) {
        return array();
    }

    $draft_folder = pg_page_draft_ready() ? (int) pg_page_draft_folder_id(false) : 0;
    $experiments = pg_experiment_sheet_ready()
        ? " AND page.page_id NOT IN (SELECT page_id FROM experiments WHERE status <> 'ended')" : '';

    $rows = db_items(
        "SELECT page.page_id, page.page_name FROM page
        WHERE " . pg_page_visual_design_sql() . pg_designer_not_binned_sql() . "
            AND page.page_folder <> '$draft_folder'" . $experiments . "
        ORDER BY page.page_name");

    return pg_page_bundle_free_choices((array) $rows, pg_page_bundle_open_items(), 'live');
}

/**
 * The drafts "Add a draft" offers: drafts of a visual design, not in the
 * Recycle Bin, not an open experiment's variant and not in an open bundle.
 *
 * @return array page_id, page_name
 */
function pg_page_bundle_draft_choices()
{
    $draft_folder = pg_page_draft_ready() ? (int) pg_page_draft_folder_id(false) : 0;

    if (($draft_folder <= 0) || !pg_page_bundles_ready()) {
        return array();
    }

    $variants = pg_experiment_sheet_ready()
        ? " AND page.page_id NOT IN (SELECT experiment_variants.draft_page_id FROM experiment_variants
            JOIN experiments ON experiments.id = experiment_variants.experiment_id WHERE experiments.status <> 'ended')" : '';

    $rows = db_items(
        "SELECT page.page_id, page.page_name FROM page
        WHERE page.page_folder = '$draft_folder' AND " . pg_page_visual_design_sql() . $variants . "
        ORDER BY page.page_name");

    return pg_page_bundle_free_choices((array) $rows, pg_page_bundle_open_items(), 'draft');
}

/**
 * Pages left out of a choice list when an open bundle already has them: as
 * its draft ('draft') or as the live page of a replacement ('live'). Pure.
 *
 * @param array  $rows       page_id, page_name
 * @param array  $open_items pg_page_bundle_open_items()
 * @param string $as         'draft' or 'live'
 * @return array
 */
function pg_page_bundle_free_choices($rows, $open_items, $as)
{
    $column = ($as === 'live') ? 'live_page_id' : 'draft_page_id';
    $taken = array();

    foreach ((array) $open_items as $item) {
        $taken[(int) $item[$column]] = true;
    }

    $free = array();

    foreach ((array) $rows as $row) {
        if (!isset($taken[(int) $row['page_id']])) {
            $free[] = array('page_id' => (int) $row['page_id'], 'page_name' => (string) $row['page_name']);
        }
    }

    return $free;
}

/**
 * A bundle's pages as the screen lists them: the draft's name and design for
 * its Edit link, the live page's name, and "changed since" for a replacement
 * still waiting.
 *
 * @param int $bundle_id
 * @return array pg_page_bundle_items() rows with draft_style, kind ('new' or
 *               'replacement'), changed (bool), draft_gone (bool)
 */
function pg_page_bundle_screen_items($bundle_id)
{
    $items = pg_page_bundle_items($bundle_id);

    if (!$items) {
        return array();
    }

    $ids = array();

    foreach ($items as $item) {
        $ids[] = (int) $item['draft_page_id'];
    }

    $styles = array();

    foreach ((array) db_items("SELECT page_id, page_style FROM page WHERE page_id IN (" . implode(',', $ids) . ")") as $row) {
        $styles[(int) $row['page_id']] = (int) $row['page_style'];
    }

    foreach ($items as $i => $item) {
        $draft_id = (int) $item['draft_page_id'];
        $items[$i]['draft_style'] = isset($styles[$draft_id]) ? $styles[$draft_id] : 0;
        $items[$i]['draft_gone'] = !isset($styles[$draft_id]);
        $items[$i]['kind'] = ((int) $item['live_page_id'] > 0) ? 'replacement' : 'new';
        $items[$i]['changed'] = ($item['status'] === 'waiting') && pg_page_bundle_item_changed($item);
    }

    return $items;
}

/**
 * The names of the people a bundle names (made, scheduled, published), by
 * user id.
 *
 * @param array $user_ids
 * @return array user id => name
 */
function pg_page_bundle_people($user_ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) $user_ids))));

    if (!$ids) {
        return array();
    }

    $names = array();

    $rows = db_items(
        "SELECT user.user_id, user.user_username, contacts.first_name, contacts.last_name, contacts.business_country
        FROM user
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE user.user_id IN (" . implode(',', $ids) . ")");

    foreach ((array) $rows as $row) {
        $names[(int) $row['user_id']] = pg_user_display_name($row['first_name'], $row['last_name'], (string) $row['user_username'], $row['business_country']);
    }

    return $names;
}

/**
 * The publish time typed in the form as a unix time: 0 for an empty field,
 * -1 when it is not a date and time.
 *
 * @param string $text the site's date and time format, or ISO
 * @return int
 */
function pg_page_bundle_time_from_form($text)
{
    $text = trim((string) $text);

    if ($text === '') {
        return 0;
    }

    $iso = (string) prepare_form_data_for_input($text, 'date and time');

    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $iso)) {
        return -1;
    }

    $time = strtotime($iso);

    return ($time === false) ? -1 : (int) $time;
}

/**
 * The Publish and Take back buttons a bundle shows in a status: Publish
 * while it holds its drafts ("Publish the rest" once partly published),
 * Take back once anything of it is on the site. Pure.
 *
 * @param string $status
 * @return array publish (the button's label, '' for none), take_back (bool)
 */
function pg_page_bundle_screen_actions($status)
{
    $status = (string) $status;
    $publish = '';

    if (pg_page_bundle_holds($status)) {
        $publish = ($status === 'partial') ? lang('Publish the rest') : lang('Publish');
    }

    return array('publish' => $publish, 'take_back' => pg_page_bundle_may_move($status, 'reverted'));
}

/**
 * The publish dialog's posted choice[item id]: "replace" or "leave" for a
 * positive item id, anything else dropped. Pure.
 *
 * @param mixed $posted
 * @return array item id => 'replace' or 'leave'
 */
function pg_page_bundle_screen_choices($posted)
{
    $choices = array();

    foreach (is_array($posted) ? $posted : array() as $id => $choice) {
        if (is_string($choice) && in_array($choice, array('replace', 'leave'), true) && ctype_digit((string) $id) && ((int) $id > 0)) {
            $choices[(int) $id] = $choice;
        }
    }

    return $choices;
}

/**
 * The take-back dialog's posted kept[]: the positive item ids, once each.
 * Pure.
 *
 * @param mixed $posted
 * @return int[]
 */
function pg_page_bundle_screen_kept($posted)
{
    $kept = array();

    foreach (is_array($posted) ? $posted : array() as $id) {
        if (is_scalar($id) && ctype_digit((string) $id) && ((int) $id > 0) && !in_array((int) $id, $kept, true)) {
            $kept[] = (int) $id;
        }
    }

    return $kept;
}

/**
 * The notice a publish or take-back leaves on the screen. A run that wrote
 * but could not move the bundle reports that error. Pure.
 *
 * @param string $action 'publish' or 'take_back'
 * @param array  $done   pg_page_bundle_publish() or pg_page_bundle_take_back()
 * @return array ok (a notice, else an error), text
 */
function pg_page_bundle_screen_outcome($action, $done)
{
    $error = isset($done['error']) ? (string) $done['error'] : '';

    if (!empty($done['ok']) && ($error === '')) {
        return array('ok' => true, 'text' => ($action === 'take_back')
            ? lang('The bundle was taken back and its drafts are in Drafts again. Put the design right, then press Try again.')
            : lang('The bundle was published: its pages are on the site.'));
    }

    return array('ok' => false, 'text' => ($error !== '') ? $error : lang('The bundle cannot make that change now.'));
}

/**
 * Why the bundle's last publish stopped, for the alert above its pages: the
 * reason a timed publish held back or a failure wrote on the bundle
 * (failed_reason), as the bell line that links here names it. Only while the
 * bundle still holds drafts; a new publish attempt clears it. Pure.
 *
 * @param array $bundle status, failed_reason
 * @return array|null theme, title, text
 */
function pg_page_bundle_screen_failure($bundle)
{
    $status = isset($bundle['status']) ? (string) $bundle['status'] : '';
    $reason = isset($bundle['failed_reason']) ? trim((string) $bundle['failed_reason']) : '';

    if (($reason === '') || !pg_page_bundle_holds($status)) {
        return null;
    }

    $partial = ($status === 'partial');

    return array(
        'theme' => $partial ? 'danger' : 'warning',
        'title' => $partial ? lang('Release bundle partly published') : lang('Release bundle not published'),
        'text' => $reason,
    );
}

/**
 * The refusal of a Bundle settings save, '' when it may be written: checked
 * whole before the name or the time is written, so a refused save changes
 * nothing. A time left as it was is no change, even once it has passed
 * (the job has not run yet). Pure.
 *
 * @param array  $bundle status, publish_at
 * @param string $name   as posted
 * @param int    $time   pg_page_bundle_time_from_form()
 * @param int    $now
 * @return string
 */
function pg_page_bundle_settings_refusal($bundle, $name, $time, $now)
{
    if (!pg_page_bundle_may_change(isset($bundle['status']) ? $bundle['status'] : '')) {
        return lang('A published bundle cannot be changed.');
    }

    if (pg_page_bundle_clean_name($name) === '') {
        return lang('Give the bundle a name of up to 100 characters.');
    }

    $time = (int) $time;

    if ($time < 0) {
        return lang('The publish time is not a date and time.');
    }

    if (($time > 0) && ($time !== (int) $bundle['publish_at']) && ($time <= (int) $now)) {
        return lang('The publish time must be in the future.');
    }

    return '';
}

/**
 * What a saved publish time cannot do: a page changed on the site since it
 * was copied is replaced only by a person's choice, so at its time the whole
 * bundle would be held back. '' when nothing is in the way. Pure but for
 * lang().
 *
 * @param array[] $items pg_page_bundle_screen_items()
 * @param int     $time  the publish time, 0 for none
 * @return string
 */
function pg_page_bundle_time_warning($items, $time)
{
    $names = array();

    foreach (((int) $time > 0) ? (array) $items : array() as $item) {
        if (!empty($item['changed'])) {
            $names[] = '"' . (string) $item['live_name'] . '"';
        }
    }

    if (!$names) {
        return '';
    }

    return lang(array(
        'string' => 'The bundle will not be published at its time as it is now: {var:1} changed on the site since its copy was made. Make the same changes in the draft and press "I have carried the changes over", or publish the bundle by hand and choose Replace anyway.',
        'vars' => array(implode(', ', $names))));
}
