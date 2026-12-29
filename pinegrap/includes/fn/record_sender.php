<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The account that sent a form record (forms.user_id) once staff change the
 * record's e-mail address: staff say whether that account keeps seeing the
 * record. Edit Submitted Form draws the choice; it, the external API and the
 * Workspace take the account off the record in record_sender_leave.php.
 * Nothing here checks who is asking: each caller has checked that the person
 * manages the form's records.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/record_sender_leave.php');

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
            forms.complete, forms.ip_address, " . (pg_form_payment_ready() ? 'forms.order_id' : '0 AS order_id') . ",
            user.user_username, user.user_email, user.user_role, user.user_manage_forms, user.user_contact,
            contacts.first_name, contacts.last_name, contacts.business_country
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

    return pg_user_picker_text($sender['first_name'], $sender['last_name'], $sender['user_username'], $sender['business_country']);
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
        && pg_page_person_edit_access((int) $sender['page_id'], (int) db_value("SELECT page_folder FROM page WHERE page_id = '" . (int) $sender['page_id'] . "'"), (int) $sender['user_id'], (int) $sender['user_role']);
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
        $part = pg_record_sender_part_words()[$left['failed'] ?? ''] ?? '';
        $texts['warning'] = $say('{var:1} could not be taken off the record and still sees it.')
            . (($part !== '') ? ' ' . lang(array('string' => 'It failed at this part, so nothing of it was changed: {var:1}.', 'vars' => array($part))) : '');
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
 * What became of the fee order, said after the save.
 *
 * @param array $left       pg_record_sender_leave()
 * @param bool  $may_orders the viewer has the order right
 * @return array list of warning (bool), html
 */
function pg_record_sender_fee_notices(array $left, $may_orders)
{
    return empty($left['fee']) ? array() : pg_form_fee_delete_notices(array($left['fee']), false, $may_orders);
}

/**
 * The list of a leave's lines, for the help under the choice. Pure.
 *
 * @param array[] $lines pg_record_sender_lines()
 * @return string HTML, '' for none
 */
function pg_record_sender_list(array $lines)
{
    return $lines ? '<ul id="record_sender_parts" class="pg-field-help mt-2 mb-0 ps-8"><li>' . implode('</li><li>', array_column($lines, 'html')) . '</li></ul>' : '';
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
 * @param array  $lines   pg_record_sender_lines()
 * @return string HTML
 */
function pg_record_sender_choice($name, $user_id, array $stored, $shown, $ticked, array $lines = array())
{
    $off = $shown ? '' : ' disabled';

    return '
                        <div id="pg_record_sender" aria-live="polite" data-pg-stored="' . h((string) json_encode($stored, JSON_FORCE_OBJECT | JSON_UNESCAPED_UNICODE)) . '">
                            <div class="mt-4"' . ($shown ? '' : ' hidden') . '>
                                <p class="pg-field-help text-break mb-2">' . h(lang(array('string' => 'The account that sent this record: {var:1}', 'vars' => array($name)))) . '</p>
                                <div class="d-flex align-items-start gap-3">
                                    <input type="hidden" name="record_sender" value="' . (int) $user_id . '"' . $off . '>
                                    <input type="checkbox" class="pg-checkbox mt-1 flex-shrink-0" id="record_sender_leaves" name="record_sender_leaves" value="1" aria-describedby="record_sender_help' . ($lines ? ' record_sender_parts' : '') . '"' . (($shown && $ticked) ? ' checked' : '') . $off . '>
                                    <label class="pg-text-2" for="record_sender_leaves">' . h(lang('This account no longer sees the record')) . '</label>
                                </div>
                                <p class="pg-field-help mt-2 mb-0" id="record_sender_help">' . h(lang('The record then goes to the account whose confirmed address this is, or to no account. Nobody is told, and what the account added stays.')) . '</p>
                                ' . pg_record_sender_list($lines) . '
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
