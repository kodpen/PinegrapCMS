<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the requests that wait for a mailed link share: a membership's
 * activation (membership_activation.php, table membership_activations) and an
 * address to confirm (email_confirmation.php, table email_confirmations).
 * Each e-mail carries two links, one that goes on and one that ends the
 * request; the row holds the SHA-256 of their tokens.
 *
 * Loaded where it is needed (require_once), not by functions.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How long the links of such an e-mail are accepted, in seconds: as long as a
// set password link (pg_set_password_link_live()).
define('PG_LINK_REQUEST_TTL', 86400);

/**
 * The tables, and what makes a row of each one that still waits for its
 * link. Pure.
 *
 * @return string[] condition, keyed by table
 */
function pg_link_request_tables()
{
    return array(
        // With an account the row waits for staff, not for a link.
        'membership_activations' => '(user_id = 0) AND ',
        'email_confirmations'    => '',
    );
}

/**
 * A link's token: 64 lower-case hex characters. Only its SHA-256 is stored.
 *
 * @return string
 */
function pg_link_request_token()
{
    return bin2hex(random_bytes(32));
}

/**
 * The token of a request ($_GET or $_POST), '' when it holds none. Pure.
 *
 * @param mixed $source
 * @return string
 */
function pg_link_request_token_in($source)
{
    $token = is_array($source) ? ($source['t'] ?? null) : null;

    return (is_string($token) && (preg_match('/^[0-9a-f]{64}$/D', $token) === 1)) ? $token : '';
}

/**
 * What a link can do now. Pure.
 *
 * @param array|null $row   token_hash, refuse_hash, expires_at
 * @param string     $token the link's token
 * @param int        $now
 * @return string 'confirm', 'refuse', or 'invalid' whatever the reason
 */
function pg_link_request_state($row, $token, $now)
{
    $token = (string) $token;

    if (!is_array($row) || ($token === '') || ((int) ($row['expires_at'] ?? 0) <= (int) $now)) {
        return 'invalid';
    }

    $hash = hash('sha256', $token);

    foreach (array('refuse' => 'refuse_hash', 'confirm' => 'token_hash') as $state => $column) {
        if (((string) ($row[$column] ?? '') !== '') && hash_equals((string) $row[$column], $hash)) {
            return $state;
        }
    }

    return 'invalid';
}

/**
 * The row one of the two links belongs to.
 *
 * @param string $table a pg_link_request_tables() key
 * @param string $token
 * @return array|null
 */
function pg_link_request_row($table, $token)
{
    if (((string) $token === '') || !pg_schema_has($table)) {
        return null;
    }

    $hash = hash('sha256', (string) $token);
    $row = db_item("SELECT * FROM " . $table . " WHERE token_hash = '" . $hash . "' OR refuse_hash = '" . $hash . "' LIMIT 1");

    return (is_array($row) && $row) ? $row : null;
}

/**
 * Deletes the requests whose links are too old, of both tables.
 *
 * @return void
 */
function pg_link_request_sweep()
{
    foreach (pg_link_request_tables() as $table => $waits) {
        if (pg_schema_has($table)) {
            db_q("DELETE FROM " . $table . " WHERE " . $waits . "(expires_at <= ?)", array(time()));
        }
    }
}

/**
 * Spends both links of a request. Of two presses at once only one gets true.
 *
 * @param string $table a pg_link_request_tables() key
 * @param int    $id
 * @param string $token
 * @return bool
 */
function pg_link_request_claim($table, $id, $token)
{
    $hash = hash('sha256', (string) $token);
    $result = db_q(
        "UPDATE " . $table . " SET token_hash = NULL, refuse_hash = NULL
        WHERE (id = ?) AND " . pg_link_request_tables()[$table] . "(expires_at > ?) AND ((token_hash = ?) OR (refuse_hash = ?))",
        array((int) $id, time(), $hash, $hash));

    return ($result !== false) && (mysqli_affected_rows(db::$con) === 1);
}

/**
 * Keeps a request in place of the one $where names. The earlier row is
 * changed in one statement, so its links work until the new ones do; without
 * one a row is added. A row the unique keys hold but $where leaves out stays.
 *
 * @param string $table  a pg_link_request_tables() key
 * @param string $where  SQL with placeholders
 * @param array  $values for $where
 * @param array  $row    column => value
 * @return bool false when nothing was kept
 */
function pg_link_request_keep($table, $where, array $values, array $row)
{
    $columns = array_keys($row);

    // IGNORE cuts a value longer than its column, whatever the server's mode.
    if (db_q("UPDATE IGNORE " . $table . " SET " . implode(' = ?, ', $columns) . " = ? WHERE " . $where, array_merge(array_values($row), $values)) === false) {
        return false;
    }

    if (mysqli_affected_rows(db::$con) > 0) {
        return true;
    }

    $added = db_q("INSERT IGNORE INTO " . $table . " (" . implode(', ', $columns) . ") VALUES (" . implode(', ', array_fill(0, count($row), '?')) . ")", array_values($row));

    return ($added !== false) && (mysqli_affected_rows(db::$con) === 1);
}

/**
 * @param string $table a pg_link_request_tables() key
 * @param int    $id
 * @return void
 */
function pg_link_request_forget($table, $id)
{
    db_q("DELETE FROM " . $table . " WHERE id = ?", array((int) $id));
}

/**
 * Whether an address belongs to an account, as its e-mail address or as its
 * username.
 *
 * @param string $email
 * @return bool
 */
function pg_link_request_address_known($email)
{
    return (int) db_value("SELECT COUNT(*) FROM user WHERE (" . pg_email_address_sql('user_email', $email) . ") OR (" . pg_email_address_sql('user_username', $email) . ")") > 0;
}

/**
 * Whether the username on a sign-up form may be taken: not an e-mail address,
 * which says whose account it is and is an account's way in, and not in use
 * as a username or an address. Marks the form.
 *
 * @param object $form
 * @param bool   $taken set to true when another account has it
 * @return bool
 */
function pg_member_username_free($form, &$taken = false)
{
    $username = trim((string) $form->get_field_value('username'));
    $taken = false;

    if (preg_match('/^[^\s@]+@[^\s@]+$/D', $username) === 1) {
        $form->mark_error('username', lang('A username cannot be an e-mail address. Please enter a different username.'));

        return false;
    }

    $taken = pg_link_request_address_known($username);

    if ($taken) {
        $form->mark_error('username', lang('The username you entered is already in use. Please enter a different username.'));
    }

    return !$taken;
}

/**
 * The entrance page of a site's own layout without the password boxes of its
 * sign-up form: each with its label, and the element around the two when
 * nothing else stands in it. The sign-in form and any other form stay. Pure.
 *
 * @param string $html
 * @param string $field a field only the sign-up form has: 'member_id' on the
 *                      membership entrance, 'register' on the registration
 *                      entrance
 * @return string
 */
function pg_link_request_form_html($html, $field)
{
    $changed = preg_replace_callback('/<form\b.*?<\/form>/is', function ($match) use ($field) {
        $form = $match[0];

        if (preg_match('/\bname=["\']' . $field . '["\']/i', $form) !== 1) {
            return $form;
        }

        foreach (array('password', 'password_verify', 'password_hint') as $name) {
            if (preg_match('/<input\b[^>]*\bname=["\']' . $name . '["\'][^>]*>/i', $form, $input) !== 1) {
                continue;
            }

            $form = str_replace($input[0], '<!--pg-gone-->', $form);

            if (preg_match('/\bid=["\']([^"\']+)["\']/i', $input[0], $id) === 1) {
                $form = (string) preg_replace('/<label\b[^>]*\bfor=["\']' . preg_quote($id[1], '/') . '["\'][^>]*>.*?<\/label>\s*/is', '', $form, 1);
            }

            $form = (string) preg_replace('/<(div|p|li)\b[^>]*>\s*<!--pg-gone-->\s*<\/\1>\s*/i', '', $form, 1);
            $form = str_replace('<!--pg-gone-->', '', $form);
        }

        return $form;
    }, (string) $html);

    return is_string($changed) ? $changed : (string) $html;
}

/**
 * Lets the answer reach the visitor before the work that follows it.
 *
 * @return void
 */
function pg_link_request_answer_out()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    pg_ignore_user_abort(true);

    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();

        return;
    }

    if (!headers_sent() && ((int) ob_get_length() === 0)) {
        header('Content-Length: 0');
        header('Connection: close');
    }

    while ((ob_get_level() > 0) && @ob_end_flush()) {
        continue;
    }

    flush();
}

/**
 * The password typed on the confirmation page. Marks the form.
 *
 * @param object $form     password, password_verify, password_hint
 * @param bool   $optional a member who signs in with a provider may leave it
 *                         empty
 * @return bool
 */
function pg_link_request_password_ok($form, $optional)
{
    pg_liveform_single_values($form, array('password', 'password_verify', 'password_hint'));

    $password = (string) $form->get_field_value('password');
    $hint = (string) $form->get_field_value('password_hint');

    if (!$optional || ($password !== '') || ((string) $form->get_field_value('password_verify') !== '')) {
        $form->validate_required_field('password', lang('New Password is required.'));
        $form->validate_required_field('password_verify', lang('Please type new password again.'));

        if (!$form->check_form_errors()) {
            if ($password !== (string) $form->get_field_value('password_verify')) {
                $form->mark_error('password', lang('The two passwords you entered did not match.'));
                $form->mark_error('password_verify');
            } else {
                $refusal = pg_password_refusal($password, (STRONG_PASSWORD == true), lang('The password you entered does not meet the requirements. Please enter a different password.'));

                if ($refusal !== '') {
                    $form->mark_error('password', $refusal);
                    $form->mark_error('password_verify');
                }
            }
        }
    }

    pg_member_text_lengths($form, array('password_hint' => 'password_hint'));

    if (($hint !== '') && ($password !== '') && (mb_strpos(mb_strtolower($hint), mb_strtolower($password)) !== false)) {
        $form->mark_error('password_hint', lang('Your password hint cannot contain your password.'));
        $form->assign_field_value('password_hint', '');
    }

    return !$form->check_form_errors();
}

/**
 * The password, its copy, the hint and Remember Me as the page behind a link
 * draws them.
 *
 * @param object $form
 * @param bool   $optional a member who signs in with a provider may leave the
 *                         password empty
 * @return string HTML
 */
function pg_link_request_password_rows($form, $optional)
{
    $rows = '';

    foreach (array('password' => lang('Password'), 'password_verify' => lang('Confirm Password')) as $name => $label) {
        $form->assign_field_value($name, '');
        $rows .= pg_secure_field_row(h($label) . ($optional ? '' : pg_secure_required_mark()), $name, $form->field(array(
            'type'         => 'password',
            'id'           => $name,
            'name'         => $name,
            'class'        => 'pg-input',
            'required'     => $optional ? '' : 'true',
            'autocomplete' => 'new-password',
            'spellcheck'   => 'false')), ($name === 'password')
                ? ($optional ? h(lang('You may leave the password empty and sign in as you did before.')) . ' ' : '') . pg_secure_password_rules() : '');
    }

    if (PASSWORD_HINT == true) {
        $rows .= pg_secure_field_row(h(lang('Password Hint')), 'password_hint', $form->field(array(
            'type'      => 'text',
            'id'        => 'password_hint',
            'name'      => 'password_hint',
            'maxlength' => '100',
            'class'     => 'pg-input')));
    }

    if (REMEMBER_ME == true) {
        $rows .= pg_secure_check_row('remember_me', $form->field(array(
            'type'  => 'checkbox',
            'id'    => 'remember_me',
            'name'  => 'remember_me',
            'value' => '1',
            'class' => 'pg-checkbox')), h(lang('Remember Me')));
    }

    return $rows;
}
