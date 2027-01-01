<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Send a test to me" on Edit Campaign: the campaign's stored e-mail sent to
 * the signed-in user and up to five typed addresses, its subject marked as
 * a test, merge fields filled from the user's own contact (or sample values),
 * through email() as a campaign mail, so the campaign mail server is the one
 * tried. A test is never counted in the campaign: no recipient row, no
 * reference code, no bounce reference. Each user may send a limited number
 * of tests an hour. A stored body that still holds a sample photo of a ready
 * design is pointed out before it is sent.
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
 * How many addresses a test may go to beside the user's own.
 *
 * @return int
 */
function pg_campaign_test_max_addresses()
{
    return 5;
}

/**
 * How many tests a user may send an hour (each press of the button is one,
 * whatever the number of addresses).
 *
 * @return int
 */
function pg_campaign_test_hourly_limit()
{
    return 10;
}

/**
 * The addresses a test goes to: the user's own first, then the typed ones
 * (split on commas, semicolons, spaces and line breaks), each once. Pure.
 *
 * @param string $typed what was typed in "Also send to"
 * @param string $own   the signed-in user's address ('' for none)
 * @return array addresses (list), error ('' when it may be sent)
 */
function pg_campaign_test_addresses($typed, $own)
{
    $out = array();
    $seen = array();
    $own = trim((string) $own);

    if ($own !== '' && validate_email_address($own)) {
        $out[] = $own;
        $seen[strtolower($own)] = true;
    }

    $typed_count = 0;

    foreach (preg_split('/[\s,;]+/', pg_email_list_spelling($typed), -1, PREG_SPLIT_NO_EMPTY) as $address) {
        if (!validate_email_address($address)) {
            return array('addresses' => array(), 'error' => lang(array('string' => 'This is not an e-mail address: {var:1}', 'vars' => array($address))));
        }

        if (isset($seen[strtolower($address)])) {
            continue;
        }

        $seen[strtolower($address)] = true;
        $typed_count++;

        if ($typed_count > pg_campaign_test_max_addresses()) {
            return array('addresses' => array(), 'error' => lang(array('string' => 'A test goes to you and at most {var:1} more addresses.', 'vars' => array(pg_campaign_test_max_addresses()))));
        }

        $out[] = $address;
    }

    if (!$out) {
        return array('addresses' => array(), 'error' => lang('Your user has no e-mail address: type one to send the test to.'));
    }

    return array('addresses' => $out, 'error' => '');
}

/**
 * The subject of a test: the campaign's, marked once (a subject that
 * already starts with the mark keeps it alone).
 *
 * @param string $subject
 * @return string
 */
function pg_campaign_test_subject($subject)
{
    $subject = trim((string) $subject);
    $mark = rtrim(lang(array('string' => '[Test] {var:1}', 'vars' => array(''))));

    if (($mark !== '') && (stripos($subject, $mark) === 0)) {
        return $subject;
    }

    return lang(array('string' => '[Test] {var:1}', 'vars' => array($subject)));
}

/**
 * How many pictures of a body are sample photos, the stand-ins the ready
 * designs and palette blocks carry (picsum.photos, placehold.co). Pure.
 *
 * @param string $html
 * @return int
 */
function pg_campaign_test_sample_photos($html)
{
    return (int) preg_match_all('#\ssrc\s*=\s*["\']?https?://(?:[a-z0-9-]+\.)?(?:picsum\.photos|placehold\.co)/#i', (string) $html);
}

/**
 * The merge fields of a test: the user's own contact's names, or the sample
 * values the previews show when the user has no contact.
 *
 * @param int $user_id
 * @return array fields for replace_variables(), and the name for the mail
 */
function pg_campaign_test_fields($user_id)
{
    $row = db_item(
        "SELECT contacts.first_name, contacts.last_name, contacts.nickname, contacts.salutation, contacts.suffix
        FROM user
        INNER JOIN contacts ON contacts.id = user.user_contact
        WHERE user.user_id = '" . (int) $user_id . "' LIMIT 1"
    );

    return pg_campaign_test_merge(is_array($row) ? $row : null);
}

/**
 * The merge fields of a test from the user's contact, filled as the
 * campaign send fills them (pg_mail_merge_contact_fields()); a contact
 * with no name at all, or none, takes the sample Jane Doe. Pure.
 *
 * @param array|null $contact first_name, last_name, nickname, salutation, suffix
 * @return array name, fields
 */
function pg_campaign_test_merge($contact)
{
    $fields = pg_mail_merge_contact_fields($contact);

    if ($fields[0]['data'] === '') {
        $fields = pg_mail_merge_contact_fields(array('first_name' => lang('Jane'), 'last_name' => lang('Doe')));
    }

    return array('name' => $fields[0]['data'], 'fields' => $fields);
}

/**
 * The body of a test as the campaign send makes it for one address: merge
 * fields filled, and a commercial plain text mail ending with the
 * organization and the preferences link of that address, as
 * email_campaign_job.php ends it. An HTML body keeps its footer, without
 * the reference code and address id a recipient row would give; its links
 * carry no tracking code.
 *
 * @param array  $campaign subject, body, format, purpose
 * @param array  $fields   merge fields for replace_variables()
 * @param string $address  the address the test goes to
 * @param string $base     scheme, host and software directory, no trailing
 *                         slash (null: this site's)
 * @param int    $contact_id the contact of the address, 0 for none
 * @param string|null $hostname this site's host name (null: HOSTNAME_SETTING)
 * @return string
 */
function pg_campaign_test_body(array $campaign, array $fields, $address, $base = null, $contact_id = 0, $hostname = null)
{
    $format = ((string) ($campaign['format'] ?? '') === 'plain_text') ? 'plain_text' : 'html';
    $body = replace_variables(array('content' => (string) $campaign['body'], 'fields' => $fields, 'format' => $format));

    if ($format === 'html') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php');

        // A visit from a test is not one of the campaign's: no link to this
        // site keeps a tracking code.
        $body = pg_email_campaign_without_tracking_codes($body, ($hostname !== null) ? $hostname : (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : ''), true);

        return str_replace(array('<reference_code></reference_code>', '<email_address_id></email_address_id>'), '', $body);
    }

    if ((string) ($campaign['purpose'] ?? '') === 'commercial') {
        if ($base === null) {
            $base = URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY;
        }

        $body .= "\n\n\n" . pg_mail_organization_line(pg_mail_organization()) . "\n\n"
            . pg_site_lang(function () { return lang('Update email preferences or unsubscribe'); }, true) . ':' . "\n\n"
            . $base . '/email_preferences.php?' . pg_email_preferences_query((string) $address, $contact_id);
    }

    return $body;
}

/**
 * What is said when a test did not go out: where the mail server is checked,
 * or, to somebody the settings are closed to, who checks it. Pure but for
 * lang().
 *
 * @param string[] $failed pg_campaign_test_send()'s failed
 * @param array    $user   validate_user(); the setting is offered to role <= 2
 * @return string HTML
 */
function pg_campaign_test_failed_text(array $failed, $user)
{
    return h(lang(array(
        'string' => ((int) ($user['role'] ?? 3) <= 2)
            ? 'The test could not be sent ({var:1}): check the campaign mail server in Site Settings › E-mail › Campaign mail.'
            : 'The test could not be sent ({var:1}). A manager can check the campaign mail server.',
        'vars'   => array(implode(', ', $failed)))));
}

/**
 * Sends the test. The campaign row is given without its id, so the mail
 * carries no bounce reference and nothing is counted against the campaign;
 * the web version and preferences links of the stored body lead nowhere in
 * a test, as no recipient was made for it.
 *
 * @param array $campaign  the campaign row: subject, body, format, purpose,
 *                         from_name, from_email_address, reply_email_address
 * @param array $addresses pg_campaign_test_addresses()['addresses']
 * @param int   $user_id
 * @return array sent (count), failed (list of addresses)
 */
function pg_campaign_test_send(array $campaign, array $addresses, $user_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_send.php');

    $merge = pg_campaign_test_fields($user_id);
    $subject = pg_campaign_test_subject(replace_variables(array('content' => (string) $campaign['subject'], 'fields' => $merge['fields'], 'format' => 'plain_text')));
    unset($campaign['id'], $campaign['email_campaign_id'], $campaign['bcc_email_address']);
    $sent = 0;
    $failed = array();

    foreach ($addresses as $address) {
        $campaign['contact_id'] = pg_contact_of_address($address);
        $body = pg_campaign_test_body($campaign, $merge['fields'], $address, null, $campaign['contact_id']);

        if (email(pg_email_campaign_mail_properties($campaign, $address, $merge['name'], $subject, $body))) {
            $sent++;
        } else {
            $failed[] = $address;
        }
    }

    return array('sent' => $sent, 'failed' => $failed);
}
