<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The present text of an automatic campaign still waiting to go out. The
 * campaign was stored whole when its action happened (the sign-up, the
 * order); until it is sent it follows its campaign profile, so a corrected
 * link or hour reaches the people already waiting. The text is written into
 * the campaign's own row, which the job, Send now, the edit screen, the
 * preview and the web version all read. The recipient and the time due are
 * never touched.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_campaign_create.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/access_ending_mails.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/campaign_merge_fields.php');

/** Seconds a saved profile spends on its waiting campaigns; the send takes the rest. */
define('PG_CAMPAIGN_PRESENT_SECONDS', 10);

/** Campaigns read at a time. */
define('PG_CAMPAIGN_PRESENT_BATCH', 200);

/**
 * The mail-merge fields the send itself fills for each person: they stay
 * written as ^^name^^ in a stored campaign (pure).
 *
 * @return string[]
 */
function pg_campaign_present_send_fields()
{
    return array_values(array_unique(array_merge(
        pg_campaign_merge_field_names('email', 'automatic', 'calendar_event_reserved'),
        pg_campaign_merge_field_names('email', 'automatic', 'order_abandoned')
    )));
}

/**
 * The actions whose fields no stored record gives back: the parcel, the
 * signed links of a subscription (pure).
 *
 * @param string $action
 * @return bool
 */
function pg_campaign_present_fields_lost($action)
{
    return in_array((string) $action, array('order_shipped', 'order_delivered'), true)
        || (strncmp((string) $action, 'subscription_', 13) === 0);
}

/**
 * The actions whose page was drawn without the person there, by a job or
 * from their record, so it can be drawn again the same way (pure).
 *
 * @param string $action
 * @return bool
 */
function pg_campaign_present_page_from_record($action)
{
    return in_array((string) $action, array('order_abandoned', 'order_review_request', 'email_campaign_sent', 'credit_issued', 'credit_expiring', 'access_ending'), true)
        || (strncmp((string) $action, 'booking_', 8) === 0);
}

/**
 * Whether a text names a field the send does not fill (pure).
 *
 * @param string $text
 * @return bool
 */
function pg_campaign_present_names_action_field($text)
{
    if (!preg_match_all('/\^\^(.*?)\^\^/', (string) $text, $matches)) {
        return false;
    }

    return array_diff(array_map('trim', $matches[1]), pg_campaign_present_send_fields()) !== array();
}

/**
 * Whether a page's design holds something that reads the person looking at
 * it (pure): a page type of its own (a receipt, a form's confirmation), a
 * system widget, a dynamic region or PHP.
 *
 * @param string $page_type
 * @param string $code  pg_campaign_present_page_code()
 * @return bool
 */
function pg_campaign_present_page_reads_person($page_type, $code)
{
    return ((string) $page_type !== 'standard')
        || (preg_match('/<dregion\b|<\?|<!--pg-custom-php:|<!--pg-system-widget:/i', (string) $code) === 1);
}

/**
 * A page's design code with its shared components and designer regions
 * opened, as get_page_content() starts from it.
 *
 * @param int $page_id
 * @return string
 */
function pg_campaign_present_page_code($page_id)
{
    $row = db_item(
        "SELECT page.*, style.style_code
        FROM page
        LEFT JOIN style ON style.style_id = page.page_style
        WHERE page.page_id = '" . (int) $page_id . "'");

    if (!is_array($row)) {
        return '';
    }

    $code = ((string) ($row['page_tree_code'] ?? '') !== '') ? (string) $row['page_tree_code'] : (string) ($row['style_code'] ?? '');
    $code = _expand_shared_refs($code);

    // A region can hold a region, one level down as the renderer opens them.
    for ($level = 0; $level < 2; $level++) {
        $code = preg_replace_callback('/<cregion>(.*?)<\/cregion>/is', function ($match) {
            return (string) db_value("SELECT cregion_content FROM cregion WHERE cregion_name = '" . e(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8')) . "'");
        }, $code);
    }

    return $code;
}

/**
 * The language code an HTML body, or a link of the site in a plain text,
 * says it was written in; '' when it says none (pure).
 *
 * @param string $format
 * @param string $body
 * @return string
 */
function pg_campaign_present_body_language($format, $body)
{
    $pattern = ($format === 'html') ? '/<html\b[^>]*?\slang="([a-z]{2,3}(?:-[a-z]{2,4})?)"/i' : '/[?&]pg_lang=([a-z]{2,3}(?:-[a-z]{2,4})?)/i';

    return preg_match($pattern, (string) $body, $match) ? $match[1] : '';
}

/**
 * The language a waiting campaign was written in, when the site still
 * serves it beside its own; '' for the site's own language. One about an
 * order takes the language the customer ordered in. A plain booking
 * text may show it only by its built-in subject or the service's translated
 * name.
 *
 * @param array $row pg_campaign_present_rows() row
 * @return string
 */
function pg_campaign_present_language(array $row)
{
    $code = pg_auto_campaign_order_language((int) ($row['order_id'] ?? 0));

    if ($code !== '') {
        return $code;
    }

    $code = pg_tr_request_language(pg_campaign_present_body_language($row['format'], $row['body']));

    // The order that sold the access names the language, whatever the body shows.
    if ($row['action'] === 'access_ending') {
        return pg_access_ending_language(db_value("SELECT legal_acceptance FROM orders WHERE id = '" . (int) $row['order_id'] . "'"));
    }

    if (($code !== '') || ($row['format'] === 'html') || (strncmp($row['action'], 'booking_', 8) !== 0) || !($languages = pg_tr_served_languages())) {
        return $code;
    }

    // The site's own language is asked first: its wording may be another's too.
    $spoken = pg_booking_mail_subject_language($row['action'], $row['subject'], array_merge(array(pg_tr_source_language()), $languages));

    if ($spoken !== '') {
        return ($spoken === pg_tr_source_language()) ? '' : $spoken;
    }

    $booking = pg_booking_message_row((int) $row['action_item_id']);
    $service = is_array($booking) ? (string) $booking['service_name'] : '';

    foreach (($service !== '') ? $languages : array() as $language) {
        $name = (string) pg_tr_in_language($language, function () use ($service) {
            return pg_tr_data_text($service);
        });

        if (($name !== $service) && (strpos($row['subject'] . "\n" . $row['body'], $name) !== false)) {
            return $language;
        }
    }

    return '';
}

/**
 * The WHERE conditions of a campaign that still follows its profile: made
 * by one, not sent, not on its way out, and never changed since (a change on
 * the edit screen, through the API or by the assistant moves
 * last_modified_timestamp).
 *
 * @return string
 */
function pg_campaign_present_waiting_sql()
{
    return "(email_campaigns.type = 'automatic')
        AND (email_campaigns.status IN ('ready', 'paused'))
        AND (email_campaigns.email_campaign_profile_id > 0)
        AND (email_campaigns.last_modified_timestamp = email_campaigns.created_timestamp)
        AND NOT EXISTS (
            SELECT 1 FROM email_recipients
            WHERE (email_recipients.email_campaign_id = email_campaigns.id)
            AND ((email_recipients.complete = '1')" . (pg_email_retry_ready() ? " OR (email_recipients.claimed_at > 0)" : '') . "))";
}

/**
 * Waiting campaigns beside the present values of their profiles. A profile
 * that is off, deleted or tied to another action or record since says
 * nothing about them.
 *
 * @param string $condition
 * @param int    $limit
 * @return array[]
 */
function pg_campaign_present_rows($condition, $limit)
{
    $profile = array();

    foreach (array('subject', 'format', 'body', 'page_id', 'from_name', 'from_email_address', 'reply_email_address', 'bcc_email_address', 'purpose') as $column) {
        $profile[] = "email_campaigns." . $column . ", email_campaign_profiles." . $column . " AS profile_" . $column;
    }

    return (array) db_items(
        "SELECT
            email_campaigns.id,
            email_campaigns.email_campaign_profile_id,
            email_campaigns.action,
            email_campaigns.action_item_id,
            email_campaigns.order_id,
            email_campaigns.created_timestamp,
            " . implode(",\n            ", $profile) . ",
            page.page_name,
            page.page_type
        FROM email_campaigns
        INNER JOIN email_campaign_profiles ON email_campaign_profiles.id = email_campaigns.email_campaign_profile_id
        LEFT JOIN page ON page.page_id = email_campaign_profiles.page_id
        WHERE
            " . pg_campaign_present_waiting_sql() . "
            AND (email_campaign_profiles.enabled = '1')
            AND (email_campaign_profiles.action = email_campaigns.action)
            AND ((email_campaign_profiles.action_item_id = 0) OR (email_campaign_profiles.action_item_id = email_campaigns.action_item_id))
            AND " . $condition . "
        ORDER BY email_campaigns.start_time, email_campaigns.id
        LIMIT " . (int) $limit);
}

/**
 * The action's fields and the data its page's own code reads, built again
 * from the record as it is now. Null when the record is gone.
 *
 * @param array $row
 * @return array|null fields, data, person and booking (a booking's:
 *                    pg_booking_message_person(), pg_booking_message_context())
 */
function pg_campaign_present_action_data(array $row)
{
    $action = (string) $row['action'];

    if (in_array($action, pg_credit_mail_actions(), true)) {
        $content = pg_credit_mail_content((int) $row['action_item_id']);

        return $content ? array('fields' => $content['fields'], 'data' => array('store_credit' => $content['card'])) : null;
    }

    if ($action === 'access_ending') {
        $fields = pg_access_ending_present_fields((int) $row['order_id'], (int) $row['action_item_id']);

        return $fields ? array('fields' => $fields, 'data' => array()) : null;
    }

    if (strncmp($action, 'booking_', 8) === 0) {
        $booking = pg_booking_message_row((int) $row['action_item_id']);

        if (!is_array($booking)) {
            return null;
        }

        $context = pg_booking_message_context($booking);
        $values = pg_booking_message_values($booking, $context);
        $values['service'] = pg_tr_data_text($values['service']);

        return array(
            'fields' => pg_booking_mail_fields($values),
            'data'   => array('booking' => $booking),
            'person' => pg_booking_message_person($booking),
            'booking' => $context,
        );
    }

    if ($action === 'order_review_request') {
        $order_number = db_value("SELECT order_number FROM orders WHERE id = '" . (int) $row['order_id'] . "'");
        $detail_page = (string) pg_sw_catalog_detail_page_name(0);
        $targets = ($order_number && ($detail_page !== '')) ? pg_review_request_targets_left((int) $row['order_id'], pg_review_request_targets((int) $row['order_id'])) : array();
        $links = pg_review_request_links($targets, $detail_page);

        return $links ? array(
            'fields' => pg_review_request_fields($order_number, $links),
            'data'   => array('order_id' => (int) $row['order_id'], 'review_targets' => $targets),
        ) : null;
    }

    return array('fields' => array(), 'data' => array());
}

/**
 * The profile's page as an automatic campaign carries it, before the
 * action's fields are filled: the steps of create_auto_email_campaigns().
 *
 * @param array $row
 * @param array $data
 * @return string
 */
function pg_campaign_present_page_body(array $row, array $data)
{
    require_once(PG_FUNCTIONS_DIR . '/get_page_content.php');

    $script_base = URL_SCHEME . HOSTNAME_SETTING . OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY;
    $body = pg_mail_decode_merge_fields(get_page_content($row['profile_page_id'], '', '', 'preview', true, array('email_sent' => true) + (array) $data));
    // Drawn in a member of staff's request it carries nothing of their session.
    $body = pg_email_campaign_without_token($body, (string) ($_SESSION['software']['token'] ?? ''));
    $body = pg_auto_campaign_page_translated(pg_mail_merge_address_hrefs($body));
    $body = pg_mail_page_absolute_links($body, URL_SCHEME . HOSTNAME_SETTING);
    $commercial = '';

    if ($row['profile_purpose'] === 'commercial') {
        // The code keeps the moment the campaign was made: the statistics
        // see one campaign, however often its text is taken again.
        $body = pg_mail_page_tracking_codes($body, pg_mail_page_tracking_code($row['page_name'], (int) $row['created_timestamp']), HOSTNAME_SETTING);
        $commercial = pg_auto_campaign_commercial_footer_html(pg_mail_organization(), $script_base);
    }

    $footer = '<div class="software_email_footer" style="font-family: arial; font-size: 11px; color: #666666; text-align: center; background-color: #ffffff; padding: 5px; margin-top: 15px">
        <a href="' . $script_base . '/view_email_campaign.php?r=<reference_code></reference_code>" style="color: #666666">' . pg_site_lang(function () { return lang('View this email at our site'); }, true) . '</a><br>
        ' . $commercial . '
    </div>
    </body>';

    return (string) preg_replace_callback('/<\/body>/i', function () use ($footer) {
        return $footer;
    }, $body);
}

/**
 * The text a waiting campaign would be given if its action happened now:
 * subject, format, body, page_id and purpose. Null when it cannot be made
 * faithfully, and the campaign keeps the text it has: the page or the record
 * is gone, a field cannot be filled any more, or the page reads the person.
 *
 * @param array $row    pg_campaign_present_rows() row
 * @param array $drawn  bodies drawn in this run, shared by the campaigns of
 *                      a profile whose page takes nothing of the person
 * @return array|null
 */
function pg_campaign_present_text(array $row, array &$drawn)
{
    $html = ($row['profile_format'] === 'html');
    $code = '';

    if ($html) {
        if ($row['page_name'] === null) {
            return null;
        }

        $key = 'code ' . (int) $row['profile_page_id'];
        $drawn[$key] = $drawn[$key] ?? pg_campaign_present_page_code((int) $row['profile_page_id']);

        // In a member of staff's request such a page would show that member's
        // own cart or account; the job draws it as the action did.
        if (pg_campaign_present_page_reads_person($row['page_type'], $drawn[$key])
            && (!pg_campaign_present_page_from_record($row['action']) || !pg_cron_is_background_run())) {
            return null;
        }
    }

    $language = pg_campaign_present_language($row);

    if ($language !== '') {
        pg_auto_campaign_renderer_language();
    }

    // The subject and the plain-text body in the order's language, before a
    // field is filled in, as create_auto_email_campaigns() writes them.
    if (($language !== '') && ((int) $row['order_id'] > 0)) {
        $words = pg_tr_in_language($language, function () use ($row) {
            return pg_auto_campaign_words_translated(array('subject' => $row['profile_subject'], 'format' => $row['profile_format'], 'body' => $row['profile_body']), $row['order_id']);
        });
        $row['profile_subject'] = $words['subject'];
        $row['profile_body'] = $words['body'];
    }

    $build = function () use ($row, $html, $language, &$drawn) {
        $action = pg_campaign_present_action_data($row);

        if ($action === null) {
            return null;
        }

        if (isset($action['booking'])) {
            $words = pg_booking_mail_words_read($row['action'], array('subject' => $row['profile_subject'], 'format' => $row['profile_format'], 'body' => $row['profile_body']));
            $row['profile_subject'] = $words['subject'];
            $row['profile_body'] = $words['body'];
        }

        $subject = isset($action['person']) ? pg_booking_mail_subject($row['profile_subject'], $action['person']) : (string) $row['profile_subject'];
        $body = isset($action['booking']) ? pg_booking_mail_body($row['profile_body'], $action['booking']['closed'], $action['booking']['contact'], $action['booking']['order_ended']) : (string) $row['profile_body'];

        if ($html) {
            $key = implode(' ', array('body', (int) $row['email_campaign_profile_id'], $language, ($row['profile_purpose'] === 'commercial') ? (int) $row['created_timestamp'] : 0));
            $body = $drawn[$key] ?? pg_campaign_present_page_body($row, $action['data']);

            if (!$action['data']) {
                $drawn[$key] = $body;
            }
        }

        if ($action['fields']) {
            $subject = replace_variables(array('content' => $subject, 'fields' => $action['fields'], 'format' => 'plain_text'));
            $body = replace_variables(array('content' => $body, 'fields' => $action['fields'], 'format' => $row['profile_format']));
        } elseif (pg_campaign_present_fields_lost($row['action']) && pg_campaign_present_names_action_field($subject . "\n" . $body)) {
            return null;
        }

        return array(
            'subject' => $subject,
            'format'  => $row['profile_format'],
            'body'    => $body,
            'page_id' => $html ? (int) $row['profile_page_id'] : 0,
            'purpose' => $row['profile_purpose'],
        );
    };

    $level = ob_get_level();

    try {
        return ($language !== '') ? pg_tr_in_language($language, $build) : pg_site_lang($build);
    } catch (\Throwable $exception) {
        // Code on the page threw: what it had begun to print is dropped.
        while (ob_get_level() > $level) {
            ob_end_clean();
        }

        log_activity(pg_log_lang(array(
            'string' => 'Campaign {var:1} keeps the text it had, because its profile\'s present text could not be prepared: {var:2}',
            'vars'   => array((int) $row['id'], $exception->getMessage()),
        )), 'UNKNOWN');

        return null;
    }
}

/**
 * The columns that differ between a campaign and what its profile says now
 * (pure). The sender always follows; the text follows as a whole or not at
 * all, so a new subject never stands over an old body.
 *
 * @param array      $row
 * @param array|null $text pg_campaign_present_text()
 * @return array column => new value
 */
function pg_campaign_present_changes(array $row, $text)
{
    $present = is_array($text) ? $text : array();

    foreach (array('from_name', 'from_email_address', 'reply_email_address', 'bcc_email_address') as $column) {
        $present[$column] = (string) $row['profile_' . $column];
    }

    return array_filter($present, function ($value, $column) use ($row) {
        return (string) $value !== (string) $row[$column];
    }, ARRAY_FILTER_USE_BOTH);
}

/**
 * Gives the waiting campaigns of a condition their profile's present text.
 *
 * @param string $condition on email_campaigns
 * @param int    $limit     campaigns at most
 * @param int    $seconds   0 for no time limit
 * @return int campaigns written
 */
function pg_campaign_present_refresh($condition, $limit, $seconds = 0)
{
    $started = microtime(true);
    $drawn = array();
    $written = 0;

    foreach (pg_campaign_present_rows($condition, $limit) as $row) {
        if (($seconds > 0) && ((microtime(true) - $started) > $seconds)) {
            break;
        }

        $changes = pg_campaign_present_changes($row, pg_campaign_present_text($row, $drawn));

        if (!$changes) {
            continue;
        }

        // Asked again in the write: changed by hand or sent meanwhile, it
        // stays as it is.
        $result = db_q(
            "UPDATE email_campaigns SET " . implode(' = ?, ', array_keys($changes)) . " = ?
            WHERE (email_campaigns.id = ?) AND " . pg_campaign_present_waiting_sql(),
            array_merge(array_map('strval', array_values($changes)), array((string) $row['id'])));

        if ($result && (mysqli_affected_rows(db::$con) > 0)) {
            $written++;
        }
    }

    return $written;
}

/**
 * The campaigns the job is about to send, in the order it takes them.
 *
 * @param int $number recipients of one run
 * @return int campaigns written
 */
function pg_campaign_present_refresh_due($number)
{
    return pg_campaign_present_refresh(
        "(email_campaigns.status = 'ready')
        AND (email_campaigns.start_time <= NOW())
        AND EXISTS (
            SELECT 1 FROM email_recipients
            WHERE (email_recipients.email_campaign_id = email_campaigns.id)
            AND (email_recipients.complete = '0')" . (pg_email_retry_ready() ? " AND (email_recipients.next_attempt_at <= UNIX_TIMESTAMP())" : '') . ")",
        $number);
}

/**
 * Everything waiting from a profile just saved, the first due first, within
 * PG_CAMPAIGN_PRESENT_SECONDS; the send takes the rest.
 *
 * @param int $profile_id
 * @return int campaigns written
 */
function pg_campaign_present_refresh_profile($profile_id)
{
    $of_profile = "(email_campaigns.email_campaign_profile_id = '" . (int) $profile_id . "')";

    return pg_campaign_present_refresh($of_profile, PG_CAMPAIGN_PRESENT_BATCH, PG_CAMPAIGN_PRESENT_SECONDS);
}

/**
 * One campaign, before it is shown to staff.
 *
 * @param int $campaign_id
 * @return int campaigns written
 */
function pg_campaign_present_refresh_one($campaign_id)
{
    return pg_campaign_present_refresh("(email_campaigns.id = '" . (int) $campaign_id . "')", 1);
}
