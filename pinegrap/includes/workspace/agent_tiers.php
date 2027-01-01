<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the risk tiers of what an agent does: 1 reading and messages,
 * 2 a reversible record change, 3 an irreversible one (a deletion, money, an
 * order's status, accounting, a user account). A channel's manager allows a
 * tier to an agent on its channel-agent row (agents.php, every tier above 1
 * off by default); a change above the allowed tier stays a proposal the
 * person applies. The tier of a change is read from the catalogue
 * (ws_change_types(), changes.php) and is pure here. A change within the
 * tier is applied at once and its ws_ai_changes row is the undo journal: a
 * member may put the record back for 7 days while nobody changed it since.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

define('WS_TIER_READ', 1);
define('WS_TIER_REVERSIBLE', 2);
define('WS_TIER_IRREVERSIBLE', 3);

/**
 * The kinds every change of which is irreversible: accounting records, user
 * accounts (an e-mail or a role changed reaches the person at once) and the
 * site's settings (they change the whole site, and always ask).
 *
 * @return string[]
 */
function ws_change_tier3_types()
{
    return array('erp_account', 'erp_quote', 'erp_invoice', 'erp_make', 'user', 'setting');
}

/**
 * The fields that make a change of their kind irreversible: an order's
 * status (a cancellation, a completed order) and its reason; a product's
 * stock count, stock tracking and backorder, which buyers meet at once (sold
 * out, or sold past what is on the shelf); a contact's membership link and
 * expiry, which open or end a person's access to member pages; and a
 * submission's status, whose completion writes to people. Pure.
 *
 * @return array kind => field names
 */
function ws_change_tier3_fields()
{
    return array(
        'order'   => array('status', 'cancellation_reason', 'cancel_booking', 'restock', 'restock_sent'),
        'stock'   => array('quantity'),
        'product' => array('track_stock', 'backorder'),
        'product_new' => array('track_stock', 'backorder'),
        'contact' => array('member_id', 'expiration_date'),
        'form'    => array('complete'),
    );
}

/**
 * The kinds of value that are money: an amount, and a product's prices by
 * market. Pure.
 *
 * @return string[]
 */
function ws_change_money_kinds()
{
    return array('money', 'market_prices');
}

/**
 * The tier of one record change. A deletion, any money field, a field of
 * ws_change_tier3_fields() (an order's status, stock, a membership, a submission's status) and every change of the kinds of
 * ws_change_tier3_types() are tier 3; any other change of a known kind is
 * tier 2, but for a field its kind lists under tier3. An unknown kind or
 * action counts as tier 3, so nothing new runs
 * unattended before it is classed; so does a create-only field, unless its
 * kind is marked create_reversible. Pure but for the catalogue.
 *
 * @param string   $type   a key of ws_change_types()
 * @param string   $action update, create, delete, add, remove, invoice, ship, reply, contact
 * @param string[] $fields the fields the change writes
 * @param array|null $types the catalogue, ws_change_types() when null
 * @return int 2 or 3
 */
function ws_change_tier($type, $action, $fields = array(), $types = null)
{
    $types = ($types === null) ? ws_change_types() : $types;
    $kind = $types[(string) $type] ?? null;

    if (!$kind || !in_array((string) $action, (array) ($kind['actions'] ?? array()), true)) {
        return WS_TIER_IRREVERSIBLE;
    }

    // An order marked as shipped mails the customer where the shop does; a
    // submission's reply mails its sender, and its contact has no way back.
    if (in_array((string) $type, ws_change_tier3_types(), true) || in_array((string) $action, array('delete', 'invoice', 'ship', 'reply', 'contact', 'edocument', 'waybill', 'unbill', 'return_inv', 'label', 'email', 'paid', 'credit', 'refund'), true)) {
        return WS_TIER_IRREVERSIBLE;
    }

    foreach ((array) $fields as $field) {
        $spec = $kind['fields'][(string) $field] ?? ($kind['job'][(string) $field] ?? null);

        // A kind whose new record is as reversible as a change to it (a file
        // saved from a canvas goes to the bin like any file) counts its
        // create-only fields as fields.
        // Named in a list, only those of them.
        $goes_back = $kind['create_reversible'] ?? false;

        if (($spec === null) && ((string) $action === 'create') && (is_array($goes_back) ? in_array((string) $field, $goes_back, true) : !empty($goes_back))) {
            $spec = $kind['create'][(string) $field] ?? null;
        }

        if (!$spec || in_array($spec[0], ws_change_money_kinds(), true)) {
            return WS_TIER_IRREVERSIBLE;
        }

        // A field its kind marks as reaching past the record (a page's
        // address: visitors' links; its folder: who may open it; a file's
        // folder; a product's tax; an offer's dates).
        if (in_array((string) $field, (array) ($kind['tier3'] ?? array()), true)) {
            return WS_TIER_IRREVERSIBLE;
        }

        if (in_array((string) $field, ws_change_tier3_fields()[(string) $type] ?? array(), true)) {
            return WS_TIER_IRREVERSIBLE;
        }
    }

    return WS_TIER_REVERSIBLE;
}

/**
 * The tier of a whole answer: its highest change. Pure but for the catalogue.
 *
 * @param array[]    $changes each type, action, fields (field => value, or a list of names)
 * @param array|null $types
 * @return int
 */
function ws_changes_tier($changes, $types = null)
{
    $tier = WS_TIER_READ;

    foreach ((array) $changes as $change) {
        $fields = (array) ($change['fields'] ?? array());
        $names = (array_values($fields) === $fields) ? $fields : array_keys($fields);
        $tier = max($tier, ws_change_tier((string) ($change['type'] ?? ''), (string) ($change['action'] ?? 'update'), $names, $types));
    }

    return $tier;
}

/**
 * Whether an agent allowed a tier in a channel may do what needs another.
 * A row's tier out of range counts as 1. Pure.
 *
 * @param int $allowed the channel-agent row's tier
 * @param int $needed
 * @return bool
 */
function ws_agent_tier_allows($allowed, $needed)
{
    $allowed = (int) $allowed;

    if (($allowed < WS_TIER_READ) || ($allowed > WS_TIER_IRREVERSIBLE)) {
        $allowed = WS_TIER_READ;
    }

    return (int) $needed <= $allowed;
}

/**
 * A channel-agent row's tier as the code reads it: 1 to 3; no row (0 or
 * NULL from MAX()) or a value out of range reads as 1. Pure.
 *
 * @param mixed $tier
 * @return int
 */
function ws_agent_tier_clean($tier)
{
    $tier = (int) $tier;

    return (($tier >= WS_TIER_READ) && ($tier <= WS_TIER_IRREVERSIBLE)) ? $tier : WS_TIER_READ;
}

/**
 * How long an agent's applied change may be undone.
 */
define('WS_AGENT_UNDO_SECONDS', 7 * 86400);

/**
 * Whether a waiting change replaces or takes off a file uploaded for the
 * record, which the save deletes for good (ws_cp_deletes_upload()): it is
 * asked of a person every time. Reads the database only for a change of a
 * form's files.
 *
 * @param array $row ws_ai_changes
 * @return bool
 */
function ws_change_deletes_upload($row)
{
    if (((string) ($row['record_type'] ?? '') !== 'form') || ((string) ($row['action'] ?? 'update') !== 'update')
        || in_array((string) ($row['status'] ?? ''), array('applied', 'undone'), true)) {
        return false;
    }

    foreach ((array) json_decode((string) ($row['fields'] ?? ''), true) as $item) {
        if (($item['name'] ?? '') === 'files') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_picture.php');

            return ws_cp_deletes_upload((int) ($row['record_id'] ?? 0), (array) ($item['from'] ?? array()));
        }
    }

    return false;
}

/**
 * Whether a waiting change makes a file of a canvas for a record's upload
 * field (change_cover.php): it puts a picture of the Workspace on the site,
 * so a person presses it every time. Pure.
 *
 * @param array $row ws_ai_changes
 * @return bool
 */
function ws_change_takes_canvas($row)
{
    foreach ((array) json_decode((string) ($row['fields'] ?? ''), true) as $item) {
        if (is_array($item) && (($item['name'] ?? '') === 'files') && is_array($item['to'] ?? null) && array_filter(array_column($item['to'], 'canvas'))) {
            return true;
        }
    }

    return false;
}

/**
 * The tier of one ws_ai_changes row, from its kind, action and the names of
 * the fields it writes; tier 3 where it deletes a file for good or replaces a
 * contact's e-mail address. Pure but for the catalogue and that file.
 *
 * @param array      $row   ws_ai_changes (record_type, action, fields as JSON)
 * @param array|null $types
 * @return int
 */
function ws_change_row_tier($row, $types = null)
{
    $fields = json_decode((string) ($row['fields'] ?? ''), true);
    $names = array();

    foreach (is_array($fields) ? $fields : array() as $item) {
        $names[] = (string) ($item['name'] ?? '');
    }

    return (ws_change_deletes_upload($row) || ws_change_replaces($row, $types)) ? WS_TIER_IRREVERSIBLE
        : ws_change_tier((string) ($row['record_type'] ?? ''), (string) ($row['action'] ?? 'update'), $names, $types);
}

/**
 * The fields of a kind that are asked of a person every time an assistant
 * or an application writes them, whatever its tier, its leave or its box
 * allows: a product put on sale or taken off, an offer switched on or off.
 * The catalogue names them (asks). Their tier says whether they go back:
 * these are asked and can be undone, where a tier 3 change cannot. Pure but
 * for the catalogue. A field asked only when its value is yes stands under
 * asks_yes instead (ws_change_asks_always()).
 *
 * @param string     $type
 * @param array|null $types ws_change_types()
 * @return string[]
 */
function ws_change_asks_fields($type, $types = null)
{
    $types = ($types === null) ? ws_change_types() : $types;

    return (array) ($types[(string) $type]['asks'] ?? array());
}

/**
 * Does this change ask a person every time? The one answer every place
 * reads that applies a change with nobody pressing. A kind that is not in
 * the catalogue asks; a deletion is held by its tier. Pure but for the
 * catalogue.
 *
 * @param string     $type
 * @param string     $action
 * @param string[]   $fields the names of the fields it writes
 * @param array|null $types
 * @param array|null $values field => value where they are known; a field of
 *                           asks_yes (a contact's opt-in) asks unless its
 *                           value is known to be no
 * @return bool
 */
function ws_change_asks_always($type, $action, $fields, $types = null, $values = null)
{
    $types = ($types === null) ? ws_change_types() : $types;

    if (!isset($types[(string) $type])) {
        return true;
    }

    $asks = ws_change_asks_fields($type, $types);

    foreach ((array) ($types[(string) $type]['asks_yes'] ?? array()) as $name) {
        if (!is_array($values) || !array_key_exists($name, $values) || !empty($values[$name])) {
            $asks[] = $name;
        }
    }

    return ((string) $action !== 'delete') && (array_intersect(array_map('strval', (array) $fields), $asks) !== array());
}

/**
 * The values a ws_ai_changes row writes, field => value, as far as they can
 * be read: a bulk change's rows are left out. Pure.
 *
 * @param array $row
 * @return array
 */
function ws_change_row_values($row)
{
    $fields = json_decode((string) ($row['fields'] ?? ''), true);

    if ((string) ($row['action'] ?? '') === 'bulk') {
        return isset($fields['field'], $fields['value']) ? array((string) $fields['field'] => $fields['value']) : array();
    }

    return array_column(array_filter((array) $fields, 'is_array'), 'to', 'name');
}

/**
 * Whether a change writes over a value that is there in a field its kind
 * marks (replaces): a contact's e-mail address. Filling an empty one, or a
 * new record, does not; a value before that is not known counts as there.
 * Pure but for the catalogue.
 *
 * @param array      $row   ws_ai_changes
 * @param array|null $types
 * @return bool
 */
function ws_change_replaces($row, $types = null)
{
    $types = ($types === null) ? ws_change_types() : $types;
    $marked = (array) ($types[(string) ($row['record_type'] ?? '')]['replaces'] ?? array());

    if (!$marked || ((string) ($row['action'] ?? 'update') !== 'update')) {
        return false;
    }

    foreach ((array) json_decode((string) ($row['fields'] ?? ''), true) as $item) {
        if (in_array((string) ($item['name'] ?? ''), $marked, true)
            && (!isset($item['from']) || ((trim((string) $item['from']) !== '') && (trim((string) $item['from']) !== trim((string) ($item['to'] ?? '')))))) {
            return true;
        }
    }

    return false;
}

/**
 * The names of the fields a ws_ai_changes row writes: its list, or what a
 * bulk change sets and the rows it makes. Null when they cannot be read.
 * Pure.
 *
 * @param array $row
 * @return string[]|null
 */
function ws_change_row_names($row)
{
    $fields = json_decode((string) ($row['fields'] ?? ''), true);

    if (!is_array($fields)) {
        return null;
    }

    $names = array();

    if ((string) ($row['action'] ?? '') !== 'bulk') {
        foreach ($fields as $item) {
            $names[] = (string) ($item['name'] ?? '');
        }

        return $names;
    }

    $names = array_merge(array($fields['field'] ?? ''), (array) ($fields['fields'] ?? array()));

    foreach ((array) ($fields['rows'] ?? array()) as $made) {
        $names = array_merge($names, array_keys((array) $made));
    }

    return array_values(array_unique(array_filter(array_map('strval', array_filter($names, 'is_scalar')), 'strlen')));
}

/**
 * ws_change_asks_always() for a ws_ai_changes row, one or many records. One
 * whose fields cannot be read asks; a call of an MCP server's tool is no
 * change to a record. Pure but for the catalogue.
 *
 * @param array      $row
 * @param array|null $types
 * @return bool
 */
function ws_change_row_asks_always($row, $types = null)
{
    $types = ($types === null) ? ws_change_types() : $types;
    $type = (string) ($row['record_type'] ?? '');
    $action = (string) ($row['action'] ?? 'update');

    if ($type === 'mcp_call') {
        return false;
    }

    // A flow started: what its boxes write is what the change writes. One
    // turned on that writes an answer nobody reads first is a person's press.
    if (($type === 'flow_state') && isset($types[$type])) {
        return (in_array('run', (array) (ws_change_row_names($row) ?? array('run')), true) && ws_flow_asks((int) ($row['record_id'] ?? 0), $types))
            || (ws_flow_unread_turned_on($row) !== '');
    }

    if (ws_change_takes_canvas($row)) {
        return true;
    }

    if (isset($types[$type]) && (ws_change_asks_fields($type, $types) === array()) && empty($types[$type]['asks_yes'])) {
        return false;
    }

    // Many records deleted at once: held as a deletion is.
    if (($action === 'bulk') && ((json_decode((string) ($row['fields'] ?? ''), true)['action'] ?? '') === 'delete')) {
        return false;
    }

    $names = ws_change_row_names($row);

    if (($names !== null) && !ws_change_asks_always($type, $action, $names, $types, ws_change_row_values($row))) {
        return false;
    }

    return !ws_change_standing_permission($row);
}

/**
 * The kinds, with their fields, that may ever have a standing permission. A
 * kind that is not here is asked every time for good. Pure.
 *
 * @return array kind => field names
 */
function ws_change_standing_kinds()
{
    return array('product' => array('enabled'), 'offer' => array('status'));
}

/**
 * Is there a standing permission for this change of this person with this
 * assistant (standing_leave.php)? Whatever cannot be read is none, and the
 * change is asked.
 *
 * @param array $row ws_ai_changes
 * @return bool
 */
function ws_change_standing_permission($row)
{
    if (!isset(ws_change_standing_kinds()[(string) ($row['record_type'] ?? '')])) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/standing_leave.php');

    return ws_standing_of_row($row, ws_request_carried()) !== null;
}

/**
 * Whether a change is one of those asked every time that a person may take
 * back for the days Undo stays, also when they pressed Allow themselves: a
 * product's "on sale", an offer's status, one record changed. A new record
 * is none: its way back would be a deletion. Pure but for the catalogue.
 *
 * @param array      $row
 * @param array|null $types
 * @return bool
 */
function ws_agent_undo_asked($row, $types = null)
{
    $type = (string) ($row['record_type'] ?? '');

    return isset(ws_change_standing_kinds()[$type]) && ((string) ($row['action'] ?? 'update') === 'update')
        && ws_change_asks_always($type, 'update', (array) ws_change_row_names($row), $types);
}

/**
 * Whether a change writes the alt texts of a product's pictures and nothing
 * else: each old text is kept with it, so the person who pressed Apply takes
 * it back too. Pure.
 *
 * @param array $row ws_ai_changes
 * @return bool
 */
function ws_agent_undo_texts($row)
{
    return ((string) ($row['record_type'] ?? '') === 'product') && ((string) ($row['action'] ?? 'update') === 'update')
        && (ws_change_row_names($row) === array('image_alts'));
}

/**
 * Whether the changes of one answer are applied at once: every one of them
 * is a change to a record within the tier the agent is allowed in the
 * channel, and that tier is above reading. One change above it keeps the
 * whole answer a proposal, so a person never meets half an answer. Pure but
 * for the catalogue.
 *
 * @param array[]    $rows    ws_ai_changes, pending
 * @param int        $allowed the channel-agent row's tier (1 with no row)
 * @param array|null $types
 * @return bool
 */
function ws_agent_applies_at_once($rows, $allowed, $types = null)
{
    if (empty($rows) || !ws_agent_tier_allows($allowed, WS_TIER_REVERSIBLE)) {
        return false;
    }

    $types = ($types === null) ? ws_change_types() : $types;

    foreach ((array) $rows as $row) {
        // A chain always asks the person, step by step.
        if ((int) ($row['chain_id'] ?? 0) > 0) {
            return false;
        }

        if (!ws_agent_tier_allows($allowed, ws_change_row_tier($row, $types))) {
            return false;
        }

        // A kind that moves money or reaches the customer on every change
        // (a return's move, a gift card) waits for a person whatever the tier.
        if (!empty($types[(string) ($row['record_type'] ?? '')]['ask_always'])) {
            return false;
        }

        // So does a change that deletes a file for good.
        if (ws_change_deletes_upload($row)) {
            return false;
        }

        // So does a product put on sale or taken off, an offer switched.
        if (ws_change_row_asks_always($row, $types)) {
            return false;
        }

        // And a submission made complete, which writes to people.
        if ((string) ($row['record_type'] ?? '') === 'form') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_form_complete.php');

            if (ws_change_form_row_finishes($row)) {
                return false;
            }
        }
    }

    return true;
}

/**
 * The change that puts a record back as it was before an agent's change: an
 * update written back from its before values, a new record deleted. Null when
 * the change cannot be undone: a tier 3 change (it was allowed as
 * irreversible), a kind that cannot delete what it made, or a field whose
 * value the record does not keep (nothing to compare it with). A kind none of
 * whose fields is kept in a column (a new page) has nothing to compare at all:
 * what it made is deleted under its own check. A new task, note or calendar
 * event is taken away while nobody worked on it (change_made_undo.php). Pure
 * but for the catalogue.
 *
 * @param array      $row   ws_ai_changes
 * @param array|null $types
 * @return array|null action (update | delete | bulk), task (what a task's change
 *                    kept, task_whole.php), fields (name, from, to: the
 *                    value the record should hold now, the one it gets back;
 *                    to_engines: the engines a translation's texts are
 *                    written back with, when the change kept them)
 */
function ws_agent_undo_reverse($row, $types = null)
{
    $types = ($types === null) ? ws_change_types() : $types;
    $type = (string) ($row['record_type'] ?? '');
    $action = (string) ($row['action'] ?? 'update');
    $kind = $types[$type] ?? null;

    // Many e-mail conversations: what each had is kept with the change.
    if ($kind && ($action === 'bulk') && ($type === 'mail_state')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

        return (ws_ai_mk_undo_of($row) !== array()) ? array('action' => 'bulk', 'fields' => array()) : null;
    }

    // A record of the memory, a removed one too (assistant_memory_write.php).
    if ($kind && ($type === 'memory_record')) {
        return ws_memory_record_undoable($row) ? array('action' => $action, 'fields' => array()) : null;
    }

    // A mark, a task made of a message's item (talk_work.php).
    if ($kind && in_array($type, ws_ai_tw_undone(), true)) {
        return (ws_ai_tw_undo_of($row) !== null) ? array('action' => 'update', 'fields' => array()) : null;
    }

    // So are the rows of a card of work (bulk_work.php).
    if ($kind && ws_bulk_work_row_is($row)) {
        return (ws_bulk_work_undo_of($row) !== array()) ? array('action' => 'bulk', 'fields' => array()) : null;
    }

    // A post the Site keeper put on the site by itself (site_keeper_publish.php).
    if ($kind && ($type === 'form') && ((int) ($row['record_id'] ?? 0) > 0)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');

        if (ws_keeper_publication_own($row)) {
            return array('action' => 'update', 'fields' => array(array('name' => 'complete', 'from' => true, 'to' => false)));
        }
    }

    // A new task, note or calendar event goes by its own rule, whatever tier
    // its channel or calendars give it (change_made_undo.php).
    if ($kind && ($action === 'create')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_made_undo.php');

        if (ws_made_undo_is($row)) {
            $kept = ws_task_whole_kept($row);

            return array('action' => 'delete', 'fields' => array()) + (($kept !== null) ? array('task' => $kept) : array());
        }
    }

    if (!$kind || ((int) ($row['record_id'] ?? 0) <= 0) || (ws_change_row_tier($row, $types) !== WS_TIER_REVERSIBLE)) {
        return null;
    }

    if ($action === 'create') {
        // A person's own plan has no delete to propose; its card may still be
        // taken back by its owner (ws_ai_pk_own_plan_back()).
        if (!in_array('delete', (array) ($kind['actions'] ?? array()), true) && ($type !== 'own_plan')) {
            return null;
        }
    } elseif ($action !== 'update') {
        return null;
    }

    // A task's change kept every part it altered, the steps too.
    $kept = ws_task_whole_kept($row);

    if ($kept !== null) {
        return array('action' => ($action === 'create') ? 'delete' : 'update', 'fields' => array(), 'task' => $kept);
    }

    if (($action === 'create') && ws_agent_undo_compares_nothing($kind)) {
        return array('action' => 'delete', 'fields' => array());
    }

    $fields = json_decode((string) ($row['fields'] ?? ''), true);
    $out = array();

    foreach (is_array($fields) ? $fields : array() as $item) {
        $spec = $kind['fields'][(string) ($item['name'] ?? '')] ?? ($kind['job'][(string) ($item['name'] ?? '')] ?? null);

        if (!$spec || ((string) ($spec[3] ?? '') === '')) {
            return null;
        }

        // A plan item that named nobody goes back by its scope, which takes
        // the people off; the people field takes no empty list.
        if (($type === 'plan_item') && ($action === 'update') && ($item['name'] === 'people') && empty($item['from'])) {
            continue;
        }

        $back = array(
            'name' => (string) $item['name'],
            'from' => $item['to'] ?? '',
            'to'   => ($action === 'create') ? '' : ($item['from'] ?? ''),
        );

        // A translation's texts go back with the engines that wrote them.
        if (($action === 'update') && is_array($item['from_engines'] ?? null) && !empty($item['from_engines'])) {
            $back['to_engines'] = $item['from_engines'];
        }

        $out[] = $back;
    }

    if (empty($out)) {
        return null;
    }

    return array('action' => ($action === 'create') ? 'delete' : 'update', 'fields' => $out);
}

/**
 * Whether no field of a kind names a column of its record, so a record it
 * made cannot be laid against what was written. Pure.
 *
 * @param array $kind its entry of ws_change_types()
 * @return bool
 */
function ws_agent_undo_compares_nothing($kind)
{
    $fields = (array) ($kind['fields'] ?? array());

    foreach ($fields as $spec) {
        if ((string) ($spec[3] ?? '') !== '') {
            return false;
        }
    }

    return !empty($fields);
}

/**
 * Who applies a change at once so that it may be undone: an application's
 * agent within its tier ('app'), an assistant's job as its box allows
 * ('assist'). Pure.
 *
 * @return string[]
 */
function ws_agent_undo_kinds()
{
    return array('app', 'assist');
}

/**
 * The kinds an applied change of which is undone whoever applied it, the
 * person who pressed Apply included. Pure.
 *
 * @return string[]
 */
function ws_agent_undo_always()
{
    return array_merge(array('mail_state', 'own_plan', 'memory_record'), ws_ai_tw_undone());
}

/**
 * Whether the person in the change's record was erased (the kinds of
 * pg_privacy_ws_records()): it says who, when and which fields, and holds no
 * value any more (_pg_privacy_erase_apply_ws_ai_changes()).
 * Pure.
 *
 * @param array $row ws_ai_changes
 * @return bool
 */
function ws_change_erased($row)
{
    return in_array((string) ($row['record_type'] ?? ''), array('contact', 'erp_account', 'form', 'record_new', 'order', 'return', 'booking', 'user'), true) && ((string) ($row['snapshot'] ?? '') === '{"erased":true}');
}

/**
 * The card of a change whose person was erased: what was asked and which
 * fields, nobody's values, and nothing to press.
 *
 * @param array  $viewer
 * @param array  $row      ws_ai_changes
 * @param array  $kind     its entry of ws_change_types()
 * @param array  $people   ws_people()
 * @param string $proposer the application that proposed it, '' for none
 * @param array  $refs     ws_refs_resolve()
 * @return array as ws_changes_map() draws it
 */
function ws_change_erased_entry($viewer, $row, $kind, $people, $proposer, $refs)
{
    $type = (string) $row['record_type'];
    $tag = (string) ($kind['tag'] ?? '');
    $action = (string) ($row['action'] ?? 'update');
    $bulk = ($action === 'bulk');
    $kept = json_decode((string) $row['fields'], true);
    $kept = is_array($kept) ? $kept : array();
    $sees = ws_change_sees($viewer, $type, $kind['right'], $row);
    $names = $bulk ? array((string) ($kept['field'] ?? '')) : array_map(function ($item) {
        return is_array($item) ? (string) ($item['name'] ?? '') : '';
    }, $kept);
    $items = array();

    foreach ($sees ? $names : array() as $name) {
        $field = ws_change_field($kind, $name);

        if ($field !== null) {
            $items[] = array('name' => $name, 'label' => $field[2], 'from' => '', 'to' => '', 'html' => '');
        }
    }

    $labels = array('create' => lang('New record'), 'delete' => lang('To be deleted'), 'bulk' => lang('Bulk change'));
    $status = (string) $row['status'];

    return array(
        'id'           => (int) $row['id'],
        'type'         => $type,
        'type_label'   => $kind['label'],
        'icon'         => '',
        'note'         => ($type === 'erp_account')
            ? lang('The person was erased from this account. The values of this change are no longer kept.')
            : (($type === 'contact') ? lang('The contact was erased. The values of this change are no longer kept.')
                : lang('The person in this record was erased. The values of this change are no longer kept.')),
        'alone'        => false,
        'action'       => $action,
        'action_label' => $labels[$action] ?? '',
        'record_html'  => ($sees && !$bulk && ($tag !== '') && ((int) $row['record_id'] > 0)) ? ws_render_inline('<#' . $tag . ':' . (int) $row['record_id'] . '>', $refs) : '',
        'record_label' => '',
        'fields'       => $items,
        'count'        => count($names),
        'hidden'       => !$sees,
        'reason'       => '',
        'warning'      => '',
        'picture'      => null,
        'off_sale'     => null,
        'ways_in'      => null,
        'status'       => $status,
        'error'        => ($status === 'failed') ? lang('It could not be applied.') : '',
        'asker'        => (string) ($people[(int) $row['requested_by']]['name'] ?? ''),
        'decided_by'   => (string) ($people[(int) $row['decided_by']]['name'] ?? ''),
        'decided'      => ((int) $row['decided_at'] > 0) ? ws_time_label($row['decided_at']) : '',
        'decision_id'  => (int) $row['decision_message_id'],
        'can_apply'    => false,
        'no_right'     => false,
        'can_dismiss'  => false,
        'proposer'     => $proposer,
        'by_agent'     => in_array((string) ($row['applied_by_kind'] ?? 'user'), ws_agent_undo_kinds(), true),
        'can_undo'     => false,
        'undone_by'    => (string) ($people[(int) ($row['undone_by'] ?? 0)]['name'] ?? ''),
        'undone'       => ((int) ($row['undone_at'] ?? 0) > 0) ? ws_time_label($row['undone_at']) : '',
    );
}

/**
 * Whether an applied change can still be undone: an agent's tier or an
 * assistant's job applied it, or its kind is always undone
 * (ws_agent_undo_always()) as a card of many tasks or plan items is, or it
 * is asked every time and goes back (ws_agent_undo_asked()), or it writes
 * alt texts alone (ws_agent_undo_texts()); it is applied
 * and not undone, and it is less than 7 days old. Pure but for the
 * catalogue.
 *
 * @param array      $row ws_ai_changes
 * @param int        $now
 * @param array|null $types
 * @return bool
 */
function ws_agent_undo_open($row, $now, $types = null)
{
    return (in_array((string) ($row['applied_by_kind'] ?? 'user'), ws_agent_undo_kinds(), true)
            || in_array((string) ($row['record_type'] ?? ''), ws_agent_undo_always(), true) || ws_bulk_work_row_is($row)
            || ws_agent_undo_asked($row, $types) || ws_agent_undo_texts($row))
        && ((string) ($row['status'] ?? '') === 'applied') && !ws_change_erased($row)
        && ((int) ($row['decided_at'] ?? 0) > 0)
        && (((int) $now - (int) $row['decided_at']) <= WS_AGENT_UNDO_SECONDS);
}

/**
 * How long after the change was decided the agent's own write may still
 * stamp the record it made.
 */
define('WS_AGENT_UNDO_WRITE_SECONDS', 10);

/**
 * The kinds an agent may make at once and whose deletion is final (no
 * recycle bin), by the column that keeps their last change. A new kind of
 * that sort is added here. Pure.
 *
 * @return array kind => column
 */
function ws_agent_undo_stamps()
{
    return array_fill_keys(array('contact', 'offer', 'product_new', 'shipping_method', 'shipping_zone', 'country', 'state', 'arrival_date', 'referral_source'), 'timestamp')
        + array_fill_keys(array('calendar_event', 'record_new', 'product_attribute', 'ship_date_adjustment', 'verified_address', 'menu_item', 'calendar',
            'contact_group', 'event_location', 'ad', 'auto_dialog'), 'last_modified_timestamp')
        + array_fill_keys(array('own_plan', 'note_group', 'board_column'), 'updated_at')
        + array('folder' => 'folder_timestamp');
}

/**
 * Whether somebody changed a record an agent made since it was made, read
 * from the record's last-change time. Only for the kinds whose deletion is
 * final (ws_agent_undo_stamps()): undoing their creation would delete a
 * person's later edits with it, also of fields the agent did not write. Pure.
 *
 * @param string $type
 * @param array  $record the record as ws_change_record() reads it
 * @param int    $decided_at when the agent's change was applied
 * @return bool
 */
function ws_agent_undo_touched($type, $record, $decided_at)
{
    $column = ws_agent_undo_stamps()[(string) $type] ?? '';

    if (($column === '') || !isset($record[$column])) {
        return false;
    }

    return (int) $record[$column] > ((int) $decided_at + WS_AGENT_UNDO_WRITE_SECONDS);
}

/**
 * Whether a record an agent made has since been given records that its
 * deletion takes with it and its own last-change time does not tell: a
 * country's states.
 *
 * @param string $type
 * @param int    $id
 * @return bool
 */
function ws_agent_undo_filled($type, $id)
{
    return ((string) $type === 'country') && ((int) db_value("SELECT COUNT(*) FROM states WHERE country_id = '" . (int) $id . "'") > 0);
}

/**
 * Why a draft a job wrote (record_new) stays where it is, so that no Undo is
 * offered for it: it no longer reads as it was written, by a person's edit
 * or by the Status and the date its publication filled, and
 * ws_agent_change_undo() would refuse. A record on the site is not asked: its
 * publication goes back first.
 *
 * @param array $viewer
 * @param array $change a row of ws_ai_changes
 * @return string the reason, '' where nothing holds it and for another kind
 */
function ws_agent_undo_draft_stays($viewer, $change)
{
    if (((string) $change['record_type'] !== 'record_new') || ((string) $change['action'] !== 'create')
        || ((string) db_value("SELECT complete FROM forms WHERE id = '" . (int) $change['record_id'] . "'") !== '0')) {
        return '';
    }

    $reverse = ws_agent_undo_reverse($change);

    if ($reverse === null) {
        return '';
    }

    $back = array('action' => $reverse['action'], 'fields' => json_encode($reverse['fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) + $change;
    $laid = ws_change_apply_record_check($viewer, $back);

    if ($laid['ok'] && !ws_agent_undo_touched((string) $change['record_type'], (array) $laid['record'], (int) $change['decided_at'])) {
        return '';
    }

    return ($laid['ok'] || $laid['stale']) ? lang('The record changed after this change, so it cannot be undone.') : (string) $laid['error'];
}

/**
 * Is the undo journal there? Files land before the upgrade (11.0.174).
 *
 * @return bool
 */
function ws_agent_undo_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_ai_changes', 'applied_by_kind') && pg_schema_has('ws_ai_changes', 'undone_at');
    }

    return $ready;
}

/**
 * The tier an application's agent is allowed in a channel: the highest of its
 * allowed channel-agent rows while the agent is active, 1 with none. An OAuth connection and the
 * assistants have no agent row: their changes stay proposals.
 *
 * @param int    $channel_id
 * @param string $agent_key ws_ai_requests.agent (app:<id>)
 * @return int
 */
function ws_channel_agent_tier_of($channel_id, $agent_key)
{
    $parsed = function_exists('ws_proposal_agent_parse') ? ws_proposal_agent_parse($agent_key) : null;

    if (!$parsed || ($parsed['kind'] !== 'app') || ((int) $channel_id <= 0) || !ws_agents_ready()) {
        return WS_TIER_READ;
    }

    return ws_agent_tier_clean(db_value(ws_channel_agent_tier_sql((int) $channel_id, (int) $parsed['id'])));
}

/**
 * The query of ws_channel_agent_tier_of(): the highest tier of an
 * application's allowed rows in a channel, counting only an active agent.
 * A paused or switched-off agent keeps its key for the API, but whatever it
 * proposes stays a card a person decides. Pure.
 *
 * @param int $channel_id
 * @param int $app_id
 * @return string
 */
function ws_channel_agent_tier_sql($channel_id, $app_id)
{
    return "SELECT MAX(ca.tier) FROM ws_channel_agents ca
        JOIN ws_agents a ON a.id = ca.agent_id
        WHERE ca.channel_id = '" . (int) $channel_id . "' AND ca.allowed = 1
            AND a.kind = 'app' AND a.status = 'active' AND a.app_id = '" . (int) $app_id . "'";
}

/**
 * Applies at once the changes an application's agent proposed in a channel
 * when the tier it is allowed there covers all of them, in the name of the
 * person it acts for, each marked as applied by the agent so a member may
 * undo it. Anything else stays a proposal on its card.
 *
 * @param array  $viewer     the person the application acts for
 * @param int    $request_id the proposal's ws_ai_requests row
 * @param string $agent_key
 * @param array  $channel
 * @return int how many were applied
 */
function ws_agent_apply_within_tier($viewer, $request_id, $agent_key, $channel)
{
    if (!ws_agent_undo_ready() || !$channel) {
        return 0;
    }

    $rows = (array) db_items("SELECT * FROM ws_ai_changes WHERE request_id = '" . (int) $request_id . "' AND status = 'pending' ORDER BY id");

    if (!ws_agent_applies_at_once($rows, ws_channel_agent_tier_of((int) $channel['id'], $agent_key))) {
        return 0;
    }

    $applied = 0;

    foreach ($rows as $row) {
        $done = ws_change_apply($viewer, (int) $row['id'], true);

        if ($done['ok']) {
            $applied++;
        }
    }

    return $applied;
}

/**
 * Whether the site itself may take a change back with a way back of its own:
 * a page or a post that a run of the Site keeper put on the site, in the Site
 * keeper's name. No right is asked, as the page only leaves the site. Pure.
 *
 * @param array $viewer
 * @param array $change ws_ai_changes row
 * @return bool
 */
function ws_agent_undo_by_site($viewer, $change)
{
    return pg_user_id_is_keeper($viewer['id'] ?? 0) && pg_user_id_is_keeper($change['requested_by'] ?? 0) && ((string) ($change['applied_by_kind'] ?? '') === 'assist')
        && ((int) ($change['assist_job_id'] ?? 0) > 0) && in_array((string) $change['record_type'], array('page_publish', 'form'), true);
}

/**
 * Whether the person may put back a change an agent or an assistant's job
 * applied at once: a member who may post in the channel and change that
 * kind of record, within 7 days, with a way back. Whether the record still
 * holds what was written is laid against it as the undo runs.
 *
 * @param array      $viewer
 * @param int        $change_id
 * @param array|null $reverse   the way back, where the caller knows it (ws_agent_change_undo())
 * @return array ok, error, status, change, channel, reverse
 */
function ws_agent_change_undo_check($viewer, $change_id, $reverse = null)
{
    $refuse = function ($error, $status) {
        return array('ok' => false, 'error' => $error, 'status' => $status, 'change' => null, 'channel' => null, 'reverse' => null);
    };

    if (!ws_changes_ready() || !ws_agent_undo_ready()) {
        return $refuse(lang('Invalid request.'), 503);
    }

    $change = db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $change_id . "'");

    if (!is_array($change)) {
        return $refuse(lang('That proposal could not be found.'), 404);
    }

    $channel = ((int) $change['channel_id'] > 0) ? ws_channel($change['channel_id']) : null;

    // On a task, as its changes are applied: by whoever may see it, with no
    // decision in a channel. The site itself takes a publication of its
    // keeper's run back wherever the card stands, a channel closed since too.
    if (($reverse !== null) && !ws_agent_undo_by_site($viewer, $change)) {
        return $refuse(lang('Invalid request.'), 403);
    }

    if (($reverse === null) && !ws_change_place_open($viewer, $change)) {
        return $refuse(($channel || ((int) ($change['task_id'] ?? 0) === 0)) ? lang('You cannot post in that channel.') : lang('That task could not be found.'), 403);
    }

    $by_site = ($reverse !== null);
    $reverse = $by_site ? $reverse : ws_agent_undo_reverse($change);

    if (!ws_agent_undo_open($change, time()) || ($reverse === null)) {
        return $refuse(lang('This change can no longer be undone.'), 422);
    }

    // A later step of its chain that stands on this one.
    if ((int) ($change['chain_id'] ?? 0) > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_chain_apply.php');
        $held = ws_change_chain_undo_refusal($change);

        if ($held !== '') {
            return $refuse($held, 409);
        }
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
    $may = $by_site || (((string) $change['record_type'] === 'mail_state') ? ws_ai_mk_undo_allowed($viewer, $change)
        : (ws_bulk_work_row_is($change) ? ws_bulk_work_undo_allowed($viewer, $change) : ws_change_allowed($viewer, (string) $change['record_type'], (int) $change['record_id'])));

    if (!$may) {
        return $refuse(lang('You may not change a record of this kind.'), 403);
    }

    return array('ok' => true, 'error' => '', 'status' => 200, 'change' => $change, 'channel' => $channel, 'reverse' => $reverse);
}

/**
 * Puts a record back as it was before a change an agent or an assistant's
 * job applied at once (ws_agent_change_undo_check()). A locked decision
 * under the change says who undid it; a job's log says so too.
 *
 * @param array      $viewer
 * @param int        $change_id
 * @param array|null $reverse   action and fields of the way back, given by the site alone
 *                              where it takes back what a run of the Site keeper published
 *                              (site_keeper_look_after.php); never by a person's request
 * @return array ok, error, decision_id
 */
function ws_agent_change_undo($viewer, $change_id, $reverse = null)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'decision_id' => 0);
    };

    $checked = ws_agent_change_undo_check($viewer, $change_id, $reverse);

    if (!$checked['ok']) {
        return $fail($checked['error']);
    }

    $change = $checked['change'];
    $channel = $checked['channel'];
    $reverse = $checked['reverse'];
    $type = (string) $change['record_type'];

    // A new page its own job put on the site comes off it first.
    if (($type === 'page_new') && ($reverse['action'] === 'delete')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

        if (pg_user_id_is_keeper($change['requested_by'] ?? 0)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_page.php');

            if (ws_keeper_page_touched((int) $change['record_id'])) {
                return $fail(lang('The record changed after this change, so it cannot be undone.'));
            }
        }

        $held = ws_assist_pn_undo_publishing($viewer, $change);

        if ($held !== '') {
            return $fail($held);
        }
    }

    if (function_exists('ws_ai_voice_change')) {
        ws_ai_voice_change($change);
    }

    // Taken first, so two clicks cannot both write the record back.
    db("UPDATE ws_ai_changes SET status = 'undone', undone_by = '" . (int) $viewer['id'] . "', undone_at = '" . time() . "'
        WHERE id = '" . (int) $change['id'] . "' AND status = 'applied'
            AND (applied_by_kind IN ('" . implode("','", ws_agent_undo_kinds()) . "') OR record_type IN ('" . implode("','", ws_agent_undo_always()) . "')
                OR (action = 'bulk' AND record_type IN ('" . implode("','", ws_bulk_work_types()) . "'))"
                . ((ws_agent_undo_asked($change) || ws_agent_undo_texts($change)) ? " OR record_type = '" . e($type) . "'" : '') . ")");

    if (mysqli_affected_rows(db::$con) !== 1) {
        return $fail(lang('This change can no longer be undone.'));
    }

    $release = function () use ($change) {
        db("UPDATE ws_ai_changes SET status = 'applied', undone_by = 0, undone_at = 0 WHERE id = '" . (int) $change['id'] . "' AND status = 'undone'");
    };

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

    // E-mail conversations, one or many: each by what was kept of it.
    if ($type === 'mail_state') {
        $undone = ws_ai_mk_undo($viewer, $change);

        if (!$undone['ok']) {
            $release();

            return $fail($undone['error']);
        }

        return ws_agent_undo_said($viewer, $change, $channel, lang(array('string' => 'Undone: {var:1}', 'vars' => ws_ai_mk_undone_text($undone['done'], $undone['left']))));
    }

    // A record of the memory: its card alone says so.
    if ($type === 'memory_record') {
        $undone = ws_memory_record_undo($viewer, $change);

        if (!$undone['ok']) {
            $release();

            return $fail($undone['error']);
        }

        ws_message_touch($change['message_id']);

        return array('ok' => true, 'error' => '', 'decision_id' => 0);
    }

    // A message's mark, a task made of its item (talk_work.php).
    if (in_array($type, ws_ai_tw_undone(), true)) {
        $undone = ws_ai_tw_undo($viewer, $change);

        if (!$undone['ok']) {
            $release();

            return $fail($undone['error']);
        }

        return ws_agent_undo_said($viewer, $change, $channel, $undone['said']);
    }

    // Many tasks or plan items: the rows the card wrote, together.
    if (ws_bulk_work_row_is($change)) {
        $undone = ws_bulk_work_undo($viewer, $change);

        if (!$undone['ok']) {
            $release();

            return $fail($undone['error']);
        }

        // Rows only others may put back: the card keeps its Undo for them.
        if (!empty($undone['open'])) {
            $release();
        }

        return ws_agent_undo_said($viewer, $change, $channel, lang(array('string' => 'Undone: {var:1}', 'vars' => $undone['said'])));
    }

    $back = $change;
    $back['action'] = $reverse['action'];
    $back['fields'] = json_encode($reverse['fields'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    // A new task, note or calendar event asks who worked on it since.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_made_undo.php');
    $made = ws_made_undo_is($change);
    $laid = $made ? ws_made_undo_check($change, $reverse) : ws_change_apply_record_check($viewer, $back);

    if (!$laid['ok']) {
        $release();

        return $fail($laid['stale'] ? lang('The record changed after this change, so it cannot be undone.') : $laid['error']);
    }

    // A new record somebody edited since is not deleted with their edits.
    if (($reverse['action'] === 'delete') && (ws_agent_undo_touched($type, (array) $laid['record'], (int) $change['decided_at']) || ws_agent_undo_filled($type, $change['record_id']))) {
        $release();

        return $fail(lang('The record changed after this change, so it cannot be undone.'));
    }

    // A task somebody changed since, in a part this change wrote.
    if (isset($reverse['task']) && ws_task_whole_moved_on((int) $change['record_id'], $reverse['task']['after'])) {
        $release();

        return $fail(lang('The record changed after this change, so it cannot be undone.'));
    }

    $values = ($reverse['action'] === 'delete') ? array() : $laid['values'];
    $opt_in_plan = ($type === 'contact') ? ws_contact_opt_in_plan($change, (array) $laid['record']) : null;

    if (($opt_in_plan !== null) && ($reverse['action'] !== 'delete')) {
        // An opt-in alone that may have been answered since: nothing is left
        // to put back.
        if ($opt_in_plan['held'] && !$opt_in_plan['others'] && (array_keys($values) === array('opt_in'))) {
            $release();

            return $fail(lang('The record changed after this change, so it cannot be undone.'));
        }

        $values['__opt_in'] = $opt_in_plan;
    }

    // The cancelled dates a moved event lost are cancelled again with it.
    if (($type === 'calendar_event') && ($reverse['action'] !== 'delete')) {
        $dates_back = ws_change_calendar_event_dates_back(json_decode((string) $change['fields'], true), (array) $laid['record']);

        if ($dates_back === false) {
            $release();

            return $fail(lang('The record changed after this change, so it cannot be undone.'));
        }

        if ($dates_back !== null) {
            $values['__dates_back'] = $dates_back;
        }
    }

    // The pictures put back get their alt texts back.
    if (($type === 'product') && ($reverse['action'] !== 'delete')) {
        $values['__alts_back'] = ws_pr_alts_back(json_decode((string) $change['fields'], true)) ?? array();
    }

    ws_change_open_load();
    $site = ws_change_site_before($type, $reverse['action'], (int) $change['record_id']);

    if ($made) {
        $done = ws_made_undo_write($viewer, $change, $laid['record']);
    } elseif ($type === 'own_plan') {
        $done = ws_ai_pk_own_plan_back($viewer, $reverse['action'], $laid['record'], $values);
    } elseif (isset($reverse['task']) && ($reverse['action'] === 'update')) {
        $done = ws_task_whole_back($viewer, (int) $change['record_id'], (array) $reverse['task']['before']);
    } else {
        $done = ws_change_write($viewer, $type, $reverse['action'], $laid['record'], $values, false);
    }

    if (!$done['ok']) {
        $release();

        return $fail($done['error']);
    }

    // A picture its job put, with the copies under its words, where nothing on
    // the site shows it any more.
    if ((int) ($change['assist_job_id'] ?? 0) > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_languages.php');
        ws_assist_pl_left($viewer, $change);
    }

    // Changes that still wait for the record taken away here.
    ws_change_new_decided('change:' . (int) $change['id'], (int) $change['message_id']);

    // The contact made here is gone; the others with its address stay.
    if (($opt_in_plan !== null) && ($reverse['action'] === 'delete')) {
        ws_contact_opt_in_others_back($opt_in_plan);
    }

    $types = ws_change_types();
    $proposer = ws_change_maker($change);

    // Named by the rule of the decision it undoes: the whole channel reads both.
    $label = (($types[$type]['tag'] === '') && ($reverse['action'] !== 'delete') && function_exists('ws_assist_up_record_label')) ? ws_assist_up_record_label($type, (int) $change['record_id']) : '';
    $named = ws_change_decision_named($viewer, $type, $laid['record'], $channel, array('action' => $reverse['action'], 'id' => (int) $change['record_id'],
        'values' => $values + array_column((array) json_decode((string) $change['fields'], true), 'to', 'name')));
    $tag = ws_change_undo_name($types[$type], $type, $reverse['action'], $values, $laid['record'], (int) $change['record_id'], $label, $named);

    if ($reverse['action'] === 'delete') {
        $body = lang(array('string' => 'Undone: {var:1}, which {var:2} added, was taken away.', 'vars' => array($tag, $proposer)));
    } else {
        // Every member of the channel reads this: what stays is not named.
        $body = (($opt_in_plan !== null) && $opt_in_plan['held'])
            ? lang(array('string' => 'Undone: {var:1} is back as it was before {var:2} changed it, except what may have been answered since.', 'vars' => array($tag, $proposer)))
            : lang(array('string' => 'Undone: {var:1} is back as it was before {var:2} changed it.', 'vars' => array($tag, $proposer)));
    }

    // What every visitor reads of it, for who may not open the record.
    $site = $named ? array() : ws_change_site_after($type, $reverse['action'], (int) $change['record_id'], $site);
    $shown = $site ? array(implode(' · ', ws_change_site_lines($types[$type], $type, $site))) : array();

    $body = implode("\n", array_merge(array($body), $named ? array() : $shown));

    // What the write had to say is kept with the change, for its card, beside
    // what applying it said; no message's text holds it (change_said.php).
    $job = ((int) ($change['assist_job_id'] ?? 0) > 0) ? ws_assist_job((int) $change['assist_job_id']) : null;
    ws_change_said_keep((int) $change['id'], $job ? (int) $job['actor_id'] : (int) $change['decided_by'], ws_change_said_list(array_merge(ws_change_notice_lines($done), (array) ($done['told'] ?? array())), (array) ($done['kinds'] ?? array()), $done['bookings'] ?? null), 'undo_said');

    // The undo took a product off sale: where it goes on being sold.
    $off_sale = $named ? ws_off_sale_said(ws_off_sale_facts_after($type, $reverse['action'], $laid['record'], $values, $done)) : '';

    $answer = ws_agent_undo_said($viewer, $change, $channel, $body . (($off_sale !== '') ? "\n" . $off_sale : ''));

    return ws_change_said_answer($viewer, $answer, db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $change['id'] . "'"), null, 'undo_said');
}

/**
 * Says that a change was undone: a locked decision under it, its card drawn
 * again, and a line in the log of the job it came from.
 *
 * @param array  $viewer
 * @param array  $change  ws_ai_changes
 * @param array|null $channel null for a change proposed on a task
 * @param string $body
 * @return array ok, error, decision_id
 */
function ws_agent_undo_said($viewer, $change, $channel, $body)
{
    // The Site keeper learns from an Undo of its change.
    if (((int) ($change['assist_job_id'] ?? 0) > 0) && function_exists('ws_assist_job')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_lesson.php');
        ws_keeper_lesson($viewer, $change, time());
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_publish.php');
        ws_keeper_publication_undone($change, time());
    }

    // Proposed on a task: its card says it.
    if (!$channel) {
        return array('ok' => true, 'error' => '', 'decision_id' => 0);
    }

    $sent = ws_message_send($viewer, $channel, mb_substr($body, 0, WS_MESSAGE_MAX), array('kind' => 'decision', 'parent_id' => (int) $change['message_id'], 'unattended' => true));
    $decision_id = $sent['ok'] ? (int) $sent['message_id'] : 0;

    if ($decision_id > 0) {
        db("UPDATE ws_messages SET locked = 1 WHERE id = '" . $decision_id . "'");

        if (function_exists('ws_thread_copy_sync')) {
            ws_thread_copy_sync($decision_id);
        }
    }

    ws_message_touch($change['message_id']);

    if (((int) ($change['assist_job_id'] ?? 0) > 0) && function_exists('ws_assist_log')) {
        ws_assist_log((int) $change['assist_job_id'], 'undone', array('change' => (int) $change['id'], 'record_type' => (string) $change['record_type'],
            'record_id' => (int) $change['record_id'], 'by' => (int) $viewer['id']));
        // The job's sentence no longer says that it is applied.
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_words.php');
        ws_assist_words_renew((int) $change['assist_job_id']);
    }

    return array('ok' => true, 'error' => '', 'decision_id' => $decision_id);
}
