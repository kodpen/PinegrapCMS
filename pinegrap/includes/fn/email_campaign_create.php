<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * E-mail campaign create: picking the recipients from contact groups and
 * writing the campaign with its recipients and groups, one path that the
 * create screen (add_email_campaign.php), the external API (POST /campaigns)
 * and a change proposed in the Workspace share, so a campaign made from any
 * of them reaches the same people and leaves the same rows.
 *
 * Nothing here checks who is asking beyond the contact groups: the screen
 * gates on validate_email_access(), the API on campaigns:write. A group the
 * user may not reach (validate_contact_group_access()) is passed over, as the
 * screen has always done.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_recipients.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_pick.php');

/**
 * The recipients of a new manual campaign: the addresses of the included
 * groups (opted-in contacts only for a commercial campaign), less every
 * address of the excluded groups, plus one entered address. Each address is
 * kept once, with the first contact found for it. With a campaign named, the
 * people it reached are taken as an included group's are
 * (pg_email_campaign_got_people()). Nothing is written.
 *
 * @param array  $user
 * @param string $purpose  commercial or transactional
 * @param array  $groups   contact group id => 'included' or 'excluded'
 * @param string $entered  one more address, '' for none (checked by the caller)
 * @param int    $got_id   the campaign whose people are taken, 0 for none
 *                         (checked with pg_email_campaign_got_id())
 * @return array|false  recipients (addresses), contact_ids (address => id),
 *                      included and excluded (group ids), entered; false when a query failed
 */
function pg_email_campaign_find_recipients($user, $purpose, $groups, $entered, $got_id = 0)
{
    $recipients = array();
    $contact_ids = array();
    $included = array();
    $excluded = array();

    $contact_groups = array();

    if (!empty($groups)) {
        $result = mysqli_query(db::$con, "SELECT id FROM contact_groups");

        if ($result === false) {
            return false;
        }

        while ($row = mysqli_fetch_assoc($result)) {
            $contact_groups[] = $row['id'];
        }
    }

    foreach ($contact_groups as $contact_group_id) {
        if ((($groups[$contact_group_id] ?? '') !== 'included') || !validate_contact_group_access($user, $contact_group_id)) {
            continue;
        }

        $included[] = $contact_group_id;

        $email_subscription = db_value("SELECT email_subscription FROM contact_groups WHERE id = '" . (int) $contact_group_id . "'");

        // A commercial campaign takes opted-in contacts only, a
        // transactional one every contact of the group with an address.
        $result = db_q(pg_email_campaign_recipient_query($purpose, $email_subscription == 1), array((string) $contact_group_id));

        if ($result === false) {
            return false;
        }

        while ($row = mysqli_fetch_assoc($result)) {
            $email_address = mb_strtolower($row['email_address']);
            $recipients[] = $email_address;

            // The first contact found for an address keeps it.
            if (!array_key_exists($email_address, $contact_ids)) {
                $contact_ids[$email_address] = $row['id'];
            }
        }
    }

    if ((int) $got_id > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_got.php');

        $got = pg_email_campaign_got_people($user, (int) $got_id, array($purpose));

        if ($got === false) {
            return false;
        }

        $recipients = array_merge($recipients, $got[$purpose]['recipients']);
        $contact_ids += $got[$purpose]['contact_ids'];
    }

    $recipients = array_unique($recipients);
    // Looked up by address, not by a search of the whole list for each
    // excluded contact.
    $places = array_flip($recipients);

    foreach ($contact_groups as $contact_group_id) {
        if ((($groups[$contact_group_id] ?? '') !== 'excluded') || !validate_contact_group_access($user, $contact_group_id)) {
            continue;
        }

        $excluded[] = $contact_group_id;

        $result = db_q(
            "SELECT contacts.email_address
            FROM contacts_contact_groups_xref
            LEFT JOIN contacts ON contacts_contact_groups_xref.contact_id = contacts.id
            WHERE
                (contacts_contact_groups_xref.contact_group_id = ?)
                AND (contacts.email_address != '')",
            array((string) $contact_group_id));

        if ($result === false) {
            return false;
        }

        while ($row = mysqli_fetch_assoc($result)) {
            $email_address = mb_strtolower($row['email_address']);

            if (isset($places[$email_address])) {
                unset($recipients[$places[$email_address]]);
            }
        }
    }

    if ($entered !== '') {
        $recipients[] = mb_strtolower($entered);
    }

    return array(
        'recipients'  => array_values(array_unique($recipients)),
        'contact_ids' => $contact_ids,
        'included'    => $included,
        'excluded'    => $excluded,
        'entered'     => mb_strtolower($entered),
    );
}

/**
 * The recipients of a campaign about to be written
 * (pg_email_campaign_find_recipients()). For a user above the user role an
 * entered address that no contact or user has yet becomes a contact, as on
 * the create screen, not subscribed and marked as not asked.
 *
 * @param array  $user
 * @param string $purpose
 * @param array  $groups
 * @param string $entered
 * @param int    $got_id
 * @return array|false
 */
function pg_email_campaign_pick_recipients($user, $purpose, $groups, $entered, $got_id = 0)
{
    $picked = pg_email_campaign_find_recipients($user, $purpose, $groups, $entered, $got_id);

    if (($picked !== false) && ($entered !== '')) {
        // An address nobody has yet becomes a contact, for a user above the
        // user role.
        if ($user['role'] < 3) {
            $in_contacts = db_value("SELECT COUNT(*) FROM contacts WHERE " . pg_email_address_sql('email_address', $entered));
            $in_users = db_value("SELECT COUNT(*) FROM user WHERE " . pg_email_address_sql('user_email', $entered));

            if (((int) $in_contacts === 0) && ((int) $in_users === 0)) {
                // The person was asked nothing, so the contact starts off. This
                // campaign still reaches the address: it is stored as typed,
                // without the contact.
                $result = db_q(
                    "INSERT INTO contacts
                    SET
                        email_address = ?,
                        " . pg_contact_opt_in_sql(false, true, 0) . ",
                        user = ?,
                        timestamp = UNIX_TIMESTAMP()",
                    array((string) $entered, (string) $user['id']));

                if ($result !== false) {
                    // Read the id first: the audit line is itself an insert.
                    $new_contact_id = (int) mysqli_insert_id(db::$con);
                    pg_audit_record('create', 'contacts', $new_contact_id);
                }
            }
        }
    }

    return $picked;
}

/**
 * The recipient rows of a new campaign in batches of 500, each row its
 * address and contact id (0 without one). Pure.
 *
 * @param string[] $recipients
 * @param array    $contact_ids address => contact id
 * @return array of batches of array(address, contact id)
 */
function pg_email_campaign_recipient_batches($recipients, $contact_ids)
{
    $rows = array();

    foreach ($recipients as $email_address) {
        $rows[] = array((string) $email_address, (int) ($contact_ids[$email_address] ?? 0));
    }

    return $rows ? array_chunk($rows, 500) : array();
}

/**
 * The INSERT of a batch, three placeholders a row: the campaign, the address
 * and the contact id. Pure.
 *
 * @param int $count
 * @return string
 */
function pg_email_campaign_recipient_insert_query($count)
{
    return "INSERT INTO email_recipients (email_campaign_id, email_address, contact_id) VALUES " . implode(', ', array_fill(0, $count, '(?, ?, ?)'));
}

/**
 * Writes a new manual campaign, one recipient row per address and the groups
 * it was put together from.
 *
 * @param array $values  from_name, from_email_address, reply_email_address,
 *                       subject, format, body, page_id, start_time (the
 *                       column value), purpose, status (ready or paused),
 *                       got_campaign_id (the campaign whose people were
 *                       taken, kept as the action; none by default)
 * @param array $picked  pg_email_campaign_pick_recipients()
 * @param int   $user_id
 * @return int  the campaign's id, 0 when it could not be written
 */
function pg_email_campaign_insert($values, $picked, $user_id)
{
    // The body is stored as written or drawn. email() sends through
    // PHPMailer, which switches to quoted-printable for a line over 998
    // characters; a hard wrap here cut words, URLs, multibyte characters and
    // inline scripts apart.
    $body = (string) $values['body'];
    $status = (($values['status'] ?? 'ready') === 'paused') ? 'paused' : 'ready';
    $user_id = (string) (int) $user_id;
    $got_id = max(0, (int) ($values['got_campaign_id'] ?? 0));
    $action = '';

    if ($got_id > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_got.php');
        $action = pg_email_campaign_got_action();
    }

    $result = db_q(
        "INSERT INTO email_campaigns (
            from_name,
            from_email_address,
            reply_email_address,
            subject,
            format,
            body,
            page_id,
            start_time,
            purpose,
            status,
            action,
            action_item_id,
            created_user_id,
            created_timestamp,
            last_modified_user_id,
            last_modified_timestamp)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UNIX_TIMESTAMP(), ?, UNIX_TIMESTAMP())",
        array(
            (string) $values['from_name'], (string) $values['from_email_address'], (string) $values['reply_email_address'],
            (string) $values['subject'], (string) $values['format'], $body, (string) $values['page_id'],
            (string) $values['start_time'], (string) $values['purpose'], $status, $action, (string) $got_id, $user_id, $user_id
        ));

    if ($result === false) {
        return 0;
    }

    $email_campaign_id = (int) mysqli_insert_id(db::$con);

    // One statement a batch: 20,000 single inserts took most of the save.
    foreach (pg_email_campaign_recipient_batches($picked['recipients'], $picked['contact_ids']) as $batch) {
        $row_values = array();

        foreach ($batch as $row) {
            array_push($row_values, (string) $email_campaign_id, $row[0], (string) $row[1]);
        }

        $written = db_q(pg_email_campaign_recipient_insert_query(count($batch)), $row_values);

        // A row the table refuses is left out alone, not with its batch.
        if ($written === false) {
            foreach ($batch as $row) {
                db_q(
                    "INSERT INTO email_recipients (email_campaign_id, email_address, contact_id) VALUES (?, ?, ?)",
                    array((string) $email_campaign_id, $row[0], (string) $row[1]));
            }
        }
    }

    foreach (array('included', 'excluded') as $type) {
        foreach ($picked[$type] as $contact_group_id) {
            db_q(
                "INSERT INTO contact_groups_email_campaigns_xref (contact_group_id, email_campaign_id, type) VALUES (?, ?, ?)",
                array((string) $contact_group_id, (string) $email_campaign_id, $type));
        }
    }

    // With a group filled by rules the recipients are picked again at the send.
    return pg_email_campaign_pick_later($email_campaign_id, $picked, $status, (string) $values['purpose']) ? $email_campaign_id : 0;
}

/**
 * The contact groups named in one list, each there and within the person's
 * reach (validate_contact_group_access(), as on the create screen).
 *
 * @param array $user id, role
 * @param mixed $ids
 * @return array ids (distinct), refused (the first one that may not be used, 0 for none)
 */
function pg_email_campaign_group_ids($user, $ids)
{
    $ids = array_values(array_unique(array_map('intval', (array) $ids)));
    $known = empty($ids) ? array() : array_map('intval', (array) db_values("SELECT id FROM contact_groups WHERE id IN (" . implode(',', $ids) . ")"));

    foreach ($ids as $id) {
        if (!in_array($id, $known, true) || !validate_contact_group_access($user, $id)) {
            return array('ids' => $ids, 'refused' => $id);
        }
    }

    return array('ids' => $ids, 'refused' => 0);
}

/**
 * Whether a plain-text campaign can be made of these values, for the Site
 * API (POST /campaigns) and a change proposed in the Workspace, with the
 * create screen's checks. It is kept paused, so making one never sends. An
 * HTML campaign is a page rendered for the panel user who picks it. Nothing
 * is written.
 *
 * @param array $user  id, role
 * @param array $input subject, body, from_name, from_email, reply_to, purpose,
 *                     contact_group_ids, excluded_contact_group_ids,
 *                     email_address, start_time (the column value)
 * @return array error ('' when it can), field, values
 *               (pg_email_campaign_insert()), included, excluded, entered
 */
function pg_email_campaign_text_check($user, $input)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_form.php');

    $text = function ($name) use ($input) {
        return (string) ($input[$name] ?? '');
    };
    $values = array(
        'from_name'           => $text('from_name'),
        'from_email_address'  => trim($text('from_email')),
        'reply_email_address' => trim($text('reply_to')),
        'subject'             => trim($text('subject')),
        'format'              => 'plain_text',
        'body'                => $text('body'),
        'page_id'             => '',
        'start_time'          => $text('start_time'),
        'purpose'             => $text('purpose'),
        'status'              => 'paused',
    );
    $entered = trim($text('email_address'));
    $out = array('error' => '', 'field' => '', 'values' => $values, 'included' => array(), 'excluded' => array(), 'entered' => $entered);
    $refuse = function ($error, $field) use ($out) {
        return array('error' => $error, 'field' => $field) + $out;
    };
    $fields = array('subject' => 'subject', 'from_email_address' => 'from_email', 'reply_email_address' => 'reply_to');

    foreach (pg_email_campaign_field_errors(array_intersect_key($values, $fields)) as $key => $message) {
        return $refuse($message, $fields[$key]);
    }

    if (trim($values['body']) === '') {
        return $refuse(lang('Type the e-mail body.'), 'body');
    }

    if (!in_array($values['purpose'], array('commercial', 'transactional'), true)) {
        return $refuse(lang('Select a purpose.'), 'purpose');
    }

    foreach (array('included' => 'contact_group_ids', 'excluded' => 'excluded_contact_group_ids') as $key => $field) {
        $groups = pg_email_campaign_group_ids($user, $input[$field] ?? array());

        if ($groups['refused'] > 0) {
            return $refuse(lang(array('string' => 'There is no contact group {var:1} that you may use.', 'vars' => (string) $groups['refused'])), $field);
        }

        $out[$key] = $groups['ids'];
    }

    if (($entered !== '') && !validate_email_address($entered)) {
        return $refuse(lang('That is not an e-mail address.'), 'email_address');
    }

    if (empty($out['included']) && ($entered === '')) {
        return $refuse(lang('Please select at least one recipient.'), 'contact_group_ids');
    }

    return $out;
}

/**
 * The groups of a checked campaign as the recipients are picked by them: one
 * named in both lists is included. Pure.
 *
 * @param array $checked pg_email_campaign_text_check()
 * @return array contact group id => 'included' or 'excluded'
 */
function pg_email_campaign_checked_groups($checked)
{
    return array_fill_keys($checked['included'], 'included') + array_fill_keys($checked['excluded'], 'excluded');
}

/**
 * How many addresses a checked campaign would take now. Nothing is written.
 *
 * @param array $user    id, role
 * @param array $checked pg_email_campaign_text_check()
 * @return int|null null when it was refused or the groups could not be read
 */
function pg_email_campaign_recipient_count($user, $checked)
{
    if ($checked['error'] !== '') {
        return null;
    }

    $found = pg_email_campaign_find_recipients($user, $checked['values']['purpose'], pg_email_campaign_checked_groups($checked), $checked['entered']);

    return is_array($found) ? count($found['recipients']) : null;
}

/**
 * Why a checked campaign is not made when its groups give no address.
 *
 * @return string plain text
 */
function pg_email_campaign_nobody_to_send_to()
{
    return lang('The contact groups chosen hold no address this campaign may go to.');
}

/**
 * Why New Campaign makes no campaign when its pick took nobody: only a form
 * with no group ticked and no campaign chosen asks for a recipient. Groups
 * that are chosen may be empty now (one filled by rules), or everybody in
 * them has opted out.
 *
 * @param array $picked pg_email_campaign_pick_recipients()
 * @param int   $got_id the campaign chosen under People who got a campaign, 0 for none
 * @return string plain text
 */
function pg_email_campaign_no_recipients_text($picked, $got_id)
{
    if (!empty($picked['included'])) {
        return pg_email_campaign_nobody_to_send_to();
    }

    if ((int) $got_id > 0) {
        return lang('Nobody who got the campaign chosen can be sent this one.');
    }

    return lang('Please select at least one recipient.');
}

/**
 * Makes the campaign pg_email_campaign_text_check() found right: picks its
 * recipients, then writes it paused.
 *
 * @param array $user    id, role
 * @param array $checked
 * @return array id (0 when it was not made), error, failed (a query failed,
 *               rather than the groups holding no address)
 */
function pg_email_campaign_text_create($user, $checked)
{
    $picked = pg_email_campaign_pick_recipients($user, $checked['values']['purpose'], pg_email_campaign_checked_groups($checked), $checked['entered']);

    if (is_array($picked) && empty($picked['recipients'])) {
        return array('id' => 0, 'error' => pg_email_campaign_nobody_to_send_to(), 'failed' => false);
    }

    $id = is_array($picked) ? pg_email_campaign_insert($checked['values'], $picked, (int) $user['id']) : 0;

    return array('id' => $id, 'error' => ($id > 0) ? '' : lang('The campaign could not be saved.'), 'failed' => ($id <= 0));
}

/**
 * The HTML of a page drawn as the body of a campaign.
 *
 * The page is drawn inside the sender's request, but the e-mail is read by
 * its recipients: the render is an e-mail render (the account widgets draw
 * signed out, get_page_content() writes no session token), and any copy of
 * the sender's CSRF token that still reached the HTML, such as a link a
 * widget built with it, is removed (pg_email_campaign_without_token()).
 *
 * A region that draws another page asks the right of whoever makes the
 * campaign (pg_region_page_shown()): what goes out is what they see.
 *
 * @param int|string $page_id
 * @return string
 */
function pg_email_campaign_page_body($page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');

    $body = (string) get_page_content($page_id, '', '', 'preview', true);

    return pg_email_campaign_without_token($body, (string) ($_SESSION['software']['token'] ?? ''));
}

/**
 * A page drawn as a campaign's body and made ready to send. An e-mail
 * design (its root carries props.pgEmail) goes through the mail pass first:
 * the page's style sheets out, the var() colours written as their hex, the
 * phone style in the head, and no fixed footer when the design draws its
 * own (pg_mail_pass()). Any other page is stored as before. The body ends
 * with the time it was taken (pg_campaign_content_taken_mark()).
 *
 * @param int|string $page_id
 * @return string
 */
function pg_email_campaign_design_body($page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_content.php');

    // Read before the page is drawn, so a change saved meanwhile is newer.
    $taken_at = time();
    $body = pg_email_campaign_page_body($page_id);
    $with_footer = true;
    $own_footer = false;

    if (pg_email_design_tree_is(json_decode(pg_page_tree_json($page_id), true))) {
        // In the colours of the palette the design wears.
        $pass = pg_mail_pass($body, pg_email_palette_vars(pg_email_page_palette($page_id)));
        $body = $pass['html'];
        $own_footer = $pass['has_footer'];
        // A footer that lost its preferences and unsubscribe links keeps the
        // fixed footer, which always carries them.
        $with_footer = !$own_footer || !pg_mail_footer_has_unsubscribe($body);
    }

    $body = pg_email_campaign_prepare_html_body($body, get_page_name($page_id), $with_footer);

    // The design's own footer: its links and the sender's address, as the
    // fixed footer has them.
    if ($own_footer) {
        $body = pg_mail_footer_fill(
            $body,
            URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_email_campaign.php?r=<reference_code></reference_code>',
            URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/email_preferences.php?id=<email_address_id></email_address_id>',
            pg_mail_footer_address(array(
                'name'      => ORGANIZATION_NAME,
                'address_1' => ORGANIZATION_ADDRESS_1,
                'address_2' => ORGANIZATION_ADDRESS_2,
                'city'      => ORGANIZATION_CITY,
                'state'     => ORGANIZATION_STATE,
                'zip_code'  => ORGANIZATION_ZIP_CODE,
                'country'   => ORGANIZATION_COUNTRY,
            ))
        );
    }

    return $body . pg_campaign_content_taken_mark($taken_at);
}

/**
 * The HTML without the given session token. A token is a long random hex
 * string, so it is cut wherever it appears (a link's token= parameter, a
 * hidden field, an inline script); a blank or short value cuts nothing.
 *
 * @param string $html
 * @param string $token
 * @return string
 */
function pg_email_campaign_without_token($html, $token)
{
    $token = (string) $token;

    if (strlen($token) < 16) {
        return (string) $html;
    }

    return str_replace($token, '', (string) $html);
}

/**
 * The tracking code of a campaign made at this time. The visitor and order
 * tables keep 100 characters of a code: the name is cut so that the date and
 * time, which tell two campaigns of one name apart, stay whole.
 *
 * @param string $name a page's name or the subject
 * @param int    $time
 * @return string
 */
function pg_email_campaign_tracking_code($name, $time)
{
    $room = 100 - mb_strlen(pg_mail_page_tracking_code('', $time), 'UTF-8');

    return pg_mail_page_tracking_code(mb_substr((string) $name, 0, $room, 'UTF-8'), $time);
}

/**
 * Whether a t value is a code a mail was given
 * (pg_mail_page_tracking_code()), not one somebody typed. Pure.
 *
 * @param string $code decoded
 * @return bool
 */
function pg_email_campaign_tracking_code_made($code)
{
    return (bool) preg_match('#_\d{2}/\d{2}/\d{4}_\d{2}:\d{2}_[AP]M$#', (string) $code);
}

/**
 * An HTML body without the tracking codes earlier mails put on its links to
 * this site: made from the HTML of a campaign sent before, the visits of the
 * new one were counted under the old one's code. The utm_medium=email written
 * right behind such a code goes with it. A typed code stays, unless $all is
 * true, and so does a typed medium. Pure.
 *
 * @param string     $html
 * @param string     $hostname this site's host name (HOSTNAME_SETTING)
 * @param bool       $all      take typed codes out too
 * @param array|null $found    the codes taken out, decoded
 * @return string
 */
function pg_email_campaign_without_tracking_codes($html, $hostname, $all = false, &$found = null)
{
    $found = array();
    $host = mb_strtolower(str_replace('www.', '', (string) $hostname));

    return (string) preg_replace_callback('/(<\s*a\s[^>]*?\bhref\s*=\s*["\'])([^"\'?]*)\?([^"\'#]*)/i', function ($match) use ($host, $all, &$found) {
        $link_host = @parse_url(trim($match[2]), PHP_URL_HOST);

        if (!empty($link_host) && (mb_strtolower(str_replace('www.', '', $link_host)) !== $host)) {
            return $match[0];
        }

        $kept = array();
        $after_made = false;

        foreach (preg_split('/&amp;|&/', $match[3]) as $part) {
            if ($after_made && ($part === 'utm_medium=email')) {
                $after_made = false;
                continue;
            }

            $code = (strncmp($part, 't=', 2) === 0) ? urldecode(substr($part, 2)) : null;

            $after_made = ($code !== null) && pg_email_campaign_tracking_code_made($code);

            if (($code !== null) && ($all || $after_made)) {
                $found[] = $code;
            } else {
                $kept[] = $part;
            }
        }

        // A link that carried no code stays as it was written.
        return (count($kept) === count(preg_split('/&amp;|&/', $match[3])))
            ? $match[0]
            : $match[1] . $match[2] . ($kept ? '?' . implode('&amp;', $kept) : '');
    }, (string) $html);
}

/**
 * The tracking code a stored body's links carry, '' for none. Pure.
 *
 * @param string $html
 * @param string $hostname
 * @return string
 */
function pg_email_campaign_tracking_code_in($html, $hostname)
{
    $found = array();
    pg_email_campaign_without_tracking_codes($html, $hostname, false, $found);

    return $found ? (string) $found[0] : '';
}

/**
 * Pasted HTML as a campaign takes it: cleaned, without the fixed footer and
 * the tracking codes of the campaign it was copied from. The footer of a
 * mail that was sent holds the links of the one person it went to. '' when
 * nothing that can be sent is left.
 *
 * @param string $html
 * @return string
 */
function pg_email_campaign_pasted_html($html)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_content.php');

    $html = pg_mail_html_clean_outgoing(pg_campaign_content_without_footer($html));

    return ($html === '') ? '' : pg_email_campaign_without_tracking_codes($html, HOSTNAME_SETTING);
}

/**
 * An HTML body made ready to send, as a campaign stores it: a base address
 * and absolute addresses when the body has no base, the visitor tracking
 * code (t=) on every link to this site that has none, and the fixed
 * campaign footer (web version, the organization's address, preferences
 * and unsubscribe) before </body> unless $with_footer is false (a design
 * that draws its own footer block).
 *
 * @param string $body          a whole HTML document
 * @param string $tracking_name the name the tracking code starts with (a page's name)
 * @param bool   $with_footer
 * @param string $tracking_code the code the campaign's links have already, '' for a new one
 * @return string
 */
function pg_email_campaign_prepare_html_body($body, $tracking_name, $with_footer = true, $tracking_code = '')
{
    $body = pg_mail_decode_merge_fields($body);
    $tracking_name = (string) $tracking_name;

    // The base tag and whole addresses for relative links and pictures, the
    // same rule as every other mail made from a page (includes/fn/mail.php).
    $body = pg_mail_page_absolute_links($body, URL_SCHEME . HOSTNAME_SETTING);

    // The visitor tracking code (t=) on every link to this site that has
    // none: the page's name and the time the body was made
    // (includes/fn/mail.php, shared with the flows' and automatic campaigns'
    // mails). A link is skipped only when it has a t parameter of its own,
    // not when another parameter such as cat= ends in "t=".
    $body = pg_mail_page_tracking_codes($body, ($tracking_code !== '') ? $tracking_code : pg_email_campaign_tracking_code($tracking_name, time()), HOSTNAME_SETTING, true);

    // get URL for page
    $page_url = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/view_email_campaign.php?r=<reference_code></reference_code>';

    $email_preferences_url = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/email_preferences.php?id=<email_address_id></email_address_id>';
    
    $footer =
			     '<div class="software_email_footer" style="font-family: arial; font-size: 11px; color: #666666; text-align: center; background-color: #ffffff; padding: 5px; margin-top: 15px">
			         <a href="' . $page_url . '" style="color: #666666">' . lang('View this email at our site') . '</a><br>
			         ' . pg_mail_organization_html(pg_mail_organization(), "\n\t\t\t         ") . '<br>
			         <a href="' . $email_preferences_url . '" style="color: #666666">' . lang('Update email preferences') . '</a>' . lang(' or ') . '<a href="' . $email_preferences_url . '" style="color: #666666">' . lang('unsubscribe') . '</a><br>
			     </div>
			     </body>';

    if ($with_footer) {
        $body = preg_replace('/<\/body>/i', pg_regex_replacement($footer), $body);
    }

    return (string) $body;
}

/**
 * The status an Edit Campaign save writes. The form posts the status it was
 * drawn with beside the chosen one: a status nobody touched on the screen
 * leaves the stored one, so a save of the text from a screen opened earlier
 * does not start again a campaign somebody stopped meanwhile. Pure.
 *
 * @param string|null $posted the checked status, null when it is none the
 *                            form offers
 * @param mixed       $was    the posted status_was, null for a form drawn
 *                            before the field existed
 * @param string      $stored the status in the database now
 * @return string|null
 */
function pg_email_campaign_kept_status($posted, $was, $stored)
{
    if (($posted === null) || !is_string($was) || ($was !== $posted)) {
        return $posted;
    }

    return (string) $stored;
}
