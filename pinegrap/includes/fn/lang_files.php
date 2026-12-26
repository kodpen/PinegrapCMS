<?php
/**
 * The keys of a PHP source that stand behind a condition in lang():
 * 'string' => $one ? 'Makes a record.' : 'Makes {var:1} records.', and
 * lang($on ? 'On' : 'Off'). A key written straight in the call is not
 * among them, nor is a string the condition itself compares with. Pure.
 *
 * @param string $php
 * @return array list of array(key, line)
 */
function pg_lang_conditional_keys($php)
{
    // Read token by token only where one of the two forms can be.
    if (!preg_match('/\'string\'\s*=>\s*[^\'"\s]|\blang\(\s*[^\'"\s)]/', (string) $php)) {
        return array();
    }

    $tokens = array_values(array_filter(token_get_all((string) $php), function ($token) {
        return !is_array($token) || !in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
    }));
    $text = function ($i) use ($tokens) {
        return is_array($tokens[$i] ?? null) ? $tokens[$i][1] : (string) ($tokens[$i] ?? '');
    };
    $keys = array();

    for ($i = 0, $count = count($tokens); $i < $count; $i++) {
        if (($text($i) === "'string'") && ($text($i + 1) === '=>')) {
            $from = $i + 2;
        } elseif (($text($i) === 'lang') && ($text($i + 1) === '(') && !in_array($i ? $text($i - 1) : '', array('function', '->', '::'), true)) {
            $from = $i + 2;
        } else {
            continue;
        }

        // To the comma or the bracket that ends the value.
        for ($j = $from, $depth = 0, $inside = 0; $j < $count; $j++) {
            $now = $text($j);

            // $inside: how deep a call's, an array's or an index's bracket
            // lies; a bracket that only groups does not count.
            if (in_array($now, array('(', '['), true)) {
                $groups = ($now === '(') && (($j === $from) || in_array($text($j - 1), array('(', '?', ':', '??', '!', '&&', '||'), true));
                $depth++;
                $inside += ($inside || !$groups) ? 1 : 0;
            } elseif (in_array($now, array(')', ']'), true)) {
                $depth--;
                $inside -= $inside ? 1 : 0;
            }

            if (($depth < 0) || (($depth === 0) && in_array($now, array(',', ';'), true))) {
                break;
            }

            if ($inside || !is_array($tokens[$j]) || ($tokens[$j][0] !== T_CONSTANT_ENCAPSED_STRING)) {
                continue;
            }

            // A branch: behind ?, : or ??, with nothing joined to it.
            for ($before = $j - 1; ($before > $from) && ($text($before) === '('); $before--);

            if ((strlen($now) > 2) && in_array($text($before), array('?', ':', '??'), true) && in_array($text($j + 1), array(':', ')', ',', ']'), true)) {
                $quoted = substr($now, 1, -1);
                $keys[$j] = array(($now[0] === '"') ? stripcslashes($quoted) : strtr($quoted, array('\\\\' => '\\', "\\'" => "'")), (int) $tokens[$j][2]);
            }
        }
    }

    return array_values($keys);
}

/**
 * Pinegrap - Enterprise Website Platform
 *
 * Language files kept as shards: which shard a key belongs to, the exact
 * text of a language file, the three-way merge of two edits of one, and the
 * checks a shard must pass, and what is kept in data/temp of a language: the
 * compiled cache of pg_lang_map() and, without OPcache, the word index of
 * lang(). Used by tools/tr_add.php, tools/tr_resolve.php,
 * tools/check_lang.php and pg_lang_map().
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: language file helpers.
//
// Loaded by functions.php through require_once, never on its own.
//
// A language kept as shards lives in includes/local/<code>/: a.json ... z.json
// for keys starting with that letter (either case), 0.json for a digit and
// _.json for anything else. Each shard is a JSON object with its keys in
// strcmp order, one per line. A new key then lands among its alphabetical
// neighbours, so two branches adding different keys touch different lines
// and git merges them; a single file that every branch appends to conflicts
// on every pair. lang() and every other reader take a language through
// pg_lang_map() (includes/fn/lang.php): the folder when it holds a shard,
// else includes/local/<code>.json.

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The shard (file name without .json) that a key belongs to.
function pg_lang_shard_of($key)
{
    $key = (string) $key;

    if ($key === '') {
        return '_';
    }

    $byte = ord($key[0]);

    if (($byte >= 65) && ($byte <= 90)) {
        return chr($byte + 32);
    }

    if (($byte >= 97) && ($byte <= 122)) {
        return chr($byte);
    }

    if (($byte >= 48) && ($byte <= 57)) {
        return '0';
    }

    return '_';
}

// The exact text of a language file holding $map. Sorted (a shard): keys in
// strcmp order. Not sorted (the single includes/local/<code>.json): keys in
// the map's order, which keeps that file's lines where they are. Four-space
// indent, unescaped Unicode, slashes and line separators, a final newline.
// JSON_FORCE_OBJECT keeps an object when every key is numeric ("10001"
// decodes to an integer key). false when a key or value is not valid UTF-8:
// json_encode() has no text for it, and "\n" written in its place would
// empty the file.
function pg_lang_file_encode(array $map, $sorted = true)
{
    $clean = array();

    foreach ($map as $key => $value) {
        $clean[(string) $key] = (string) $value;
    }

    if ($sorted) {
        uksort($clean, function ($a, $b) {
            return strcmp((string) $a, (string) $b);
        });
    }

    $flags = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_FORCE_OBJECT;

    if (defined('JSON_UNESCAPED_LINE_TERMINATORS')) {
        $flags |= JSON_UNESCAPED_LINE_TERMINATORS;
    }

    $json = json_encode($clean, $flags);

    return is_string($json) ? $json . "\n" : false;
}

// A language map split into shards: shard name => map in strcmp order, the
// shards in name order.
function pg_lang_split(array $map)
{
    $shards = array();

    foreach ($map as $key => $value) {
        $shards[pg_lang_shard_of($key)][(string) $key] = (string) $value;
    }

    ksort($shards, SORT_STRING);

    foreach ($shards as $name => $shard) {
        uksort($shard, function ($a, $b) {
            return strcmp((string) $a, (string) $b);
        });
        $shards[$name] = $shard;
    }

    return $shards;
}

// Adds $pairs (key => value) to $map. A key already there with the same
// value is skipped; with another value it is refused unless $replace. New
// keys go at the end of the map. Returns array('map', 'added', 'replaced',
// 'skipped', 'refused'), the last four lists of keys.
function pg_lang_add(array $map, array $pairs, $replace = false)
{
    $result = array('map' => $map, 'added' => array(), 'replaced' => array(), 'skipped' => array(), 'refused' => array());

    foreach ($pairs as $key => $value) {
        $key = (string) $key;
        $value = (string) $value;

        if (!array_key_exists($key, $result['map'])) {
            $result['map'][$key] = $value;
            $result['added'][] = $key;
        } elseif ((string) $result['map'][$key] === $value) {
            $result['skipped'][] = $key;
        } elseif ($replace) {
            $result['map'][$key] = $value;
            $result['replaced'][] = $key;
        } else {
            $result['refused'][] = $key;
        }
    }

    return $result;
}

// Removes $keys from $map. Returns array('map', 'removed', 'missing'), the
// last two lists of keys: those taken out and those that were not there.
function pg_lang_remove(array $map, array $keys)
{
    $result = array('map' => $map, 'removed' => array(), 'missing' => array());

    foreach ($keys as $key) {
        $key = (string) $key;

        if (array_key_exists($key, $result['map'])) {
            unset($result['map'][$key]);
            $result['removed'][] = $key;
        } else {
            $result['missing'][] = $key;
        }
    }

    return $result;
}

// Three-way merge of a language file: $base is the common ancestor, $dev the
// development side and $branch the branch being merged. The result starts
// from $dev and takes the branch's own edits: the keys it added, the values
// it changed (the branch's value wins when both changed one key) and the keys
// it removed that development left as they were. New keys follow $dev's, so
// the single file keeps development's lines and gains the branch's at the end.
function pg_lang_merge3(array $base, array $branch, array $dev)
{
    $result = $dev;

    foreach ($branch as $key => $value) {
        $value = (string) $value;

        if (!array_key_exists($key, $base) || ((string) $base[$key] !== $value)) {
            $result[$key] = $value;
        }
    }

    foreach ($base as $key => $value) {
        if (!array_key_exists($key, $branch) && array_key_exists($key, $result) && ((string) $result[$key] === (string) $value)) {
            unset($result[$key]);
        }
    }

    return $result;
}

// What is wrong with one shard's text, as a list of lines (empty when it is
// fine): not a JSON object, a value that is not a string, a key that belongs
// in another shard, or text that differs from pg_lang_file_encode() of its own
// keys (key order, indent, escaping, a key written twice, the final newline).
function pg_lang_shard_problems($name, $text)
{
    $text = (string) $text;
    $map = json_decode($text, true);

    if (!is_array($map) || (ltrim($text) === '') || (ltrim($text)[0] !== '{')) {
        return array('not a JSON object' . (json_last_error() ? ': ' . json_last_error_msg() : ''));
    }

    $problems = array();

    foreach ($map as $key => $value) {
        if (!is_string($value)) {
            $problems[] = 'value is not a string: ' . $key;
        }

        $belongs = pg_lang_shard_of($key);

        if ($belongs !== (string) $name) {
            $problems[] = 'key belongs in ' . $belongs . '.json: ' . $key;
        }
    }

    if ($text !== pg_lang_file_encode($map)) {
        $problems[] = 'not in its exact form (key order, indent, escaping, a key written twice or the final newline); php tools/tr_add.php --normalize rewrites it';
    }

    return $problems;
}

// The keys whose Turkish value may say "sen": a card or a quote between people
// who know each other. Every other value speaks to its reader as "siz"
// (docs/memory/core/panel-turkish-terms-2.md).
function pg_lang_tone_allowed()
{
    return array(
        'Thank you for the long dinners, the stories and the room by the sea. We miss you already.',
    );
}

// The Turkish values of $map (key => value) that say "sen" to their reader, one
// line each: the pronoun as a whole word, outside pg_lang_tone_allowed(). A
// verb's ending is not looked at ("seversin" and "Mersin" end alike). "İ" is
// made a plain "i" first, as case folding turns it into two characters.
function pg_lang_tone_problems(array $map)
{
    $allowed = array_flip(pg_lang_tone_allowed());
    $problems = array();

    foreach ($map as $key => $value) {
        if (!is_string($value) || isset($allowed[$key])) {
            continue;
        }

        if (preg_match('/(?<!\p{L})(?:sen|seni|sana|senin|sende|senden)(?!\p{L})/iu', str_replace('İ', 'i', $value), $match)) {
            $problems[] = 'says "' . $match[0] . '" to the reader, who is "siz": ' . $key;
        }
    }

    return $problems;
}

// Writes a language file through a temporary file and rename(): lang() reads
// the file on every request, and a half-written one does not decode, so every
// text of that page would fall back to English. Windows does not rename over
// a file that exists (above all one another request is reading), so the old
// file is then deleted and the rename tried again; a reader in between finds
// no file and decodes the sources. Returns true on success; false, writing
// nothing, when $text is not a string (an encoder's failure).
function pg_lang_write_file($path, $text)
{
    if (!is_string($text)) {
        return false;
    }

    $temporary = $path . '.tmp-' . (function_exists('getmypid') ? getmypid() : uniqid());

    if (@file_put_contents($temporary, $text) !== strlen($text)) {
        @unlink($temporary);
        return false;
    }

    return pg_lang_put_file($temporary, $path);
}

// Puts the finished file $temporary in the place of $path, for
// pg_lang_write_file() and the word index; false, with $temporary deleted,
// when it cannot.
function pg_lang_put_file($temporary, $path)
{
    if (@rename($temporary, $path)) {
        return true;
    }

    if (is_file($path) && @unlink($path) && @rename($temporary, $path)) {
        return true;
    }

    @unlink($temporary);

    return false;
}

// Whether the compiled cache is worth reading: only OPcache holds its array
// in shared memory. Without it PHP compiles the file's 10 MB of source in
// every request, which takes as long as decoding the language's JSON files
// and some 20 MB more memory while it lasts. Read from the ini values:
// opcache_get_status() is disabled or restricted on some hosts. A host that
// disables ini_get() goes without the cache.
function pg_lang_cache_useful()
{
    return extension_loaded('Zend OPcache') && function_exists('ini_get') && (bool) ini_get('opcache.enable') && ((PHP_SAPI !== 'cli') || (bool) ini_get('opcache.enable_cli'));
}

// Where the compiled cache of language $code is kept: $temp (by default
// data/temp, and only where the cache is of use) /lang_<code>.php; null for
// no cache, and when $code is not a plain name, so no path is ever built
// from one.
function pg_lang_cache_path($code, $temp = null)
{
    $code = (string) $code;

    if (!preg_match('/^[A-Za-z0-9_-]{1,32}$/', $code) || (($temp === null) && !pg_lang_cache_useful())) {
        return null;
    }

    $temp = rtrim(($temp === null) ? PG_FUNCTIONS_DIR . '/data/temp' : (string) $temp, '/\\');

    return $temp . '/lang_' . $code . '.php';
}

// What the compiled cache was built from: $stats is file name => array(mtime,
// size) for every file of the language (its shards, or its single file). Any
// file added, gone, renamed, rewritten or copied in with an older time gives
// another signature, so the cache is rebuilt; a plain "newer than" check would
// miss a shard an update writes with the package's older time.
function pg_lang_cache_signature(array $stats)
{
    ksort($stats, SORT_STRING);

    $lines = array('pg_lang_cache 1');

    foreach ($stats as $name => $stat) {
        $lines[] = $name . '|' . (int) $stat[0] . '|' . (int) $stat[1];
    }

    return sha1(implode("\n", $lines));
}

// The text of the compiled cache: a PHP file returning array('signature' =>
// $signature, 'map' => $map). opcache keeps its array in shared memory, so a
// request reads the language without decoding any JSON. The gate stops it
// from running as a page; var_export() writes every string so that it reads
// back byte for byte.
function pg_lang_cache_text($signature, array $map)
{
    return "<?php\n"
        . "/**\n"
        . " * Pinegrap - Enterprise Website Platform\n"
        . " *\n"
        . " * Compiled language cache written by pg_lang_map() from the language\n"
        . " * files in includes/local. Rebuilt when they change; safe to delete.\n"
        . " *\n"
        . " * @author      Erdal Güral (Kodpen)\n"
        . " * @link        https://kodpen.com\n"
        . " * @copyright   2017–2026 Kodpen\n"
        . " * @license     https://opensource.org/licenses/mit-license.html MIT License\n"
        . " */\n"
        . "\n"
        . "if (!defined('PG_FUNCTIONS_DIR')) {\n"
        . "    exit;\n"
        . "}\n"
        . "\n"
        . 'return ' . var_export(array('signature' => (string) $signature, 'map' => $map), true) . ";\n";
}

// Slots in a word index's table (pg_lang_index_write()), a power of two.
define('PG_LANG_INDEX_SLOTS', 131072);

// Where the word index of language $code is kept: $temp (by default data/temp,
// and only where the compiled cache is not of use) /lang_<code>.idx; null for
// no index, and when $code is not a plain name.
function pg_lang_index_path($code, $temp = null)
{
    $code = (string) $code;

    if (!preg_match('/^[A-Za-z0-9_-]{1,32}$/', $code) || (($temp === null) && pg_lang_cache_useful())) {
        return null;
    }

    return rtrim(($temp === null) ? PG_FUNCTIONS_DIR . '/data/temp' : (string) $temp, '/\\') . '/lang_' . $code . '.idx';
}

// Writes the word index of the shards in $source to $path; false when the
// folder is missing or does not take the file.
//
// Without OPcache a language's map is some 20 MB in every request, for the
// few hundred words a request asks for. The index answers one word from the
// file. It holds a line of 64 bytes ("PGLANGIDX1 ", the signature, the file's
// size), a table of PG_LANG_INDEX_SLOTS offsets and the words; a word is the
// offset of the next one in its slot, the lengths of its key and its text,
// then both. All numbers are four bytes, little-endian; offset 0 is none.
//
// The shards are read one at a time, so writing the index takes no more
// memory than the largest of them. A key two shards hold keeps the later
// one's text, as in pg_lang_read_folder(): it is put first in its slot.
function pg_lang_index_write($path, $signature, $source)
{
    if (!is_dir(dirname($path))) {
        return false;
    }

    $temporary = $path . '.tmp-' . (function_exists('getmypid') ? getmypid() : uniqid()) . '-' . mt_rand();
    $handle = @fopen($temporary, 'wb');

    if (!$handle) {
        return false;
    }

    $offset = 64 + (PG_LANG_INDEX_SLOTS * 4);
    $table = str_repeat("\0", PG_LANG_INDEX_SLOTS * 4);
    $written = fwrite($handle, str_repeat(' ', 64) . $table);
    $good = ($written === $offset);
    $files = glob(rtrim($source, '/\\') . '/*.json');
    $files = is_array($files) ? $files : array();

    sort($files, SORT_STRING);

    foreach ($files as $file) {
        $words = @json_decode((string) @file_get_contents($file), true);

        foreach ((is_array($words) ? $words : array()) as $key => $text) {
            if (!is_string($text)) {
                continue;
            }

            $key = (string) $key;
            $slot = (crc32($key) & (PG_LANG_INDEX_SLOTS - 1)) * 4;
            $word = substr($table, $slot, 4) . pack('VV', strlen($key), strlen($text)) . $key . $text;
            $good = $good && (fwrite($handle, $word) === strlen($word));

            foreach (str_split(pack('V', $offset)) as $at => $byte) {
                $table[$slot + $at] = $byte;
            }

            $offset += strlen($word);
        }

        unset($words);
    }

    $head = str_pad('PGLANGIDX1 ' . $signature . ' ' . $offset, 63) . "\n";
    $good = $good && (fseek($handle, 0) === 0) && (fwrite($handle, $head . $table) === strlen($head . $table));
    $good = fclose($handle) && $good;

    if (!$good) {
        @unlink($temporary);

        return false;
    }

    return pg_lang_put_file($temporary, $path);
}

// The word index of language $code opened for pg_lang_index_word(), written
// first when the language's files changed since; null where lang() reads the
// language's map instead: with OPcache, a language kept in a single file
// (small), no writable data/temp.
function pg_lang_index_open($code, $local = null, $temp = null)
{
    $path = (($local === null) || ($temp !== null)) ? pg_lang_index_path($code, $temp) : null;
    $source = ($path === null) ? null : pg_lang_source($code, $local);

    if (($source === null) || !is_dir($source)) {
        return null;
    }

    $signature = pg_lang_cache_signature(pg_lang_source_stats($source));

    for ($try = 0; $try < 2; $try++) {
        $handle = is_file($path) ? @fopen($path, 'rb') : false;

        if ($handle) {
            stream_set_read_buffer($handle, 0);
            $stat = fstat($handle);

            if ((string) fread($handle, 64) === str_pad('PGLANGIDX1 ' . $signature . ' ' . $stat['size'], 63) . "\n") {
                $index = new stdClass();
                $index->handle = $handle;
                $index->words = array();

                return $index;
            }

            fclose($handle);
        }

        if (($try > 0) || !pg_lang_index_write($path, $signature, $source)) {
            break;
        }
    }

    return null;
}

// The text of $key in an index pg_lang_index_open() opened, null when the
// language has none. A word asked for once is kept for the request.
function pg_lang_index_word($index, $key)
{
    if (array_key_exists($key, $index->words)) {
        return $index->words[$key];
    }

    $length = strlen($key);
    $text = null;

    fseek($index->handle, 64 + ((crc32($key) & (PG_LANG_INDEX_SLOTS - 1)) * 4));
    $next = unpack('V', str_pad((string) fread($index->handle, 4), 4, "\0"))[1];

    while ($next > 0) {
        fseek($index->handle, $next);
        $word = (string) fread($index->handle, 1024);

        if (strlen($word) < 12) {
            break;
        }

        $head = unpack('Vnext/Vkey/Vtext', $word);

        // The files are read in one go; a longer text takes a second read.
        if ($head['key'] === $length) {
            $missing = 12 + $length + $head['text'] - strlen($word);

            if ($missing > 0) {
                $word .= (string) stream_get_contents($index->handle, $missing);
            }

            if (substr($word, 12, $length) === $key) {
                $text = (string) substr($word, 12 + $length, $head['text']);
                break;
            }
        }

        $next = $head['next'];
    }

    $index->words[$key] = $text;

    return $text;
}
