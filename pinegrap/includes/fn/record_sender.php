<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The account that sent a form record (forms.user_id) once staff change the
 * record's e-mail address: staff say whether that account keeps seeing the
 * record. Edit Submitted Form draws the choice; it, the external API and the
 * Workspace take the account off the record here. Nothing here checks who is
 * asking: each caller has checked that the person manages the form's records.
 *
 * Loaded where it is needed, not by functions.php.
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
 * Whether two answers of an e-mail address field are different addresses:
 * letter case, the spaces around them and the spelling of the domain aside.
 * Two empty answers are the same. Pure.
 *
 * @param mixed $given
 * @param mixed $stored
 * @return bool
 */
function pg_record_sender_address_differs($given, $stored)
{
    $given = is_scalar($given) ? trim((string) $given) : '';
    $stored = is_scalar($stored) ? trim((string) $stored) : '';

    return (($given !== '') || ($stored !== '')) && !pg_email_address_matches($given, $stored);
}

/**
 * Whether a save gives one of a record's connect-to-contact e-mail fields
 * another address. A field the save does not name is left out. Pure.
 *
 * @param array $stored field id => the stored address (pg_record_sender_addresses())
 * @param array $given  field id => the answer being saved
 * @return bool
 */
function pg_record_sender_address_changes(array $stored, array $given)
{
    foreach ($stored as $field_id => $address) {
        if (array_key_exists($field_id, $given) && pg_record_sender_address_differs($given[$field_id], $address)) {
            return true;
        }
    }

    return false;
}

/**
 * The connect-to-contact e-mail fields of a record with the address each
 * holds, '' for none, in the form's order.
 *
 * @param int $form_id forms.id
 * @return array form_fields.id => address
 */
function pg_record_sender_addresses($form_id)
{
    $addresses = array();

    foreach ((array) db_items(
        "SELECT form_fields.id, form_data.data
        FROM forms
        INNER JOIN form_fields ON form_fields.page_id = forms.page_id
        LEFT JOIN form_data ON (form_data.form_id = forms.id) AND (form_data.form_field_id = form_fields.id)
        WHERE (forms.id = '" . (int) $form_id . "') AND (form_fields.contact_field = 'email_address')
        ORDER BY form_fields.sort_order, form_fields.id, form_data.id") as $row) {
        $addresses += array((int) $row['id'] => (string) $row['data']);
    }

    return $addresses;
}

/**
 * The account that sent a record, with what names it and what else of the
 * record is its own; null for a record no account sent, or whose account is
 * gone.
 *
 * @param int $form_id forms.id
 * @return array|null
 */
function pg_record_sender($form_id)
{
    $row = db_item(
        "SELECT forms.id, forms.page_id, forms.user_id, forms.contact_id, forms.reference_code, forms.form_editor_user_id,
            user.user_username, user.user_email, user.user_role, user.user_manage_forms, user.user_contact,
            contacts.first_name, contacts.last_name
        FROM forms
        INNER JOIN user ON user.user_id = forms.user_id
        LEFT JOIN contacts ON contacts.id = user.user_contact
        WHERE (forms.id = '" . (int) $form_id . "') AND (forms.user_id > 0)");

    return (is_array($row) && !empty($row['user_id'])) ? $row : null;
}

/**
 * The sender as the person looking may read it: with the name of the account's
 * contact when they may open the account, else the user name alone, which the
 * screen's Summary gives everybody who manages the form.
 *
 * @param array $viewer validate_user() row
 * @param array $sender pg_record_sender()
 * @return string plain text
 */
function pg_record_sender_name($viewer, array $sender)
{
    if (!pg_can_open_user($viewer, $sender['user_role'])) {
        return (string) $sender['user_username'];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_picker.php');

    return pg_user_picker_text($sender['first_name'], $sender['last_name'], $sender['user_username']);
}

/**
 * The account whose proven address this is; 0 for none, for an address
 * nobody has proven yet and for one several accounts have proven.
 *
 * @param string $address
 * @return int user.user_id
 */
function pg_record_sender_account_of($address)
{
    $address = trim((string) $address);
    $found = array();

    if ($address === '') {
        return 0;
    }

    foreach ((array) db_items("SELECT user_id, user_email FROM user WHERE " . pg_email_address_sql('user_email', $address) . pg_user_enabled_sql()) as $row) {
        if (pg_email_address_matches(pg_proven_email_address($row['user_id'], $row['user_email']), $address)) {
            $found[] = (int) $row['user_id'];
        }
    }

    return (count($found) === 1) ? $found[0] : 0;
}

/**
 * Whether an account reads the record by a right of its own: it is the
 * record's form editor or manages the form's records in the panel.
 *
 * @param array $sender pg_record_sender()
 * @return bool
 */
function pg_record_sender_is_staff(array $sender)
{
    if (((int) $sender['form_editor_user_id'] === (int) $sender['user_id']) || ((int) $sender['user_role'] < 3)) {
        return true;
    }

    return ((string) $sender['user_manage_forms'] === 'yes')
        && pg_folder_edit_access((int) db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $sender['page_id'] . "'"), (int) $sender['user_id'], (int) $sender['user_role']);
}

/**
 * Takes the account that sent a record off it, once the record's changed
 * address is stored: the record goes to the account whose proven address it
 * now carries, else to none. With the account go its own contact, where the
 * record names it, and its places among the followers of the record; what it
 * wrote stays, and nobody is told. An account that is the owner of the new
 * address keeps the record. Writes the line in the site log.
 *
 * @param int    $form_id   forms.id
 * @param int    $sender_id the account the person was shown; a record that
 *                          names another by now is left alone
 * @param string $actor     user name for the log
 * @return array state ('moved', 'kept' the new address is its own, 'gone' not
 *               its record, 'failed'), user_id (the record's account now),
 *               staff (the account still reads it by a right of its own)
 */
function pg_record_sender_leave($form_id, $sender_id, $actor)
{
    $form_id = (int) $form_id;
    $sender = pg_record_sender($form_id);

    if (($sender === null) || ((int) $sender['user_id'] !== (int) $sender_id)) {
        return array('state' => 'gone', 'user_id' => ($sender === null) ? 0 : (int) $sender['user_id'], 'staff' => false);
    }

    $sender_id = (int) $sender['user_id'];
    $address = '';

    foreach (pg_record_sender_addresses($form_id) as $stored) {
        if (trim($stored) !== '') {
            $address = trim($stored);
            break;
        }
    }

    if (pg_email_address_matches(pg_proven_email_address($sender_id, $sender['user_email']), $address)) {
        return array('state' => 'kept', 'user_id' => $sender_id, 'staff' => false);
    }

    $user_id = pg_record_sender_account_of($address);
    $account = ($user_id > 0) ? db_item("SELECT user_username, user_contact FROM user WHERE user_id = '" . $user_id . "'") : null;
    $contact = '';

    // The contact a signed-in sender's record is filed under is their own;
    // one filled in for somebody else names that person and stays.
    if (((int) $sender['contact_id'] > 0) && ((int) $sender['contact_id'] === (int) $sender['user_contact'])) {
        $contact = ", contact_id = '" . (is_array($account) ? (int) $account['user_contact'] : 0) . "'";
    }

    $by_address = (trim((string) $sender['user_email']) !== '')
        ? " OR ((email_address != '') AND " . pg_email_address_sql('email_address', $sender['user_email']) . ")"
        : '';

    if (!db("DELETE FROM watchers WHERE (item_type = 'submitted_form') AND (item_id = '" . $form_id . "') AND ((user_id = '" . $sender_id . "')" . $by_address . ")")
        || !db("UPDATE forms SET user_id = '" . $user_id . "'" . $contact . " WHERE (id = '" . $form_id . "') AND (user_id = '" . $sender_id . "')")) {
        return array('state' => 'failed', 'user_id' => $sender_id, 'staff' => false);
    }

    if ($user_id > 0) {
        pg_record_sender_follow($form_id, (int) $sender['page_id']);
    }

    log_activity(lang(array(
        'string' => 'the account {var:1} that sent the submitted form (form name: {var:2}, reference code: {var:3}) was taken off it when its e-mail address was changed; the record belongs to {var:4} now',
        'vars'   => array(
            (string) $sender['user_username'],
            (string) db_value("SELECT form_name FROM custom_form_pages WHERE page_id = '" . (int) $sender['page_id'] . "'"),
            (string) $sender['reference_code'],
            is_array($account) ? (string) $account['user_username'] : lang('no account'),
        ),
    )), (string) $actor);

    return array('state' => 'moved', 'user_id' => $user_id, 'staff' => pg_record_sender_is_staff($sender));
}

/**
 * Makes a record's new account a follower of the public threads its record
 * opened, as a sender is made one. A page whose authors were not seen to yet
 * does it by itself (pg_comment_author_follow_sync()).
 *
 * @param int $form_id      forms.id
 * @param int $form_page_id the form's page
 */
function pg_record_sender_follow($form_id, $form_page_id)
{
    foreach (pg_comment_author_follow_marks() as $page_id => $mark) {
        $page = ($mark >= (int) $form_id) ? pg_comment_thread_page($page_id) : null;

        if (($page !== null) && $page['public'] && $page['mails_both'] && ((int) $page['form_page_id'] === (int) $form_page_id)) {
            db_q(pg_comment_author_follow_sql($page_id, $form_page_id, (int) $form_id - 1, (int) $form_id, pg_user_enabled_sql('u'), pg_consent_log_ready()));
        }
    }
}

/**
 * What the person who ticked the choice reads after the save. Pure but for
 * lang().
 *
 * @param array  $left pg_record_sender_leave()
 * @param string $name pg_record_sender_name()
 * @return array notice and warning, plain text, '' for none
 */
function pg_record_sender_texts(array $left, $name)
{
    $texts = array('notice' => '', 'warning' => '');
    $say = function ($text) use ($name) {
        return lang(array('string' => $text, 'vars' => array($name)));
    };

    if ($left['state'] === 'kept') {
        $texts['warning'] = $say('{var:1} still sees the record: the new e-mail address is its own.');
    } elseif ($left['state'] === 'failed') {
        $texts['warning'] = $say('{var:1} could not be taken off the record and still sees it.');
    } elseif (($left['state'] === 'moved') && $left['staff']) {
        $texts['warning'] = $say('{var:1} is not the sender of the record any more, but still sees it: it manages the form or is the record\'s form editor.');
    } elseif ($left['state'] === 'moved') {
        $texts['notice'] = ($left['user_id'] > 0)
            ? $say('{var:1} no longer sees the record. It belongs to the account of the new e-mail address now.')
            : $say('{var:1} no longer sees the record. It belongs to no account now.');
    }

    return $texts;
}

/**
 * The choice under the e-mail address field of Edit Submitted Form: the
 * account that sent the record and "This account no longer sees the record".
 * It shows once an address differs from the stored one and goes, unticked,
 * when the old address is typed back; hidden, it is not posted.
 *
 * @param string $name    pg_record_sender_name()
 * @param int    $user_id the account
 * @param array  $stored  pg_record_sender_addresses()
 * @param bool   $shown   an address differs already (a refused save, a
 *                        loaded revision)
 * @param bool   $ticked
 * @return string HTML
 */
function pg_record_sender_choice($name, $user_id, array $stored, $shown, $ticked)
{
    $off = $shown ? '' : ' disabled';

    return '
                        <div id="pg_record_sender" aria-live="polite" data-pg-stored="' . h((string) json_encode($stored, JSON_FORCE_OBJECT | JSON_UNESCAPED_UNICODE)) . '">
                            <div class="mt-4"' . ($shown ? '' : ' hidden') . '>
                                <p class="pg-field-help text-break mb-2">' . h(lang(array('string' => 'The account that sent this record: {var:1}', 'vars' => array($name)))) . '</p>
                                <div class="d-flex align-items-start gap-3">
                                    <input type="hidden" name="record_sender" value="' . (int) $user_id . '"' . $off . '>
                                    <input type="checkbox" class="pg-checkbox mt-1 flex-shrink-0" id="record_sender_leaves" name="record_sender_leaves" value="1" aria-describedby="record_sender_help"' . (($shown && $ticked) ? ' checked' : '') . $off . '>
                                    <label class="pg-text-2" for="record_sender_leaves">' . h(lang('This account no longer sees the record')) . '</label>
                                </div>
                                <p class="pg-field-help mt-2 mb-0" id="record_sender_help">' . h(lang('The record then goes to the account whose confirmed address this is, or to no account. Nobody is told, and what the account added stays.')) . '</p>
                            </div>
                        </div>
                        <script>
                        (function () {
                            var box = document.getElementById("pg_record_sender");
                            var part = box.firstElementChild;
                            var stored = JSON.parse(box.getAttribute("data-pg-stored"));
                            var plain = function (text) {
                                text = String(text || "").trim();
                                var at = text.lastIndexOf("@");
                                if (at < 0) return text.toLowerCase();
                                var host = text.slice(at + 1);
                                try { host = new URL("http://" + host).hostname || host; } catch (e) {}
                                return (text.slice(0, at) + "@" + host).toLowerCase();
                            };
                            var draw = function () {
                                var differs = Object.keys(stored).some(function (id) {
                                    var field = document.getElementById(id);
                                    return field && plain(field.value) !== plain(stored[id]);
                                });
                                if (differs === !part.hidden) return;
                                part.hidden = !differs;
                                part.querySelectorAll("input").forEach(function (input) {
                                    input.disabled = !differs;
                                    if (input.type === "checkbox") input.checked = false;
                                });
                            };
                            Object.keys(stored).forEach(function (id) {
                                var field = document.getElementById(id);
                                if (field) { field.addEventListener("input", draw); field.addEventListener("change", draw); }
                            });
                            window.addEventListener("pageshow", draw);
                        })();
                        </script>';
}
