<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The version of a design's settings, and of a shared component, that a
 * window of the Page Design Studio started from.
 *
 * Pages have a lock and a base hash (includes/fn/page_base_version.php); the
 * design's stylesheets, scripts, fonts and theme belong to every page of it,
 * so two windows on two pages both hold them. Every save posts them all. The
 * window therefore gets a digest of each setting as stored (`style_base`),
 * sends it back with the values it changed since (`style_was`: the value
 * each had before), and the save writes over nothing that changed meanwhile:
 * a setting the window left alone keeps the stored value, two lists changed
 * in different entries keep both, and the same thing changed on both sides
 * is asked about. A save without the two fields is written as it comes.
 *
 * Loaded by the editor's screen, its save and the shared component actions.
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
 * The design's settings as the save posts them, and how each is compared:
 * text, meta (the meta tags' JSON), files (a list of stylesheets or
 * scripts), fonts, or model (the design's variables).
 *
 * @return array field => kind
 */
function pg_design_base_fields()
{
    return array(
        'name' => 'text', 'theme_id' => 'text', 'collection' => 'text',
        'social_networking_position' => 'text', 'style_head' => 'text',
        'style_custom_css' => 'files', 'style_custom_js' => 'files', 'style_custom_fonts' => 'fonts',
        'style_look' => 'text', 'style_palette' => 'text', 'style_color_mode' => 'text',
        'style_meta_tags' => 'meta', 'style_variables' => 'model',
    );
}

/**
 * The design's settings as they are stored now, by the names they are
 * posted under; a column the database does not have yet is left out.
 *
 * @param int $style_id
 * @return array empty when the design is gone
 */
function pg_design_base_stored($style_id)
{
    $columns = array('name' => 'style_name');
    foreach (pg_design_base_fields() as $field => $kind) {
        if ($field === 'name' || $kind === 'model') continue;
        if (pg_schema_has('style', $field)) $columns[$field] = $field;
    }
    $row = db_item("SELECT " . implode(', ', $columns) . " FROM style WHERE style_id = '" . (int)$style_id . "' LIMIT 1");
    if (!is_array($row) || !$row) return array();

    $out = array();
    foreach ($columns as $field => $column) $out[$field] = (string)$row[$column];
    $model = pg_design_variables_stored($style_id);
    $out['style_variables'] = is_array($model) ? (string)json_encode($model) : '';
    return $out;
}

/**
 * Short digest of one setting (pure), the same for the value as stored and
 * as a form field sends it back.
 *
 * @param string $field
 * @param mixed  $value
 * @return string 10 hex characters
 */
function pg_design_base_digest($field, $value)
{
    $fields = pg_design_base_fields();
    if ($field === 'theme_id') $value = (string)(int)$value;
    return pg_page_base_setting_digest($fields[$field] === 'meta' ? 'meta' : 'text', $value);
}

/**
 * The base a window gets: `field=digest` of every stored setting (pure).
 *
 * @param array $stored pg_design_base_stored()
 * @return string
 */
function pg_design_base_text($stored)
{
    $parts = array();
    foreach (pg_design_base_fields() as $field => $kind) {
        if (array_key_exists($field, $stored)) $parts[] = $field . '=' . pg_design_base_digest($field, $stored[$field]);
    }
    return implode(',', $parts);
}

/**
 * The digests of a base text (pure).
 *
 * @param string|null $text
 * @return array field => digest
 */
function pg_design_base_read($text)
{
    $fields = pg_design_base_fields();
    $out = array();
    foreach (explode(',', is_string($text) ? $text : '') as $part) {
        if (preg_match('/^([a-z_]+)=([0-9a-f]{10})$/', $part, $m) && isset($fields[$m[1]])) $out[$m[1]] = $m[2];
    }
    return $out;
}

/**
 * A list's entries by what makes each one itself (pure): a font's family, a
 * file's fixed role (the framework's rows, User Styles) or its id. Null when
 * that cannot be told: not a list, an entry without one, two with the same.
 *
 * @param string $kind files or fonts
 * @param string $json
 * @return array|null
 */
function pg_design_base_entries($kind, $json)
{
    if (trim((string)$json) === '') return array();
    $list = json_decode((string)$json, true);
    if (!is_array($list)) return null;
    $out = array();
    foreach ($list as $entry) {
        if (!is_array($entry)) return null;
        $id = '';
        foreach ($kind === 'fonts' ? array('family') : array('meta', 'id') as $key) {
            if ($id === '' && isset($entry[$key]) && is_scalar($entry[$key]) && (string)$entry[$key] !== '') $id = $key . ':' . $entry[$key];
        }
        if ($id === '' || isset($out[$id])) return null;
        $out[$id] = $entry;
    }
    return $out;
}

/**
 * Whether two entries say the same (pure): a missing key is its default, and
 * the id of a row the editor adds by itself is made anew in each window.
 */
function pg_design_base_same($a, $b)
{
    if ($a === null || $b === null) return $a === $b;
    foreach (array(&$a, &$b) as &$entry) {
        unset($entry['id'], $entry['locked']);
        $entry += array('enabled' => true);
        $entry['enabled'] = ($entry['enabled'] !== false);
        foreach ($entry as $key => $value) {
            if (($value === false && $key !== 'enabled') || $value === '' || $value === null || $value === array()) unset($entry[$key]);
            elseif (is_array($value)) $entry[$key] = array_map('strval', $value);
        }
        ksort($entry);
    }
    unset($entry);
    return $a === $b;
}

/**
 * Three versions of a list made one (pure): the one the window started from,
 * the window's and the stored one. An entry changed on one side only takes
 * that side; one changed on both is a conflict, settled by $choice.
 *
 * @param string $kind   files or fonts
 * @param string $was
 * @param string $mine
 * @param string $stored
 * @param string $choice mine, theirs or '' (not asked yet)
 * @return array|null value, theirs (something of the stored one came in),
 *                    conflicts (names); null when the entries cannot be told apart
 */
function pg_design_base_merge_list($kind, $was, $mine, $stored, $choice)
{
    $b = pg_design_base_entries($kind, $was);
    $m = pg_design_base_entries($kind, $mine);
    $t = pg_design_base_entries($kind, $stored);
    if ($b === null || $m === null || $t === null) return null;

    // A row the editor adds by itself may not be stored yet: not a removal.
    foreach ($b as $id => $entry) {
        if (!isset($t[$id]) && strpos($id, 'meta:') === 0) $t[$id] = $entry;
    }

    $taken = array();
    $conflicts = array();
    $theirs = false;
    foreach ($t + $m + $b as $id => $any) {
        $be = isset($b[$id]) ? $b[$id] : null;
        $me = isset($m[$id]) ? $m[$id] : null;
        $te = isset($t[$id]) ? $t[$id] : null;
        if (pg_design_base_same($me, $te)) {
            $take = $te;
        } elseif (pg_design_base_same($me, $be)) {
            $take = $te;
            $theirs = true;
        } elseif (pg_design_base_same($te, $be)) {
            $take = $me;
        } else {
            $take = ($choice === 'theirs') ? $te : $me;
            if ($choice === '') $conflicts[] = (string)(isset($any['name']) ? $any['name'] : (isset($any['family']) ? $any['family'] : $id));
            if ($choice === 'theirs') $theirs = true;
        }
        if ($take !== null) $taken[$id] = $take;
    }

    // The order is part of a stylesheet list's meaning.
    $order_of = function ($list) use ($b, $m, $t) {
        return array_keys(array_intersect_key($list, $b, $m, $t));
    };
    $moved_here  = ($order_of($m) !== $order_of($b));
    $moved_there = ($order_of($t) !== $order_of($b));
    if ($moved_here && $moved_there && $order_of($m) !== $order_of($t) && $choice === '') $conflicts[] = lang('the order of the list');
    $lead  = ($moved_here && !($moved_there && $choice === 'theirs')) ? $m : $t;
    if ($lead === $t && $moved_there) $theirs = true;
    $order = array_keys($lead);
    foreach (array($m, $t) as $list) {
        $before = -1;
        foreach (array_keys($list) as $id) {
            $at = array_search($id, $order, true);
            if ($at === false) {
                array_splice($order, $before + 1, 0, array($id));
                $at = $before + 1;
            }
            $before = $at;
        }
    }
    $out = array();
    foreach ($order as $id) {
        if (isset($taken[$id])) $out[] = $taken[$id];
    }
    return array(
        'value'     => $out ? (string)json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '[]',
        'theirs'    => $theirs,
        'conflicts' => $conflicts,
    );
}

/**
 * The posted settings with what changed elsewhere since the window loaded
 * them (pure).
 *
 * @param array  $posted field => value
 * @param string $base   the base text the window sent back
 * @param array  $was    field => value before the window changed it; a field
 *                       that is not here was not changed in the window
 * @param array  $stored pg_design_base_stored()
 * @param string $choice mine, theirs or '' (not asked yet)
 * @return array values, kept (fields where the stored value came in),
 *               conflicts (field => names of the entries, or an empty list)
 */
function pg_design_base_merge($posted, $base, $was, $stored, $choice)
{
    $out = array('values' => $posted, 'kept' => array(), 'conflicts' => array());
    $digests = pg_design_base_read($base);
    foreach (pg_design_base_fields() as $field => $kind) {
        if (!isset($digests[$field]) || !array_key_exists($field, $stored) || !array_key_exists($field, $posted)) continue;
        if (pg_design_base_digest($field, $stored[$field]) === $digests[$field]) continue;

        $changed = array_key_exists($field, $was);
        if ($kind === 'files' || $kind === 'fonts') {
            $list = pg_design_base_merge_list($kind, $changed ? $was[$field] : $posted[$field], $posted[$field], $stored[$field], $choice);
            if ($list !== null) {
                $out['values'][$field] = $list['value'];
                if ($list['theirs']) $out['kept'][] = $field;
                if ($list['conflicts']) $out['conflicts'][$field] = $list['conflicts'];
                continue;
            }
        }
        if ($changed && pg_design_base_digest($field, $posted[$field]) === pg_design_base_digest($field, $stored[$field])) continue;
        if ($changed && $choice === '') {
            $out['conflicts'][$field] = array();
        } elseif (!$changed || $choice === 'theirs') {
            // No posted variables: the save keeps the stored ones.
            $out['values'][$field] = ($kind === 'model') ? '' : $stored[$field];
            $out['kept'][] = $field;
        }
    }
    return $out;
}

/**
 * The settings by the names the editor gives them, one line each.
 *
 * @param array $fields  field names
 * @param array $entries field => names of its entries
 * @return array lines
 */
function pg_design_base_labels($fields, $entries = array())
{
    $labels = array(
        'name' => lang('Design name'), 'theme_id' => lang('Theme'), 'collection' => lang('Collection'),
        'social_networking_position' => lang('Social Networking Position'), 'style_head' => lang('Head code'),
        'style_custom_css' => lang('Stylesheets'), 'style_custom_js' => lang('Scripts'), 'style_custom_fonts' => lang('Fonts'),
        'style_look' => lang('Look'), 'style_palette' => lang('Colour palette'), 'style_color_mode' => lang('Colour mode'),
        'style_meta_tags' => lang('Meta tags'), 'style_variables' => lang('Variables'),
    );
    $out = array();
    foreach ($fields as $field) {
        $out[] = $labels[$field] . (empty($entries[$field]) ? '' : ': ' . implode(', ', $entries[$field]));
    }
    return $out;
}

/**
 * The refusal of a save whose window changed what somebody else changed too:
 * the editor asks and sends the save again with the answer.
 *
 * @param int   $style_id
 * @param array $conflicts pg_design_base_merge()
 * @param array $stored    the settings the person is told of
 * @return array
 */
function pg_design_base_refusal($style_id, $conflicts, $stored)
{
    $last = db_item("SELECT user.user_username AS name, style.style_timestamp AS at FROM style
                     LEFT JOIN user ON user.user_id = style.style_user WHERE style.style_id = '" . (int)$style_id . "' LIMIT 1");
    return array(
        'code'    => 'design_changed',
        'message' => lang('The design was changed elsewhere after you opened it, in the same places as here.'),
        'changed' => pg_design_base_labels(array_keys($conflicts), $conflicts),
        'by'      => is_array($last) ? (string)$last['name'] : '',
        'at'      => is_array($last) ? (int)$last['at'] : 0,
        'seen'    => pg_design_base_text($stored),
    );
}

/**
 * The base of shared components: a digest of each stored tree.
 *
 * @param array $ids
 * @return array id => 40 hex characters
 */
function pg_shared_component_bases($ids)
{
    $ids = array_filter(array_unique(array_map('intval', (array)$ids)));
    if (!$ids) return array();
    $out = array();
    foreach ((array)db_items("SELECT id, SHA1(tree_json) AS base FROM shared_components WHERE id IN (" . implode(',', $ids) . ")") as $row) {
        $out[(int)$row['id']] = (string)$row['base'];
    }
    return $out;
}

/**
 * Whether two trees hold the same, whatever the order of their keys and the
 * way their text was encoded.
 *
 * @param mixed $one JSON text or the decoded tree
 * @param mixed $two
 * @return bool
 */
function pg_shared_component_tree_same($one, $two)
{
    $one = is_string($one) ? json_decode($one, true) : $one;
    $two = is_string($two) ? json_decode($two, true) : $two;
    if (!is_array($one) || !is_array($two) || count($one) !== count($two)) return false;
    foreach ($one as $key => $value) {
        if (!array_key_exists($key, $two)) return false;
        if (is_array($value) ? !pg_shared_component_tree_same($value, is_array($two[$key]) ? $two[$key] : null) : ($value !== $two[$key])) return false;
    }
    return true;
}

/**
 * The refusal of a component written since the window read it, or null. A
 * request without a base is not compared. A window that sends what already
 * stands has nothing to ask about: publishing a design template as the
 * site's design relinks its components on the server and in the window alike.
 *
 * @param int        $id
 * @param mixed|null $base the base the window sent
 * @param mixed      $sent the tree the window sends, JSON text or decoded
 * @return array|null
 */
function pg_shared_component_base_refusal($id, $base, $sent = null)
{
    if (!is_string($base) || !preg_match('/^[0-9a-f]{40}$/', $base)) return null;
    $row = db_item("SELECT name, updated_at, tree_json, SHA1(tree_json) AS base FROM shared_components WHERE id = '" . (int)$id . "' LIMIT 1");
    if (!is_array($row) || !$row || (string)$row['base'] === $base) return null;
    if ($sent !== null && pg_shared_component_tree_same((string)$row['tree_json'], $sent)) return null;
    return array(
        'status'  => 'error',
        'code'    => 'component_changed',
        'message' => lang(array('string' => 'The shared component "{var:1}" was changed elsewhere after you opened it.', 'vars' => (string)$row['name'])),
        'id'      => (int)$id,
        'name'    => (string)$row['name'],
        'at'      => (int)$row['updated_at'],
        'seen'    => (string)$row['base'],
    );
}
