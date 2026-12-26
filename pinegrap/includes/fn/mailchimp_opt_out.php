<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The MailChimp sync's opt-out step (mailchimp.php, mailchimp_sync_opt_outs()):
 * an address whose contacts are all opted out on the site is set to
 * unsubscribed in the MailChimp audience, once per opt-out, and so is an
 * address those contacts moved off. mailchimp.php loads
 * email_address_moved.php, which reads the moves.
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
 * The addresses that refused: one of their contacts did
 * (pg_contact_refused_sql()) and none is opted in. The campaign send leaves
 * out an address nobody asked as well (pg_email_campaign_address_refused());
 * MailChimp is not told to unsubscribe that one. An address comes once for
 * each contact: a DISTINCT would drop one that differs by an accent alone.
 *
 * @return string
 */
function pg_mailchimp_opt_out_query()
{
    return "SELECT out_contact.email_address AS address
        FROM contacts AS out_contact
        WHERE
            " . pg_contact_refused_sql('out_contact') . "
            AND (out_contact.email_address <> '')
            AND NOT EXISTS (
                SELECT 1 FROM contacts AS in_contact
                WHERE
                    " . pg_email_address_outer_sql('in_contact.email_address', 'out_contact.email_address', 'out_contact.id') . "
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
 * The audit trail's lines in which a person changed the e-mail address of a
 * contact on the site, with the address the contact has now. An address
 * staff corrected may have been a stranger's, so only the site's lines are
 * read. Pure.
 *
 * @return string
 */
function pg_mailchimp_moved_query()
{
    return "SELECT
            audit_log.entity_id,
            audit_log.before_json,
            audit_log.after_json,
            contacts.email_address AS address_now
        FROM audit_log
        INNER JOIN contacts ON contacts.id = audit_log.entity_id
        WHERE
            (audit_log.entity_type = 'contact')
            AND (audit_log.action = 'update')
            AND (audit_log.source = 'site')
            AND (audit_log.before_json LIKE '%\"email_address\"%')";
}

/**
 * The addresses opted-out contacts moved off, each with those contacts. An
 * address counts only when every contact that left it has an opted-out
 * address now. Pure.
 *
 * @param mixed $rows pg_mailchimp_moved_query()'s rows, or false for a failed query
 * @param string[] $opted_out pg_mailchimp_opt_out_addresses()
 * @return array address => contact ids
 */
function pg_mailchimp_opt_out_former($rows, array $opted_out)
{
    if (!is_array($rows)) {
        return array();
    }

    $opted_out = array_fill_keys($opted_out, true);
    $lines = array();
    $refuses = array();

    foreach ($rows as $row) {
        $before = json_decode((string) $row['before_json'], true);

        if (!is_array($before) || !isset($before['email_address']) || !is_string($before['email_address'])) {
            continue;
        }

        $now = pg_mailchimp_opt_out_addresses(array(array('address' => $row['address_now'])));
        $refuses[(int) $row['entity_id']] = $now && isset($opted_out[$now[0]]);

        foreach (pg_mailchimp_opt_out_addresses(array(array('address' => $before['email_address']))) as $address) {
            if (!isset($opted_out[$address])) {
                $lines[$address][] = $row;
            }
        }
    }

    $former = array();

    foreach ($lines as $address => $address_rows) {
        $ids = pg_email_moved_from_in($address_rows, $address);

        foreach ($ids as $id) {
            if (!$refuses[$id]) {
                continue 2;
            }
        }

        if ($ids) {
            $former[$address] = $ids;
        }
    }

    return $former;
}

/**
 * The former addresses nobody else uses today: no contact has the address,
 * and no account but one of a contact that moved off it. Pure.
 *
 * @param array $former pg_mailchimp_opt_out_former()
 * @param array $contacts rows with 'email_address'
 * @param array $users rows with 'user_email' and 'user_contact'
 * @return string[]
 */
function pg_mailchimp_opt_out_unused(array $former, array $contacts, array $users)
{
    foreach ($contacts as $contact) {
        unset($former[strtolower(trim((string) $contact['email_address']))]);
    }

    foreach ($users as $user) {
        $address = strtolower(trim((string) $user['user_email']));

        if (isset($former[$address]) && !in_array((int) $user['user_contact'], $former[$address], true)) {
            unset($former[$address]);
        }
    }

    return array_keys($former);
}

/**
 * The addresses to set to unsubscribed beside the opted-out ones: those
 * their contacts moved off on the site and nobody else uses today.
 *
 * @param string[] $opted_out pg_mailchimp_opt_out_addresses()
 * @return string[]
 */
function pg_mailchimp_opt_out_moved(array $opted_out)
{
    if (!$opted_out || !pg_audit_ready()) {
        return array();
    }

    $addresses = array();

    foreach (array_chunk(pg_mailchimp_opt_out_former(db_items(pg_mailchimp_moved_query()), $opted_out), 500, true) as $former) {
        $list = array_map('strval', array_keys($former));

        $addresses = array_merge($addresses, pg_mailchimp_opt_out_unused(
            $former,
            db_items("SELECT email_address FROM contacts WHERE " . pg_email_addresses_sql('email_address', $list)),
            db_items("SELECT user_email, user_contact FROM user WHERE " . pg_email_addresses_sql('user_email', $list))));
    }

    return $addresses;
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
