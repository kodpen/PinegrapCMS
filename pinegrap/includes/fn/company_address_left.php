<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Support E-mail Address that changes in Site Settings > General: which
 * accounts, Workspace mailboxes and flows go on using the old one. Each is
 * named with a link to where it is changed, to who may open it; the others
 * are only counted. Nothing is changed here: an account's address is its
 * owner's. The settings and texts that still hold it are named by
 * includes/fn/company_renamed.php. Loaded where it is needed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_recipients.php');

// How many of one kind are named; the rest are counted.
define('PG_COMPANY_ADDRESS_NAMED', 10);

/**
 * An address as it is compared: without blanks around it, in lower case. Pure.
 *
 * @param mixed $address
 * @return string
 */
function pg_company_address_key($address)
{
    return mb_strtolower(trim((string) $address));
}

/**
 * Whether a flow's graph has the address typed in a Send an e-mail box, as
 * recipient, sender, reply address or hidden copy. Pure.
 *
 * @param string $graph   the stored JSON
 * @param string $address pg_company_address_key()
 * @return bool
 */
function pg_company_address_in_graph($graph, $address)
{
    $graph = json_decode((string) $graph, true);

    foreach ((is_array($graph) && is_array($graph['nodes'] ?? null)) ? $graph['nodes'] : array() as $node) {
        if (!is_array($node) || (($node['kind'] ?? '') !== 'email') || !is_array($node['config'] ?? null)) {
            continue;
        }

        $config = $node['config'];
        // A recipient typed before the box was changed to a group or the
        // record's person stays in the settings and is not written to.
        $fields = in_array($config['recipient'] ?? '', array('record_person', 'group'), true)
            ? array('from_email', 'reply_to', 'bcc') : array('to', 'from_email', 'reply_to', 'bcc');

        foreach ($fields as $field) {
            $typed = $config[$field] ?? '';
            $typed = is_array($typed) ? implode(' ', array_filter($typed, 'is_scalar')) : $typed;

            if (is_scalar($typed) && pg_mail_recipients_named((string) $typed, array($address))) {
                return true;
            }
        }
    }

    return false;
}

/**
 * One kind's findings: the ones the viewer may open by name and address, the
 * others as a number. Pure.
 *
 * @param array $rows of array(name, url or '' when it may not be opened)
 * @return array count, named (of array(name, url)), closed (int)
 */
function pg_company_address_kind($rows)
{
    $named = array_values(array_filter($rows, function ($row) {
        return $row[1] !== '';
    }));

    return array('count' => count($rows), 'named' => $named, 'closed' => count($rows) - count($named));
}

/**
 * What goes on using an address.
 *
 * @param string $address pg_company_address_key()
 * @param array  $user    the viewer (validate_user())
 * @return array accounts, mailboxes, flows => pg_company_address_kind()
 */
function pg_company_address_left($address, $user)
{
    $base = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $found = array('accounts' => pg_company_address_accounts($address, (int) $user['role'], $base), 'mailboxes' => array(), 'flows' => array());

    if (pg_schema_has('ws_mail_boxes')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/settings/registry.php');
        $found['mailboxes'] = pg_company_address_mailboxes($address, pg_settings_mail_settings_allowed($user) ? $base . pg_settings_url('mailboxes') . '#pgset-ws-mail' : '');
    }

    if (pg_schema_has('ws_flows') && pg_schema_has('ws_flow_versions')) {
        $found['flows'] = pg_company_address_flows($address, $base, function ($flow) use ($user) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

            // The gate of workspace_flows.php, then the flow's own.
            return (ws_enabled() || pg_flows_enabled()) && (ws_flow_access(ws_viewer($user), $flow) !== '');
        });
    }

    return array_map('pg_company_address_kind', $found);
}

/**
 * The accounts whose e-mail address it is. edit_user.php opens every account
 * to an administrator, to anyone else only those with less power.
 *
 * @param string $address pg_company_address_key()
 * @param int    $role    the viewer's
 * @param string $base    the panel's address
 * @return array of array(name, url or '')
 */
function pg_company_address_accounts($address, $role, $base)
{
    $found = array();

    foreach ((array) db_items("SELECT user_id, user_username, user_role FROM user WHERE LOWER(TRIM(user_email)) = '" . escape($address) . "' ORDER BY user_username, user_id") as $row) {
        $opens = ($role === 0) || (($role < 3) && ((int) $row['user_role'] > $role));
        $found[] = array((string) $row['user_username'], $opens ? $base . 'edit_user.php?id=' . (int) $row['user_id'] : '');
    }

    return $found;
}

/**
 * The Workspace mailboxes on it.
 *
 * @param string $address pg_company_address_key()
 * @param string $url     where they are changed, '' for who may not open it
 * @return array of array(name, url or '')
 */
function pg_company_address_mailboxes($address, $url)
{
    $found = array();

    foreach ((array) db_items("SELECT name, address FROM ws_mail_boxes WHERE LOWER(TRIM(address)) = '" . escape($address) . "' ORDER BY name, id") as $row) {
        $found[] = array((trim((string) $row['name']) !== '') ? (string) $row['name'] : (string) $row['address'], $url);
    }

    return $found;
}

/**
 * The flows, deleted ones left out, whose draft or version in use has it
 * typed; a flow with it in both is there once.
 *
 * @param string   $address pg_company_address_key()
 * @param string   $base    the panel's address
 * @param callable $opens   whether the viewer may open a ws_flows row
 * @return array of array(name, url or '')
 */
function pg_company_address_flows($address, $base, $opens)
{
    $like = "LIKE '%" . escape(addcslashes($address, '\\%_')) . "%'";
    $found = array();

    // One graph at a time: it may be long, and a site may have many.
    foreach ((array) db_items("SELECT f.id FROM ws_flows f LEFT JOIN ws_flow_versions v ON v.id = f.version_id
        WHERE (f.status <> 'binned') AND ((LOWER(f.draft) " . $like . ") OR (LOWER(v.graph) " . $like . ")) ORDER BY f.name, f.id") as $row) {
        $flow = db_item("SELECT * FROM ws_flows WHERE id = '" . (int) $row['id'] . "'");

        if (!is_array($flow)) {
            continue;
        }

        if (!pg_company_address_in_graph($flow['draft'], $address) && (((int) $flow['version_id'] <= 0)
            || !pg_company_address_in_graph(db_value("SELECT graph FROM ws_flow_versions WHERE id = '" . (int) $flow['version_id'] . "'"), $address))) {
            continue;
        }

        $found[] = array((trim((string) $flow['name']) !== '') ? (string) $flow['name'] : '#' . (int) $flow['id'],
            $opens($flow) ? $base . 'workspace_flows.php?flow=' . (int) $flow['id'] : '');
    }

    return $found;
}

/**
 * What the screen says, a line a kind, as HTML. Pure but for lang().
 *
 * @param string $address the old address as it was typed
 * @param array  $left    pg_company_address_left()
 * @return string[]
 */
function pg_company_address_lines($address, $left)
{
    $texts = array(
        'accounts'  => lang('"{var:1}" is still the e-mail address of {var:2} account(s): {var:3}. Password links and notices go on arriving there. An account\'s address is its owner\'s: ask them before it is changed.'),
        'mailboxes' => lang('"{var:1}" is still the address of {var:2} Workspace mailbox(es): {var:3}. Open each and change it if the address is closed.'),
        'flows'     => lang('"{var:1}" is still typed in the "Send an e-mail" box of {var:2} flow(s): {var:3}. Open each, change it and publish it.'),
    );
    $lines = array();

    foreach ($texts as $kind => $text) {
        $found = $left[$kind];

        if ($found['count'] < 1) {
            continue;
        }

        $parts = array();

        foreach (array_slice($found['named'], 0, PG_COMPANY_ADDRESS_NAMED) as list($name, $url)) {
            $parts[] = '<a href="' . h($url) . '">' . h($name) . '</a>';
        }

        $more = count($found['named']) - count($parts);

        if ($more > 0) {
            $parts[] = h(lang(array('string' => 'and {var:1} more', 'vars' => array(pg_format_number($more, 0)))));
        }

        if ($found['closed'] > 0) {
            $parts[] = h(lang(array('string' => '{var:1} you cannot open', 'vars' => array(pg_format_number($found['closed'], 0)))));
        }

        $lines[] = strtr(h($text), array('{var:1}' => h($address), '{var:2}' => pg_format_number($found['count'], 0), '{var:3}' => implode(', ', $parts)));
    }

    return $lines;
}

/**
 * What the save of the General screen says after the Support E-mail Address
 * changed; nothing when it is the same address written another way.
 *
 * @param string $old
 * @param string $new
 * @param array  $user the viewer (validate_user())
 * @return string[] HTML
 */
function pg_company_address_said($old, $new, $user)
{
    $address = pg_company_address_key($old);

    if ((strpos($address, '@') === false) || ($address === pg_company_address_key($new))) {
        return array();
    }

    return pg_company_address_lines(trim((string) $old), pg_company_address_left($address, $user));
}
