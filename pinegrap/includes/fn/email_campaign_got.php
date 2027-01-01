<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * New Campaign's "People who got a campaign": the recipients an earlier
 * campaign really reached, as the recipients of the next one, so a
 * correction goes to them and to nobody else. The campaigns that may be
 * chosen (the picker's kind email_campaign_got), who got one, who of them a
 * new campaign may still be sent to, and the line that says how many and
 * why the rest are left out. Edit Campaign's "Send a correction" opens New
 * Campaign with the choice filled in.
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

/**
 * The condition of a recipient the mail really went out for. A row the send
 * gave up on, or skipped for a blocked address, is complete as well, and
 * failed. Pure.
 *
 * @param bool $retry_ready pg_email_retry_ready(): the failed column exists
 * @return string
 */
function pg_email_campaign_got_condition($retry_ready)
{
    return "(email_recipients.complete = '1')" . ($retry_ready ? " AND (email_recipients.failed = '0')" : '');
}

/**
 * The statuses a campaign may be chosen in: finished, stopped or cancelled.
 * One still scheduled or being sent reaches more people while the next is
 * written. Pure.
 *
 * @return string[]
 */
function pg_email_campaign_got_statuses()
{
    return array('complete', 'paused', 'cancelled');
}

/**
 * Whether a person may choose a campaign: a manual one (an automatic
 * campaign is one message to one person) that is not going out, for a role 3
 * user only one they made, as Edit Campaign opens only those. Pure.
 *
 * @param array|null $row  type, status, created_user_id
 * @param array      $user id, role
 * @return bool
 */
function pg_email_campaign_got_allowed($row, $user)
{
    if (!is_array($row) || ((string) $row['type'] !== 'manual') || !in_array((string) $row['status'], pg_email_campaign_got_statuses(), true)) {
        return false;
    }

    return ((int) $user['role'] < 3) || ((int) $row['created_user_id'] === (int) $user['id']);
}

/**
 * The WHERE of the campaigns a person may choose: those
 * pg_email_campaign_got_allowed() lets through that reached somebody.
 *
 * @param array $user id, role
 * @return string
 */
function pg_email_campaign_got_where($user)
{
    return "(email_campaigns.type = 'manual')
        AND (email_campaigns.status IN ('" . implode("', '", pg_email_campaign_got_statuses()) . "'))"
        . (((int) $user['role'] < 3) ? '' : "
        AND (email_campaigns.created_user_id = '" . (int) $user['id'] . "')") . "
        AND EXISTS (
            SELECT 1
            FROM email_recipients
            WHERE (email_recipients.email_campaign_id = email_campaigns.id) AND " . pg_email_campaign_got_condition(pg_email_retry_ready()) . ")";
}

/**
 * Whether the person has a campaign to choose, so the field is drawn.
 *
 * @param array $user
 * @return bool
 */
function pg_email_campaign_got_any($user)
{
    return (bool) db_value("SELECT email_campaigns.id FROM email_campaigns WHERE " . pg_email_campaign_got_where($user) . " LIMIT 1");
}

/**
 * The chosen campaign's id, 0 when the person may not choose it.
 *
 * @param array $user
 * @param mixed $id as the form or the address gives it
 * @return int
 */
function pg_email_campaign_got_id($user, $id)
{
    $id = is_scalar($id) ? (int) $id : 0;

    if ($id < 1) {
        return 0;
    }

    return (int) db_value("SELECT email_campaigns.id FROM email_campaigns WHERE (email_campaigns.id = '" . $id . "') AND " . pg_email_campaign_got_where($user));
}

/**
 * The value of email_campaigns.action on a manual campaign made for the
 * people who got another; action_item_id is that campaign's id. No campaign
 * profile can be given it (pg_email_campaign_profile_actions()). Pure.
 *
 * @return string
 */
function pg_email_campaign_got_action()
{
    return 'campaign_received';
}

/**
 * The campaign whose people a campaign was made for, 0 for any other. Pure.
 *
 * @param string|null     $action
 * @param int|string|null $action_item_id
 * @return int
 */
function pg_email_campaign_got_source($action, $action_item_id)
{
    return ((string) $action === pg_email_campaign_got_action()) ? max(0, (int) $action_item_id) : 0;
}

/**
 * A campaign and the campaigns its people came from, back to the first: a
 * correction of a correction. Twenty steps at most, and a ring ends. Pure.
 *
 * @param int      $campaign_id
 * @param int      $source_id   pg_email_campaign_got_source()
 * @param callable $read        campaign id => its source's id, 0 for none
 * @return int[]
 */
function pg_email_campaign_got_chain($campaign_id, $source_id, $read)
{
    $ids = array((int) $campaign_id);
    $source_id = (int) $source_id;

    while (($source_id > 0) && !in_array($source_id, $ids, true) && (count($ids) <= 20)) {
        $ids[] = $source_id;
        $source_id = (int) $read($source_id);
    }

    return $ids;
}

/**
 * The campaigns whose contact groups are the lists a campaign was sent to:
 * its own and those of the campaigns its people came from. Read once a
 * request for each campaign, as the send asks for every recipient. A
 * deleted campaign took its groups with it: the lists behind it are not
 * known any more.
 *
 * @param int             $campaign_id
 * @param string|null     $action
 * @param int|string|null $action_item_id
 * @return int[]
 */
function pg_email_campaign_got_list_ids($campaign_id, $action, $action_item_id)
{
    static $known = array();

    $campaign_id = (int) $campaign_id;
    $source_id = pg_email_campaign_got_source($action, $action_item_id);

    if ($source_id === 0) {
        return array($campaign_id);
    }

    $key = $campaign_id . ':' . $source_id;

    if (!isset($known[$key])) {
        $known[$key] = pg_email_campaign_got_chain($campaign_id, $source_id, function ($id) {
            $row = db_item("SELECT action, action_item_id FROM email_campaigns WHERE id = '" . (int) $id . "'");

            return $row ? pg_email_campaign_got_source($row['action'], $row['action_item_id']) : 0;
        });
    }

    return $known[$key];
}

/**
 * Edit Campaign's words for the campaign the people came from: its subject
 * with a link when the person may open it.
 *
 * @param int   $source_id
 * @param array $user
 * @return string HTML
 */
function pg_email_campaign_got_source_html($source_id, $user)
{
    $source_id = (int) $source_id;
    $row = db_item("SELECT subject, created_user_id FROM email_campaigns WHERE id = '" . $source_id . "'");

    if (!$row) {
        return h(lang('A campaign that was deleted since'));
    }

    if (((int) $user['role'] >= 3) && ((int) $row['created_user_id'] !== (int) $user['id'])) {
        return h(lang('A campaign you may not open'));
    }

    $subject = trim((string) $row['subject']);

    return '<a href="edit_email_campaign.php?id=' . $source_id . '">' . h(($subject !== '') ? $subject : '#' . $source_id) . '</a>';
}

/**
 * Sorts the people a campaign reached into those a new one goes to and those
 * left out, with the reason. An address counts once, however many rows or
 * contacts it has. The reasons, the first that holds:
 *
 *   gone       no contact has the address any more
 *   group      none of its contacts is in a contact group the person may use
 *   opted_out  a commercial campaign and no usable contact is opted in, or
 *              the person left the lists the first campaign was sent to, or
 *              refused in İYS
 *   blocked    mail to the address is stopped (a bounce or a complaint)
 *
 * An address typed into the first campaign is stored without a contact and
 * is sent as entered again: it is left out only when it is blocked or its
 * contacts said no to a commercial one. Pure.
 *
 * @param array  $rows    a row per recipient and contact with its address:
 *                        email_address, stored_contact_id, contact_id (null
 *                        without a contact), opt_in, refused, iys_refused
 * @param string $purpose commercial or transactional
 * @param array  $facts   bounced (mail of the first campaign came back),
 *                        blocked, left_lists: address => true; reach:
 *                        contact id => true, or null for every contact
 * @return array total, recipients, contact_ids (address => id), left
 *               (reason => count, only those that are not zero)
 */
function pg_email_campaign_got_sort($rows, $purpose, $facts = array())
{
    $facts += array('bounced' => array(), 'blocked' => array(), 'left_lists' => array(), 'reach' => null);
    $asks = pg_email_campaign_opt_in_required($purpose);
    $people = array();

    foreach ((array) $rows as $row) {
        $address = mb_strtolower((string) $row['email_address']);

        if (($address === '') || isset($facts['bounced'][$address])) {
            continue;
        }

        if (!isset($people[$address])) {
            $people[$address] = array('typed' => true, 'known' => false, 'reached' => false, 'any_in' => false, 'refused' => false, 'iys' => false, 'contact' => 0, 'own' => false);
        }

        $person = &$people[$address];
        $stored = (int) $row['stored_contact_id'];
        $person['typed'] = $person['typed'] && ($stored === 0);
        $contact_id = (int) $row['contact_id'];

        if ($contact_id > 0) {
            $opted_in = ((int) $row['opt_in'] === 1);
            $person['known'] = true;
            $person['any_in'] = $person['any_in'] || $opted_in;
            $person['refused'] = $person['refused'] || !empty($row['refused']);
            $person['iys'] = $person['iys'] || !empty($row['iys_refused']);

            if (($facts['reach'] === null) || isset($facts['reach'][$contact_id])) {
                $person['reached'] = true;

                // The contact the first campaign was sent for comes before
                // another with the same address.
                if ((!$asks || $opted_in) && (($person['contact'] === 0) || (!$person['own'] && ($contact_id === $stored)))) {
                    $person['contact'] = $contact_id;
                    $person['own'] = ($contact_id === $stored);
                }
            }
        }

        unset($person);
    }

    $sorted = array('total' => count($people), 'recipients' => array(), 'contact_ids' => array(), 'left' => array());
    $left = array('gone' => 0, 'group' => 0, 'opted_out' => 0, 'blocked' => 0);

    foreach ($people as $address => $person) {
        $address = (string) $address;
        $reason = '';

        if ($person['typed']) {
            if ($asks && (($person['refused'] && !$person['any_in']) || $person['iys'])) {
                $reason = 'opted_out';
            }
        } elseif (!$person['known']) {
            $reason = 'gone';
        } elseif (!$person['reached']) {
            $reason = 'group';
        } elseif ($asks && (($person['contact'] === 0) || $person['iys'] || isset($facts['left_lists'][$address]))) {
            $reason = 'opted_out';
        }

        if (($reason === '') && isset($facts['blocked'][$address])) {
            $reason = 'blocked';
        }

        if ($reason !== '') {
            $left[$reason]++;
            continue;
        }

        $sorted['recipients'][] = $address;

        if (!$person['typed']) {
            $sorted['contact_ids'][$address] = $person['contact'];
        }
    }

    $sorted['left'] = array_filter($left);

    return $sorted;
}

/**
 * The recipients a campaign reached, each beside every contact with its
 * address. One query, however many there are.
 *
 * @param int $campaign_id
 * @return array|false rows of pg_email_campaign_got_sort()
 */
function pg_email_campaign_got_rows($campaign_id)
{
    $refused = pg_contact_refused_sql('contacts');
    $iys = pg_email_campaign_got_iys_on() ? "(contacts.iys_email_status = 'refused')" : '0';
    $result = db_q(
        "SELECT
            email_recipients.email_address,
            email_recipients.contact_id AS stored_contact_id,
            contacts.id AS contact_id,
            contacts.opt_in,
            (" . $refused . ") AS refused,
            " . $iys . " AS iys_refused
        FROM email_recipients
        LEFT JOIN contacts ON " . pg_email_address_columns_sql('contacts.email_address', 'email_recipients.email_address') . "
        WHERE (email_recipients.email_campaign_id = ?) AND " . pg_email_campaign_got_condition(pg_email_retry_ready()) . "
        ORDER BY email_recipients.id, contacts.id",
        array((string) (int) $campaign_id));

    if ($result === false) {
        return false;
    }

    $rows = array();

    while ($row = mysqli_fetch_assoc($result)) {
        $rows[] = $row;
    }

    return $rows;
}

/**
 * Whether the send leaves out the addresses refused in İYS (the module is
 * loaded only where mail is sent).
 *
 * @return bool
 */
function pg_email_campaign_got_iys_on()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/iys/client.php');

    return pg_iys_email_on();
}

/**
 * What pg_email_campaign_got_sort() is told beside the rows: the mail of the
 * campaign that came back, the addresses mail is stopped for, those who left
 * the campaign's lists, and for a role 3 user the contacts in the groups
 * they may use.
 *
 * @param array $user
 * @param int   $campaign_id
 * @param array $rows pg_email_campaign_got_rows()
 * @return array bounced, blocked, left_lists, reach
 */
function pg_email_campaign_got_facts($user, $campaign_id, $rows)
{
    $campaign_id = (int) $campaign_id;
    $facts = array('bounced' => array(), 'blocked' => array(), 'left_lists' => pg_email_campaign_got_left_lists($campaign_id), 'reach' => null);

    if (pg_mail_bounces_ready()) {
        // The record keeps an address in its own spelling (its domain in
        // punycode), so each recipient is looked up by that key.
        $keys = array();

        foreach ($rows as $row) {
            $address = mb_strtolower((string) $row['email_address']);

            if (!isset($keys[$address])) {
                $keys[$address] = pg_mail_bounce_address($address);
            }
        }

        $came_back = array();

        foreach (db_values("SELECT address FROM mail_bounces WHERE (campaign_id = '" . $campaign_id . "') AND (kind IN ('hard', 'soft'))") as $address) {
            $came_back[pg_mail_bounce_address((string) $address)] = true;
        }

        $blocked = array();

        foreach (array_chunk(array_values(array_unique(array_filter($keys, 'strlen'))), 1000) as $chunk) {
            $blocked += pg_mail_bounce_blocked_among($chunk);
        }

        foreach ($keys as $address => $key) {
            if ($key === '') {
                continue;
            }

            if (isset($came_back[$key])) {
                $facts['bounced'][$address] = true;
            }

            if (isset($blocked[$key])) {
                $facts['blocked'][$address] = true;
            }
        }
    }

    if ((int) $user['role'] >= 3) {
        $facts['reach'] = array_fill_keys(array_map('intval', db_values(
            "SELECT DISTINCT contacts_contact_groups_xref.contact_id
            FROM users_contact_groups_xref
            INNER JOIN contacts_contact_groups_xref ON contacts_contact_groups_xref.contact_group_id = users_contact_groups_xref.contact_group_id
            INNER JOIN contacts ON contacts.id = contacts_contact_groups_xref.contact_id
            INNER JOIN email_recipients ON " . pg_email_address_columns_sql('contacts.email_address', 'email_recipients.email_address') . " AND (email_recipients.email_campaign_id = '" . $campaign_id . "')
            WHERE users_contact_groups_xref.user_id = '" . (int) $user['id'] . "'")), true);
    }

    return $facts;
}

/**
 * The recipients of a campaign who left its lists since: they unticked an
 * included subscription group and take mail from no included group any more,
 * as pg_email_campaign_left_lists() reads one recipient at the send. A
 * correction's lists are those of the campaigns it came from as well.
 * DISTINCT goes by the bytes: two addresses may differ by an accent alone.
 *
 * @param int $campaign_id
 * @return array address => true
 */
function pg_email_campaign_got_left_lists($campaign_id)
{
    $row = db_item("SELECT action, action_item_id FROM email_campaigns WHERE id = '" . (int) $campaign_id . "'");
    $list_ids = pg_email_campaign_got_list_ids($campaign_id, $row['action'] ?? '', $row['action_item_id'] ?? 0);
    $from =
        "FROM contact_groups_email_campaigns_xref
        INNER JOIN contact_groups ON contact_groups.id = contact_groups_email_campaigns_xref.contact_group_id
        INNER JOIN email_recipients ON email_recipients.email_campaign_id = '" . (int) $campaign_id . "'
        INNER JOIN contacts ON " . pg_email_address_columns_sql('contacts.email_address', 'email_recipients.email_address');
    $where = "(contact_groups_email_campaigns_xref.email_campaign_id IN ('" . implode("', '", $list_ids) . "')) AND (contact_groups_email_campaigns_xref.type = 'included')";
    $left = array();

    foreach (db_values(
        "SELECT DISTINCT CAST(email_recipients.email_address AS BINARY)
        " . $from . "
        INNER JOIN opt_in ON (opt_in.contact_id = contacts.id) AND (opt_in.contact_group_id = contact_groups.id)
        WHERE " . $where . " AND (contact_groups.email_subscription = 1) AND (opt_in.opt_in = 0)") as $address) {
        $left[mb_strtolower((string) $address)] = true;
    }

    if (!$left) {
        return array();
    }

    foreach (db_values(
        "SELECT DISTINCT CAST(email_recipients.email_address AS BINARY)
        " . $from . "
        INNER JOIN contacts_contact_groups_xref ON (contacts_contact_groups_xref.contact_group_id = contact_groups.id) AND (contacts_contact_groups_xref.contact_id = contacts.id)
        LEFT JOIN opt_in ON (opt_in.contact_id = contacts.id) AND (opt_in.contact_group_id = contact_groups.id)
        WHERE " . $where . "
            AND (contacts.opt_in = 1)
            AND ((contact_groups.email_subscription != 1) OR (opt_in.opt_in IS NULL) OR (opt_in.opt_in = 1))") as $address) {
        unset($left[mb_strtolower((string) $address)]);
    }

    return $left;
}

/**
 * The people a campaign reached, sorted for each purpose asked. The caller
 * has checked the campaign with pg_email_campaign_got_id().
 *
 * @param array    $user
 * @param int      $campaign_id
 * @param string[] $purposes
 * @return array|false purpose => pg_email_campaign_got_sort(), false when the
 *                     query failed
 */
function pg_email_campaign_got_people($user, $campaign_id, $purposes)
{
    $rows = pg_email_campaign_got_rows($campaign_id);

    if ($rows === false) {
        return false;
    }

    $facts = pg_email_campaign_got_facts($user, $campaign_id, $rows);
    $people = array();

    foreach ($purposes as $purpose) {
        $people[$purpose] = pg_email_campaign_got_sort($rows, $purpose, $facts);
    }

    return $people;
}

/**
 * How many of the people who got the campaign get the new one, and why the
 * rest do not, in one line of plain text. Pure but for lang().
 *
 * @param array $sorted pg_email_campaign_got_sort()
 * @return string
 */
function pg_email_campaign_got_line($sorted)
{
    $count = count($sorted['recipients']);

    if ($count === (int) $sorted['total']) {
        return lang(array('string' => 'Everyone who got it gets this one: {var:1}.', 'vars' => array(pg_format_number($count, 0))));
    }

    $left = array();

    foreach ($sorted['left'] as $reason => $number) {
        $number = array(pg_format_number((int) $number, 0));

        if ($reason === 'opted_out') {
            $left[] = lang(array('string' => '{var:1} opted out', 'vars' => $number));
        } elseif ($reason === 'blocked') {
            $left[] = lang(array('string' => '{var:1} not reachable after a bounce or complaint', 'vars' => $number));
        } elseif ($reason === 'gone') {
            $left[] = lang(array('string' => '{var:1} no longer in Contacts', 'vars' => $number));
        } else {
            $left[] = lang(array('string' => '{var:1} in no contact group you may use', 'vars' => $number));
        }
    }

    return lang(array('string' => '{var:1} of the {var:2} who got it get this one. Left out: {var:3}.', 'vars' => array(
        pg_format_number($count, 0),
        pg_format_number((int) $sorted['total'], 0),
        implode(', ', $left),
    )));
}

/**
 * The lines of a chosen campaign, one a purpose; the script shows the one of
 * the purpose chosen on the form.
 *
 * @param array  $user
 * @param int    $campaign_id checked with pg_email_campaign_got_id()
 * @param string $purpose     the purpose chosen now
 * @return string HTML
 */
function pg_email_campaign_got_lines_html($user, $campaign_id, $purpose)
{
    $people = pg_email_campaign_got_people($user, $campaign_id, array('commercial', 'transactional'));

    if ($people === false) {
        return h(lang('The people who got this campaign could not be counted.'));
    }

    $html = '';

    foreach ($people as $name => $sorted) {
        $html .= '<span data-pg-got-purpose="' . h($name) . '"' . (($name === $purpose) ? '' : ' hidden') . '>' . h(pg_email_campaign_got_line($sorted)) . '</span>';
    }

    return $html;
}

/**
 * The Recipients card's field: the campaign whose people get this one, and
 * the line under it. The screen prints pg_picker_script().
 *
 * @param array  $user
 * @param int    $campaign_id the chosen campaign, 0 for none
 * @param string $purpose     the purpose chosen now
 * @param bool   $invalid     the posted choice was refused
 * @return string HTML, '' when the person has no campaign to choose
 */
function pg_email_campaign_got_field($user, $campaign_id, $purpose, $invalid = false)
{
    $campaign_id = (int) $campaign_id;

    if (($campaign_id < 1) && !$invalid && !pg_email_campaign_got_any($user)) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

    $title = lang('People who got a campaign');

    return '<div class="col-12 my-3" data-pg-campaign-got>
            <label class="form-label pg-field-label" for="got_campaign_search">' . h($title) . '</label>
            ' . pg_picker_field('email_campaign_got', 'got_campaign_id', ($campaign_id > 0) ? (string) $campaign_id : '', array(
                'id' => 'got_campaign_search',
                'title' => $title,
                'placeholder' => lang('Search campaigns by subject'),
                'browse' => false,
                'invalid' => $invalid,
                'user' => $user,
            )) . '
            <div class="pg-field-help">' . h(lang('For a correction: a campaign that was sent, stopped or cancelled. Only the people it reached are added, each once.')) . '</div>
            <div class="pg-field-help fw-semibold" role="status" data-pg-got-line>' . (($campaign_id > 0) ? pg_email_campaign_got_lines_html($user, $campaign_id, $purpose) : '') . '</div>
        </div>';
}

/**
 * The script of the field: asks for the lines when a campaign is chosen, and
 * shows the line of the purpose chosen.
 *
 * @return string
 */
function pg_email_campaign_got_script()
{
    return '<script>
    (function () {
        var box = document.querySelector("[data-pg-campaign-got]");

        if (!box) {
            return;
        }

        var line = box.querySelector("[data-pg-got-line]");
        var asked = 0;

        function show() {
            var purpose = document.querySelector("input[name=purpose]:checked");

            line.querySelectorAll("[data-pg-got-purpose]").forEach(function (part) {
                part.hidden = !purpose || (part.getAttribute("data-pg-got-purpose") !== purpose.value);
            });
        }

        document.addEventListener("change", function (event) {
            if (event.target.name === "purpose") {
                show();
                return;
            }

            if (event.target.name !== "got_campaign_id") {
                return;
            }

            var mine = ++asked;
            line.textContent = "";

            if (!event.target.value) {
                return;
            }

            line.textContent = ' . json_encode(lang('Counting…'), JSON_HEX_TAG | JSON_HEX_AMP) . ';
            fetch("add_email_campaign.php?got_count=" + encodeURIComponent(event.target.value), {credentials: "same-origin"}).then(function (answer) {
                if (!answer.ok) {
                    throw new Error(String(answer.status));
                }

                return answer.json();
            }).then(function (body) {
                if (mine === asked) {
                    line.innerHTML = body.html;
                    show();
                }
            }).catch(function () {
                if (mine === asked) {
                    line.textContent = ' . json_encode(lang('The people who got this campaign could not be counted.'), JSON_HEX_TAG | JSON_HEX_AMP) . ';
                }
            });
        });

        show();
    })();
    </script>';
}

/**
 * The picker's kind for the campaigns that may be chosen: no tree, no
 * dialog, newest first. email: a role 3 user needs the right to manage
 * campaigns instead of folder edit rights. Pure.
 *
 * @return array
 */
function pg_email_campaign_got_kind()
{
    return array('source' => 'email_campaigns', 'types' => array(), 'public' => false, 'design' => false, 'archived' => false, 'value' => 'id', 'role' => 3, 'email' => true, 'tree' => false, 'pictures' => false, 'upload' => false);
}

/**
 * Campaign rows as picker items: the subject, and under it the status, the
 * day it was made and how many got it.
 *
 * @param array $rows id, subject, status, created_timestamp
 * @return array
 */
function pg_email_campaign_got_items($rows)
{
    $counts = $rows ? pg_mail_bounce_campaign_counts(array_column($rows, 'id')) : array();
    $items = array();

    foreach ((array) $rows as $row) {
        $id = (int) $row['id'];
        $got = max(0, (int) ($counts[$id]['delivered'] ?? 0) - (int) ($counts[$id]['bounced'] ?? 0));
        $subject = trim((string) $row['subject']);

        $items[] = array(
            'id' => $id,
            'value' => $id,
            'text' => ($subject !== '') ? $subject : '#' . $id,
            'type' => 'email_campaign',
            'folder' => 0,
            'detail' => implode(' · ', array(
                get_email_campaign_status_name((string) $row['status']),
                get_absolute_time(array('timestamp' => (int) $row['created_timestamp'], 'type' => 'date', 'format' => 'plain_text')),
                lang(array('string' => '{var:1} got it', 'vars' => array(pg_format_number($got, 0)))),
            )),
        );
    }

    return $items;
}

/**
 * The answer to a picker request of the kind: search (the picker's folded
 * match on the subject) and list, both newest first and paged; tree (no
 * folders, the count); resolve (a stored id, 'missing' when the person may
 * not choose it).
 *
 * @param array $request pg_picker_request()
 * @param array $user
 * @return array
 */
function pg_email_campaign_got_answer($request, $user)
{
    $select = "SELECT email_campaigns.id, email_campaigns.subject, email_campaigns.status, email_campaigns.created_timestamp FROM email_campaigns WHERE " . pg_email_campaign_got_where($user);
    $order = " ORDER BY email_campaigns.id DESC LIMIT ";

    switch ($request['request']) {
        case 'search':
        case 'list':
            $offset = pg_picker_offset($request['page'], $request['per_page']);
            $query = ($request['request'] === 'search') ? (string) $request['q'] : '';

            if (pg_picker_fold($query) === '') {
                $rows = ($request['request'] === 'search') ? array() : db_items($select . $order . $offset . ', ' . ($request['per_page'] + 1));
            } else {
                $rows = db_items($select . " AND (LOWER(email_campaigns.subject) LIKE '%" . e(pg_picker_like_term($query)) . "%')" . $order . pg_picker_scan_limit());
                $needle = pg_picker_fold($query);
                // Kept in the order read, the newest first.
                $rows = array_values(array_filter($rows, function ($row) use ($needle) {
                    return mb_strpos(pg_picker_fold($row['subject']), $needle, 0, 'UTF-8') !== false;
                }));
                $rows = array_slice($rows, $offset, $request['per_page'] + 1);
            }

            $slice = pg_picker_page_slice($rows, $request['per_page']);

            return array('folder' => 0, 'crumbs' => array(), 'items' => pg_email_campaign_got_items($slice['items']), 'page' => $request['page'], 'per_page' => $request['per_page'], 'more' => $slice['more'], 'next' => '');

        case 'tree':
            return array('types' => array(), 'nodes' => array(), 'total' => (int) db_value("SELECT COUNT(*) FROM email_campaigns WHERE " . pg_email_campaign_got_where($user)));

        case 'resolve':
            $ids = pg_picker_ids($request['values'] ?? array());
            $found = array();

            foreach (pg_email_campaign_got_items($ids ? db_items($select . " AND (email_campaigns.id IN (" . implode(', ', $ids) . "))") : array()) as $item) {
                $found[$item['id']] = $item;
            }

            $items = array();

            foreach ((array) ($request['values'] ?? array()) as $value) {
                $item = $found[(int) $value] ?? null;
                $items[] = ($item !== null) ? array('value' => $value, 'state' => 'ok') + $item : array('value' => $value, 'text' => '', 'state' => 'missing');
            }

            return array('items' => $items);
    }

    return array('items' => array());
}

/**
 * What the picker field shows for a chosen campaign; one that cannot be
 * chosen leaves the field empty. Pure.
 *
 * @param array $view the empty view of pg_picker_field_view()
 * @param mixed $item its resolve item
 * @return array
 */
function pg_email_campaign_got_view($view, $item)
{
    if (!is_array($item) || (($item['state'] ?? 'missing') !== 'ok')) {
        return $view;
    }

    return array('state' => 'ok', 'text' => (string) $item['text'], 'meta' => (string) $item['detail'], 'icon' => 'bi-envelope-check') + $view;
}
