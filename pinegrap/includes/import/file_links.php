<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The links of imported texts to files of the old site: once a run's reader
 * is through, each <a> and <area> of the texts the import made that leads to
 * a file brought in (a PDF, the large view of a picture) is turned to the
 * file here. It waits for the end because a file may stand after the text
 * that links to it, or come with a later export of the same site: an import
 * that fetched files reads the texts of the earlier ones of its kind too.
 *
 * Only what an import made and still lists in import_items is read, so a
 * text written here is never touched. A link to a file that did not come
 * keeps its address.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

if (!function_exists('pg_import_media_normal')) {
    require_once(PG_FUNCTIONS_DIR . '/includes/import/media.php');
}

require_once(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_names.php');

// Items whose texts are read at once.
const PG_IMPORT_LINKS_AHEAD = 50;

/**
 * The host of an item's source key ('<host>:post:<id>', a multisite subsite's
 * '<host>/<path>:post:<id>'), for a link without one; '' for a key that names
 * no site (a shop's). Pure.
 *
 * @param string $source_key
 * @return string
 */
function pg_import_link_host($source_key)
{
    return preg_match('#^([a-z0-9\-]+(?:\.[a-z0-9\-]+)+)(?:/[^:]*)?:#i', (string) $source_key, $m) ? strtolower($m[1]) : '';
}

/**
 * The addresses a link's file may have been fetched at, as
 * pg_import_media_key() takes them: with and without www., without its query,
 * in the letters as typed and percent-encoded, and the full-size file of a
 * WordPress size variant beside the variant. None for a link that names no
 * file. Pure.
 *
 * @param string $href as the tag gives it, entities decoded
 * @param string $host pg_import_link_host(), for an address from the root
 * @return string[]
 */
function pg_import_link_addresses($href, $host)
{
    // What stands at this site's root is stored behind {path}; in an imported
    // text it was written for the old site's.
    $href = preg_replace('#^\{path\}/?#', '/', trim((string) $href));

    if (($host !== '') && preg_match('#^/(?!/)#', $href)) {
        $href = 'https://' . $host . $href;
    }

    $url = pg_import_media_normal($href);

    if (($url === '') || !preg_match('#^https://([^/?]+)(/[^?]*)(\?.*)?$#s', $url, $part)) {
        return array();
    }

    $path = $part[2];
    $query = (string) ($part[3] ?? '');

    // A script's answer hangs on its query; a file's address does not.
    $file = preg_match('/\.[a-z0-9]{2,5}$/i', $path) && !preg_match('/\.(?:php\d?|aspx?|ashx|jsp|cgi|html?)$/i', $path);
    $decoded = rawurldecode($path);
    $paths = array($path, $decoded, str_replace('%2F', '/', rawurlencode($decoded)));
    $found = array();

    foreach (array_unique($file ? array('', $query) : array($query)) as $with) {
        foreach (array_unique($paths) as $one) {
            $full = pg_import_media_original($one);
            $full = ($full !== '') ? $full : $one;

            foreach ($file ? array($full, $one, preg_replace('/(\.[a-z0-9]{2,5})$/i', '-scaled$1', $full)) : array($one) as $name) {
                foreach (array($part[1], (stripos($part[1], 'www.') === 0) ? substr($part[1], 4) : 'www.' . $part[1]) as $at) {
                    $found['https://' . $at . $name . $with] = true;
                }
            }
        }
    }

    return array_keys($found);
}

/**
 * The HTML with the address of each <a> and <area> put to $turn, which
 * answers the new one or null to leave it. Everything else stays byte for
 * byte. Pure.
 *
 * @param string   $html
 * @param callable $turn function (string $href): string|null
 * @return string
 */
function pg_import_links_in_html($html, $turn)
{
    $done = preg_replace_callback('/<(?:a|area)\s(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', function ($tag) use ($turn) {
        $once = false;

        return preg_replace_callback('/(?:"[^"]*"|\'[^\']*\')(*SKIP)(*FAIL)|(?<=\s)(href\s*=\s*)("[^"]*"|\'[^\']*\'|[^\s"\'>]+)/i', function ($attr) use ($turn, &$once) {
            $value = $attr[2];

            if ($once) {
                return $attr[0];
            }

            $once = true;

            if (($value[0] === '"') || ($value[0] === "'")) {
                $value = substr($value, 1, -1);
            }

            $new = call_user_func($turn, html_entity_decode($value, ENT_QUOTES, 'UTF-8'));

            return ($new === null) ? $attr[0] : $attr[1] . '"' . htmlspecialchars((string) $new, ENT_QUOTES, 'UTF-8') . '"';
        }, $tag[0]) ?? $tag[0];
    }, (string) $html);

    return ($done === null) ? (string) $html : $done;
}

/**
 * The same over a page's tree: the address of a link element and the links
 * inside its HTML texts. Pure.
 *
 * @param mixed    $node
 * @param callable $turn
 * @return mixed
 */
function pg_import_links_in_tree($node, $turn)
{
    if (is_string($node)) {
        return (stripos($node, 'href') === false) ? $node : pg_import_links_in_html($node, $turn);
    }

    if (!is_array($node)) {
        return $node;
    }

    foreach ($node as $key => $value) {
        if (($key === 'href') && is_string($value)) {
            $new = ($value === '') ? null : call_user_func($turn, $value);
            $node[$key] = ($new === null) ? $value : $new;
        } else {
            $node[$key] = pg_import_links_in_tree($value, $turn);
        }
    }

    return $node;
}

/**
 * The files of these imports behind some links: link => name here. One
 * deleted since, or in the Recycle Bin, is none.
 *
 * @param int[]                  $related pg_import_related_ids()
 * @param array<string,string[]> $wanted  link => pg_import_link_addresses()
 * @return array<string,string>
 */
function pg_import_links_files($related, $wanted)
{
    $keys = array();

    foreach ($wanted as $addresses) {
        foreach ($addresses as $address) {
            $keys[pg_import_media_key($address)] = true;
        }
    }

    $names = array();

    foreach (array_chunk(array_keys($keys), 500) as $some) {
        foreach ((array) db_items("SELECT import_items.source_key, files.id, files.name
            FROM import_items INNER JOIN files ON files.id = import_items.item_id
            WHERE import_items.import_id IN (" . implode(',', array_map('intval', $related)) . ") AND import_items.kind = 'file'
            AND import_items.source_key IN ('" . implode("','", array_map('e', $some)) . "')") as $row) {
            if (pg_recycle_parked_original((string) $row['name'], (int) $row['id']) === '') {
                $names[$row['source_key']] = (string) $row['name'];
            }
        }
    }

    $files = array();

    foreach ($wanted as $href => $addresses) {
        foreach ($addresses as $address) {
            if (isset($names[pg_import_media_key($address)])) {
                $files[$href] = $names[pg_import_media_key($address)];
                break;
            }
        }
    }

    return $files;
}

/**
 * The texts some items of an import show, with the link's own host of each.
 *
 * @param array[] $rows import_items rows: kind, item_id, source_key
 * @return array[] table, key (the column of id), id, column, text, host
 */
function pg_import_links_texts($rows)
{
    $hosts = array();
    $texts = array();

    foreach ($rows as $row) {
        $host = pg_import_link_host((string) $row['source_key']);
        $hosts[$row['kind']][(int) $row['item_id']] = ($host !== '') ? $host : ($hosts[$row['kind']][(int) $row['item_id']] ?? '');
    }

    $sources = array(
        'record'  => array('form_data', 'form_id', array('data'), " AND type = 'html'"),
        'page'    => array('page', 'page_id', array('page_tree_json'), ''),
        'product' => array('products', 'id', array('full_description', 'details'), ''),
    );

    foreach ($sources as $kind => $source) {
        list($table, $key, $columns, $only) = $source;

        if (empty($hosts[$kind])) {
            continue;
        }

        foreach ($columns as $column) {
            foreach ((array) db_items("SELECT " . $key . " AS id, " . $column . " AS text FROM " . $table . "
                WHERE " . $key . " IN (" . implode(',', array_keys($hosts[$kind])) . ")" . $only . " AND " . $column . " LIKE '%href%'") as $row) {
                $texts[] = array('table' => $table, 'key' => $key, 'id' => (int) $row['id'], 'column' => $column, 'text' => (string) $row['text'], 'host' => $hosts[$kind][(int) $row['id']]);
            }
        }
    }

    return $texts;
}

/**
 * One text with its links turned, and how many were.
 *
 * @param array    $text pg_import_links_texts()
 * @param callable $turn
 * @return string|array a page's tree decoded, '' for one that cannot be read
 */
function pg_import_links_turned($text, $turn)
{
    if ($text['table'] !== 'page') {
        return pg_import_links_in_html($text['text'], $turn);
    }

    $tree = json_decode($text['text'], true);

    return is_array($tree) ? pg_import_links_in_tree($tree, $turn) : '';
}

/**
 * Writes a text back, unless somebody saved another one meanwhile.
 *
 * @param array        $text
 * @param string|array $new pg_import_links_turned()
 * @param int          $user_id who started the import
 * @return bool
 */
function pg_import_links_save($text, $new, $user_id)
{
    if ($text['table'] === 'page') {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/tree_search.php');

        return pg_tree_search_save_page($text['id'], $new, $user_id);
    }

    return (bool) db_q("UPDATE " . $text['table'] . " SET " . $text['column'] . " = ? WHERE " . $text['key'] . " = ? AND " . $text['column'] . " = ?", array($new, (string) $text['id'], $text['text']));
}

/**
 * Turns the links of the texts these imports made, from where it stopped,
 * until $stop.
 *
 * @param array $import  pg_import_get()
 * @param int[] $related pg_import_related_ids()
 * @param int   $after   the last import_items row read
 * @param float $stop    microtime(true) to end at
 * @return array{after:int,turned:int,done:bool}
 */
function pg_import_links_turn($import, $related, $after, $stop)
{
    $answer = array('after' => (int) $after, 'turned' => 0, 'done' => false);
    $all = implode(',', array_map('intval', $related));
    $has_files = function ($ids) {
        return (bool) db_value("SELECT 1 FROM import_items WHERE import_id IN (" . $ids . ") AND kind = 'file' LIMIT 1");
    };

    if (!$has_files($all)) {
        $answer['done'] = true;

        return $answer;
    }

    // What the earlier imports made was read at their own ends: only files
    // that came since can change it.
    $ids = $has_files((int) $import['id']) ? $all : (string) (int) $import['id'];

    while (microtime(true) < $stop) {

        $rows = (array) db_items("SELECT id, kind, item_id, source_key FROM import_items
            WHERE import_id IN (" . $ids . ") AND kind IN ('record', 'page', 'product') AND id > '" . $answer['after'] . "'
            ORDER BY id LIMIT " . PG_IMPORT_LINKS_AHEAD);

        if (!$rows) {
            $answer['done'] = true;
            break;
        }

        $texts = pg_import_links_texts($rows);
        $wanted = array();

        foreach ($texts as $text) {
            pg_import_links_turned($text, function ($href) use ($text, &$wanted) {
                $addresses = pg_import_link_addresses($href, $text['host']);

                if ($addresses) {
                    $wanted[$text['host'] . ' ' . $href] = $addresses;
                }

                return null;
            });
        }

        $files = $wanted ? pg_import_links_files($related, $wanted) : array();

        foreach ($files ? $texts : array() as $text) {
            $count = 0;
            $new = pg_import_links_turned($text, function ($href) use ($text, $files, &$count) {
                $name = $files[$text['host'] . ' ' . $href] ?? '';

                if ($name === '') {
                    return null;
                }

                $count++;

                // As the editor stores an address of the site, and a page's tree
                // one; the place in the file (#page=2) still holds.
                return (($text['table'] === 'page') ? OUTPUT_PATH : '{path}') . $name . (string) strstr($href, '#');
            });

            if (($count > 0) && pg_import_links_save($text, $new, (int) ($import['user_id'] ?? 0))) {
                $answer['turned'] += $count;
            }
        }

        $answer['after'] = (int) $rows[count($rows) - 1]['id'];
    }

    if (($answer['turned'] > 0) && function_exists('pg_page_cache_mark_dirty')) {
        pg_page_cache_mark_dirty();
    }

    return $answer;
}
