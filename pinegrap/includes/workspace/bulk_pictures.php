<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - pictures for many products on one card: a bulk change
 * (bulk.php) with the operation "pictures", whose rows are each a product
 * and the names of its files. The pictures go after the ones a product has,
 * where a placeholder tile gives way to them, or in place of them; the card
 * says which on every row, shows every row, and lets the person who may
 * apply it take a row out first.
 *
 * Applied, each row is checked again and written as a single product
 * change is (ws_change_check(), ws_change_write()), so a picture is always
 * a file the image picker offers the person who applies the card. A product
 * deleted meanwhile is left out, a file deleted meanwhile keeps its whole
 * row from being written, and with "in place of" a product whose pictures
 * were changed after the card was made keeps them; the card names each.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/shop_pictures.php');

/**
 * The most products one card gives pictures.
 */
define('WS_BULK_PICTURES_MAX', 100);

/**
 * The most file names a row of the card writes out.
 */
define('WS_BULK_PICTURES_SHOWN', 5);

/**
 * Is this the rule of a pictures card, or of one with their alt texts
 * (product_picture_texts.php)? Pure.
 *
 * @param mixed $spec the change's fields
 * @return bool
 */
function ws_bulk_pictures_is($spec)
{
    return is_array($spec) && in_array($spec['operation'] ?? '', array('pictures', 'picture_texts'), true);
}

/**
 * File names each once, in order, no empty one. Pure.
 *
 * @param array $names
 * @return string[]
 */
function ws_bulk_pictures_names($names)
{
    $out = array();

    foreach ((array) $names as $name) {
        $name = trim((string) $name);

        if (($name !== '') && !isset($out[ws_bulk_pictures_key($name)])) {
            $out[ws_bulk_pictures_key($name)] = $name;
        }
    }

    return array_values($out);
}

/**
 * What a picture is compared by: its file's name without the case, as the
 * database finds the file, or its address on another site as it is, where
 * the case can tell two pictures apart. Pure.
 *
 * @param string $name
 * @return string
 */
function ws_bulk_pictures_key($name)
{
    return pg_product_picture_is_address($name) ? trim((string) $name) : pg_product_picture_key($name);
}

/**
 * The names that are not among some others. Pure.
 *
 * @param string[] $names
 * @param string[] $others
 * @return string[]
 */
function ws_bulk_pictures_less($names, $others)
{
    $others = array_flip(array_map('ws_bulk_pictures_key', (array) $others));

    return array_values(array_filter((array) $names, function ($name) use ($others) {
        return !isset($others[ws_bulk_pictures_key($name)]);
    }));
}

/**
 * Are these the same pictures in the same order. Pure.
 *
 * @param string[] $names
 * @param string[] $others
 * @return bool
 */
function ws_bulk_pictures_same($names, $others)
{
    return array_map('ws_bulk_pictures_key', array_values((array) $names)) === array_map('ws_bulk_pictures_key', array_values((array) $others));
}

/**
 * The pictures a row of the card writes: in mode add those the product does
 * not have. When it has them all and a placeholder besides, they are written
 * again for the placeholder to go. Pure.
 *
 * @param string[] $images       the row's
 * @param string[] $has          the product's now
 * @param string   $mode         add | replace
 * @param string[] $placeholders those of $has that are placeholder tiles
 * @return string[]
 */
function ws_bulk_pictures_new($images, $has, $mode, $placeholders = array())
{
    $new = ($mode === 'replace') ? array() : ws_bulk_pictures_less($images, $has);

    return (($mode === 'replace') || (!$new && $placeholders)) ? array_values((array) $images) : $new;
}

/**
 * Those of some file names that are placeholder tiles.
 *
 * @param string[] $names
 * @return string[]
 */
function ws_bulk_pictures_placeholders($names)
{
    $names = ws_bulk_pictures_names($names);
    $tiles = pg_product_pictures_read($names)['tiles'];

    return array_values(array_filter($names, function ($name) use ($tiles) {
        return isset($tiles[ws_bulk_pictures_key($name)]);
    }));
}

/**
 * The pictures a product has once a row is written. Pure.
 *
 * @param string[] $has          its pictures now, the main one first
 * @param string[] $new          the row's
 * @param string   $mode         add | replace
 * @param string[] $placeholders the names that are placeholder tiles
 * @return string[]
 */
function ws_bulk_pictures_after($has, $new, $mode, $placeholders = array())
{
    return ws_bulk_pictures_names(($mode === 'replace') ? $new : array_merge(ws_bulk_pictures_less($has, $placeholders), (array) $new));
}

/**
 * What a row of the card says: how many pictures, their names, and what
 * becomes of the ones the product has. Pure but for lang().
 *
 * @param string[] $has
 * @param string[] $new
 * @param string   $mode
 * @param string[] $placeholders
 * @return string
 */
function ws_bulk_pictures_text($has, $new, $mode, $placeholders = array())
{
    $new = array_values((array) $new);
    $count = count($new);
    $names = implode(', ', array_slice($new, 0, WS_BULK_PICTURES_SHOWN));
    $text = (($count === 1) ? lang('1 picture') : lang(array('string' => '{var:1} pictures', 'vars' => $count))) . ': ' . $names;

    if ($count > WS_BULK_PICTURES_SHOWN) {
        $text .= ', ' . (($count === WS_BULK_PICTURES_SHOWN + 1) ? lang('1 more') : lang(array('string' => '{var:1} more', 'vars' => $count - WS_BULK_PICTURES_SHOWN)));
    }

    $kept = count(ws_bulk_pictures_less($has, $placeholders));
    $tiles = count((array) $has) - $kept;

    // Nothing is added: the row takes the placeholder off alone.
    if (($mode === 'add') && ($tiles > 0) && !ws_bulk_pictures_less($new, $has)) {
        $kept = 0;
    }

    if ($kept > 0) {
        if ($mode === 'replace') {
            $text .= ' · ' . (($kept === 1) ? lang('in place of the 1 it has') : lang(array('string' => 'in place of the {var:1} it has', 'vars' => $kept)));
        } else {
            $text .= ' · ' . (($kept === 1) ? lang('added after the 1 it has') : lang(array('string' => 'added after the {var:1} it has', 'vars' => $kept)));
        }
    } elseif ($tiles > 0) {
        $text .= ' · ' . lang('in place of its placeholder');
    }

    return $text;
}

/**
 * The card's title. Pure but for lang().
 *
 * @param string $mode  add | replace | texts
 * @param int    $count
 * @return string
 */
function ws_bulk_pictures_summary($mode, $count)
{
    if ($mode === 'texts') {
        return lang(array('string' => 'Alt texts of product pictures (products: {var:1})', 'vars' => (int) $count));
    }

    return ($mode === 'replace')
        ? lang(array('string' => 'Product pictures (products: {var:1}), in place of the ones they have', 'vars' => (int) $count))
        : lang(array('string' => 'Product pictures (products: {var:1}), added to the ones they have', 'vars' => (int) $count));
}

/**
 * Reads the rows of a proposal with no database: each names a product by id
 * or sku and gives at least one file, and no product stands twice. Pure but
 * for lang().
 *
 * @param mixed  $rows
 * @param array  $limit the pictures field's [at most, longest]
 * @param string $base  the site's address, ending in a slash
 * @return array ok, error, rows (each id, sku, images)
 */
function ws_bulk_pictures_rows($rows, $limit, $base = '')
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'rows' => array());
    };

    if (!is_array($rows) || empty($rows) || (array_values($rows) !== $rows)) {
        return $fail(lang('rows is a list of objects of {id, images}, one for each product.'));
    }

    if (count($rows) > WS_BULK_PICTURES_MAX) {
        return $fail(lang(array('string' => 'One card gives pictures to at most {var:1} products; propose the rest on another card.', 'vars' => WS_BULK_PICTURES_MAX)));
    }

    $out = array();
    $seen = array();

    foreach ($rows as $index => $row) {
        $where = 'rows[' . (int) $index . ']: ';
        $id = is_array($row) && is_scalar($row['id'] ?? null) ? (int) $row['id'] : 0;
        $sku = is_array($row) && is_scalar($row['sku'] ?? null) ? trim((string) $row['sku']) : '';

        if (($id <= 0) && ($sku === '')) {
            return $fail($where . lang('each row names its product by id or sku.'));
        }

        $images = ws_pr_images_value($row['images'] ?? null, $limit, $base);

        if (empty($images)) {
            return $fail($where . lang(array('string' => 'images is a list of file names, at least one and at most {var:1}.', 'vars' => (int) $limit[0])));
        }

        $key = ($id > 0) ? '#' . $id : mb_strtolower($sku, 'UTF-8');

        if (isset($seen[$key])) {
            return $fail($where . lang(array('string' => 'This product is already on row {var:1}: give all its pictures in one row.', 'vars' => $seen[$key])));
        }

        $seen[$key] = (int) $index;
        $out[] = array('id' => $id, 'sku' => $sku, 'images' => $images);
    }

    return array('ok' => true, 'error' => '', 'rows' => $out);
}

/**
 * The product a row names.
 *
 * @param array $row id, sku
 * @return array ok, error, record
 */
function ws_bulk_pictures_product($row)
{
    $id = (int) $row['id'];

    if ($id <= 0) {
        $live = waf_table_has_column('products', 'recycled') ? " AND recycled = '0'" : '';
        $ids = (array) db_values("SELECT id FROM products WHERE name = '" . e($row['sku']) . "'" . $live . " LIMIT 2");

        if (count($ids) > 1) {
            return array('ok' => false, 'error' => lang(array('string' => 'More than one product has the Product ID / SKU {var:1}; name it by id.', 'vars' => $row['sku'])), 'record' => null);
        }

        $id = (int) ($ids[0] ?? 0);
    }

    $record = ws_change_record('product', $id);

    return is_array($record)
        ? array('ok' => true, 'error' => '', 'record' => $record)
        : array('ok' => false, 'error' => lang(array('string' => 'There is no product {var:1}.', 'vars' => ($row['sku'] !== '') ? $row['sku'] : '#' . (int) $row['id'])), 'record' => null);
}

/**
 * Why a row cannot be written on this product for this person, '' when it
 * can. Only the row's own files are asked of the picker: a picture the
 * product has already may lie in a folder closed to them.
 *
 * @param array    $viewer
 * @param array    $record
 * @param string[] $new
 * @param string[] $after ws_bulk_pictures_after()
 * @return string
 */
function ws_bulk_pictures_refusal($viewer, $record, $new, $after)
{
    $check = ws_change_check($viewer, 'product', 'update', $record, array('images' => array_values($new)));

    if ($check !== '') {
        return $check;
    }

    $most = (int) ws_change_types()['product']['fields']['images'][1][0];

    return (count($after) > $most)
        ? lang(array('string' => 'The product would have {var:1} pictures; it takes at most {var:2}.', 'vars' => array(count($after), $most)))
        : '';
}

/**
 * The rule of a card before its rows are on it. Pure.
 *
 * @param string $field
 * @param string $operation
 * @param string $value
 * @return array
 */
function ws_bulk_pictures_spec($field, $operation, $value)
{
    return array(
        'type'        => 'product',
        'action'      => 'update',
        'scope'       => 'values',
        'group_id'    => 0,
        'search'      => '',
        'ids'         => array(),
        'only_empty'  => '',
        'field'       => $field,
        'fields'      => array($field),
        'operation'   => $operation,
        'value'       => $value,
        'instruction' => '',
        'values'      => array(),
        'round'       => '',
        // What each product had, and its code, as the card was made.
        'had'         => array(),
        'codes'       => array(),
    );
}

/**
 * Checks a pictures card for the person who will apply it (ws_bulk_input()).
 * What is wrong with the rows is told of several at once, so a long list is
 * put right in one go.
 *
 * @param array $asker
 * @param array $bulk rows, value (add, the default, or replace)
 * @return array ok, error, spec, matched, sample
 */
function ws_bulk_pictures_input($asker, $bulk)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'spec' => null, 'matched' => 0, 'sample' => array());
    };

    $texts = (($bulk['operation'] ?? '') === 'picture_texts');
    $mode = $texts ? 'replace' : strtolower(trim((string) (is_scalar($bulk['value'] ?? '') ? ($bulk['value'] ?? '') : '-')));
    $mode = ($mode === '') ? 'add' : $mode;

    if (!in_array($mode, array('add', 'replace'), true)) {
        return $fail(lang('value is add (after the pictures a product has) or replace (in place of them).'));
    }

    ws_pr_load();

    if ($texts) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_texts.php');
        $read = ws_pt_bulk_input($asker, $bulk['rows'] ?? null);

        return $read['ok'] ? array('spec' => $read['spec'] + ws_bulk_pictures_spec('image_alts', 'picture_texts', '')) + $read : $read;
    }

    $field = ws_change_types()['product']['fields']['images'];
    $base = defined('URL_SCHEME') && defined('HOSTNAME_SETTING') && defined('PATH') ? URL_SCHEME . HOSTNAME_SETTING . PATH : '';
    $read = ws_bulk_pictures_rows($bulk['rows'] ?? null, $field[1], $base);

    if (!$read['ok']) {
        return $fail($read['error']);
    }

    $spec = ws_bulk_pictures_spec('images', 'pictures', $mode);
    $sample = array();
    $wrong = array();

    foreach ($read['rows'] as $index => $row) {
        $found = ws_bulk_pictures_product($row);
        $refusal = $found['error'];

        if ($found['ok']) {
            $record = $found['record'];
            $id = (int) $record['id'];
            $has = (array) $record['__images'];
            $tiles = ws_bulk_pictures_placeholders($has);
            $after = ws_bulk_pictures_after($has, $row['images'], $mode, $tiles);
            $new = ws_bulk_pictures_new($row['images'], $has, $mode, $tiles);
            $refusal = ws_bulk_pictures_refusal($asker, $record, $row['images'], $after);

            if (($refusal === '') && isset($spec['values'][$id])) {
                $refusal = lang('This product is on the card twice: give all its pictures in one row.');
            } elseif (($refusal === '') && ws_bulk_pictures_same($after, $has)) {
                $refusal = lang('The product already has these pictures; leave the row out.');
            }
        }

        if ($refusal !== '') {
            $wrong[] = 'rows[' . (int) $index . ']: ' . $refusal;

            if (count($wrong) >= 5) {
                break;
            }

            continue;
        }

        $spec['values'][$id] = $new;
        $spec['had'][$id] = $has;
        $spec['codes'][$id] = (string) $record['name'];
        $title = trim((string) ($record['short_description'] ?? ''));
        $sample[] = array(
            'label' => ($title === '') ? (string) $record['name'] : $title . ' (' . $record['name'] . ')',
            'from'  => '',
            'to'    => ws_bulk_pictures_text($has, $new, $mode, $tiles),
            'row'   => $id,
        ) + ((($mode === 'replace') && ws_bulk_pictures_less($has, $tiles)) ? array('over' => true) : array());
    }

    if ($wrong) {
        return $fail(implode(' · ', $wrong));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_compare.php');

    return array('ok' => true, 'error' => '', 'spec' => $spec, 'matched' => count($sample), 'sample' => ws_bulk_over_rows_first($sample));
}

/**
 * Writes one row of a pictures card (ws_bulk_step(), under its lock).
 *
 * @param array $viewer
 * @param int   $change_id
 * @param array $spec
 * @param array $state  carried on: done, skipped, failed, errors, lines
 * @param int   $id     the product
 */
function ws_bulk_pictures_write($viewer, $change_id, $spec, &$state, $id)
{
    $new = (array) ($spec['values'][$id] ?? array());
    $where = (string) ($spec['codes'][$id] ?? '#' . (int) $id) . ': ';
    $record = ws_change_record('product', $id);

    if (($record === null) || !empty($record['recycled'])) {
        $state['skipped']++;
        $state['errors'][] = $where . lang('the product was deleted after the card was made.');

        return;
    }

    if (!$new || !ws_change_allowed($viewer, 'product', (int) $id)) {
        $state['skipped']++;

        return;
    }

    if ($spec['operation'] === 'picture_texts') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_texts.php');
        $was = (array) ($spec['had'][$id] ?? array());

        // A text somebody wrote after the card was made is not written over.
        if (ws_pt_now($record['__image_alts'] ?? array(), $was) !== $was) {
            $state['failed']++;
            $state['errors'][] = $where . lang('its alt texts changed after the card was made, so they were kept.');

            return;
        }

        $values = array('image_alts' => $new);
        $refusal = ws_change_check($viewer, 'product', 'update', $record, $values);
    } else {
        $mode = (string) $spec['value'];
        $has = (array) $record['__images'];

        // Pictures put on after the card was made are not taken off unseen.
        if (($mode === 'replace') && ($has !== array_values((array) ($spec['had'][$id] ?? array())))) {
            $state['failed']++;
            $state['errors'][] = $where . lang('its pictures changed after the card was made, so they were kept.');

            return;
        }

        $after = ws_bulk_pictures_after($has, $new, $mode, ws_bulk_pictures_placeholders($has));

        if (ws_bulk_pictures_same($after, $has)) {
            $state['skipped']++;

            return;
        }

        $refusal = ws_bulk_pictures_refusal($viewer, $record, $new, $after);
        $values = array('images' => $after);
    }

    if ($refusal !== '') {
        $state['failed']++;
        $state['errors'][] = $where . $refusal;

        return;
    }

    // The row's place is kept first with its name, as every other bulk write
    // does: a request that dies in it has the row told (ws_bulk_cut_off_told()).
    ws_bulk_save_state($change_id, $state + array('writing' => rtrim($where, ': ')));

    $done = ws_change_write($viewer, 'product', 'update', $record, $values, true);

    if (empty($done['ok'])) {
        $state['failed']++;
        $state['errors'][] = $where . (string) ($done['error'] ?? '');

        return;
    }

    $state['done']++;

    if (count($state['lines']) < 30) {
        $state['lines'][] = '<#product:' . (int) $id . '>';
    }
}

/**
 * The rule and the state of a pictures card without one of its rows, null
 * when the row is not on it or is its last. Pure.
 *
 * @param array $spec
 * @param array $state matched, sample
 * @param int   $id    the product
 * @return array|null spec, state
 */
function ws_bulk_pictures_without($spec, $state, $id)
{
    $id = (int) $id;

    if (!isset($spec['values'][$id]) || (count($spec['values']) < 2)) {
        return null;
    }

    foreach (array('values', 'had', 'codes') as $part) {
        unset($spec[$part][$id]);
    }

    $state['sample'] = array_values(array_filter((array) ($state['sample'] ?? array()), function ($row) use ($id) {
        return (int) ($row['row'] ?? 0) !== $id;
    }));
    $state['matched'] = count($spec['values']);

    return array('spec' => $spec, 'state' => $state);
}

/**
 * Takes a product's row out of a pictures card that waits, or a row out of
 * a card of work (bulk_work.php), for the person who may apply it.
 *
 * @param array $viewer
 * @param int   $change_id
 * @param int   $id        the product, or the row's key
 * @return array ok, error
 */
function ws_bulk_pictures_take_out($viewer, $change_id, $id)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error);
    };
    // The same lock the slices take: two rows taken out at once are both out.
    $lock = 'pg_ws_bulk_' . (int) $change_id;

    if ((int) db_value("SELECT GET_LOCK('" . e($lock) . "', 5)") !== 1) {
        return $fail(lang('An error occurred.'));
    }

    $checked = ws_change_apply_check($viewer, $change_id);
    $change = $checked['change'] ?? null;
    $spec = is_array($change) ? json_decode((string) $change['fields'], true) : null;
    $error = $checked['ok'] ? '' : $checked['error'];

    $work = ws_bulk_work_is($spec);

    if (($error === '') && ((!$work && !ws_bulk_pictures_is($spec)) || ((int) ($change['assist_job_id'] ?? 0) > 0))) {
        $error = lang('Invalid request.');
    }

    if ($error === '') {
        $state = (array) json_decode((string) $change['snapshot'], true);
        $left = $work ? ws_bulk_work_without($spec, $state, $id) : ws_bulk_pictures_without($spec, $state, $id);

        if (($left === null) && $work) {
            $error = in_array((int) $id, ws_bulk_work_open($spec, $state), true) ? lang('This is the only row left; dismiss the card instead.') : lang('This row is no longer waiting.');
        } elseif ($left === null) {
            $error = isset($spec['values'][(int) $id]) ? lang('This is the only product left; dismiss the card instead.') : lang('This product is no longer on the card.');
        } else {
            db_q("UPDATE ws_ai_changes SET fields = ?, snapshot = ? WHERE id = ? AND status = 'pending'", array(
                (string) json_encode($left['spec'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                (string) json_encode($left['state'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                (int) $change['id'],
            ));

            if (mysqli_affected_rows(db::$con) < 1) {
                $error = lang('Somebody has already decided about this proposal.');
            } else {
                ws_message_touch($change['message_id']);
            }
        }
    }

    db_value("SELECT RELEASE_LOCK('" . e($lock) . "')");

    return ($error === '') ? array('ok' => true, 'error' => '') : $fail($error);
}

/**
 * Lays on the cards of ws_changes_map() what a pictures card draws besides
 * a bulk change's: which product each row is, and whether the reader may
 * take rows out.
 *
 * @param array $map message id => entries
 * @return array
 */
function ws_bulk_pictures_entries($map)
{
    $ids = array();

    foreach ((array) $map as $entries) {
        foreach ((array) $entries as $entry) {
            if ((($entry['action'] ?? '') === 'bulk') && (($entry['type'] ?? '') === 'product') && empty($entry['bulk']['create']) && empty($entry['bulk']['delete'])) {
                $ids[] = (int) $entry['id'];
            }
        }
    }

    if (!$ids) {
        return $map;
    }

    $rows = array();

    foreach ((array) db_items("SELECT id, fields, snapshot, assist_job_id FROM ws_ai_changes WHERE id IN (" . implode(',', $ids) . ")") as $row) {
        if (ws_bulk_pictures_is(json_decode((string) $row['fields'], true))) {
            $rows[(int) $row['id']] = array('sample' => (array) (json_decode((string) $row['snapshot'], true)['sample'] ?? array()), 'job' => (int) ($row['assist_job_id'] ?? 0));
        }
    }

    foreach ($map as $key => $entries) {
        foreach ((array) $entries as $index => $entry) {
            if (isset($rows[(int) ($entry['id'] ?? 0)])) {
                $map[$key][$index] = ws_bulk_pictures_entry($entry, $rows[(int) $entry['id']]['sample'], $rows[(int) $entry['id']]['job'] > 0);
            }
        }
    }

    return $map;
}

/**
 * One card of ws_bulk_pictures_entries(). Pure.
 *
 * @param array   $entry
 * @param array[] $sample the card's rows, in the order of its fields
 * @param bool    $job    proposed by an assistant's job, whose deciders
 *                        approve it as it stands
 * @return array
 */
function ws_bulk_pictures_entry($entry, $sample, $job)
{
    $entry['bulk']['pictures'] = true;
    $entry['bulk']['take_out'] = !$job && !empty($entry['can_apply']) && (count(array_unique(array_column($sample, 'row'))) > 1);
    $before = 0;

    foreach ((array) $entry['fields'] as $index => $field) {
        $row = $sample[$index] ?? array();
        $id = (int) ($row['row'] ?? 0);

        if (isset($row['file'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_picture_texts.php');
            $entry['fields'][$index] = ws_pt_row($field['label'], $row['file'], $row['from'], $row['to'], (int) $row['shared']) + $field;
        }

        // A product with several rows is taken out by its first.
        $entry['fields'][$index]['row'] = ($id !== $before) ? $id : 0;
        $before = $id;
    }

    return $entry;
}

/**
 * What the model is told of this operation. Pure.
 *
 * @return string
 */
function ws_bulk_pictures_guide()
{
    return 'To give many products their pictures at once, call propose_bulk_change once with type product, action update, operation pictures and rows: a JSON list of at most ' . WS_BULK_PICTURES_MAX . ' objects {"id": the product\'s id (or "sku"), "images": file names, the main picture first}, one row a product; value add (after the pictures a product has; a placeholder tile gives way) or replace (in place of them). '
        . 'The files must be on the site already. The person may take rows out before applying. '
        . 'To give the pictures of several products alternative texts, call it once with operation picture_texts and rows of {"id" (or "sku"), "image_alts": as the product kind takes it}. ';
}
