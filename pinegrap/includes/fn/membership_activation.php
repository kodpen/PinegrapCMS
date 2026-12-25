<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The activation of a membership through the address on file: what a request
 * leads to, the links of its e-mail and what each of them can still do.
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

// How long the links of an activation e-mail are accepted, in seconds: as
// long as a set password link (pg_set_password_link_live()).
define('PG_MEMBERSHIP_ACTIVATION_TTL', 86400);

/**
 * An address as it is told to somebody it may not belong to: its first letter
 * and its domain. Every character set is cut by letters, not bytes. Pure.
 *
 * @param mixed $email
 * @return string '' when it is no address
 */
function pg_membership_activation_address_hint($email)
{
    $email = is_scalar($email) ? trim((string) $email) : '';
    $at = mb_strrpos($email, '@', 0, 'UTF-8');

    if (($at === false) || ($at < 1) || ($at === mb_strlen($email, 'UTF-8') - 1)) {
        return '';
    }

    return mb_substr($email, 0, 1, 'UTF-8') . '…' . mb_substr($email, $at, null, 'UTF-8');
}

/**
 * What a request to activate a membership leads to. Pure.
 *
 * none:     nothing matches, or too many tries: no e-mail, nothing kept;
 * on_file:  a link to the address on file;
 * typed:    the contact has no address: a link to the typed one, whose
 *           account waits for staff;
 * activate: the typed address is the one on file and is proven already (a
 *           sign-in provider vouched for it).
 *
 * @param bool       $allowed under the limit of tries
 * @param array|null $contact the matched contact (email_address), null for none
 * @param string     $email   the typed address
 * @param bool       $proven  the visitor has proven that address
 * @return string
 */
function pg_membership_activation_route($allowed, $contact, $email, $proven)
{
    if (!$allowed || !is_array($contact)) {
        return 'none';
    }

    $on_file = trim((string) ($contact['email_address'] ?? ''));

    if ($on_file === '') {
        return 'typed';
    }

    return ($proven && pg_email_address_matches($email, $on_file)) ? 'activate' : 'on_file';
}

/**
 * A link's token: 64 lower-case hex characters. Only its SHA-256 is stored.
 *
 * @return string
 */
function pg_membership_activation_token()
{
    return bin2hex(random_bytes(32));
}

/**
 * The token of a request ($_GET or $_POST), '' when it holds none. Pure.
 *
 * @param mixed $source
 * @return string
 */
function pg_membership_activation_token_in($source)
{
    $token = is_array($source) ? ($source['t'] ?? null) : null;

    return (is_string($token) && (preg_match('/^[0-9a-f]{64}$/D', $token) === 1)) ? $token : '';
}

/**
 * The mark of a mailbox kept beside a pending activation, so the address the
 * e-mail went to is compared later without being kept. '' for no address.
 * Pure.
 *
 * @param mixed $email
 * @return string
 */
function pg_membership_activation_mailbox($email)
{
    $email = is_scalar($email) ? mb_strtolower(trim((string) $email), 'UTF-8') : '';

    return ($email === '') ? '' : hash('sha256', 'membership-activation:' . $email);
}

/**
 * What a link can do now. Pure.
 *
 * @param array|null $pending token_hash, refuse_hash, expires_at, user_id,
 *                            sent_to (pg_membership_activation_mailbox() of
 *                            the address the e-mail went to) and on_file (the
 *                            contact's address now)
 * @param string     $token   the link's token
 * @param int        $now
 * @return string 'confirm', 'refuse', or 'invalid' whatever the reason
 */
function pg_membership_activation_link_state($pending, $token, $now)
{
    $token = (string) $token;

    if (!is_array($pending) || ($token === '') || ((int) ($pending['user_id'] ?? 0) > 0) || ((int) ($pending['expires_at'] ?? 0) <= (int) $now)) {
        return 'invalid';
    }

    $hash = hash('sha256', $token);

    if (((string) ($pending['refuse_hash'] ?? '') !== '') && hash_equals((string) $pending['refuse_hash'], $hash)) {
        return 'refuse';
    }

    if (((string) ($pending['token_hash'] ?? '') === '') || !hash_equals((string) $pending['token_hash'], $hash)) {
        return 'invalid';
    }

    // The contact's address changed since the e-mail went out: the mailbox
    // that got the link is not the one on file any more. A contact without an
    // address stays without one until staff confirm the account.
    $on_file = trim((string) ($pending['on_file'] ?? ''));

    if (($on_file !== '') && (pg_membership_activation_mailbox($on_file) !== (string) ($pending['sent_to'] ?? ''))) {
        return 'invalid';
    }

    return 'confirm';
}

/**
 * The sentence every request ends with, whatever it led to.
 *
 * @return string
 */
function pg_membership_activation_sent_message()
{
    return lang('If the details match, we have sent an e-mail.');
}

/**
 * Counts one request against the sign-in throttle's own limits, in buckets of
 * this form, and says whether it may go on: per member number, folded as an
 * account name is, and per address of the visitor. Every request counts,
 * whatever it matches. Follows the throttle's switch.
 *
 * @param string $number the typed member number
 * @return bool
 */
function pg_membership_activation_allowed($number)
{
    if (!pg_login_throttle_enabled()) {
        return true;
    }

    $limits = pg_login_throttle_limits();
    $subjects = pg_login_throttle_subjects($number);

    foreach ($subjects as $scope => $subject) {
        if (waf_rate_hold_state($subject, 'mactlock' . $scope, $limits['lockout'])['hits'] > 0) {
            return false;
        }
    }

    if (mt_rand(1, 50) === 1) {
        waf_rate_sweep();
    }

    $allowed = true;

    foreach ($subjects as $scope => $subject) {
        $limit = ($scope === 'a') ? $limits['attempts_address'] : $limits['attempts'];

        if (waf_rate_record($subject, 'mact' . $scope, $limits['window']) > $limit) {
            waf_rate_hold($subject, 'mactlock' . $scope);
            $allowed = false;
        }
    }

    if (!$allowed) {
        waf_log_event('rate', 'rate-membership-activation', 'rate', 5, 'membership_entrance.php', $limits['attempts'] . '/' . (int) ($limits['window'] / 60) . ' min');
        waf_text_log('DENY', (string) waf_client_ip(), array('status' => 302, 'rule' => 'rate-membership-activation'));
    }

    return $allowed;
}

/**
 * The subject and the plain text of the e-mail that carries the links, in the
 * language of the request.
 *
 * @param string $route       'on_file' or 'typed' (pg_membership_activation_route())
 * @param bool   $same        the typed address is the one the e-mail goes to
 * @param string $typed       the typed address, never written in full to
 *                            another one
 * @param string $site        the site's name
 * @param string $confirm_url
 * @param string $refuse_url
 * @return array subject, body
 */
function pg_membership_activation_mail($route, $same, $typed, $site, $confirm_url, $refuse_url)
{
    $lines = array();

    if ($same || ($route === 'typed')) {
        $lines[] = lang(array(
            'string' => 'Someone, probably you, opens an account for your membership at {var:1} with this e-mail address.',
            'vars'   => array($site)));
        $lines[] = lang('To open the account, follow the link below and choose a password:');
    } else {
        $lines[] = lang(array(
            'string' => 'Somebody opens an account for your membership at {var:1} with the e-mail address {var:2}.',
            'vars'   => array($site, pg_membership_activation_address_hint($typed))));
        $lines[] = lang('If that is you, follow the link below and choose a password. The membership then belongs to that account and its e-mails go to the new address:');
    }

    $lines[] = $confirm_url;
    $lines[] = lang('If this was not you, follow this link and the request ends:');
    $lines[] = $refuse_url;
    $lines[] = lang('Nothing changes until the first link is confirmed. Both links stop working after 24 hours.');

    return array(
        'subject' => lang(array('string' => 'Your membership at {var:1}', 'vars' => array($site))),
        'body'    => implode("\n\n", $lines) . "\n");
}

/*
 * The storage: one row of membership_activations per contact. Everything
 * else reads and writes it through the functions below.
 */

/**
 * Whether the table is there: the files arrive before the upgrade step does.
 *
 * @return bool
 */
function pg_membership_activation_ready()
{
    return pg_schema_has('membership_activations');
}

/**
 * Brings the rows whose contact is gone to the contact it was merged into;
 * those of a deleted contact go.
 *
 * @return void
 */
function pg_membership_activation_follow()
{
    foreach ((array) db_items(
        "SELECT membership_activations.*
        FROM membership_activations
        LEFT JOIN contacts ON contacts.id = membership_activations.contact_id
        WHERE contacts.id IS NULL") as $row) {
        pg_membership_activation_read($row);
    }
}

/**
 * Deletes the requests whose links are too old. A row with an account waits
 * for staff and has no end. Runs with each request and once a day
 * (membership_job.php).
 *
 * @return void
 */
function pg_membership_activation_sweep()
{
    if (!pg_membership_activation_ready()) {
        return;
    }

    pg_membership_activation_follow();
    db_q("DELETE FROM membership_activations WHERE (user_id = 0) AND (expires_at <= ?)", array(time()));
}

/**
 * Keeps a request, in place of the contact's earlier one. The place of an
 * account that waits for staff is not taken.
 *
 * @param int    $contact_id
 * @param array  $request     email, first_name, username, data (array)
 * @param string $token       the confirmation link's
 * @param string $refuse      the other link's
 * @return bool
 */
function pg_membership_activation_save($contact_id, array $request, $token, $refuse)
{
    $now = time();
    $data = json_encode($request['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (!is_string($data) || (strlen($data) > 65535)) {
        return false;
    }

    db_q("DELETE FROM membership_activations WHERE (contact_id = ?) AND (user_id = 0)", array((int) $contact_id));

    $result = db_q(
        "INSERT IGNORE INTO membership_activations
            (contact_id, user_id, email, first_name, username, data, token_hash, refuse_hash, created_at, expires_at)
        VALUES (?, 0, ?, ?, ?, ?, ?, ?, ?, ?)",
        array(
            (int) $contact_id, (string) $request['email'], (string) $request['first_name'], (string) $request['username'], $data,
            hash('sha256', (string) $token), hash('sha256', (string) $refuse), $now, $now + PG_MEMBERSHIP_ACTIVATION_TTL));

    return ($result !== false) && (mysqli_affected_rows(db::$con) === 1);
}

/**
 * A row as the callers read it: data as an array, and the contact it is for
 * now (on_file, contact_name); null when the contact is gone or has an
 * account by now, and the row is deleted with it. A contact merged into
 * another since is the one that stayed.
 *
 * @param mixed $row
 * @return array|null
 */
function pg_membership_activation_read($row)
{
    if (!is_array($row) || !$row) {
        return null;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_merged_into.php');

    $contact_id = pg_contact_merged_into((int) $row['contact_id']);
    $contact = ($contact_id > 0) ? db_item(
        "SELECT contacts.id, contacts.email_address, contacts.member_id, contacts.first_name, contacts.last_name, user.user_id
        FROM contacts
        LEFT JOIN user ON user.user_contact = contacts.id
        WHERE contacts.id = '" . $contact_id . "'
        LIMIT 1") : null;

    if (!is_array($contact) || !$contact || ((int) $contact['user_id'] > 0) || (trim((string) $contact['member_id']) === '')) {
        pg_membership_activation_forget($row['id']);

        return null;
    }

    if ($contact_id !== (int) $row['contact_id']) {
        // One row per contact: an account that waits goes before a request.
        if ((int) $row['user_id'] > 0) {
            db_q("DELETE FROM membership_activations WHERE (contact_id = ?) AND (user_id = 0)", array($contact_id));
        }

        db_q("UPDATE IGNORE membership_activations SET contact_id = ? WHERE id = ?", array($contact_id, (int) $row['id']));

        if (mysqli_affected_rows(db::$con) !== 1) {
            pg_membership_activation_forget($row['id']);

            return null;
        }
    }

    $data = json_decode((string) $row['data'], true);

    $row['id'] = (int) $row['id'];
    $row['user_id'] = (int) $row['user_id'];
    $row['contact_id'] = $contact_id;
    $row['data'] = is_array($data) ? $data : array();
    $row['sent_to'] = (string) ($row['data']['sent_to'] ?? '');
    $row['on_file'] = (string) $contact['email_address'];

    return $row;
}

/**
 * The request one of the two links belongs to.
 *
 * @param string $token
 * @return array|null pg_membership_activation_read()
 */
function pg_membership_activation_by_token($token)
{
    if (((string) $token === '') || !pg_membership_activation_ready()) {
        return null;
    }

    $hash = hash('sha256', (string) $token);

    return pg_membership_activation_read(db_item(
        "SELECT * FROM membership_activations WHERE token_hash = '" . $hash . "' OR refuse_hash = '" . $hash . "' LIMIT 1"));
}

/**
 * The account that waits for staff on this contact.
 *
 * @param int $contact_id
 * @return array|null pg_membership_activation_read() with the account's
 *                    account_name and account_email
 */
function pg_membership_activation_waiting($contact_id)
{
    if (!pg_membership_activation_ready()) {
        return null;
    }

    pg_membership_activation_follow();

    $row = pg_membership_activation_read(db_item(
        "SELECT * FROM membership_activations WHERE (contact_id = '" . (int) $contact_id . "') AND (user_id > 0) LIMIT 1"));

    if ($row === null) {
        return null;
    }

    $account = db_item("SELECT user_username, user_email FROM user WHERE user_id = '" . $row['user_id'] . "'");

    if (!is_array($account) || !$account) {
        pg_membership_activation_forget($row['id']);

        return null;
    }

    return $row + array('account_name' => (string) $account['user_username'], 'account_email' => (string) $account['user_email']);
}

/**
 * Spends both links of a request. Of two presses at once only one gets true.
 *
 * @param array  $row
 * @param string $token
 * @return bool
 */
function pg_membership_activation_claim(array $row, $token)
{
    $hash = hash('sha256', (string) $token);
    $result = db_q(
        "UPDATE membership_activations SET token_hash = NULL, refuse_hash = NULL
        WHERE (id = ?) AND (user_id = 0) AND (expires_at > ?) AND ((token_hash = ?) OR (refuse_hash = ?))",
        array($row['id'], time(), $hash, $hash));

    return ($result !== false) && (mysqli_affected_rows(db::$con) === 1);
}

/**
 * Makes a claimed request wait for staff, with the account it opened.
 *
 * @param int $id
 * @param int $user_id
 * @return void
 */
function pg_membership_activation_wait($id, $user_id)
{
    db_q("UPDATE membership_activations SET user_id = ? WHERE id = ?", array((int) $user_id, (int) $id));
}

/**
 * @param int $id
 * @return void
 */
function pg_membership_activation_forget($id)
{
    db_q("DELETE FROM membership_activations WHERE id = ?", array((int) $id));
}

/*
 * The request.
 */

/**
 * The contact a member number and a surname name together, without an
 * account; of several the one that has the typed address.
 *
 * @param string $number
 * @param string $last_name
 * @param string $email
 * @return array|null id, email_address
 */
function pg_membership_activation_contact($number, $last_name, $email)
{
    if ((trim($number) === '') || (trim($last_name) === '')) {
        return null;
    }

    $contact = db_item(
        "SELECT contacts.id, contacts.email_address
        FROM contacts
        LEFT JOIN user ON user.user_contact = contacts.id
        WHERE contacts.member_id = '" . e($number) . "'
            AND contacts.last_name = '" . e($last_name) . "'
            AND user.user_id IS NULL
        ORDER BY (" . pg_email_address_sql('contacts.email_address', $email) . ") DESC, contacts.id
        LIMIT 1");

    return (is_array($contact) && $contact) ? $contact : null;
}

/**
 * The entrance page of a site's own layout without the password boxes of its
 * sign-up form: each with its label, and the element around the two when
 * nothing else stands in it. The sign-in form and any other form stay. Pure.
 *
 * @param string $html
 * @return string
 */
function pg_membership_activation_form_html($html)
{
    $changed = preg_replace_callback('/<form\b.*?<\/form>/is', function ($match) {
        $form = $match[0];

        if (preg_match('/\bname=["\']member_id["\']/i', $form) !== 1) {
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
 * What a checked entrance form leads to. The work of a request that ends
 * with the sentence is done after the answer went out, so neither the words
 * nor the time of the answer tell what matched.
 *
 * @param object     $form     the 'membership_entrance' liveform, checked
 * @param array      $opts     pg_member_activate()'s
 * @param string     $email    the typed address
 * @param array|null $provider the pending record of a provider sign-in that
 *                             vouched for that address
 * @return array pg_member_activate()'s answer
 */
function pg_membership_activation_request($form, array $opts, $email, $provider)
{
    $out = array('ok' => false, 'user_id' => 0, 'contact_id' => 0, 'sent' => false);

    if (!pg_membership_activation_ready()) {
        $form->mark_error('member_id', lang('A membership cannot be activated right now. Please try again later.'));

        return $out;
    }

    $number = (string) $form->get_field_value('member_id');
    $contact = pg_membership_activation_contact($number, (string) $form->get_field_value('last_name'), $email);
    $route = pg_membership_activation_route(pg_membership_activation_allowed($number), $contact, $email, is_array($provider));

    // The password is chosen after the link; one a site's own layout still
    // asks for here is not read.
    foreach (array('password', 'password_verify', 'password_hint') as $field) {
        $form->assign_field_value($field, '');
    }

    if ($route === 'activate') {
        return pg_member_activate_write($form, array('provider' => $provider) + $opts, (int) $contact['id'], $email) + $out;
    }

    // The provider's record is spent with the request.
    unset($_SESSION['software']['google_membership_pending']);

    if ($route !== 'none') {
        $request = array(
            'email'      => $email,
            'first_name' => (string) $form->get_field_value('first_name'),
            'username'   => (string) $form->get_field_value('username'),
            'data'       => pg_membership_activation_data($form, $opts, is_array($provider)),
        );

        register_shutdown_function('pg_membership_activation_send', $route, $contact, $request);
    }

    $form->remove();
    $form->add_notice(h(pg_membership_activation_sent_message()));

    $out['sent'] = true;

    return $out;
}

/**
 * What the form asked beside the name and the address, as the confirmation
 * needs it.
 *
 * @param object $form
 * @param array  $opts
 * @param bool   $vouched a sign-in provider vouched for the typed address
 * @return array
 */
function pg_membership_activation_data($form, array $opts, $vouched)
{
    $data = array(
        'opts'    => array_intersect_key($opts, array('contact_fields' => 1, 'contact_group_id' => 1, 'opt_in_asked' => 1, 'sms_opt_in_asked' => 1, 'kvkk_consent' => 1)),
        'opt_in'  => $form->get('opt_in') ? '1' : '0',
        'vouched' => (bool) $vouched,
    );

    if (!empty($opts['sms_opt_in_asked'])) {
        $data['opt_in_sms'] = (string) $form->get_field_value('opt_in_sms');
    }

    foreach (array('send_to', 'return_to', 'widget_id') as $name) {
        if (!empty($opts[$name])) {
            $data[$name] = $opts[$name];
        }
    }

    return $data;
}

/**
 * Lets the answer reach the visitor before the work that follows it.
 *
 * @return void
 */
function pg_membership_activation_answer_out()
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
 * Keeps the request and mails its links; runs after the answer. At most five
 * e-mails a day to one contact: past that the last request stays.
 *
 * @param string $route   'on_file' or 'typed'
 * @param array  $contact id, email_address
 * @param array  $request pg_membership_activation_save()'s
 * @return void
 */
function pg_membership_activation_send($route, array $contact, array $request)
{
    pg_membership_activation_answer_out();
    pg_membership_activation_sweep();

    $contact_id = (int) $contact['id'];

    if ((pg_membership_activation_waiting($contact_id) !== null)
        || pg_cf_throttle_take(array(array('subject' => (string) $contact_id, 'scope' => 'mactmail', 'window' => 86400, 'limit' => 5)))) {
        return;
    }

    $to = ($route === 'typed') ? trim($request['email']) : trim((string) $contact['email_address']);
    $token = pg_membership_activation_token();
    $refuse = pg_membership_activation_token();
    $request['data']['sent_to'] = pg_membership_activation_mailbox($to);

    if (!pg_membership_activation_save($contact_id, $request, $token, $refuse)) {
        return;
    }

    $site = (defined('ORGANIZATION_NAME') && (ORGANIZATION_NAME !== '')) ? ORGANIZATION_NAME : HOSTNAME_SETTING;
    $url = URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/confirm_membership.php?t=';
    $confirm_url = pg_tr_script_url($url . $token);
    $refuse_url = pg_tr_script_url($url . $refuse);
    // In the language confirm_membership.php draws in: that of the page the
    // form was sent from, otherwise the site's.
    $mail = pg_site_lang(function () use ($route, $request, $to, $site, $confirm_url, $refuse_url) {
        return pg_membership_activation_mail($route, pg_email_address_matches($request['email'], $to), $request['email'], $site, $confirm_url, $refuse_url);
    }, true);

    email(array(
        'to'                 => $to,
        'from_name'          => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $mail['subject'],
        'format'             => 'plain_text',
        'body'               => $mail['body'],
        'source'             => 'account',
        'secret'             => true,
        'queue'              => true));
}

/*
 * The links.
 */

/**
 * The password typed on the confirmation page. Marks the form.
 *
 * @param object $form     password, password_verify, password_hint
 * @param bool   $optional a member who signs in with a provider may leave it
 *                         empty
 * @return bool
 */
function pg_membership_activation_password_ok($form, $optional)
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
 * Whether the request's address belongs to an account by now.
 *
 * @param string $email
 * @return bool
 */
function pg_membership_activation_address_used($email)
{
    return (int) db_value("SELECT COUNT(*) FROM user WHERE (" . pg_email_address_sql('user_email', $email) . ") OR (" . pg_email_address_sql('user_username', $email) . ")") > 0;
}

/**
 * The confirmation: opens the account and activates the membership, or, for a
 * contact without an address on file, opens the account and lets it wait for
 * staff. The caller has checked the link and the password.
 *
 * @param array  $row   pg_membership_activation_by_token()
 * @param string $token
 * @param object $form  holds password, password_verify and password_hint
 * @return array pg_member_activate()'s answer, and waits (bool)
 */
function pg_membership_activation_confirm(array $row, $token, $form)
{
    $out = array('ok' => false, 'user_id' => 0, 'contact_id' => 0, 'waits' => false);

    if (pg_membership_activation_address_used($row['email']) || pg_email_blocked($row['email']) || !pg_membership_activation_claim($row, $token)) {
        return $out;
    }

    $data = $row['data'];
    $opts = is_array($data['opts'] ?? null) ? $data['opts'] : array();

    // The write half reads the entrance form's names.
    $form->assign_field_value('first_name', $row['first_name']);
    $form->assign_field_value('opt_in', (($data['opt_in'] ?? '') === '1') ? '1' : '');
    $form->assign_field_value('opt_in_sms', (string) ($data['opt_in_sms'] ?? ''));

    if ((string) $row['username'] !== '') {
        $form->assign_field_value('username', get_unique_username((string) $row['username']));
    }

    $opts['email_proven'] = !empty($data['vouched']) || (pg_membership_activation_mailbox($row['email']) === $row['sent_to']);

    if (trim($row['on_file']) === '') {
        $opened = pg_member_activate_write($form, $opts, 0, $row['email']);

        if ($opened['ok']) {
            pg_membership_activation_wait($row['id'], $opened['user_id']);
            pg_membership_activation_bell('membership_waits', $row['contact_id']);
        }

        return array('waits' => true) + $opened;
    }

    $activated = pg_member_activate_write($form, $opts, $row['contact_id'], $row['email']);
    pg_membership_activation_forget($row['id']);

    return $activated + $out;
}

/**
 * "This was not me": ends the request and tells staff.
 *
 * @param array  $row
 * @param string $token
 * @return bool
 */
function pg_membership_activation_refuse(array $row, $token)
{
    if (!pg_membership_activation_claim($row, $token)) {
        return false;
    }

    pg_membership_activation_forget($row['id']);
    pg_membership_activation_bell('membership_refused', $row['contact_id']);
    log_activity(pg_log_lang(array('string' => 'a membership activation was refused by e-mail (contact {var:1})', 'vars' => array($row['contact_id']))), 'UNKNOWN');

    return true;
}

/*
 * Staff.
 */

/**
 * A bell row about a contact's membership. The words are made when the row is
 * shown (pg_membership_activation_bell_display()).
 *
 * @param string $action 'membership_waits' or 'membership_refused'
 * @param int    $contact_id
 * @return void
 */
function pg_membership_activation_bell($action, $contact_id)
{
    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    if (!pg_notification_targets_available()) {
        return;
    }

    db_q("INSERT INTO notifications (action, type, title, target_user_id, reference_id, user, readed, timestamp)
        VALUES (?, 'warning', '', 0, ?, 'system', '0', UNIX_TIMESTAMP())", array((string) $action, (int) $contact_id));
}

/**
 * The words of such a row, plain text, in the reader's language.
 *
 * @param array $notification
 * @return array title, description, url
 */
function pg_membership_activation_bell_display(array $notification)
{
    $contact_id = (int) ($notification['reference_id'] ?? 0);
    $contact = db_item("SELECT first_name, last_name, company FROM contacts WHERE id = '" . $contact_id . "'");
    $name = (is_array($contact) && $contact) ? trim($contact['first_name'] . ' ' . $contact['last_name']) : '';
    $waits = (($notification['action'] ?? '') === 'membership_waits');

    return array(
        'title'       => $waits ? lang('An account waits for a membership') : lang('A membership activation was refused'),
        'description' => (($name !== '') ? $name . ' · ' : '') . ($waits
            ? lang('The contact has no e-mail address. Confirm or refuse the account on the contact.')
            : lang('The reader of the e-mail said the request was not theirs. Nothing was changed.')),
        'url'         => 'edit_contact.php?id=' . $contact_id,
    );
}

/**
 * Edit Contact's card about an account that waits, '' for none. It is a form
 * of its own, outside the contact's.
 *
 * @param int $contact_id
 * @return string HTML
 */
function pg_membership_activation_card($contact_id)
{
    $row = pg_membership_activation_waiting($contact_id);

    if ($row === null) {
        return '';
    }

    return '
                <form action="edit_contact.php" method="post" class="alert theme-warning d-flex align-items-start gap-3 mb-5">
                    ' . get_token_field() . '
                    <input type="hidden" name="id" value="' . (int) $contact_id . '">
                    <i class="bi bi-person-vcard" aria-hidden="true"></i>
                    <div class="flex-grow-1 text-break">
                        <strong>' . h(lang('An account waits for this membership')) . '</strong>
                        <div>' . h($row['account_name']) . ' · ' . h($row['account_email']) . ' · ' . h(prepare_form_data_for_output(date('Y-m-d', (int) $row['created_at']), 'date')) . '</div>
                        <div class="small">' . h(lang('It was opened with this contact\'s member number and last name, and the contact has no e-mail address. Make sure it is the member: the account then reads the orders, the addresses and the membership of this contact, and the contact takes its e-mail address.')) . '</div>
                        <div class="d-flex flex-wrap gap-2 mt-3">
                        <button type="submit" name="membership_account" value="refuse" class="pg-button pg-button-quiet pg-button-sm">' . h(lang('Refuse')) . '</button>
                        <button type="submit" name="membership_account" value="confirm" class="pg-button pg-button-fill pg-button-sm">' . h(lang('Confirm the account')) . '</button>
                        </div>
                    </div>
                </form>';
}

/**
 * What a confirmed account writes to the contact it takes: its address, and
 * what its form asked, as pg_member_activate_write() writes it.
 *
 * @param array $row pg_membership_activation_waiting()
 * @return array column => value
 */
function pg_membership_activation_contact_columns(array $row)
{
    $opts = is_array($row['data']['opts'] ?? null) ? $row['data']['opts'] : array();
    $columns = array('email_address' => $row['account_email']);

    if (trim($row['first_name']) !== '') {
        $columns['first_name'] = $row['first_name'];
    }

    return $columns
        + pg_contact_opt_in_columns(!empty($opts['opt_in_asked']), false, (string) ($row['data']['opt_in'] ?? '0'))
        + pg_member_activate_contact_fields($opts);
}

/**
 * Tells the member that staff confirmed the account.
 *
 * @param string $email      the account's address
 * @param int    $user_id    the account
 * @param int    $contact_id the contact it now has
 * @return void
 */
function pg_membership_activation_confirmed_mail($email, $user_id, $contact_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/outside_mail_language.php');

    list($subject, $body) = pg_outside_mail_lang(array('contact_id' => $contact_id, 'user_id' => $user_id, 'email' => $email), function () {
        $site = (ORGANIZATION_NAME !== '') ? ORGANIZATION_NAME : HOSTNAME_SETTING;

        return array(
            lang(array('string' => 'Your membership at {var:1}', 'vars' => array($site))),
            lang(array('string' => 'Your membership at {var:1} is confirmed and belongs to your account now.', 'vars' => array($site)))
                . "\n\n" . URL_SCHEME . HOSTNAME_SETTING . PATH . "\n");
    });

    email(array(
        'to'                 => $email,
        'from_name'          => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $subject,
        'format'             => 'plain_text',
        'body'               => $body,
        'source'             => 'account',
        'queue'              => true));
}

/**
 * Staff's answer to an account that waits. The caller has checked the
 * person's right to the contact.
 *
 * Confirmed, an account without a contact of its own takes this one, which
 * takes the account's address where it still has none; an account that has a
 * contact by now gets the member number and the end date on that one
 * (pg_membership_link_write()).
 *
 * @param int  $contact_id
 * @param bool $confirmed
 * @return string the notice, plain text
 */
function pg_membership_activation_staff($contact_id, $confirmed)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/membership_link.php');

    $contact_id = (int) $contact_id;
    $row = pg_membership_activation_waiting($contact_id);

    if ($row === null) {
        return lang('No account waits for this membership any more.');
    }

    pg_membership_activation_forget($row['id']);

    if (mysqli_affected_rows(db::$con) !== 1) {
        return lang('No account waits for this membership any more.');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/notification_records.php');
    pg_notification_delete_for_record('membership', $contact_id);

    if (!$confirmed) {
        log_activity(lang(array('string' => 'the account {var:1} was refused for the membership of contact {var:2}', 'vars' => array($row['account_name'], $contact_id))), $_SESSION['sessionusername'] ?? '');

        return lang('The account was refused. It stays open without this membership.');
    }

    $contact = db_item("SELECT member_id, expiration_date FROM contacts WHERE id = '" . $contact_id . "'");
    $account = pg_membership_link_account($row['user_id']);
    $own = ($account['contact_id'] > 0);

    if (!$own && (trim($row['on_file']) === '')) {
        $columns = pg_membership_activation_contact_columns($row);
        $before = pg_audit_fetch('contacts', $contact_id);
        db_q("UPDATE contacts SET " . implode(' = ?, ', array_keys($columns)) . " = ?, timestamp = UNIX_TIMESTAMP() WHERE id = ?", array_merge(array_values($columns), array($contact_id)));
        pg_audit_record('update', 'contacts', $contact_id, $before);
        pg_contact_left_behind(array($contact_id => $before));
    }

    pg_membership_link_write($row['user_id'], array(
        'result'          => $own ? 'link' : 'take',
        'contact_id'      => $own ? $account['contact_id'] : $contact_id,
        'member_id'       => trim((string) $contact['member_id']),
        'expiration_date' => $own ? pg_membership_link_end($account['member_id'], $account['expiration_date'], $contact['expiration_date']) : $contact['expiration_date'],
    ));

    pg_membership_activation_confirmed_mail($row['account_email'], $row['user_id'], $own ? $account['contact_id'] : $contact_id);

    log_activity(lang(array('string' => 'the account {var:1} was confirmed for the membership of contact {var:2}', 'vars' => array($row['account_name'], $contact_id))), $_SESSION['sessionusername'] ?? '');

    return lang('The account now holds this membership.');
}

/**
 * Where a visitor goes once the membership is active, and the welcome e-mail:
 * the designed page's next page, else that page with its notice, else the
 * membership confirmation screen.
 *
 * @param array  $activated pg_member_activate()'s answer
 * @param object $form      the 'membership_entrance' liveform, for the notice
 * @param array  $page      send_to, return_to, widget_id
 * @return string root-relative address
 */
function pg_membership_activation_done(array $activated, $form, array $page)
{
    $send_to = (string) ($page['send_to'] ?? '');
    $return_to = (string) ($page['return_to'] ?? '');
    $widget_id = (int) ($page['widget_id'] ?? 0);

    pg_account_email_send_welcome($activated['user_id'], 'membership', ($return_to !== '') ? $widget_id : 0);

    if ($return_to === '') {
        return PATH . SOFTWARE_DIRECTORY . '/membership_confirmation.php' . (($send_to !== '') ? '?send_to=' . urlencode($send_to) : '');
    }

    // A page that refused the visitor is followed only when the account may
    // open it now.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');
    $done_url = pg_safe_redirect_path(pg_sign_in_landing($send_to, $activated['user_id']), '/__none__');

    if ($done_url !== '/__none__') {
        return $done_url;
    }

    $contact = db_item("SELECT member_id, expiration_date FROM contacts WHERE id = '" . (int) $activated['contact_id'] . "'");
    $form->add_notice(pg_membership_activated_notice(
        pg_member_widget_cfg($widget_id, 'membership'),
        $contact['member_id'] ?? '',
        $contact['expiration_date'] ?? '',
        date('Y-m-d')));

    return $return_to;
}
