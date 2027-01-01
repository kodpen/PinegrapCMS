<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the alt texts of a product's pictures in a change: the field
 * image_alts of the product kind (changes.php), an object of file name =>
 * text that names only the pictures whose text changes. It is written by the
 * pictures' own writer (pg_product_images_write()), so a text is one line of
 * at most 255 characters and the file's own Description is never touched. The
 * card has a row for each picture; many products go on one card of the bulk
 * change (bulk_pictures.php), with the operation "picture_texts".
 *
 * Loaded by what calls it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures_write.php');

/**
 * The most pictures one card of many products gives texts.
 */
define('WS_PICTURE_TEXTS_MAX', 200);

/**
 * Texts as a change gives them: an object of file name => text, an address
 * of this site read as its file name, null or '' for none. Pure.
 *
 * @param mixed  $value
 * @param array  $limit [at most, longest]
 * @param string $base  the site's address, ending in a slash
 * @return string[]|null null for another kind, a text over the limit or a
 *                       picture named twice
 */
function ws_pt_value($value, $limit, $base = '')
{
    if (!is_array($value) || empty($value) || (count($value) > (int) $limit[0])) {
        return null;
    }

    $texts = array();

    foreach ($value as $name => $text) {
        $name = trim((string) $name);

        if (($base !== '') && (strpos($name, $base) === 0)) {
            $name = trim(rawurldecode(substr($name, strlen($base))));
        }

        if (($name === '') || is_numeric($name) || (($text !== null) && !is_string($text))) {
            return null;
        }

        $clean = pg_product_picture_alt_text($text);

        // Told, not cut: the card would show half a sentence.
        if ((mb_strlen(trim((string) $text), 'UTF-8') > (int) $limit[1]) && (mb_strlen($clean, 'UTF-8') >= (int) $limit[1])) {
            return null;
        }

        if (isset($texts[$name])) {
            return null;
        }

        $texts[$name] = $clean;
    }

    return $texts;
}

/**
 * Every picture of a product with its text, '' for one that has none. Pure.
 *
 * @param string[] $images the product's pictures, the main one first
 * @param array    $alts   pg_product_picture_key() => text, as stored
 * @return string[] file name => text
 */
function ws_pt_record($images, $alts)
{
    $texts = array();

    foreach ((array) $images as $name) {
        $texts[(string) $name] = (string) ($alts[pg_product_picture_key($name)] ?? '');
    }

    return $texts;
}

/**
 * What a change names: the pictures whose text differs, as it is and as it
 * will be, by the name the product holds. A picture the product does not have
 * stays, for ws_pt_refusal(). Pure.
 *
 * @param string[] $from ws_pt_record()
 * @param string[] $to   ws_pt_value()
 * @return array from, to
 */
function ws_pt_pair($from, $to)
{
    $held = array();
    $pair = array('from' => array(), 'to' => array());

    foreach (array_keys((array) $from) as $name) {
        $held[pg_product_picture_key($name)] = $name;
    }

    foreach ((array) $to as $name => $text) {
        $name = $held[pg_product_picture_key($name)] ?? $name;

        if (!isset($from[$name]) || ((string) $from[$name] !== (string) $text)) {
            $pair['from'][$name] = (string) ($from[$name] ?? '');
            $pair['to'][$name] = (string) $text;
        }
    }

    return $pair;
}

/**
 * The texts now of the pictures a change was made against: another picture's
 * leaves it standing. Pure.
 *
 * @param string[] $now ws_pt_record()
 * @param string[] $was
 * @return string[]
 */
function ws_pt_now($now, $was)
{
    $named = array();

    foreach (array_keys((array) $was) as $name) {
        $named[$name] = (string) ($now[$name] ?? '');
    }

    return $named;
}

/**
 * Why these texts cannot be written, or ''. A picture that comes with the
 * same change is the product's too. Pure but for lang().
 *
 * @param string[] $texts  file name => text
 * @param string[] $images the pictures the product has and the ones it gets
 * @return string
 */
function ws_pt_refusal($texts, $images)
{
    $keys = array_flip(array_map('pg_product_picture_key', (array) $images));

    foreach (array_keys((array) $texts) as $name) {
        if (!isset($keys[pg_product_picture_key($name)])) {
            return lang(array('string' => '{var:1} is not a picture of this product.', 'vars' => (string) $name));
        }
    }

    return '';
}

/**
 * The texts under the names the pictures are written with: a picture drawn in
 * a talk is kept as a public copy of another name. Pure.
 *
 * @param string[] $texts
 * @param string[] $asked   the change's pictures
 * @param string[] $written the same pictures as they are written
 * @return string[]
 */
function ws_pt_renamed($texts, $asked, $written)
{
    $written = array_combine($asked, $written);
    $out = array();

    foreach ((array) $texts as $name => $text) {
        $out[$written[$name] ?? $name] = $text;
    }

    return $out;
}

/**
 * How many other products show each picture. Their texts are their own, so a
 * change never reaches them; the card says it. One read for all of them, as
 * no index holds a picture's name.
 *
 * @param string[] $names
 * @param string[] $held  the ones that are the product's own already
 * @return int[] file name => products, those shown elsewhere alone
 */
function ws_pt_shared($names, $held)
{
    $names = array_values(array_unique(array_map('strval', (array) $names)));
    $list = "('" . implode("', '", array_map('e', $names)) . "')";
    $bin = waf_table_has_column('products', 'recycled');
    $shown = array();

    foreach ($names ? (array) db_items("SELECT file_name, COUNT(DISTINCT product) AS products FROM (
            SELECT id AS product, image_name AS file_name FROM products WHERE image_name IN " . $list . ($bin ? " AND recycled = '0'" : '') . "
            UNION ALL SELECT product, file_name FROM products_images_xref
            WHERE file_name IN " . $list . ($bin ? " AND product NOT IN (SELECT id FROM products WHERE recycled = '1')" : '') . "
        ) AS shown GROUP BY file_name") : array() as $row) {
        $shown[pg_product_picture_key($row['file_name'])] = (int) $row['products'];
    }

    $out = array();

    foreach ($names as $name) {
        $others = ($shown[pg_product_picture_key($name)] ?? 0) - (in_array($name, (array) $held, true) ? 1 : 0);

        if ($others > 0) {
            $out[$name] = $others;
        }
    }

    return $out;
}

/**
 * One picture of a card: its name, its text as it is and as it will be, and
 * how many other products show it.
 *
 * @param string   $label
 * @param string   $name
 * @param string   $from
 * @param string   $to
 * @param int      $shared
 * @return array label, from, to, picture, about
 */
function ws_pt_row($label, $name, $from, $to, $shared = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_picture.php');

    return array(
        'label'   => $label,
        'from'    => (string) $from,
        'to'      => ((string) $to !== '') ? (string) $to : lang('No alt text'),
        'picture' => array('name' => (string) $name, 'url' => ws_cp_thumb($name)),
        'about'   => ($shared > 0) ? (($shared === 1) ? lang('1 other product shows this picture and keeps its own text.')
            : lang(array('string' => '{var:1} other products show this picture and keep their own texts.', 'vars' => $shared))) : '',
    );
}

/**
 * The rows of a single product's card.
 *
 * @param array  $item   name, from, to; shared (ws_pt_shared())
 * @param string $action
 * @return array[]
 */
function ws_pt_rows($item, $action)
{
    $rows = array();

    // A product that goes takes its texts along: the card lists its pictures.
    foreach (($action === 'delete') ? array() : (array) ($item['to'] ?? array()) as $name => $text) {
        $rows[] = array('name' => (string) $item['name'], 'html' => '')
            + ws_pt_row(lang(array('string' => 'Alt text of {var:1}', 'vars' => (string) $name)), $name, $item['from'][$name] ?? '', $text, (int) ($item['shared'][$name] ?? 0));
    }

    return $rows;
}

/**
 * The texts in a line of words, for a list that draws no rows. Pure but for
 * lang().
 *
 * @param string[] $texts
 * @return string[] a part for each picture
 */
function ws_pt_show($texts)
{
    $parts = array();

    foreach ((array) $texts as $name => $text) {
        $parts[] = $name . ': ' . (((string) $text !== '') ? $text : lang('No alt text'));
    }

    return $parts;
}

/**
 * Checks a card of texts for many products (ws_bulk_pictures_input()): each
 * row names a product and its texts. A text a product has already is left
 * out; what is wrong is told of several rows at once.
 *
 * @param array $asker
 * @param mixed $rows  {id or sku, image_alts}
 * @return array ok, error, spec, matched, sample
 */
function ws_pt_bulk_input($asker, $rows)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'spec' => null, 'matched' => 0, 'sample' => array());
    };
    $field = ws_change_types()['product']['fields']['image_alts'] ?? null;

    if ($field === null) {
        return $fail(lang('The alt texts of pictures need the database update of this version first.'));
    }

    if (!is_array($rows) || empty($rows) || (array_values($rows) !== $rows)) {
        return $fail(lang('rows is a list of objects of {id, image_alts}, one for each product.'));
    }

    $spec = array('values' => array(), 'had' => array(), 'codes' => array());
    $sample = array();
    $wrong = array();

    foreach ($rows as $index => $row) {
        $row = is_array($row) ? $row : array();
        $found = ws_bulk_pictures_product(array(
            'id'  => is_scalar($row['id'] ?? null) ? (int) $row['id'] : 0,
            'sku' => is_scalar($row['sku'] ?? null) ? trim((string) $row['sku']) : '',
        ));
        $refusal = $found['error'];
        $texts = ws_change_value($field, $row['image_alts'] ?? null);

        if ($found['ok'] && ($texts === null)) {
            $refusal = ws_change_value_refusal($field, $row['image_alts'] ?? null, $field[2]);
        } elseif ($found['ok']) {
            $record = $found['record'];
            $id = (int) $record['id'];
            $refusal = isset($spec['values'][$id]) ? lang('This product is on the card twice: give all its texts in one row.')
                : ws_change_check($asker, 'product', 'update', $record, array('image_alts' => $texts));
        }

        if ($refusal !== '') {
            $wrong[] = 'rows[' . (int) $index . ']: ' . $refusal;

            if (count($wrong) >= 5) {
                break;
            }

            continue;
        }

        $pair = ws_pt_pair($record['__image_alts'], $texts);

        if (!$pair['to']) {
            continue;
        }

        $spec['values'][$id] = $pair['to'];
        $spec['had'][$id] = $pair['from'];
        $spec['codes'][$id] = (string) $record['name'];
        $title = trim((string) ($record['short_description'] ?? ''));

        foreach ($pair['to'] as $name => $text) {
            $sample[] = array(
                'label'  => (($title === '') ? (string) $record['name'] : $title . ' (' . $record['name'] . ')') . ' · ' . $name,
                'from'   => $pair['from'][$name],
                'to'     => $text,
                'row'    => $id,
                'file'   => (string) $name,
            ) + (((string) $pair['from'][$name] !== '') ? array('over' => true) : array());
        }

        if ((count($sample) > WS_PICTURE_TEXTS_MAX) || (count($spec['values']) > WS_BULK_PICTURES_MAX)) {
            return $fail(lang(array('string' => 'One card gives texts to at most {var:1} pictures of {var:2} products; propose the rest on another card.', 'vars' => array(WS_PICTURE_TEXTS_MAX, WS_BULK_PICTURES_MAX))));
        }
    }

    if ($wrong) {
        return $fail(implode(' · ', $wrong));
    }

    if (!$sample) {
        return $fail(lang('Nothing in it differs from what the record holds now.'));
    }

    // Every picture on the card is one of its product's own.
    $files = array_column($sample, 'file');
    $shared = ws_pt_shared($files, $files);

    foreach ($sample as $index => $row) {
        $sample[$index]['shared'] = (int) ($shared[$row['file']] ?? 0);
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk_compare.php');

    return array('ok' => true, 'error' => '', 'spec' => $spec, 'matched' => count($spec['values']), 'sample' => ws_bulk_over_rows_first($sample));
}
