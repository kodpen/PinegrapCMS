<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Product pictures given as an address on another site, by Import Products or
 * the Site API: kept on a waiting list, fetched into Files by the general job
 * through pg_import_media_fetch(), put where the address stood.
 *
 * The waiting list is one config_text row a product, product_pictures_<id>:
 *   user  who asked (files.user of what is fetched)
 *   since when it was asked
 *   was   the product's pictures as the list left them, the main one first
 *   list  the pictures asked for in their order, each array('name' => file)
 *         or array('url', 'state' waiting|failed, 'tries', 'next', 'reason',
 *         'at'). With 'copy' => 1 the address is one the product holds itself
 *         (product_picture_copy.php): it has no place in the order, its file
 *         takes the place of the address wherever the product shows it.
 * The row goes when nothing in it waits or failed. Which file an address
 * became is an import_items row of import 0, so one address is one file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');
require_once(PG_FUNCTIONS_DIR . '/includes/import/media.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_parts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures.php');

// The waiting list's rows in config_text, before the product's id.
define('PG_PRODUCT_PICTURE_ROW', 'product_pictures_');

// How often an address that gave no answer, or a busy one, is asked.
define('PG_PRODUCT_PICTURE_TRIES', 3);

// An address nobody could ask for so long (its site gave no answer to the
// others) stops waiting.
define('PG_PRODUCT_PICTURE_WAIT_DAYS', 2);

// How long a failed one is named.
define('PG_PRODUCT_PICTURE_FAILED_DAYS', 30);

// The sites that gave no answer lately, kept from one run to the next.
define('PG_PRODUCT_PICTURE_QUIET_ROW', 'product_picture_quiet_sites');

// 50 addresses of one product stay under the 65,535 bytes of a row.
define('PG_PRODUCT_PICTURE_ADDRESS_MAX', 900);
define('PG_PRODUCT_PICTURE_REASON_MAX', 200);

/**
 * Can this site fetch pictures: cURL, and the tables the list is kept in.
 *
 * @return bool
 */
function pg_product_picture_fetch_ready()
{
    return function_exists('curl_init') && pg_schema_has('config_text') && pg_import_ready();
}

/**
 * The address a picture on another site is asked by: https, encoded, '' when
 * it is none or longer than the list keeps. Pure.
 *
 * @param mixed $address
 * @return string
 */
function pg_product_picture_fetch_address($address)
{
    $url = pg_import_media_normal(pg_product_picture_outside($address));

    return (strlen($url) <= PG_PRODUCT_PICTURE_ADDRESS_MAX) ? $url : '';
}

/**
 * The files addresses became, where the file is still in the File Manager.
 *
 * @param string[] $urls pg_product_picture_fetch_address()
 * @return array address => file name
 */
function pg_product_pictures_fetched($urls)
{
    $keys = array();
    $names = array();

    foreach ((array) $urls as $url) {
        $keys[pg_import_media_key($url)] = (string) $url;
    }

    foreach (array_chunk(array_keys($keys), 200) as $chunk) {
        foreach ((array) db_items("SELECT import_items.source_key, files.name FROM import_items
            INNER JOIN files ON files.id = import_items.item_id
            WHERE (import_items.import_id = '0') AND (import_items.kind = 'file')
                AND (import_items.source_key IN ('" . implode("','", array_map('e', $chunk)) . "'))
                AND " . pg_product_picture_here_sql()) as $row) {
            $names[$keys[$row['source_key']]] = (string) $row['name'];
        }
    }

    return $names;
}

/**
 * A waiting list for the pictures a product is given, null when none of them
 * has to be fetched. An address that waits already keeps its tries, and the
 * copy of an address the product still holds goes on waiting. Pure.
 *
 * @param array    $slots each a file name, or array('url' => address)
 * @param string[] $was   the product's pictures now
 * @param array|null $old the product's list before
 * @param int      $user_id
 * @param int      $now
 * @return array|null
 */
function pg_product_picture_fetch_plan($slots, $was, $old, $user_id, $now)
{
    $waiting = array();
    $copies = array();
    $held = array_map('pg_product_picture_fetch_address', (array) $was);

    foreach ((array) ($old['list'] ?? array()) as $slot) {
        if (($slot['state'] ?? '') !== 'waiting') {
            continue;
        }

        if (empty($slot['copy'])) {
            $waiting[$slot['url']] = $slot;
        } elseif (in_array($slot['url'], $held, true)) {
            $copies[] = $slot;
        }
    }

    $list = array();
    $any = false;
    $kept = 0;

    foreach ((array) $slots as $slot) {
        if (!is_array($slot)) {
            $list[] = array('name' => (string) $slot);
            continue;
        }

        $url = (string) $slot['url'];

        if (in_array($url, array_column($list, 'url'), true)) {
            continue;
        }

        if (isset($waiting[$url])) {
            $kept++;
        }

        $list[] = $waiting[$url] ?? array('url' => $url, 'state' => 'waiting', 'tries' => 0, 'next' => 0);
        $any = true;
    }

    if ($copies) {
        $list = array_merge($list, $copies);
        $kept += count($copies);
        $any = true;
    }

    return $any ? array(
        'user'  => (int) $user_id,
        'since' => $kept ? (int) ($old['since'] ?? $now) : (int) $now,
        'was'   => pg_product_picture_list($was),
        'list'  => $list,
    ) : null;
}

/**
 * Picture names, each once, no empty one. Pure.
 *
 * @param array $names
 * @return string[]
 */
function pg_product_picture_list($names)
{
    return array_values(array_unique(array_filter(array_map('strval', (array) $names), 'strlen')));
}

/**
 * The list after one address was asked: its file's name in its place, tried
 * again later, or failed with the reason. Pure.
 *
 * @param array  $row
 * @param string $url
 * @param array  $answer pg_import_media_fetch(): ok, name, reason, again
 * @param int    $now
 * @return array
 */
function pg_product_picture_fetch_settle($row, $url, $answer, $now)
{
    $copied = false;

    foreach ($row['list'] as $index => $slot) {
        if ((($slot['url'] ?? '') !== $url) || ($slot['state'] !== 'waiting')) {
            continue;
        }

        if (!empty($answer['ok'])) {
            if (!empty($slot['copy'])) {
                unset($row['list'][$index]);
                $copied = true;
            } else {
                $row['list'][$index] = array('name' => (string) $answer['name']);
            }

            continue;
        }

        $slot['tries'] = (int) $slot['tries'] + 1;
        $slot['reason'] = mb_strcut((string) $answer['reason'], 0, PG_PRODUCT_PICTURE_REASON_MAX, 'UTF-8');

        if (!empty($answer['again']) && ($slot['tries'] < PG_PRODUCT_PICTURE_TRIES)) {
            // Ten minutes, then an hour.
            $slot['next'] = $now + (($slot['tries'] === 1) ? 600 : 3600);
        } else {
            $slot['state'] = 'failed';
            $slot['at'] = (int) $now;
        }

        $row['list'][$index] = $slot;
    }

    if ($copied) {
        // The order asked for named the address: it names the file now.
        foreach ($row['list'] as $index => $slot) {
            if (isset($slot['name'])) {
                $row['list'][$index]['name'] = pg_product_picture_fetch_swap(array($slot['name']), $url, $answer['name'])[0];
            }
        }

        $row['list'] = array_values($row['list']);
    }

    return $row;
}

/**
 * Pictures with one address of another site replaced by its file, however
 * the address was written (http, https or neither). Pure.
 *
 * @param string[] $names
 * @param string   $url  pg_product_picture_fetch_address()
 * @param string   $file
 * @return string[]
 */
function pg_product_picture_fetch_swap($names, $url, $file)
{
    return array_map(function ($name) use ($url, $file) {
        return (pg_product_picture_fetch_address($name) === $url) ? (string) $file : $name;
    }, $names);
}

/**
 * The pictures a product gets once an address was fetched: its file in the
 * place the address had in the order asked for, in the place of the address
 * the product shows, or both. Pure.
 *
 * @param array    $row     before the answer, 'was' as the list left them
 * @param array    $settled pg_product_picture_fetch_settle()
 * @param string[] $current the product's pictures now
 * @param string   $url
 * @param string   $name
 * @return string[]
 */
function pg_product_picture_fetch_next($row, $settled, $current, $url, $name)
{
    $current = pg_product_picture_list($current);
    $was = array_values((array) $row['was']);
    $asked = false;

    foreach ($row['list'] as $slot) {
        if ((($slot['url'] ?? '') !== $url) || ($slot['state'] !== 'waiting')) {
            continue;
        }

        if (empty($slot['copy'])) {
            $asked = true;
        } else {
            $current = pg_product_picture_list(pg_product_picture_fetch_swap($current, $url, $name));
            $was = pg_product_picture_list(pg_product_picture_fetch_swap($was, $url, $name));
        }
    }

    return $asked ? pg_product_picture_fetch_pictures(array('was' => $was) + $settled, $current, $name) : $current;
}

/**
 * Does something of a list still wait, or has something failed? Pure.
 *
 * @param array  $row
 * @param string $state 'waiting', 'failed' or '' for either
 * @return bool
 */
function pg_product_picture_fetch_has($row, $state = '')
{
    foreach ((array) ($row['list'] ?? array()) as $slot) {
        if (isset($slot['state']) && (($state === '') || ($slot['state'] === $state))) {
            return true;
        }
    }

    return false;
}

/**
 * The pictures a product gets once $name was fetched for it. The order asked
 * for when its pictures are as the list left them; when somebody changed them
 * since, theirs stay and the new one goes behind. Pure.
 *
 * @param array    $row     settled
 * @param string[] $current the product's pictures now
 * @param string   $name
 * @return string[]
 */
function pg_product_picture_fetch_pictures($row, $current, $name)
{
    $current = pg_product_picture_list($current);

    if ($current === array_values((array) $row['was'])) {
        return pg_product_picture_list(array_column($row['list'], 'name'));
    }

    return pg_product_picture_list(array_merge($current, array($name)));
}

/**
 * A stored list, null when the text is none. Pure.
 *
 * @param string $text
 * @return array|null
 */
function pg_product_picture_fetch_read($text)
{
    $row = json_decode((string) $text, true);

    return (is_array($row) && isset($row['list'], $row['was']) && is_array($row['list']) && is_array($row['was'])) ? $row : null;
}

// The text a list is stored as.
function pg_product_picture_fetch_text($row)
{
    return (string) json_encode($row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

/**
 * The lists of some products as they are stored.
 *
 * @param int[] $product_ids
 * @return array product id => text
 */
function pg_product_picture_fetch_texts($product_ids)
{
    $texts = array();

    if (!pg_schema_has('config_text')) {
        return $texts;
    }

    foreach (array_chunk(array_unique(array_map('intval', (array) $product_ids)), 200) as $chunk) {
        foreach ((array) db_items("SELECT name, value FROM config_text
            WHERE name IN ('" . PG_PRODUCT_PICTURE_ROW . implode("','" . PG_PRODUCT_PICTURE_ROW, $chunk) . "')") as $row) {
            $texts[(int) substr($row['name'], strlen(PG_PRODUCT_PICTURE_ROW))] = (string) $row['value'];
        }
    }

    return $texts;
}

/**
 * A product's pictures: the main one, then its gallery.
 *
 * @param int $product_id
 * @return string[]
 */
function pg_product_picture_names($product_id)
{
    return pg_product_picture_list(array_merge(
        (array) db_values("SELECT image_name FROM products WHERE id = '" . (int) $product_id . "'"),
        (array) db_values("SELECT file_name FROM products_images_xref WHERE product = '" . (int) $product_id . "'")));
}

/**
 * Puts the pictures a product was given on the waiting list, or takes the
 * product off it when none of them has to be fetched. Called after the
 * product itself was written.
 *
 * @param int   $product_id
 * @param array $slots   each a file name, or array('url' => pg_product_picture_fetch_address())
 * @param int   $user_id
 * @return bool false when the list could not be stored
 */
function pg_product_picture_fetch_queue($product_id, $slots, $user_id)
{
    $product_id = (int) $product_id;
    $name = PG_PRODUCT_PICTURE_ROW . $product_id;
    $texts = pg_product_picture_fetch_texts(array($product_id));
    $old = isset($texts[$product_id]) ? pg_product_picture_fetch_read($texts[$product_id]) : null;
    $row = pg_product_picture_fetch_plan($slots, pg_product_picture_names($product_id), $old, $user_id, time());

    if ($row === null) {
        return !isset($texts[$product_id]) || pg_config_text_save($name, '');
    }

    return pg_config_text_save($name, pg_product_picture_fetch_text($row));
}

/**
 * A copy waits for the pictures its original waits for: what is fetched
 * stands in Files once, for both.
 *
 * @param int $product_id     the product copied
 * @param int $new_product_id its copy, holding the same pictures
 */
function pg_product_pictures_fetch_copy($product_id, $new_product_id)
{
    $texts = pg_product_picture_fetch_texts(array((int) $product_id));

    if (isset($texts[(int) $product_id])) {
        pg_config_text_save(PG_PRODUCT_PICTURE_ROW . (int) $new_product_id, $texts[(int) $product_id]);
    }
}

/**
 * What still waits and what failed of some products' pictures.
 *
 * @param int[] $product_ids
 * @return array product id => array of url, state, reason ('' while none)
 */
function pg_product_pictures_pending($product_ids)
{
    $pending = array();

    foreach (pg_product_picture_fetch_texts($product_ids) as $product_id => $text) {
        $row = pg_product_picture_fetch_read($text);

        foreach ((array) ($row['list'] ?? array()) as $slot) {
            if (isset($slot['state'])) {
                $pending[$product_id][] = array('url' => (string) $slot['url'], 'state' => (string) $slot['state'], 'reason' => (string) ($slot['reason'] ?? ''));
            }
        }
    }

    return $pending;
}

/**
 * One address into Files, or the file it became before.
 *
 * @param string $url
 * @param int    $user_id
 * @return array{ok:bool,id:int,name:string,reason:string,again:bool}
 */
function pg_product_picture_fetch_one($url, $user_id)
{
    $fetched = pg_product_pictures_fetched(array($url));

    if (isset($fetched[$url])) {
        return array('ok' => true, 'id' => 0, 'name' => $fetched[$url], 'reason' => '', 'again' => false);
    }

    // The full address of one of this site's own files, as an import from the
    // same domain left it.
    $own = pg_product_picture_own_name($url, 'https://' . HOSTNAME_SETTING . PATH);

    if ($own !== $url) {
        $file = (string) db_value("SELECT files.name FROM files WHERE (files.name = '" . e($own) . "') AND " . pg_product_picture_here_sql() . ' LIMIT 1');

        if ($file !== '') {
            return array('ok' => true, 'id' => 0, 'name' => $file, 'reason' => '', 'again' => false);
        }
    }

    // The file it became was deleted, or lies in the Recycle Bin: the address
    // is asked again and its new file remembered in place of the old one.
    db("DELETE FROM import_items WHERE import_id = '0' AND kind = 'file' AND source_key = '" . e(pg_import_media_key($url)) . "'");

    return pg_import_media_fetch(
        array('id' => 0, 'user_id' => (int) $user_id, 'mapping' => array('file_folder' => pg_default_upload_folder('product_upload_folder_id'))),
        array(0),
        $url,
        array('images_only' => true, 'exact' => true, 'kinds' => pg_product_picture_kinds()));
}

/**
 * Writes a fetched picture into its product and says the product changed.
 *
 * @param int    $product_id
 * @param array  $row     the list before the answer
 * @param array  $settled the list after it
 * @param string $url
 * @param string $name
 * @return string[] the product's pictures now
 */
function pg_product_picture_fetch_write($product_id, $row, $settled, $url, $name)
{
    $product_id = (int) $product_id;
    $current = pg_product_picture_names($product_id);
    $pictures = pg_product_picture_fetch_next($row, $settled, $current, $url, $name);

    if ($pictures === $current) {
        return $current;
    }

    $audit_before = pg_audit_fetch('products', $product_id);

    // An option of a view bound to the address follows it to the file.
    $moved = array_fill_keys(array_filter($current, function ($picture) use ($url) {
        return pg_product_picture_fetch_address($picture) === $url;
    }), $name);

    pg_product_images_write($product_id, $pictures, 'db', $moved);
    pg_audit_record('update', 'products', $product_id, $audit_before);
    pg_announce('product.updated', array('id' => $product_id, 'name' => (string) ($audit_before['name'] ?? '')));

    return $pictures;
}

/**
 * Stores a list in place of the text it was read as.
 *
 * @param int    $product_id
 * @param string $text the text read
 * @param array  $row
 * @return bool false when somebody else changed it meanwhile
 */
function pg_product_picture_fetch_replace($product_id, $text, $row)
{
    $name = PG_PRODUCT_PICTURE_ROW . (int) $product_id;

    if (pg_product_picture_fetch_has($row)) {
        return pg_config_text_claim($name, $text, pg_product_picture_fetch_text($row));
    }

    db_q("DELETE FROM config_text WHERE (name = ?) AND (value = ?)", array($name, $text));

    return mysqli_affected_rows(db::$con) === 1;
}

/**
 * Asks the waiting addresses of one product.
 *
 * @param int    $product_id
 * @param string $text     its list as read
 * @param float  $deadline microtime(true) no address is asked after
 * @param array  $quiet    pg_product_picture_quiet_note(); updated
 * @return array{fetched:int,failed:int}
 */
function pg_product_picture_fetch_product($product_id, $text, $deadline, &$quiet)
{
    $done = array('fetched' => 0, 'failed' => 0);
    $row = pg_product_picture_fetch_read($text);

    if (($row === null) || ((int) db_value("SELECT COUNT(*) FROM products WHERE id = '" . (int) $product_id . "'") === 0)) {
        pg_config_text_save(PG_PRODUCT_PICTURE_ROW . (int) $product_id, '');

        return $done;
    }

    $asked = array();

    foreach ($row['list'] as $slot) {
        if (microtime(true) >= $deadline) {
            break;
        }

        // An address the list names twice was answered for both.
        if ((($slot['state'] ?? '') !== 'waiting') || ((int) $slot['next'] > time()) || in_array($slot['url'], $asked, true)) {
            continue;
        }

        $asked[] = $slot['url'];
        $host = strtolower((string) parse_url($slot['url'], PHP_URL_HOST));

        if (pg_product_picture_quiet($quiet, $host, time())) {
            // A site that gives no answer does not hold the others up; its
            // addresses wait, for two days.
            if (($row['since'] + (PG_PRODUCT_PICTURE_WAIT_DAYS * 86400)) > time()) {
                continue;
            }

            $answer = array('ok' => false, 'name' => '', 'again' => false,
                'reason' => ($slot['reason'] ?? '') ?: lang(array('string' => 'The file could not be fetched: {var:1}', 'vars' => array(lang('no answer')))));
        } else {
            $answer = pg_product_picture_fetch_one($slot['url'], $row['user']);
            $quiet = pg_product_picture_quiet_note($quiet, $host, empty($answer['ok']) && !empty($answer['again']), time());
        }

        // The product may have been given other pictures while the address was
        // asked: its list is read again, and the answer goes only where the
        // address still waits.
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $settled = pg_product_picture_fetch_settle($row, $slot['url'], $answer, time());

            if ($settled === $row) {
                break;
            }

            if (!empty($answer['ok'])) {
                $current = pg_product_picture_names($product_id);
                $as_left = ($current === array_values($row['was']));

                if ($as_left) {
                    $settled['was'] = pg_product_picture_fetch_next($row, $settled, $current, $slot['url'], $answer['name']);
                }
            }

            if (pg_product_picture_fetch_replace($product_id, $text, $settled)) {
                if (!empty($answer['ok'])) {
                    pg_product_picture_fetch_write($product_id, $row, $settled, $slot['url'], $answer['name']);
                    $done['fetched']++;
                } elseif (!pg_product_picture_waits($settled, $slot['url'])) {
                    $done['failed']++;
                }

                $row = $settled;
                $text = pg_product_picture_fetch_text($row);
                break;
            }

            $texts = pg_product_picture_fetch_texts(array($product_id));
            $text = $texts[(int) $product_id] ?? '';
            $row = pg_product_picture_fetch_read($text);

            if ($row === null) {
                return $done;
            }
        }
    }

    return $done;
}

/**
 * Is a site left alone for now: its last three addresses gave no answer. Ten
 * minutes later one of them is asked again. Pure.
 *
 * @param array  $quiet host => array(how many in a row, left alone until)
 * @param string $host
 * @param int    $now
 * @return bool
 */
function pg_product_picture_quiet($quiet, $host, $now)
{
    return isset($quiet[$host]) && ($quiet[$host][0] >= 3) && ($quiet[$host][1] > $now);
}

/**
 * Notes whether a site answered. Pure.
 *
 * @param array  $quiet
 * @param string $host
 * @param bool   $no_answer
 * @param int    $now
 * @return array
 */
function pg_product_picture_quiet_note($quiet, $host, $no_answer, $now)
{
    if ($no_answer) {
        $quiet[$host] = array(min(3, ($quiet[$host][0] ?? 0) + 1), $now + 600);
    } else {
        unset($quiet[$host]);
    }

    return $quiet;
}

// Whether an address of a list still waits. Pure.
function pg_product_picture_waits($row, $url)
{
    foreach ($row['list'] as $slot) {
        if ((($slot['url'] ?? '') === $url) && ($slot['state'] === 'waiting')) {
            return true;
        }
    }

    return false;
}

/**
 * Fetches waiting pictures for some seconds: the general job's part, and the
 * first portion right after an import. One run at a time.
 *
 * @param int        $budget seconds; the address asked last may take longer
 * @param int[]|null $product_ids only these products
 * @return array{fetched:int,failed:int}
 */
function pg_product_pictures_fetch_run($budget, $product_ids = null)
{
    $done = array('fetched' => 0, 'failed' => 0);

    if (($budget <= 0) || !pg_product_picture_fetch_ready()) {
        return $done;
    }

    $deadline = microtime(true) + $budget;
    $lock = "CONCAT('pg_product_pictures_', MD5(DATABASE()))";

    // The fetched bytes pass through one temporary file, and two runs asking
    // one address would store it twice.
    if ((int) db_value("SELECT GET_LOCK(" . $lock . ", 0)") !== 1) {
        return $done;
    }

    $quiet_before = pg_product_picture_quiet_read(pg_config_text(PG_PRODUCT_PICTURE_QUIET_ROW), time());
    $quiet = $quiet_before;
    $after = '';

    while (microtime(true) < $deadline) {
        if ($product_ids !== null) {
            $texts = pg_product_picture_fetch_texts(array_splice($product_ids, 0, 100));
            $more = (bool) $product_ids;
        } else {
            $texts = array();

            foreach ((array) db_items("SELECT name, value FROM config_text
                WHERE (name LIKE '" . e(escape_like(PG_PRODUCT_PICTURE_ROW)) . "%') AND (name > '" . e($after) . "')
                ORDER BY name LIMIT 100") as $item) {
                $after = (string) $item['name'];
                $texts[(int) substr($after, strlen(PG_PRODUCT_PICTURE_ROW))] = (string) $item['value'];
            }

            $more = (bool) $texts;
        }

        foreach ($texts as $product_id => $text) {
            if (microtime(true) >= $deadline) {
                break;
            }

            if (!pg_product_picture_fetch_has(pg_product_picture_fetch_read($text), 'waiting')) {
                pg_product_picture_fetch_forget($product_id, $text);
                continue;
            }

            foreach (pg_product_picture_fetch_product($product_id, $text, $deadline, $quiet) as $what => $count) {
                $done[$what] += $count;
            }
        }

        if (!$more) {
            break;
        }
    }

    if ($quiet !== $quiet_before) {
        pg_config_text_save(PG_PRODUCT_PICTURE_QUIET_ROW, $quiet ? (string) json_encode(array_slice($quiet, -200, null, true)) : '');
    }

    db_value("SELECT RELEASE_LOCK(" . $lock . ")");

    return $done;
}

// The sites noted by an earlier run, without the ones of over a day ago. Pure.
function pg_product_picture_quiet_read($text, $now)
{
    $quiet = json_decode((string) $text, true);

    return array_filter(is_array($quiet) ? $quiet : array(), function ($note) use ($now) {
        return is_array($note) && isset($note[0], $note[1]) && ($note[1] > ($now - 86400));
    });
}

// Drops a list in which nothing waits once its failures are old, or its
// product is gone.
function pg_product_picture_fetch_forget($product_id, $text)
{
    $row = pg_product_picture_fetch_read($text);
    $last = $row ? (int) max(array_merge(array(0), array_column($row['list'], 'at'))) : 0;

    if (($last < (time() - (PG_PRODUCT_PICTURE_FAILED_DAYS * 86400)))
        || ((int) db_value("SELECT COUNT(*) FROM products WHERE id = '" . (int) $product_id . "'") === 0)) {
        db_q("DELETE FROM config_text WHERE (name = ?) AND (value = ?)", array(PG_PRODUCT_PICTURE_ROW . (int) $product_id, $text));
    }
}

/**
 * The failed pictures of the shop asked again, or no longer named.
 *
 * @param bool $again
 */
function pg_product_pictures_failed_answer($again)
{
    foreach ((array) db_items(pg_product_pictures_state_sql('name, value', 'failed')) as $item) {
        $row = pg_product_picture_fetch_read($item['value']);

        if ($row === null) {
            continue;
        }

        foreach ($row['list'] as $index => $slot) {
            if (($slot['state'] ?? '') !== 'failed') {
                continue;
            }

            if ($again) {
                $row['list'][$index] = array('url' => $slot['url'], 'state' => 'waiting', 'tries' => 0, 'next' => 0) + array_intersect_key($slot, array('copy' => 1));
                $row['since'] = time();
            } else {
                unset($row['list'][$index]);
            }
        }

        $row['list'] = array_values($row['list']);
        pg_product_picture_fetch_replace((int) substr($item['name'], strlen(PG_PRODUCT_PICTURE_ROW)), $item['value'], $row);
    }
}

// The lists with a picture in a state, as SQL.
function pg_product_pictures_state_sql($columns, $state)
{
    return "SELECT " . $columns . " FROM config_text
        WHERE (name LIKE '" . e(escape_like(PG_PRODUCT_PICTURE_ROW)) . "%') AND (value LIKE '%\"state\":\"" . e($state) . "\"%')";
}

/**
 * What the products list says about pictures being fetched, and the ones that
 * failed, each with its product and the reason.
 *
 * @return string HTML, '' when nothing waits or failed
 */
function pg_product_pictures_fetch_notice()
{
    if (!pg_schema_has('config_text')) {
        return '';
    }

    $output = '';
    $waiting = (int) db_value(pg_product_pictures_state_sql('COUNT(*)', 'waiting'));

    if ($waiting > 0) {
        $output .= liveform::alert_box('software_notice', 'info', '<p class="mb-0">'
            . h(lang(array('string' => 'Pictures of {var:1} product(s) are being fetched from another site into Files. Until then the products show the pictures they have.', 'vars' => array(pg_format_number($waiting, 0)))))
            . '</p>', true);
    }

    $lines = array();
    $failed = (int) db_value(pg_product_pictures_state_sql('COUNT(*)', 'failed'));

    foreach (($failed > 0) ? (array) db_items(pg_product_pictures_state_sql('name, value', 'failed') . ' ORDER BY name LIMIT 50') : array() as $item) {
        $product_id = (int) substr($item['name'], strlen(PG_PRODUCT_PICTURE_ROW));
        $row = pg_product_picture_fetch_read($item['value']);
        $name = (string) db_value("SELECT name FROM products WHERE id = '" . $product_id . "'");

        foreach ((array) ($row['list'] ?? array()) as $slot) {
            if ((($slot['state'] ?? '') === 'failed') && ($name !== '') && (count($lines) < 50)) {
                $lines[] = '<li><a href="edit_product.php?id=' . $product_id . '">' . h($name) . '</a>: <span class="text-break">' . h($slot['url']) . '</span> – ' . h($slot['reason'] ?? '') . '</li>';
            }
        }
    }

    if ($lines) {
        $output .= liveform::alert_box('software_warning', 'warning', '
            <p>' . h(lang('These product pictures could not be fetched into Files:')) . '</p>
            <ul class="mb-3 overflow-auto" style="max-height:12rem">' . implode('', $lines) . (($failed > 50) ? '<li>…</li>' : '') . '</ul>
            <form method="post" action="view_products.php" class="d-flex flex-wrap gap-2">
                ' . get_token_field() . '
                <button type="submit" name="failed_pictures" value="again" class="pg-button">' . h(lang('Try again')) . '</button>
                <button type="submit" name="failed_pictures" value="clear" class="pg-button">' . h(lang('Clear the list')) . '</button>
            </form>', true);
    }

    return $output;
}
