<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Content changes that wait for approval.
 *
 * With the switch on (Site Settings, Features), a content-level editor's
 * save of a live page of a visual design writes no page. The changes the
 * content gate allows - pg_designer_merge_restricted_tree() in
 * includes/designer_access.php - are kept as one waiting change per page and
 * editor in design_proposals, with agent 'editor', for a designer to apply
 * or dismiss. Saving again replaces the waiting change; saving the page as
 * it is withdraws it.
 *
 * A waiting change is kept as operations, each with the value it replaces
 * ("was"), so a designer's later change of the same thing makes it stale
 * instead of being overwritten:
 *
 *   {op: text, node, text, was}      a node's words (props.text)
 *   {op: src, node, src, was}        a picture's address
 *   {op: note, node, note, was}      a node's note (props._notes)
 *   {op: area, node, tree, was}      a marked editable area, whole; was is
 *                                    the fingerprint of the stored area
 *   {op: fields, fields, was}        the page settings a content level writes
 *   {op: tree, tree, base_hash}      the whole tree of a page whose nodes
 *                                    carry no ids, stale once the page changed
 *
 * The operations are not trusted when applied: the gate stays the one
 * authority and runs again over their result. The assistant's readers of
 * design_proposals (includes/designer_ai.php, includes/api/resources/design.php,
 * includes/workspace/threads.php) never return a row of agent 'editor'; only
 * this module reads them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The design_proposals.agent value of a change a content editor made.
define('PG_CONTENT_PROPOSALS_AGENT', 'editor');

// The config_text row the switch and its channel are kept in (JSON).
define('PG_CONTENT_PROPOSALS_SETTING', 'content_approval');

// The channels the card offers to ask in: open public and private ones
// (written out in each query, where tests/workspace_mail_room_hidden_test.php
// reads the kinds).
define('PG_CONTENT_PROPOSALS_CHANNELS', "kind IN ('public', 'private') AND archived_at = 0");

/**
 * May this person turn the hold on or off? Only a designer or an
 * administrator: the Features category also opens for a Manager, whose own
 * saves the hold applies to.
 *
 * @param array|null $user
 * @return bool
 */
function pg_content_proposals_may_set($user)
{
    return is_array($user) && isset($user['role']) && is_numeric($user['role']) && ((int) $user['role'] <= 1);
}

/**
 * Is this a channel the card offers (or 0, none)?
 *
 * @param int $channel_id
 * @return bool
 */
function pg_content_proposals_channel_offered($channel_id)
{
    $channel_id = (int) $channel_id;

    if ($channel_id === 0) {
        return true;
    }

    return ($channel_id > 0) && pg_schema_has('ws_channels')
        && ((int) db_value("SELECT COUNT(*) FROM ws_channels WHERE id = '" . $channel_id . "' AND kind IN ('public', 'private') AND archived_at = 0") > 0);
}

/**
 * Did the write a save's plan needs succeed? db_q() answers false on a
 * failure without stopping the request (a lock timeout, an area larger than
 * max_allowed_packet).
 *
 * @param string $action insert | replace | withdraw | none
 * @param mixed  $result db_q()'s answer, null when nothing was written
 * @return bool
 */
function pg_content_proposals_written($action, $result)
{
    return !in_array($action, array('insert', 'replace', 'withdraw'), true) || ($result !== false);
}

/**
 * The switch and its channel as stored, read without the database.
 *
 * @param mixed $raw the config_text value (JSON)
 * @return array on (bool), channel_id (int)
 */
function pg_content_proposals_settings_read($raw)
{
    $data = is_string($raw) ? json_decode($raw, true) : null;
    $data = is_array($data) ? $data : array();

    return array(
        'on'         => !empty($data['on']),
        'channel_id' => max(0, (int) (isset($data['channel_id']) ? $data['channel_id'] : 0)),
    );
}

/**
 * The value stored for the switch and its channel.
 *
 * @param bool $on
 * @param int  $channel_id
 * @return string JSON
 */
function pg_content_proposals_settings_encode($on, $channel_id)
{
    return (string) json_encode(array('on' => $on ? 1 : 0, 'channel_id' => max(0, (int) $channel_id)));
}

/**
 * Can the switch be used here: the settings text table and the proposal
 * table with its agent column exist.
 *
 * @return bool
 */
function pg_content_proposals_ready()
{
    return function_exists('pg_schema_has') && pg_schema_has('config_text') && pg_schema_has('design_proposals', 'agent');
}

/**
 * The switch and its channel, read once a request.
 *
 * @param bool $fresh read again (after the settings were saved)
 * @return array on (bool), channel_id (int)
 */
function pg_content_proposals_settings($fresh = false)
{
    static $settings = null;

    if (($settings === null) || $fresh) {
        $settings = pg_content_proposals_settings_read(
            (function_exists('pg_schema_has') && pg_schema_has('config_text')) ? pg_config_text(PG_CONTENT_PROPOSALS_SETTING) : '');
    }

    return $settings;
}

/**
 * Is the switch on?
 *
 * @return bool
 */
function pg_content_proposals_on()
{
    $settings = pg_content_proposals_settings();

    return $settings['on'] && pg_content_proposals_ready();
}

/**
 * Marks the request as the Page Design Studio's own save (set by
 * pg_designer_screen_post()). Only that save is held: the external API, the
 * assistant and every other caller of pg_designer_save_page() are not.
 *
 * @param bool|null $set
 * @return bool
 */
function pg_content_proposals_editor_save($set = null)
{
    static $editor_save = false;

    if ($set !== null) {
        $editor_save = (bool) $set;
    }

    return $editor_save;
}

/**
 * Is this save one that waits? A content-level editor's save, from the
 * Page Design Studio, of a page already on the site (not a draft, not a new
 * page) of a visual design, with the switch on.
 *
 * @param array $ctx on, editor_save, restricted, page_id, visual, has_tree,
 *                   draft_was, draft_want
 * @return bool
 */
function pg_content_proposals_applies($ctx)
{
    $flag = function ($key) use ($ctx) {
        return !empty($ctx[$key]);
    };

    return $flag('on') && $flag('editor_save') && $flag('restricted')
        && ((int) (isset($ctx['page_id']) ? $ctx['page_id'] : 0) > 0)
        && $flag('visual') && $flag('has_tree')
        && !$flag('draft_was') && !$flag('draft_want');
}

/**
 * The page settings a content-level save writes, by the keys the editor
 * sends them with (pg_designer_load_pages()). Name, folder, home page, design,
 * draft state and times are not among them: the save keeps them as stored.
 *
 * @return string[]
 */
function pg_content_proposals_field_keys()
{
    return array(
        'page_title', 'page_meta_description', 'page_search', 'page_search_keywords', 'page_sitemap',
        'page_noindex', 'page_nofollow', 'page_noarchive', 'page_max_snippet', 'page_canonical_url',
        'page_custom_jsonld', 'page_meta_tags',
        'pg_comments', 'pg_comments_label', 'pg_comments_allow_new', 'pg_comments_rating',
        'pg_comments_auto_publish', 'pg_comments_show_date', 'pg_comments_login',
        'pg_comments_email_page', 'pg_comments_email_subject', 'pg_comments_notify_email',
        'pg_comments_attachments', 'pg_comments_select_name', 'pg_comments_message',
        'pg_comments_closed_message', 'pg_comments_watchers_managed',
    );
}

/**
 * A setting's value as it is compared: a switch sent as true and stored as
 * 1 is the same value.
 *
 * @param mixed $value
 * @return string
 */
function pg_content_proposals_field_value($value)
{
    if ($value === null) {
        return '';
    }

    if (is_bool($value)) {
        return $value ? '1' : '0';
    }

    if (is_array($value)) {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    return (string) $value;
}

/**
 * The page settings the save changes against the stored ones.
 *
 * @param array $stored the page as pg_designer_load_pages() gives it
 * @param array $sent   the page as the editor sent it
 * @return array fields => sent values, was => stored values (both empty when nothing changed)
 */
function pg_content_proposals_field_changes($stored, $sent)
{
    $out = array('fields' => array(), 'was' => array());
    $stored = is_array($stored) ? $stored : array();

    foreach (pg_content_proposals_field_keys() as $key) {
        if (!is_array($sent) || !array_key_exists($key, $sent)) {
            continue;
        }

        $was = array_key_exists($key, $stored) ? $stored[$key] : null;

        if (pg_content_proposals_field_value($sent[$key]) !== pg_content_proposals_field_value($was)) {
            $out['fields'][$key] = $sent[$key];
            $out['was'][$key] = $was;
        }
    }

    return $out;
}

/**
 * Does every node under the root carry an id? Only then can a change be
 * kept per node.
 *
 * @param array $tree
 * @return bool
 */
function pg_content_proposals_tree_has_ids($tree)
{
    foreach ((isset($tree['children']) && is_array($tree['children'])) ? $tree['children'] : array() as $child) {
        if (!is_array($child) || !isset($child['_id']) || ((string) $child['_id'] === '')) {
            return false;
        }

        if (!pg_content_proposals_tree_has_ids($child)) {
            return false;
        }
    }

    return true;
}

/**
 * A node's picture address where the gate moves one (_pg_dm_take_image_src()):
 * an image content node's props.src, a semantic img's src attribute.
 *
 * @param array $node
 * @return string|null null when the node has no picture address
 */
function pg_content_proposals_image_src($node)
{
    $type = isset($node['type']) ? (string) $node['type'] : '';

    if (($type === 'content') && ((isset($node['props']['contentType']) ? $node['props']['contentType'] : '') === 'image')) {
        return isset($node['props']['src']) ? (string) $node['props']['src'] : '';
    }

    if (($type === 'semantic') && (strtolower((string) (isset($node['props']['tag']) ? $node['props']['tag'] : '')) === 'img')) {
        foreach ((isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array() as $attr) {
            if (is_array($attr) && isset($attr['name']) && ($attr['name'] === 'src')) {
                return isset($attr['value']) ? (string) $attr['value'] : '';
            }
        }

        return '';
    }

    return null;
}

/**
 * The fingerprint of a tree or part of one, as design_proposals keeps it
 * (pg_design_ai_hash()).
 *
 * @param array $tree
 * @return string
 */
function pg_content_proposals_hash($tree)
{
    return sha1(pg_designer_tree_encode($tree));
}

/**
 * A placed shared component's values of its open fields (props._place), an
 * empty list when it has none.
 *
 * @param array $node
 * @return array
 */
function pg_content_proposals_place_values($node)
{
    return (isset($node['props']['_place']) && is_array($node['props']['_place'])) ? $node['props']['_place'] : array();
}

/**
 * A place's values in words for Compare: a text as typed, a hidden element,
 * a picture by its address. Pure.
 *
 * @param mixed $values props._place
 * @return string
 */
function pg_content_proposals_place_text($values)
{
    $words = array();

    foreach ((array) $values as $value) {
        if ($value === false) {
            $words[] = lang('Hidden');
        } elseif (is_array($value)) {
            $words[] = (string) ($value['src'] ?? '');
        } elseif (is_scalar($value)) {
            $words[] = (string) $value;
        }
    }

    return implode(' · ', array_filter($words, 'strlen'));
}

/**
 * Walks the stored tree beside the gate's result, matching children by id
 * as the gate does, and adds an operation for each change.
 */
function _pg_cp_walk($stored, $merged, &$ops)
{
    if (!is_array($stored) || !is_array($merged)) {
        return;
    }

    // A shared component is never the page's to change; only this place's
    // values of its open fields are (_pg_dm_take_place()).
    if ((isset($stored['type']) ? (string) $stored['type'] : '') === 'shared_ref') {
        $id = isset($stored['_id']) ? (string) $stored['_id'] : '';
        $was = pg_content_proposals_place_values($stored);
        $now = pg_content_proposals_place_values($merged);

        if (($id !== '') && (pg_content_proposals_field_value($now) !== pg_content_proposals_field_value($was))) {
            $ops[] = array('op' => 'place', 'node' => $id, 'place' => $now, 'was' => $was);
        }

        return;
    }

    $id = isset($stored['_id']) ? (string) $stored['_id'] : '';

    // A marked area is taken whole by the gate, so it is kept whole.
    if (!empty($stored['props']['_editable'])) {
        $was = pg_content_proposals_hash($stored);

        if (($id !== '') && (pg_content_proposals_hash($merged) !== $was)) {
            $ops[] = array('op' => 'area', 'node' => $id, 'tree' => $merged, 'was' => $was);
        }

        return;
    }

    if ($id !== '') {
        $s_props = (isset($stored['props']) && is_array($stored['props'])) ? $stored['props'] : array();
        $m_props = (isset($merged['props']) && is_array($merged['props'])) ? $merged['props'] : array();

        if (array_key_exists('text', $s_props)) {
            $was = (string) $s_props['text'];
            $now = array_key_exists('text', $m_props) ? (string) $m_props['text'] : $was;

            if ($now !== $was) {
                $ops[] = array('op' => 'text', 'node' => $id, 'text' => $now, 'was' => $was);
            }
        }

        $was = pg_content_proposals_image_src($stored);
        $now = pg_content_proposals_image_src($merged);

        if (($was !== null) && ($now !== null) && ($now !== $was)) {
            $ops[] = array('op' => 'src', 'node' => $id, 'src' => $now, 'was' => $was);
        }

        $was = isset($s_props['_notes']) ? (string) $s_props['_notes'] : '';
        $now = isset($m_props['_notes']) ? (string) $m_props['_notes'] : '';

        if ($now !== $was) {
            $ops[] = array('op' => 'note', 'node' => $id, 'note' => $now, 'was' => $was);
        }
    }

    $mates = array();

    foreach ((isset($merged['children']) && is_array($merged['children'])) ? $merged['children'] : array() as $child) {
        if (is_array($child) && isset($child['_id']) && ((string) $child['_id'] !== '')) {
            $mates[(string) $child['_id']] = $child;
        }
    }

    foreach ((isset($stored['children']) && is_array($stored['children'])) ? $stored['children'] : array() as $child) {
        $cid = (is_array($child) && isset($child['_id'])) ? (string) $child['_id'] : '';

        if (($cid !== '') && isset($mates[$cid])) {
            _pg_cp_walk($child, $mates[$cid], $ops);
        }
    }
}

/**
 * The operations that turn the stored page into what the gate let the
 * editor save.
 *
 * @param array $stored        the stored tree
 * @param array $merged        pg_designer_merge_restricted_tree() of the save
 * @param array $stored_fields the page as pg_designer_load_pages() gives it
 * @param array $sent_fields   the page as the editor sent it
 * @return array operations, empty when the save changes nothing
 */
function pg_content_proposals_ops($stored, $merged, $stored_fields, $sent_fields)
{
    $ops = array();

    if (is_array($stored) && is_array($merged)) {
        if (!pg_content_proposals_tree_has_ids($stored)) {
            $base = pg_content_proposals_hash($stored);

            if (pg_content_proposals_hash($merged) !== $base) {
                $ops[] = array('op' => 'tree', 'tree' => $merged, 'base_hash' => $base);
            }
        } else {
            _pg_cp_walk($stored, $merged, $ops);
        }
    }

    $fields = pg_content_proposals_field_changes($stored_fields, $sent_fields);

    if (!empty($fields['fields'])) {
        $ops[] = array('op' => 'fields', 'fields' => $fields['fields'], 'was' => $fields['was']);
    }

    return $ops;
}

/**
 * What each operation does, in words, for the row's steps.
 *
 * @param array $ops
 * @return string[]
 */
function pg_content_proposals_lines($ops)
{
    $lines = array();

    foreach ((array) $ops as $op) {
        $name = isset($op['op']) ? (string) $op['op'] : '';

        if ($name === 'fields') {
            $lines[] = 'fields: ' . implode(', ', array_keys((array) $op['fields']));
        } elseif ($name === 'tree') {
            $lines[] = 'tree: the whole page';
        } else {
            $lines[] = $name . ' ' . (isset($op['node']) ? (string) $op['node'] : '');
        }
    }

    return $lines;
}

/**
 * What a save does with the editor's waiting change of the page.
 *
 * @param bool $waiting the editor has a waiting change of the page
 * @param bool $changes the save changes something
 * @return string insert | replace | withdraw | none
 */
function pg_content_proposals_plan($waiting, $changes)
{
    if ($changes) {
        return $waiting ? 'replace' : 'insert';
    }

    return $waiting ? 'withdraw' : 'none';
}

/**
 * The editor's waiting change of a page.
 *
 * @param int $page_id
 * @param int $user_id
 * @return array|null design_proposals row
 */
function pg_content_proposals_waiting($page_id, $user_id)
{
    $row = db_item((string) pg_db_bind(
        "SELECT * FROM design_proposals WHERE page_id = ? AND agent = ? AND requested_by = ? AND status = 'pending' ORDER BY id DESC LIMIT 1",
        array((int) $page_id, PG_CONTENT_PROPOSALS_AGENT, (int) $user_id), 'escape'));

    return is_array($row) ? $row : null;
}

/**
 * The page's settings as the editor sends them, read from the stored row.
 *
 * @param int $style_id
 * @param int $page_id
 * @return array
 */
function pg_content_proposals_stored_fields($style_id, $page_id)
{
    foreach (pg_designer_load_pages($style_id) as $row) {
        if ((int) $row['page_id'] === (int) $page_id) {
            return $row;
        }
    }

    return array();
}

/**
 * Keeps a content-level save of a live page as the editor's waiting change
 * instead of writing it (pg_designer_save_page(), after the gate).
 *
 * @param array $user
 * @param int   $page_id
 * @param int   $style_id
 * @param array $merged the gate's result
 * @param array $page   the page as the editor sent it
 * @return array ok (false when the write failed), action (insert | replace |
 *               withdraw | none), id, message ('' for none), error
 */
function pg_content_proposals_hold($user, $page_id, $style_id, $merged, $page)
{
    $waiting = pg_content_proposals_waiting((int) $page_id, $user['id']);

    if (!$waiting) {
        return _pg_cp_hold_locked($user, $page_id, $style_id, $merged, $page, null);
    }

    // A designer applying or dismissing the waiting change holds its lock:
    // the save waits for that decision, then reads the change again, so it
    // never replaces a change being applied (Apply would mark the newer save
    // applied without writing it) nor one decided meanwhile.
    $locked = (int) $waiting['id'];

    if (!_pg_cp_lock($locked)) {
        return array('ok' => false, 'action' => 'none', 'id' => $locked, 'message' => '',
            'error' => lang('Somebody else is deciding this change. Try again in a moment.'));
    }

    $result = _pg_cp_hold_locked($user, $page_id, $style_id, $merged, $page, pg_content_proposals_waiting((int) $page_id, $user['id']));
    _pg_cp_unlock($locked);

    return $result;
}

/**
 * pg_content_proposals_hold() with the editor's waiting change as read under
 * its lock (null: none).
 */
function _pg_cp_hold_locked($user, $page_id, $style_id, $merged, $page, $waiting)
{
    $page_id = (int) $page_id;
    $stored = json_decode(pg_page_tree_json($page_id), true);
    $ops = pg_content_proposals_ops($stored, $merged, pg_content_proposals_stored_fields($style_id, $page_id), $page);
    $action = pg_content_proposals_plan($waiting !== null, !empty($ops));
    $name = pg_row_own_name((string) db_value((string) pg_db_bind("SELECT page_name FROM page WHERE page_id = ? LIMIT 1", array($page_id), 'escape')), $page_id);
    $now = time();
    $id = $waiting ? (int) $waiting['id'] : 0;
    $ops_json = (string) json_encode($ops, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $steps_json = (string) json_encode(array('lines' => pg_content_proposals_lines($ops)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $base = is_array($stored) ? pg_content_proposals_hash($stored) : '';

    $written = null;

    if ($action === 'insert') {
        $written = db_q("INSERT INTO design_proposals (agent, page_id, style_id, ops, steps, base_hash, status, requested_by, created_at)
            VALUES (?, ?, ?, ?, ?, ?, 'pending', ?, ?)",
            array(PG_CONTENT_PROPOSALS_AGENT, $page_id, (int) $style_id, $ops_json, $steps_json, $base, (int) $user['id'], $now));
        $id = ($written !== false) ? (int) mysqli_insert_id(db::$con) : 0;
    } elseif ($action === 'replace') {
        $written = db_q("UPDATE design_proposals SET style_id = ?, ops = ?, steps = ?, base_hash = ?, created_at = ? WHERE id = ? AND status = 'pending'",
            array((int) $style_id, $ops_json, $steps_json, $base, $now, $id));
    } elseif ($action === 'withdraw') {
        $written = db_q("UPDATE design_proposals SET status = 'dismissed', decided_by = requested_by, decided_at = ? WHERE id = ? AND status = 'pending'",
            array($now, $id));
    }

    if (!pg_content_proposals_written($action, $written)) {
        return array('ok' => false, 'action' => $action, 'id' => $id, 'message' => '',
            'error' => lang(array('string' => 'Your change to "{var:1}" could not be kept for approval, so nothing was saved. Try again.', 'vars' => array($name))));
    }

    // A withdrawn or replaced change takes its approval request back; a
    // change that waits (again) is asked in the card's channel.
    if ($waiting && pg_content_proposals_request_closes($action, (int) $waiting['message_id'])) {
        pg_content_proposals_request_close($waiting, (int) $user['id']);
    }

    if (($action === 'insert') || ($action === 'replace')) {
        pg_content_proposals_ask($user, $id, $page_id, $name);
    }

    $message = '';

    if (($action === 'insert') || ($action === 'replace')) {
        pg_content_proposals_bell_designers($page_id, $name);
        $message = lang(array('string' => 'Your change to "{var:1}" waits for a designer\'s approval. Visitors see the page as it was until it is applied.', 'vars' => array($name)));
    } elseif ($action === 'withdraw') {
        $message = lang(array('string' => 'Your waiting change to "{var:1}" was withdrawn: the page was saved as it is on the site.', 'vars' => array($name)));
    }

    return array('ok' => true, 'action' => $action, 'id' => $id, 'message' => $message, 'error' => '');
}

/* ---------------------------------------------------------------------------
   The designer's side: the list, apply, dismiss, take back
   --------------------------------------------------------------------------- */

// How long a dismissed, applied or taken-back change stays in the list.
define('PG_CONTENT_PROPOSALS_KEEP_DAYS', 30);

// The longest reason a dismissal takes.
define('PG_CONTENT_PROPOSALS_REASON_MAX', 300);

/**
 * May this person apply, dismiss or take back a waiting change? A designer
 * or an administrator.
 *
 * @param array|null $user
 * @return bool
 */
function pg_content_proposals_may_decide($user)
{
    return pg_content_proposals_may_set($user);
}

/**
 * Paths of the nodes of a tree by id: id => list of child indexes.
 *
 * @param array $tree
 * @return array
 */
function pg_content_proposals_paths($tree)
{
    $out = array();
    $walk = function ($node, $path) use (&$walk, &$out) {
        if (!is_array($node)) {
            return;
        }

        if (isset($node['_id']) && ((string) $node['_id'] !== '') && !isset($out[(string) $node['_id']])) {
            $out[(string) $node['_id']] = $path;
        }

        foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $i => $child) {
            $walk($child, array_merge($path, array($i)));
        }
    };
    $walk($tree, array());

    return $out;
}

/**
 * The node at a path, by reference.
 */
function &_pg_cp_at(&$tree, $path)
{
    $node = &$tree;

    foreach ($path as $i) {
        $node = &$node['children'][$i];
    }

    return $node;
}

/**
 * Puts a waiting change's operations on the page as it is now. Each
 * operation must still find its node holding the value it was made against;
 * otherwise the change is stale: "gone" when a node is missing, "changed"
 * when a designer changed it since. All or nothing.
 *
 * @param array $tree   the stored tree now
 * @param array $fields the page's settings now (pg_content_proposals_stored_fields())
 * @param array $ops
 * @return array ok, tree, fields, error ('' | gone | changed | bad)
 */
function pg_content_proposals_apply_ops($tree, $fields, $ops)
{
    $fail = function ($error) use ($tree, $fields) {
        return array('ok' => false, 'tree' => $tree, 'fields' => $fields, 'error' => $error);
    };

    if (!is_array($tree) || !is_array($ops) || empty($ops)) {
        return $fail('bad');
    }

    $fields = is_array($fields) ? $fields : array();
    $paths = pg_content_proposals_paths($tree);

    foreach ($ops as $op) {
        $name = (is_array($op) && isset($op['op'])) ? (string) $op['op'] : '';

        if ($name === 'tree') {
            if (pg_content_proposals_hash($tree) !== (string) (isset($op['base_hash']) ? $op['base_hash'] : '')) {
                return $fail('changed');
            }

            if (!isset($op['tree']) || !is_array($op['tree'])) {
                return $fail('bad');
            }

            $tree = $op['tree'];
            $paths = pg_content_proposals_paths($tree);
            continue;
        }

        if ($name === 'fields') {
            foreach ((array) (isset($op['fields']) ? $op['fields'] : array()) as $key => $value) {
                if (!in_array((string) $key, pg_content_proposals_field_keys(), true)) {
                    return $fail('bad');
                }

                $was = (isset($op['was']) && is_array($op['was']) && array_key_exists($key, $op['was'])) ? $op['was'][$key] : null;
                $now = array_key_exists($key, $fields) ? $fields[$key] : null;

                if (pg_content_proposals_field_value($now) !== pg_content_proposals_field_value($was)) {
                    return $fail('changed');
                }

                $fields[$key] = $value;
            }
            continue;
        }

        if (!in_array($name, array('text', 'src', 'note', 'area', 'place'), true)) {
            return $fail('bad');
        }

        $id = isset($op['node']) ? (string) $op['node'] : '';

        if (($id === '') || !isset($paths[$id])) {
            return $fail('gone');
        }

        $node = &_pg_cp_at($tree, $paths[$id]);
        $was = (isset($op['was']) && !is_array($op['was'])) ? (string) $op['was'] : '';

        if ($name === 'text') {
            if (!isset($node['props']) || !is_array($node['props']) || !array_key_exists('text', $node['props']) || ((string) $node['props']['text'] !== $was)) {
                unset($node);
                return $fail('changed');
            }

            $node['props']['text'] = (string) $op['text'];
        } elseif ($name === 'src') {
            if (pg_content_proposals_image_src($node) !== $was) {
                unset($node);
                return $fail('changed');
            }

            pg_content_proposals_set_image_src($node, (string) $op['src']);
        } elseif ($name === 'place') {
            $was_place = (isset($op['was']) && is_array($op['was'])) ? $op['was'] : array();

            if (((isset($node['type']) ? (string) $node['type'] : '') !== 'shared_ref')
                || (pg_content_proposals_field_value(pg_content_proposals_place_values($node)) !== pg_content_proposals_field_value($was_place))) {
                unset($node);
                return $fail('changed');
            }

            if (isset($op['place']) && is_array($op['place']) && $op['place']) {
                $node['props']['_place'] = $op['place'];
            } else {
                unset($node['props']['_place']);
            }
        } elseif ($name === 'note') {
            if ((string) (isset($node['props']['_notes']) ? $node['props']['_notes'] : '') !== $was) {
                unset($node);
                return $fail('changed');
            }

            if ((string) $op['note'] === '') {
                unset($node['props']['_notes'], $node['props']['_notes_by'], $node['props']['_notes_at']);
            } else {
                $node['props']['_notes'] = (string) $op['note'];
            }
        } else {
            if ((pg_content_proposals_hash($node) !== $was) || !isset($op['tree']) || !is_array($op['tree'])) {
                unset($node);
                return $fail('changed');
            }

            $node = $op['tree'];
        }

        unset($node);
        $paths = pg_content_proposals_paths($tree);
    }

    return array('ok' => true, 'tree' => $tree, 'fields' => $fields, 'error' => '');
}

/**
 * Sets a picture address where pg_content_proposals_image_src() reads it.
 *
 * @param array  $node
 * @param string $src
 */
function pg_content_proposals_set_image_src(&$node, $src)
{
    if ((isset($node['type']) ? (string) $node['type'] : '') === 'content') {
        $node['props']['src'] = $src;
        return;
    }

    $attrs = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array();

    foreach ($attrs as $i => $attr) {
        if (is_array($attr) && isset($attr['name']) && ($attr['name'] === 'src')) {
            $attrs[$i]['value'] = $src;
            $node['props']['_attrs'] = $attrs;
            return;
        }
    }

    $attrs[] = array('name' => 'src', 'value' => $src);
    $node['props']['_attrs'] = $attrs;
}

/**
 * A dismissal's reason, or null when it is too long.
 *
 * @param mixed $reason
 * @return string|null
 */
function pg_content_proposals_reason($reason)
{
    $reason = trim(preg_replace('/\s+/u', ' ', (string) $reason));

    return (mb_strlen($reason) > PG_CONTENT_PROPOSALS_REASON_MAX) ? null : $reason;
}

/**
 * Do the page's settings still hold every value a change's settings
 * operation wrote? A save after the apply that changed one of them (Mass
 * Edit of the title, for example) leaves the tree and its fingerprint as
 * they were, so only this comparison shows it.
 *
 * @param mixed $ops        the row's operations (decoded)
 * @param array $now_fields the page's settings now (pg_content_proposals_stored_fields())
 * @param mixed $after      the settings as the apply left them (steps.after_fields), null when not kept
 * @return bool
 */
function pg_content_proposals_revert_fields_kept($ops, $now_fields, $after = null)
{
    $now_fields = is_array($now_fields) ? $now_fields : array();
    $after = is_array($after) ? $after : array();

    foreach ((array) $ops as $op) {
        if (!is_array($op) || (($op['op'] ?? '') !== 'fields') || !isset($op['fields']) || !is_array($op['fields'])) {
            continue;
        }

        foreach ($op['fields'] as $key => $value) {
            $now = array_key_exists($key, $now_fields) ? $now_fields[$key] : null;
            // The value as the apply's save wrote it, which may be tidied.
            $value = array_key_exists($key, $after) ? $after[$key] : $value;

            if (pg_content_proposals_field_value($now) !== pg_content_proposals_field_value($value)) {
                return false;
            }
        }
    }

    return true;
}

/**
 * May an applied change be taken back? By the person who applied it, while
 * the page is still as the apply left it: its tree and the settings the
 * change wrote.
 *
 * @param array      $row        design_proposals row
 * @param int        $user_id
 * @param string     $now_hash   fingerprint of the stored tree now (pg_content_proposals_stored_hash())
 * @param array|null $now_fields the page's settings now; null skips the settings test
 * @return string '' when it may, else why not: closed | other | saved
 */
function pg_content_proposals_revert_check($row, $user_id, $now_hash, $now_fields = null)
{
    if (((string) $row['status'] !== 'applied') || ((string) $row['applied_to'] !== 'page') || ((string) $row['before_tree'] === '')) {
        return 'closed';
    }

    if ((int) $row['decided_by'] !== (int) $user_id) {
        return 'other';
    }

    if ((string) $now_hash !== (string) $row['after_hash']) {
        return 'saved';
    }

    $steps = json_decode((string) ($row['steps'] ?? ''), true);
    $after = (is_array($steps) && isset($steps['after_fields'])) ? $steps['after_fields'] : null;

    if (($now_fields !== null) && !pg_content_proposals_revert_fields_kept(json_decode((string) ($row['ops'] ?? ''), true), $now_fields, $after)) {
        return 'saved';
    }

    return '';
}

/**
 * Is a row still shown in the list? A waiting or stale one always; one
 * applied, taken back or dismissed for PG_CONTENT_PROPOSALS_KEEP_DAYS days.
 *
 * @param array $row
 * @param int   $now
 * @return bool
 */
function pg_content_proposals_listed($row, $now)
{
    if (in_array((string) $row['status'], array('pending', 'stale'), true)) {
        return true;
    }

    return ((int) $row['decided_at'] > 0) && ((int) $row['decided_at'] >= ((int) $now - PG_CONTENT_PROPOSALS_KEEP_DAYS * 86400));
}

/**
 * The author History shows for a revision a designer applied for an editor.
 *
 * @param string $designer
 * @param string $editor
 * @return string
 */
function pg_content_proposals_revision_by($designer, $editor)
{
    return ((string) $editor === '') ? (string) $designer
        : lang(array('string' => '{var:1} (change by {var:2})', 'vars' => array((string) $designer, (string) $editor)));
}

/**
 * The fingerprint of the page's stored tree as written (also the revision's
 * tree_hash).
 *
 * @param int $page_id
 * @return string
 */
function pg_content_proposals_stored_hash($page_id)
{
    return sha1(pg_page_tree_json((int) $page_id));
}

/**
 * An editor's change by id.
 *
 * @param int $id
 * @return array|null
 */
function pg_content_proposals_get($id)
{
    if (!pg_content_proposals_ready()) {
        return null;
    }

    $row = db_item((string) pg_db_bind("SELECT * FROM design_proposals WHERE id = ? AND agent = ? LIMIT 1",
        array((int) $id, PG_CONTENT_PROPOSALS_AGENT), 'escape'));

    return is_array($row) ? $row : null;
}

/**
 * The changes the list shows, newest first, with their page and people:
 * every waiting and stale change, however old (the count above the page
 * list counts them all), then the newest 200 changes closed in the last
 * PG_CONTENT_PROPOSALS_KEEP_DAYS days.
 *
 * @return array
 */
function pg_content_proposals_list()
{
    if (!pg_content_proposals_ready()) {
        return array();
    }

    $select = "SELECT p.*, page.page_name, page.page_style, editor.user_username AS editor_name, decider.user_username AS decider_name
         FROM design_proposals AS p
         LEFT JOIN page ON page.page_id = p.page_id
         LEFT JOIN user AS editor ON editor.user_id = p.requested_by
         LEFT JOIN user AS decider ON decider.user_id = p.decided_by
         WHERE p.agent = ? AND ";
    $open = db_items((string) pg_db_bind($select . "p.status IN ('pending', 'stale') ORDER BY p.id DESC",
        array(PG_CONTENT_PROPOSALS_AGENT), 'escape'));
    $closed = db_items((string) pg_db_bind($select . "p.status NOT IN ('pending', 'stale') AND p.decided_at >= ? ORDER BY p.id DESC LIMIT 200",
        array(PG_CONTENT_PROPOSALS_AGENT, time() - PG_CONTENT_PROPOSALS_KEEP_DAYS * 86400), 'escape'));

    return array_merge(is_array($open) ? $open : array(), is_array($closed) ? $closed : array());
}

/**
 * The page's settings and tree as the design save wants them.
 */
function _pg_cp_page($row)
{
    $page = db_item((string) pg_db_bind("SELECT page_id, page_style FROM page WHERE page_id = ? LIMIT 1", array((int) $row['page_id']), 'escape'));

    if (!is_array($page) || ((int) $page['page_style'] <= 0)) {
        return null;
    }

    $tree = json_decode(pg_page_tree_json((int) $page['page_id']), true);
    $fields = pg_content_proposals_stored_fields((int) $page['page_style'], (int) $page['page_id']);

    return (is_array($tree) && $fields) ? array('style_id' => (int) $page['page_style'], 'tree' => $tree, 'fields' => $fields) : null;
}

/**
 * Why a change's page could not be read: 'gone' when its row is deleted,
 * 'binned' when it is in the Recycle Bin (it can be restored), '' otherwise.
 * Pure.
 *
 * @param bool $exists the page row is there
 * @param bool $binned the page is in the Recycle Bin
 * @return string
 */
function pg_content_proposals_missing_kind($exists, $binned)
{
    if (!$exists) {
        return 'gone';
    }

    return $binned ? 'binned' : '';
}

/**
 * pg_content_proposals_missing_kind() for a change's page as stored now.
 *
 * @param array $row design_proposals row
 * @return string
 */
function _pg_cp_page_missing($row)
{
    $page_id = (int) $row['page_id'];
    $exists = is_array(db_item((string) pg_db_bind("SELECT page_id FROM page WHERE page_id = ? LIMIT 1", array($page_id), 'escape')));

    if ($exists && !function_exists('pg_recycle_page_binned')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/designer.php');
    }

    return pg_content_proposals_missing_kind($exists, $exists && pg_recycle_page_binned($page_id));
}

/**
 * Writes a tree and settings to the page through the design save, as the
 * designer; refused while somebody has the page open in the editor.
 */
function _pg_cp_write($user, $row, $style_id, $fields, $tree)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_collab.php');

    if (!pg_collab_may_edit_page('', (int) $row['page_id'])) {
        return lang('Somebody has this page open in the Page Design Studio. Try again when they are done.');
    }

    $fields['tree_json'] = pg_designer_tree_encode($tree);
    $fields['revision_source'] = 'publish';
    $name = pg_content_proposals_name_set($user);
    $saved = pg_designer_save_page($style_id, $fields, $user);
    pg_content_proposals_name_restore($name);

    if (!empty($saved['ok']) && !empty($saved['changed'])) {
        pg_announce('page.updated', array('id' => (int) $saved['page_id'], 'name' => (string) $saved['page_name']));
    }

    return $saved['ok'] ? '' : implode(' ', (array) $saved['errors']);
}

/**
 * Give the session the acting person's username when it has none, so a save
 * outside the panel (an approval answered over the API, the approvals job)
 * writes its Site Log line in that person's name. A name already set (the
 * panel) is kept.
 *
 * @param array $user the person the write acts for
 * @return array|null the state to put back with
 *                    pg_content_proposals_name_restore(), null when nothing
 *                    was changed
 */
function pg_content_proposals_name_set($user)
{
    $had = isset($_SESSION) && is_array($_SESSION) && array_key_exists('sessionusername', $_SESSION);

    if ($had && ((string) $_SESSION['sessionusername'] !== '')) {
        return null;
    }

    $state = array('had' => $had, 'old' => $had ? $_SESSION['sessionusername'] : null);
    $_SESSION['sessionusername'] = (string) ($user['username'] ?? '');

    return $state;
}

/**
 * Put the session's username back as it was before
 * pg_content_proposals_name_set().
 *
 * @param array|null $state
 */
function pg_content_proposals_name_restore($state)
{
    if (!is_array($state)) {
        return;
    }

    if ($state['had']) {
        $_SESSION['sessionusername'] = $state['old'];
    } else {
        unset($_SESSION['sessionusername']);
    }
}

/**
 * The change's steps with the number of the revision its apply wrote (0 when
 * the save wrote none): History names that revision only
 * (pg_page_revisions_editor()). Pure.
 *
 * @param string $steps_json
 * @param int    $revision_no
 * @return string
 */
function pg_content_proposals_steps_revision($steps_json, $revision_no)
{
    $steps = json_decode((string) $steps_json, true);
    $steps = is_array($steps) ? $steps : array();
    $steps['revision_no'] = max(0, (int) $revision_no);

    return (string) json_encode($steps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * The change's steps with the settings it wrote as the apply's save left
 * them (steps.after_fields): the save tidies some values (a trimmed label,
 * normalized meta tags), and take back compares the page with these. Pure.
 *
 * @param string $steps_json
 * @param mixed  $ops        the change's operations (decoded)
 * @param array  $now_fields the page's settings after the apply
 * @return string
 */
function pg_content_proposals_steps_after($steps_json, $ops, $now_fields)
{
    $steps = json_decode((string) $steps_json, true);
    $steps = is_array($steps) ? $steps : array();
    $now_fields = is_array($now_fields) ? $now_fields : array();
    $after = array();

    foreach ((array) $ops as $op) {
        if (is_array($op) && (($op['op'] ?? '') === 'fields') && isset($op['fields']) && is_array($op['fields'])) {
            foreach (array_keys($op['fields']) as $key) {
                $after[$key] = array_key_exists($key, $now_fields) ? $now_fields[$key] : null;
            }
        }
    }

    if ($after) {
        $steps['after_fields'] = $after;
    }

    return (string) json_encode($steps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * The name of a change's lock, as SQL. GET_LOCK names belong to the whole
 * database server, so the database is part of the name; hashed, so the name
 * stays under 64 characters.
 *
 * @param int $id
 * @return string an SQL expression
 */
function pg_content_proposals_lock_sql($id)
{
    return "CONCAT('pg_cp_', MD5(CONCAT(DATABASE(), ':', " . (int) $id . ")))";
}

/**
 * Takes a change's lock: Apply and Dismiss hold it, so two presses of Apply
 * (or Apply beside Dismiss, or a Workspace answer) decide the change once.
 * Let go when the request ends, whatever happens.
 *
 * @param int $id
 * @return bool
 */
function _pg_cp_lock($id)
{
    return (int) db_value("SELECT GET_LOCK(" . pg_content_proposals_lock_sql($id) . ", 10)") === 1;
}

/**
 * Lets go of a change's lock.
 *
 * @param int $id
 */
function _pg_cp_unlock($id)
{
    db_value("SELECT RELEASE_LOCK(" . pg_content_proposals_lock_sql($id) . ")");
}

/**
 * Applies an editor's waiting change to the page: the operations on the
 * page as it is now, the result through the content gate again, one save
 * as the designer (one revision). A change that no longer fits is marked
 * stale.
 *
 * @param array $user
 * @param int   $id
 * @return array ok, error
 */
function pg_content_proposals_apply($user, $id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

    if (!pg_content_proposals_may_decide($user)) {
        return array('ok' => false, 'error' => lang('Only a Designer or an Administrator can apply a waiting change.'));
    }

    if (!_pg_cp_lock($id)) {
        return array('ok' => false, 'error' => lang('Somebody else is deciding this change. Try again in a moment.'));
    }

    $result = _pg_cp_apply_locked($user, $id);
    _pg_cp_unlock($id);

    return $result;
}

/**
 * pg_content_proposals_apply() under the change's lock.
 */
function _pg_cp_apply_locked($user, $id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

    $row = pg_content_proposals_get($id);

    if (!$row || ((string) $row['status'] !== 'pending')) {
        return array('ok' => false, 'error' => lang('This change is no longer waiting.'));
    }

    $page = _pg_cp_page($row);

    if (!$page) {
        $missing = _pg_cp_page_missing($row);

        // A deleted page never comes back: the change is stale as for a
        // missing node, and the editor is told. A page in the Recycle Bin can
        // be restored, so its change keeps waiting.
        if ($missing === 'gone') {
            db_q("UPDATE design_proposals SET status = 'stale', error = ? WHERE id = ? AND status = 'pending'", array('page gone', (int) $row['id']));
            pg_content_proposals_bell_editor($row, 'stale');
            pg_content_proposals_request_close($row, (int) $user['id']);

            return array('ok' => false, 'error' => lang('The page of this change was deleted, so it cannot be applied.'));
        }

        return array('ok' => false, 'error' => ($missing === 'binned')
            ? lang('The page is in the Recycle Bin. Restore it to apply this change.')
            : lang('The page could not be read.'));
    }

    $ops = json_decode((string) $row['ops'], true);
    $applied = pg_content_proposals_apply_ops($page['tree'], $page['fields'], is_array($ops) ? $ops : array());

    if (!$applied['ok']) {
        db_q("UPDATE design_proposals SET status = 'stale', error = ? WHERE id = ? AND status = 'pending'",
            array(($applied['error'] === 'gone') ? 'node gone' : 'page changed', (int) $row['id']));
        pg_content_proposals_bell_editor($row, 'stale');
        pg_content_proposals_request_close($row, (int) $user['id']);

        return array('ok' => false, 'error' => lang('The page changed since this change was made, so it cannot be applied.'));
    }

    // The gate stays the authority: what the stored operations make is taken
    // only as far as a content-level save may change the page.
    $tree = pg_designer_merge_restricted_tree($page['tree'], $applied['tree'], $refusal);

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal);
    }

    $before = pg_page_tree_json((int) $row['page_id']);
    $error = _pg_cp_write($user, $row, $page['style_id'], $applied['fields'], $tree);

    if ($error !== '') {
        return array('ok' => false, 'error' => $error);
    }

    db_q("UPDATE design_proposals SET status = 'applied', applied_to = 'page', before_tree = ?, after_hash = ?, steps = ?, decided_by = ?, decided_at = ?, error = '' WHERE id = ? AND status = 'pending'",
        array($before, pg_content_proposals_stored_hash((int) $row['page_id']),
            pg_content_proposals_steps_after(pg_content_proposals_steps_revision((string) $row['steps'], pg_page_revision_written((int) $row['page_id'])),
                $ops, pg_content_proposals_stored_fields($page['style_id'], (int) $row['page_id'])),
            (int) $user['id'], time(), (int) $row['id']));
    pg_content_proposals_bell_editor($row, 'applied');
    pg_content_proposals_request_close($row, (int) $user['id']);

    return array('ok' => true, 'error' => '');
}

/**
 * Dismisses a waiting or stale change, with a reason of at most 300
 * characters kept in the row's steps.
 *
 * @param array  $user
 * @param int    $id
 * @param string $reason
 * @return array ok, error
 */
function pg_content_proposals_dismiss($user, $id, $reason)
{
    if (!pg_content_proposals_may_decide($user)) {
        return array('ok' => false, 'error' => lang('Only a Designer or an Administrator can dismiss a waiting change.'));
    }

    $reason = pg_content_proposals_reason($reason);

    if ($reason === null) {
        return array('ok' => false, 'error' => lang(array('string' => 'The reason can be at most {var:1} characters.', 'vars' => array(PG_CONTENT_PROPOSALS_REASON_MAX))));
    }

    if (!_pg_cp_lock($id)) {
        return array('ok' => false, 'error' => lang('Somebody else is deciding this change. Try again in a moment.'));
    }

    $result = _pg_cp_dismiss_locked($user, $id, $reason);
    _pg_cp_unlock($id);

    return $result;
}

/**
 * pg_content_proposals_dismiss() under the change's lock, the reason checked.
 */
function _pg_cp_dismiss_locked($user, $id, $reason)
{
    $row = pg_content_proposals_get($id);

    if (!$row || !in_array((string) $row['status'], array('pending', 'stale'), true)) {
        return array('ok' => false, 'error' => lang('This change is no longer waiting.'));
    }

    $steps = json_decode((string) $row['steps'], true);
    $steps = is_array($steps) ? $steps : array();
    $steps['reason'] = $reason;

    $done = db_q("UPDATE design_proposals SET status = 'dismissed', steps = ?, decided_by = ?, decided_at = ? WHERE id = ? AND status IN ('pending', 'stale')",
        array((string) json_encode($steps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $user['id'], time(), (int) $row['id']));

    if ($done === false) {
        return array('ok' => false, 'error' => lang('The change could not be dismissed. Try again.'));
    }

    // Withdrawn by its editor in the meantime (the editor takes no lock):
    // nobody is told it was dismissed.
    if (isset(db::$con) && db::$con && (mysqli_affected_rows(db::$con) < 1)) {
        return array('ok' => false, 'error' => lang('This change is no longer waiting.'));
    }

    pg_content_proposals_bell_editor($row, 'dismissed');
    pg_content_proposals_request_close($row, (int) $user['id']);

    return array('ok' => true, 'error' => '');
}

/**
 * Takes an applied change back: the page gets the tree and settings it had
 * before, while nobody has saved it since. By the designer who applied it.
 *
 * @param array $user
 * @param int   $id
 * @return array ok, error
 */
function pg_content_proposals_revert($user, $id)
{
    if (!pg_content_proposals_may_decide($user)) {
        return array('ok' => false, 'error' => lang('Only a Designer or an Administrator can take a change back.'));
    }

    // Pressed twice, two takes back would write the page back twice.
    if (!_pg_cp_lock($id)) {
        return array('ok' => false, 'error' => lang('Somebody else is deciding this change. Try again in a moment.'));
    }

    $result = _pg_cp_revert_locked($user, $id);
    _pg_cp_unlock($id);

    return $result;
}

/**
 * pg_content_proposals_revert() under the change's lock.
 */
function _pg_cp_revert_locked($user, $id)
{
    $row = pg_content_proposals_get($id);
    $page = $row ? _pg_cp_page($row) : null;

    // A page deleted or in the Recycle Bin is not read, so the checks below
    // would call it saved again or the change not applied.
    if ($row && !$page && ((string) $row['status'] === 'applied')) {
        $missing = _pg_cp_page_missing($row);

        if ($missing === 'gone') {
            return array('ok' => false, 'error' => lang('The page of this change was deleted, so it cannot be taken back.'));
        }

        if ($missing === 'binned') {
            return array('ok' => false, 'error' => lang('The page is in the Recycle Bin. Restore it to take this change back.'));
        }
    }

    $check = $row ? pg_content_proposals_revert_check($row, (int) $user['id'], pg_content_proposals_stored_hash((int) $row['page_id']), $page ? $page['fields'] : null) : 'closed';

    if ($check === 'other') {
        return array('ok' => false, 'error' => lang('Only the person who applied the change can take it back.'));
    }

    if ($check === 'saved') {
        return array('ok' => false, 'error' => lang('The page was saved again after this change, so it cannot be taken back here. Use History in the Page Design Studio instead.'));
    }

    $page = ($check === '') ? $page : null;
    $before = $page ? json_decode((string) $row['before_tree'], true) : null;

    if (!is_array($before)) {
        return array('ok' => false, 'error' => lang('Only an applied change can be taken back.'));
    }

    // The settings it changed go back to what they were.
    $fields = $page['fields'];

    foreach ((array) json_decode((string) $row['ops'], true) as $op) {
        if (is_array($op) && (($op['op'] ?? '') === 'fields') && isset($op['was']) && is_array($op['was'])) {
            foreach ($op['was'] as $key => $value) {
                $fields[$key] = $value;
            }
        }
    }

    $error = _pg_cp_write($user, $row, $page['style_id'], $fields, $before);

    if ($error !== '') {
        return array('ok' => false, 'error' => $error);
    }

    db_q("UPDATE design_proposals SET status = 'reverted', decided_at = ? WHERE id = ? AND status = 'applied'", array(time(), (int) $row['id']));

    return array('ok' => true, 'error' => '');
}

/**
 * The list's order: waiting changes first, then stale ones, then those
 * closed in the last PG_CONTENT_PROPOSALS_KEEP_DAYS days; each newest first.
 * Rows the list no longer shows are left out.
 *
 * @param array $rows
 * @param int   $now
 * @return array
 */
function pg_content_proposals_order($rows, $now)
{
    $rank = array('pending' => 0, 'stale' => 1);
    $kept = array();

    foreach ((array) $rows as $row) {
        if (is_array($row) && pg_content_proposals_listed($row, $now)) {
            $kept[] = $row;
        }
    }

    usort($kept, function ($a, $b) use ($rank) {
        $ra = isset($rank[(string) $a['status']]) ? $rank[(string) $a['status']] : 2;
        $rb = isset($rank[(string) $b['status']]) ? $rank[(string) $b['status']] : 2;

        if ($ra !== $rb) {
            return $ra - $rb;
        }

        // The closed ones by when they were decided, the open ones by when saved.
        $ta = ($ra === 2) ? (int) $a['decided_at'] : (int) $a['created_at'];
        $tb = ($rb === 2) ? (int) $b['decided_at'] : (int) $b['created_at'];

        return ($tb <=> $ta) ?: ((int) $b['id'] <=> (int) $a['id']);
    });

    return $kept;
}

/**
 * Is a picture address one of the site's own files, whose small image the
 * comparison may draw? A path, never another site or a scheme.
 *
 * @param string $src
 * @return bool
 */
function pg_content_proposals_local_picture($src)
{
    // A browser drops tabs and line breaks anywhere in an address and reads
    // a backslash as a slash, so "/\host" and "/<tab>/host" name another host.
    $src = trim(str_replace(array("\t", "\n", "\r"), '', (string) $src));

    return ($src !== '') && !preg_match('~^[/\\\\]{2}~', $src) && !preg_match('~^[a-z][a-z0-9+.-]*:~i', $src);
}

/* ---------------------------------------------------------------------------
   Who is told: the bell lines and the count
   --------------------------------------------------------------------------- */

// The least time between two lines to the designers about one page.
define('PG_CONTENT_PROPOSALS_BELL_GAP', 3600);

/**
 * The notification actions of waiting content changes, each an addressed row
 * of the panel's own notifications that shows with the Workspace on or off.
 * content_change goes to a designer (a change started waiting on a page,
 * reference_id the page); content_applied, content_dismissed and
 * content_stale go to the editor (reference_id the change). The row keeps
 * what happened in its action and the page's name in its title; the words
 * are made when it is read, in the reader's language
 * (pg_content_proposals_bell_words()).
 *
 * @return string[]
 */
function pg_content_proposals_bell_actions()
{
    return array('content_change', 'content_applied', 'content_dismissed', 'content_stale');
}

/**
 * Is a line to the designers about a page due? At most one an hour per page.
 *
 * @param int $last when the last one was written (0: never)
 * @param int $now
 * @return bool
 */
function pg_content_proposals_bell_due($last, $now)
{
    return ((int) $last <= 0) || (((int) $now - (int) $last) >= PG_CONTENT_PROPOSALS_BELL_GAP);
}

/**
 * The words of a line, made when it is read: the whole sentence (the push
 * banner), the bell's short title (no colon, `ui/bell-titles.md`) and the
 * text under it (the page, then the reason or what to do). The description
 * stays empty so the bell says each thing once.
 *
 * @param string $action pg_content_proposals_bell_actions()
 * @param string $page   the page's name (the row's title)
 * @param string $reason a dismissal's reason, read from the change
 * @param bool   $gone   a stale change's page was deleted (error 'page gone')
 * @return array title, short, brief, description
 */
function pg_content_proposals_bell_words($action, $page, $reason = '', $gone = false)
{
    $page = (string) $page;
    $reason = (string) $reason;

    if ($action === 'content_change') {
        return array(
            'title'       => lang(array('string' => 'A content change waits for approval on "{var:1}".', 'vars' => array($page))),
            'short'       => lang('Content change waiting'),
            'brief'       => $page,
            'description' => '',
        );
    }

    if ($action === 'content_applied') {
        return array(
            'title'       => lang(array('string' => 'Your change to "{var:1}" was applied and is on the site.', 'vars' => array($page))),
            'short'       => lang('Change applied'),
            'brief'       => $page,
            'description' => '',
        );
    }

    if ($action === 'content_dismissed') {
        $why = ($reason !== '') ? lang(array('string' => 'Reason: {var:1}', 'vars' => array($reason))) : '';

        return array(
            'title'       => ($reason !== '')
                ? lang(array('string' => 'Your change to "{var:1}" was dismissed. Reason: {var:2}', 'vars' => array($page, $reason)))
                : lang(array('string' => 'Your change to "{var:1}" was dismissed.', 'vars' => array($page))),
            'short'       => lang('Change dismissed'),
            'brief'       => ($why !== '') ? $page . ' · ' . $why : $page,
            'description' => '',
        );
    }

    // A deleted page cannot be opened and saved again.
    if ($gone) {
        return array(
            'title'       => lang(array('string' => 'Your change to "{var:1}" can no longer be applied: the page was deleted.', 'vars' => array($page))),
            'short'       => lang('Change can no longer be applied'),
            'brief'       => $page,
            'description' => '',
        );
    }

    return array(
        'title'       => lang(array('string' => 'Your change to "{var:1}" can no longer be applied: the page was changed after it. Open the page and save it again.', 'vars' => array($page))),
        'short'       => lang('Change can no longer be applied'),
        'brief'       => $page . ' · ' . lang('Open the page and save it again.'),
        'description' => '',
    );
}

/**
 * Tells the site's designers and administrators that a change waits on a
 * page, unless they were told about that page in the last hour.
 *
 * @param int    $page_id
 * @param string $page_name
 */
function pg_content_proposals_bell_designers($page_id, $page_name)
{
    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    if (!pg_notification_targets_available()) {
        return;
    }

    $last = (int) db_value((string) pg_db_bind("SELECT MAX(timestamp) FROM notifications WHERE action = 'content_change' AND reference_id = ?",
        array((int) $page_id), 'escape'));

    if (!pg_content_proposals_bell_due($last, time())) {
        return;
    }

    // The page's name: the words are made when the line is read.
    $title = mb_substr((string) $page_name, 0, 250);

    foreach ((array) db_values("SELECT user_id FROM user WHERE user_role <= 1") as $designer) {
        db_q("INSERT INTO notifications (action, type, title, target_user_id, reference_id, user, readed, timestamp)
            VALUES ('content_change', 'info', ?, ?, ?, '', '0', UNIX_TIMESTAMP())",
            array($title, (int) $designer, (int) $page_id));
    }
}

/**
 * Tells the editor what became of their change: one action per outcome, the
 * page's name as the title; a dismissal's reason is read from the change.
 *
 * @param array  $row  design_proposals row
 * @param string $kind applied | dismissed | stale
 */
function pg_content_proposals_bell_editor($row, $kind)
{
    include_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');

    if (!pg_notification_targets_available() || ((int) $row['requested_by'] <= 0) || !in_array($kind, array('applied', 'dismissed', 'stale'), true)) {
        return;
    }

    $page = pg_row_own_name((string) db_value((string) pg_db_bind("SELECT page_name FROM page WHERE page_id = ? LIMIT 1", array((int) $row['page_id']), 'escape')), $row['page_id']);

    db_q("INSERT INTO notifications (action, type, title, target_user_id, reference_id, user, readed, timestamp)
        VALUES (?, 'info', ?, ?, ?, '', '0', UNIX_TIMESTAMP())",
        array('content_' . $kind, mb_substr($page, 0, 250), (int) $row['requested_by'], (int) $row['id']));
}

/**
 * A line's words and address as the bell draws them: the reason and the page
 * read through reference_id.
 *
 * @param array $notification
 * @return array title, short, brief, description, url
 */
function pg_content_proposals_bell_display($notification)
{
    $action = (string) ($notification['action'] ?? '');
    $reason = '';
    $gone = false;
    $url = 'content_changes.php';

    if (($action !== 'content_change') && ((int) ($notification['reference_id'] ?? 0) > 0)) {
        $row = db_item((string) pg_db_bind("SELECT d.steps, d.error, p.page_id, p.page_style FROM design_proposals AS d LEFT JOIN page AS p ON p.page_id = d.page_id WHERE d.id = ? LIMIT 1",
            array((int) ($notification['reference_id'] ?? 0)), 'escape'));
        $steps = is_array($row) ? json_decode((string) $row['steps'], true) : null;
        $reason = is_array($steps) ? (string) ($steps['reason'] ?? '') : '';
        $gone = is_array($row) && ((string) ($row['error'] ?? '') === 'page gone');
        $url = (is_array($row) && ((int) $row['page_style'] > 0))
            ? 'edit_system_style.php?id=' . (int) $row['page_style'] . '&page=' . (int) $row['page_id'] : 'view_pages.php';
    } elseif ($action !== 'content_change') {
        $url = 'view_pages.php';
    }

    return pg_content_proposals_bell_words($action, (string) ($notification['title'] ?? ''), $reason, $gone) + array('url' => $url);
}

/**
 * How many changes wait, on one page or on all.
 *
 * @param int $page_id 0 for all
 * @return int
 */
function pg_content_proposals_waiting_count($page_id = 0)
{
    if (!pg_content_proposals_ready()) {
        return 0;
    }

    // A change whose page row is gone can never be applied: not counted.
    return (int) db_value((string) pg_db_bind("SELECT COUNT(*) FROM design_proposals AS p JOIN page ON page.page_id = p.page_id WHERE p.agent = ? AND p.status = 'pending'"
        . (((int) $page_id > 0) ? ' AND p.page_id = ' . (int) $page_id : ''), array(PG_CONTENT_PROPOSALS_AGENT), 'escape'));
}

/* ---------------------------------------------------------------------------
   The Workspace request: the change asked in the card's channel
   --------------------------------------------------------------------------- */

// The most people a waiting change asks (WS_APPROVAL_MAX_PEOPLE).
define('PG_CONTENT_PROPOSALS_ASK_MAX', 10);

/**
 * Is a waiting change asked in the Workspace? The Workspace on, a channel
 * named on the card that is still an open public or private channel, an
 * editor who may post there and at least one designer to ask. Otherwise
 * the bell lines alone tell the designers. Pure.
 *
 * @param array $ctx workspace (bool), channel_id (the card's), channel (the
 *                   ws_channels row or null), may_post (bool), approvers (int[])
 * @return bool
 */
function pg_content_proposals_ask_where($ctx)
{
    $channel = isset($ctx['channel']) && is_array($ctx['channel']) ? $ctx['channel'] : null;

    return !empty($ctx['workspace']) && ((int) ($ctx['channel_id'] ?? 0) > 0) && $channel
        && ((int) $channel['id'] === (int) $ctx['channel_id'])
        && in_array((string) $channel['kind'], array('public', 'private'), true)
        && ((int) $channel['archived_at'] === 0)
        && !empty($ctx['may_post']) && !empty($ctx['approvers']);
}

/**
 * The people a change asks: the channel's members of roles 0 and 1, in the
 * order given, never the editor, at most PG_CONTENT_PROPOSALS_ASK_MAX. Pure.
 *
 * @param array $members rows of user_id, role
 * @param int   $editor_id
 * @return int[]
 */
function pg_content_proposals_approvers_pick($members, $editor_id)
{
    $out = array();

    foreach ((array) $members as $row) {
        $user_id = (int) ($row['user_id'] ?? 0);

        if (($user_id > 0) && ($user_id !== (int) $editor_id) && ((int) ($row['role'] ?? 3) <= 1) && !in_array($user_id, $out, true)) {
            $out[] = $user_id;
        }

        if (count($out) >= PG_CONTENT_PROPOSALS_ASK_MAX) {
            break;
        }
    }

    return $out;
}

/**
 * What a settled request does to its change. Only a designer or an
 * administrator at that moment applies (a yes) or dismisses (a no); anybody
 * else's answer is noted on the change, which keeps waiting. A request taken
 * back, expired, or about a change no longer waiting does nothing. Pure.
 *
 * @param string   $outcome     approved | rejected | expired | withdrawn
 * @param int|null $closer_role the role of whoever settled it now (null: unknown)
 * @param string   $status      the change's status
 * @return string apply | dismiss | note | none
 */
function pg_content_proposals_settle_plan($outcome, $closer_role, $status)
{
    if (((string) $status !== 'pending') || !in_array($outcome, array('approved', 'rejected'), true)) {
        return 'none';
    }

    if (($closer_role === null) || ((int) $closer_role > 1)) {
        return 'note';
    }

    return ($outcome === 'approved') ? 'apply' : 'dismiss';
}

/**
 * The change's steps with one more answer noted that applied nothing. Pure.
 *
 * @param array|null $steps
 * @param int        $user_id
 * @param string     $decision approved | rejected
 * @param int        $now
 * @return array
 */
function pg_content_proposals_noted($steps, $user_id, $decision, $now)
{
    $steps = is_array($steps) ? $steps : array();
    $noted = (isset($steps['noted']) && is_array($steps['noted'])) ? $steps['noted'] : array();
    $noted[] = array('user_id' => (int) $user_id, 'decision' => (string) $decision, 'at' => (int) $now);
    $steps['noted'] = $noted;

    return $steps;
}

/**
 * The note a person gave with their answer. Pure.
 *
 * @param array $answers ws_approval_people() rows
 * @param int   $user_id
 * @return string
 */
function pg_content_proposals_answer_note($answers, $user_id)
{
    foreach ((array) $answers as $row) {
        if ((int) ($row['user_id'] ?? 0) === (int) $user_id) {
            return (string) ($row['note'] ?? '');
        }
    }

    return '';
}

/**
 * Does this save take the change's approval request back? A change
 * withdrawn or replaced that was asked. Pure.
 *
 * @param string $action insert | replace | withdraw | none
 * @param int    $message_id the request's message on the change (0: none)
 * @return bool
 */
function pg_content_proposals_request_closes($action, $message_id)
{
    return in_array($action, array('replace', 'withdraw'), true) && ((int) $message_id > 0);
}

/**
 * Is the Workspace on, with its approval requests installed? Loads it.
 *
 * @return bool
 */
function pg_content_proposals_workspace()
{
    if (!defined('WORKSPACE_ENABLED') || !WORKSPACE_ENABLED) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

    return function_exists('ws_enabled') && ws_enabled() && function_exists('ws_approvals_ready') && ws_approvals_ready();
}

/**
 * Asks a waiting change in the card's channel as an approval request opened
 * as the editor, the page tagged, rule "any", its designers asked; keeps the
 * request's channel and message on the change (0 when it is asked nowhere).
 *
 * @param array  $user the editor
 * @param int    $id   the change
 * @param int    $page_id
 * @param string $name the page's name
 * @return bool asked
 */
function pg_content_proposals_ask($user, $id, $page_id, $name)
{
    $channel_id = 0;
    $message_id = 0;
    $settings = pg_content_proposals_settings();
    $workspace = ((int) $id > 0) && ($settings['channel_id'] > 0) && pg_content_proposals_workspace();

    if ($workspace) {
        $channel = ws_channel($settings['channel_id']);
        $viewer = ws_viewer($user);
        $members = $channel ? db_items("SELECT m.user_id, u.user_role AS role FROM ws_channel_members AS m
            INNER JOIN user AS u ON u.user_id = m.user_id
            WHERE m.channel_id = '" . (int) $channel['id'] . "' AND u.user_role <= 1 ORDER BY u.user_role, m.user_id") : array();
        $approvers = $channel ? pg_content_proposals_approvers_pick(
            array_map(function ($user_id) { return array('user_id' => $user_id, 'role' => 0); },
                ws_approval_eligible($channel, array_column((array) $members, 'user_id'))), (int) $user['id']) : array();

        $ask = pg_content_proposals_ask_where(array(
            'workspace'  => true,
            'channel_id' => $settings['channel_id'],
            'channel'    => $channel,
            'may_post'   => $channel && ws_can_post_channel($viewer, $channel),
            'approvers'  => $approvers,
        ));

        if ($ask) {
            $created = ws_approval_create($viewer, $channel, array(
                'title'     => lang(array('string' => 'Content change: {var:1}', 'vars' => array((string) $name))),
                'text'      => lang(array('string' => 'A content change to {var:1} waits for approval. A designer\'s yes puts it on the site; a no dismisses it with its note.',
                    'vars' => array('<#page:' . (int) $page_id . '>'))),
                'approvers' => $approvers,
                'rule'      => 'any',
            ), 0, false);

            if ($created['ok']) {
                $channel_id = (int) $channel['id'];
                $message_id = (int) $created['message_id'];
            }
        }
    }

    if ((int) $id > 0) {
        db_q("UPDATE design_proposals SET channel_id = ?, message_id = ? WHERE id = ? AND agent = ?",
            array($channel_id, $message_id, (int) $id, PG_CONTENT_PROPOSALS_AGENT));
    }

    return $message_id > 0;
}

/**
 * Takes the change's approval request back, when it has one still open: a
 * line of the system's says so in the channel, and its answer can no longer
 * settle anything. Settled as the Workspace's own close settles it; the
 * person may have lost the channel since, and the change is the authority.
 *
 * @param array $row      design_proposals row
 * @param int   $actor_id who withdrew, replaced or decided the change
 */
function pg_content_proposals_request_close($row, $actor_id)
{
    if (((int) ($row['message_id'] ?? 0) <= 0) || !pg_content_proposals_workspace()) {
        return;
    }

    $approval = ws_approval_of_message((int) $row['message_id']);

    if ($approval && ((int) $approval['closed_at'] === 0) && ((int) $approval['channel_id'] === (int) $row['channel_id'])) {
        ws_approval_settle($approval, 'withdrawn', (int) $actor_id);
    }
}

/**
 * What a settled approval request does to the change it asked (called once
 * from ws_approval_settle()). A designer's yes applies the change in this
 * request, with every check of Apply; a designer's no dismisses it with the
 * answer's note; anybody else's answer is noted and applies nothing. The
 * approvers list is not trusted: the role is read now.
 *
 * @param array  $approval ws_approvals row
 * @param string $outcome
 * @param int    $actor_id whoever's answer settled it
 */
function pg_content_proposals_settled($approval, $outcome, $actor_id)
{
    if (!in_array($outcome, array('approved', 'rejected'), true) || ((int) ($approval['message_id'] ?? 0) <= 0) || !pg_content_proposals_ready()) {
        return;
    }

    $row = db_item((string) pg_db_bind("SELECT * FROM design_proposals WHERE agent = ? AND message_id = ? AND channel_id = ? LIMIT 1",
        array(PG_CONTENT_PROPOSALS_AGENT, (int) $approval['message_id'], (int) $approval['channel_id']), 'escape'));

    if (!is_array($row)) {
        return;
    }

    $closer = ((int) $actor_id > 0) ? pg_load_user_row((int) $actor_id) : null;
    $closer = is_array($closer) ? $closer : null;
    $plan = pg_content_proposals_settle_plan($outcome, $closer ? (int) $closer['role'] : null, (string) $row['status']);
    $name = (string) db_value((string) pg_db_bind("SELECT page_name FROM page WHERE page_id = ? LIMIT 1", array((int) $row['page_id']), 'escape'));
    $name = pg_row_own_name($name, $row['page_id']);
    $said = '';

    if ($plan === 'apply') {
        $result = pg_content_proposals_apply($closer, (int) $row['id']);

        if (!$result['ok']) {
            $said = lang(array('string' => 'The change to "{var:1}" was not applied: {var:2}', 'vars' => array($name, $result['error'])));
        }
    } elseif ($plan === 'dismiss') {
        $note = pg_content_proposals_answer_note(ws_approval_people((int) $approval['id']), (int) $actor_id);
        $result = pg_content_proposals_dismiss($closer, (int) $row['id'], mb_substr($note, 0, PG_CONTENT_PROPOSALS_REASON_MAX));

        if (!$result['ok']) {
            $said = lang(array('string' => 'The change to "{var:1}" was not dismissed: {var:2}', 'vars' => array($name, $result['error'])));
        }
    } elseif ($plan === 'note') {
        $steps = pg_content_proposals_noted(json_decode((string) $row['steps'], true), (int) $actor_id, $outcome, time());
        db_q("UPDATE design_proposals SET steps = ? WHERE id = ? AND status = 'pending'",
            array((string) json_encode($steps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $row['id']));
        $said = lang(array('string' => 'Only a designer can put the change to "{var:1}" on the site: it still waits in Waiting Content Changes.', 'vars' => array($name)));
    }

    if (($said !== '') && function_exists('ws_message_system')) {
        ws_message_system((int) $approval['channel_id'], $said);
    }
}

/* ---------------------------------------------------------------------------
   The editor's side: what the Page Design Studio shows on a page's tab
   --------------------------------------------------------------------------- */

/**
 * What a closed change answers its editor: applied, dismissed by a designer
 * (a change the editor withdrew is no answer) or stale; '' for the rest.
 *
 * @param array $row design_proposals row
 * @return string applied | dismissed | stale | ''
 */
function pg_content_proposals_answer_kind($row)
{
    $status = (string) $row['status'];

    if ($status === 'dismissed') {
        return ((int) $row['decided_by'] !== (int) $row['requested_by']) ? 'dismissed' : '';
    }

    return in_array($status, array('applied', 'stale'), true) ? $status : '';
}

/**
 * What the Studio shows on each page's tab, from the editor rows of the
 * design's pages. The person's own waiting change and the newest answer to
 * one of theirs they have not closed (for PG_CONTENT_PROPOSALS_KEEP_DAYS
 * days); for roles 0 and 1, how many changes wait. Nobody else's change is
 * handed over. Pure.
 *
 * @param array $rows    design_proposals rows (id, page_id, status, requested_by,
 *                       decided_by, decided_at, steps)
 * @param int   $user_id
 * @param int   $role
 * @param int   $now
 * @return array page_id => waiting (id or 0), answer (null or id, kind, reason), count
 */
function pg_content_proposals_studio_rows($rows, $user_id, $role, $now)
{
    $pages = array();
    $since = (int) $now - PG_CONTENT_PROPOSALS_KEEP_DAYS * 86400;
    $at = function ($page_id) use (&$pages) {
        if (!isset($pages[$page_id])) {
            $pages[$page_id] = array('waiting' => 0, 'answer' => null, 'count' => 0);
        }
    };

    foreach ((array) $rows as $row) {
        $page_id = (int) $row['page_id'];
        $id = (int) $row['id'];
        $own = ((int) $row['requested_by'] === (int) $user_id);

        if ((string) $row['status'] === 'pending') {
            if ((int) $role <= 1) {
                $at($page_id);
                $pages[$page_id]['count']++;
            }

            if ($own) {
                $at($page_id);
                $pages[$page_id]['waiting'] = max($pages[$page_id]['waiting'], $id);
            }

            continue;
        }

        $kind = $own ? pg_content_proposals_answer_kind($row) : '';
        $steps = json_decode((string) $row['steps'], true);
        $steps = is_array($steps) ? $steps : array();

        if (($kind === '') || !empty($steps['seen']) || (($kind !== 'stale') && ((int) $row['decided_at'] < $since))) {
            continue;
        }

        $at($page_id);

        if (($pages[$page_id]['answer'] === null) || ($pages[$page_id]['answer']['id'] < $id)) {
            $pages[$page_id]['answer'] = array('id' => $id, 'kind' => $kind,
                'reason' => ($kind === 'dismissed') ? (string) ($steps['reason'] ?? '') : '');
        }
    }

    return $pages;
}

/**
 * The sentence an answer shows the editor: the bell line's own.
 *
 * @param string $kind   applied | dismissed | stale
 * @param string $page   the page's name
 * @param string $reason a dismissal's reason
 * @return string
 */
function pg_content_proposals_answer_text($kind, $page, $reason)
{
    return pg_content_proposals_bell_words('content_' . $kind, $page, $reason)['title'];
}

/**
 * May this person withdraw the change? Only its editor, while it waits.
 *
 * @param array|null $row
 * @param int        $user_id
 * @return string '' when they may, else closed | other
 */
function pg_content_proposals_withdraw_check($row, $user_id)
{
    if (!is_array($row) || ((string) $row['status'] !== 'pending')) {
        return 'closed';
    }

    return ((int) $row['requested_by'] === (int) $user_id) ? '' : 'other';
}

/**
 * A change's steps with its answer marked as closed by the editor.
 *
 * @param string $steps_json
 * @return string
 */
function pg_content_proposals_steps_seen($steps_json)
{
    $steps = json_decode((string) $steps_json, true);
    $steps = is_array($steps) ? $steps : array();
    $steps['seen'] = 1;

    return (string) json_encode($steps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * The page as the editor's waiting change makes it, laid on their canvas:
 * the operations on the page as it is now. Null when they no longer fit.
 *
 * @param array $row
 * @return array|null tree, fields (only those a content level writes)
 */
function pg_content_proposals_laid($row)
{
    $page = _pg_cp_page($row);
    $ops = json_decode((string) $row['ops'], true);

    if (!$page || !is_array($ops)) {
        return null;
    }

    $applied = pg_content_proposals_apply_ops($page['tree'], $page['fields'], $ops);

    if (!$applied['ok']) {
        return null;
    }

    $fields = array();

    foreach (pg_content_proposals_field_keys() as $key) {
        if (array_key_exists($key, $applied['fields'])) {
            $fields[$key] = $applied['fields'][$key];
        }
    }

    // The editor's own payload shape (pg_designer_tree_decode()).
    $tree = pg_designer_tree_decode(pg_designer_tree_encode($applied['tree']));

    return is_array($tree) ? array('tree' => $tree, 'fields' => $fields) : null;
}

/**
 * What the Studio shows on the design's tabs for this person
 * (pg_content_proposals_studio_rows()), with the words of each answer and
 * the page their waiting change makes.
 *
 * @param array $user
 * @param int   $style_id
 * @return array page_id => waiting, answer (id, kind, text), count, laid
 */
function pg_content_proposals_studio_state($user, $style_id)
{
    if (!pg_content_proposals_ready()) {
        return array();
    }

    $rows = db_items((string) pg_db_bind(
        "SELECT p.id, p.page_id, p.status, p.requested_by, p.decided_by, p.decided_at, p.steps, page.page_name
         FROM design_proposals AS p
         INNER JOIN page ON page.page_id = p.page_id
         WHERE p.agent = ? AND page.page_style = ? AND (p.status = 'pending' OR p.requested_by = ?)
         ORDER BY p.id DESC LIMIT 500",
        array(PG_CONTENT_PROPOSALS_AGENT, (int) $style_id, (int) $user['id']), 'escape'));
    $rows = is_array($rows) ? $rows : array();
    $names = array();

    foreach ($rows as $row) {
        $names[(int) $row['page_id']] = pg_row_own_name((string) $row['page_name'], $row['page_id']);
    }

    $state = array();

    foreach (pg_content_proposals_studio_rows($rows, (int) $user['id'], (int) $user['role'], time()) as $page_id => $page) {
        if ($page['answer']) {
            $page['answer']['text'] = pg_content_proposals_answer_text($page['answer']['kind'], $names[$page_id], $page['answer']['reason']);
        }

        $page['laid'] = null;

        if ($page['waiting'] > 0) {
            $row = pg_content_proposals_get($page['waiting']);
            $page['laid'] = $row ? pg_content_proposals_laid($row) : null;
        }

        $state[(int) $page_id] = $page;
    }

    return $state;
}

/**
 * The editor withdraws their waiting change: dismissed by themselves, as a
 * save of the page as it is does it, its approval request taken back.
 * Tells nobody.
 *
 * @param array $user
 * @param int   $id
 * @return array ok, error
 */
function pg_content_proposals_withdraw($user, $id)
{
    // Apply and Dismiss hold the change's lock: a withdrawal while one runs
    // waits for it, then finds the change decided.
    if (!_pg_cp_lock($id)) {
        return array('ok' => false, 'error' => lang('Somebody else is deciding this change. Try again in a moment.'));
    }

    $result = _pg_cp_withdraw_locked($user, $id);
    _pg_cp_unlock($id);

    return $result;
}

/**
 * pg_content_proposals_withdraw() under the change's lock.
 */
function _pg_cp_withdraw_locked($user, $id)
{
    $row = pg_content_proposals_get($id);
    $check = pg_content_proposals_withdraw_check($row, (int) $user['id']);

    if ($check !== '') {
        return array('ok' => false, 'error' => ($check === 'other')
            ? lang('Only the person who made the change can withdraw it.') : lang('This change is no longer waiting.'));
    }

    $done = db_q("UPDATE design_proposals SET status = 'dismissed', decided_by = requested_by, decided_at = ? WHERE id = ? AND status = 'pending'",
        array(time(), (int) $row['id']));

    if (($done === false) || (isset(db::$con) && db::$con && (mysqli_affected_rows(db::$con) < 1))) {
        return array('ok' => false, 'error' => lang('This change is no longer waiting.'));
    }

    if (pg_content_proposals_request_closes('withdraw', (int) $row['message_id'])) {
        pg_content_proposals_request_close($row, (int) $user['id']);
    }

    return array('ok' => true, 'error' => '');
}

/**
 * The editor closes the answer to one of their changes; it is not shown
 * again.
 *
 * @param array $user
 * @param int   $id
 * @return array ok, error
 */
function pg_content_proposals_answer_seen($user, $id)
{
    $row = pg_content_proposals_get($id);

    if (!$row || ((int) $row['requested_by'] !== (int) $user['id']) || ((string) $row['status'] === 'pending')) {
        return array('ok' => false, 'error' => lang('Sorry, we could not accept your request.'));
    }

    db_q("UPDATE design_proposals SET steps = ? WHERE id = ?", array(pg_content_proposals_steps_seen((string) $row['steps']), (int) $row['id']));

    return array('ok' => true, 'error' => '');
}

/**
 * The Studio's panel actions (includes/panel/designer.php, sub-actions
 * content_change_*): every role that opens the Studio; each reads or
 * changes only what is the person's own, and the count only for designers.
 *
 * @param string $sub
 * @param array  $request
 * @param array  $user
 * @return array the JSON answer
 */
function pg_content_proposals_studio($sub, $request, $user)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');

    if (pg_designer_access($user) === PG_DESIGNER_ACCESS_NONE) {
        return array('status' => 'error', 'message' => lang('Permission denied.'));
    }

    $id = isset($request['id']) ? (int) $request['id'] : 0;

    if ($sub === 'content_change_withdraw') {
        $done = pg_content_proposals_withdraw($user, $id);
    } elseif ($sub === 'content_change_seen') {
        $done = pg_content_proposals_answer_seen($user, $id);
    } else {
        $state = pg_content_proposals_studio_state($user, isset($request['style_id']) ? (int) $request['style_id'] : 0);

        // A JSON object even when empty: the editor reads it by page id.
        return array('status' => 'success', 'pages' => (object) $state,
            'list_url' => pg_content_proposals_may_decide($user) ? 'content_changes.php' : '');
    }

    return $done['ok'] ? array('status' => 'success') : array('status' => 'error', 'message' => $done['error']);
}
