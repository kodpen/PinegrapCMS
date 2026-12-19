<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A WhatsApp template's offer code. A template may carry an offer's code in
 * one of its body variables and in a copy-code button: either the offer's
 * own code, the same for everyone (shared), or a single-use key code made
 * for each recipient when the message is queued, valid for the number of
 * days set on the template.
 *
 * The setting is kept in whatsapp_templates.offer as JSON: mode ('' none,
 * shared, key), code (the offer's code), days (a key's validity) and
 * variable (the body variable that carries the code, '' for none).
 *
 * The senders (order moments, a form's message, the flow box) never choose
 * what fills the code: pg_whatsapp_message_components() leaves
 * PG_WHATSAPP_OFFER_PLACEHOLDER in its place, and pg_whatsapp_enqueue()
 * replaces it with the shared code or a new key, whose id goes into the
 * queue row's key_code_id; a row that ends failed disables its key. An
 * offer code goes only in a marketing template, so the marketing consent
 * gate of the queue covers every message that carries one.
 *
 * Loaded by includes/fn/whatsapp.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// What a sender's components hold where the offer code goes until the
// queue fills it; never sent to Meta.
define('PG_WHATSAPP_OFFER_PLACEHOLDER', '{{pg_offer_code}}');

// The letters of a key made for one recipient: no 0/O and 1/I, which are
// read wrong on a phone. Ten of them stay under the copy-code limit of 20.
define('PG_WHATSAPP_OFFER_KEY_LETTERS', 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789');
define('PG_WHATSAPP_OFFER_KEY_LENGTH', 10);

// The longest validity a key may be given, in days.
define('PG_WHATSAPP_OFFER_DAYS_MAX', 365);

// The longest code a copy-code button copies; Meta refuses the send of a
// longer one, so a shared code over it fails every message.
define('PG_WHATSAPP_OFFER_COPY_MAX', 20);


/* ---------------------------------------------------------------------------
   The setting (pure)
   --------------------------------------------------------------------------- */

/**
 * The offer setting of a template, read from the column or an array.
 *
 * @param mixed $raw JSON or array
 * @return array mode ('', shared, key), code, days, variable
 */
function pg_whatsapp_offer_read($raw)
{
    $offer = array('mode' => '', 'code' => '', 'days' => 0, 'variable' => '');
    $read = is_array($raw) ? $raw : json_decode((string) $raw, true);

    if (!is_array($read) || !isset($read['mode']) || !in_array($read['mode'], array('shared', 'key'), true)) {
        return $offer;
    }

    $offer['mode'] = $read['mode'];
    $offer['code'] = (isset($read['code']) && is_scalar($read['code'])) ? trim((string) $read['code']) : '';
    $offer['days'] = ($offer['mode'] === 'key') && isset($read['days']) && is_scalar($read['days']) && ctype_digit(trim((string) $read['days'])) ? (int) $read['days'] : 0;
    $offer['variable'] = (isset($read['variable']) && is_scalar($read['variable']) && preg_match('/^[a-z0-9_]{1,64}$/D', (string) $read['variable'])) ? (string) $read['variable'] : '';

    return $offer;
}

/**
 * The column's value of a setting.
 *
 * @param array $offer pg_whatsapp_offer_read()
 * @return string JSON, '' for no offer
 */
function pg_whatsapp_offer_json($offer)
{
    $offer = pg_whatsapp_offer_read($offer);

    return ($offer['mode'] === '') ? '' : json_encode($offer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * The setting a form posted: offer_mode, offer_code, offer_days and
 * offer_variable. A validity that is not a number is kept as -1, so the
 * check names it.
 *
 * @param array $post
 * @return array pg_whatsapp_offer_read() shape
 */
function pg_whatsapp_offer_posted($post)
{
    $text = function ($name) use ($post) {
        return (isset($post[$name]) && is_scalar($post[$name])) ? trim((string) $post[$name]) : '';
    };

    $mode = $text('offer_mode');

    if (!in_array($mode, array('shared', 'key'), true)) {
        return array('mode' => '', 'code' => '', 'days' => 0, 'variable' => '');
    }

    $days = $text('offer_days');

    return array(
        'mode'     => $mode,
        'code'     => $text('offer_code'),
        'days'     => ($mode === 'key') ? (ctype_digit($days) ? (int) $days : -1) : 0,
        'variable' => preg_match('/^[a-z0-9_]{1,64}$/D', $text('offer_variable')) ? $text('offer_variable') : '',
    );
}

/**
 * What the designer calls the variable that carries the offer code: the
 * chip a design puts where the code goes.
 *
 * @return string
 */
function pg_whatsapp_offer_label()
{
    return lang('Offer code');
}

/**
 * Whether a code fits a copy-code button: 1 to PG_WHATSAPP_OFFER_COPY_MAX
 * letters, digits, - or _. Meta refuses the send of any other.
 *
 * @param string $code
 * @return bool
 */
function pg_whatsapp_offer_copy_fits($code)
{
    return (bool) preg_match('/^[A-Za-z0-9_-]{1,' . PG_WHATSAPP_OFFER_COPY_MAX . '}$/D', (string) $code);
}

/**
 * Whether components hold a copy-code button: a template's as Meta reads it
 * (BUTTONS with a COPY_CODE button) or a send's (a button component of
 * sub_type COPY_CODE).
 *
 * @param array $components
 * @return bool
 */
function pg_whatsapp_offer_copy_button($components)
{
    foreach ((is_array($components) ? $components : array()) as $component) {
        if (!is_array($component)) {
            continue;
        }

        $type = isset($component['type']) ? strtoupper((string) $component['type']) : '';

        if (($type === 'BUTTON') && isset($component['sub_type']) && (strtoupper((string) $component['sub_type']) === 'COPY_CODE')) {
            return true;
        }

        if (($type === 'BUTTONS') && isset($component['buttons']) && is_array($component['buttons'])) {
            foreach ($component['buttons'] as $button) {
                if (is_array($button) && isset($button['type']) && (strtoupper((string) $button['type']) === 'COPY_CODE')) {
                    return true;
                }
            }
        }
    }

    return false;
}

/**
 * Whether a template's offer puts a shared code too long or spaced for its
 * copy-code button. A key is always short enough; a shared code is the
 * offer's own, which may hold up to 50 characters and spaces.
 *
 * @param array $offer      pg_whatsapp_offer_read()
 * @param array $components a template's or a send's components
 * @return bool
 */
function pg_whatsapp_offer_copy_refused($offer, $components)
{
    return (($offer['mode'] ?? '') === 'shared') && ((string) ($offer['code'] ?? '') !== '')
        && !pg_whatsapp_offer_copy_fits($offer['code']) && pg_whatsapp_offer_copy_button($components);
}

/**
 * What the offer card says of a shared code that does not fit the
 * copy-code button.
 *
 * @return string
 */
function pg_whatsapp_offer_copy_message()
{
    return lang(array('string' => 'A copy-code button copies at most {var:1} characters without spaces: letters, digits, - and _. Choose an offer with a shorter code, or a key for each person.', 'vars' => array(PG_WHATSAPP_OFFER_COPY_MAX)));
}

/**
 * The template's offer card on load: the message for a stored shared code
 * that no longer fits the copy-code button (an offer renamed since), '' when
 * it fits.
 *
 * @param array $offer      pg_whatsapp_offer_read()
 * @param array $components
 * @return string
 */
function pg_whatsapp_offer_copy_warning($offer, $components)
{
    return pg_whatsapp_offer_copy_refused($offer, $components) ? pg_whatsapp_offer_copy_message() : '';
}

/**
 * Whether an offer setting fits a template's components (pure but for
 * lang()): an offer chosen, a validity for a key, a variable the message
 * holds, somewhere for the code to go, and an offer for a copy-code button.
 *
 * @param array $offer      pg_whatsapp_offer_read()
 * @param array $components the template's components as Meta reads them
 * @return array field (offer_mode, offer_code, offer_days, offer_variable) => message
 */
function pg_whatsapp_offer_check($offer, $components)
{
    $variables = array();
    $copy = pg_whatsapp_offer_copy_button($components);

    foreach ((is_array($components) ? $components : array()) as $component) {
        $type = (is_array($component) && isset($component['type'])) ? strtoupper((string) $component['type']) : '';

        if ($type === 'BODY') {
            preg_match_all('/\{\{\s*([a-z0-9_]{1,64})\s*\}\}/', isset($component['text']) ? (string) $component['text'] : '', $matches);
            $variables = $matches[1];
        }
    }

    if ($offer['mode'] === '') {
        return $copy ? array('offer_mode' => lang('The copy-code button needs an offer code: choose a shared code or a key for each person.')) : array();
    }

    $errors = array();

    if ($offer['code'] === '') {
        $errors['offer_code'] = lang('Choose the offer whose code the message carries.');
    }

    if (pg_whatsapp_offer_copy_refused($offer, $components)) {
        $errors['offer_code'] = pg_whatsapp_offer_copy_message();
    }

    if (($offer['mode'] === 'key') && (($offer['days'] < 1) || ($offer['days'] > PG_WHATSAPP_OFFER_DAYS_MAX))) {
        $errors['offer_days'] = lang(array('string' => 'Give the key a validity of 1 to {var:1} days.', 'vars' => array(PG_WHATSAPP_OFFER_DAYS_MAX)));
    }

    if (($offer['variable'] !== '') && !in_array($offer['variable'], $variables, true)) {
        $errors['offer_variable'] = lang('The message no longer holds the variable chosen for the offer code.');
    } elseif (($offer['variable'] === '') && !$copy) {
        $errors['offer_variable'] = lang(array('string' => 'Put the variable {var:1} in the message, or add a copy-code button, so the code reaches the person.', 'vars' => array(pg_whatsapp_offer_label())));
    }

    return $errors;
}


/* ---------------------------------------------------------------------------
   A send's code (pure)
   --------------------------------------------------------------------------- */

/**
 * A new key for one recipient: ten letters and digits that read the same on
 * any phone. Not checked against the stored codes here.
 *
 * @return string
 */
function pg_whatsapp_offer_key_code()
{
    $letters = PG_WHATSAPP_OFFER_KEY_LETTERS;
    $code = '';

    for ($i = 0; $i < PG_WHATSAPP_OFFER_KEY_LENGTH; $i++) {
        $code .= $letters[random_int(0, strlen($letters) - 1)];
    }

    return $code;
}

/**
 * The last day a key is valid: the validity in days from the day it is
 * queued; no end for none.
 *
 * @param int $days
 * @param int $now
 * @return string Y-m-d, 0000-00-00 for no end
 */
function pg_whatsapp_offer_expiration($days, $now)
{
    return ((int) $days > 0) ? date('Y-m-d', strtotime('+' . (int) $days . ' day', (int) $now)) : '0000-00-00';
}

/**
 * Whether a send's components still wait for an offer code.
 *
 * @param array $components
 * @return bool
 */
function pg_whatsapp_offer_needed($components)
{
    return strpos((string) json_encode($components, JSON_UNESCAPED_SLASHES), PG_WHATSAPP_OFFER_PLACEHOLDER) !== false;
}

/**
 * Whether a template's offer may still be sent: one of the offers holding
 * the code is switched on and has not ended. One that starts later may be
 * announced before it runs.
 *
 * @param array  $offers rows of status and end_date
 * @param string $today  Y-m-d, the site's day
 * @return bool
 */
function pg_whatsapp_offer_usable($offers, $today)
{
    foreach ((array) $offers as $row) {
        if (is_array($row) && ((string) ($row['status'] ?? '') === 'enabled') && ((string) $today <= (string) ($row['end_date'] ?? ''))) {
            return true;
        }
    }

    return false;
}

/**
 * A template's stored offer setting once its offer's code was changed on the
 * offer's screen, matched as the database matches codes (no case, no
 * trailing spaces).
 *
 * @param mixed  $raw the column's value
 * @param string $old
 * @param string $new
 * @return string|null the new JSON, null when the template holds another offer
 */
function pg_whatsapp_offer_renamed($raw, $old, $new)
{
    $offer = pg_whatsapp_offer_read($raw);
    $key = function ($code) {
        return mb_strtolower(rtrim((string) $code, ' '));
    };

    if (($offer['mode'] === '') || ($key($offer['code']) !== $key($old))) {
        return null;
    }

    $offer['code'] = trim((string) $new);

    return pg_whatsapp_offer_json($offer);
}

/**
 * The templates an offer's new code no longer fits: those that follow the
 * rename (pg_whatsapp_offer_renamed()) and put the shared code in a
 * copy-code button that cannot copy it.
 *
 * @param array  $rows templates: name, offer (column), components (JSON or array)
 * @param string $old
 * @param string $new
 * @return array the templates' names
 */
function pg_whatsapp_offer_rename_unfit($rows, $old, $new)
{
    $names = array();

    foreach ((array) $rows as $row) {
        $json = is_array($row) ? pg_whatsapp_offer_renamed($row['offer'] ?? '', $old, $new) : null;

        if ($json === null) {
            continue;
        }

        $components = $row['components'] ?? array();
        $components = is_array($components) ? $components : json_decode((string) $components, true);

        if (pg_whatsapp_offer_copy_refused(pg_whatsapp_offer_read($json), $components)) {
            $names[] = (string) ($row['name'] ?? '');
        }
    }

    return array_values(array_unique($names));
}

/**
 * A send's components with the offer code in its places.
 *
 * @param array  $components
 * @param string $code
 * @return array
 */
function pg_whatsapp_offer_fill($components, $code)
{
    foreach ($components as $key => $value) {
        if (is_array($value)) {
            $components[$key] = pg_whatsapp_offer_fill($value, $code);
        } elseif ($value === PG_WHATSAPP_OFFER_PLACEHOLDER) {
            $components[$key] = (string) $code;
        }
    }

    return $components;
}


/* ---------------------------------------------------------------------------
   The offers, the keys and the stored setting (database)
   --------------------------------------------------------------------------- */

/**
 * The offers a template may carry, for the designer's list.
 *
 * @return array rows: code, description, status, end_date
 */
function pg_whatsapp_offer_offers()
{
    return (array) db_items("SELECT code, description, status, end_date FROM offers ORDER BY code LIMIT 500");
}

/**
 * Whether an offer with this code exists, is switched on and has not ended
 * (pg_whatsapp_offer_usable()).
 *
 * @param string $code
 * @return bool
 */
function pg_whatsapp_offer_enabled($code)
{
    $result = db_q("SELECT status, end_date FROM offers WHERE code = ?", array((string) $code));
    $offers = array();

    while (($result !== false) && ($row = mysqli_fetch_assoc($result))) {
        $offers[] = $row;
    }

    return pg_whatsapp_offer_usable($offers, date('Y-m-d'));
}

/**
 * Moves the templates of an offer whose code was changed to the new code,
 * as the offer's key codes are moved; otherwise every message of those
 * templates is refused as carrying a missing offer.
 *
 * The rename is kept even where the new code does not fit a template's
 * copy-code button (the code serves the cart too): those templates are
 * returned, so the offer screen names them, and the send refuses them.
 *
 * @param string $old
 * @param string $new
 * @return array names of the templates the new code no longer fits
 */
function pg_whatsapp_offer_rename($old, $new)
{
    $result = db_q("SELECT id, name, offer, components FROM whatsapp_templates WHERE offer <> ''");
    $rows = array();

    if ($result === false) {
        return array();
    }

    while ($row = mysqli_fetch_assoc($result)) {
        $json = pg_whatsapp_offer_renamed($row['offer'], $old, $new);

        if ($json !== null) {
            db_q("UPDATE whatsapp_templates SET offer = ? WHERE id = '" . (int) $row['id'] . "'", array($json));
            $rows[] = $row;
        }
    }

    return pg_whatsapp_offer_rename_unfit($rows, $old, $new);
}

/**
 * The code one send carries, made when the message is queued: the offer's
 * own code, or a new single-use key code of the offer.
 *
 * @param array  $offer    pg_whatsapp_offer_read()
 * @param string $template the template's name, for the key's notes
 * @param string $number   E.164 digits, for the key's notes
 * @param array  $components the send's components, for its copy-code button
 * @return array ok, code, key_code_id (0 for a shared code), error
 */
function pg_whatsapp_offer_code_for_send($offer, $template, $number, $components = array())
{
    $fail = function ($error) {
        return array('ok' => false, 'code' => '', 'key_code_id' => 0, 'error' => $error);
    };

    if (($offer['mode'] === '') || ($offer['code'] === '')) {
        return $fail(lang('The template has an offer code, but no offer is set for it.'));
    }

    // Meta refuses the send of a copy code it cannot copy; a template saved
    // before the check, or whose offer was renamed since, still holds one.
    if (pg_whatsapp_offer_copy_refused($offer, $components)) {
        return $fail(lang(array('string' => 'The offer code {var:1} of the template does not fit its copy-code button: at most {var:2} characters without spaces, letters, digits, - and _.', 'vars' => array($offer['code'], PG_WHATSAPP_OFFER_COPY_MAX))));
    }

    if (!pg_whatsapp_offer_enabled($offer['code'])) {
        return $fail(lang(array('string' => 'The offer {var:1} of the template is missing, switched off or over.', 'vars' => array($offer['code']))));
    }

    if ($offer['mode'] === 'shared') {
        return array('ok' => true, 'code' => $offer['code'], 'key_code_id' => 0, 'error' => '');
    }

    // A key no other key code or offer code holds.
    for ($try = 0; $try < 10; $try++) {
        $code = pg_whatsapp_offer_key_code();
        $taken = db_q("SELECT code FROM key_codes WHERE code = ? UNION SELECT code FROM offers WHERE code = ? LIMIT 1", array($code, $code));

        if (($taken !== false) && (mysqli_num_rows($taken) === 0)) {
            break;
        }

        $code = '';
    }

    if ($code === '') {
        return $fail(lang('No free key code could be made for the offer.'));
    }

    $made = db_q(
        "INSERT INTO key_codes SET code = ?, offer_code = ?, enabled = '1', expiration_date = ?, single_use = '1',
            report = 'offer_code', notes = ?, user = '0', timestamp = UNIX_TIMESTAMP()",
        array($code, $offer['code'], pg_whatsapp_offer_expiration($offer['days'], time()),
            lang(array('string' => 'WhatsApp template {var:1} to +{var:2}', 'vars' => array($template, $number)))));

    if ($made === false) {
        return $fail(lang('The key code of the offer could not be made.'));
    }

    return array('ok' => true, 'code' => $code, 'key_code_id' => (int) mysqli_insert_id(db::$con), 'error' => '');
}

/**
 * Switches off a key whose message did not go: it reached nobody.
 *
 * @param int $id key_codes.id
 * @return void
 */
function pg_whatsapp_offer_key_disable($id)
{
    if ((int) $id > 0) {
        db_q("UPDATE key_codes SET enabled = '0' WHERE id = '" . (int) $id . "'");
    }
}

/**
 * Keeps the offer setting of one template. It is the site's own setting,
 * never sent to Meta, so it can be changed on any template.
 *
 * @param int   $id
 * @param array $offer pg_whatsapp_offer_read()
 * @return bool
 */
function pg_whatsapp_offer_save($id, $offer)
{
    return db_q("UPDATE whatsapp_templates SET offer = ?, updated_at = UNIX_TIMESTAMP() WHERE id = '" . (int) $id . "'",
        array(pg_whatsapp_offer_json($offer))) !== false;
}
