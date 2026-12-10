<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The MailChimp sync's opt-out step (mailchimp.php, mailchimp_sync_opt_outs()):
 * an address whose contacts are all opted out on the site is set to
 * unsubscribed in the MailChimp audience, once per opt-out.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Addresses one run sends when Limit Sync is empty. */
const PG_MAILCHIMP_OPT_OUT_BATCH = 1000;

/** The config_text rows that record the addresses already sent, by hash prefix. */
const PG_MAILCHIMP_OPT_OUT_ROW = 'mailchimp_opt_out_sent_';

/**
 * The addresses whose contacts are all opted out, the reading the campaign
 * send uses for an address (pg_email_campaign_address_refused()): some
 * contact has the address and none of its contacts is opted in. Pure.
 *
 * @return string
 */
function pg_mailchimp_opt_out_query()
{
    return "SELECT DISTINCT out_contact.email_address AS address
        FROM contacts AS out_contact
        WHERE
            (out_contact.opt_in = '0')
            AND (out_contact.email_address <> '')
            AND NOT EXISTS (
                SELECT 1 FROM contacts AS in_contact
                WHERE
                    (in_contact.email_address = out_contact.email_address)
                    AND (in_contact.opt_in = '1'))";
}

/**
 * The query's rows as addresses: trimmed, lower-cased, once each, only what
 * reads as an address. Pure.
 *
 * @param mixed $rows rows with 'address', or false for a failed query
 * @return string[]
 */
function pg_mailchimp_opt_out_addresses($rows)
{
    $addresses = array();

    if (!is_array($rows)) {
        return array();
    }

    foreach ($rows as $row) {
        $address = strtolower(trim((string) (isset($row['address']) ? $row['address'] : '')));

        if (($address === '') || (strpos($address, '@') === false) || preg_match('/\s/', $address)) {
            continue;
        }

        $addresses[$address] = true;
    }

    return array_keys($addresses);
}

/**
 * MailChimp's id of an audience member: the MD5 of the lower-cased address. Pure.
 *
 * @param string $address
 * @return string
 */
function pg_mailchimp_member_hash($address)
{
    return md5(strtolower(trim((string) $address)));
}

/**
 * The request that reads a member's status; a missing member (404) is not
 * logged or mailed. Pure.
 *
 * @param string $list_id
 * @param string $address
 * @return array for mailchimp_request()
 */
function pg_mailchimp_opt_out_status_request($list_id, $address)
{
    return array(
        'path' => '/lists/' . $list_id . '/members/' . pg_mailchimp_member_hash($address) . '?fields=status',
        'quiet' => true,
    );
}

/**
 * The request that sets a member to unsubscribed. A PATCH: it changes an
 * existing member only, where a PUT would add the address to the audience.
 * Pure.
 *
 * @param string $list_id
 * @param string $address
 * @return array for mailchimp_request()
 */
function pg_mailchimp_opt_out_request($list_id, $address)
{
    return array(
        'method' => 'patch',
        'path' => '/lists/' . $list_id . '/members/' . pg_mailchimp_member_hash($address),
        'data' => array('status' => 'unsubscribed'),
        'quiet' => true,
    );
}

/**
 * Whether a member with this status is set to unsubscribed: one that may
 * still get mail. Unsubscribed, cleaned and archived members are left as
 * they are. Pure.
 *
 * @param mixed $status the member's status in MailChimp
 * @return bool
 */
function pg_mailchimp_opt_out_should_patch($status)
{
    return in_array((string) $status, array('subscribed', 'pending', 'transactional'), true);
}

/**
 * Whether a mailchimp_request() answer is MailChimp's 404: the address is no
 * member of the audience. Pure.
 *
 * @param array $response
 * @return bool
 */
function pg_mailchimp_answer_missing($response)
{
    return is_array($response)
        && isset($response['status'], $response['mailchimp_response']['status'])
        && ($response['status'] === 'error')
        && ((int) $response['mailchimp_response']['status'] === 404);
}

/**
 * How many addresses one run sends: Limit Sync, or a fixed batch when it is
 * empty, so a site with many opt-outs is caught up over several runs. Pure.
 *
 * @param mixed $limit config.mailchimp_sync_limit
 * @return int
 */
function pg_mailchimp_opt_out_batch($limit)
{
    return ((int) $limit > 0) ? (int) $limit : PG_MAILCHIMP_OPT_OUT_BATCH;
}

/**
 * An address's key in the record of addresses already sent: the first ten
 * hex characters of its member hash. The first two name the config_text row,
 * the other eight are stored, so a row holds about 8,000 addresses and the
 * record about two million. Pure.
 *
 * @param string $address
 * @return string
 */
function pg_mailchimp_opt_out_key($address)
{
    return substr(pg_mailchimp_member_hash($address), 0, 10);
}

/**
 * The record read from its config_text rows. A value that is not whole
 * entries of eight hex characters reads as empty. Pure.
 *
 * @param array $rows name => value
 * @return array key => true
 */
function pg_mailchimp_opt_out_sent_keys(array $rows)
{
    $keys = array();

    foreach ($rows as $name => $value) {
        $name = (string) $name;
        $value = (string) $value;

        if ((strpos($name, PG_MAILCHIMP_OPT_OUT_ROW) !== 0) || !preg_match('/^[0-9a-f]*$/', $value) || (strlen($value) % 8)) {
            continue;
        }

        $prefix = substr($name, strlen(PG_MAILCHIMP_OPT_OUT_ROW));

        if (!preg_match('/^[0-9a-f]{2}$/', $prefix)) {
            continue;
        }

        foreach (str_split($value, 8) as $entry) {
            if ($entry !== '') {
                $keys[$prefix . $entry] = true;
            }
        }
    }

    return $keys;
}

/**
 * The config_text rows that hold a record: name => value, sorted entries.
 * A row read before that now holds no address comes back as '', which
 * pg_config_text_save() removes. Pure.
 *
 * @param array $keys key => true
 * @param string[] $old_names the rows read before
 * @return array name => value
 */
function pg_mailchimp_opt_out_sent_rows(array $keys, array $old_names)
{
    $rows = array();

    foreach ($old_names as $name) {
        $rows[(string) $name] = array();
    }

    $sorted = array_keys($keys);
    sort($sorted, SORT_STRING);

    foreach ($sorted as $key) {
        $key = (string) $key;
        $rows[PG_MAILCHIMP_OPT_OUT_ROW . substr($key, 0, 2)][] = substr($key, 2, 8);
    }

    foreach ($rows as $name => $entries) {
        $rows[$name] = implode('', $entries);
    }

    return $rows;
}

/**
 * What a run does: 'push', the opted-out addresses not sent yet, at most
 * $batch of them; 'kept', the record's keys of addresses still opted out.
 * An address that opted in again leaves the record, so its next opt-out is
 * sent again. Pure.
 *
 * @param string[] $addresses the opted-out addresses now
 * @param array $sent the record, key => true
 * @param int $batch
 * @return array
 */
function pg_mailchimp_opt_out_plan(array $addresses, array $sent, $batch)
{
    $push = array();
    $kept = array();

    foreach ($addresses as $address) {
        $key = pg_mailchimp_opt_out_key($address);

        if (isset($sent[$key])) {
            $kept[$key] = true;
        } elseif (count($push) < (int) $batch) {
            $push[] = $address;
        }
    }

    return array('push' => $push, 'kept' => $kept);
}

/**
 * The site log line of a run, '' when no member was changed.
 *
 * @param int $count members set to unsubscribed
 * @return string
 */
function pg_mailchimp_opt_out_log_message($count)
{
    if ((int) $count < 1) {
        return '';
    }

    if ((int) $count === 1) {
        return lang('1 address opted out on the site was set to unsubscribed in MailChimp.');
    }

    return lang(array('string' => '{var:1} addresses opted out on the site were set to unsubscribed in MailChimp.', 'vars' => pg_format_number((int) $count, 0)));
}

/**
 * Whether a settings save that changes the List ID drops the record: it
 * lists the addresses sent to the old audience, so with it kept the new
 * audience would never get those opt-outs. Pure.
 *
 * @param string $old_list the List ID stored before the save
 * @param string $new_list the List ID saved
 * @return bool
 */
function pg_mailchimp_opt_out_record_stale($old_list, $new_list)
{
    return (string) $old_list !== (string) $new_list;
}

/**
 * Drops the record of addresses already sent, so the next run sends every
 * opted-out address again.
 */
function pg_mailchimp_opt_out_forget()
{
    if (!pg_schema_has('config_text')) {
        return;
    }

    db_q("DELETE FROM config_text WHERE name LIKE ?", array(escape_like(PG_MAILCHIMP_OPT_OUT_ROW) . '%'));
}
