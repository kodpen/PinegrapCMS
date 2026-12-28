<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the parts of a product a change reaches beyond its columns:
 * its pictures (the whole list, the main one first), its options (one per
 * attribute), its compare-at price, its prices by market, its catalog name
 * and the shipping zones it ships to. They are fields of the product kind of ws_change_types()
 * (changes.php), which calls these to read, check, show and write them.
 * Pictures and options are written as the external API's update writes them
 * (includes/fn/product_parts.php), prices by market as the product screen
 * saves them (pg_market_prices_save()), the catalog name cleaned as the
 * screen cleans it (prepare_catalog_item_address_name()), the zones as it
 * saves them (pg_pb_save_zones()).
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
 * Loads what the fields read and write.
 */
function ws_pr_load()
{
    foreach (array('product_parts', 'picker', 'variant_set_members', 'price_history', 'markets', 'market_prices') as $module) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
    }

    if (!function_exists('pg_pb_save_zones')) {
        require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
    }
}

/**
 * The product fields written here rather than as a column. Pure.
 *
 * @return string[]
 */
function ws_pr_field_names()
{
    return array('images', 'image_alts', 'options', 'compare_at_price', 'market_prices', 'address', 'zone_ids');
}

/**
 * What Pinegrap AI is told of a product besides its fields: which of the two
 * name fields is which, where a picture and the ids of options and markets
 * come from, and what a new product filed into a variant set needs
 * (ws_pr_check()). An assistant's job has a kind of its own for a new
 * product, which is told the names and the options. The text depends on the
 * site's fields alone, so it is the same from one request to the next. Pure.
 *
 * @param string $kind   product or product_new
 * @param array  $fields the kind's fields
 * @return string with no full stop at its end
 */
function ws_pr_guide($kind, $fields)
{
    $names = 'name is the Product ID / SKU, the shop\'s own short code, which no two products share; product_name is the Product Name, which customers see: a name, never a sentence (that goes into full_description); a product has no short description';

    $ids = 'option ids are the shop\'s attributes under variant_set, market ids those read_record gives'
        . (isset($fields['compare_at_price']) ? '; compare_at_price is the "was" price beside price, 0 takes it off' : '');

    if ($kind !== 'product') {
        return $names . (isset($fields['options']) ? '. ' . $ids : '');
    }

    return $names . (isset($fields['zone_ids']) ? '. zone_ids: a new product without it ships to every zone' : '') . '. Asked to rename a product, change name and product_name both where both hold the old name'
        . '. images are files already on the site, by file name (search_records, type file), a picture drawn in the person\'s talk by the name it was given, or an Artifact Canvas drawing once it is saved into Files (type file, action create); nothing is fetched from another site'
        . '. Asked for products with no picture named, offer the choice in your answer (no pictures, files already on the site, or placeholders, which only a row of propose_bulk_change takes, one row for one product too) and add none on your own'
        . '. ' . $ids
        . (isset($fields['options']) ? '; image beside an option read is the picture of the product that shows this way to look at it: it is chosen on Edit Product and is no part of a change' : '')
        . '. A new product filed into a variant set with group_ids needs options: one option of each attribute the set varies on, and no combination a product of the set has';
}

/**
 * Pictures as a change gives them: a list (or lines) of file names, an
 * address of this site read as its file name, each once, in order. Null when
 * a name is longer than the column or there are too many. Pure.
 *
 * @param mixed  $value
 * @param array  $limit [at most, longest]
 * @param string $base  the site's address, ending in a slash
 * @return string[]|null
 */
function ws_pr_images_value($value, $limit, $base = '')
{
    if (is_string($value)) {
        $value = preg_split('/[\r\n,]+/', $value);
    }

    if (!is_array($value)) {
        return null;
    }

    $names = array();

    foreach ($value as $raw) {
        if (!is_scalar($raw)) {
            return null;
        }

        $name = trim((string) $raw);

        if (($base !== '') && (strpos($name, $base) === 0)) {
            $name = trim(rawurldecode(substr($name, strlen($base))));
        }

        if ($name === '') {
            continue;
        }

        if (mb_strlen($name) > (int) $limit[1]) {
            return null;
        }

        if (!in_array($name, $names, true)) {
            $names[] = $name;
        }
    }

    return (count($names) > (int) $limit[0]) ? null : $names;
}

/**
 * Options as a change gives them: a list of {attribute_id, option_id}, or an
 * object of attribute id => option id (or a list of them); in order, one
 * option per attribute, several of a marked one. Pure when the marked
 * attributes are given.
 *
 * @param mixed      $value
 * @param int        $limit  the most attributes
 * @param int[]|null $marked the attributes a product can have several options of, null for the site's
 * @return array[]|null
 */
function ws_pr_options_value($value, $limit, $marked = null)
{
    if (!is_array($value)) {
        return null;
    }

    if (array_values($value) !== $value) {
        $listed = array();

        foreach ($value as $attribute => $options) {
            foreach (is_array($options) ? $options : array($options) as $option) {
                $listed[] = array('attribute_id' => $attribute, 'option_id' => $option);
            }
        }

        $value = $listed;
    }

    $pairs = array();

    foreach ($value as $entry) {
        $attribute = is_array($entry) ? ($entry['attribute_id'] ?? null) : null;
        $option = is_array($entry) ? ($entry['option_id'] ?? null) : null;

        if (!is_numeric($attribute) || !is_numeric($option) || ((int) $attribute < 1) || ((int) $option < 1)
            || ((float) $attribute != (int) $attribute) || ((float) $option != (int) $option)) {
            return null;
        }

        $pairs[] = array('attribute_id' => (int) $attribute, 'option_id' => (int) $option);
    }

    $held = pg_product_options_held($pairs, $marked);

    return ($held['twice'] || (count($held['pairs']) > PG_PRODUCT_OPTIONS_MOST) || (count(array_unique(array_column($held['pairs'], 'attribute_id'))) > (int) $limit)) ? null : $held['pairs'];
}

/**
 * Prices by market as a change gives them: an object of market id => minor
 * units; null, empty or 0 takes the market's fixed price off. Only the
 * markets named change (ws_pr_prices_merge()). Pure.
 *
 * @param mixed $value
 * @param int   $limit the most markets
 * @return array|null market id => minor units or null, by id
 */
function ws_pr_prices_value($value, $limit)
{
    if (!is_array($value) || empty($value) || (count($value) > (int) $limit)) {
        return null;
    }

    $prices = array();

    foreach ($value as $market => $price) {
        if (!is_numeric($market) || ((int) $market < 1) || ((float) $market != (int) $market)) {
            return null;
        }

        if (($price === null) || ($price === '')) {
            $prices[(int) $market] = null;
            continue;
        }

        // Any zero (0.0, '0.00') takes the price off too, as the write
        // does (pg_market_prices_changes()): kept as 0, the card would show
        // a price of 0.00 that the write removes.
        if (is_numeric($price) && ((float) $price == 0)) {
            $prices[(int) $market] = null;
            continue;
        }

        if (ws_change_money_decimal($price) || !is_numeric($price) || ((float) $price != (int) $price) || ((int) $price < 0) || ((float) $price > 2147483647)) {
            return null;
        }

        $prices[(int) $market] = (int) $price;
    }

    ksort($prices);

    return $prices;
}

/**
 * The whole set of prices by market a change leaves: the stored ones with
 * the asked ones laid over them, a null taking one off. Pure.
 *
 * @param array $stored market id => minor units
 * @param array $asked  market id => minor units or null
 * @return array
 */
function ws_pr_prices_merge($stored, $asked)
{
    $out = array_map('intval', (array) $stored);

    foreach ((array) $asked as $market => $price) {
        if ($price === null) {
            unset($out[(int) $market]);
        } else {
            $out[(int) $market] = (int) $price;
        }
    }

    ksort($out);

    return $out;
}

/**
 * A catalog name as the product screen cleans it before it is made unique
 * (pg_catalog_address_slug()); an empty one keeps the address, so it is no
 * value. Pure.
 *
 * @param mixed $value
 * @param int   $limit
 * @return string|null
 */
function ws_pr_address_value($value, $limit)
{
    if (!is_scalar($value) || (trim((string) $value) === '') || !function_exists('pg_catalog_address_slug')) {
        return null;
    }

    return mb_substr(pg_catalog_address_slug((string) $value), 0, (int) $limit);
}

/**
 * Shipping zones as a change gives them: a list of zone ids (or one id),
 * each once, by id; an empty list is no zone. Pure.
 *
 * @param mixed $value
 * @param int   $limit the most zones
 * @return int[]|null
 */
function ws_pr_zones_value($value, $limit)
{
    if (is_scalar($value) && is_numeric($value)) {
        $value = array($value);
    }

    if (!is_array($value)) {
        return null;
    }

    $ids = array();

    foreach ($value as $id) {
        if (!is_numeric($id) || ((int) $id < 1) || ((float) $id != (int) $id)) {
            return null;
        }

        $ids[(int) $id] = (int) $id;
    }

    ksort($ids);

    return (count($ids) > (int) $limit) ? null : array_values($ids);
}

/**
 * The query that finds a catalog name another product or a product group
 * already holds, as prepare_catalog_item_address_name() looks for one.
 * Pure but for the escaping.
 *
 * @param string $name       the cleaned catalog name
 * @param int    $product_id the product it would be given to
 * @return string
 */
function ws_pr_address_taken_sql($name, $product_id)
{
    return "SELECT 1 FROM products WHERE address_name = '" . e((string) $name) . "' AND id != '" . (int) $product_id . "'
        UNION ALL SELECT 1 FROM product_groups WHERE address_name = '" . e((string) $name) . "' LIMIT 1";
}

/**
 * A value of one of these fields in the shape it keeps, or null.
 *
 * @param array $field
 * @param mixed $value
 * @return mixed
 */
function ws_pr_value($field, $value)
{
    switch ($field[0]) {
        case 'images':
            $base = defined('URL_SCHEME') && defined('HOSTNAME_SETTING') && defined('PATH') ? URL_SCHEME . HOSTNAME_SETTING . PATH : '';

            return ws_pr_images_value($value, $field[1], $base);

        case 'image_alts':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_texts.php');

            return ws_pt_value($value, $field[1], defined('URL_SCHEME') && defined('HOSTNAME_SETTING') && defined('PATH') ? URL_SCHEME . HOSTNAME_SETTING . PATH : '');

        case 'options':
            return ws_pr_options_value($value, $field[1]);

        case 'market_prices':
            return ws_pr_prices_value($value, $field[1]);

        case 'address':
            return ws_pr_address_value($value, $field[1]);

        case 'zones':
            return ws_pr_zones_value($value, $field[1]);
    }

    return null;
}

/**
 * A product row with what these fields read from other tables.
 *
 * @param array $row
 * @return array
 */
function ws_pr_record($row)
{
    ws_pr_load();

    $id = (int) $row['id'];
    $images = array();

    if (trim((string) ($row['image_name'] ?? '')) !== '') {
        $images[] = trim((string) $row['image_name']);
    }

    // The further pictures as the product screen reads them. A failed read
    // stops with the query error (pg_db_run()), never as "no pictures".
    $more = pg_product_more_images(array($id));

    foreach ((array) ($more[$id] ?? array()) as $name) {
        if ((trim((string) $name) !== '') && !in_array(trim((string) $name), $images, true)) {
            $images[] = trim((string) $name);
        }
    }

    $options = array();
    $option_images = array();

    foreach ((array) db_items("SELECT attribute_id, option_id" . (pg_product_attribute_kinds_ready() ? ", image_name" : "") . " FROM products_attributes_xref WHERE product_id = '" . $id . "' ORDER BY sort_order, attribute_id, option_id") as $pair) {
        $options[] = array('attribute_id' => (int) $pair['attribute_id'], 'option_id' => (int) $pair['option_id']);

        if ((string) ($pair['image_name'] ?? '') !== '') {
            $option_images[(int) $pair['attribute_id'] . ':' . (int) $pair['option_id']] = (string) $pair['image_name'];
        }
    }

    $prices = pg_market_prices_for_product($id);
    ksort($prices);

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_texts.php');

    $row['__images'] = $images;
    $row['__image_alts'] = ws_pt_record($images, pg_product_image_alts(array($id))[$id] ?? array());
    $row['__options'] = $options;
    $row['__option_images'] = $option_images;
    $row['__market_prices'] = $prices;
    $row['__zone_ids'] = array_map('intval', (array) db_values("SELECT zone_id FROM products_zones_xref WHERE product_id = '" . $id . "' ORDER BY zone_id"));

    return $row;
}

/**
 * A product's options as they are read, with the picture of the product that
 * shows an option of a view. A change compares and writes the ids alone. Pure.
 *
 * @param array $record ws_pr_record()
 * @return array each attribute_id, option_id, and image (a file name) where there is one
 */
function ws_pr_options_read($record)
{
    return array_map(function ($pair) use ($record) {
        $image = (string) ($record['__option_images'][$pair['attribute_id'] . ':' . $pair['option_id']] ?? '');

        return $pair + (($image !== '') ? array('image' => $image) : array());
    }, (array) ($record['__options'] ?? array()));
}

/**
 * Why a product does not fit a variant set, by the set's name and, when no
 * option of one of its attributes was given, the attribute's.
 *
 * @param int   $group_id
 * @param array $fit    pg_variant_set_member_fit() answer, not empty
 * @param array $chosen attribute id => option id
 * @param array $shape  pg_variant_set_shape()
 * @return string
 */
function ws_pr_fit_sentence($group_id, $fit, $chosen, $shape)
{
    $group = db_item("SELECT name, short_description FROM product_groups WHERE id = '" . (int) $group_id . "' LIMIT 1");
    $set = is_array($group) ? trim((string) (($group['short_description'] !== '') ? $group['short_description'] : $group['name'])) : '';
    $sentence = pg_variant_set_fit_sentence($fit);

    // What is missing by name; the set says itself which attributes it has.
    if (!empty($fit['missing'])) {
        $missing = array_diff(array_map('intval', (array) ($shape['attributes'] ?? array())), array_keys($chosen));
        $names = $missing ? array_column((array) db_items("SELECT id, name FROM product_attributes WHERE id IN (" . implode(', ', $missing) . ") ORDER BY id"), 'name') : array();
        $sentence .= $names ? ' ' . lang(array('string' => 'Without an option: {var:1}.', 'vars' => implode(', ', $names))) : '';
    }

    return ($set === '') ? $sentence : lang(array('string' => '{var:1}: {var:2}', 'vars' => array($set, $sentence)));
}

/**
 * Why these fields of a change cannot be written for this person, or ''.
 * Asked when it is proposed and again when it is applied.
 *
 * @param array      $viewer
 * @param string     $action
 * @param array|null $record
 * @param array      $values field => new value
 * @return string
 */
function ws_pr_check($viewer, $action, $record, $values)
{
    $creates = ($action === 'create');
    $asked = array_intersect(array_keys((array) $values), ws_pr_field_names());

    // A new product filed into a variant set is held against it whether it
    // names options or not.
    if (empty($asked) && (!$creates || empty($values['group_ids']))) {
        return '';
    }

    if (!$creates && (($action !== 'update') || !is_array($record))) {
        return lang('Invalid request.');
    }

    ws_pr_load();

    $id = $creates ? 0 : (int) $record['id'];
    $address = $creates ? '' : (string) ($record['address_name'] ?? '');

    // Each picture a file of the file manager this person may pick, or a
    // picture drawn in their own talk with an assistant, copied to a public
    // folder when the change is applied (assistant_talk_picture.php).
    if (!empty($values['images'])) {
        $names = array_values($values['images']);
        $found = (array) db_values("SELECT name FROM files WHERE name IN ('" . implode("', '", array_map('e', $names)) . "')
            AND " . pg_picker_where_for(pg_picker_kinds()['image'], $viewer));

        if (function_exists('ws_talk_picture_named')) {
            $found = array_merge($found, array_keys(ws_talk_picture_named($names, (int) $viewer['id'])));
        }

        // Those of the assistant's job whose change this is, by its own ids.
        if (function_exists('ws_assist_picture_known') && preg_grep('/^[mp][1-9][0-9]*$/D', $names)) {
            $found = array_merge($found, ws_assist_picture_known());
        }

        foreach ($names as $name) {
            if (!in_array($name, $found, true)) {
                return lang(array('string' => '{var:1} is not a picture of the file manager you may use.', 'vars' => $name));
            }
        }
    }

    if (!empty($values['image_alts'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_texts.php');
        $refusal = ws_pt_refusal($values['image_alts'], array_merge($creates ? array() : (array) $record['__images'], (array) ($values['images'] ?? array())));

        if ($refusal !== '') {
            return $refusal;
        }
    }

    if (array_key_exists('options', $values) || $creates) {
        $pairs = (array) ($values['options'] ?? array());
        $chosen = array();
        $owners = $pairs ? array_column((array) db_items("SELECT id, product_attribute_id FROM product_attribute_options
            WHERE id IN (" . implode(', ', array_map('intval', array_column($pairs, 'option_id'))) . ")"), 'product_attribute_id', 'id') : array();

        // Asked again when the card is applied: the mark that let an
        // attribute have several options may be gone.
        foreach (pg_product_options_held($pairs)['twice'] as $attribute_id) {
            return lang(array('string' => 'Attribute {var:1} was sent twice. A product carries one option per attribute.', 'vars' => array($attribute_id)));
        }

        foreach ($pairs as $pair) {
            if ((int) ($owners[(int) $pair['option_id']] ?? 0) !== (int) $pair['attribute_id']) {
                return lang(array('string' => 'Option {var:1} does not belong to attribute {var:2}.', 'vars' => array((int) $pair['option_id'], (int) $pair['attribute_id'])));
            }

            $chosen[(int) $pair['attribute_id']] = (int) $pair['option_id'];
        }

        // A variant keeps its set's hold, as the product screen and the API's
        // create and update keep it: a set it is in holds it once its choice
        // changes. A new product is in no set yet: the sets it is filed into
        // hold it.
        $groups = $creates
            ? array_map('intval', (array) ($values['group_ids'] ?? array()))
            : (array) db_values("SELECT product_group FROM products_groups_xref WHERE product = '" . $id . "'");
        $stored = $creates ? array() : array_column((array) ($record['__options'] ?? array()), 'option_id', 'attribute_id');

        foreach (pg_variant_set_sets_to_hold(pg_variant_set_group_ids($groups), $creates ? array() : $groups, $stored, $chosen) as $group_id) {
            $shape = pg_variant_set_shape($group_id);
            $fit = pg_variant_set_member_check($id, $chosen, $shape);

            if ($fit) {
                return ws_pr_fit_sentence($group_id, $fit, $chosen, $shape);
            }
        }
    }

    // A name another product or a group holds would be written as
    // "name[1]" (prepare_catalog_item_address_name()), which the card did
    // not show and an Undo would read as a later change.
    if (array_key_exists('address', $values) && ((string) $values['address'] !== $address)
        && db_value(ws_pr_address_taken_sql((string) $values['address'], $id))) {
        return lang(array('string' => 'The catalog name {var:1} is already used by another product or product group.', 'vars' => (string) $values['address']));
    }

    if (array_key_exists('market_prices', $values)) {
        $markets = pg_market_list();

        foreach (array_keys((array) $values['market_prices']) as $market_id) {
            if (!isset($markets[(int) $market_id])) {
                return lang(array('string' => 'There is no market {var:1}.', 'vars' => (int) $market_id));
            }
        }
    }

    if (!empty($values['zone_ids'])) {
        $unknown = pg_pb_unknown_zone_id((array) $values['zone_ids']);

        if ($unknown !== null) {
            return lang(array('string' => 'There is no shipping zone with the id {var:1}.', 'vars' => $unknown));
        }
    }

    return '';
}

/**
 * Whether a change makes a product that is on sale from the start, which its
 * card says in plain words. Pure.
 *
 * @param string $type
 * @param string $action
 * @param array  $values field => value
 * @return bool
 */
function ws_pr_goes_on_sale($type, $action, $values)
{
    return in_array((string) $type, array('product', 'product_new'), true) && ((string) $action === 'create') && !empty($values['enabled']);
}

/**
 * A value of these fields as a card and a decision show it.
 *
 * @param array $field
 * @param mixed $value
 * @param int   $limit
 * @return string
 */
function ws_pr_show($field, $value, $limit = 300)
{
    $parts = array();

    switch ($field[0]) {
        case 'images':
            $names = array_values(array_map('strval', (array) $value));

            // A picture of an assistant's job, told to it as a person reads it.
            if (function_exists('ws_assist_picture_job') && (ws_assist_picture_job() > 0)) {
                $names = preg_replace('/^[mp][1-9][0-9]*$/D', lang('A picture'), $names);
            }

            $parts = $names ? array(lang(array('string' => '{var:1} picture{suffix:1}', 'vars' => count($names), 'suffix' => (count($names) === 1) ? '' : 's')) . ': ' . implode(', ', $names)) : array();
            break;

        case 'image_alts':
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_texts.php');
            $parts = ws_pt_show($value);
            break;

        case 'options':
            // An attribute once, by its title, with each of its options.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_attributes.php');
            $ids = array_map('intval', array_column((array) $value, 'option_id'));
            $rows = $ids ? array_column((array) db_items("SELECT o.id, a.name, a.label AS title, o.label FROM product_attribute_options o
                JOIN product_attributes a ON a.id = o.product_attribute_id
                WHERE o.id IN (" . implode(', ', $ids) . ")"), null, 'id') : array();
            $labels = array();
            $names = array();

            foreach ((array) $value as $pair) {
                $row = $rows[(int) ($pair['option_id'] ?? 0)] ?? null;
                $labels[(int) ($pair['attribute_id'] ?? 0)][] = $row ? $row['label'] : '#' . (int) ($pair['option_id'] ?? 0);
                $names[(int) ($pair['attribute_id'] ?? 0)] = $row ? rtrim(pg_product_attribute_title($row['title'], $row['name']), ': ') : ($names[(int) ($pair['attribute_id'] ?? 0)] ?? '');
            }

            foreach ($labels as $attribute_id => $options) {
                $parts[] = (($names[$attribute_id] === '') ? '' : $names[$attribute_id] . ': ') . pg_product_several_join($options);
            }
            break;

        case 'market_prices':
            ws_pr_load();
            $markets = pg_market_list();

            foreach ((array) $value as $market_id => $price) {
                // A new product has no price there to take off.
                if ($price === null) {
                    continue;
                }

                $market = $markets[(int) $market_id] ?? array('name' => '#' . (int) $market_id, 'currency_code' => '');
                // A yen price has no decimals to show.
                $decimals = pg_money_decimals((int) $price / 100, $market['currency_code']);
                $parts[] = $market['name'] . ': ' . trim(sprintf('%.' . $decimals . 'F', (int) $price / 100) . ' ' . $market['currency_code']);
            }
            break;

        case 'zones':
            $ids = array_map('intval', (array) $value);
            $names = $ids ? array_column((array) db_items("SELECT id, name FROM zones WHERE id IN (" . implode(', ', $ids) . ")"), 'name', 'id') : array();

            foreach ($ids as $zone_id) {
                $parts[] = (string) ($names[$zone_id] ?? '#' . $zone_id);
            }
            break;

        default:
            $parts = array((string) $value);
    }

    $text = trim(implode(' · ', $parts));

    if ($text === '') {
        return lang('(empty)');
    }

    return (mb_strlen($text) > $limit) ? rtrim(mb_substr($text, 0, $limit - 1)) . '…' : $text;
}

/**
 * The alt texts a new list of pictures takes off a product. Pure.
 *
 * @param array    $alts   pg_product_picture_key() => text, as stored
 * @param string[] $images the new list
 * @return array those of the pictures that go
 */
function ws_pr_alts_taken($alts, $images)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures_write.php');

    return array_diff_key($alts, array_flip(array_map('pg_product_picture_key', $images)));
}

/**
 * Keeps those texts with the change, beside its pictures, for its Undo.
 *
 * @param int   $change_id ws_ai_changes
 * @param array $fields    the change's items
 * @param array $alts      ws_pr_alts_taken()
 */
function ws_pr_alts_keep($change_id, $fields, $alts)
{
    foreach ($fields as $at => $item) {
        if (($item['name'] ?? '') === 'images') {
            $fields[$at]['alts_was'] = $alts;
            db_q("UPDATE ws_ai_changes SET fields = ? WHERE id = ?", array(json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $change_id));
        }
    }
}

/**
 * The texts the Undo of a change of pictures brings back. Pure.
 *
 * @param array $fields the change's items
 * @return array|null null when the change took none
 */
function ws_pr_alts_back($fields)
{
    foreach ((array) $fields as $item) {
        if (is_array($item['alts_was'] ?? null) && $item['alts_was']) {
            return array_map('strval', array_filter($item['alts_was'], 'is_scalar'));
        }
    }

    return null;
}

/**
 * Writes these fields, after the product's columns.
 *
 * @param array $record the product as it was; of a new one its id alone
 * @param array $values field => new value; __alts_back, the texts an Undo
 *                      gives back to the pictures it puts back
 * @return array the alt texts that went with the pictures taken off
 */
function ws_pr_write($record, $values)
{
    ws_pr_load();

    $id = (int) $record['id'];
    $alts_was = array();

    if (array_key_exists('images', $values) || !empty($values['image_alts'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures_write.php');
        $alts = pg_product_image_alts(array($id))[$id] ?? array();
        // A change of texts alone leaves the pictures and their order.
        $images = (array) ($values['images'] ?? pg_product_images_stored($id));
        $alts_was = ws_pr_alts_taken($alts, $images);
        pg_product_images_write($id, $images, 'db', array(), array_merge(array_diff_key($values['__alts_back'] ?? array(), $alts), (array) ($values['image_alts'] ?? array())));
    }

    if (array_key_exists('options', $values)) {
        pg_product_options_locked((array) $values['options'], function ($held) use ($id) {
            pg_product_options_write($id, $held);
        });
    }

    if (array_key_exists('compare_at_price', $values) && pg_compare_at_price_ready()) {
        db("UPDATE products SET compare_at_price = " . pg_compare_at_price_sql(pg_compare_at_price_value((int) $values['compare_at_price'])) . " WHERE id = '" . $id . "' LIMIT 1");
    }

    // The whole set: a market the change leaves out loses its fixed price.
    if (array_key_exists('market_prices', $values)) {
        $asked = array_fill_keys(array_keys(pg_market_prices_for_product($id)), null);

        foreach ((array) $values['market_prices'] as $market_id => $price) {
            $asked[(int) $market_id] = (int) $price;
        }

        pg_market_prices_save($id, $asked);
    }

    // Made unique as the screen makes it; the same name again keeps it.
    if (array_key_exists('address', $values) && ((string) $values['address'] !== (string) ($record['address_name'] ?? ''))) {
        db("UPDATE products SET address_name = '" . e(prepare_catalog_item_address_name((string) $values['address'], $id, 'product')) . "' WHERE id = '" . $id . "' LIMIT 1");
    }

    if (array_key_exists('zone_ids', $values)) {
        pg_pb_save_zones($id, (array) $values['zone_ids']);
    }

    return $alts_was;
}
