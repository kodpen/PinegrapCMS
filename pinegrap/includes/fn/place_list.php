<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The "Map of places" block's data and script. The block (data-pg-map) is
 * markup only; a page holding it brings assets/js/pg_map.js and the page's
 * id (pg_place_list_inject()), and the script asks places.php for the records
 * the page's form list shows a visitor (pg_place_list_for_page()).
 *
 * The request carries the page id only. The fields come from the saved
 * page, never from the request: the ones the block's panel chose
 * (data-pg-map-fields, pg_place_list_saved_choice()), each part not chosen
 * by the server's name rule (pg_place_list_field_roles()): the coordinates
 * and the address of place_map.php, the record's name, and hours and phone
 * by name; an office-use-only field never leaves.
 *
 * Loaded on demand, by get_page_content.php for a page holding the block
 * and by places.php. (includes/fn/places.php is another module: the
 * country place lists of the address forms.)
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
 * The most places one answer carries. A longer list is cut to its first
 * ones in its own order; narrowing is the list's own filter.
 */
define('PG_PLACE_LIST_MAX', 500);

/**
 * Answers one address may ask for per window.
 */
define('PG_PLACE_LIST_RATE_LIMIT', 30);
define('PG_PLACE_LIST_RATE_WINDOW', 60);

/**
 * Typed-address lookups one address may ask for per window (X12), and the
 * longest text one carries. Each asks Photon once, so the bound is lower
 * than the list's.
 */
define('PG_PLACE_LIST_FIND_LIMIT', 10);
define('PG_PLACE_LIST_FIND_MAX', 200);

/**
 * The whole site's typed-address lookups on the public Photon instance: at
 * most this many per PG_PLACE_LIST_RATE_WINDOW, and at least this many
 * milliseconds between two (the instance answers back-to-back calls with
 * HTTP 503; PG_PLACE_MAP_PUBLIC_PAUSE spaces the panel's bulk action the
 * same). The site's own Photon server has no site-wide bound.
 */
define('PG_PLACE_LIST_FIND_SITE_LIMIT', 30);
define('PG_PLACE_LIST_FIND_GAP_MS', 1000);

/**
 * The block's mark as an attribute of its own (not data-pg-map-page): the
 * Preview's row in _SD_PAGE_SCRIPTS uses the same expression.
 *
 * @return string
 */
function pg_place_list_pattern()
{
    return '/\sdata-pg-map(?=[\s=>\/])/i';
}

/**
 * Whether a page's HTML holds the block.
 *
 * @param string $content
 * @return bool
 */
function pg_place_list_on_page($content)
{
    return stripos((string) $content, 'data-pg-map') !== false
        && (bool) preg_match(pg_place_list_pattern(), (string) $content);
}

/**
 * The script's texts in the page's language, by their English key;
 * pg_map.js falls back to the key.
 *
 * @return array
 */
function pg_place_list_labels()
{
    return array(
        'No place matches your search.' => lang('No place matches your search.'),
        'No places to show yet.' => lang('No places to show yet.'),
        'Directions' => lang('Directions'),
        'Details' => lang('Details'),
        'The places could not be loaded.' => lang('The places could not be loaded.'),
        'Show the map' => lang('Show the map'),
        'The map shows once you allow marketing in the cookie settings.' => lang('The map shows once you allow marketing in the cookie settings.'),
        'The map cannot be shown: something in your browser, an ad blocker for example, stops the cookie settings from opening.' => lang('The map cannot be shown: something in your browser, an ad blocker for example, stops the cookie settings from opening.'),
        'Map of places' => lang('Map of places'),
        'Show on the map' => lang('Show on the map'),
        'Near me' => lang('Near me'),
        'Your browser did not give a position.' => lang('Your browser did not give a position.'),
        'Nearest first from your position.' => lang('Nearest first from your position.'),
        'Find near an address' => lang('Find near an address'),
        'Address or postcode' => lang('Address or postcode'),
        'Find' => lang('Find'),
        'Nearest first from: {address}' => lang('Nearest first from: {address}'),
        'The address was not found.' => lang('The address was not found.'),
        'The address service asks to wait. Try again in a minute.' => lang('The address service asks to wait. Try again in a minute.'),
        'The address could not be looked up.' => lang('The address could not be looked up.'),
        '{km} km' => lang('{km} km'),
    );
}

/**
 * The script, its texts and the page's id before the page's last </body>,
 * once, for a page holding the block, and the block's samples out. Asked once every shared component and
 * system widget is drawn in.
 *
 * @param string      $content page HTML
 * @param int         $page_id
 * @param string|null $src     the script's address; null builds it
 * @param array|null  $map     the map's part (pg_place_tiles_page()); null reads it
 * @return string
 */
function pg_place_list_inject($content, $page_id, $src = null, $map = null)
{
    if (!pg_place_list_on_page($content) || (strpos($content, '/assets/js/pg_map.js') !== false)) {
        return $content;
    }

    $content = pg_place_list_drop_samples($content);

    if ($src === null) {
        $src = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/assets/js/pg_map.js?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/js/pg_map.js');
    }

    // The map: the "Maps" switch, the cookie notice and the tiles
    // (includes/fn/place_tiles.php); the same for every visitor.
    if ($map === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_tiles.php');
        $map = pg_place_tiles_page();
    }

    $endpoint = (defined('OUTPUT_PATH') ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY : '') . '/places.php';
    // JSON_HEX_TAG: a credit line or a text holding "</script>" stays inside.
    $file = '<script>window.pgMap = ' . json_encode(array('page' => (int) $page_id, 'endpoint' => $endpoint, 'labels' => pg_place_list_labels(), 'map' => $map, 'find' => pg_place_list_find_on()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . ';</script>' . "\n"
          . '<script src="' . h($src) . '" defer></script>' . "\n";

    $body = strripos($content, '</body>');

    return ($body !== false) ? substr_replace($content, $file, $body, 0) : $content . $file;
}

/**
 * The block's sample cards (data-pg-map-sample) out of a page's HTML. They
 * are the canvas's: the script removes them once the list is there, but a
 * search engine, the site search or a browser that could not load the list
 * would keep a made-up place, or the address of one that has moved. An
 * element without its closing tag is left. Pure.
 *
 * @param string $content page HTML
 * @return string
 */
function pg_place_list_drop_samples($content)
{
    $attrs = '(?:[^>"\']|"[^"]*"|\'[^\']*\')*';
    $offset = 0;

    while (preg_match('/<([a-z][a-z0-9]*)(?=\s)(?:[^>"\']|"[^"]*"|\'[^\']*\')*?\sdata-pg-map-sample(?=[\s=>\/])' . $attrs . '>/i', $content, $open, PREG_OFFSET_CAPTURE, $offset)) {
        $from = $open[0][1];
        $at = $from + strlen($open[0][0]);
        $depth = 1;

        while (($depth > 0) && preg_match('/<(\/?)' . $open[1][0] . '(?=[\s>\/])' . $attrs . '>/i', $content, $tag, PREG_OFFSET_CAPTURE, $at)) {
            $depth += ($tag[1][0] === '/') ? -1 : 1;
            $at = $tag[0][1] + strlen($tag[0][0]);
        }

        if ($depth > 0) {
            $offset = $from + strlen($open[0][0]);
            continue;
        }

        $content = substr_replace($content, '', $from, $at - $from);
        $offset = $from;
    }

    return $content;
}

/**
 * The names the record's name, hours and phone are found by, after
 * pg_place_map_name().
 *
 * @return array name, hours, phone => list of names
 */
function pg_place_list_names()
{
    return array(
        'name'  => array('name', 'title', 'place', 'branch', 'store', 'location', 'ad', 'isim', 'baslik', 'sube', 'magaza'),
        'hours' => array('hours', 'opening_hours', 'open_hours', 'saatler', 'calisma_saatleri', 'acilis_saatleri'),
        'phone' => array('phone', 'telephone', 'tel', 'phone_number', 'telefon'),
    );
}

/**
 * The attribute of the block (data-pg-map) that keeps the fields its panel
 * chose: a JSON object, part => field name.
 *
 * @return string
 */
function pg_place_list_choice_attr()
{
    return 'data-pg-map-fields';
}

/**
 * The parts a block may choose a field for.
 *
 * @return array
 */
function pg_place_list_parts()
{
    return array('name', 'address', 'hours', 'phone', 'lat', 'lng');
}

/**
 * The fields the first "Map of places" block of a saved page tree chose,
 * part => field name; an empty array for none, a broken value or no block.
 * Read from the page's own tree only: a block inside a shared component
 * keeps the name rule. Pure.
 *
 * @param mixed $tree the decoded page tree
 * @return array
 */
function pg_place_list_saved_choice($tree)
{
    $found = null;
    $walk = function ($node) use (&$walk, &$found) {
        if (($found !== null) || !is_array($node)) {
            return;
        }

        $attrs = (isset($node['props']['_attrs']) && is_array($node['props']['_attrs'])) ? $node['props']['_attrs'] : array();
        $block = false;
        $value = '';

        foreach ($attrs as $attr) {
            $name = (is_array($attr) && isset($attr['name'])) ? (string) $attr['name'] : '';

            if ($name === 'data-pg-map') {
                $block = true;
            } elseif ($name === pg_place_list_choice_attr()) {
                $value = isset($attr['value']) ? (string) $attr['value'] : '';
            }
        }

        if ($block) {
            $found = $value;
            return;
        }

        if (!empty($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as $child) {
                $walk($child);
            }
        }
    };
    $walk($tree);

    $saved = ($found !== null && $found !== '') ? json_decode($found, true) : null;
    $choice = array();

    foreach (pg_place_list_parts() as $part) {
        if (is_array($saved) && isset($saved[$part]) && is_string($saved[$part]) && (trim($saved[$part]) !== '')) {
            $choice[$part] = trim($saved[$part]);
        }
    }

    return $choice;
}

/**
 * Whether a saved page tree holds the "Map of places" block, in its own
 * nodes or in a shared component it names (and those they name, a few
 * levels deep). places.php answers only for such a page: another public
 * page with a public form list would hand out the addresses and phones its
 * list may not show. Any mention of the block's mark counts, so a block in
 * an HTML element is not refused. Pure apart from $load.
 *
 * @param string   $tree_json pg_page_tree_json()
 * @param callable $load      list of shared component ids => array(id => tree_json)
 * @param int      $depth     levels of shared components read
 * @return bool
 */
function pg_place_list_tree_holds_block($tree_json, $load, $depth = 4)
{
    $seen = array();
    $trees = array((string) $tree_json);

    for ($level = 0; $trees; $level++) {
        $ids = array();

        foreach ($trees as $json) {
            $json = (string) $json;

            if (stripos($json, 'data-pg-map') !== false) {
                return true;
            }

            $walk = function ($node) use (&$walk, &$ids, &$seen) {
                if (!is_array($node)) {
                    return;
                }

                if (isset($node['type']) && ($node['type'] === 'shared_ref')) {
                    $sid = isset($node['props']['sharedId']) ? (int) $node['props']['sharedId'] : 0;

                    if (($sid > 0) && !isset($seen[$sid])) {
                        $seen[$sid] = true;
                        $ids[] = $sid;
                    }

                    return;
                }

                if (!empty($node['children']) && is_array($node['children'])) {
                    foreach ($node['children'] as $child) {
                        $walk($child);
                    }
                }
            };
            $walk(($json !== '') ? json_decode($json, true) : null);
        }

        if (!$ids || ($level >= $depth)) {
            return false;
        }

        $trees = array_values((array) call_user_func($load, $ids));
    }

    return false;
}

/**
 * The tree_json of shared components, by id.
 *
 * @param array $ids
 * @return array id => tree_json
 */
function pg_place_list_shared_trees($ids)
{
    $trees = array();

    foreach ((array) db_items("SELECT id, tree_json FROM shared_components WHERE id IN (" . implode(',', array_map('intval', $ids)) . ")") as $row) {
        $trees[(int) $row['id']] = (string) $row['tree_json'];
    }

    return $trees;
}

/**
 * Whether a field may hold a part: a coordinate a number field, the others
 * a plain text box or text area (or a number). Pure.
 *
 * @param array  $field id, name, type, kind
 * @param string $part
 * @return bool
 */
function pg_place_list_field_fits($field, $part)
{
    $kind = isset($field['kind']) ? (string) $field['kind'] : '';
    $type = isset($field['type']) ? (string) $field['type'] : '';

    if (in_array($part, array('lat', 'lng'), true)) {
        return $kind === 'number';
    }

    return in_array($kind, array('', 'number'), true) && in_array($type, array('text box', 'text area'), true);
}

/**
 * The fields a block chose that the form still has: part => field id. A
 * part is taken only when a field of that exact name is there, fits the
 * part and is not office-use-only; the others are left out, for the name
 * rule to find. Pure.
 *
 * @param array $fields rows in form order: id, name, type, kind, office
 * @param array $choice pg_place_list_saved_choice(): part => field name
 * @return array
 */
function pg_place_list_chosen_ids($fields, $choice)
{
    $chosen = array();

    foreach ((array) $choice as $part => $wanted) {
        if (!in_array($part, pg_place_list_parts(), true) || !is_string($wanted)) {
            continue;
        }

        foreach ((array) $fields as $field) {
            $id = isset($field['id']) ? (int) $field['id'] : 0;

            if (($id > 0) && empty($field['office']) && isset($field['name']) && ((string) $field['name'] === $wanted) && pg_place_list_field_fits($field, $part)) {
                $chosen[$part] = $id;
                break;
            }
        }
    }

    return $chosen;
}

/**
 * Which fields an answer carries. A part the block chose ($choice, from the
 * saved page) takes that field when the collection has it, it fits the part
 * and it is not office-use-only; every other part is found by the server's
 * name rule: the place fields of place_map.php and the name, hours and
 * phone by name. Office-use-only fields are never taken. Pure.
 *
 * @param array $fields rows in form order: id, name, type, kind, office
 * @param array $choice pg_place_list_saved_choice(): part => field name
 * @return array|null lat, lng, address (ids), name, hours, phone (id or 0);
 *                    null without the two coordinates and an address
 */
function pg_place_list_field_roles($fields, $choice = array())
{
    $public = array();

    foreach ((array) $fields as $field) {
        if (empty($field['office'])) {
            $public[] = $field;
        }
    }

    $chosen = pg_place_list_chosen_ids($public, $choice);
    $roles = pg_place_map_field_roles_found($public);

    foreach (array('lat', 'lng') as $part) {
        if (isset($chosen[$part])) {
            $roles[$part] = $chosen[$part];
        }
    }

    if (isset($chosen['address'])) {
        $roles['address'] = array($chosen['address']);
    }

    if (($roles['lat'] <= 0) || ($roles['lng'] <= 0) || !$roles['address']) {
        return null;
    }

    $names = pg_place_list_names();
    $roles += array('name' => 0, 'hours' => 0, 'phone' => 0);

    foreach (array('name', 'hours', 'phone') as $part) {
        if (isset($chosen[$part])) {
            $roles[$part] = $chosen[$part];
        }
    }

    foreach ($public as $field) {
        $name = pg_place_map_name(isset($field['name']) ? $field['name'] : '');
        $kind = isset($field['kind']) ? (string) $field['kind'] : '';
        $id = isset($field['id']) ? (int) $field['id'] : 0;

        if (($id <= 0) || ($kind !== '') || !in_array(isset($field['type']) ? $field['type'] : '', array('text box', 'text area'), true)) {
            continue;
        }

        foreach (array('name', 'hours', 'phone') as $part) {
            if (($roles[$part] === 0) && in_array($name, $names[$part], true) && !in_array($id, $roles['address'], true)) {
                $roles[$part] = $id;
            }
        }
    }

    return $roles;
}

/**
 * Why a page gives no places, '' when it may. Pure.
 *
 * @param bool  $page_found
 * @param string $access    get_access_control_type() of its folder
 * @param bool  $binned     its folder is in the Recycle Bin
 * @param array|null $list  pg_sw_page_widget($page_id, 'form_list_view')
 * @param bool  $public     pg_sw_form_widget_public() of the list
 * @return string
 */
function pg_place_list_page_reason($page_found, $access, $binned, $list, $public)
{
    if (!$page_found || $binned || ($access !== 'public')) {
        return 'page';
    }

    if (!is_array($list)) {
        return 'list';
    }

    return $public ? '' : 'page';
}

/**
 * The note a designer is shown for an empty answer or a cut list.
 *
 * @param string $reason page, list, block, fields, cut
 * @return string
 */
function pg_place_list_reason_text($reason)
{
    switch ($reason) {
        case 'list':
            return lang('Map of places: this page has no form list. Add a form list of a collection to the page.');
        case 'fields':
            return lang('Map of places: the list\'s collection needs two number fields named latitude and longitude and an address field.');
        case 'cut':
            return lang(array('string' => 'Map of places: the list has more than {var:1} records, so only the first {var:1} are shown and "Near me" is not offered. Narrow the list with its filters.', 'vars' => array((string) PG_PLACE_LIST_MAX)));
        case 'page':
            return lang('Map of places: the page is not open to everyone, so it shows no places.');
        case 'block':
            return lang('Map of places: this page holds no Map of places block, so it gives no places.');
    }

    return '';
}

/**
 * The list's order as the list widget gives it: the record's id or date, a
 * record statistic read for its detail page (pg_sw_counter_order()) or a
 * field of the form (pg_sw_form_list_field_order()), then its second order,
 * the record's id last. An order that gives nothing (an unknown field, a
 * statistic without a detail page) falls back to the date, as the list's.
 *
 * @param int           $form_page_id
 * @param array         $cfg         the list widget's settings
 * @param callable|null $lookup      field name => form_fields row (id, type,
 *                                   multiple, collection_kind, rules) or null; null
 *                                   reads the form
 * @param bool|null     $stats_ready pg_sfv_stats_ready(); null asks it
 * @return array sql, join
 */
function pg_place_list_order($form_page_id, $cfg, $lookup = null, $stats_ready = null)
{
    $cfg = is_array($cfg) ? $cfg : array();

    if (!is_callable($lookup)) {
        $lookup = function ($name) use ($form_page_id) {
            return db_item("SELECT id, type, multiple, collection_kind" . (pg_schema_has('form_fields', 'rules') ? ', rules' : '') . " FROM form_fields WHERE page_id = '" . (int) $form_page_id . "' AND name = '" . e($name) . "' LIMIT 1");
        };
    }

    $resolve = function ($field, $direction, $alias) use ($form_page_id, $cfg, $lookup, &$stats_ready) {
        if ($field === '') {
            return null;
        }

        if ($field === 'submitted_form_id') {
            return array('sql' => 'forms.id ' . $direction, 'join' => '');
        }

        if ($field === 'submitted_date_and_time') {
            return array('sql' => 'forms.submitted_timestamp ' . $direction, 'join' => '');
        }

        if (in_array($field, pg_sw_form_order_counters(), true) && ($stats_ready === null)) {
            $stats_ready = function_exists('pg_sfv_stats_ready') && pg_sfv_stats_ready();
        }

        $counter = pg_sw_counter_order($field, $direction, isset($cfg['detail_page_id']) ? $cfg['detail_page_id'] : 0, isset($cfg['order_recent_days']) ? $cfg['order_recent_days'] : null, (bool) $stats_ready, $alias);

        if ($counter !== null) {
            return $counter ? $counter : null;
        }

        $row = call_user_func($lookup, $field);

        if (!is_array($row) || ((int) $row['id'] <= 0)) {
            return null;
        }

        return pg_sw_form_list_field_order($alias, (int) $row['id'], (string) $row['type'], $row['multiple'], (string) $row['collection_kind'], $direction,
            pg_sw_list_sort_reference($form_page_id, (int) $row['id'], $row['collection_kind']), pg_sw_list_sort_earlier($row));
    };

    $direction = (isset($cfg['order_by_direction']) && (strtoupper((string) $cfg['order_by_direction']) === 'ASC')) ? 'ASC' : 'DESC';
    $primary = $resolve(isset($cfg['order_by_field']) ? (string) $cfg['order_by_field'] : 'submitted_date_and_time', $direction, 'sort_data');
    $order = $primary ? $primary : array('sql' => 'forms.submitted_timestamp ' . $direction, 'join' => '');
    $second_direction = (isset($cfg['order_by_2_direction']) && (strtoupper((string) $cfg['order_by_2_direction']) === 'ASC')) ? 'ASC' : 'DESC';
    $second = $resolve(isset($cfg['order_by_2_field']) ? (string) $cfg['order_by_2_field'] : '', $second_direction, 'sort_data2');

    if ($second) {
        $order['sql'] .= ', ' . $second['sql'];
        $order['join'] = trim($order['join'] . ' ' . $second['join']);
    }

    if (!empty($order['last'])) {
        $order['sql'] .= ', ' . $order['last'];
    }

    $order['sql'] .= ', forms.id ' . $direction;

    return array('sql' => $order['sql'], 'join' => $order['join']);
}

/**
 * The query of the records an answer may carry: complete ones, under the
 * list's and its detail page's filters and its "one per submitter", in the
 * list's order, after the list's offset. A list that shows at most
 * PG_PLACE_LIST_MAX records gives at most as many as it shows; otherwise one
 * more than the bound is read so a cut is seen. Pure.
 *
 * @param int   $form_page_id
 * @param array $clause pg_sw_list_record_filter_clause(): join, where
 * @param array $order  pg_place_list_order()
 * @param array $cfg    the list widget's settings: one_per_submitter,
 *                      offset, max_results
 * @return string
 */
function pg_place_list_records_sql($form_page_id, $clause, $order, $cfg = array())
{
    $cfg = is_array($cfg) ? $cfg : array();
    $max = (isset($cfg['max_results']) && is_scalar($cfg['max_results'])) ? (int) $cfg['max_results'] : 0;
    $limit = (($max > 0) && ($max <= PG_PLACE_LIST_MAX)) ? $max : (PG_PLACE_LIST_MAX + 1);

    return "SELECT forms.id, forms.reference_code, forms.address_name
        FROM forms
        " . $clause['join'] . ' ' . $order['join'] . "
        WHERE forms.page_id = '" . (int) $form_page_id . "'
          AND forms.complete = 1
          " . $clause['where'] . pg_sw_form_list_one_per_submitter_sql($cfg) . "
        ORDER BY " . $order['sql'] . "
        LIMIT " . $limit . " OFFSET " . pg_sw_list_offset($cfg);
}

/**
 * A stored coordinate as a number, null when it is none or out of range.
 * A number field's text written by an import or the API is kept as sent, so
 * a decimal comma ("40,98") reads as the record's form would save it
 * (pg_coll_number_value()). Pure.
 *
 * @param string $text
 * @param int    $bound 90 for a latitude, 180 for a longitude
 * @return float|null
 */
function pg_place_list_coordinate($text, $bound)
{
    $text = str_replace(',', '.', trim((string) $text));

    if (!preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/D', $text)) {
        return null;
    }

    $value = (float) $text;

    return (abs($value) <= $bound) ? $value : null;
}

/**
 * One place as the answer carries it. Pure.
 *
 * @param array  $record id, reference_code, address_name
 * @param array  $values field id => value
 * @param array  $roles  pg_place_list_field_roles()
 * @param string $url    the record's address ('' without a detail page)
 * @return array
 */
function pg_place_list_item($record, $values, $roles, $url)
{
    $value = function ($id) use ($values) {
        return ($id > 0 && isset($values[$id])) ? trim((string) $values[$id]) : '';
    };

    $lat = pg_place_list_coordinate($value($roles['lat']), 90);
    $lng = pg_place_list_coordinate($value($roles['lng']), 180);
    $point = ($lat !== null) && ($lng !== null);

    return array(
        'name'    => $value($roles['name']),
        'address' => pg_place_map_address_text($values, $roles['address']),
        'hours'   => $value($roles['hours']),
        'phone'   => $value($roles['phone']),
        'lat'     => $point ? $lat : null,
        'lng'     => $point ? $lng : null,
        'url'     => $url,
    );
}

/**
 * Whether a page may give the block's answers: the list's rule
 * (pg_place_list_page_reason(): open to everyone, not in the bin, a public
 * form list) and the block in its tree. The list and the typed-address
 * lookup both ask it, so neither answers for a page the other refuses.
 *
 * @param int $page_id
 * @return array reason ('' or page, list, block), list (pg_sw_page_widget()), tree (tree_json)
 */
function pg_place_list_page_open($page_id)
{
    $page = db_item("SELECT page_id, page_folder FROM page WHERE page_id = '" . (int) $page_id . "'");
    $folder = $page ? (int) $page['page_folder'] : 0;
    $list = $page ? pg_sw_page_widget((int) $page_id, 'form_list_view') : null;
    $reason = pg_place_list_page_reason((bool) $page, $page ? (string) get_access_control_type($folder) : '', $page ? pg_folder_binned($folder) : false, $list, is_array($list) && pg_sw_form_widget_public($list['cfg']));

    if ($reason !== '') {
        return array('reason' => $reason, 'list' => null, 'tree' => '');
    }

    $tree = (string) pg_page_tree_json((int) $page_id);

    if (!pg_place_list_tree_holds_block($tree, 'pg_place_list_shared_trees')) {
        return array('reason' => 'block', 'list' => null, 'tree' => '');
    }

    return array('reason' => '', 'list' => $list, 'tree' => $tree);
}

/**
 * The places a page's form list shows a visitor.
 *
 * @param int $page_id
 * @return array places (list), cut (bool), reason ('' or a pg_place_list_reason_text() key)
 */
function pg_place_list_for_page($page_id)
{
    $empty = array('places' => array(), 'cut' => false, 'reason' => '');
    $gate = pg_place_list_page_open($page_id);

    if ($gate['reason'] !== '') {
        return array('reason' => $gate['reason']) + $empty;
    }

    $list = $gate['list'];
    $cfg = $list['cfg'];
    $form_page_id = pg_sw_form_widget_form_page_id($cfg);
    $fields = array();

    if (pg_coll_ready()) {
        foreach ((array) db_items("SELECT id, name, type, collection_kind, office_use_only FROM form_fields WHERE page_id = '" . (int) $form_page_id . "' ORDER BY sort_order") as $row) {
            $fields[] = array('id' => $row['id'], 'name' => $row['name'], 'type' => $row['type'], 'kind' => pg_coll_field_kind($row['collection_kind'], $row['type']), 'office' => (int) $row['office_use_only']);
        }
    }

    $roles = pg_place_list_field_roles($fields, pg_place_list_saved_choice(json_decode($gate['tree'], true)));

    if ($roles === null) {
        return array('reason' => 'fields') + $empty;
    }

    $detail_page_id = isset($cfg['detail_page_id']) ? (int) $cfg['detail_page_id'] : 0;
    $detail_view = ($detail_page_id > 0) ? pg_sw_page_widget($detail_page_id, 'form_item_view', function ($c) use ($form_page_id) {
        return pg_sw_form_widget_form_page_id($c) === $form_page_id;
    }) : null;
    $clause = pg_sw_list_record_filter_clause($form_page_id, $cfg, $detail_view ? $detail_view['cfg'] : array(), $detail_page_id, null);

    if (!empty($clause['closed'])) {
        return $empty;
    }

    $records = (array) db_items(pg_place_list_records_sql($form_page_id, $clause, pg_place_list_order($form_page_id, $cfg), $cfg));
    $cut = count($records) > PG_PLACE_LIST_MAX;
    $records = array_slice($records, 0, PG_PLACE_LIST_MAX);
    $target = pg_sw_list_detail_target($detail_page_id, $form_page_id);
    $ids = array_merge($roles['address'], array($roles['lat'], $roles['lng'], $roles['name'], $roles['hours'], $roles['phone']));
    $places = array();

    foreach ($records as $record) {
        $url = ($target['page_name'] !== '') ? pg_sw_record_url($target['page_name'], $record['reference_code'], $record['address_name'], $target['pretty']) : '';
        $places[] = pg_place_list_item($record, pg_place_map_record_values($record['id'], array_filter($ids)), $roles, $url);
    }

    return array('places' => $places, 'cut' => $cut, 'reason' => $cut ? 'cut' : '');
}

/**
 * Whether one address has asked too often in the window, with the
 * firewall's counters.
 *
 * @param string|null   $ip     the client address; null asks the firewall
 * @param callable|null $record waf_rate_record()'s shape; null uses it
 * @return bool
 */
function pg_place_list_throttled($ip = null, $record = null)
{
    return pg_place_list_rate('place_list', PG_PLACE_LIST_RATE_LIMIT, 'rate-place-list', $ip, $record);
}

/**
 * Whether one address has looked up too many typed addresses in the window.
 *
 * @param string|null   $ip     the client address; null asks the firewall
 * @param callable|null $record waf_rate_record()'s shape; null uses it
 * @return bool
 */
function pg_place_list_find_throttled($ip = null, $record = null)
{
    return pg_place_list_rate('place_find', PG_PLACE_LIST_FIND_LIMIT, 'rate-place-find', $ip, $record);
}

/**
 * Counts one request of a scope against the client address; true once the
 * limit is passed. The log line names the rule and the address only, never
 * what was asked.
 *
 * @param string        $scope
 * @param int           $limit  requests per PG_PLACE_LIST_RATE_WINDOW
 * @param string        $rule   the firewall log's rule name
 * @param string|null   $ip     the client address; null asks the firewall
 * @param callable|null $record waf_rate_record()'s shape; null uses it
 * @return bool
 */
function pg_place_list_rate($scope, $limit, $rule, $ip = null, $record = null)
{
    if (!function_exists('waf_rate_record') || !function_exists('waf_ip_subject') || (($ip === null) && !function_exists('waf_client_ip'))) {
        return false;
    }

    $ip = (string) (($ip === null) ? waf_client_ip() : $ip);

    if (($ip === '') || (function_exists('waf_ip_is_counted') && !waf_ip_is_counted($ip))) {
        return false;
    }

    $record = is_callable($record) ? $record : 'waf_rate_record';
    $exceeded = ((int) call_user_func($record, waf_ip_subject($ip), $scope, PG_PLACE_LIST_RATE_WINDOW) > $limit);

    if ($record !== 'waf_rate_record') {
        return $exceeded;
    }

    if (function_exists('waf_rate_sweep') && (mt_rand(1, 100) === 1)) {
        waf_rate_sweep();
    }

    if ($exceeded && function_exists('waf_text_log')) {
        waf_text_log('DENY', $ip, array('status' => 429, 'rule' => $rule));
    }

    return $exceeded;
}

/**
 * Whether a typed address can be looked up (X12): only through Photon, as
 * "Find from the address" (place_map.php), which needs cURL; without it the
 * page draws no address box.
 *
 * @param bool|null $curl whether cURL is there; null asks
 * @return bool
 */
function pg_place_list_find_on($curl = null)
{
    if ($curl === null) {
        $curl = function_exists('curl_init');
    }

    return $curl && is_file(PG_FUNCTIONS_DIR . '/includes/geo/geocode/photon.php');
}

/**
 * The typed text as it is asked: one line, at most PG_PLACE_LIST_FIND_MAX
 * characters. Pure.
 *
 * @param mixed $text
 * @return string
 */
function pg_place_list_find_text($text)
{
    if (!is_string($text)) {
        return '';
    }

    $text = trim((string) preg_replace('/\s+/u', ' ', $text));

    return function_exists('mb_substr') ? mb_substr($text, 0, PG_PLACE_LIST_FIND_MAX, 'UTF-8') : substr($text, 0, PG_PLACE_LIST_FIND_MAX);
}

/**
 * What a lookup's answer gives the page: its state and, when found, the
 * point as numbers. Nothing of the typed text comes back or is kept. Pure.
 *
 * @param array $result pg_place_map_lookup()
 * @return array ok, state (found, not_found, empty, wait, error), lat, lng
 */
function pg_place_list_find_answer($result)
{
    $state = (is_array($result) && isset($result['state'])) ? (string) $result['state'] : 'error';

    if (!in_array($state, array('found', 'not_found', 'empty', 'wait', 'error'), true)) {
        $state = 'error';
    }

    $found = ($state === 'found') && is_numeric($result['lat']) && is_numeric($result['lng']);

    return array(
        'ok'    => true,
        'state' => ($state === 'found' && !$found) ? 'error' : $state,
        'lat'   => $found ? (float) $result['lat'] : null,
        'lng'   => $found ? (float) $result['lng'] : null,
    );
}

/**
 * Looks up one typed address, once, through Photon (the site's server while
 * its account is on, else the public instance). Called by places.php when a
 * visitor pressed Find. The text is neither stored nor logged: it goes to
 * Photon and is dropped with the request.
 *
 * @param mixed $text
 * @return array pg_place_list_find_answer()
 */
function pg_place_list_find($text)
{
    $text = pg_place_list_find_text($text);

    if ($text === '') {
        return pg_place_list_find_answer(array('state' => 'empty'));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_map.php');

    return pg_place_list_find_answer(pg_place_map_lookup($text));
}

/**
 * Why a typed-address lookup is refused before anything is asked, or ''.
 * Only the page that holds the block asks: a browser's same-origin request
 * (Sec-Fetch-Site same-origin, else an Origin naming this host; a request
 * with neither is not the page's), naming a page the list would answer for
 * (pg_place_list_page_open()). A site without the block never looks up.
 *
 * @param array    $server  $_SERVER
 * @param int      $page_id the page the request names
 * @param callable $gate    pg_place_list_page_open()'s shape
 * @return string '', browser, page, list or block
 */
function pg_place_list_find_refusal(array $server, $page_id, $gate = 'pg_place_list_page_open')
{
    $site = (isset($server['HTTP_SEC_FETCH_SITE']) && is_string($server['HTTP_SEC_FETCH_SITE'])) ? strtolower(trim($server['HTTP_SEC_FETCH_SITE'])) : '';
    $origin = (isset($server['HTTP_ORIGIN']) && is_string($server['HTTP_ORIGIN'])) ? trim($server['HTTP_ORIGIN']) : '';

    if ($site !== '' ? ($site !== 'same-origin') : (($origin === '') || pg_request_cross_site($server))) {
        return 'browser';
    }

    if ((int) $page_id <= 0) {
        return 'page';
    }

    $open = call_user_func($gate, (int) $page_id);

    return (is_array($open) && isset($open['reason'])) ? (string) $open['reason'] : 'page';
}

/**
 * Where the typed address would be asked: the site's Photon server while its
 * account is on, else the public instance (pg_place_map_source()).
 *
 * @return string
 */
function pg_place_list_find_host()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/place_map.php');
    pg_place_map_load_driver();

    return (string) pg_place_map_source(pg_place_map_photon_app())['host'];
}

/**
 * Whether the whole site has looked up enough on the public Photon instance
 * for now: the last lookup less than PG_PLACE_LIST_FIND_GAP_MS ago, or
 * PG_PLACE_LIST_FIND_SITE_LIMIT already in this minute. Then the visitor is
 * told to wait and nothing is asked. Only counts and times are kept. The
 * site's own Photon server is not bound here; the per-visitor
 * pg_place_list_find_throttled() holds there too. The panel's lookups
 * (place_coordinates.php) keep their own spacing and do not count.
 *
 * @param string        $host  pg_place_list_find_host()
 * @param callable|null $gap   claims the next slot, true when a second has passed; null uses pg_place_list_find_gap_claim()
 * @param callable|null $count waf_rate_record()'s shape; null uses it
 * @return bool
 */
function pg_place_list_find_site_held($host, $gap = null, $count = null)
{
    if (rtrim((string) $host, '/') !== PG_ADDR_PHOTON_HOST) {
        return false;
    }

    if (!call_user_func(is_callable($gap) ? $gap : 'pg_place_list_find_gap_claim')) {
        return true;
    }

    if (!is_callable($count)) {
        if (!function_exists('waf_rate_record')) {
            return false;
        }

        $count = 'waf_rate_record';
    }

    return (int) call_user_func($count, 'site', 'place_find_site', PG_PLACE_LIST_RATE_WINDOW) > PG_PLACE_LIST_FIND_SITE_LIMIT;
}

/**
 * The two statements that claim the next lookup's slot in the firewall's
 * counter table: move the last lookup's time (seconds in window_start, the
 * milliseconds in hits) to now when it is at least PG_PLACE_LIST_FIND_GAP_MS
 * old, else make the first row. A changed or inserted row is the claim. Pure.
 *
 * @param string $key    waf_rate_key()
 * @param int    $now_ms milliseconds since the epoch
 * @return string[]
 */
function pg_place_list_find_gap_sql($key, $now_ms)
{
    $now_ms = (int) $now_ms;
    $seconds = intdiv($now_ms, 1000);
    $millis = $now_ms % 1000;
    $key = str_replace(array('\\', "'"), array('\\\\', "\\'"), (string) $key);

    return array(
        "UPDATE waf_rate SET hits = " . $millis . ", window_start = " . $seconds . " WHERE bucket_key = '" . $key . "' AND (window_start * 1000 + hits) <= " . ($now_ms - PG_PLACE_LIST_FIND_GAP_MS),
        "INSERT IGNORE INTO waf_rate (bucket_key, hits, window_start) VALUES ('" . $key . "', " . $millis . ", " . $seconds . ")",
    );
}

/**
 * Claims the site's next lookup slot (pg_place_list_find_gap_sql()); true
 * when at least a second has passed since the last. Without the table the
 * claim is given, as the firewall's counters give way.
 *
 * @return bool
 */
function pg_place_list_find_gap_claim()
{
    if (!function_exists('waf_rate_key') || !class_exists('db') || !db::$con) {
        return true;
    }

    $sql = pg_place_list_find_gap_sql(waf_rate_key('site', 'place_find_gap'), (int) floor(microtime(true) * 1000));

    if (!@mysqli_query(db::$con, $sql[0])) {
        return true;
    }

    if (@mysqli_affected_rows(db::$con) > 0) {
        return true;
    }

    if (!@mysqli_query(db::$con, $sql[1])) {
        return true;
    }

    return @mysqli_affected_rows(db::$con) > 0;
}
