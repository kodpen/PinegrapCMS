<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings - a card's drawer: what a card opens beside its fields (a long
 * explanation, a form that has to stand alone) when it does not fit in the
 * card.
 *
 * Inside the Site Settings dialog it is a panel of the dialog that slides in
 * from its right edge over the pane, never a second dialog in the top layer: a
 * second dialog can be scrolled past, closes the settings with it when
 * Bootstrap swaps dialogs, and lets the unsaved pane be left by accident. The
 * settings_<key>.php page has no outer dialog, so there the same content is
 * Bootstrap's own drawer, opened by its data-api.
 *
 * A card hands its drawer over with the markup it prints beside the pane:
 *
 *     $pg_settings_modals[] = pg_settings_drawer('cron_jobs', $title, $body, !empty($pg_settings_in_dialog));
 *
 * and opens it with data-bs-toggle="drawer" data-bs-target="#cron_jobs", which
 * pg_settings_own_dialog_triggers() renames inside the dialog.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}


/**
 * The markup of one drawer.
 *
 * Inside the dialog the panel starts shut and the dialog's script opens it
 * (pgSettingsModal in backend.src.js): its Close is the script's, because
 * Bootstrap's data-bs-dismiss would find the settings dialog and close that.
 *
 * @param string $id the element id the card's button names
 * @param string $title the heading, as markup
 * @param string $body the content, as markup
 * @param bool $in_dialog true when drawn inside the Site Settings dialog
 * @param string $foot buttons kept in view under the scrolling body, as markup
 * @param string $line a line under the title (an address, a state pill), as markup
 * @param string $bar  a band under the head that does not scroll (the
 *                     segmented control of the drawer's tabs), as markup
 * @param string $tile an icon tile (.pg-icon-tile-lg) or an assistant's face
 *                     (ws_agent_face_html()) before the title, as markup
 * @return string
 */
function pg_settings_drawer($id, $title, $body, $in_dialog, $foot = '', $line = '', $bar = '', $tile = '')
{
    $id = (string) $id;
    $close = lang('Close');
    $under = ($line !== '') ? '<p class="small fg-2 mb-0 mt-1 d-flex flex-wrap align-items-center gap-3">' . $line . '</p>' : '';

    if ($in_dialog) {
        return '
                <div class="pg-sm-drawer" id="' . h($id) . '" role="dialog" aria-modal="true" aria-labelledby="' . h($id . '_title') . '" tabindex="-1">
                    <div class="pg-sm-drawer-head">
                        ' . $tile . (($under !== '') ? '<div class="flex-grow-1 min-w-0">' : '') . '<h3 class="pg-sm-drawer-title" id="' . h($id . '_title') . '">' . $title . '</h3>' . (($under !== '') ? $under . '</div>' : '') . '
                        <button type="button" class="btn-close" data-pgdrawer-close aria-label="' . h($close) . '" title="' . h($close) . '"></button>
                    </div>' . (($bar !== '') ? '
                    <div class="pg-sm-drawer-bar">' . $bar . '</div>' : '') . '
                    <div class="pg-sm-drawer-body">' . $body . '</div>' . (($foot !== '') ? '
                    <div class="pg-sm-drawer-foot">' . $foot . '</div>' : '') . '
                </div>';
    }

    return '
                <dialog class="drawer drawer-end pg-set-drawer" id="' . h($id) . '" aria-labelledby="' . h($id . '_title') . '">
                    <div class="drawer-header' . (($tile !== '') ? ' gap-3' : '') . '">
                        ' . $tile . (($under !== '') ? '<div class="flex-grow-1 min-w-0">' : '') . '<h5 class="drawer-title" id="' . h($id . '_title') . '">' . $title . '</h5>' . (($under !== '') ? $under . '</div>' : '') . '
                        <button type="button" class="btn-close" data-bs-dismiss="drawer" aria-label="' . h($close) . '"></button>
                    </div>' . (($bar !== '') ? '
                    <div class="pg-sm-drawer-bar border-bottom">' . $bar . '</div>' : '') . '
                    <div class="drawer-body">' . $body . '</div>' . (($foot !== '') ? '
                    <div class="drawer-footer pg-set-drawer-foot">' . $foot . '</div>' : '') . '
                </dialog>';
}


/**
 * The drawer holding the box a refused save marked, named by the save module
 * so the pane opens it again: the box cannot be seen or fixed in a shut
 * drawer. The first module's call wins; a call without an id only reads.
 *
 * @param string|null $id the drawer's element id; '' names none
 * @return string the drawer named so far, '' for none
 */
function pg_settings_drawer_refused($id = null)
{
    static $drawer = '';

    if (($drawer === '') && ($id !== null)) {
        $drawer = (string) $id;
    }

    return $drawer;
}


/**
 * The page a save sent from an open drawer of settings_<key>.php goes back
 * to, by the key that page names itself with: the pane's own, or that of a
 * page whose category became one of the pane's tabs. Pure.
 *
 * @param mixed  $page the key the request names
 * @param string $pane the category the save is for
 * @return string '' for the dialog's own save and for any other key
 */
function pg_settings_page_of($page, $pane)
{
    if (!is_string($page) || ($page === '')) {
        return '';
    }

    $moved = pg_settings_moved_categories();
    $home = isset($moved[$page]) ? $moved[$page][0] : $page;

    return ($home === (string) $pane) ? pg_settings_url($page) : '';
}


/**
 * Mark every control a settings screen draws as not-to-be-autofilled: the
 * cards, and everything a card hands over beside them in $pg_settings_modals
 * (a drawer, a sheet, a form of its own), in the Settings dialog
 * (fragment.php) and on the settings_<key>.php page (screen.php) alike.
 *
 * A password manager puts the saved user name into a field it reads as a
 * user name or an e-mail address: a support address, or the Hostname and
 * Username of the system e-mail drawer, saved with everything else and found
 * when mail stops arriving (#13020).
 *
 * One pass rather than an attribute per control, so a control added later --
 * in a card or a drawer -- is covered without anyone having to remember. A
 * control that already names an autocomplete token keeps it; a control
 * already stamped is not stamped twice. Script blocks are left as they are: a
 * control written inside a script's string is not a control yet, and an
 * attribute with double quotes would end a double-quoted string.
 *
 * "off" alone is ignored by Chrome on fields it is confident about; a token it
 * does not know is respected, and every browser treats an unknown token as off.
 *
 * @param string $html
 * @return string
 */
function pg_settings_stamp_autocomplete($html)
{
    // The opt-outs the password managers publish. Each one is that vendor's
    // own attribute, and a manager that does not know an attribute ignores it,
    // so they are all stamped together. They are the polite half of the
    // defence only: a manager is free to ignore all of it, and Kaspersky does
    // -- what actually keeps an unasked-for value out of the database is the
    // screen putting it back (pgSettingsFill in backend.src.js).
    $ignore = ' data-lpignore="true" data-1p-ignore data-bwignore data-form-type="other"';

    $parts = preg_split('#(<script\b.*?</script>)#is', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE);

    foreach ($parts as $at => $part) {

        if ($at % 2) {
            continue;
        }

        $parts[$at] = preg_replace_callback(
            '/<(input|select|textarea)\b([^>]*)>/i',
            function ($match) use ($ignore) {

                $attributes = $match[2];

                if (stripos($attributes, 'autocomplete=') === false) {
                    $attributes = ' autocomplete="pg-no-autofill"' . $attributes;
                }

                if (stripos($attributes, 'data-1p-ignore') === false) {
                    $attributes = $ignore . $attributes;
                }

                return '<' . $match[1] . $attributes . '>';
            },
            $part);
    }

    return implode('', $parts);
}
