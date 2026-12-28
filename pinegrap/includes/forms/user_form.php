<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The user account parts shared by the create and the edit screens
 * (add_user.php, edit_user.php): the two "User Rights" cards around the
 * permission rows of includes/user_permissions.php, the folder rights a
 * posted form gives, and the access records (folders, and for a user role
 * common regions, menus, contact groups, calendars and ad regions) written
 * from it. The screens keep what differs: the account card, validation, the
 * user row itself, sessions, notifications and redirects.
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
 * The "User Rights" cards: the full-access card a privileged role shows and
 * the card that holds the permission rows; after them, for every role, the
 * card of "May use assistants" when its row is drawn.
 *
 * @param string $permission_rows  pg_user_permission_ui()['rows']
 * @param string $assistants_row   pg_user_permission_ui()['assistants']
 * @return string
 */
function pg_user_form_rights_cards($permission_rows, $assistants_row = '')
{
    $output_assistants = ($assistants_row === '') ? '' : '

                    <div class="card mb-5" id="pg_permissions_assistants">
                        <div class="card-header bg-reset border-0 d-flex justify-content-between align-items-center">
                            <h2 class="pg-title-section mb-0">' . lang('Assistants') . '</h2>
                        </div>
                        <div class="card-body p-0">
                            <div class="pg-perms">' . $assistants_row . '
                            </div>
                        </div>
                    </div>';

    return '
                    <div class="card mb-5 d-none" id="pg_permissions_everything">
                        <div class="card-header bg-reset border-0 d-flex justify-content-between align-items-center">
                            <h2 class="pg-title-section mb-0">' . lang('User Rights') . '</h2>
                        </div>
                        <div class="card-body">
                            ' . pg_user_permission_everything() . '
                        </div>
                    </div>

                    <div class="card mb-5" id="pg_permissions_block">
                        <div class="card-header bg-reset border-0 d-flex justify-content-between align-items-center">
                            <h2 class="pg-title-section mb-0">' . lang('User Rights') . '</h2>
                            <span class="small fg-secondary" data-pg-tally="' . h(lang(array('string' => '{var:1} of {var:2} areas on', 'vars' => array('{n}', '{m}')))) . '"></span>
                        </div>
                        <div class="card-body p-0">
                            <div class="pg-perms" id="pg_permissions" data-pg-empty="' . h(lang('No selection')) . '">' . $permission_rows . '
                            </div>
                        </div>
                    </div>' . $output_assistants;
}

/**
 * The wide edit screen layout (ui/edit-screen-wide-layout.md): the form
 * column, the status column after it and the sticky save bar. $sticky_status
 * pins the status column's box below the top bar; a box taller than the
 * window would hide its bottom, so a tall one scrolls with the page.
 *
 * @param string $form_html  The cards the operator fills
 * @param string $status_html  The cards that are read
 * @param string $buttons_html  The save bar's buttons
 * @param bool $sticky_status
 * @return string
 */
function pg_user_form_layout($form_html, $status_html, $buttons_html, $sticky_status = true)
{
    // 3.3rem: the fixed control panel header covers the top of the window.
    // Without an offset position-sticky never pins the box; the class keeps
    // its cards the status column's look cards either way.
    $box = $sticky_status ? '<div class="position-sticky" style="top:3.3rem;">' : '<div class="position-sticky">';

    return '
                    <div class="row">
                        <div class="col-12 lg:col-8 2xl:col-9 order-1">' . $form_html . '
                        </div>
                        <div class="col-12 lg:col-4 2xl:col-3 order-2">
                            ' . $box . $status_html . '
                            </div>
                        </div>
                        <div class="col-12 order-3 position-sticky" style="bottom:0; z-index:3;">
                            <nav class="buttons navigation text-center mb-7" aria-label="' . h(lang('data edit buttons')) . '">
                                <div class="container">
                                    <div class="btn-group flex-wrap justify-content-center">' . $buttons_html . '
                                    </div>
                                </div>
                            </nav>
                        </div>
                    </div>';
}

/**
 * Whether Edit User offers "Reset Password & Send Link": never on one's own
 * account (reset_password.php refuses it; the change password screen is
 * offered instead), and not on a disabled account, whose set password link
 * set_password.php would refuse. Pure.
 *
 * @param int $user_id
 * @param int $editor_id
 * @param bool $disabled  pg_user_is_disabled() of the account
 * @return string 'own', 'disabled' or 'offer'
 */
function pg_user_form_reset_offer($user_id, $editor_id, $disabled)
{
    if ((int) $user_id === (int) $editor_id) {
        return 'own';
    }

    return $disabled ? 'disabled' : 'offer';
}

/**
 * The edit screen's "Reset Password & Send Link" link. The confirmation's texts go
 * into the handler as one JSON object and the handler through h(), so an
 * apostrophe or a quote in any language's wording cannot end a JavaScript
 * string and leave the link doing nothing.
 *
 * @return string
 */
function pg_user_form_reset_password_button()
{
    $options = array(
        'title'       => lang('Reset Password & Send Link'),
        'message'     => lang('Are you sure you want to reset the user\'s password and email the user a link to set a new password?'),
        'confirmText' => lang('Reset Password & Send Link'),
        'cancelText'  => lang('Cancel'),
        'variant'     => 'warning',
    );

    $onclick = 'event.preventDefault(); pgConfirm(' . json_encode($options) . ').then(function(ok){if(ok) document.reset_password_form.submit();}); return false;';

    return '<a class="pg-button pg-button-quiet pg-button-sm" href="#" onclick="' . h($onclick) . '"><i class="bi bi-key" aria-hidden="true"></i>' . h(lang('Reset Password & Send Link')) . '</a>';
}

/**
 * Edit User's Delete in the save bar. Locked (one's own account, the last
 * enabled administrator), it is a disabled control without the delete value: a
 * class alone left it focusable, and Enter or Space posted the form without
 * "Delete", which the screen took for a save. Open, it skips the browser's
 * check of the fields: a blank Username kept the account from being deleted.
 *
 * @param bool $allow_delete
 * @param string $note  The sentence beside a locked Delete, not escaped
 * @return string
 */
function pg_user_form_delete_button($allow_delete, $note = '')
{
    $label = '<i class="bi bi-trash me-3"></i><span class="pg-btn-label">' . lang(array('string' => 'Delete')) . '</span>';

    if (!$allow_delete) {
        return '<button type="button" class="btn my-1 btn-solid theme-danger" disabled="disabled">' . $label . '</button>'
            . (($note !== '') ? '<span class="form-text fg-secondary small my-1">' . h($note) . '</span>' : '');
    }

    return '<button type="submit" name="submit_delete" value="Delete" formnovalidate class="btn my-1 btn-solid theme-danger" data-confirm-content="'
        . h(lang(array('string' => 'WARNING: This {var:1} will be permanently deleted.', 'vars' => array(lang('user'))))) . '">' . $label . '</button>';
}

/**
 * What Edit User's Password fact says. An account the panel created or
 * reset holds a random password nobody is told, stamped as changed at that
 * moment, and a set password link issued at the same time or later: until
 * the owner uses the link no password of theirs exists, so the stamp is no
 * "last changed" date. Pure.
 *
 * @param int $changed_at  user_password_changed_at, 0 when not recorded
 * @param int $link_issued_at  pg_set_password_link_issued_at(), 0 for none
 * @param int $now
 * @return string 'link_waiting', 'link_expired', 'changed' or 'unknown'
 */
function pg_user_password_state($changed_at, $link_issued_at, $now)
{
    $changed_at = (int) $changed_at;
    $link_issued_at = (int) $link_issued_at;

    if (($link_issued_at > 0) && ($changed_at <= $link_issued_at)) {
        return pg_set_password_link_live($link_issued_at, $now) ? 'link_waiting' : 'link_expired';
    }

    return ($changed_at > 0) ? 'changed' : 'unknown';
}

/**
 * The hint beside Edit User's role cards. Cards that can change say what a
 * change does; locked cards say why the role stays: a manager's (only an
 * administrator or a designer hands out roles), or the last enabled
 * administrator's. Not escaped. Pure.
 *
 * @param bool $locked  The cards are drawn disabled
 * @param int $editor_role
 * @return string
 */
function pg_user_form_role_hint($locked, $editor_role)
{
    if (!$locked) {
        return lang('Changing the role changes the rights below.');
    }

    if ((int) $editor_role === 0) {
        return lang('The last administrator keeps this role.');
    }

    return lang('Only an administrator or a designer can change the role.');
}

/**
 * The role a posted form asks for: a whole number from 0 to 3. A value that
 * is not one (text, a decimal, an array) is no role, so it can never be read
 * as 0 (administrator) the way a cast or a lenient server would read it.
 * Pure.
 *
 * @param mixed $value  The posted value; null when the field was not sent
 * @param int|null $missing  The role a missing field stands for
 * @return int|null  0-3, or null for no valid role
 */
function pg_user_form_role($value, $missing = null)
{
    if ($value === null) {
        return $missing;
    }

    if (is_int($value)) {
        $value = (string) $value;
    }

    if (!is_string($value) || !ctype_digit($value)) {
        return null;
    }

    $role = (int) $value;

    return ($role <= 3) ? $role : null;
}

/**
 * The SQL value of a new user's user_contact: the posted contact id, or NULL
 * when there is none. An empty text would be stored as 0 by a lenient
 * server, and the Registered Users view would count the user. Pure.
 *
 * @param mixed $contact_id
 * @return string
 */
function pg_user_contact_sql($contact_id)
{
    if (is_int($contact_id)) {
        $contact_id = (string) $contact_id;
    }

    if (!is_string($contact_id) || !ctype_digit($contact_id) || ((int) $contact_id === 0)) {
        return 'NULL';
    }

    return "'" . (int) $contact_id . "'";
}

/**
 * The posted Reward Points as the integer user_reward_points holds (int
 * unsigned): blank is 0, anything that is not a whole number from 0 to
 * 4294967295 is null. A lenient server would clamp -5 to 0, cut "12,50" to
 * 12 and cap a larger number, and the screen would still say it saved. Pure.
 *
 * @param mixed $value  The posted value; null when the field was not sent
 * @return int|null
 */
function pg_user_form_reward_points($value)
{
    if ($value === null) {
        return 0;
    }

    if (is_int($value)) {
        $value = (string) $value;
    }

    if (!is_string($value)) {
        return null;
    }

    $value = trim($value);

    if ($value === '') {
        return 0;
    }

    if (!ctype_digit($value) || (strlen(ltrim($value, '0')) > 10)) {
        return null;
    }

    $points = (float) $value;

    return ($points <= 4294967295) ? (int) $value : null;
}

/**
 * Whether a user text fits its varchar(100) column (user_username,
 * user_email, user_password_hint, user_badge_label). A lenient server cuts a longer value, which also gets
 * around the uniqueness check run on the whole value. Pure.
 *
 * @param mixed $value
 * @return bool
 */
function pg_user_form_text_fits($value)
{
    return mb_strlen((string) $value, 'UTF-8') <= 100;
}

/**
 * What Import Users draws as chosen: the screen's defaults when the form is
 * fresh, or what was posted when a refused file sends the operator back.
 * $fields are the posted fields kept by the liveform (name => value); the
 * role field is always posted (a radio or, for a manager, a hidden field),
 * so it tells a refused form from a fresh one. Pure.
 *
 * selected: posted ids per box prefix (edit_4 => edit, menu_5 => menu).
 * page_types: '1' or '0' for each page type box, so an unticked box is not
 * drawn with the ticked default an empty value gets. counts: the rows'
 * first gate state (pg_user_permission_ui()). use_assistants: '1' or '0'
 * as a refused form posted the switch, null for on.
 *
 * @param array $fields
 * @return array
 */
function pg_user_import_choices($fields)
{
    $prefixes = array('edit', 'view', 'common_region', 'shared_component', 'menu', 'ad_region', 'calendar', 'contact_group_for_contact', 'contact_group');

    $choices = array(
        'refill'        => isset($fields['role']),
        'role'          => '3',
        'values'        => array('create_pages' => '1', 'delete_pages' => '1', 'publish_calendar_events' => 'yes'),
        'page_types'    => array(),
        'selected'      => array_fill_keys($prefixes, array()),
        'expiry'        => array(),
        'counts'        => array(),
        'home_page'     => '',
        'reward_points' => '',
        'badge'         => false,
        'badge_label'   => '',
        'notify_user'   => false,
        // "May use assistants": null draws it on, as for a new person.
        'use_assistants' => null,
    );

    if (!$choices['refill']) {
        return $choices;
    }

    $choices['role'] = (string) $fields['role'];
    $choices['values'] = array();

    foreach ($fields as $name => $value) {
        if (!is_scalar($value)) {
            continue;
        }

        $name = (string) $name;
        $value = (string) $value;
        $choices['values'][$name] = $value;

        if (preg_match('/^view_(\d+)_expiration_date$/', $name, $match)) {
            if (trim($value) !== '') {
                $choices['expiry'][$match[1]] = trim($value);
            }
        } elseif (($value === '1') && preg_match('/^(' . implode('|', $prefixes) . ')_(\d+)$/', $name, $match)) {
            $choices['selected'][$match[1]][] = $match[2];
        }
    }

    foreach (array(
        'billing_information', 'calendar_event_view', 'calendar_view', 'catalog', 'catalog_detail',
        'custom_form', 'custom_form_confirmation', 'email_a_friend', 'express_order', 'folder_view',
        'form_item_view', 'form_list_view', 'form_view_directory', 'order_form', 'order_preview',
        'order_receipt', 'photo_gallery', 'shipping_address_and_arrival', 'shipping_method', 'shopping_cart') as $page_type) {
        $field = 'set_page_type_' . $page_type;
        $choices['page_types'][$field] = (($choices['values'][$field] ?? '') === '1') ? '1' : '0';
    }

    $choices['counts'] = array(
        'edit_folders'      => count($choices['selected']['edit']),
        'view_folders'      => count($choices['selected']['view']),
        'common_regions'    => count($choices['selected']['common_region']),
        'shared_components' => count($choices['selected']['shared_component']),
        'menus'             => count($choices['selected']['menu']),
        'ad_regions'        => count($choices['selected']['ad_region']),
    );

    $choices['home_page'] = $choices['values']['home_page'] ?? '';
    $choices['reward_points'] = $choices['values']['reward_points'] ?? '';
    $choices['badge'] = (($choices['values']['badge'] ?? '') === '1');
    $choices['badge_label'] = $choices['values']['badge_label'] ?? '';
    $choices['notify_user'] = (($choices['values']['notify_user'] ?? '') === '1');
    // A form that drew the switch says whether it was on.
    $choices['use_assistants'] = isset($choices['values']['use_assistants_drawn'])
        ? ((($choices['values']['use_assistants'] ?? '') === '1') ? '1' : '0')
        : null;

    return $choices;
}

/**
 * Why a row of Import Users cannot be stored as written: an e-mail address
 * or user name longer than its column. The e-mail pattern sets no length,
 * and on a strict server the user INSERT of such a row failed halfway
 * through the file, after the rows before it were written. Pure.
 *
 * @param string $email  trimmed
 * @param string $username  trimmed, '' when the file gives none
 * @return array  reasons, empty when the row fits
 */
function pg_user_import_row_problems($email, $username)
{
    $problems = array();

    if (!pg_user_form_text_fits($email)) {
        $problems[] = lang(array('string' => '{var:1} is too long.', 'vars' => lang('User Email')));
    }

    if (($username !== '') && !pg_user_form_text_fits($username)) {
        $problems[] = lang(array('string' => '{var:1} is too long.', 'vars' => lang('Username')));
    }

    return $problems;
}

/**
 * The posted fields that cannot be stored as sent, field => 'invalid' or
 * 'too_long': Reward Points that are not a whole number in the column's
 * range, a username, e-mail address, password hint or badge label longer
 * than its column. A lenient server
 * would clamp or cut them and the screen would still say it saved. Pure.
 *
 * @param array $post
 * @return array
 */
function pg_user_form_field_problems($post)
{
    $problems = array();

    if (pg_user_form_reward_points($post['reward_points'] ?? null) === null) {
        $problems['reward_points'] = 'invalid';
    }

    foreach (array('username', 'email', 'password_hint', 'badge_label') as $field) {
        if (isset($post[$field]) && is_scalar($post[$field]) && !pg_user_form_text_fits($post[$field])) {
            $problems[$field] = 'too_long';
        }
    }

    return $problems;
}

/**
 * The sentence for a problem of pg_user_form_field_problems(), escaped HTML.
 *
 * @param string $field
 * @param string $problem
 * @return string
 */
function pg_user_form_field_problem_message($field, $problem)
{
    $labels = array(
        'reward_points' => lang('Reward Points'),
        'username' => lang('Username'),
        'email' => lang('User Email'),
        'password_hint' => lang('User Password Hint'),
        'badge_label' => lang('Badge Label'),
    );

    $label = $labels[$field] ?? $field;

    if ($problem === 'too_long') {
        return h(lang(array('string' => '{var:1} is too long.', 'vars' => $label)));
    }

    return h(lang(array('string' => '{var:1} is invalid', 'vars' => $label))) . '.';
}

/**
 * Why a new account may not be linked to the posted contact record, or ''.
 * $lookup is what pg_user_contact_holder() read: 'found' (the contact
 * exists) and 'username' (the account already linked to it, null when
 * none). A contact id that is not a positive whole number links nothing
 * (pg_user_contact_sql()) and is no problem. Pure.
 *
 * @param mixed $contact_id
 * @param array $lookup
 * @return string  '', 'contact_missing' or 'contact_taken'
 */
function pg_user_form_contact_problem($contact_id, $lookup)
{
    if (pg_user_contact_sql($contact_id) === 'NULL') {
        return '';
    }

    if (empty($lookup['found'])) {
        return 'contact_missing';
    }

    if (isset($lookup['username']) && ($lookup['username'] !== null)) {
        return 'contact_taken';
    }

    return '';
}

/**
 * The sentence for a problem of pg_user_form_contact_problem(), escaped HTML.
 *
 * @param string $problem
 * @param string $username  The account the contact is linked to
 * @return string
 */
function pg_user_form_contact_problem_message($problem, $username = '')
{
    if ($problem === 'contact_taken') {
        return h(lang(array('string' => 'This contact record already belongs to the user "{var:1}".', 'vars' => (string) $username)));
    }

    return h(lang('The contact record was not found.'));
}

/**
 * The user form's markup with the values a refused save sent, so the screen
 * it goes back to shows what was typed: text fields take the sent value,
 * checkboxes and radios are checked only when they were sent, a select picks
 * the sent option. Hidden, password, file, button and disabled inputs keep
 * what the screen drew (the token, the account id, a role the editor may not
 * change). Fields not in $values keep their markup, except checkboxes and
 * radios, which a form does not send when unchecked. With $only, a field
 * it does not name keeps its markup whatever was sent. Pure.
 *
 * @param string $html
 * @param array $values  name => value as the form sent them
 * @param string[]|null $only  the names of the fields to refill, null for all
 * @return string
 */
function pg_user_form_refill($html, $values, $only = null)
{
    $html = preg_replace_callback('/<input\s[^>]*>/is', function ($match) use ($values, $only) {
        $tag = $match[0];

        if (!preg_match('/\sname="([^"]*)"/i', $tag, $name_match)) {
            return $tag;
        }

        $name = html_entity_decode($name_match[1], ENT_QUOTES, 'UTF-8');
        $type = preg_match('/\stype="([^"]*)"/i', $tag, $type_match) ? strtolower($type_match[1]) : 'text';

        if (in_array($type, array('hidden', 'password', 'file', 'submit', 'button', 'image', 'reset'), true)
            || preg_match('/\sdisabled(\s|=|\/?>)/i', $tag)
            || (($only !== null) && !in_array($name, $only, true))) {
            return $tag;
        }

        $sent = $values[$name] ?? null;

        if (($type === 'checkbox') || ($type === 'radio')) {
            $value = preg_match('/\svalue="([^"]*)"/i', $tag, $value_match)
                ? html_entity_decode($value_match[1], ENT_QUOTES, 'UTF-8') : 'on';
            $checked = is_array($sent) ? in_array($value, array_map('strval', $sent), true) : (is_scalar($sent) && ((string) $sent === $value));
            $tag = preg_replace('/\schecked(="[^"]*")?(?=[\s\/>])/i', '', $tag);

            return $checked ? preg_replace('/\s*(\/?>)$/', ' checked="checked" $1', $tag) : $tag;
        }

        if (!is_scalar($sent)) {
            return $tag;
        }

        $value_html = ' value="' . h((string) $sent) . '"';

        if (preg_match('/\svalue="[^"]*"/i', $tag)) {
            return preg_replace('/\svalue="[^"]*"/i', pg_regex_replacement($value_html), $tag, 1);
        }

        return preg_replace('/\s*(\/?>)$/', pg_regex_replacement($value_html) . ' $1', $tag);
    }, $html);

    return preg_replace_callback('/(<select\s[^>]*>)(.*?)(<\/select>)/is', function ($match) use ($values, $only) {
        if (!preg_match('/\sname="([^"]*)"/i', $match[1], $name_match) || preg_match('/\sdisabled(\s|=|>)/i', $match[1])) {
            return $match[0];
        }

        $name = html_entity_decode($name_match[1], ENT_QUOTES, 'UTF-8');

        if (($only !== null) && !in_array($name, $only, true)) {
            return $match[0];
        }

        $sent = $values[$name] ?? null;

        if (!is_scalar($sent)) {
            return $match[0];
        }

        $options = preg_replace_callback('/<option\s[^>]*>/is', function ($option) use ($sent) {
            $tag = preg_replace('/\sselected(="[^"]*")?(?=[\s>])/i', '', $option[0]);
            $value = preg_match('/\svalue="([^"]*)"/i', $tag, $value_match)
                ? html_entity_decode($value_match[1], ENT_QUOTES, 'UTF-8') : null;

            return ($value === (string) $sent) ? substr($tag, 0, -1) . ' selected="selected">' : $tag;
        }, $match[2]);

        return $match[1] . $options . $match[3];
    }, $html);
}

/**
 * The values a refused save of $form left in the session
 * (liveform::add_fields_to_session()), name => value; empty when the screen
 * is opened afresh.
 *
 * @param string $form
 * @return array
 */
function pg_user_form_sent_values($form)
{
    $fields = $_SESSION['software']['liveforms'][$form][0] ?? array();

    if (!is_array($fields) || (($fields['__prefill'] ?? true) !== false)) {
        return array();
    }

    $values = array();

    foreach ($fields as $name => $field) {
        if (is_array($field) && array_key_exists('value', $field)) {
            $values[$name] = $field['value'];
        }
    }

    return $values;
}

/**
 * The private folders whose posted expiration date is a problem: 'invalid'
 * (a checked folder whose date is not a date, which would save no access),
 * 'past' (a date already gone, so the access ends as it is given) and
 * 'refused' (a date that is not taken as an end, pg_folder_right_end()). Only
 * folders given view rights are read. Pure.
 *
 * @param array $post  The posted form
 * @param array $folders  folder id => folder name
 * @param string $today  'Y-m-d'
 * @param array $ends  pg_user_form_marked_ends()
 * @return array  'invalid' => names, 'past' => names, 'refused' => names
 */
function pg_user_form_expiry_problems($post, $folders, $today, $ends = array())
{
    $problems = array('invalid' => array(), 'past' => array(), 'refused' => array());

    foreach ((array) $folders as $folder_id => $folder_name) {
        if ((($post['view_' . $folder_id] ?? '') != 1) || (($post['edit_' . $folder_id] ?? '') == 1)) {
            continue;
        }

        if (trim((string) ($post['view_' . $folder_id . '_expiration_date'] ?? '')) === '') {
            continue;
        }

        $rights = pg_user_form_folder_rights($post, $folder_id, $ends[(int) $folder_id] ?? '');

        if ($rights['expiration_date'] === null) {
            $problems['refused'][] = (string) $folder_name;
        } elseif ($rights['rights'] != 1) {
            $problems['invalid'][] = (string) $folder_name;
        } elseif ($rights['expiration_date'] < $today) {
            $problems['past'][] = (string) $folder_name;
        }
    }

    return $problems;
}

/**
 * The view rights of an account that end on the day no typed right may end on
 * (PG_FILE_AUTHOR_KEPT): a save that leaves them unchanged keeps them.
 *
 * @param int|string $user_id  0 for an account not made yet
 * @return array  folder id => that day
 */
function pg_user_form_marked_ends($user_id)
{
    $ids = ((int) $user_id > 0) ? (array) db_values("SELECT aclfolder_folder FROM aclfolder
        WHERE aclfolder_user = '" . (int) $user_id . "' AND aclfolder_rights = 1 AND expiration_date = '" . PG_FILE_AUTHOR_KEPT . "'") : array();

    return array_fill_keys(array_map('intval', $ids), PG_FILE_AUTHOR_KEPT);
}

/**
 * Stops the save with an error when a checked private folder has an
 * expiration date that is not a date, which would silently give no access,
 * or one that is not taken as an end. Called before anything is written.
 *
 * @param array $post  The posted form
 * @param int|string $user_id  The account edited, 0 for a new one
 * @return array  The names of the folders whose date is already gone, for a
 *                warning after the save
 */
function pg_user_form_check_expiry_dates($post, $user_id = 0)
{
    $folders = array();

    foreach (db_items("SELECT folder_id, folder_name FROM folder") as $folder) {
        $folders[$folder['folder_id']] = $folder['folder_name'];
    }

    $problems = pg_user_form_expiry_problems($post, $folders, date('Y-m-d'), pg_user_form_marked_ends($user_id));

    if ($problems['refused']) {
        output_error(h(pg_folder_right_end_message(implode(', ', $problems['refused']))) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }

    if ($problems['invalid']) {
        output_error(h(lang(array('string' => 'The expiration date of these private folders is not a valid date: {var:1}', 'vars' => array(implode(', ', $problems['invalid']))))) . ' <a href="javascript:history.go(-1);">' . lang('Go back') . '</a>.');
    }

    return $problems['past'];
}

/**
 * The warning that names the private folders whose expiration date has
 * already passed, '' when there are none.
 *
 * @param array $folder_names
 * @return string  Escaped HTML
 */
function pg_user_form_past_expiry_warning($folder_names)
{
    if (!$folder_names) {
        return '';
    }

    return h(lang(array('string' => 'The access to these private folders has already expired: {var:1}', 'vars' => array(implode(', ', $folder_names)))));
}

/**
 * The rights a posted form gives on one folder: edit (2), view (1), or none
 * (0). View may carry an expiration date; an invalid date gives no access.
 *
 * @param array $post  The posted form
 * @param int|string $folder_id
 * @param string $stored_end  The end date the account's row has now
 * @return array  'rights' => 0, 1 or 2; 'expiration_date' => 'Y-m-d' or '',
 *                null (rights 0) for a date that is not taken as an end
 */
function pg_user_form_folder_rights($post, $folder_id, $stored_end = '')
{
    $expiration = '';

    // if the user was given edit rights to this folder, then set rights value to 2
    if (($post['edit_' . $folder_id] ?? '') == 1) {
        $rights = 2;

    // else if the user was given view rights to this folder, then deal with that.
    } elseif (($post['view_' . $folder_id] ?? '') == 1) {
        // Remove spaces from beginning and end of date.
        $expiration_date = trim($post['view_' . $folder_id . '_expiration_date'] ?? '');

        // If an expiration date was entered, then validate it.
        if ($expiration_date != '') {
            // In storage format; a date that is not valid or not taken gives no access.
            $expiration = pg_folder_right_end(prepare_form_data_for_input($expiration_date, 'date'), $stored_end);
            $rights = in_array($expiration, array('', null), true) ? 0 : 1;

        // Otherwise an expiration date was not entered, so just give user access.
        } else {
            $rights = 1;
        }

    // else the user was was given no rights to this folder, so set rights value to 0
    } else {
        $rights = 0;
    }

    return array('rights' => $rights, 'expiration_date' => $expiration);
}


/**
 * The user columns of the optional modules that the edit save writes, as
 * column => posted field, for the rows the edit screen drew. A row that was
 * not drawn posts nothing; writing its column anyway would store '' or 0 and
 * take the right away while the module is off. $drawn keys: password_hint,
 * forms, calendars, ecommerce, offline_payment, erp (true when drawn). The
 * offline payment switch sits in the Commerce panel, so it needs both.
 */
function pg_user_form_module_columns($drawn)
{
    $on = function ($key) use ($drawn) {
        return !empty($drawn[$key]);
    };

    $columns = array();

    if ($on('password_hint')) {
        $columns['user_password_hint'] = 'password_hint';
    }

    if ($on('forms')) {
        $columns['user_manage_forms'] = 'manage_forms';
    }

    if ($on('calendars')) {
        $columns['user_manage_calendars'] = 'manage_calendars';
        $columns['user_publish_calendar_events'] = 'publish_calendar_events';
    }

    if ($on('ecommerce')) {
        $columns['user_manage_ecommerce'] = 'manage_ecommerce';
        $columns['user_view_card_data'] = 'view_card_data';
        $columns['manage_ecommerce_reports'] = 'manage_ecommerce_reports';

        if ($on('offline_payment')) {
            $columns['user_set_offline_payment'] = 'set_offline_payment';
        }
    }

    if ($on('erp')) {
        $columns['manage_erp'] = 'manage_erp';
        $columns['manage_erp_cash'] = 'manage_erp_cash';
        $columns['manage_erp_settings'] = 'manage_erp_settings';
    }

    return $columns;
}

/**
 * What an account may do, as one digest: its role, whether it is disabled,
 * its right columns, the folders it reaches with their end dates and the
 * single items it was given. Edit User posts the digest it opened with
 * (rights_was) and its save, which writes every right anew, compares it: a
 * right taken away, a role lowered or an account disabled meanwhile was
 * given back by a save that only corrected an e-mail address, and an access
 * the person bought meanwhile was taken away. Pure.
 *
 * @param array $account  the user row
 * @param array $folders  aclfolder rows (aclfolder_folder, aclfolder_rights, expiration_date)
 * @param array $items    xref table => the item ids given
 * @return string
 */
function pg_user_form_rights_digest($account, $folders, $items)
{
    $rights = array('disabled' => ((int) ($account['user_disabled_at'] ?? 0) > 0) ? '1' : '0');

    foreach ((array) $account as $column => $value) {
        if (preg_match('/^(user_role|use_assistants|manage_.+|user_(manage|set|view|publish)_.+|user_(create|delete)_pages)$/', (string) $column)) {
            $rights[$column] = (string) $value;
        }
    }

    // A folder without a right may have a row with 0 or none.
    foreach ((array) $folders as $folder) {
        if ((int) $folder['aclfolder_rights'] > 0) {
            $rights['folder ' . (int) $folder['aclfolder_folder']] = (int) $folder['aclfolder_rights'] . ' ' . $folder['expiration_date'];
        }
    }

    foreach ((array) $items as $table => $ids) {
        $ids = array_unique(array_map('intval', (array) $ids));
        sort($ids);
        $rights[$table] = implode(',', $ids);
    }

    ksort($rights);

    return sha1(serialize($rights));
}

/**
 * pg_user_form_rights_digest() of a stored account.
 *
 * @param int $user_id
 * @return string
 */
function pg_user_form_stored_rights_digest($user_id)
{
    $where = " WHERE user_id = '" . (int) $user_id . "'";

    $tables = array(
        'users_common_regions_xref' => 'common_region_id',
        'users_menus_xref' => 'menu_id',
        'users_contact_groups_xref' => 'contact_group_id',
        'users_calendars_xref' => 'calendar_id',
        'users_ad_regions_xref' => 'ad_region_id',
    );

    if (pg_schema_has('users_shared_components_xref')) {
        $tables['users_shared_components_xref'] = 'shared_component_id';
    }

    $items = array();

    foreach ($tables as $table => $column) {
        $items[$table] = db_values("SELECT " . $column . " FROM " . $table . $where);
    }

    return pg_user_form_rights_digest(
        db_item("SELECT * FROM user" . $where),
        db_items("SELECT aclfolder_folder, aclfolder_rights, expiration_date FROM aclfolder WHERE aclfolder_user = '" . (int) $user_id . "'"),
        $items);
}

/**
 * The account fields of Edit User compared with what the form was drawn with.
 *
 * @return array field => kind (includes/fn/form_opened_values.php)
 */
function pg_user_form_opened_kinds()
{
    return array('username' => 'text', 'email' => 'text', 'password_hint' => 'text', 'home_page' => 'number', 'badge' => 'number', 'badge_label' => 'text');
}

/**
 * Those fields as they are stored now.
 *
 * @param int $user_id
 * @return array field => value
 */
function pg_user_form_opened_row($user_id)
{
    return (array) db_item(
        "SELECT user_username AS username, user_email AS email, user_password_hint AS password_hint,
            user_home AS home_page, user_badge AS badge, user_badge_label AS badge_label
        FROM user WHERE user_id = '" . (int) $user_id . "'");
}

/**
 * The posted account with every field nobody changed on the form holding
 * what is stored now. A form without opened_values stays as posted.
 *
 * @param array $post
 * @param array $stored pg_user_form_opened_row()
 * @return array
 */
function pg_user_form_keep_unchanged($post, $stored)
{
    $kinds = pg_user_form_opened_kinds();
    $values = array();

    foreach (array_keys($kinds) as $field) {
        $values[$field] = is_scalar($post[$field] ?? '') ? (string) ($post[$field] ?? '') : '';
    }

    $untouched = pg_form_opened_untouched($post['opened_values'] ?? null, $values, $kinds);

    return array_intersect_key($stored, array_flip($untouched)) + $post;
}

/**
 * The posted username and e-mail address as the save uses them: a name nobody
 * changed is the stored one byte for byte, a changed address is read as
 * pasted text (pg_email_address_pasted()). The other account fields go
 * through pg_user_form_keep_unchanged() with them.
 *
 * @param array $post
 * @param array $stored pg_user_form_opened_row()
 * @return array
 */
function pg_user_form_posted_names($post, $stored)
{
    foreach (array('username', 'email') as $field) {
        $post[$field] = trim((string) ($post[$field] ?? ''));
    }

    $post = pg_user_form_keep_unchanged($post, $stored);

    if ($post['email'] !== (string) ($stored['email'] ?? '')) {
        $post['email'] = pg_email_address_pasted($post['email']);
    }

    return $post;
}

/**
 * The names a save of Edit User changes, for pg_user_write_problem(): a
 * stored username or address that would be refused today does not stop a
 * save that leaves it alone. Pure.
 *
 * @param array $post   pg_user_form_posted_names()
 * @param array $stored pg_user_form_opened_row()
 * @return string[] 'username', 'email' or both
 */
function pg_user_form_names_to_check($post, $stored)
{
    return array_values(array_filter(array('username', 'email'), function ($field) use ($post, $stored) {
        return (string) ($post[$field] ?? '') !== (string) ($stored[$field] ?? '');
    }));
}

/**
 * The attributes of Edit User's e-mail box that depend on what is stored. A
 * stored value that is not an address is drawn as plain text, or the browser
 * would hold every save back and the mask would rewrite it; a stored empty
 * one may stay empty. The save checks what is typed instead. Pure.
 *
 * @param string $stored
 * @return string HTML attributes with a space before them
 */
function pg_user_form_email_attributes($stored)
{
    $stored = (string) $stored;

    if (($stored !== '') && !validate_email_address($stored)) {
        return ' type="text" inputmode="email" required';
    }

    return ' type="email" inputmode="email" data-inputmask-alias="email"' . (($stored !== '') ? ' required' : '');
}

/**
 * The fields Edit User keeps as typed when its save is refused because the
 * account's rights changed meanwhile: none that gives a right, so the rights
 * drawn are the stored ones.
 *
 * @return string[]
 */
function pg_user_form_account_fields()
{
    return array('username', 'email', 'password_hint', 'reward_points', 'badge', 'badge_label');
}

/**
 * Inserts the items of one table the posted form selected for a user, from
 * the "<prefix><id>" boxes of its permission panel.
 *
 * @param string $select_sql  SELECT of the item ids, one `id` column
 * @param string $prefix  The posted field name before the id
 * @param string $xref_table
 * @param string $xref_column
 * @param int|string $user_id
 * @param array $post
 */
function pg_user_form_save_xref($select_sql, $prefix, $xref_table, $xref_column, $user_id, $post)
{
    $result = mysqli_query(db::$con, $select_sql) or output_error('Query failed.');

    $items = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $items[] = $row;
    }

    // loop through all items and input them if they were selected
    foreach ($items as $item) {
        if (($post[$prefix . $item['id']] ?? '') == 1) {
            $query =
                "INSERT INTO " . $xref_table . " (
                    user_id,
                    " . $xref_column . ")
                VALUES (
                    ?,
                    ?)";
            db_q($query, array((string) $user_id, (string) $item['id'])) or output_error('Query failed.');
        }
    }
}

/**
 * The folders whose rights a user form writes: every folder but those its
 * trees leave out, the Recycle Bin and what is in it. Pure.
 *
 * @param array $folder_ids  every folder
 * @param array $bin_folder_ids  pg_recycle_bin_folder_ids()
 * @return int[]
 */
function pg_user_form_written_folders($folder_ids, $bin_folder_ids)
{
    return array_values(array_diff(array_map('intval', (array) $folder_ids), array_map('intval', (array) $bin_folder_ids)));
}

/**
 * The hidden field that tells the save which folders the open form could show.
 * A folder restored from the Recycle Bin after the form was opened, or made
 * since, is in none of its trees, so the form says nothing about it.
 *
 * @param array|null $person  Who opens the form, as pg_file_open() takes one
 * @return string
 */
function pg_user_form_folders_shown_field($person = null)
{
    if (!function_exists('pg_folder_hidden')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
    }

    $shown = pg_user_form_written_folders(db_values("SELECT folder_id FROM folder"), array_merge(pg_recycle_bin_folder_ids(), pg_folders_hidden_ids($person)));

    return '<input type="hidden" name="folders_shown" value="' . implode(',', $shown) . '" />';
}

/**
 * The folders a posted form did not show, whose stored rights the save keeps:
 * none when the form does not tell which it showed. Pure.
 *
 * @param array $post  The posted form
 * @param array $folder_ids  every folder
 * @return int[]
 */
function pg_user_form_unshown_folders($post, $folder_ids)
{
    if (!isset($post['folders_shown']) || !is_string($post['folders_shown'])) {
        return array();
    }

    return pg_user_form_written_folders($folder_ids, explode(',', $post['folders_shown']));
}

/**
 * Whether a posted user form asked for other rights than the stored ones on a
 * folder that keeps its own because the person saving may not open its files
 * (pg_folders_right_refused_ids()). Asked before the save. A staff account's
 * form has no folder rights, so it asks for none.
 *
 * @param int|string $user_id  0 for an account not made yet
 * @param int $role  The role the user is saved with
 * @param array $post  The posted form
 * @param array|null $person  Who saves, as pg_file_open() takes one
 * @return bool
 */
function pg_user_form_rights_left_out($user_id, $role, $post, $person = null)
{
    if (!function_exists('pg_folder_hidden')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
    }

    // The folder trees leave the Recycle Bin and the folders hidden from the
    // person out, so nothing was asked there.
    $refused = array();

    if ($role == 3) {
        $folder_ids = db_values("SELECT folder_id FROM folder");
        $refused = pg_folders_right_refused_ids(pg_user_form_written_folders($folder_ids, array_merge(pg_recycle_bin_folder_ids(), pg_folders_hidden_ids($person), pg_user_form_unshown_folders($post, $folder_ids))), $person);
    }

    if (!$refused) {
        return false;
    }

    $stored = array();

    foreach ((array) db_items("SELECT aclfolder_folder, aclfolder_rights, expiration_date FROM aclfolder
        WHERE aclfolder_user = '" . (int) $user_id . "' AND aclfolder_rights > 0 AND aclfolder_folder IN (" . implode(',', $refused) . ")") as $row) {
        $stored[(int) $row['aclfolder_folder']] = (int) $row['aclfolder_rights'] . ' ' . str_replace('0000-00-00', '', (string) $row['expiration_date']);
    }

    $ends = pg_user_form_marked_ends($user_id);

    foreach ($refused as $folder_id) {
        $asked = pg_user_form_folder_rights($post, $folder_id, $ends[$folder_id] ?? '');

        if (($asked['rights'] . ' ' . $asked['expiration_date']) !== ($stored[$folder_id] ?? '0 ')) {
            return true;
        }
    }

    return false;
}

/**
 * The sentence for pg_user_form_rights_left_out(). It names no folder.
 *
 * @return string  Escaped HTML
 */
function pg_user_form_rights_left_out_warning()
{
    return h(lang('The access to folders that hold files you may not open was left as it is.'));
}

/**
 * Writes the access records a posted user form gives: the rights on every
 * folder and, for a user role (3), the common regions, shared components,
 * menus, contact groups (with manage contacts or e-mails), calendars (with
 * manage calendars) and ad regions (when ads are on).
 *
 * On an existing user ($replace) the old records are deleted first; a common
 * region made a shared component is not on the screen, so its grant stays
 * for the day the component is deleted and the region draws itself again. So
 * do the rights on a folder in the Recycle Bin: the folder trees leave it
 * out, and a restore brings the folder back with its rights. A staff account
 * keeps what tells it as the author of a deleted note's files
 * (PG_FILE_AUTHOR_KEPT): its screen shows no folder rights. A folder a deleted
 * note or conversation left behind is passed over unless the person saving may
 * open its files (pg_folders_right_refused_ids()), and so is one the File
 * Manager keeps from them (pg_folders_hidden_ids()), and a folder the open
 * form did not show (pg_user_form_unshown_folders()).
 *
 * @param int|string $user_id
 * @param int $role  The role the user is saved with
 * @param array $post  The posted form
 * @param bool $replace  The user existed before
 * @param array|null $person  Who saves, as pg_file_open() takes one
 */
function pg_user_form_save_access($user_id, $role, $post, $replace, $person = null)
{
    // find all folders to write the access control list
    $folder_ids = array();
    $result = mysqli_query(db::$con, "SELECT folder_id FROM folder") or output_error('Query failed');

    while ($row = mysqli_fetch_array($result)) {
        $folder_ids[] = (int) $row['folder_id'];
    }

    if (!function_exists('pg_folder_hidden')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/folder_hidden.php');
    }
    $kept_folder_ids = array_merge(array_map('intval', pg_recycle_bin_folder_ids()), pg_folders_right_refused_ids($folder_ids, $person), pg_folders_hidden_ids($person),
        $replace ? pg_user_form_unshown_folders($post, $folder_ids) : array());

    $ends = $replace ? pg_user_form_marked_ends($user_id) : array();

    if ($replace) {
        // Delete current access control records in order to add new ones.
        db_q("DELETE FROM aclfolder WHERE aclfolder_user = ?"
            . ($kept_folder_ids ? " AND aclfolder_folder NOT IN (" . implode(',', $kept_folder_ids) . ")" : "")
            . (($role != 3) ? " AND expiration_date <> '" . PG_FILE_AUTHOR_KEPT . "'" : ""), array((string) $user_id)) or output_error('Query failed.');
    }

    foreach (pg_user_form_written_folders($folder_ids, $kept_folder_ids) as $folder_id) {
        $folder_rights = pg_user_form_folder_rights($post, $folder_id, $ends[$folder_id] ?? '');

        db_q("INSERT INTO aclfolder (aclfolder_user, aclfolder_folder, aclfolder_rights, expiration_date) VALUES (?, ?, ?, ?)", array((string) $user_id, (string) $folder_id, (string) $folder_rights['rights'], (string) $folder_rights['expiration_date'])) or output_error('Query failed.');
    }

    // Only a user role carries access to single items.
    if ($role != 3) {
        return;
    }

    $sql_regions = "SELECT cregion_id AS id FROM cregion";

    if ($replace) {
        db_q("DELETE FROM users_common_regions_xref WHERE user_id = ? AND " . pg_common_region_not_converted_sql('common_region_id'), array((string) $user_id)) or output_error('Query failed.');

        $sql_regions .= " WHERE " . pg_common_region_not_converted_sql();
    }

    pg_user_form_save_xref($sql_regions, 'common_region_', 'users_common_regions_xref', 'common_region_id', $user_id, $post);

    // the shared components opened to content editors the user was given
    pg_save_shared_component_grants($user_id, $post);

    if ($replace) {
        db_q("DELETE FROM users_menus_xref WHERE user_id = ?", array((string) $user_id)) or output_error('Query failed.');
    }

    pg_user_form_save_xref("SELECT id FROM menus", 'menu_', 'users_menus_xref', 'menu_id', $user_id, $post);

    if ($replace) {
        db_q("DELETE FROM users_contact_groups_xref WHERE user_id = ?", array((string) $user_id)) or output_error('Query failed.');
    }

    // if manage contacts or manage e-mails was checked, check to see which contact groups the user needs to be given access to
    if ((($post['manage_contacts'] ?? '') == 'yes') || (($post['manage_emails'] ?? '') == 'yes')) {
        pg_user_form_save_xref("SELECT id FROM contact_groups", 'contact_group_', 'users_contact_groups_xref', 'contact_group_id', $user_id, $post);
    }

    // The calendar list is drawn only while Calendars is on; while it is
    // off the stored grants stay for when it is switched back on.
    if (CALENDARS == true) {
        if ($replace) {
            db_q("DELETE FROM users_calendars_xref WHERE user_id = ?", array((string) $user_id)) or output_error('Query failed.');
        }

        // if manage calendars was checked, check to see which calendars the user needs to be given access to
        if (($post['manage_calendars'] ?? '') == 'yes') {
            pg_user_form_save_xref("SELECT id FROM calendars", 'calendar_', 'users_calendars_xref', 'calendar_id', $user_id, $post);
        }
    }

    // If ads are enabled, then store access.
    if (ADS === true) {
        if ($replace) {
            db_q("DELETE FROM users_ad_regions_xref WHERE user_id = ?", array((string) $user_id)) or output_error('Query failed.');
        }

        pg_user_form_save_xref("SELECT id FROM ad_regions", 'ad_region_', 'users_ad_regions_xref', 'ad_region_id', $user_id, $post);
    }
}

/**
 * Whether the edit screen may switch an account off, the same rule that keeps
 * the last administrator from being demoted or deleted: nobody disables his/
 * her own account, and the last enabled administrator (role 0, not disabled)
 * stays enabled, or the site is left with nobody who can reach the
 * admin-only screens. Switching an account back on is always allowed.
 * Asked only when pg_user_has_disabled_at(): it reads the column.
 *
 * @param int $user_id   the account being edited
 * @param int $editor_id the signed-in editor
 * @return bool
 */
function pg_user_form_may_disable($user_id, $editor_id)
{
    $user_id = (int) $user_id;

    if (($user_id <= 0) || ($user_id === (int) $editor_id)) {
        return false;
    }

    $target = db_item("SELECT user_role, user_disabled_at FROM user WHERE user_id = '" . $user_id . "'");

    if (!is_array($target)) {
        return false;
    }

    if (((int) $target['user_role'] !== 0) || pg_user_is_disabled($target)) {
        return true;
    }

    return (bool) db_value("SELECT user_id FROM user
        WHERE (user_role = '0') AND (user_id != '" . $user_id . "')" . pg_user_enabled_sql() . " LIMIT 1");
}

/**
 * The attributes that keep a browser's autofill and password managers out
 * of a user's Username and User Email fields (Create User, Edit User). With
 * no password field on the form, a manager takes the Username for a sign-in
 * name and writes the saved one ("admin") into it: the save is refused
 * ("already in use") or, with a free name, would rename the account.
 * "off" alone is ignored by Chrome on a field it is sure about; a token it
 * does not know is respected. The vendor opt-outs are each manager's own and
 * ignored by the others. data-pg-own-value (assets/js/backend.src.js) takes
 * back a value nobody typed, for the managers that heed none of it; the
 * e-mail field goes without it, since its input mask writes the typed
 * characters itself.
 *
 * @param bool $own_value whether the field also keeps only typed values
 * @return string HTML attributes, each with a leading space
 */
function pg_user_form_no_autofill($own_value = false)
{
    return ' autocomplete="pg-no-autofill" data-lpignore="true" data-1p-ignore data-bwignore data-form-type="other"'
        . ($own_value ? ' data-pg-own-value' : '');
}
