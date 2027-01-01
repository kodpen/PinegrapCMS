<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the agent registry: the checks an agent's handle and door
 * meet before it is kept. An agent is called by its handle (@handle), so a
 * handle has the shape of an MCP server's alias, is held by one agent only
 * and is never a person's user name or one of the Workspace's own words. A
 * door is how the site wakes it: push (the site posts the ids and its own
 * address to the agent's https address) or poll (the agent reads its
 * requests itself, so the door has no address).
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
 * What is wrong with an agent's handle: '' when nothing is. Pure: the
 * handles held already and the people's user names are read by the caller.
 *
 * @param string   $handle     without the @
 * @param string[] $taken      handles other agents and MCP servers hold
 * @param string[] $user_names the people's user names
 * @return string
 */
function ws_agent_handle_problem($handle, $taken, $user_names)
{
    $handle = (string) $handle;
    $problem = ws_mcp_alias_shape_problem($handle);

    if ($problem !== '') {
        return $problem;
    }

    $lower = function ($list) {
        return array_map(function ($item) {
            return mb_strtolower((string) $item);
        }, (array) $list);
    };

    if (in_array($handle, $lower($taken), true)) {
        return lang('Another agent already has that handle. Choose another.');
    }

    if (in_array($handle, $lower($user_names), true)) {
        return lang('That handle is a person\'s user name. Choose another, so @ means one thing.');
    }

    return '';
}

/**
 * What is wrong with an agent's door: '' when nothing is. A push door needs
 * an https address the site can sign its knock for; a cloud session's own
 * inbound webhook is refused, since only Anthropic can sign a delivery to
 * it. A poll door has no address. Pure.
 *
 * @param string $kind push | poll
 * @param string $url  the push address, '' for a poll door
 * @return string
 */
function ws_agent_door_problem($kind, $url)
{
    $url = trim((string) $url);

    if ((string) $kind === 'poll') {
        return ($url === '') ? '' : lang('A poll door has no address: the agent reads its requests itself.');
    }

    if ((string) $kind !== 'push') {
        return lang('A door is push or poll.');
    }

    $parts = parse_url($url);

    if (!is_array($parts) || (strtolower((string) ($parts['scheme'] ?? '')) !== 'https') || ((string) ($parts['host'] ?? '') === '')) {
        return lang('A push door needs an https address.');
    }

    if (strpos((string) ($parts['path'] ?? ''), '/webhook-triggers/') !== false) {
        return lang('A cloud session\'s own webhook cannot be knocked by the site: use a routine\'s fire address or a webhook receiver that checks the site\'s signature.');
    }

    return '';
}

/** How many agent messages may answer one another in a row before the site stops waking agents in that chain. */
define('WS_AGENT_DEPTH_MAX', 6);

// An agent's last seen is written once a minute at most; a poll agent not
// seen for ten minutes is marked as not seen.
define('WS_AGENT_SEEN_EVERY', 60);
define('WS_AGENT_NOT_SEEN_AFTER', 600);

// A call with an agent's key this long after a knock on a routine was not made
// by the run that knock started (ws_agent_door_double()).
define('WS_AGENT_DOOR_DOUBLE_AFTER', 600);

/** How many times one agent may be woken in an hour until its own number is typed, and the most that may be typed. */
define('WS_AGENT_HOURLY_MAX', 30);
define('WS_AGENT_HOURLY_MOST', 999);

/** The longest duty text, in characters (ws_agents.duty is TEXT). */
define('WS_AGENT_DUTY_MAX', 2000);

/** How much of another agent's duty its channel's agents are told: its first line, cut here. */
define('WS_AGENT_DUTY_LINE_MAX', 160);

/**
 * Are the registry tables there? Files can land before the upgrade runs
 * (11.0.172): until then Claude's routine is read from config.
 *
 * @return bool
 */
function ws_agents_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_agents', 'door_secret_sealed') && pg_schema_has('ws_channel_agents', 'loop_guard');
    }

    return $ready;
}

/**
 * The wake rules a channel-agent row takes: a mention of its handle, every
 * message, a message that starts with its prefix, or replies to its own
 * messages.
 *
 * @return string[]
 */
function ws_agent_wake_rules()
{
    return array('mention', 'all', 'prefix', 'replies');
}

/**
 * The roles an agent may be given on its form, key => English label in
 * this order. The column holds the key; a new role is added here, never in
 * the schema. A role is a label only: it gives no right and changes no wake
 * rule. Pure.
 *
 * @return string[] key => English label (not translated)
 */
function ws_agent_role_list()
{
    return array(
        'architect'           => 'Architect',
        'general_coordinator' => 'General coordinator',
        'coordinator'         => 'Coordinator',
        'merger'              => 'Merger',
        'worker'              => 'Worker',
        'tester'              => 'Testing',
        'bug_hunter'          => 'Bug hunter',
        'marketing'           => 'Marketing',
        'design'              => 'Design',
        'data_analysis'       => 'Data analysis',
        'other'               => 'Other',
    );
}

/**
 * The roles with their labels translated, for the form's select.
 *
 * @return string[] key => label
 */
function ws_agent_roles()
{
    // Each label written out, so the language check finds every key.
    // 'Testing', not 'Tester': that key is a beta tester person elsewhere.
    return array(
        'architect'           => lang('Architect'),
        'general_coordinator' => lang('General coordinator'),
        'coordinator'         => lang('Coordinator'),
        'merger'              => lang('Merger'),
        'worker'              => lang('Worker'),
        'tester'              => lang('Testing'),
        'bug_hunter'          => lang('Bug hunter'),
        'marketing'           => lang('Marketing'),
        'design'              => lang('Design'),
        'data_analysis'       => lang('Data analysis'),
        'other'               => lang('Other'),
    );
}

/**
 * A stored role key as the code reads it: a key of the list, else '' (an
 * unknown or removed key shows as no role). Pure.
 *
 * @param mixed $key
 * @return string
 */
function ws_agent_role_key($key)
{
    $key = is_string($key) ? $key : '';

    return array_key_exists($key, ws_agent_role_list()) ? $key : '';
}

/**
 * The translated label of a role key, '' for none or an unknown key.
 *
 * @param mixed $key
 * @return string
 */
function ws_agent_role_label($key)
{
    $key = ws_agent_role_key($key);

    if ($key === '') {
        return '';
    }

    $roles = ws_agent_roles();

    return (string) $roles[$key];
}

/**
 * An agent's row as the code reads it: numbers as numbers, the sealed values
 * replaced by whether they are set. Pure.
 *
 * @param array $row a ws_agents row
 * @return array
 */
function ws_agent_shape($row)
{
    $row = (array) $row;
    $int = array('id', 'app_id', 'door_failures', 'door_last_knock', 'wake_every', 'wake_next_at', 'seen_at', 'created_by', 'created_at', 'updated_at', 'report_at', 'context_size');
    $out = array();

    foreach (array('id', 'kind', 'handle', 'name', 'avatar', 'app_id', 'provider', 'model', 'status', 'door_kind', 'door_url',
        'door_failures', 'door_last_knock', 'door_error', 'wake_every', 'wake_next_at', 'wake_note', 'seen_at', 'created_by', 'created_at', 'updated_at',
        'report_model', 'report_usage', 'report_at', 'context_size') as $field) {
        $out[$field] = in_array($field, $int, true) ? (int) ($row[$field] ?? 0) : (string) ($row[$field] ?? '');
    }

    $out['role'] = ws_agent_role_key($row['role'] ?? '');
    $out['duty'] = ws_agent_duty_clean($row['duty'] ?? '');
    $out['hourly_max'] = ws_agent_hourly_max($row);

    $out['key_set'] = (strpos((string) ($row['key_sealed'] ?? ''), ':') !== false);
    $out['door_secret_set'] = (strpos((string) ($row['door_secret_sealed'] ?? ''), ':') !== false);

    return $out;
}

/**
 * A duty text as it is stored and shown: line ends as \n, the ends trimmed.
 * NULL (no duty, or a site before the step) reads as ''. Pure.
 *
 * @param string|null $text
 * @return string
 */
function ws_agent_duty_clean($text)
{
    return trim(str_replace(array("\r\n", "\r"), "\n", (string) $text));
}

/**
 * Is an agent's last seen written again on this call? Once a minute at
 * most, so an agent polling its queue writes its row seldom. Pure.
 *
 * @param int $seen_at the stored time, 0 for never
 * @param int $now
 * @return bool
 */
function ws_agent_seen_due($seen_at, $now)
{
    return ((int) $now - (int) $seen_at) >= WS_AGENT_SEEN_EVERY;
}

/**
 * Marks an app agent as seen now: called for every call made with its own
 * key (ws_api_agent_caller()). A site that has not run the step has no
 * column, and the row read with * carries no seen_at: nothing is written.
 *
 * @param array $agent the raw ws_agents row
 * @param int|null $now
 */
function ws_agent_seen_mark($agent, $now = null)
{
    $now = ($now === null) ? time() : (int) $now;

    if (!array_key_exists('seen_at', (array) $agent) || !ws_agent_seen_due((int) $agent['seen_at'], $now)) {
        return;
    }

    db("UPDATE ws_agents SET seen_at = '" . $now . "' WHERE id = '" . (int) $agent['id'] . "'");
}

/**
 * What the Agents card and a channel's agents say of an agent's last call
 * with its key. A poll agent unseen for ten minutes (or never) is marked
 * not seen; a push agent is told by its knocks, and Claude and a model
 * agent are run by the site, so they get no line. Pure but for lang().
 *
 * @param array $agent kind, door_kind, seen_at
 * @param int   $now
 * @return array label ('' for none), not_seen
 */
function ws_agent_seen_words($agent, $now)
{
    if (((string) ($agent['kind'] ?? '') !== 'app') || ((string) ($agent['door_kind'] ?? '') !== 'poll')) {
        return array('label' => '', 'not_seen' => false);
    }

    $seen = (int) ($agent['seen_at'] ?? 0);

    if ($seen <= 0) {
        return array('label' => lang('Not seen yet'), 'not_seen' => true);
    }

    $age = max(0, (int) $now - $seen);

    if ($age < 60) {
        $label = lang('Last seen a moment ago');
    } elseif ($age < 3600) {
        $label = lang(array('string' => 'Last seen {var:1} min ago', 'vars' => (int) floor($age / 60)));
    } elseif ($age < 86400) {
        $label = lang(array('string' => 'Last seen {var:1} h ago', 'vars' => (int) floor($age / 3600)));
    } else {
        $label = lang(array('string' => 'Last seen {var:1}', 'vars' => pg_short_time_text($seen)));
    }

    return array('label' => $label, 'not_seen' => $age >= WS_AGENT_NOT_SEEN_AFTER);
}

/**
 * Is an agent knocked on a routine while something else also reads its
 * queue with its key? A knock on a routine's fire address starts a new run
 * of that routine and never reaches a session that is already open; a run
 * started by a knock calls in the minutes after it. A call with the key
 * more than WS_AGENT_DOOR_DOUBLE_AFTER seconds after the last knock, or
 * with no knock yet, means another session holds the key and polls, so
 * every request is answered twice over. Only an active application agent
 * with a push door on a routine's address can be. Pure.
 *
 * @param array $agent kind, status, door_kind, door_url, door_last_knock, seen_at
 * @return bool
 */
function ws_agent_door_double($agent)
{
    if (((string) ($agent['kind'] ?? '') !== 'app') || ((string) ($agent['status'] ?? '') !== 'active')
        || ((string) ($agent['door_kind'] ?? '') !== 'push') || !ws_claude_url_valid(trim((string) ($agent['door_url'] ?? '')))) {
        return false;
    }

    $seen = (int) ($agent['seen_at'] ?? 0);
    $knock = (int) ($agent['door_last_knock'] ?? 0);

    if ($seen <= 0) {
        return false;
    }

    return ($knock <= 0) || ($seen > $knock + WS_AGENT_DOOR_DOUBLE_AFTER);
}

/**
 * The warning the Agents card and an agent's drawer show while
 * ws_agent_door_double() holds.
 *
 * @return string
 */
function ws_agent_door_double_words()
{
    return lang('This agent is knocked on a routine and also reads its requests itself, so every request starts a second session. Choose the poll door or stop the session that polls.');
}

/**
 * Does a save start an application agent's door afresh? Its last push error
 * and failure count belong to the door they were met at, so a new door kind,
 * address or token (a sealed one given, or '' for removed) clears them. A
 * model agent's error is its model's: ws_model_hold_clears(). Pure.
 *
 * @param array|null  $current     ws_agent_shape(), null for a new agent
 * @param array       $values      door_kind, door_url as they are saved
 * @param string|null $door_sealed the token written, null when kept
 * @return bool
 */
function ws_agent_door_error_clears($current, $values, $door_sealed)
{
    if (!$current || ((string) ($current['kind'] ?? '') !== 'app')) {
        return false;
    }

    return ((string) ($current['door_kind'] ?? '') !== (string) ($values['door_kind'] ?? ''))
        || (trim((string) ($current['door_url'] ?? '')) !== trim((string) ($values['door_url'] ?? '')))
        || ($door_sealed !== null);
}

/**
 * The door error an agent's row and drawer show: an application agent's
 * only while its door is push (a poll door is never knocked), a model
 * agent's always. Pure.
 *
 * @param array $agent kind, door_kind, door_error
 * @return string '' when none is shown
 */
function ws_agent_door_error_shown($agent)
{
    if (((string) ($agent['kind'] ?? '') === 'app') && ((string) ($agent['door_kind'] ?? '') !== 'push')) {
        return '';
    }

    return (string) ($agent['door_error'] ?? '');
}

/**
 * An application agent's door in one sentence for its drawer: a poll door
 * with when the agent last read its queue, a push door with the address's
 * host and how its last knock went. '' for any other kind. Pure.
 *
 * @param array $agent ws_agent_shape()
 * @param int   $now
 * @return string
 */
function ws_agent_door_state_words($agent, $now)
{
    if ((string) ($agent['kind'] ?? '') !== 'app') {
        return '';
    }

    if ((string) ($agent['door_kind'] ?? '') !== 'push') {
        $seen = (int) ($agent['seen_at'] ?? 0);

        if ($seen <= 0) {
            return lang('It waits on its queue: it reads its requests itself, and it has not read it yet.');
        }

        $age = max(0, (int) $now - $seen);

        if ($age < 60) {
            $when = lang('a moment ago');
        } elseif ($age < 3600) {
            $when = lang(array('string' => '{var:1} min ago', 'vars' => (int) floor($age / 60)));
        } elseif ($age < 86400) {
            $when = lang(array('string' => '{var:1} h ago', 'vars' => (int) floor($age / 3600)));
        } else {
            $when = pg_short_time_text($seen);
        }

        return lang(array('string' => 'It waits on its queue: it reads its requests itself, last {var:1}.', 'vars' => $when));
    }

    $host = (string) parse_url(trim((string) ($agent['door_url'] ?? '')), PHP_URL_HOST);
    $knock = (int) ($agent['door_last_knock'] ?? 0);

    if ($knock <= 0) {
        return lang(array('string' => 'The site knocks at {var:1} on each request. No knock yet.', 'vars' => $host));
    }

    if ((string) ($agent['door_error'] ?? '') !== '') {
        return lang(array('string' => 'The site knocks at {var:1} on each request. The last knock, {var:2}, failed; failures in a row: {var:3}.',
            'vars' => array($host, pg_short_time_text($knock), max(1, (int) ($agent['door_failures'] ?? 0)))));
    }

    return lang(array('string' => 'The site knocks at {var:1} on each request. The last knock, {var:2}, was answered.', 'vars' => array($host, pg_short_time_text($knock))));
}

/**
 * The registered agents, by handle.
 *
 * @return array[] shaped by ws_agent_shape()
 */
function ws_agents_list()
{
    if (!ws_agents_ready()) {
        return array();
    }

    return array_map('ws_agent_shape', (array) db_items("SELECT * FROM ws_agents ORDER BY handle"));
}

/**
 * One agent, or null.
 *
 * @param int $id
 * @return array|null shaped by ws_agent_shape()
 */
function ws_agent($id)
{
    if (!ws_agents_ready() || ((int) $id <= 0)) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_agents WHERE id = '" . (int) $id . "'");

    return $row ? ws_agent_shape($row) : null;
}

/**
 * Claude's row: the routine as the first push agent. Null before the upgrade
 * or while no routine was ever set.
 *
 * @return array|null the raw row, its sealed token included
 */
function ws_agent_claude_row()
{
    if (!ws_agents_ready()) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_agents WHERE kind = 'claude' ORDER BY id LIMIT 1");

    return $row ? (array) $row : null;
}

/**
 * Writes Claude's routine into its row, making the row the first time.
 *
 * @param string      $url    the routine's fire address
 * @param string|null $sealed the sealed token (cipher:iv), '' to remove it, null to keep it
 */
function ws_agent_claude_save($url, $sealed)
{
    $now = time();
    $row = ws_agent_claude_row();
    $secret = ($sealed === null) ? null : (($sealed === '') ? 'NULL' : "'" . e($sealed) . "'");

    if ($row) {
        db("UPDATE ws_agents SET door_url = '" . e(substr((string) $url, 0, 500)) . "', door_kind = 'push'"
            . (($secret === null) ? '' : ", door_secret_sealed = " . $secret)
            . ", door_failures = 0, door_error = '', updated_at = '" . $now . "' WHERE id = '" . (int) $row['id'] . "'");
        return;
    }

    db("INSERT INTO ws_agents (kind, handle, name, status, door_kind, door_url, door_secret_sealed, created_by, created_at, updated_at)
        VALUES ('claude', 'claude', 'Claude', 'active', 'push', '" . e(substr((string) $url, 0, 500)) . "', " . (($secret === null) ? 'NULL' : $secret) . ",
        '" . (int) ($_SESSION['sessionuserid'] ?? 0) . "', '" . $now . "', '" . $now . "')");
}

/**
 * Seals a secret the way the site seals the others (cipher:iv), '' when
 * encryption is not available here.
 *
 * @param string $plain
 * @return string
 */
function ws_agent_seal($plain)
{
    if (((string) $plain === '') || !function_exists('encrypt_string_with_iv') || !defined('ENCRYPTION_KEY') || (ENCRYPTION_KEY === '')) {
        return '';
    }

    list($cipher, $iv) = encrypt_string_with_iv((string) $plain);

    return $cipher . ':' . $iv;
}

/**
 * Opens a sealed secret, '' when there is none or it cannot be read back (a
 * site restored with another ENCRYPTION_KEY).
 *
 * @param string|null $stored
 * @return string
 */
function ws_agent_unseal($stored)
{
    $stored = (string) $stored;

    if (($stored === '') || (strpos($stored, ':') === false) || !function_exists('decode_ssl_keys') || !defined('ENCRYPTION_KEY')) {
        return '';
    }

    list($cipher, $iv) = explode(':', $stored, 2);

    return (string) decode_ssl_keys($cipher, $iv);
}

/**
 * The handles agents hold, lower case, for ws_agent_handle_problem() and an
 * MCP server's alias check.
 *
 * @param int $except_id an agent whose own handle is left out
 * @return string[]
 */
function ws_agent_handles($except_id = 0)
{
    if (!ws_agents_ready()) {
        return array();
    }

    $out = array();

    foreach ((array) db_items("SELECT handle FROM ws_agents WHERE id <> '" . (int) $except_id . "'") as $row) {
        $out[] = mb_strtolower((string) $row['handle']);
    }

    return $out;
}

/**
 * A channel-agent row's settings checked and filled from the current row or
 * the defaults. Raising the tier above 1, or changing it, is the channel
 * manager's: anybody else keeps the tier the row has. Pure.
 *
 * @param array      $input       wake_rule, wake_prefix, tier, loop_guard (any may be missing)
 * @param array|null $current     the row there is, null for a new one
 * @param bool       $can_manage  may the caller manage the channel
 * @return array ok, error, field, values (wake_rule, wake_prefix, tier, loop_guard)
 */
function ws_channel_agent_check($input, $current, $can_manage)
{
    $input = (array) $input;
    $values = array(
        'wake_rule'   => (string) ($current['wake_rule'] ?? 'mention'),
        'wake_prefix' => (string) ($current['wake_prefix'] ?? ''),
        'tier'        => (int) ($current['tier'] ?? 1),
        'loop_guard'  => (int) ($current['loop_guard'] ?? 1),
    );
    $fail = function ($error, $field) use ($values) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'values' => $values);
    };

    if (array_key_exists('wake_rule', $input) && ($input['wake_rule'] !== null)) {
        $values['wake_rule'] = (string) $input['wake_rule'];
    }

    if (array_key_exists('wake_prefix', $input) && ($input['wake_prefix'] !== null)) {
        $values['wake_prefix'] = trim((string) $input['wake_prefix']);
    }

    if (!in_array($values['wake_rule'], ws_agent_wake_rules(), true)) {
        return $fail('wake_rule_invalid', 'wake_rule');
    }

    if ($values['wake_rule'] !== 'prefix') {
        $values['wake_prefix'] = '';
    } elseif (($values['wake_prefix'] === '') || (mb_strlen($values['wake_prefix']) > 32)) {
        return $fail('wake_prefix_invalid', 'wake_prefix');
    }

    if (array_key_exists('tier', $input) && ($input['tier'] !== null)) {
        $tier = (int) $input['tier'];

        if (($tier < 1) || ($tier > 3)) {
            return $fail('tier_invalid', 'tier');
        }

        if (($tier !== $values['tier']) && !$can_manage) {
            return $fail('tier_forbidden', 'tier');
        }

        $values['tier'] = $tier;
    }

    if (array_key_exists('loop_guard', $input) && ($input['loop_guard'] !== null)) {
        $values['loop_guard'] = empty($input['loop_guard']) ? 0 : 1;
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'values' => $values);
}

/**
 * The words for a refusal of ws_channel_agent_check() and the routes.
 *
 * @param string $error
 * @return string
 */
function ws_channel_agent_error_text($error)
{
    switch ((string) $error) {
        case 'claude_not_channel_agent':
            return lang('Claude is not added to a channel: it answers where the channel\'s Claude access allows.');
        case 'wake_rule_invalid':
            return lang('An agent is woken by a mention, every message, a prefix or replies to it.');
        case 'wake_prefix_invalid':
            return lang('A prefix wake needs a prefix of up to 32 characters.');
        case 'tier_invalid':
            return lang('The tier is 1, 2 or 3.');
        case 'tier_forbidden':
            return lang('Only the owner of the channel can change an agent\'s tier.');
        case 'member_only':
            return lang('Only a member of a private channel can add an agent to it.');
        case 'manager_only':
            return lang('Only a manager of a private channel can add an agent to it.');
    }

    return lang('Invalid request.');
}

/**
 * Whether an agent of this kind can be a channel's agent. Claude is not one:
 * it is asked where the channel's claude_access allows, and no reader takes
 * a channel-agent row of kind claude (the tiers read app rows only). Pure.
 *
 * @param string $kind ws_agents.kind
 * @return string '' or 'claude_not_channel_agent'
 */
function ws_channel_agent_kind_problem($kind)
{
    return ((string) $kind === 'claude') ? 'claude_not_channel_agent' : '';
}

/**
 * The channel-agent rows that are read: a claude row made before Claude was
 * left out of the channels stays in the table, unread, until it is taken
 * out. Pure.
 *
 * @param array[] $rows ws_channel_agent_shape() rows
 * @return array[]
 */
function ws_channel_agents_readable($rows)
{
    $out = array();

    foreach ((array) $rows as $row) {
        if (ws_channel_agent_kind_problem($row['agent']['kind'] ?? '') === '') {
            $out[] = $row;
        }
    }

    return $out;
}

/**
 * The agents of a channel: its channel-agent rows with the agent beside each,
 * a claude row left out (ws_channel_agents_readable()).
 *
 * @param int $channel_id
 * @return array[] agent (ws_agent_shape()), allowed, wake_rule, wake_prefix, tier, loop_guard, added_by, added_at
 */
function ws_channel_agents($channel_id)
{
    if (!ws_agents_ready()) {
        return array();
    }

    $rows = (array) db_items("SELECT * FROM ws_channel_agents WHERE channel_id = '" . (int) $channel_id . "' ORDER BY added_at, agent_id");
    $agents = array();
    $out = array();

    if (!empty($rows)) {
        foreach ((array) db_items("SELECT * FROM ws_agents WHERE id IN (" . implode(',', array_map(function ($row) {
            return (int) $row['agent_id'];
        }, $rows)) . ")") as $agent) {
            $agents[(int) $agent['id']] = ws_agent_shape($agent);
        }
    }

    foreach ($rows as $row) {
        if (isset($agents[(int) $row['agent_id']])) {
            $out[] = ws_channel_agent_shape($row, $agents[(int) $row['agent_id']]);
        }
    }

    return ws_channel_agents_readable($out);
}

/**
 * One channel-agent row as read. Pure.
 *
 * @param array $row
 * @param array $agent
 * @return array
 */
function ws_channel_agent_shape($row, $agent)
{
    return array(
        'agent'       => $agent,
        'allowed'     => ((int) ($row['allowed'] ?? 1) === 1),
        'wake_rule'   => (string) ($row['wake_rule'] ?? 'mention'),
        'wake_prefix' => (string) ($row['wake_prefix'] ?? ''),
        'tier'        => (int) ($row['tier'] ?? 1),
        'loop_guard'  => ((int) ($row['loop_guard'] ?? 1) === 1),
        'added_by'    => (int) ($row['added_by'] ?? 0),
        'added_at'    => (int) ($row['added_at'] ?? 0),
    );
}

/**
 * An agent's row in a channel, or null when it has none.
 *
 * @param int $channel_id
 * @param int $agent_id
 * @return array|null the raw row
 */
function ws_channel_agent_row($channel_id, $agent_id)
{
    if (!ws_agents_ready()) {
        return null;
    }

    $ahead = ws_row_ahead('channel_agents', $channel_id);

    if ($ahead !== false) {
        return $ahead[(int) $agent_id] ?? null;
    }

    $row = db_item("SELECT * FROM ws_channel_agents WHERE channel_id = '" . (int) $channel_id . "' AND agent_id = '" . (int) $agent_id . "'");

    return $row ? (array) $row : null;
}

/**
 * Who may add an agent to a channel, or change its row there: whoever may
 * post in it, and in a private channel only a member. Changing the tier
 * (ws_channel_agent_check()) and a private channel's new agent
 * (ws_channel_agent_enter_problem()) are checked apart.
 *
 * @param array $viewer
 * @param array $channel
 * @return string '' or the refusal code
 */
function ws_channel_agent_add_problem($viewer, $channel)
{
    if (!ws_can_post_channel($viewer, $channel)) {
        return 'forbidden';
    }

    if (($channel['kind'] !== 'public') && !ws_channel_membership($channel['id'], $viewer['id'])) {
        return 'member_only';
    }

    return '';
}

/**
 * What stands in the way of an agent entering a channel it is not in, beyond
 * ws_channel_agent_add_problem(): a private channel takes a new agent only
 * from whoever manages it. From then on a request to the agent carries the
 * channel's words to its application or to its model's provider
 * (ws_agent_brief(), ws_ai_briefing()), and whether a private channel's
 * words leave the site is its manager's choice, as opening it to Pinegrap AI
 * is (ws_ai_channel_set()). An agent the channel has is changed and taken
 * out by whoever may post, as in any other channel. Pure.
 *
 * @param string     $kind       the kind of the channel; for a discussion, of the channel it is about
 * @param array|null $row        the agent's row there (ws_channel_agent_row()), null when it has none
 * @param bool       $can_manage may the caller manage that channel
 * @return string '' or the refusal code
 */
function ws_channel_agent_enter_verdict($kind, $row, $can_manage)
{
    if (((string) $kind !== 'private') || $can_manage) {
        return '';
    }

    return (is_array($row) && ((int) ($row['allowed'] ?? 0) === 1)) ? '' : 'manager_only';
}

/**
 * ws_channel_agent_enter_verdict() for a caller and a channel. A discussion
 * follows the channel it is about (threads.php): its new agent comes from
 * whoever manages that channel, and from nobody once that channel is gone.
 *
 * @param array      $viewer
 * @param array      $channel
 * @param array|null $row the agent's row in the channel, null when it has none
 * @return string '' or the refusal code
 */
function ws_channel_agent_enter_problem($viewer, $channel, $row)
{
    $thread = (($channel['kind'] ?? '') === 'thread');
    $place = $thread ? ws_thread_parent_channel($channel) : $channel;

    if (!is_array($place)) {
        return ws_channel_agent_enter_verdict('private', $row, false);
    }

    return ws_channel_agent_enter_verdict((string) $place['kind'], $row, ws_can_manage_channel($viewer, $place));
}

/**
 * Does this channel take the lines an agent's change in it writes? A
 * public or private channel and a discussion do; an archived channel, a
 * direct conversation, a talk with an assistant and a mailbox's own room do
 * not. Pure.
 *
 * @param array|null $channel ws_channels row
 * @return bool
 */
function ws_channel_agent_line_due($channel)
{
    if (!is_array($channel) || ((int) ($channel['archived_at'] ?? 0) > 0)) {
        return false;
    }

    return in_array((string) ($channel['kind'] ?? ''), array('public', 'private', 'thread'), true);
}

/**
 * Does an agent's row change what the people of the channel meet: whether
 * it answers there and what wakes it. The prefix counts only under the
 * prefix rule; the tier and the loop guard never count. Pure.
 *
 * @param array|null $before the row before the save, null when it had none
 * @param array      $after  the row after it
 * @return bool
 */
function ws_channel_agent_wake_changed($before, $after)
{
    if (!is_array($before)) {
        return true;
    }

    $rule = (string) ($after['wake_rule'] ?? 'mention');

    if (((int) ($before['allowed'] ?? 1) !== (int) ($after['allowed'] ?? 1)) || ((string) ($before['wake_rule'] ?? 'mention') !== $rule)) {
        return true;
    }

    return ($rule === 'prefix') && ((string) ($before['wake_prefix'] ?? '') !== (string) ($after['wake_prefix'] ?? ''));
}

/**
 * The system line an agent's change in a channel writes there, in the form
 * of the channel's other lines: the person as <@user:N>, the agent by its
 * @handle (a deleted agent has no tag to draw). Pure but for lang().
 *
 * @param string $event    added | changed | removed | deleted
 * @param int    $actor_id who made the change; unused for deleted
 * @param string $handle   the agent's handle
 * @param array  $row      for added and changed: the row after the save (wake_rule, wake_prefix)
 * @param string $kind     the channel's kind: a discussion (thread) is called one
 * @return string
 */
function ws_channel_agent_line($event, $actor_id, $handle, $row = array(), $kind = '')
{
    $thread = ((string) $kind === 'thread');
    $actor = '<@user:' . (int) $actor_id . '>';
    $agent = '@' . (string) $handle;

    switch ((string) $event) {
        case 'added':
            $vars = array($actor, $agent, ws_channel_agent_wake_words($row['wake_rule'] ?? 'mention', $row['wake_prefix'] ?? ''));

            return $thread
                ? lang(array('string' => '{var:1} added the agent {var:2} to this discussion: {var:3}.', 'vars' => $vars))
                : lang(array('string' => '{var:1} added the agent {var:2} to this channel: {var:3}.', 'vars' => $vars));
        case 'changed':
            return lang(array('string' => '{var:1} changed how {var:2} wakes here: {var:3}.',
                'vars' => array($actor, $agent, ws_channel_agent_wake_words($row['wake_rule'] ?? 'mention', $row['wake_prefix'] ?? ''))));
        case 'removed':
            return $thread
                ? lang(array('string' => '{var:1} removed the agent {var:2} from this discussion.', 'vars' => array($actor, $agent)))
                : lang(array('string' => '{var:1} removed the agent {var:2} from this channel.', 'vars' => array($actor, $agent)));
    }

    return lang(array('string' => 'The agent {var:1} was deleted and no longer answers here.', 'vars' => $agent));
}

/**
 * Writes an agent's line into a channel when the channel takes it
 * (ws_channel_agent_line_due()). A system line rings nobody, is not counted
 * as unread and wakes no agent.
 *
 * @param int    $channel_id
 * @param string $line
 * @return void
 */
function ws_channel_agent_line_write($channel_id, $line)
{
    if (($line !== '') && ws_channel_agent_line_due(ws_channel((int) $channel_id))) {
        ws_message_system((int) $channel_id, $line);
    }
}

/**
 * Writes an agent's row in a channel, values checked by
 * ws_channel_agent_check(), and the channel's line: added, or how it wakes
 * now when that changed. A save that changes only the prefix of another
 * rule, the tier or the loop guard writes no line.
 *
 * @param array $viewer
 * @param int   $channel_id
 * @param int   $agent_id
 * @param array $values
 * @return bool true when the row is new
 */
function ws_channel_agent_save($viewer, $channel_id, $agent_id, $values)
{
    $sets = "allowed = 1, wake_rule = '" . e($values['wake_rule']) . "', wake_prefix = '" . e($values['wake_prefix']) . "',
        tier = '" . (int) $values['tier'] . "', loop_guard = '" . (int) $values['loop_guard'] . "'";
    $before = ws_channel_agent_row($channel_id, $agent_id);
    $after = array('allowed' => 1) + $values;
    $agent = ws_agent((int) $agent_id);
    $handle = $agent ? (string) $agent['handle'] : '';

    if ($before) {
        db("UPDATE ws_channel_agents SET " . $sets . " WHERE channel_id = '" . (int) $channel_id . "' AND agent_id = '" . (int) $agent_id . "'");

        if (ws_channel_agent_wake_changed($before, $after)) {
            ws_channel_agent_line_write($channel_id, ws_channel_agent_line('changed', $viewer['id'], $handle, $after));
        }

        return false;
    }

    db("INSERT INTO ws_channel_agents SET channel_id = '" . (int) $channel_id . "', agent_id = '" . (int) $agent_id . "', " . $sets . ",
        added_by = '" . (int) $viewer['id'] . "', added_at = '" . time() . "'");

    ws_channel_agent_line_write($channel_id, ws_channel_agent_line('added', $viewer['id'], $handle, $after, (string) (ws_channel((int) $channel_id)['kind'] ?? '')));

    return true;
}

/**
 * Takes an agent out of a channel and writes the channel's line.
 *
 * @param array $viewer who takes it out
 * @param int   $channel_id
 * @param int   $agent_id
 * @return bool whether it was in it
 */
function ws_channel_agent_remove($viewer, $channel_id, $agent_id)
{
    if (!ws_channel_agent_row($channel_id, $agent_id)) {
        return false;
    }

    db("DELETE FROM ws_channel_agents WHERE channel_id = '" . (int) $channel_id . "' AND agent_id = '" . (int) $agent_id . "'");

    // What it was allowed there for good goes with its place.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');
    ws_standing_forget('agent:' . (int) $agent_id, (int) $channel_id);

    $agent = ws_agent((int) $agent_id);
    ws_channel_agent_line_write($channel_id, ws_channel_agent_line('removed', $viewer['id'], $agent ? (string) $agent['handle'] : '', array(), (string) (ws_channel((int) $channel_id)['kind'] ?? '')));

    return true;
}

/**
 * How many messages in a row, counted back from the newest of a reply chain,
 * agents wrote. A person's message ends the count. Pure.
 *
 * @param array[] $chain the chain's messages, newest first, each with by_agent (bool)
 * @return int
 */
function ws_agent_chain_depth($chain)
{
    $depth = 0;

    foreach ((array) $chain as $message) {
        if (empty($message['by_agent'])) {
            break;
        }

        $depth++;
    }

    return $depth;
}

/**
 * How many times an agent may be woken in an hour: its own number
 * (ws_agents.hourly_max), the one place that says so. A row read with * on a
 * site that has not run the step carries none and has the default. Pure.
 *
 * @param array|null $agent the raw ws_agents row or ws_agent_shape()
 * @return int 1 to WS_AGENT_HOURLY_MOST
 */
function ws_agent_hourly_max($agent)
{
    $max = is_array($agent) ? (int) ($agent['hourly_max'] ?? 0) : 0;

    return (($max >= 1) && ($max <= WS_AGENT_HOURLY_MOST)) ? $max : WS_AGENT_HOURLY_MAX;
}

/**
 * The hourly limit as typed on an agent's form: a whole number from 1 to
 * WS_AGENT_HOURLY_MOST, 0 for anything else. Pure.
 *
 * @param mixed $raw
 * @return int
 */
function ws_agent_hourly_typed($raw)
{
    $text = is_scalar($raw) ? trim((string) $raw) : '';

    return ((preg_match('/^[0-9]{1,3}$/', $text) === 1) && ((int) $text <= WS_AGENT_HOURLY_MOST)) ? (int) $text : 0;
}

/**
 * The brake that stops waking an agent: the chain of agent messages it would
 * answer is too deep, or the agent was woken too often this hour. A prompt
 * is no security layer: these hold whatever the brief says, for every tier.
 * Pure.
 *
 * @param int $depth     ws_agent_chain_depth() of the chain it would answer
 * @param int $last_hour times the agent was woken in the last hour
 * @param int $hourly_max ws_agent_hourly_max() of the agent; a caller that
 *                        does not count the hour leaves it out
 * @return string '' | 'depth' | 'hourly'
 */
function ws_agent_brake($depth, $last_hour, $hourly_max = WS_AGENT_HOURLY_MAX)
{
    if ((int) $depth >= WS_AGENT_DEPTH_MAX) {
        return 'depth';
    }

    if ((int) $last_hour >= (int) $hourly_max) {
        return 'hourly';
    }

    return '';
}

/**
 * The applications an app agent may not take: those other app agents work
 * through. Where two agents already share one, the first in id order keeps
 * it (later agents on it do not count against it), as an application's key
 * resolves to that agent. Pure.
 *
 * @param array[] $rows      ws_agents rows: id, kind, app_id
 * @param int     $except_id the agent being saved, 0 for a new one
 * @return int[]
 */
function ws_agent_apps_taken($rows, $except_id)
{
    $except_id = (int) $except_id;
    $own = 0;
    $out = array();

    foreach ((array) $rows as $row) {
        if (($except_id > 0) && ((int) ($row['id'] ?? 0) === $except_id)) {
            $own = (int) ($row['app_id'] ?? 0);
        }
    }

    foreach ((array) $rows as $row) {
        $id = (int) ($row['id'] ?? 0);
        $app_id = (int) ($row['app_id'] ?? 0);

        if ((($row['kind'] ?? '') !== 'app') || ($app_id === 0) || ($id === $except_id) || (($app_id === $own) && ($id > $except_id))) {
            continue;
        }

        $out[$app_id] = $app_id;
    }

    sort($out);

    return array_values($out);
}

/**
 * An agent's fields from the card checked and filled from its current row.
 * Claude's row keeps its kind, handle and door (the Claude card writes its
 * routine); an `app` agent works through an application and has a door, a
 * `model` agent is run by the site with a provider's key and has none.
 * Secrets are written apart. Pure: what other agents, MCP servers and people
 * hold is read by the caller.
 *
 * @param array      $input      kind, handle, name, role, duty, app_id, provider, model, status, door_kind, door_url, wake_every, wake_note,
 *                               hourly_max (missing or null: the stored one stays)
 * @param array|null $current    ws_agent_shape() of the agent, null for a new one
 * @param string[]   $taken      handles other agents and MCP servers hold
 * @param string[]   $user_names the people's user names
 * @param int[]      $app_ids    the applications an agent may work through
 * @param int[]      $apps_taken applications other app agents work through (ws_agent_apps_taken())
 * @return array ok, error (a sentence), field, values
 */
function ws_agent_save_check($input, $current, $taken, $user_names, $app_ids, $apps_taken = array())
{
    $input = (array) $input;
    $claude = $current && ($current['kind'] === 'claude');
    $values = array(
        'kind'       => $current ? $current['kind'] : (string) ($input['kind'] ?? ''),
        'handle'     => $claude ? 'claude' : mb_strtolower(ltrim(trim((string) ($input['handle'] ?? '')), '@')),
        'name'       => trim((string) ($input['name'] ?? '')),
        'role'       => trim((string) ($input['role'] ?? '')),
        'duty'       => ws_agent_duty_clean($input['duty'] ?? ''),
        'app_id'     => (int) ($input['app_id'] ?? 0),
        'provider'   => trim((string) ($input['provider'] ?? '')),
        'model'      => trim((string) ($input['model'] ?? '')),
        'status'     => (string) ($input['status'] ?? ($current ? $current['status'] : 'active')),
        'door_kind'  => (string) ($input['door_kind'] ?? 'poll'),
        'door_url'   => trim((string) ($input['door_url'] ?? '')),
        'wake_every' => (int) ($input['wake_every'] ?? 0),
        'wake_note'  => trim((string) ($input['wake_note'] ?? '')),
        'hourly_max' => isset($input['hourly_max']) ? ws_agent_hourly_typed($input['hourly_max']) : ws_agent_hourly_max($current),
    );
    $fail = function ($error, $field) use (&$values) {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'values' => $values);
    };

    if (!in_array($values['kind'], array('claude', 'app', 'model'), true) || (!$current && ($values['kind'] === 'claude'))) {
        return $fail(lang('An agent works through an application or runs on a model.'), 'kind');
    }

    if (!$claude) {
        $problem = ws_agent_handle_problem($values['handle'], $taken, $user_names);

        if ($problem !== '') {
            return $fail($problem, 'handle');
        }
    }

    if (($values['name'] === '') || (mb_strlen($values['name']) > 100)) {
        return $fail(lang('Give the agent a name of up to 100 characters.'), 'name');
    }

    if (($values['role'] !== '') && (ws_agent_role_key($values['role']) === '')) {
        return $fail(lang('Choose a role from the list.'), 'role');
    }

    if (mb_strlen($values['duty']) > WS_AGENT_DUTY_MAX) {
        return $fail(lang(array('string' => 'Keep the duty to {var:1} characters.', 'vars' => WS_AGENT_DUTY_MAX)), 'duty');
    }

    if (($values['app_id'] !== 0) && !in_array($values['app_id'], array_map('intval', (array) $app_ids), true)) {
        return $fail(lang('That application could not be found.'), 'app_id');
    }

    if (($values['kind'] === 'app') && ($values['app_id'] === 0)) {
        return $fail(lang('Choose the application the agent works through.'), 'app_id');
    }

    // A call made with an application's key is answered as one agent, so a
    // second app agent on the same application never sees its own requests.
    if (($values['kind'] === 'app') && in_array($values['app_id'], array_map('intval', (array) $apps_taken), true)) {
        return $fail(lang('Another agent already works through this application: give this agent its own application under System tools › Application Access.'), 'app_id');
    }

    if ($values['kind'] === 'model') {
        $providers = function_exists('ws_model_providers') ? ws_model_providers() : array();

        if (!isset($providers[$values['provider']])) {
            return $fail(lang('Choose the service that answers.'), 'provider');
        }

        if (($values['model'] === '') || (mb_strlen($values['model']) > 100)) {
            return $fail(lang('A model agent needs its provider and model.'), 'model');
        }
    } else {
        $values['provider'] = '';
        $values['model'] = '';
    }

    if (!in_array($values['status'], array('active', 'paused', 'off'), true)) {
        return $fail(lang('Invalid request.'), 'status');
    }

    if ($claude) {
        $values['door_kind'] = 'push';
        $values['door_url'] = $current['door_url'];
    } elseif ($values['kind'] === 'model') {
        // The site is a model agent's door; door_url keeps the chat API's
        // address where the provider has no fixed one (Azure, a custom server).
        $problem = ws_model_base_problem($values['provider'], $values['door_url']);

        if ($problem !== '') {
            return $fail($problem, 'door_url');
        }

        $values['door_kind'] = 'poll';
        $values['door_url'] = ($providers[$values['provider']]['base'] === '') ? $values['door_url'] : '';
    } else {
        $problem = ws_agent_door_problem($values['door_kind'], $values['door_url']);

        if ($problem !== '') {
            return $fail($problem, 'door_url');
        }

        if (mb_strlen($values['door_url']) > 500) {
            return $fail(lang('A push door needs an https address.'), 'door_url');
        }
    }

    if (($values['wake_every'] < 0) || ($values['wake_every'] > 1440)) {
        return $fail(lang('Wake it every 1 to 1440 minutes, or 0 for never.'), 'wake_every');
    }

    if (mb_strlen($values['wake_note']) > 250) {
        return $fail(lang('The wake note is at most 250 characters.'), 'wake_note');
    }

    if ($values['hourly_max'] < 1) {
        return $fail(lang(array('string' => 'Give "Wakes in an hour at most" as a whole number from 1 to {var:1}.', 'vars' => WS_AGENT_HOURLY_MOST)), 'hourly_max');
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'values' => $values);
}

/**
 * Writes an agent from values ws_agent_save_check() passed. A sealed secret
 * is written when given ('' removes it, null keeps it). A schedule changed
 * starts again from now.
 *
 * @param array       $viewer
 * @param array       $values
 * @param array|null  $current ws_agent_shape(), null for a new agent
 * @param string|null $key_sealed
 * @param string|null $door_sealed
 * @param string      $standing gets ws_standing_site_moved()'s sentence
 * @return int the agent's id
 */
function ws_agent_save($viewer, $values, $current, $key_sealed = null, $door_sealed = null, &$standing = '')
{
    $now = time();
    $sealed = function ($value) {
        return ($value === '') ? 'NULL' : "'" . e($value) . "'";
    };
    $sets = array();

    foreach (array('kind', 'handle', 'name', 'provider', 'model', 'status', 'door_kind', 'door_url', 'wake_note') as $field) {
        $sets[] = $field . " = '" . e((string) $values[$field]) . "'";
    }

    $sets[] = "app_id = '" . (int) $values['app_id'] . "'";

    // Files can land before the upgrade adds the column: the role then waits.
    if (pg_schema_has('ws_agents', 'role')) {
        $sets[] = "role = '" . e(ws_agent_role_key($values['role'] ?? '')) . "'";
    }

    // The same for the duty; an empty one is stored as NULL, as no duty.
    if (pg_schema_has('ws_agents', 'duty')) {
        $duty = ws_agent_duty_clean($values['duty'] ?? '');
        $sets[] = "duty = " . (($duty === '') ? 'NULL' : "'" . e($duty) . "'");
    }

    // And for how often it may be woken in an hour.
    if (pg_schema_has('ws_agents', 'hourly_max')) {
        $sets[] = "hourly_max = '" . ws_agent_hourly_max($values) . "'";
    }

    $sets[] = "wake_every = '" . (int) $values['wake_every'] . "'";
    $sets[] = "updated_at = '" . $now . "'";

    if (!$current || ((int) $current['wake_every'] !== (int) $values['wake_every'])) {
        $sets[] = "wake_next_at = '" . (((int) $values['wake_every'] > 0) ? $now + 60 * (int) $values['wake_every'] : 0) . "'";
    }

    if ($key_sealed !== null) {
        $sets[] = "key_sealed = " . $sealed($key_sealed);
    }

    if ($door_sealed !== null) {
        $sets[] = "door_secret_sealed = " . $sealed($door_sealed);
    }

    if (ws_agent_door_error_clears($current, $values, $door_sealed) || ws_model_hold_clears($current, $values, $key_sealed)) {
        $sets[] = "door_failures = 0";
        $sets[] = "door_error = ''";
    }

    if ($current) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_site_card.php');
        $apps = ws_standing_site_apps();

        db("UPDATE ws_agents SET " . implode(', ', $sets) . " WHERE id = '" . (int) $current['id'] . "'");
        $standing = ws_standing_site_moved($viewer, $apps);

        return (int) $current['id'];
    }

    db("INSERT INTO ws_agents SET " . implode(', ', $sets) . ", created_by = '" . (int) $viewer['id'] . "', created_at = '" . $now . "'");

    return (int) mysqli_insert_id(db::$con);
}

/**
 * Deletes an agent and its rows in the channels, writing in each channel it
 * answered in that it no longer does, and keeping its name for the lines it
 * wrote. Claude's row is kept: its card
 * switches it off.
 *
 * @param array $agent ws_agent_shape()
 * @return bool
 */
function ws_agent_delete($agent)
{
    if ($agent['kind'] === 'claude') {
        return false;
    }

    // Each channel it answered in is told, before its rows are gone.
    $line = ws_channel_agent_line('deleted', 0, (string) $agent['handle']);

    foreach ((array) db_values("SELECT channel_id FROM ws_channel_agents WHERE agent_id = '" . (int) $agent['id'] . "' AND allowed = 1") as $channel_id) {
        ws_channel_agent_line_write((int) $channel_id, $line);
    }

    // Its lines stay under its name (deleted_agents.php).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/deleted_agents.php');
    ws_agent_deleted_keep($agent, time());

    db("DELETE FROM ws_channel_agents WHERE agent_id = '" . (int) $agent['id'] . "'");
    db("DELETE FROM ws_agents WHERE id = '" . (int) $agent['id'] . "'");

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');
    ws_standing_forget((((string) $agent['kind'] === 'model') ? 'model:' : 'agent:') . (int) $agent['id']);

    return true;
}

/**
 * The agents whose scheduled wake has come: the condition of the general
 * job's look (ws_agent_wakes_due()) and of its pass (ws_agent_wakes_run()). Pure.
 *
 * @param int $now
 * @return string SQL
 */
function ws_agent_wakes_due_where($now)
{
    return "kind = 'app' AND status = 'active' AND wake_next_at > 0 AND wake_next_at <= '" . (int) $now . "'";
}

/**
 * The requests that wait at an agent's hourly brake: the condition of the
 * general job's look (ws_agent_waiting_due()) and of its pass
 * (ws_agent_waiting_hand_over()). Pure.
 *
 * @return string SQL
 */
function ws_agent_waiting_where()
{
    return "(agent LIKE 'await:%' OR agent LIKE 'mwait:%') AND status = 'queued'";
}

/**
 * The answered requests whose agents were not all woken (answer_write.php):
 * the condition of the same look and pass. A request lives a day, longer only
 * while its agent writes where it is. Pure.
 *
 * @param int $now
 * @return string SQL
 */
function ws_answer_wakes_where($now)
{
    return "status = 'answered' AND created_at > '" . ((int) $now - 259200) . "' AND agent LIKE 'agent:%' AND ai_state LIKE '%\"answer_wake\":%'";
}
