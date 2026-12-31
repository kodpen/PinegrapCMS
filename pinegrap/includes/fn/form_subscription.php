<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Double opt-in for custom forms that add the sender to a contact group.
 *
 * With custom_form_pages.double_opt_in on (2026.11.0, 11.0.27) a submission
 * keeps the contact but not the form's group: the contact's own address gets a
 * signed link, and only a press of the button on confirm_subscription.php adds
 * the contact to the group. The link carries contact, group and issue time and
 * an HMAC over them and the contact's address under ENCRYPTION_KEY, so nothing
 * is stored for it; a changed address or key makes every open link invalid.
 * consent_log keeps a pending row for each confirmation mail and a granted row
 * for each confirmation, both with purpose "group:<id>".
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
 * How long a confirmation link is accepted, in seconds: seven days.
 *
 * @return int
 */
function pg_fs_ttl()
{
    return 604800;
}

/**
 * The signature of a confirmation link. Its own prefix keeps it apart from any
 * other HMAC made with the same key (the person token, the set password link).
 *
 * @param mixed  $contact_id
 * @param mixed  $group_id   0 for the yes to marketing e-mail alone
 * @param mixed  $email      the contact's address, normalised here
 * @param mixed  $issued_at  Unix time the link was made
 * @param string $key
 * @return string  64 hex characters, '' when any part is missing
 */
function pg_fs_token($contact_id, $group_id, $email, $issued_at, $key)
{
    $contact_id = (int) $contact_id;
    $group_id = (int) $group_id;
    $issued_at = (int) $issued_at;
    $key = (string) $key;
    $email = pg_privacy_normalize_email($email);

    if (($contact_id <= 0) || ($group_id < 0) || ($issued_at <= 0) || ($email === '') || ($key === '')) {
        return '';
    }

    return hash_hmac('sha256', 'subscribe-confirm:' . $contact_id . ':' . $group_id . ':' . $issued_at . ':' . $email, $key);
}

/**
 * The query string of a confirmation link, without the leading "?".
 *
 * @param int    $contact_id
 * @param int    $group_id
 * @param int    $issued_at
 * @param string $signature
 * @param string $separator  '&amp;' when the link is written into HTML
 * @return string
 */
function pg_fs_query($contact_id, $group_id, $issued_at, $signature, $separator = '&')
{
    return 'c=' . (int) $contact_id
        . $separator . 'g=' . (int) $group_id
        . $separator . 't=' . (int) $issued_at
        . $separator . 's=' . rawurlencode((string) $signature);
}

/**
 * Reads a confirmation link's values from the request ($_GET or $_POST).
 * Contact, group and time are plain positive whole numbers written as such
 * (no sign, no leading zero, no spaces) that fit this PHP's integer, and the
 * group may be 0 (a link for the yes to marketing e-mail alone); the
 * signature is 64 lower-case hex characters. Anything else is no link.
 *
 * @param mixed $source
 * @return array|null  c, g, t (int) and s (string)
 */
function pg_fs_parse($source)
{
    if (!is_array($source)) {
        return null;
    }

    $parsed = array();

    foreach (array('c', 'g', 't') as $name) {
        $value = isset($source[$name]) ? $source[$name] : null;

        if (!is_string($value) || (preg_match(($name === 'g') ? '/^(0|[1-9][0-9]{0,9})$/' : '/^[1-9][0-9]{0,9}$/', $value) !== 1) || ((string) (int) $value !== $value)) {
            return null;
        }

        $parsed[$name] = (int) $value;
    }

    $signature = isset($source['s']) ? $source['s'] : null;

    if (!is_string($signature) || (preg_match('/^[0-9a-f]{64}$/', $signature) !== 1)) {
        return null;
    }

    $parsed['s'] = $signature;

    return $parsed;
}

/**
 * What a confirmation link can do now.
 *
 * invalid: not parsed, no expected signature (no key, the contact or its
 *          address is gone), a signature that does not match, or issued more
 *          than five minutes ahead of this clock;
 * member:  the contact is subscribed already (a second click), see
 *          pg_fs_subscribed();
 * expired: older than pg_fs_ttl(), or the person refused since it was made;
 * confirm: the button may add the contact to the group.
 *
 * @param array|null $parsed    pg_fs_parse()
 * @param mixed      $expected  pg_fs_token() for the parsed values and the
 *                              contact's current address
 * @param int        $now
 * @param bool       $is_member
 * @param bool       $refused_since  pg_fs_refused_since() the link was made
 * @return string
 */
function pg_fs_link_state($parsed, $expected, $now, $is_member, $refused_since = false)
{
    if (
        !is_array($parsed)
        || !isset($parsed['s'], $parsed['t'])
        || !is_string($expected)
        || ($expected === '')
        || !hash_equals($expected, (string) $parsed['s'])
        || ((int) $parsed['t'] > (int) $now + 300)
    ) {
        return 'invalid';
    }

    if ($is_member) {
        return 'member';
    }

    if ($refused_since || ((int) $now > (int) $parsed['t'] + pg_fs_ttl())) {
        return 'expired';
    }

    return 'confirm';
}

/**
 * Whether a contact counts as subscribed to a group: in it, and not opted out
 * of it. Leaving a subscription group on the e-mail preferences screen keeps
 * the group row and writes opt_in = 0, so such a contact may confirm again;
 * no opt_in row is how every other membership looks. A contact with every
 * e-mail turned off gets no mail of the group, so it may confirm again too.
 *
 * @param bool  $in_group        a contacts_contact_groups_xref row exists
 * @param mixed $group_opt_in    opt_in.opt_in, null when there is no row
 * @param bool  $global_opt_out  pg_fs_global_opt_out()
 * @return bool
 */
function pg_fs_subscribed($in_group, $group_opt_in, $global_opt_out = false)
{
    return $in_group && !$global_opt_out && (($group_opt_in === null) || ((int) $group_opt_in === 1));
}

/**
 * Whether a submission leaves the form's group out until the confirmation:
 * the form asks for it, names a group, and the contact is not subscribed to
 * it already (pg_fs_subscribed()).
 *
 * @param mixed $double_opt_in
 * @param mixed $group_id
 * @param bool  $is_member
 * @return bool
 */
function pg_fs_hold_group($double_opt_in, $group_id, $is_member)
{
    return ((int) $double_opt_in === 1) && ((int) $group_id > 0) && !$is_member;
}

/**
 * Whether what a form's opt-in field holds is left out of the send, because
 * the form asks for confirmation by e-mail: a yes is written by the press on
 * the mailed link, and a field the visitor did not see is no answer. A no the
 * visitor gave is written at once, and so is what staff filled in. Pure.
 *
 * @param mixed $double_opt_in
 * @param mixed $group_id  the form's own group, also when this submission is
 *                         not given it
 * @param bool  $asked     the visitor saw the field
 * @param bool  $yes       its value is a yes
 * @param bool  $by_staff  staff filled the field in
 * @return bool
 */
function pg_fs_opt_in_waits($double_opt_in, $group_id, $asked, $yes, $by_staff)
{
    return ((int) $double_opt_in === 1) && ((int) $group_id > 0) && !$by_staff && (!$asked || $yes);
}

/**
 * Whether the person refused marketing e-mail, or the group's, after a
 * moment, as the consent log has it. The newest answer of each counts, so one
 * taken back since is none. A refusal given elsewhere for the address counts
 * when the address was proven.
 *
 * @param int    $contact_id
 * @param int    $group_id
 * @param string $email  the contact's address
 * @param int    $since  Unix time
 * @return bool
 */
function pg_fs_refused_since($contact_id, $group_id, $email, $since)
{
    if (((int) $contact_id <= 0) || !pg_consent_log_ready()) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_answers_unproven.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');
    $marked = pg_person_marks_sql($email);
    $last = array();

    foreach ((array) db_items(
        "SELECT purpose, status, contact_id, user_id, source
        FROM consent_log
        WHERE
            ((contact_id = '" . (int) $contact_id . "')" . (($marked !== '') ? " OR (" . $marked . ")" : '') . ")
            AND (channel = 'email')
            AND (purpose IN ('marketing', 'group:" . (int) $group_id . "'))
            AND (status IN ('granted', 'refused'))
            AND (created_at > '" . (int) $since . "')
        ORDER BY created_at, id") as $row) {
        if (($row['status'] !== 'refused') || pg_email_refusal_counts($row, $contact_id, $email)) {
            $last[$row['purpose']] = $row['status'];
        }
    }

    return in_array('refused', $last, true);
}

/**
 * Whether the confirmation link of a held group is mailed. A form that asks
 * the e-mail question itself and got a no has its answer: the group stays
 * out, and nobody is asked again by mail. Pure.
 *
 * @param bool $held     pg_fs_hold_group(), or the group is joined another
 *                       way and the yes to its e-mail still waits
 * @param bool $asked    the visitor was asked the opt_in question
 * @param bool $opted_in the visitor's yes, or the contact's general opt-in
 *                       after the submission
 * @return bool
 */
function pg_fs_ask_by_mail($held, $asked, $opted_in)
{
    return $held && (!$asked || $opted_in);
}

/**
 * Whether the link is mailed for the yes to marketing e-mail alone: the form
 * asks for confirmation, this submission gets no group of it (a quiz that was
 * not passed), and the visitor's yes waits while the contact's e-mail is off.
 * Pure.
 *
 * @param mixed $double_opt_in
 * @param mixed $group_id      the group this submission is given
 * @param bool  $waits         the visitor's yes waits (pg_fs_opt_in_waits())
 * @param bool  $address_over  the address has used up its day
 * @param bool  $email_off     pg_fs_global_opt_out()
 * @return bool
 */
function pg_fs_ask_yes_alone($double_opt_in, $group_id, $waits, $address_over, $email_off)
{
    return ((int) $double_opt_in === 1) && ((int) $group_id === 0) && $waits && !$address_over && $email_off;
}

/**
 * What a confirmation link asks for, as the consent log names it. Pure.
 *
 * @param int $group_id 0 for the yes to marketing e-mail alone
 * @return string
 */
function pg_fs_purpose($group_id)
{
    return ((int) $group_id > 0) ? 'group:' . (int) $group_id : 'marketing';
}

/**
 * Whether a single opt-in form submission subscribes the contact to the form's
 * group again: the form does not ask for confirmation, names a group, the
 * contact is the signed-in visitor's own (not one filled in for somebody
 * else), and its opt_in row for the group says 0 (left on the e-mail
 * preferences screen). Joining the group alone would keep that 0, so nothing
 * would be sent. A missing row or a row of 1 needs no write.
 *
 * @param mixed $double_opt_in
 * @param mixed $group_id
 * @param bool  $own_contact   signed in, and the contact is the visitor's
 * @param mixed $group_opt_in  opt_in.opt_in, null when there is no row
 * @return bool
 */
function pg_fs_resubscribe($double_opt_in, $group_id, $own_contact, $group_opt_in)
{
    return ((int) $double_opt_in !== 1)
        && ((int) $group_id > 0)
        && $own_contact
        && ($group_opt_in !== null) && ($group_opt_in !== '')
        && ((int) $group_opt_in === 0);
}

/**
 * Whether a sign-up through a form is the person's yes to marketing e-mail,
 * as a list ticked on the E-mail Preferences page is
 * (pg_email_preferences_answer()): the form's group is a mailing list and the
 * contact is the signed-in visitor's own. A form that asks the opt-in
 * question itself has its answer there, and that one stands.
 *
 * @param bool $mailing_list the form's group has e-mail subscription on
 * @param bool $own_contact  signed in, and the contact is the visitor's
 * @param bool $asked        a field bound to opt_in was on the form
 * @return bool
 */
function pg_fs_sign_up_opts_in($mailing_list, $own_contact, $asked)
{
    if (!$mailing_list || !$own_contact || $asked) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_preference_lists.php');

    $answer = pg_email_preferences_answer(
        array('drawn' => false, 'shown' => false, 'ticked' => false),
        array(array('shown' => false, 'ticked' => true)));

    return $answer['opt_in'] === '1';
}

/**
 * Switches a contact's general opt-in on for a sign-up to a list, with its
 * consent_log row. A contact that has it on already is not written. A bounce
 * or complaint block stays: source form lifts none. A failed write is logged
 * and does not end the request.
 *
 * @param int $contact_id
 * @param int $user_id the signed-in visitor, 0 for none
 * @return bool  false when the write failed
 */
function pg_fs_opt_in_write($contact_id, $user_id = 0)
{
    $contact_id = (int) $contact_id;

    if (!pg_fs_global_opt_out($contact_id)) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_unasked.php');

    $audit_before = pg_audit_fetch('contacts', $contact_id);

    if (db_q("UPDATE contacts SET opt_in = '1'" . pg_contact_answered_sql() . ", timestamp = UNIX_TIMESTAMP() WHERE id = ?", array((string) $contact_id)) === false) {
        error_log('Pinegrap: opt-in of a list sign-up failed: ' . mysqli_error(db::$con));
        return false;
    }

    pg_audit_site_record('update', 'contacts', $contact_id, $audit_before);

    pg_consent_log_answers(
        array('email' => pg_fs_contact_email($contact_id), 'user_id' => (int) $user_id, 'contact_id' => $contact_id),
        array('email:marketing' => true),
        'form');

    return true;
}

/**
 * The statements that set a contact's opt_in row for a group to 1: an update,
 * and an insert that checks and writes together, so two requests at once
 * leave one row. Only the group's row; contacts.opt_in is pg_fs_opt_in_write()'s.
 *
 * @param int $contact_id
 * @param int $group_id
 * @return string[]  empty without a contact or a group
 */
function pg_fs_group_opt_in_writes($contact_id, $group_id)
{
    $contact_id = (int) $contact_id;
    $group_id = (int) $group_id;

    if (($contact_id <= 0) || ($group_id <= 0)) {
        return array();
    }

    $where = "(contact_id = '" . $contact_id . "') AND (contact_group_id = '" . $group_id . "')";

    return array(
        "UPDATE opt_in SET opt_in = '1' WHERE " . $where,
        "INSERT INTO opt_in (contact_id, contact_group_id, opt_in)
        SELECT '" . $contact_id . "', '" . $group_id . "', '1' FROM DUAL
        WHERE NOT EXISTS (SELECT 1 FROM opt_in WHERE " . $where . ")",
    );
}

/**
 * The consent_log row of a yes to a group given on a form: a confirmed
 * double opt-in, or a single opt-in sign-up again.
 *
 * @param int    $contact_id
 * @param int    $group_id
 * @param string $email
 * @return array  the event pg_consent_log_record() takes
 */
function pg_fs_granted_event($contact_id, $group_id, $email)
{
    return array(
        'channel'    => 'email',
        'purpose'    => 'group:' . (int) $group_id,
        'status'     => 'granted',
        'source'     => 'form',
        'email'      => (string) $email,
        'contact_id' => (int) $contact_id,
    );
}

/**
 * Whether another confirmation mail may go to an address for a group: one a
 * day, so a form submitted again and again with somebody else's address does
 * not fill their mailbox.
 *
 * @param mixed $last_pending_at  the newest pending row's time, 0 or null for none
 * @param int   $now
 * @return bool
 */
function pg_fs_resend_allowed($last_pending_at, $now)
{
    $last_pending_at = (int) $last_pending_at;

    return ($last_pending_at <= 0) || (((int) $now - $last_pending_at) >= 86400);
}

/**
 * The confirmation link of a submitted form, kept for this request so the
 * submitter's own e-mail can carry it. Read with one argument, set with two.
 *
 * The link is signed for the contact's own address. The submitter mail goes
 * to $submitter_email_address in custom_form.php, which can be another
 * address: the signed-in user's when the form has no contact e-mail field, or
 * an e-mail field not bound to the contact. A caller puts this link into that
 * mail only when that address, normalised, equals pg_fs_contact_email() for
 * the contact; otherwise the link would reach someone other than the owner of
 * the address and the confirmation would mean nothing.
 *
 * @param int         $form_id
 * @param string|null $url
 * @return string  '' when the submission holds no group back
 */
function pg_fs_pending_url($form_id, $url = null)
{
    static $urls = array();

    $form_id = (int) $form_id;

    if ($url !== null) {
        $urls[$form_id] = (string) $url;
    }

    return isset($urls[$form_id]) ? $urls[$form_id] : '';
}

/**
 * Whether the 11.0.27 column is there. Every read and write of the switch
 * waits for it: files land before the upgrade runs.
 *
 * @return bool
 */
function pg_fs_ready()
{
    return pg_schema_has('custom_form_pages', 'double_opt_in');
}

/**
 * The site's signing key.
 *
 * @return string
 */
function pg_fs_key()
{
    return pg_encryption_key_own();
}

/**
 * A contact's own address, as it is now.
 *
 * @param int $contact_id
 * @return string  '' for no contact or no address
 */
function pg_fs_contact_email($contact_id)
{
    $contact_id = (int) $contact_id;

    if ($contact_id <= 0) {
        return '';
    }

    return trim((string) db_value("SELECT email_address FROM contacts WHERE id = '" . $contact_id . "'"));
}

/**
 * Whether a contact is subscribed to a contact group (pg_fs_subscribed()), or
 * to marketing e-mail when no group is named.
 *
 * @param int $contact_id
 * @param int $group_id
 * @return bool
 */
function pg_fs_is_member($contact_id, $group_id)
{
    $contact_id = (int) $contact_id;
    $group_id = (int) $group_id;

    if ($group_id === 0) {
        return !pg_fs_global_opt_out($contact_id);
    }

    $in_group = (int) db_value(
        "SELECT COUNT(*)
        FROM contacts_contact_groups_xref
        WHERE
            (contact_id = '" . $contact_id . "')
            AND (contact_group_id = '" . $group_id . "')") > 0;

    if (!$in_group) {
        return false;
    }

    return pg_fs_subscribed(true, pg_fs_group_opt_in($contact_id, $group_id), pg_fs_global_opt_out($contact_id));
}

/**
 * A contact's opt_in row for a group: '0', '1', or null when there is none.
 *
 * @param int $contact_id
 * @param int $group_id
 * @return string|null
 */
function pg_fs_group_opt_in($contact_id, $group_id)
{
    $opt_in = db_value(
        "SELECT MIN(opt_in)
        FROM opt_in
        WHERE
            (contact_id = '" . (int) $contact_id . "')
            AND (contact_group_id = '" . (int) $group_id . "')");

    return (($opt_in === '') || ($opt_in === null) || ($opt_in === false)) ? null : (string) $opt_in;
}

/**
 * Whether a contact has turned off every e-mail from the site
 * (contacts.opt_in = 0, "unsubscribe from all" on the e-mail preferences
 * screen). Campaigns skip such a contact in every group.
 *
 * @param int $contact_id
 * @return bool
 */
function pg_fs_global_opt_out($contact_id)
{
    return (string) db_value("SELECT opt_in FROM contacts WHERE id = '" . (int) $contact_id . "'") === '0';
}

/**
 * A contact group's row: its name, and whether people manage it themselves on
 * the e-mail preferences screen (only then is its name shown to them).
 *
 * @param int $group_id
 * @return array|null  id, name, email_subscription
 */
function pg_fs_group($group_id)
{
    $group_id = (int) $group_id;

    if ($group_id <= 0) {
        return null;
    }

    $row = db_item("SELECT id, name, email_subscription FROM contact_groups WHERE id = '" . $group_id . "'");

    return is_array($row) ? $row : null;
}

/**
 * The confirmation link for a contact and a group, made now.
 *
 * @param int    $contact_id
 * @param int    $group_id
 * @param string $email  the contact's address
 * @return string  '' without a key or an address
 */
function pg_fs_confirm_url($contact_id, $group_id, $email)
{
    $issued_at = time();
    $token = pg_fs_token($contact_id, $group_id, $email, $issued_at, pg_fs_key());

    if ($token === '') {
        return '';
    }

    return pg_tr_script_url(URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/confirm_subscription.php?' . pg_fs_query($contact_id, $group_id, $issued_at, $token));
}

/**
 * When the newest confirmation mail went to an address for a group.
 *
 * @param string $email
 * @param int    $group_id
 * @return int  0 for none
 */
function pg_fs_last_pending($email, $group_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');
    $marked = pg_person_marks_sql($email);

    if (($marked === '') || !pg_consent_log_ready()) {
        return 0;
    }

    return (int) db_value(
        "SELECT MAX(created_at)
        FROM consent_log
        WHERE
            (" . $marked . ")
            AND (channel = 'email')
            AND (purpose = '" . pg_fs_purpose($group_id) . "')
            AND (status = 'pending')
            AND (source <> 'account_unproven')");
}

/**
 * Mails the confirmation link. Plain text, queued, and kept out of the failure
 * log like any other mail that carries a working link. $resend_ref is what a
 * mail that did not leave is found by again (pg_mail_refused_again()).
 *
 * @param string     $email
 * @param string     $url
 * @param array|null $group  pg_fs_group()
 * @param string     $resend_ref  pg_fs_resend_ref()
 * @param int        $form_id  the submission it is for: it leaves the queue
 *                             with it (pg_submitted_form_mails_drop())
 * @param int        $contact_id  whose address it is: the e-mail and the page
 *                                its link opens are in their language
 * @return bool
 */
function pg_fs_send_confirmation($email, $url, $group, $resend_ref = '', $form_id = 0, $contact_id = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/outside_mail_language.php');

    $site = (defined('ORGANIZATION_NAME') && (ORGANIZATION_NAME !== '')) ? ORGANIZATION_NAME : HOSTNAME_SETTING;

    list($subject, $body) = pg_outside_mail_lang(array('contact_id' => (int) $contact_id, 'email' => $email, 'language' => pg_tr_language()), function () use ($email, $url, $group, $site) {
        if (is_array($group) && ((int) $group['email_subscription'] === 1) && ((string) $group['name'] !== '')) {
            $intro = lang(array(
                'string' => 'Someone, probably you, asked to add {var:1} to the "{var:2}" mailing list of {var:3}.',
                'vars'   => array($email, pg_tr_text((string) $group['name']), $site)));
        } else {
            $intro = lang(array(
                'string' => 'Someone, probably you, asked to add {var:1} to a mailing list of {var:2}.',
                'vars'   => array($email, $site)));
        }

        // A link made on a page in the site's own language names none.
        if (pg_auto_campaign_translated() && (strpos($url, 'pg_lang=') === false)) {
            $url = pg_tr_script_url($url, pg_tr_language());
        }

        return array(
            lang('Confirm your subscription'),
            $intro . "\n\n"
                . lang('To confirm, open the link below and press the button on the page:') . "\n"
                . $url . "\n\n"
                . lang('If you did not ask for this, you can ignore this e-mail: nothing changes without your confirmation, and the link stops working after seven days.') . "\n",
        );
    });

    return (bool) email(array(
        'to'                 => $email,
        'from_name'          => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $subject,
        'format'             => 'plain_text',
        'body'               => $body,
        'secret'             => true,
        'queue'              => true,
        'resend_ref'         => (string) $resend_ref,
    ) + (((int) $form_id > 0) ? array('source' => 'form:' . (int) $form_id) : array()));
}

/**
 * The name a group's confirmation mail carries in the mail queue; with the
 * recipient it names the one mail the daily limit is about.
 *
 * @param int $group_id
 * @return string
 */
function pg_fs_resend_ref($group_id)
{
    return 'group-confirmation:' . (int) $group_id;
}

/**
 * A submission whose form's group was held back: makes the confirmation link,
 * keeps it for the submitter's mail and, at most once a day per address and
 * group, records the request as pending and mails it.
 *
 * The link goes to the contact's own address, never to an address typed into
 * another field. A contact without one cannot confirm; the group stays out
 * and the reason is logged. The pending row is written before the mail and is
 * what the daily limit reads, so a row that cannot be written sends no mail.
 * A mail the server refused is kept by the mail queue; asked for again within
 * the day, that same mail is tried again, so one that never left does not use
 * up the day and the address still gets one.
 *
 * @param int $form_id
 * @param int $contact_id
 * @param int $group_id
 * @param bool $by_staff  staff ask for it later: the request's address and
 *                        browser are theirs, so the row names none
 * @return string  the link, '' when none could be made
 */
function pg_fs_hold_submission($form_id, $contact_id, $group_id, $by_staff = false)
{
    if (pg_contact_since_of('forms', $form_id, $contact_id) !== (int) $contact_id) {
        log_activity(pg_log_lang(array(
            'string' => 'No confirmation e-mail was sent for form submission {var:1}: it belongs to an earlier holder of its contact number.',
            'vars'   => array((string) (int) $form_id))));
        return '';
    }

    $email = pg_fs_contact_email($contact_id);

    if (pg_privacy_normalize_email($email) === '') {
        log_activity(((int) $group_id === 0) ? pg_log_lang('The yes to marketing e-mail given on a form was not confirmed: the contact has no e-mail address.') : pg_log_lang(array(
            'string' => 'A form submission was not added to contact group {var:1}: the form asks for confirmation by e-mail and the contact has no e-mail address.',
            'vars'   => array((string) (int) $group_id))));
        return '';
    }

    $url = pg_fs_confirm_url($contact_id, $group_id, $email);

    if ($url === '') {
        log_activity(((int) $group_id === 0) ? pg_log_lang('The yes to marketing e-mail given on a form was not confirmed: the site has no encryption key to sign the link with.') : pg_log_lang(array(
            'string' => 'A form submission was not added to contact group {var:1}: the form asks for confirmation by e-mail and the site has no encryption key to sign the link with.',
            'vars'   => array((string) (int) $group_id))));
        return '';
    }

    pg_fs_pending_url($form_id, $url);

    $last_pending_at = pg_fs_last_pending($email, $group_id);

    // A refusal ended the link mailed before it, so this send mails a new one.
    if (!pg_fs_resend_allowed($last_pending_at, time()) && !pg_fs_refused_since($contact_id, $group_id, $email, $last_pending_at)) {
        pg_mail_refused_again($email, pg_fs_resend_ref($group_id), $last_pending_at);

        return $url;
    }

    $pending_id = pg_consent_log_record(array(
        'channel'    => 'email',
        'purpose'    => pg_fs_purpose($group_id),
        'status'     => 'pending',
        'source'     => 'form',
        'email'      => $email,
        'contact_id' => (int) $contact_id,
    ) + ($by_staff ? array('ip' => '', 'user_agent' => '') : array()));

    if ($pending_id <= 0) {
        log_activity(((int) $group_id === 0) ? pg_log_lang('No confirmation e-mail was sent for the yes to marketing e-mail given on a form: the request could not be recorded in the consent log, which limits these e-mails to one a day.') : pg_log_lang(array(
            'string' => 'No confirmation e-mail was sent for contact group {var:1}: the request could not be recorded in the consent log, which limits these e-mails to one a day.',
            'vars'   => array((string) (int) $group_id))));
        return $url;
    }

    pg_fs_send_confirmation($email, $url, pg_fs_group($group_id), pg_fs_resend_ref($group_id), (int) $form_id, (int) $contact_id);

    return $url;
}

/**
 * The contacts a confirmation put into the group, as
 * pg_announce_contact_group_members() takes them: the contact when its
 * membership insert wrote a row, none when it was there already (a second
 * press), the write failed or there was no insert.
 *
 * @param int $contact_id
 * @param int $inserted_rows  mysqli_affected_rows() of the membership insert
 * @return int[]
 */
function pg_fs_confirm_joined($contact_id, $inserted_rows)
{
    $contact_id = (int) $contact_id;

    return (($contact_id > 0) && ((int) $inserted_rows === 1)) ? array($contact_id) : array();
}

/**
 * The confirmation: adds the contact to the group, opts it in to the group,
 * and records the consent with this request's address and browser.
 *
 * The press is the person's own yes to marketing e-mail: a contact whose
 * general opt-in (contacts.opt_in) is off has it switched on, as a campaign
 * goes only to contacts opted in to both. The other groups' rows stay as
 * they are. A link without a group (0) writes that yes alone.
 *
 * When the press switched the e-mail on, the commercial "joined a group" mail
 * of an account or a membership the same form gave, left out at the send, is
 * made now, unless the form's own group brought one
 * (pg_form_join_mail_make_up()). The commercial "custom form submitted" mail
 * the send left out is made once the press has its answer
 * (pg_form_submitted_mail_make_up()).
 *
 * Each write is one statement that checks and writes together, so two
 * presses at once leave one group row and one opt_in row. A failed write
 * returns false instead of ending the request.
 *
 * @param int    $contact_id
 * @param int    $group_id
 * @param string $email  the address the link was signed for
 * @return bool  false when a write failed
 */
function pg_fs_confirm($contact_id, $group_id, $email)
{
    $contact_id = (int) $contact_id;
    $group_id = (int) $group_id;

    if (($contact_id <= 0) || ($group_id < 0)) {
        return false;
    }

    $email_was_off = pg_fs_global_opt_out($contact_id);
    $where = "(contact_id = '" . $contact_id . "') AND (contact_group_id = '" . $group_id . "')";

    // A group filled by rules takes the confirmed choice (opt_in) but no
    // membership row: its rules decide who is in it.
    $member_write = (($group_id === 0) || pg_audience_group_is_dynamic($group_id)) ? array() : array(
        "INSERT INTO contacts_contact_groups_xref (contact_id, contact_group_id)
        SELECT '" . $contact_id . "', '" . $group_id . "' FROM DUAL
        WHERE NOT EXISTS (SELECT 1 FROM contacts_contact_groups_xref WHERE " . $where . ")",
    );

    $writes = array_merge($member_write, pg_fs_group_opt_in_writes($contact_id, $group_id), array(
        "UPDATE contacts SET timestamp = UNIX_TIMESTAMP() WHERE id = '" . $contact_id . "'",
    ));


    $joined = array();

    foreach ($writes as $index => $query) {
        // Not db(): a failed query there ends the request with an error page.
        if (@mysqli_query(db::$con, $query) === false) {
            error_log('Pinegrap: subscription confirmation failed: ' . mysqli_error(db::$con));
            return false;
        }

        if ($member_write && ($index === 0)) {
            $joined = pg_fs_confirm_joined($contact_id, mysqli_affected_rows(db::$con));
        }
    }

    // Written before the join is announced: a commercial "joined a group"
    // mail goes only to a contact that is opted in by then.
    $opted_in = pg_fs_opt_in_write($contact_id);

    // The same seam every other door announces through, so a "joined a group"
    // campaign profile or flow starts for a confirmed sign-up too. The row is
    // new only once, so it is announced whether or not the opt-in was written.
    if ($joined && function_exists('pg_announce_contact_group_members')) {
        pg_announce_contact_group_members($group_id, $joined);
    }

    // When it failed the contact still counts as not subscribed, so the
    // button can be pressed again.
    if (!$opted_in) {
        return false;
    }

    // pg_fs_opt_in_write() logged the yes of a link without a group.
    if ($group_id > 0) {
        pg_consent_log_record(pg_fs_granted_event($contact_id, $group_id, $email));
    }

    if ($email_was_off) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_join_mail.php');
        pg_form_join_mail_make_up($contact_id, $group_id, (bool) $joined);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_submitted_mail.php');
    pg_form_submitted_mail_later($contact_id, $group_id);

    // The signed link proves the mailbox is the person's: a bounce or
    // complaint block on it lifts.
    if (function_exists('pg_mail_bounce_clear')) {
        pg_mail_bounce_clear($email);
    }

    log_activity(($group_id > 0) ? pg_log_lang(array(
        'string' => '{var:1} confirmed the subscription to contact group {var:2}.',
        'vars'   => array((string) $email, (string) $group_id))) : pg_log_lang(array(
        'string' => '{var:1} confirmed the yes to marketing e-mail.',
        'vars'   => array((string) $email))), 'UNKNOWN');

    return true;
}

/**
 * A single opt-in form sign-up of a signed-in visitor who had left the form's
 * group (pg_fs_resubscribe()): sets the group's opt_in row to 1 and records
 * the consent, as pg_fs_confirm() does. The general opt-in is written beside
 * it (pg_fs_opt_in_write()). A bounce block stays: an unconfirmed form
 * proves no mailbox. A failed write is logged and stops nothing.
 *
 * @param int $contact_id
 * @param int $group_id
 * @return bool  false when a write failed
 */
function pg_fs_resubscribe_write($contact_id, $group_id)
{
    $writes = pg_fs_group_opt_in_writes($contact_id, $group_id);

    if (!$writes) {
        return false;
    }

    foreach ($writes as $query) {
        // Not db(): the submission is stored already and must not end in an error page.
        if (@mysqli_query(db::$con, $query) === false) {
            error_log('Pinegrap: form subscription again failed: ' . mysqli_error(db::$con));
            return false;
        }
    }

    pg_consent_log_record(pg_fs_granted_event($contact_id, $group_id, pg_fs_contact_email($contact_id)));

    return true;
}
