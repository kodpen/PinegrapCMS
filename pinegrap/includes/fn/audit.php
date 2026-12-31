<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The audit trail: who changed what, with the values before and after.
 *
 * audit_log (2026.11.0, 11.0.16) keeps one row per change a save path
 * reports through pg_audit(): the action, the record (type, id and its name
 * at that moment), and only the fields that changed, each with its old and
 * new value. Secrets are kept as "changed" without their value
 * (pg_audit_secret_key()) and long texts as their length, hash and opening
 * (pg_audit_compact()). The free-text site log (log_activity()) is separate
 * and stays; the ERP keeps its own trail in erp_audit_log.
 *
 * Lines written by one request share a request_id. Nothing here may stop the
 * action it records: a line that cannot be written is left out.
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
 * How after_json starts on a line whose words came from outside, by an import
 * or a supplier's feed (pg_audit_as_brought()). Its value is a number, so a
 * line of figures alone is still told from one with words.
 */
if (!defined('PG_AUDIT_BROUGHT')) {
    define('PG_AUDIT_BROUGHT', '{"brought_in":');
}

/**
 * Size limits: a string longer than 'value' bytes is kept compacted with its
 * first 'start' bytes; one side's JSON longer than 'json' bytes keeps only
 * the names of the fields that changed.
 *
 * @return array  value, start, json
 */
function pg_audit_limits()
{
    return array('value' => 2000, 'start' => 200, 'json' => 65536);
}

/**
 * Whether the 11.0.16 table is there. get_file.php asks as well, where
 * pg_schema_has() is not loaded.
 *
 * @return bool
 */
function pg_audit_ready()
{
    return function_exists('pg_schema_has') ? pg_schema_has('audit_log', 'after_json') : pg_auth_column_exists('audit_log', 'after_json');
}

/**
 * One id for every line this request writes. Inside the external API it is
 * the API's own request id (X-Request-Id, api_request_log), inside the ERP the
 * ERP trail's, so the trails of one request can be read side by side.
 *
 * @return string  at most 32 hex characters
 */
function pg_audit_request_id()
{
    static $id = null;

    if ($id !== null) {
        return $id;
    }

    if (function_exists('api_request_id')) {
        $id = (string) api_request_id();
    } elseif (function_exists('erp_audit_request_id')) {
        $id = (string) erp_audit_request_id();
    } else {
        try {
            $id = bin2hex(random_bytes(16));
        } catch (Exception $e) {
            $id = md5(uniqid('', true) . mt_rand());
        }
    }

    $id = substr(preg_replace('/[^0-9a-f]/', '', strtolower($id)), 0, 32);

    return $id;
}

/**
 * Record the lines that follow as a scheduled job's, not as the work of
 * whoever's request is running. Housekeeping that piggybacks on a visit (the
 * Recycle Bin's daily purge runs on the first file manager or catalog visit of
 * the day) is the software's own doing; without the switch the trail would
 * name the operator who happened to open the screen as the one who deleted.
 *
 *   $was = pg_audit_as_job(true);
 *   // … work …
 *   pg_audit_as_job($was);
 *
 * @param bool|null $on  true or false to switch, null to ask
 * @return bool  the state before this call (the current one when asking)
 */
function pg_audit_as_job($on = null)
{
    static $as_job = false;

    $was = $as_job;

    if ($on !== null) {
        $as_job = (bool) $on;
    }

    return $was;
}

/**
 * Whose work a scheduled job's lines are, where it has a name of its own
 * (the Site keeper's runs): kept in the line's username, with no account.
 *
 * @param string|null $name  the name from now on, '' for none, null to ask
 * @return string  the name before this call (the current one when asking)
 */
function pg_audit_job_name($name = null)
{
    static $kept = '';

    $was = $kept;

    if ($name !== null) {
        $kept = mb_substr((string) $name, 0, 100, 'UTF-8');
    }

    return $was;
}

/**
 * Record the lines that follow as a site visitor's: sign-up, the member's
 * profile, checkout and the e-mail preferences page change a contact on the
 * visitor's behalf. A member logged in on the site would otherwise be
 * written as a panel operator, and a guest as a scheduled job.
 *
 * @param bool|null $on  true or false to switch, null to ask
 * @return bool  the state before this call (the current one when asking)
 */
function pg_audit_as_site($on = null)
{
    static $as_site = false;

    $was = $as_site;

    if ($on !== null) {
        $as_site = (bool) $on;
    }

    return $was;
}

/**
 * Mark the lines that follow as words brought in from outside, by an import
 * or a supplier's feed (PG_AUDIT_BROUGHT): whoever pressed the button wrote
 * none of them. For a writer that records its rows already; one that records
 * none calls pg_audit_brought().
 *
 * @param bool|null $on  true or false to switch, null to ask
 * @return bool  the state before this call (the current one when asking)
 */
function pg_audit_as_brought($on = null)
{
    static $as_brought = false;

    $was = $as_brought;

    if ($on !== null) {
        $as_brought = (bool) $on;
    }

    return $was;
}

/**
 * pg_audit_record() of a row brought in from outside (pg_audit_as_brought()).
 *
 * @param string $action
 * @param string $table
 * @param int    $id
 * @param array  $before  empty for a create
 * @return bool  whether a line was written
 */
function pg_audit_brought_record($action, $table, $id, array $before = array())
{
    $was = pg_audit_as_brought(true);
    $written = pg_audit_record($action, $table, $id, $before);
    pg_audit_as_brought($was);

    return $written;
}

/**
 * A short line for each record an import or a feed made, where its writer
 * leaves none: the mark alone, as the words stand in the record itself. Of
 * records that are gone, nothing.
 *
 * @param string $table a key of pg_audit_tables()
 * @param int[]  $ids
 * @return int lines written
 */
function pg_audit_brought($table, array $ids)
{
    $tables = pg_audit_tables();
    $ids = array_keys(pg_audit_created_rows($ids));

    if (!isset($tables[$table]) || !$ids || !pg_audit_ready()) {
        return 0;
    }

    $key = $tables[$table]['id'];
    $rows = db_items("SELECT " . implode(', ', array_merge(array($key), $tables[$table]['label'])) . " FROM `" . $table . "` WHERE " . $key . " IN (" . implode(',', $ids) . ")");
    $was = pg_audit_as_brought(true);
    $written = 0;

    foreach (is_array($rows) ? $rows : array() as $row) {
        $written += pg_audit('create', $tables[$table]['type'], (int) $row[$key], array(), array(), pg_audit_label_of($table, $row)) ? 1 : 0;
    }

    pg_audit_as_brought($was);

    return $written;
}

/**
 * The stored side after a change, marked as brought in from outside: the mark
 * comes first, so a reader finds it by the start of the text, also where the
 * fields were too large to keep. Pure.
 *
 * @param string|null $json pg_audit_json()
 * @return string
 */
function pg_audit_brought_json($json)
{
    return PG_AUDIT_BROUGHT . '1' . ((is_string($json) && (strlen($json) > 2)) ? ',' . substr($json, 1) : '}');
}

/**
 * pg_audit_record() as a site visitor (pg_audit_as_site()).
 *
 * @param string $action
 * @param string $table
 * @param int    $id
 * @param array  $before  empty for a create
 * @param string|null $label pg_audit_record()'s
 * @return bool  whether a line was written
 */
function pg_audit_site_record($action, $table, $id, array $before = array(), $label = null)
{
    $was = pg_audit_as_site(true);
    $written = pg_audit_record($action, $table, $id, $before, $label);
    _pg_audit_site_contact_left($action, $table, array((int) $id => $before));
    pg_audit_as_site($was);

    return $written;
}

/**
 * pg_audit_record_many() as a site visitor (pg_audit_as_site()).
 *
 * @param string $action
 * @param string $table
 * @param array  $before_rows  id => row
 * @return int  lines written
 */
function pg_audit_site_record_many($action, $table, array $before_rows)
{
    $was = pg_audit_as_site(true);
    $written = pg_audit_record_many($action, $table, $before_rows);
    _pg_audit_site_contact_left($action, $table, $before_rows);
    pg_audit_as_site($was);

    return $written;
}

/**
 * A contact changed from the site may stop carrying an address or a number
 * others still have (pg_contact_left_behind()). Asked here, where every
 * write of a visitor passes, so that the mark's line is the site's too.
 *
 * @param string $action
 * @param string $table
 * @param array  $before_rows  id => row
 * @return void
 */
function _pg_audit_site_contact_left($action, $table, array $before_rows)
{
    if (($table === 'contacts') && ($action !== 'create')) {
        pg_contact_left_behind($before_rows);
    }
}

/**
 * The sources a line can have.
 *
 * @return array
 */
function pg_audit_sources()
{
    return array('panel', 'api', 'job', 'site');
}

/**
 * Who is acting: an operator in the panel, an application through the API
 * (its owner and its name), a scheduled job (also any work done while
 * pg_audit_as_job() is on), or a site visitor while pg_audit_as_site() is on
 * (the member, nobody for a guest).
 *
 * @return array  source (panel | api | job | site), user_id, username
 */
function pg_audit_actor()
{
    if (pg_audit_as_job()) {
        return array('source' => 'job', 'user_id' => 0, 'username' => pg_audit_job_name());
    }

    if (pg_audit_as_site()) {
        $member = (defined('USER_ID') && ((int) USER_ID > 0)) ? (int) USER_ID : 0;

        return array(
            'source'   => 'site',
            'user_id'  => $member,
            'username' => ($member > 0) && defined('USER_USERNAME') ? mb_substr((string) USER_USERNAME, 0, 100, 'UTF-8') : '',
        );
    }

    if (defined('PG_API_ENTRY') && function_exists('api_current_app')) {
        $app = api_current_app();

        if (is_array($app)) {
            return array(
                'source'   => 'api',
                'user_id'  => (int) ($app['owner']['id'] ?? ($app['owner_user_id'] ?? 0)),
                'username' => mb_substr((string) ($app['name'] ?? ''), 0, 100, 'UTF-8'),
            );
        }
    }

    $user_id = defined('USER_ID') ? (int) USER_ID : 0;
    $username = defined('USER_USERNAME') ? (string) USER_USERNAME : '';

    if (($username === '') && !empty($_SESSION['sessionusername'])) {
        $username = (string) $_SESSION['sessionusername'];
    }

    if ((PHP_SAPI === 'cli') || (($user_id <= 0) && ($username === ''))) {
        return array('source' => 'job', 'user_id' => 0, 'username' => pg_audit_job_name());
    }

    return array('source' => 'panel', 'user_id' => $user_id, 'username' => mb_substr($username, 0, 100, 'UTF-8'));
}

/**
 * Whether a field holds a secret, by its name: passwords, PINs (the
 * developer lock's user_devpasspin), keys, tokens, private keys
 * (push_vapid_private), licences, encrypted blobs, card data. Its value is
 * never written; that it changed is.
 *
 * A few names contain "password" but hold no secret, and the trail must show
 * their values: the Security screen's on/off rules (config.strong_password,
 * password_hint, forgot_password_link), the user's hashing scheme and the
 * time the password last changed, and the password rewrap job's cursor.
 * user.user_password_hint is the hint text itself and stays masked.
 *
 * @param mixed $key
 * @return bool
 */
function pg_audit_secret_key($key)
{
    $key = strtolower((string) $key);

    if (in_array($key, array('strong_password', 'password_hint', 'forgot_password_link', 'user_password_algo', 'user_password_changed_at', 'password_wrap_cursor', 'password_wrap_done'), true)) {
        return false;
    }

    if (in_array($key, array('pass', 'passwd', 'pin', 'otp', 'cvv', 'cvc', 'secret', 'token', 'signature', 'card_number', 'card_verification_number', 'recovery_codes'), true)) {
        return true;
    }

    if ((strpos($key, 'password') !== false) || (strpos($key, 'secret') !== false)) {
        return true;
    }

    return preg_match('/(^|_)(api_?key|key|token|pass|pin|devpasspin|enc|hash|signature|credentials?|private|license)$/', $key) === 1;
}

/**
 * A value in the form two sides are compared in: scalars as strings (a row
 * read from the database and a posted form disagree only on type), true and
 * false as '1' and '0', null as null, arrays field by field.
 *
 * @param mixed $value
 * @return mixed  string, null or array
 */
function pg_audit_value($value)
{
    if ($value === null) {
        return null;
    }

    if (is_bool($value)) {
        return $value ? '1' : '0';
    }

    if (is_scalar($value)) {
        return (string) $value;
    }

    if (is_object($value)) {
        $value = get_object_vars($value);
    }

    if (is_array($value)) {
        $normal = array();

        foreach ($value as $key => $item) {
            $normal[$key] = pg_audit_value($item);
        }

        return $normal;
    }

    return null;
}

/**
 * The fields that differ between two versions of a record, each side holding
 * only those fields. A field present on one side only is null on the other.
 * Fields keep the order of $before, then the ones only $after has.
 *
 * NULL and '' of a field both sides hold are the same empty value: one save
 * path leaves a text column NULL (an import lists only its CSV columns),
 * another writes '' (the edit screen), and that is no change to the record.
 *
 * @param array $before
 * @param array $after
 * @return array  array($before_changed, $after_changed)
 */
function pg_audit_diff(array $before, array $after)
{
    $old = array();
    $new = array();

    foreach (array_keys($before + $after) as $key) {
        $in_before = array_key_exists($key, $before);
        $in_after = array_key_exists($key, $after);
        $was = $in_before ? pg_audit_value($before[$key]) : null;
        $now = $in_after ? pg_audit_value($after[$key]) : null;

        if ($in_before && $in_after && (($was === null) || ($was === '')) && (($now === null) || ($now === ''))) {
            continue;
        }

        if ($was !== $now) {
            $old[$key] = $was;
            $new[$key] = $now;
        }
    }

    return array($old, $new);
}

/**
 * A long string as its length, SHA-1 and opening, cut on a UTF-8 boundary;
 * anything else as it is.
 *
 * @param mixed $value
 * @return mixed
 */
function pg_audit_compact($value)
{
    $limits = pg_audit_limits();

    if (!is_string($value) || (strlen($value) <= $limits['value'])) {
        return $value;
    }

    return array(
        'truncated' => true,
        'length'    => strlen($value),
        'sha1'      => sha1($value),
        'start'     => mb_strcut($value, 0, $limits['start'], 'UTF-8'),
    );
}

/**
 * A text column that holds a JSON object or list, decoded; null for any
 * other value. Such columns (config.product_feeds) keep tokens and keys under
 * their own names inside the text.
 *
 * Text longer than a whole side may be (pg_audit_limits() 'json') is not
 * decoded: a designer tree (page.page_tree_json) can run to megabytes, and
 * decoding it costs about ten times its size in memory on a delete. Every
 * config column that holds a secret in JSON is far below that.
 *
 * @param mixed $value
 * @return array|null
 */
function pg_audit_json_text($value)
{
    $limits = pg_audit_limits();

    if (!is_string($value) || (strlen($value) < 2) || (strlen($value) > $limits['json']) || !in_array($value[0], array('{', '['), true)) {
        return null;
    }

    $decoded = json_decode($value, true);

    return is_array($decoded) ? $decoded : null;
}

/**
 * One side of a change as it is stored: secrets masked ('***' for a value,
 * an empty value left empty, so "set" and "cleared" still show), long texts
 * compacted, at any depth.
 *
 * JSON text is decoded so the secrets in it are masked by the same names,
 * then kept as the masked structure while its JSON is no longer than a
 * value may be, and otherwise as the masked text compacted like any long
 * string. Its stored form is therefore an object, a list or a compacted
 * text, never the original string; an empty object comes back as [].
 * JSON text too long to decode keeps its opening with the secrets in it
 * masked by name (pg_audit_mask_starts()).
 *
 * @param array $values
 * @return array
 */
function pg_audit_redact(array $values)
{
    $redacted = array();
    $limits = pg_audit_limits();

    foreach ($values as $key => $value) {
        $json = pg_audit_secret_key($key) ? null : pg_audit_json_text($value);

        if ($json !== null) {
            $masked = pg_audit_redact($json);
            $text = json_encode($masked, pg_audit_json_flags());

            $redacted[$key] = (is_string($text) && (strlen($text) > $limits['value'])) ? pg_audit_compact($text) : $masked;
        } elseif (pg_audit_secret_key($key)) {
            $redacted[$key] = (($value === null) || ($value === '') || ($value === array())) ? $value : '***';
        } elseif (is_array($value)) {
            $redacted[$key] = pg_audit_redact($value);
        } else {
            $compact = pg_audit_compact($value);

            // JSON text past the JSON limit is not decoded: the opening it
            // keeps is masked by name like a cut start, or the secrets in
            // it (a token near the start of a long list) are kept in clear.
            if (is_array($compact) && in_array(substr(ltrim($value), 0, 1), array('{', '['), true)) {
                $compact = pg_audit_mask_starts($compact);
            }

            $redacted[$key] = $compact;
        }
    }

    return $redacted;
}

/**
 * The flags every JSON the trail writes is encoded with: readable Unicode and
 * slashes, and invalid UTF-8 replaced rather than failing the whole side.
 *
 * @return int
 */
function pg_audit_json_flags()
{
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR;

    if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
        $flags |= JSON_INVALID_UTF8_SUBSTITUTE; // phpcs:ignore PHPCompatibility.Constants.NewConstants.json_invalid_utf8_substituteFound -- guarded by defined() above
    }

    return $flags;
}

/**
 * One side as JSON for its column: null when it holds nothing, the field
 * names alone when the whole would pass the limit.
 *
 * @param array $values  redacted values
 * @return string|null
 */
function pg_audit_json(array $values)
{
    if (!$values) {
        return null;
    }

    $limits = pg_audit_limits();
    $flags = pg_audit_json_flags();

    $json = json_encode($values, $flags);

    if (!is_string($json) || (strlen($json) > $limits['json'])) {
        $json = json_encode(array('truncated' => true, 'fields' => array_map('strval', array_keys($values))), $flags);
    }

    return is_string($json) ? $json : null;
}

/**
 * A stored side masked again by today's rule. A line written before JSON
 * text was decoded (#905) kept such a text as it was, whole or cut to its
 * start, so the secrets under their own names inside it (the feed tokens of
 * config.product_feeds) stayed in clear. Pure.
 *
 * @param mixed $json  before_json or after_json as stored
 * @return mixed  the text to store; the same value when nothing changes
 */
function pg_audit_remask($json)
{
    $values = (is_string($json) && ($json !== '')) ? json_decode($json, true) : null;

    if (!is_array($values)) {
        return $json;
    }

    $masked = pg_audit_mask_starts(pg_audit_redact($values));

    return ($masked === $values) ? $json : pg_audit_json($masked);
}

/**
 * The start a compacted value keeps (pg_audit_compact()) with the secrets in
 * it masked: a cut JSON text no longer decodes, so each "name": value pair
 * whose name is a secret's (pg_audit_secret_key()) has its value replaced
 * with "***", the last one too when the cut falls inside it
 * (pg_audit_mask_start()). Pure.
 *
 * @param array $values  a redacted side
 * @return array
 */
function pg_audit_mask_starts(array $values)
{
    if (!empty($values['truncated']) && isset($values['start']) && is_string($values['start'])) {
        $values['start'] = pg_audit_mask_start($values['start']);

        return $values;
    }

    foreach ($values as $key => $value) {
        if (is_array($value)) {
            $values[$key] = pg_audit_mask_starts($value);
        }
    }

    return $values;
}

/**
 * A cut JSON text with the value of each secret's name masked: a text, a
 * number, an object or a list becomes "***" ("*** when the cut falls inside
 * it), while an empty value (null, "", {} or []) stays, as pg_audit_redact()
 * keeps it. The objects and lists of other names are read on from inside,
 * so the secrets in them are masked too. Pure.
 *
 * @param string $start
 * @return string
 */
function pg_audit_mask_start($start)
{
    $start = (string) $start;
    $length = strlen($start);
    $masked = '';
    $at = 0;

    while (($at < $length) && (preg_match('/"([^"\\\\]{1,64})"\s*:\s*/u', $start, $match, PREG_OFFSET_CAPTURE, $at) === 1)) {
        $value = $match[0][1] + strlen($match[0][0]);
        list($end, $closed) = pg_audit_start_value_end($start, $value);
        $text = (string) substr($start, $value, $end - $value);
        $masked .= (string) substr($start, $at, $value - $at);
        $at = $end;

        if (!pg_audit_secret_key($match[1][0])) {
            if (($text !== '') && (($text[0] === '{') || ($text[0] === '['))) {
                $masked .= $text[0];
                $at = $value + 1;
            } else {
                $masked .= $text;
            }
        } elseif (($text === '') || ($text === 'null') || ($text === '""') || (preg_match('/^(\{\s*\}|\[\s*\])$/', $text) === 1)) {
            $masked .= $text;
        } else {
            $masked .= $closed ? '"***"' : '"***';
        }
    }

    return $masked . (string) substr($start, $at);
}

/**
 * Where a JSON value that starts at $at in a cut text ends, and whether it
 * ends there or the cut fell inside it: a text ends after its closing quote,
 * an object or a list after its closing bracket, a bare value (a number,
 * true, false, null) before the next comma, bracket or space.
 *
 * @param string $text
 * @param int    $at
 * @return array  the offset after the value, and whether it is whole
 */
function pg_audit_start_value_end($text, $at)
{
    $length = strlen($text);

    if ($at >= $length) {
        return array($length, false);
    }

    if (strpos('"{[', $text[$at]) === false) {
        return (preg_match('/[,}\]\s]/', $text, $match, PREG_OFFSET_CAPTURE, $at) === 1) ? array($match[0][1], true) : array($length, false);
    }

    $depth = 0;
    $in_string = false;

    for ($i = $at; $i < $length; $i++) {
        $char = $text[$i];

        if ($in_string) {
            if ($char === '\\') {
                $i++;
            } elseif ($char === '"') {
                $in_string = false;

                if ($depth === 0) {
                    return array($i + 1, true);
                }
            }
        } elseif ($char === '"') {
            $in_string = true;
        } elseif (($char === '{') || ($char === '[')) {
            $depth++;
        } elseif ((($char === '}') || ($char === ']')) && (--$depth === 0)) {
            return array($i + 1, true);
        }
    }

    return array($length, false);
}

/**
 * The row a change becomes, without who and where (pg_audit() adds those).
 *
 * action is a verb (create, update, delete, restore, publish…) and
 * entity_type a noun (product, page, settings, user…), both lower-case
 * identifiers. A change whose fields all stayed the same writes nothing; an
 * event given no fields at all (a delete, a key revoked) is always written.
 *
 * @param string   $action
 * @param string   $entity_type
 * @param int      $entity_id    0 for a record without an id (a settings section)
 * @param array    $before       the record's fields before
 * @param array    $after        the record's fields after
 * @param string   $label        the record's name at that moment
 * @param int|null $now
 * @return array|null  the row (column => value), null when there is nothing
 *                     to write or the action or type is not an identifier
 */
function pg_audit_row($action, $entity_type, $entity_id, array $before, array $after, $label = '', $now = null)
{
    $action = (string) $action;
    $entity_type = (string) $entity_type;

    if ((preg_match('/^[a-z][a-z0-9_]{0,63}$/', $action) !== 1) || (preg_match('/^[a-z][a-z0-9_]{0,31}$/', $entity_type) !== 1)) {
        return null;
    }

    list($old, $new) = pg_audit_diff($before, $after);

    if (!$old && !$new && ($before || $after)) {
        return null;
    }

    // A side that was not given (before a create, after a delete) stays
    // empty rather than listing every field of the other side as null.
    if (!$before) {
        $old = array();
    }

    if (!$after) {
        $new = array();
    }

    $label = preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $label);

    return array(
        'created_at'  => ($now === null) ? time() : (int) $now,
        'action'      => $action,
        'entity_type' => $entity_type,
        'entity_id'   => max(0, (int) $entity_id),
        'label'       => mb_substr(is_string($label) ? trim($label) : '', 0, 255, 'UTF-8'),
        'before_json' => pg_audit_json(pg_audit_redact($old)),
        'after_json'  => pg_audit_json(pg_audit_redact($new)),
    );
}

/**
 * Record a change in the audit trail.
 *
 * Pass the record's fields as they were and as they are; only the fields
 * that differ are kept. Leave out fields that change on every save (a
 * modification time, the last editor) so a save that changed nothing writes
 * nothing.
 *
 *   pg_audit('update', 'product', $id, $row_before, $row_after, $row_after['name']);
 *   pg_audit('delete', 'api_key', $key_id, array(), array(), $key_name);
 *
 * @param string $action       create | update | delete | …
 * @param string $entity_type  product | page | settings | …
 * @param int    $entity_id
 * @param array  $before
 * @param array  $after
 * @param string $label        the record's name, kept for when it is gone
 * @return bool  whether a line was written
 */
function pg_audit($action, $entity_type, $entity_id = 0, array $before = array(), array $after = array(), $label = '')
{
    $row = pg_audit_row($action, $entity_type, $entity_id, $before, $after, $label);

    if (($row === null) || !pg_audit_ready()) {
        return false;
    }

    $actor = pg_audit_actor();
    $ip = function_exists('waf_client_ip') ? waf_client_ip() : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');

    $row = array(
        'created_at'  => $row['created_at'],
        'request_id'  => pg_audit_request_id(),
        'source'      => $actor['source'],
        'user_id'     => max(0, (int) $actor['user_id']),
        'username'    => $actor['username'],
        'ip'          => substr((string) $ip, 0, 45),
        'action'      => $row['action'],
        'entity_type' => $row['entity_type'],
        'entity_id'   => $row['entity_id'],
        'label'       => $row['label'],
        'before_json' => $row['before_json'],
        'after_json'  => pg_audit_as_brought() ? pg_audit_brought_json($row['after_json']) : $row['after_json'],
    );

    // A null goes in as NULL, everything else quoted, an int included.
    $values = array();

    foreach ($row as $value) {
        $values[] = ($value === null) ? null : (string) $value;
    }

    return (bool) db_q("INSERT INTO audit_log (" . implode(', ', array_keys($row)) . ") VALUES (" . implode(', ', array_fill(0, count($values), '?')) . ")", $values);
}

/**
 * The tables whose rows the save paths hand to the trail by id: the record
 * type they become, the id column (none for the single config row), the
 * column that names the record, and the columns left out because every save
 * or a background task rewrites them (last editor, usage stamps, config
 * ciphertext encrypted again with a new IV on every save), by name
 * ('skip') or by prefix ('skip_prefix': the SEO scores, flags and check
 * times recalculated after every save of a page or product). Any column
 * ending in "timestamp" is left out as well (pg_audit_volatile()).
 *
 * @return array  table => type, id, label (column names, first non-empty
 *                wins), skip, skip_prefix
 */
function pg_audit_tables()
{
    $seo = array('seo_');
    $by = array('created_user_id', 'last_modified_user_id');

    return array(
        'config'   => array('type' => 'settings', 'id' => '', 'label' => array(), 'skip' => array('last_modified_user_id', 'last_sitemap_check_hash', 'software_update_available', 'mailchimp_sync_running', 'backup_remote_settings', 'parasut_credentials_enc'), 'skip_prefix' => array()),
        'user'     => array('type' => 'user', 'id' => 'user_id', 'label' => array('user_username'), 'skip' => array('user_user', 'token'), 'skip_prefix' => array()),
        'products' => array('type' => 'product', 'id' => 'id', 'label' => array('short_description', 'name'), 'skip' => array('user'), 'skip_prefix' => $seo),
        'page'     => array('type' => 'page', 'id' => 'page_id', 'label' => array('page_name'), 'skip' => array('page_user', 'layout_modified'), 'skip_prefix' => $seo),
        'orders'   => array('type' => 'order', 'id' => 'id', 'label' => array('order_number', 'reference_code'), 'skip' => array('mailchimp_sync_error'), 'skip_prefix' => array()),
        'files'    => array('type' => 'file', 'id' => 'id', 'label' => array('name'), 'skip' => array('user'), 'skip_prefix' => array()),
        'offers'   => array('type' => 'offer', 'id' => 'id', 'label' => array('code'), 'skip' => array('user'), 'skip_prefix' => array()),
        'contacts' => array('type' => 'contact', 'id' => 'id', 'label' => array('email_address', 'last_name', 'first_name', 'company'), 'skip' => array('user'), 'skip_prefix' => array()),
        'api_apps' => array('type' => 'api_app', 'id' => 'id', 'label' => array('name'), 'skip' => array('last_used_ip'), 'skip_prefix' => array()),
        'style'    => array('type' => 'style', 'id' => 'style_id', 'label' => array('style_name'), 'skip' => array('style_user'), 'skip_prefix' => array()),
        'shared_components' => array('type' => 'shared_component', 'id' => 'id', 'label' => array('name'), 'skip' => array('updated_at'), 'skip_prefix' => array()),
        'product_groups'     => array('type' => 'product_group', 'id' => 'id', 'label' => array('short_description', 'name'), 'skip' => array('user'), 'skip_prefix' => $seo),
        'product_attributes' => array('type' => 'product_attribute', 'id' => 'id', 'label' => array('name', 'label'), 'skip' => $by, 'skip_prefix' => array()),
        'calendar_events'    => array('type' => 'calendar_event', 'id' => 'id', 'label' => array('name'), 'skip' => $by, 'skip_prefix' => array()),
        'folder'             => array('type' => 'folder', 'id' => 'folder_id', 'label' => array('folder_name'), 'skip' => array('folder_user'), 'skip_prefix' => array()),
        'menus'              => array('type' => 'menu', 'id' => 'id', 'label' => array('name'), 'skip' => $by, 'skip_prefix' => array()),
        'menu_items'         => array('type' => 'menu_item', 'id' => 'id', 'label' => array('name'), 'skip' => $by, 'skip_prefix' => array()),
        // Its stamps of use are written by visitors.
        'short_links'        => array('type' => 'short_link', 'id' => 'id', 'label' => array('name'), 'skip' => array_merge($by, array('token_hash', 'token_hint', 'used_at', 'use_count', 'last_used_at')), 'skip_prefix' => array(), 'blank_zero' => array('file_id')),
    );
}

/**
 * A row without the columns that change on every save, so two reads around a
 * save differ only where the save changed something.
 *
 * @param string $table  a key of pg_audit_tables()
 * @param array  $row
 * @return array
 */
function pg_audit_volatile($table, array $row)
{
    $tables = pg_audit_tables();
    $skip = isset($tables[$table]) ? $tables[$table]['skip'] : array();
    $prefixes = isset($tables[$table]) ? $tables[$table]['skip_prefix'] : array();

    foreach (array_keys($row) as $column) {
        $column = (string) $column;
        $drop = in_array($column, $skip, true) || (preg_match('/(^|_)timestamp$/', $column) === 1);

        foreach ($prefixes as $prefix) {
            $drop = $drop || (strpos($column, $prefix) === 0);
        }

        if ($drop) {
            unset($row[$column]);
        }
    }

    // A text column that holds "none" as nothing or as 0, by the screen that saved.
    foreach ($tables[$table]['blank_zero'] ?? array() as $column) {
        if ((string) ($row[$column] ?? '') === '0') {
            $row[$column] = '';
        }
    }

    return $row;
}

/**
 * The name a row is recorded under: the first non-empty label column.
 *
 * A file or page in the Recycle Bin is parked under "pgbin_<id>_<name>"
 * (pg_recycle_park_name()), and the lines for sending it to the bin and for
 * deleting it from there read that parked row. The label is the record's name
 * kept for when it is gone, so the prefix built from the row's own id is taken
 * off; before_json and after_json keep the parked name as it was.
 *
 * @param string $table
 * @param array  $row
 * @return string
 */
function pg_audit_label_of($table, array $row)
{
    $tables = pg_audit_tables();

    if (!isset($tables[$table])) {
        return '';
    }

    $key = $tables[$table]['id'];

    foreach ($tables[$table]['label'] as $column) {
        if (isset($row[$column]) && (trim((string) $row[$column]) !== '')) {
            $label = (string) $row[$column];

            if (($key !== '') && isset($row[$key])) {
                $prefix = (defined('PG_RECYCLE_PARK_PREFIX') ? PG_RECYCLE_PARK_PREFIX : 'pgbin_') . (int) $row[$key] . '_';

                if ((strpos($label, $prefix) === 0) && (strlen($label) > strlen($prefix))) {
                    $label = substr($label, strlen($prefix));
                }
            }

            return $label;
        }
    }

    return '';
}

/**
 * How this request first met a record: 'read' when a writer read it for the
 * trail before changing it (pg_audit_fetch()), 'created' when the request
 * recorded its creation, '' for one the trail has not met, which a writer
 * is still making. A writer of a record's own side table asks here whether
 * what it writes is a change or part of the creation. The first answer
 * stands, whatever is recorded later.
 *
 * @param string      $table
 * @param int|string  $id
 * @param string|null $as    'read' or 'created' to note it, null to ask
 * @return string
 */
function pg_audit_seen($table, $id, $as = null)
{
    static $seen = array();

    $id = is_scalar($id) ? (int) $id : 0;

    if (($as !== null) && ($id > 0) && !isset($seen[$table][$id])) {
        $seen[$table][$id] = $as;
    }

    return $seen[$table][$id] ?? '';
}

/**
 * Rows of a pg_audit_tables() table as the trail compares them, keyed by id.
 * Read with the plain connection: a failed read gives no rows and stops
 * nothing. The config table has one row, returned under key 0.
 *
 * @param string $table
 * @param array  $ids
 * @return array  id => row
 */
function pg_audit_fetch_many($table, array $ids)
{
    $tables = pg_audit_tables();

    foreach ($ids as $id) {
        pg_audit_seen($table, $id, 'read');
    }

    if (!isset($tables[$table]) || !pg_audit_ready()) {
        return array();
    }

    $key = $tables[$table]['id'];
    $params = array();

    if ($key === '') {
        $sql = "SELECT * FROM `" . $table . "` LIMIT 1";
    } else {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), function ($id) {
            return $id > 0;
        })));

        if (!$ids) {
            return array();
        }

        $sql = "SELECT * FROM `" . $table . "` WHERE `" . $key . "` IN (" . implode(',', array_fill(0, count($ids), '?')) . ")";
        $params = $ids;
    }

    $rows = _pg_audit_fetch_sql($table, $key, $sql, $params);

    return (($table === 'calendar_events') && $rows) ? pg_audit_event_calendars($rows) : $rows;
}

/**
 * Calendar events as the trail compares them: each row with the calendars the
 * event stands in, as "4 Concerts" by their ids. They are rows of another
 * table that a save changes with the event.
 *
 * @param array $rows id => row
 * @return array the rows, each with calendars; as given when they were not read
 */
function pg_audit_event_calendars(array $rows)
{
    $result = db_q("SELECT calendar_events_calendars_xref.calendar_event_id, calendar_events_calendars_xref.calendar_id, calendars.name
        FROM calendar_events_calendars_xref
        LEFT JOIN calendars ON calendars.id = calendar_events_calendars_xref.calendar_id
        WHERE calendar_events_calendars_xref.calendar_event_id IN (" . implode(',', array_map('intval', array_keys($rows))) . ")
        ORDER BY calendar_events_calendars_xref.calendar_id ASC");

    if (!$result) {
        return $rows;
    }

    foreach (array_keys($rows) as $id) {
        $rows[$id]['calendars'] = array();
    }

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[(int) $row['calendar_event_id']]['calendars'][] = trim($row['calendar_id'] . ' ' . $row['name']);
    }

    return $rows;
}

/**
 * Whether pg_audit_fetch_by() may read: a traced table keyed by id, a plain
 * column name and a non-blank value (a blank one would match every row with
 * the column empty, such as every contact without an address).
 *
 * @param string $table
 * @param string $column
 * @param string $value
 * @return bool
 */
function pg_audit_by_column_ok($table, $column, $value)
{
    $tables = pg_audit_tables();

    return isset($tables[$table]) && ($tables[$table]['id'] !== '')
        && (preg_match('/^[a-z0-9_]+$/', (string) $column) === 1)
        && (trim((string) $value) !== '');
}

/**
 * Rows of a pg_audit_tables() table with a column equal to a value, keyed by
 * id, for a statement that changes rows by that column rather than by id
 * (every contact with one e-mail address). Record them afterwards with
 * pg_audit_record_many(); rows the statement left as they were write nothing.
 *
 * @param string $table
 * @param string $column
 * @param string $value
 * @return array  id => row
 */
function pg_audit_fetch_by($table, $column, $value)
{
    if (!pg_audit_by_column_ok($table, $column, $value) || !pg_audit_ready()) {
        return array();
    }

    $key = pg_audit_tables()[$table]['id'];

    if ($column === 'email_address') {
        return _pg_audit_fetch_sql($table, $key, "SELECT * FROM `" . $table . "` WHERE " . pg_email_address_sql($column, $value));
    }

    return _pg_audit_fetch_sql($table, $key, "SELECT * FROM `" . $table . "` WHERE `" . $column . "` = ?", array((string) $value));
}

/**
 * The before rows of records a request has just created, for
 * pg_audit_record_many('create', …): an empty row per id.
 *
 * @param array $ids
 * @return array  id => array()
 */
function pg_audit_created_rows(array $ids)
{
    $rows = array();

    foreach ($ids as $id) {
        if (is_numeric($id) && ((int) $id > 0)) {
            $rows[(int) $id] = array();
        }
    }

    return $rows;
}

/**
 * Runs a read of a traced table and keys its rows as the trail compares them.
 *
 * @param string $table
 * @param string $key    id column, '' for config
 * @param string $sql
 * @param array  $params values for the ? placeholders of $sql (db_q())
 * @return array  id => row
 */
function _pg_audit_fetch_sql($table, $key, $sql, array $params = array())
{
    $result = db_q($sql, $params);

    if (!$result) {
        return array();
    }

    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[($key === '') ? 0 : (int) $row[$key]] = pg_audit_volatile($table, $row);
    }

    return $rows;
}

/**
 * One row of a pg_audit_tables() table as the trail compares it; an empty
 * array when there is none.
 *
 * @param string $table
 * @param int    $id     ignored for config
 * @return array
 */
function pg_audit_fetch($table, $id = 0)
{
    $rows = pg_audit_fetch_many($table, array($id));

    return $rows ? reset($rows) : array();
}

/**
 * Record a change to one row of a pg_audit_tables() table. The caller reads
 * the row before the save (pg_audit_fetch()); the row after is read here,
 * except after a delete. A row found on neither side (a failed insert, a
 * delete of nothing) writes nothing.
 *
 *   $before = pg_audit_fetch('products', $id);
 *   // … UPDATE products …
 *   pg_audit_record('update', 'products', $id, $before);
 *
 * @param string $action
 * @param string $table
 * @param int    $id      0 for config
 * @param array  $before  empty for a create
 * @param string $label   the record's name; by default its label column
 * @return bool  whether a line was written
 */
function pg_audit_record($action, $table, $id, array $before = array(), $label = null)
{
    $tables = pg_audit_tables();

    if (!isset($tables[$table]) || !pg_audit_ready()) {
        return false;
    }

    if ($action === 'create') {
        pg_audit_seen($table, $id, 'created');
    }

    $after = ($action === 'delete') ? array() : pg_audit_fetch($table, $id);

    if (!$before && !$after) {
        return false;
    }

    // Every way a product is saved comes through here, so Site health's list
    // of taxed gift cards is refreshed from here.
    if ($table === 'products') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/gift_card_product_tax.php');

        if (pg_gift_card_taxed_changed($before, $after)) {
            pg_system_status_forget();
        }
    }

    if ($label === null) {
        $label = pg_audit_label_of($table, $after ? $after : $before);
    }

    return pg_audit($action, $tables[$table]['type'], $id, $before, $after, $label);
}

/**
 * Beside the line of a copy just made, a line of what it was copied from: its
 * words are another record's, whoever pressed the button.
 *
 * @param string $table a key of pg_audit_tables()
 * @param int    $id    the copy
 * @param int    $from  the record it was copied from
 * @param bool   $tab   a designer's tab, copied at one time and saved at another
 * @return bool whether a line was written
 */
function pg_audit_copied($table, $id, $from, $tab = false)
{
    $type = pg_audit_tables()[$table]['type'] ?? '';

    return ($type !== '') && ((int) $id > 0) && ((int) $from > 0)
        && pg_audit('update', $type, (int) $id, array(), array('copied_from' => (int) $from) + ($tab ? array('designer_tab' => 1) : array()), pg_audit_label_of($table, pg_audit_fetch($table, (int) $id)));
}

/**
 * A text a person saved as it stood, where no line of the trail holds it yet:
 * written before the trail kept such records, it is the site's word from this
 * save on.
 *
 * @param string   $table   a key of pg_audit_tables()
 * @param int      $id
 * @param string[] $columns the texts on the screen
 * @return bool whether a line was written
 */
function pg_audit_words_saved($table, $id, $columns)
{
    $type = pg_audit_tables()[$table]['type'] ?? '';
    $row = ($type !== '') ? pg_audit_fetch($table, (int) $id) : array();
    $after = array();

    foreach (($row && pg_audit_ready()) ? $columns : array() as $column) {
        if (((string) ($row[$column] ?? '') !== '')
            && !db_value("SELECT id FROM audit_log WHERE entity_type = '" . $type . "' AND entity_id = '" . (int) $id . "' AND after_json LIKE '%\"" . $column . "\":%' LIMIT 1")) {
            $after[$column] = (string) $row[$column];
        }
    }

    return $after && pg_audit('update', $type, (int) $id, array(), $after, pg_audit_label_of($table, $row));
}

/**
 * A menu's order as the trail compares it: its items in order, each with the
 * item it stands under. One value for the menu, so that a drag which renumbers
 * every item is one line.
 *
 * @param int $menu_id
 * @return array order; empty when the trail is off
 */
function pg_audit_menu_order($menu_id)
{
    $order = array();

    foreach (pg_audit_ready() ? (array) db_items("SELECT id, parent_id, name FROM menu_items WHERE menu_id = '" . (int) $menu_id . "' ORDER BY parent_id ASC, sort_order ASC, id ASC") : array() as $item) {
        $order[] = (((int) $item['parent_id'] > 0) ? $item['parent_id'] . ' > ' : '') . $item['id'] . ' ' . $item['name'];
    }

    return $order ? array('order' => $order) : array();
}

/**
 * A product attribute as the trail compares it: its row and its options'
 * labels, which a save changes with it.
 *
 * @param int $id
 * @return array empty when there is none
 */
function pg_audit_attribute($id)
{
    $row = pg_audit_fetch('product_attributes', $id);

    return $row ? $row + array('options' => array_map('strval', (array) db_values("SELECT label FROM product_attribute_options
        WHERE product_attribute_id = '" . (int) $id . "' ORDER BY sort_order ASC, id ASC"))) : array();
}

/**
 * Records a change to a product attribute, as pg_audit_record() does a row.
 *
 * @param string $action create, update, delete
 * @param int    $id
 * @param array  $before pg_audit_attribute(), empty for a create
 * @return bool whether a line was written
 */
function pg_audit_attribute_record($action, $id, array $before = array())
{
    $after = ($action === 'delete') ? array() : pg_audit_attribute($id);

    return ($before || $after)
        && pg_audit($action, 'product_attribute', (int) $id, $before, $after, pg_audit_label_of('product_attributes', $after ? $after : $before));
}

/**
 * The SHA-1 of a file's content, or '' when it cannot be read.
 *
 * @param string $path
 * @return string
 */
function pg_audit_file_sha1($path)
{
    $path = (string) $path;

    if (($path === '') || !is_file($path) || !is_readable($path)) {
        return '';
    }

    $sha1 = @sha1_file($path);

    return is_string($sha1) ? $sha1 : '';
}

/**
 * A files row with the digest of its content on disk as the field
 * content_sha1. The content is not a column, so a save that changes it but
 * keeps its size leaves the row as it was apart from the volatile columns;
 * the digest is what makes the two sides differ. No row stays no row, and an
 * empty digest (an unreadable file) adds nothing.
 *
 * @param array  $row
 * @param string $content_sha1
 * @return array
 */
function pg_audit_with_content(array $row, $content_sha1)
{
    if ($row && ((string) $content_sha1 !== '')) {
        $row['content_sha1'] = (string) $content_sha1;
    }

    return $row;
}

/**
 * The files row before a save that writes the file's content, with the
 * digest of the content still on disk. Read before the file is written.
 *
 * @param int    $id
 * @param string $path  the file on disk
 * @return array
 */
function pg_audit_fetch_file($id, $path)
{
    if (!pg_audit_ready()) {
        return array();
    }

    return pg_audit_with_content(pg_audit_fetch('files', $id), pg_audit_file_sha1($path));
}

/**
 * Record a save that wrote a file's content: the row after carries the
 * digest of the new content, so a change of the same size writes a line.
 *
 *   $before = pg_audit_fetch_file($id, $path);
 *   // … write the file, UPDATE files …
 *   pg_audit_record_file($id, $before, $path);
 *
 * @param int    $id
 * @param array  $before  from pg_audit_fetch_file()
 * @param string $path    the file on disk after the save (a rename moves it)
 * @return bool  whether a line was written
 */
function pg_audit_record_file($id, array $before, $path)
{
    if (!pg_audit_ready()) {
        return false;
    }

    $after = pg_audit_with_content(pg_audit_fetch('files', $id), pg_audit_file_sha1($path));

    if (!$before && !$after) {
        return false;
    }

    return pg_audit('update', 'file', $id, $before, $after, pg_audit_label_of('files', $after ? $after : $before));
}

/**
 * Record a change that one statement made to several rows (WHERE id IN …):
 * one line per row, each compared with its own row before. The caller reads
 * the rows before with pg_audit_fetch_many().
 *
 * @param string $action
 * @param string $table
 * @param array  $before_rows  id => row, as pg_audit_fetch_many() returned them
 * @return int  lines written
 */
function pg_audit_record_many($action, $table, array $before_rows)
{
    $tables = pg_audit_tables();

    if (!$before_rows || !isset($tables[$table]) || !pg_audit_ready()) {
        return 0;
    }

    if ($action === 'create') {
        foreach (array_keys($before_rows) as $id) {
            pg_audit_seen($table, $id, 'created');
        }
    }

    $after_rows = ($action === 'delete') ? array() : pg_audit_fetch_many($table, array_keys($before_rows));
    $written = 0;

    foreach ($before_rows as $id => $before) {
        $after = isset($after_rows[$id]) ? $after_rows[$id] : array();

        if (pg_audit($action, $tables[$table]['type'], $id, $before, $after, pg_audit_label_of($table, $after ? $after : $before))) {
            $written++;
        }
    }

    return $written;
}
