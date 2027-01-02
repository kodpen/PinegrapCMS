<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - drawing: the node hook the tree renderer calls, the
 * cached body of a page in a language, and the last pass over the assembled
 * page (language attributes, address prefixes, alternates).
 *
 * Nothing is copied: the same tree is drawn with its texts looked up in the
 * store. A text without a translation is drawn in the source language.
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
 * Counters of the texts drawn on this request: how many there were, how many
 * had a translation, how many of those were machine output, and how many
 * came unchanged from Google (the attribution the Cloud terms ask for hangs
 * on that one).
 *
 * The page's own words (its texts, title and description, shared components,
 * menus, and on a record view the record it shows) count in total, hits and
 * machine, which the index verdict reads. What a list, the catalog or another
 * database value draws counts in data_total, data_hits and data_machine
 * (pg_tr_render_scope() 'data'): drawn in the source language until
 * translated, it never keeps the page out. Google output counts once, in
 * either scope.
 *
 * 'add' adds the counts of $add (an earlier 'get') to each counter: what
 * the request drew before a reset counts again.
 *
 * @param string $op  reset | get | add | or a counter name to increment
 * @param array|int $add for 'add', the counts to add; for a counter, the step
 *                       (one when left out)
 * @return array|null
 */
function pg_tr_render_counter($op = 'get', $add = null)
{
    static $counts = null;

    if (($counts === null) || ($op === 'reset')) {
        $counts = array('total' => 0, 'hits' => 0, 'machine' => 0, 'google' => 0, 'data_total' => 0, 'data_hits' => 0, 'data_machine' => 0);

        if ($op === 'reset') {
            return $counts;
        }
    }

    if ($op === 'get') {
        return $counts;
    }

    if ($op === 'add') {
        foreach ($counts as $key => $value) {
            $counts[$key] = $value + (int) (is_array($add) ? ($add[$key] ?? 0) : 0);
        }

        return $counts;
    }

    $key = pg_tr_render_count_key($op, pg_tr_render_scope());

    if ($key !== '') {
        $counts[$key] += (is_int($add) ? $add : 1);
    }

    return null;
}

/**
 * What the texts drawn from here on are counted as: the page's own words
 * ('own') or texts a list, the catalog or another database value draws
 * ('data'). Given a scope, sets it and returns the one before, which the
 * caller puts back when it is done.
 *
 * @param string|null $set own | data
 * @return string the scope before the call
 */
function pg_tr_render_scope($set = null)
{
    static $scope = 'own';

    $before = $scope;

    if (in_array($set, array('own', 'data'), true)) {
        $scope = $set;
    }

    return $before;
}

/**
 * The counter a counter name goes to in a scope (pg_tr_render_counter()).
 *
 * @param string $op    total | hits | machine | google
 * @param string $scope own | data
 * @return string the counter, '' for a name that is none
 */
function pg_tr_render_count_key($op, $scope)
{
    if ($op === 'google') {
        return 'google';
    }

    if (!in_array($op, array('total', 'hits', 'machine'), true)) {
        return '';
    }

    return ($scope === 'data') ? 'data_' . $op : $op;
}

/**
 * Whether the page's own words drawn so far are all translated and none is
 * unreviewed machine output: the flag a cached body keeps
 * (page_translations.reviewed), and half of the reviewed policy's verdict.
 *
 * @param array $counts pg_tr_render_counter('get')
 * @return int 1 or 0
 */
function pg_tr_render_counts_reviewed($counts)
{
    return (((int) $counts['total'] === (int) $counts['hits']) && ((int) $counts['machine'] === 0)) ? 1 : 0;
}

/**
 * The robots verdict of a page in a target language under its index policy:
 * "none" always noindex, "all" never, "reviewed" while the page's own words
 * - those of the cached body ($reviewed) and those drawn on this request -
 * are not all reviewed translations.
 *
 * @param string $policy   site_languages.index_policy
 * @param int    $reviewed the body's flag (pg_tr_render_body_flags())
 * @param array  $counts   pg_tr_render_counter('get')
 * @return bool true for noindex
 */
function pg_tr_render_noindex($policy, $reviewed, $counts)
{
    if ($policy === 'none') {
        return true;
    }

    if ($policy !== 'reviewed') {
        return false;
    }

    return ((int) $reviewed !== 1) || (pg_tr_render_counts_reviewed($counts) !== 1);
}

/**
 * What the body cache said about the page, when a cached body was served: the
 * texts in it were not drawn on this request, so the counters do not know
 * them.
 *
 * @param array|null $set
 * @return array reviewed, mt_google
 */
function pg_tr_render_body_flags($set = null)
{
    static $flags = array('reviewed' => 1, 'mt_google' => 0, 'cached' => 0);

    if (is_array($set)) {
        $flags = array_merge($flags, $set);
    }

    return $flags;
}

/**
 * Whether the page drawn on this request holds Google output nobody has
 * reviewed: in its cached body, or among the texts drawn since. The one
 * answer the document's language mark and the attribution line go by; the
 * texts from the database count once pg_tr_render_db_texts() has run.
 *
 * @return bool
 */
function pg_tr_render_google_drawn()
{
    $flags = pg_tr_render_body_flags();
    $counts = pg_tr_render_counter('get');

    return ((int) $flags['mt_google'] === 1) || ((int) $counts['google'] > 0);
}

/**
 * One text in the current language.
 *
 * @param string $text
 * @param string $format
 * @param string $kind
 * @param string|null $state set to how the text was drawn: translated,
 *                           missing (a text to translate, drawn as written)
 *                           or skipped (not a text to translate)
 * @return string
 */
function pg_tr_render_text($text, $format = 'text', $kind = 'content', &$state = null)
{
    $state = 'skipped';
    $normalized = pg_tr_normalize($text, $format);

    if (($normalized === '') || !pg_tr_translatable($normalized)) {
        return $text;
    }

    $found = pg_tr_lookup(pg_tr_hash($normalized, $format), pg_tr_language());

    pg_tr_render_counter('total');

    if ($found === null) {
        // Words of the software a widget wrote into a node: no text of the
        // site, and in the page's language already. Not asked for a text
        // counted as data: no verdict reads those counts.
        if ((pg_tr_render_scope() === 'own') && pg_tr_render_software_text($normalized, $format)) {
            pg_tr_render_counter('total', -1);
            return $text;
        }

        $state = 'missing';
        return $text;
    }

    $state = 'translated';

    pg_tr_render_counter('hits');

    // A machine translation that is the source text itself shows the page's
    // own words: no engine output is drawn, nothing to attribute.
    if (($found['status'] !== 'reviewed') && !pg_tr_same_as_source($normalized, $found['text'])) {
        pg_tr_render_counter('machine');

        if ($found['engine'] === 'google') {
            pg_tr_render_counter('google');
        }
    }

    return (string) $found['text'];
}

/**
 * Whether a text without a translation is the software's own wording, which
 * a widget wrote into a node of its tree with lang(): the name of a search
 * box the layout left unnamed, the rows of the payment table. lang() gives
 * it in the page's language, no extraction ever lists it, so counted as a
 * missing text it kept the page out of the search engines for good. A text
 * the store has in use is the site's, whatever it reads.
 *
 * @param string $normalized
 * @param string $format
 * @return bool
 */
function pg_tr_render_software_text($normalized, $format)
{
    static $known = array();

    $language = pg_tr_language();
    $key = $language . '|' . $format . '|' . $normalized;

    // The store first: an untranslated text is nearly always the site's, and
    // the store tells so without the software's wording being read.
    if (!isset($known[$key])) {
        $known[$key] = !pg_tr_untranslated_in_use(pg_tr_hash($normalized, $format), $language)
            && pg_tr_software_wording_known($normalized, $language);
    }

    return $known[$key];
}

/**
 * Whether a text is the software's wording on a page in a language: a
 * wording of the language's own file, or an English one (the keys of the
 * Turkish file), which lang() gives in a language with no file or without
 * the key.
 *
 * A wording printed as it stands is found in the text of the files. Only a
 * text not found there has the whole wording read, once a request.
 *
 * @param string $text     normalised
 * @param string $language
 * @return bool
 */
function pg_tr_software_wording_known($text, $language)
{
    static $index = array();

    $code = pg_tr_ui_has_file($language) ? $language : '';

    if (!isset($index[$code])) {
        if (pg_tr_software_wording_printed($text, $code)) {
            return true;
        }

        $index[$code] = array();

        foreach (array('array_keys' => 'tr', 'array_values' => $code) as $part => $from) {
            // OPcache holds a language's map outside the request; without it
            // the map is some 20 MB, so the files are read one at a time.
            $whole = pg_lang_cache_useful();

            foreach ($whole ? array($from) : pg_tr_software_wording_files($from) as $source) {
                $map = $whole ? pg_lang_map($source) : json_decode((string) @file_get_contents($source), true);

                if (is_array($map)) {
                    $index[$code] = pg_tr_software_wording_index($part($map), $index[$code]);
                }
            }
        }
    }

    return pg_tr_software_wording($text, $index[$code]);
}

/**
 * Whether a text stands in the software's language files as it is, one file
 * in memory at a time and none decoded: as an English key, or as a wording
 * of the language ('' for a language with no file). A shard keeps a key and
 * its wording on one line (pg_lang_file_encode()). False is no last answer:
 * a file written in another shape is only read by the whole index
 * (pg_tr_software_wording_known()).
 *
 * @param string $text
 * @param string $code
 * @return bool
 */
function pg_tr_software_wording_printed($text, $code)
{
    // With a placeholder it is no wording a page shows.
    if (strpos($text, '{var') !== false) {
        return false;
    }

    $printed = json_encode((string) $text, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS);

    if ($printed === false) {
        return false;
    }

    $shard = pg_lang_shard_of($text) . '.json';

    foreach (pg_tr_software_wording_files('tr') as $file) {
        if ((basename($file) === $shard) && (strpos((string) @file_get_contents($file), "\n    " . $printed . ': "') !== false)) {
            return true;
        }
    }

    foreach (pg_tr_software_wording_files($code) as $file) {
        $lines = (string) @file_get_contents($file);

        if ((strpos($lines, '": ' . $printed . ",\n") !== false) || (strpos($lines, '": ' . $printed . "\n") !== false)) {
            return true;
        }
    }

    return false;
}

/**
 * The files a language's wording is kept in: its shards, or its one file.
 *
 * @param string $code '' for no language
 * @return array
 */
function pg_tr_software_wording_files($code)
{
    $source = pg_lang_source($code);

    if ($source === null) {
        return array();
    }

    return is_dir($source) ? (array) glob($source . '/*.json') : array($source);
}

/**
 * The software's wordings, ready to be asked for one text
 * (pg_tr_software_wording()): the plain ones, and those with a placeholder
 * lang() fills in, by the words before and after it.
 *
 * There are some 180,000 of them for two languages, so a plain one is kept
 * as eight bytes of its hash, in a string for each first byte, and a filled
 * one as one string, under the first byte a text has to begin with.
 *
 * @param array $wordings
 * @param array $index what the wordings before these gave
 * @return array(plain => array(byte => hashes), filled => array(byte => array(before . "\0" . after)))
 */
function pg_tr_software_wording_index($wordings, $index = array())
{
    $index += array('plain' => array_fill(0, 256, ''), 'filled' => array());

    foreach ($wordings as $wording) {
        $wording = (string) $wording;

        if (strpos($wording, '{var') === false) {
            // Few have a space pg_tr_normalize() touches; asking first takes a
            // third of the time.
            if ((strpbrk($wording, "\t\r\n\x0B\f") !== false) || (strpos($wording, '  ') !== false) || (trim($wording) !== $wording)) {
                $wording = pg_tr_normalize($wording, 'text');
            }

            $hash = md5($wording, true);
            $index['plain'][ord($hash[0])] .= substr($hash, 0, 8);
            continue;
        }

        $before = ltrim((string) strstr($wording, '{var', true));
        $after = rtrim((string) substr($wording, (int) strrpos($wording, '}') + 1));

        // Two values with hardly a word around them fit any text.
        if (mb_strlen(trim($before . $after)) >= 8) {
            $index['filled'][(string) substr($before, 0, 1)][] = $before . "\0" . $after;
        }
    }

    return $index;
}

/**
 * Whether a text is one of the software's wordings.
 *
 * @param string $text
 * @param array  $index pg_tr_software_wording_index()
 * @return bool
 */
function pg_tr_software_wording($text, $index)
{
    $text = (string) $text;

    if ($text === '') {
        return false;
    }

    $hash = md5($text, true);
    $at = -1;

    // The hashes stand one after the other: a match counts where one starts.
    while (($at = strpos($index['plain'][ord($hash[0])], substr($hash, 0, 8), $at + 1)) !== false) {
        if (($at % 8) === 0) {
            return true;
        }
    }

    foreach (array('', $text[0]) as $first) {
        foreach (($index['filled'][$first] ?? array()) as $around) {
            list($before, $after) = explode("\0", $around, 2);

            if ((strlen($text) > strlen($before) + strlen($after))
                && (strncmp($text, $before, strlen($before)) === 0)
                && (($after === '') || (substr($text, -strlen($after)) === $after))) {
                return true;
            }
        }
    }

    return false;
}

/**
 * The render hook: a node's props with their texts translated.
 *
 * @param array  $props
 * @param string $type
 * @return array
 */
function pg_tr_render_props($props, $type)
{
    $fields = pg_tr_node_fields($type, $props);

    // A custom HTML block is the page's own words, swapped by the
    // finished-page pass, which counts as data: its machine output is
    // counted here among the page's words, as that pass counted it before
    // (a text it finds no translation for is not counted, as there).
    if (!$fields && pg_tr_render_custom_html($type, $props)) {
        pg_tr_map_load(pg_tr_language());
        pg_tr_render_html_value($props['html']);
    }

    if (!$fields) {
        return $props;
    }

    // The first node of the request loads the language's map: from here on a
    // lookup is an array read.
    pg_tr_map_load(pg_tr_language());

    $states = array();

    foreach ($fields as $spec) {
        list($field, $format) = $spec;
        $raw = pg_tr_field_get($props, $field);
        $state = null;
        $translated = pg_tr_render_text($raw, $format, 'content', $state);
        $states[$field] = $state;

        if ($translated !== $raw) {
            pg_tr_field_set($props, $field, $translated);
        }
    }

    return pg_tr_render_lang_mark($props, $states, pg_tr_language(), pg_tr_source_language());
}

/**
 * Whether a node is a custom HTML block, whose texts extraction stores with
 * the page (pg_tr_custom_html_segments()).
 *
 * @param string $type
 * @param array  $props
 * @return bool
 */
function pg_tr_render_custom_html($type, $props)
{
    return ($type === 'content') && isset($props['contentType']) && ($props['contentType'] === 'custom_html')
        && isset($props['html']) && is_string($props['html']);
}

/**
 * Marks a node whose own words are drawn in the source language on a page in
 * another language: the renderer writes lang="<source>" on its element
 * (pg_tr_lang_attr_props()), so the browser reads them by the source
 * language's rules (an uppercase "i" in Turkish is "İ").
 *
 * Only the node's content texts count (text, title, ...): an attribute text
 * (alt, "_attrs:…"), a value condition and a link caption have no words of
 * their own on the element. One translated content text keeps the mark off,
 * as the element then holds the page's language.
 *
 * @param array  $props
 * @param array  $states   field => translated | missing | skipped (pg_tr_render_text())
 * @param string $language the page's language
 * @param string $source   the source language
 * @return array
 */
function pg_tr_render_lang_mark($props, $states, $language, $source)
{
    if (($language === '') || ($source === '') || ($language === $source)) {
        return $props;
    }

    $missing = false;

    foreach ($states as $field => $state) {
        $field = (string) $field;

        if (($field === '') || ($field[0] === '_') || ($field === 'alt')) {
            continue;
        }

        if ($state === 'translated') {
            return $props;
        }

        if ($state === 'missing') {
            $missing = true;
        }
    }

    if ($missing) {
        $props['_tr_lang'] = $source;
    }

    return $props;
}

/**
 * The rules a page is drawn by in a language: what is translated, and what
 * keeps the page from the search engines. A body drawn under other rules is
 * drawn again (pg_tr_render_page_body()). When they change, the drawn bodies
 * are dropped once and the kept "index" answers stay
 * (pg_tr_render_rules_check()).
 *
 * @return string
 */
function pg_tr_render_rules()
{
    return '2026.11.0-5';
}

/**
 * Drops the drawn bodies of every language once after the rules changed (an
 * update). The kept robots answers that said "index" stay: with "no answer
 * means not offered" (pg_tr_index_decide()), dropping them would take every
 * language address out of sitemap.xml and the alternates until each page is
 * visited in each language. An old "index" is corrected by the page's own
 * robots meta on its next draw, and the search engines follow that meta; an
 * old "noindex" gives the same answer as none. A marker in data/temp says
 * the rules in force were applied; when it cannot be written nothing is
 * dropped, rather than dropping on every request - the bodies are still
 * drawn again by their fingerprint.
 */
function pg_tr_render_rules_check()
{
    static $checked = false;

    if ($checked) {
        return;
    }

    $checked = true;

    $marker = PG_FUNCTIONS_DIR . '/data/temp/translate_rules_' . pg_tr_render_rules();

    if (is_file($marker)) {
        return;
    }

    if (@file_put_contents($marker, (string) time()) === false) {
        return;
    }

    pg_tr_invalidate_pages('', 0, false);
}

/**
 * The drawn body of a page in the current language. Served from
 * page_translations while the source body it was drawn from is unchanged;
 * otherwise drawn now and kept.
 *
 * @param int    $page_id
 * @param string $page_tree_code the source body, as pg_designer_save_page() wrote it
 * @param string $style_name
 * @param string $additional_body_classes
 * @return string
 */
function pg_tr_render_page_body($page_id, $page_tree_code, $style_name, $additional_body_classes)
{
    $language = pg_tr_language();

    pg_tr_render_rules_check();

    // The source body, and the rules a body is drawn by: a body drawn before
    // they changed is drawn again.
    $fingerprint = sha1(pg_tr_render_rules() . "\n" . $page_tree_code);

    $cached = db_item("SELECT tree_code, fingerprint, coverage, reviewed, mt_google FROM page_translations
                       WHERE page_id = '$page_id' AND language = '" . e($language) . "' LIMIT 1");

    if (is_array($cached) && ($cached['fingerprint'] === $fingerprint) && ($cached['tree_code'] !== '')) {
        pg_tr_render_body_flags(array('reviewed' => (int) $cached['reviewed'], 'mt_google' => (int) $cached['mt_google'], 'cached' => 1));

        return (string) $cached['tree_code'];
    }

    $tree_json = pg_page_tree_json($page_id);
    $tree = ($tree_json !== '') ? json_decode($tree_json, true) : null;

    if (!is_array($tree)) {
        return $page_tree_code;
    }

    pg_tr_map_load($language);

    // The body's flags count the body's words only, so the counters start
    // at zero for it; what the request drew before (the page's title and
    // description) is added back after, as a request served from the cache
    // keeps it, or the first request would judge the page without them.
    $before = pg_tr_render_counter('get');
    pg_tr_render_counter('reset');

    $code = generate_style_code_from_tree($tree, $style_name, $additional_body_classes);

    // The flag counts the page's own words only, as the verdict on a
    // request that draws the body does (pg_tr_render_noindex()).
    $counts = pg_tr_render_counter('get');
    $coverage = ($counts['total'] > 0) ? (int) round(($counts['hits'] / $counts['total']) * 100) : 100;
    $reviewed = pg_tr_render_counts_reviewed($counts);
    $mt_google = ($counts['google'] > 0) ? 1 : 0;

    pg_tr_render_counter('add', $before);

    pg_tr_render_body_flags(array('reviewed' => $reviewed, 'mt_google' => $mt_google, 'cached' => 0));

    db("INSERT INTO page_translations (page_id, language, tree_code, fingerprint, coverage, reviewed, mt_google, rendered_at)
        VALUES ('$page_id', '" . e($language) . "', '" . e($code) . "', '" . e($fingerprint) . "', '$coverage', '$reviewed', '$mt_google', '" . time() . "')
        ON DUPLICATE KEY UPDATE tree_code = VALUES(tree_code), fingerprint = VALUES(fingerprint), coverage = VALUES(coverage),
            reviewed = VALUES(reviewed), mt_google = VALUES(mt_google), rendered_at = VALUES(rendered_at)");

    return $code;
}

/* ---------------------------------------------------------------------------
   The last pass over the page
   --------------------------------------------------------------------------- */

/**
 * The pages of the site by name, read once per request: the link prefixer
 * asks whether a name is a page, the search engine helpers which page an
 * address is.
 *
 * @return array names (lower-cased name => page id), home (the page id the
 *               site root shows, 0 when no page is marked)
 */
function pg_tr_page_index()
{
    static $index = null;

    if ($index !== null) {
        return $index;
    }

    $index = array('names' => array(), 'home' => 0);
    $rows = db_items("SELECT page_id, page_name, page_home FROM page");

    if (is_array($rows)) {
        foreach ($rows as $row) {
            $index['names'][mb_strtolower((string) $row['page_name'], 'UTF-8')] = (int) $row['page_id'];

            if (($index['home'] === 0) && ($row['page_home'] === 'yes')) {
                $index['home'] = (int) $row['page_id'];
            }
        }
    }

    return $index;
}

/**
 * The page names of the site, lower-cased, for the link prefixer.
 *
 * @return array name => page id
 */
function pg_tr_page_names()
{
    $index = pg_tr_page_index();

    return $index['names'];
}

/**
 * What pg_tr_path_is_file() knows of the files table: 'answers' (path => bool)
 * and 'asked', the paths collected while a page's links are gone through
 * ahead (pg_tr_files_read_ahead()), null outside that.
 *
 * @return array
 */
function &pg_tr_files_known()
{
    static $known = array('answers' => array(), 'asked' => null);

    return $known;
}

/**
 * Whether a path below PATH is a file: a row of the files table, a physical
 * file or directory under the web root, the software directory, or an old
 * address below files/ or pages/. Files keep their one address; the prefix is
 * for pages only.
 *
 * @param string $rest the path without PATH, decoded
 */
function pg_tr_path_is_file($rest)
{
    $known = &pg_tr_files_known();

    if (isset($known['answers'][$rest])) {
        return $known['answers'][$rest];
    }

    $is_file = false;
    $first = $rest;
    $slash = strpos($rest, '/');

    if ($slash !== false) {
        $first = substr($rest, 0, $slash);
    }

    // /files/logo.png and /pages/about are old addresses, which router.php sends
    // to the name after the first part; with no name after it, files or pages
    // is the page of that name.
    $old_address = ($slash !== false) && ($slash < strlen($rest) - 1)
        && in_array(strtolower($first), array('files', 'pages'), true);

    if ((strcasecmp($first, SOFTWARE_DIRECTORY) === 0) || $old_address) {
        $is_file = true;
    } elseif (in_array(strtolower($rest), array('robots.txt', 'sitemap.xml'), true)) {
        $is_file = true;
    } elseif ((strpos($rest, '..') === false) && (strpos($rest, "\0") === false)
        && (file_exists(dirname(PG_FUNCTIONS_DIR) . '/' . $rest))) {
        $is_file = true;
    } elseif ($known['asked'] !== null) {
        $known['asked'][$rest] = true;

        return false;
    } elseif (db_value("SELECT COUNT(*) FROM files WHERE name = '" . e($rest) . "'") > 0) {
        $is_file = true;
    }

    $known['answers'][$rest] = $is_file;

    return $is_file;
}

/**
 * Goes through a page's links once without keeping the result, and reads the
 * files table together for every path $walk asks pg_tr_path_is_file() about.
 *
 * @param callable $walk asks for the paths; its answers count for nothing
 */
function pg_tr_files_read_ahead($walk)
{
    $known = &pg_tr_files_known();

    if ($known['asked'] !== null) {
        return;
    }

    $known['asked'] = array();

    try {
        call_user_func($walk);
        $asked = array_map('strval', array_keys($known['asked']));
    } finally {
        $known['asked'] = null;
    }

    // Broken bytes in one address must not spoil the others' answers: such a
    // path is asked by itself.
    $known['answers'] += pg_tr_files_among(array_filter($asked, function ($rest) {
        return mb_check_encoding($rest, 'UTF-8');
    }));
}

/**
 * Which of some paths are names in the files table, told as the database
 * compares them (letter case, accents, a space at the end). Two queries for
 * each 500: the first finds the names written alike, the second is about the
 * rest and finds no row where they are pages.
 *
 * @param string[] $paths
 * @return array path => bool
 */
function pg_tr_files_among(array $paths)
{
    $answers = array();

    foreach (array_chunk($paths, 500) as $chunk) {
        $found = array();

        foreach ((array) db_values('SELECT name FROM files WHERE name IN (' . pg_tr_files_quoted($chunk) . ')') as $name) {
            $found[$name] = true;
        }

        $others = array();

        foreach ($chunk as $path) {
            $answers[$path] = isset($found[$path]);

            if (!$answers[$path]) {
                $others[] = $path;
            }
        }

        if (!$found || !$others) {
            continue;
        }

        $alike = db_item('SELECT ' . implode(', ', array_map(function ($path, $at) {
            return 'MAX(name = ' . pg_tr_files_quoted(array($path)) . ') AS f' . $at;
        }, $others, array_keys($others))) . ' FROM files WHERE name IN (' . pg_tr_files_quoted($others) . ')');

        foreach ($others as $at => $path) {
            $answers[$path] = !empty($alike['f' . $at]);
        }
    }

    return $answers;
}

/** Texts as a list of SQL strings. */
function pg_tr_files_quoted(array $texts)
{
    return "'" . implode("', '", array_map('e', $texts)) . "'";
}

/**
 * A root-relative path (PATH + rest) with the language prefix added when the
 * path is a page of this site. Already-prefixed paths, files, the software
 * directory and unknown names come back unchanged.
 *
 * @param string $path   decoded path, starting with /
 * @param string $prefix the language prefix
 * @return string
 */
function pg_tr_prefix_path($path, $prefix)
{
    // The source language, held for an e-mail (pg_site_lang()), has no
    // directory: its pages stand at the root.
    $code = pg_tr_prefix_map()[$prefix] ?? '';

    if (strtolower(($code !== '') ? $code : (string) $prefix) === strtolower(pg_tr_source_language())) {
        return $path;
    }

    // A page answered at a short link's address keeps that address in the
    // other languages (the language switcher, the automatic redirect).
    $short_link = pg_lang_short_link_path($path, $prefix, (string) PATH,
        defined('PG_SHORT_LINK_ADDRESS') ? (string) PG_SHORT_LINK_ADDRESS : '');

    if ($short_link !== '') {
        return $short_link;
    }

    return pg_tr_prefix_path_rule($path, $prefix, (string) PATH, pg_tr_prefix_map(), pg_tr_page_names(), 'pg_tr_path_is_file');
}

/**
 * The rule of pg_tr_prefix_path() with what it looks up handed in: the
 * site's path, the language prefixes (prefix => code), the page names
 * (lower-cased name => page id) and the file check (pg_tr_path_is_file()).
 *
 * @param string   $path     decoded path, starting with /
 * @param string   $prefix   the language prefix
 * @param string   $base     the site's path (PATH)
 * @param array    $prefixes prefix => code of the enabled languages
 * @param array    $names    lower-cased page name => page id
 * @param callable $is_file  path below $base => whether it is a file
 * @return string
 */
function pg_tr_prefix_path_rule($path, $prefix, $base, array $prefixes, array $names, $is_file)
{
    $base = (string) $base;

    if (strpos($path, $base) !== 0) {
        return $path;
    }

    $rest = substr($path, strlen($base));
    $first = $rest;
    $slash = strpos($rest, '/');

    if ($slash !== false) {
        $first = substr($rest, 0, $slash);
    }

    if ($rest === '') {
        return $base . $prefix . '/';
    }

    // Another language's directory, or this one's: leave it.
    if (isset($prefixes[$first])) {
        return $path;
    }

    if (call_user_func($is_file, $rest)) {
        return $path;
    }

    if (!isset($names[mb_strtolower($first, 'UTF-8')])) {
        return $path;
    }

    return $base . $prefix . '/' . $rest;
}

/**
 * One attribute value of a link or a form, prefixed where it points to a page
 * of this site. Addresses on other hosts, anchors, mail and phone links come
 * back as they were, and so does one that starts with a mail-merge field or a
 * condition (^^tracking_url^^, [[^^key_code^^||shop]]): an e-mail's fields
 * are filled in after this pass, and the field may hold a whole address.
 *
 * @param string $value  the attribute as written (entities included)
 * @param string $prefix
 * @param bool   $pages  true for href/action (pages get the prefix), false
 *                       for src/poster (files only: a relative address is
 *                       made root-relative)
 * @return string
 */
function pg_tr_rewrite_url($value, $prefix, $pages = true)
{
    $raw = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $trimmed = trim($raw);

    if (($trimmed === '') || ($trimmed[0] === '#') || preg_match('~^(mailto|tel|sms|javascript|data|blob):~i', $trimmed)) {
        return $value;
    }

    // The editor may have stored the marks percent-encoded.
    if (preg_match('~^(?:\^\^|%5E%5E|\[\[|%5B%5B)~i', $trimmed)) {
        return $value;
    }

    $host_part = '';
    $path = $trimmed;

    if (preg_match('~^(https?:)?//~i', $trimmed)) {
        $parts = parse_url($trimmed);

        if (!is_array($parts) || empty($parts['host'])) {
            return $value;
        }

        $hosts = array();

        foreach (array(defined('HOSTNAME') ? HOSTNAME : '', defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '', isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '') as $h) {
            $h = strtolower(preg_replace('~:\d+$~', '', trim((string) $h)));

            if ($h !== '') {
                $hosts[$h] = true;
            }
        }

        if (!isset($hosts[strtolower($parts['host'])])) {
            return $value;
        }

        $host_part = (isset($parts['scheme']) ? $parts['scheme'] . ':' : '') . '//' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $path = (isset($parts['path']) ? $parts['path'] : '/')
              . (isset($parts['query']) ? '?' . $parts['query'] : '')
              . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
    }

    $query = '';
    $q = strpos($path, '?');
    $f = strpos($path, '#');
    $cut = false;

    if (($q !== false) && (($f === false) || ($q < $f))) {
        $cut = $q;
    } elseif ($f !== false) {
        $cut = $f;
    }

    if ($cut !== false) {
        $query = substr($path, $cut);
        $path = substr($path, 0, $cut);
    }

    $relative = ($path === '' || $path[0] !== '/');

    if ($relative) {
        // Resolved against the site root, which is where every address the
        // software writes starts. "logo.png" on /en/about would otherwise be
        // asked for as /en/logo.png.
        if ($path === '') {
            return $value;
        }

        $resolved = rawurldecode(PATH . ltrim($path, './'));

        if (strpos($resolved, '..') !== false) {
            return $value;
        }

        $rest = substr($resolved, strlen((string) PATH));

        if (pg_tr_path_is_file($rest)) {
            return h($host_part . pg_tr_encode_path($resolved) . $query);
        }

        if (!$pages) {
            return $value;
        }

        $decoded = $resolved;
    } else {
        $decoded = rawurldecode($path);

        if (!$pages) {
            return $value;
        }
    }

    $new = pg_tr_prefix_path($decoded, $prefix);

    if ($new === $decoded && !$relative) {
        return $value;
    }

    return h($host_part . pg_tr_encode_path_fields($new) . $query);
}

/**
 * A decoded path re-encoded segment by segment.
 */
function pg_tr_encode_path($path)
{
    $segments = explode('/', $path);

    foreach ($segments as $i => $segment) {
        $segments[$i] = rawurlencode($segment);
    }

    return str_replace('%3A', ':', implode('/', $segments));
}

/**
 * A decoded path re-encoded around its mail-merge fields: ^^name^^, with the
 * date format that may follow it (%%d/m/Y%%), stays readable for the e-mail
 * that fills it in. A name with a control character, a quote or an angle
 * bracket is no field and is encoded.
 *
 * @param string $path
 * @return string
 */
function pg_tr_encode_path_fields($path)
{
    $pieces = preg_split('~(\^\^[^\^\x00-\x1F\x7F"\'<>]+\^\^(?:%%[^%\x00-\x1F\x7F"\'<>]+%%)?)~', $path, -1, PREG_SPLIT_DELIM_CAPTURE);

    foreach ($pieces as $i => $piece) {
        if (($i % 2) === 0) {
            $pieces[$i] = pg_tr_encode_path($piece);
        }
    }

    return implode('', $pieces);
}

/**
 * Adds the language prefix to the links and form actions of the page and
 * makes relative file addresses root-relative. Only attributes inside tags
 * are touched; a URL inside a script is left alone.
 *
 * @param string $content
 * @param string $prefix
 * @return string
 */
function pg_tr_rewrite_links($content, $prefix)
{
    // The files among the addresses, asked together.
    pg_tr_files_read_ahead(function () use ($content, $prefix) {
        pg_tr_rewrite_links_pass($content, $prefix);
    });

    return pg_tr_rewrite_links_pass($content, $prefix);
}

/**
 * One pass of pg_tr_rewrite_links() over the tags.
 *
 * @param string $content
 * @param string $prefix
 * @return string
 */
function pg_tr_rewrite_links_pass($content, $prefix)
{
    return preg_replace_callback(
        '~<(a|area|link|form|img|source|video|audio|iframe|track|embed|object)\b([^>]*)>~i',
        function ($match) use ($prefix) {
            $tag = strtolower($match[1]);
            $attrs = $match[2];

            // A link that names its language (the language switcher's rows)
            // already points where it means to.
            if (($tag === 'a') && preg_match('~\shreflang=~i', $attrs)) {
                return $match[0];
            }

            // A stylesheet or an icon is a file; only a canonical, alternate,
            // prev or next <link> points to a page.
            $page_attrs = ($tag === 'a' || $tag === 'area' || $tag === 'form'
                || (($tag === 'link') && preg_match('~\srel=("|\')(canonical|alternate|prev|next)\1~i', $attrs)));

            $attrs = preg_replace_callback(
                '~\s(href|action|src|poster|data)=("([^"]*)"|\'([^\']*)\')~i',
                function ($m) use ($page_attrs, $prefix) {
                    $name = strtolower($m[1]);
                    $quote = ($m[2][0] === '"') ? '"' : "'";
                    $value = ($quote === '"') ? $m[3] : $m[4];
                    $pages = $page_attrs && ($name === 'href' || $name === 'action');

                    $new = pg_tr_rewrite_url($value, $prefix, $pages);

                    if ($new === $value) {
                        return $m[0];
                    }

                    return ' ' . $m[1] . '=' . $quote . $new . $quote;
                },
                $attrs);

            return '<' . $match[1] . $attrs . '>';
        },
        $content);
}

/**
 * The absolute address of a page in a language, from the source canonical.
 *
 * @param string $canonical the canonical URL of the source page
 * @param string $code      language code; the source language gives the source address
 * @return string
 */
function pg_tr_alternate_url($canonical, $code)
{
    if ($code === pg_tr_source_language()) {
        return $canonical;
    }

    $decoded = html_entity_decode($canonical, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $parts = parse_url($decoded);

    if (!is_array($parts) || empty($parts['host'])) {
        return $canonical;
    }

    $path = isset($parts['path']) ? rawurldecode($parts['path']) : '/';
    $prefixed = pg_tr_prefix_path($path, pg_tr_prefix($code));

    if ($prefixed === $path) {
        // Not a page address (a file, a foreign path): no alternate exists.
        return '';
    }

    return (isset($parts['scheme']) ? $parts['scheme'] . '://' : '//') . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '')
         . pg_tr_encode_path($prefixed) . (isset($parts['query']) ? '?' . $parts['query'] : '');
}

/**
 * A JSON-LD text with every inLanguage value set to $language: the source
 * page's blocks name the source language, a page served in another site
 * language names that one. A text without inLanguage comes back as it was.
 *
 * @param string $json
 * @param string $language
 * @return string
 */
function pg_tr_jsonld_language($json, $language)
{
    $language = (string) $language;

    if (($language === '') || (strpos((string) $json, '"inLanguage"') === false)) {
        return (string) $json;
    }

    $value = substr(json_encode($language, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 1, -1);

    return (string) preg_replace_callback('~("inLanguage"\s*:\s*")(?:[^"\\\\]|\\\\.)*(")~', function ($m) use ($value) {
        return $m[1] . $value . $m[2];
    }, (string) $json);
}

/**
 * The last pass. For a page in the source language: the hreflang alternates
 * alone. For a page in a target language: the <html> language, the prefix on
 * every link to a page, canonical and og:url, og:locale, the alternates, and
 * the robots directive the language's index policy asks for.
 *
 * @param string $content
 * @return string
 */
function pg_tr_render_finalize($content)
{
    $source = pg_tr_source_language();
    $languages = pg_tr_languages();
    $targets = array();

    foreach ($languages as $code => $row) {
        if ($code !== $source) {
            $targets[$code] = $row;
        }
    }

    if (!$targets) {
        return $content;
    }

    // The canonical address of the page as the pipeline wrote it: the source
    // address, from which the alternates are derived. Unescaped here, so an
    // address with a query string is not escaped twice on its way out. A page
    // whose canonical link names another address (page.canonical_url) is
    // still this page: its own address is kept aside (pg_page_own_url()).
    $canonical = function_exists('pg_page_own_url') ? pg_page_own_url() : '';

    if (($canonical === '') && preg_match('~<link\s+rel="canonical"\s+href="([^"]+)"~i', $content, $m)) {
        $canonical = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    $active = pg_tr_active();
    $current = $active ? pg_tr_language() : $source;
    $noindex = false;
    $own_verdict = null;

    if (!$active) {
        // The page in its own language: the stored body carries the fixed
        // lang="en" of generate_style_code_from_tree(), which is wrong for
        // every site not written in English once the site says what its
        // language is.
        $content = preg_replace_callback('~<html\b([^>]*)>~i', function ($match) use ($source) {
            $attrs = $match[1];

            if (preg_match('~\slang=("|\')[^"\']*\1~i', $attrs)) {
                $attrs = preg_replace('~\slang=("|\')[^"\']*\1~i', ' lang="' . h($source) . '"', $attrs, 1);
            } else {
                $attrs .= ' lang="' . h($source) . '"';
            }

            return '<html' . $attrs . pg_tr_dir_attr($source, $attrs) . '>';
        }, $content, 1);
    }

    if ($active) {
        $row = $targets[$current];
        $prefix = pg_tr_prefix($current);

        // A protected mail link is a script by now and tears its paragraph
        // apart: these passes read the page with the links in place
        // (mail_links.php).
        $content = pg_tr_mail_links_pass($content, function ($content) use ($prefix, $current) {
            // The texts the widgets, the forms and the catalog printed from
            // the database (and the custom HTML blocks), swapped for their
            // translations before the links are rewritten.
            $content = pg_tr_render_db_texts($content);

            $content = pg_tr_rewrite_links($content, $prefix);

            // A link to a script of the visitor's has no language directory.
            $content = pg_tr_script_links($content, $current, pg_tr_visitor_scripts());

            // A Design Canvas picture drawn in this language in place of the
            // source's (includes/fn/picture_translation.php); the links are
            // root-relative by now. That one file is loaded, not the family:
            // every translated page comes by here.
            require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

            return pg_picture_tr_page_pass($content, $current);
        });

        // The language of the document. Unreviewed Google output is marked the
        // way the Cloud terms ask, with the source it was translated from. Asked
        // here, after the database texts: an article's or a product's page may
        // hold no other text from Google.
        $mt_google = pg_tr_render_google_drawn();
        $lang_value = $current . ($mt_google ? '-x-mtfrom-' . $source : '');

        $content = preg_replace_callback('~<html\b([^>]*)>~i', function ($match) use ($lang_value, $current) {
            $attrs = $match[1];

            if (preg_match('~\slang=("|\')[^"\']*\1~i', $attrs)) {
                $attrs = preg_replace('~\slang=("|\')[^"\']*\1~i', ' lang="' . h($lang_value) . '"', $attrs, 1);
            } else {
                $attrs .= ' lang="' . h($lang_value) . '"';
            }

            if (!preg_match('~\sdata-pg-lang=~i', $attrs)) {
                $attrs .= ' data-pg-lang="' . h($current) . '"';
            }

            return '<html' . $attrs . pg_tr_dir_attr($current, $attrs) . '>';
        }, $content, 1);

        // The line those terms ask for beside it. The file is read only for a
        // page that draws the line.
        if ($mt_google && defined('TRANSLATION_ATTRIBUTION') && ((int) TRANSLATION_ATTRIBUTION === 1)) {
            require_once(PG_FUNCTIONS_DIR . '/includes/translate/attribution.php');

            $content = pg_tr_attribution_add($content);
        }

        // A form that posts carries the language, so the script that handles
        // it answers in it (init.php reads pg_lang): its messages, its
        // redirect, the e-mail it sends.
        $hidden = '<input type="hidden" name="pg_lang" value="' . h($current) . '">';

        $content = preg_replace_callback('~<form\b[^>]*>~i', function ($match) use ($hidden) {
            return preg_match('~\smethod\s*=\s*("|\')?post~i', $match[0]) ? $match[0] . $hidden : $match[0];
        }, $content);

        // The addresses in structured data (JSON-LD): url and @id of this
        // site's pages point at the page in this language, and inLanguage
        // names it.
        $content = preg_replace_callback('~(<script\b[^>]*type=("|\')application/ld\+json\2[^>]*>)(.*?)(</script>)~is', function ($match) use ($prefix, $current) {
            $json = preg_replace_callback('~("(?:url|@id|item)"\s*:\s*")((?:[^"\\\\]|\\\\.)*)(")~', function ($m) use ($prefix) {
                $url = str_replace('\\/', '/', $m[2]);

                if (!preg_match('~^https?://~i', $url)) {
                    return $m[0];
                }

                $new = html_entity_decode(pg_tr_rewrite_url(h($url), $prefix, true), ENT_QUOTES | ENT_HTML5, 'UTF-8');

                return ($new === $url) ? $m[0] : $m[1] . str_replace('/', '\\/', $new) . $m[3];
            }, $match[3]);

            return $match[1] . pg_tr_jsonld_language($json, $current) . $match[4];
        }, $content);

        // og:url is a meta content, not a link attribute.
        $content = preg_replace_callback('~(<meta\s+property="og:url"\s+content=")([^"]*)(")~i', function ($m) use ($prefix) {
            return $m[1] . pg_tr_rewrite_url($m[2], $prefix, true) . $m[3];
        }, $content, 1);

        if ($row['og_locale'] !== '') {
            $content = preg_replace('~(<meta\s+property="og:locale"\s+content=")[^"]*(")~i', '${1}' . h($row['og_locale']) . '$2', $content, 1);
        }

        // Index policy: a language for visitors only, or one whose machine
        // output is not to be indexed until somebody has read it. Only the
        // page's own words weigh: the database texts swapped in above, a
        // list's records and the catalog are drawn in the source language
        // until translated and never keep the page out.
        $noindex = pg_tr_render_noindex((string) $row['index_policy'], pg_tr_render_body_flags()['reviewed'], pg_tr_render_counter('get'));

        if ($noindex) {
            if (preg_match('~<meta\s+name="robots"\s+content="([^"]*)"~i', $content, $rm)) {
                $follow = (stripos($rm[1], 'nofollow') !== false) ? 'nofollow' : 'follow';
                $content = preg_replace('~<meta\s+name="robots"\s+content="[^"]*"~i', '<meta name="robots" content="noindex, ' . $follow . '"', $content, 1);
            } else {
                $content = preg_replace('~</head>~i', '        <meta name="robots" content="noindex, follow">' . "\n" . '</head>', $content, 1);
            }
        }

        // Under the reviewed policy the answer depends on the page's own
        // words as drawn - shared components and menus included - which
        // sitemap.xml and the alternates on the other languages' pages
        // cannot draw to find out. It is kept for them (pg_tr_indexable()),
        // and the page names itself as an alternate by the answer kept, as
        // they do: an address that keeps none is offered nowhere. The answer
        // is the robots meta as it now stands, so a page the operator took
        // out of the search engines (page.noindex) answers noindex too.
        if (($row['index_policy'] === 'reviewed') && ($canonical !== '')) {
            $own_verdict = pg_tr_page_verdict_keep($canonical, $current, !pg_tr_robots_says_noindex($content));
        }
    }

    // The alternates: the source and x-default on the source, and every
    // enabled target whose address of the page the search engines may index
    // - the rule sitemap.xml follows; for the language being drawn, the
    // answer just kept. Only for an address that is a page and that the
    // search engines may index itself, and none at all when no other
    // language may be indexed.
    if (pg_tr_head_alternates_wanted($content, $canonical)) {
        $links = '';
        $source_url = pg_tr_alternate_url($canonical, $source);

        if ($source_url !== '') {
            $versions = array();

            foreach ($targets as $code => $row) {
                if ($active && ($code === $current)) {
                    // The answer just kept, through the rule the other
                    // pages and sitemap.xml read it by, so the set stays the
                    // same on every page that names it.
                    $indexable = pg_tr_index_decide((string) $row['index_policy'], $own_verdict);
                } else {
                    $indexable = pg_tr_indexable($row, $canonical, true);
                }

                if (!$indexable) {
                    continue;
                }

                $url = pg_tr_alternate_url($canonical, $code);

                if ($url !== '') {
                    $versions[$code] = $url;
                }
            }

            if ($versions) {
                $links .= '        <link rel="alternate" hreflang="' . h($source) . '" href="' . h($source_url) . '">' . "\n";

                foreach ($versions as $code => $url) {
                    $links .= '        <link rel="alternate" hreflang="' . h($code) . '" href="' . h($url) . '">' . "\n";
                }

                $links .= '        <link rel="alternate" hreflang="x-default" href="' . h($source_url) . '">' . "\n";
            }
        }

        if ($links !== '') {
            $content = preg_replace('~</head>~i', $links . '</head>', $content, 1);
        }
    }

    // A feed of the page (?rss=true) comes through here as well: it says its
    // language, and in a target language its addresses lead to the pages in
    // that language. Anything else passes unchanged.
    $feed_prefix = $active ? pg_tr_prefix($current) : '';

    $content = pg_tr_rss_localize($content, $current, $active ? function ($value) use ($feed_prefix) {
        return pg_tr_rewrite_url($value, $feed_prefix, true);
    } : null);

    return $content;
}

/**
 * A feed (RSS 2.0) in a language: the channel names the language with
 * <language>, unless it already does, and given a rewrite the addresses of
 * the channel and of its items - <link> and a permalink <guid> - are passed
 * through it. An enclosure is a file and keeps its address. Content that is
 * not an RSS document comes back unchanged. The self link
 * (atom:link href) is rewritten like the channel's link.
 *
 * @param string        $content
 * @param string        $language language code
 * @param callable|null $rewrite  takes an escaped address, returns one
 * @return string
 */
function pg_tr_rss_localize($content, $language, $rewrite = null)
{
    $content = (string) $content;

    if (!preg_match('~^\s*(?:<\?xml\b[^>]*\?>\s*)?<rss\b~i', $content)) {
        return $content;
    }

    if ($rewrite !== null) {
        $content = preg_replace_callback('~(<link>)([^<]*)(</link>)~i', function ($m) use ($rewrite) {
            return $m[1] . call_user_func($rewrite, $m[2]) . $m[3];
        }, $content);

        // The feed's own address (atom:link rel="self").
        $content = preg_replace_callback('~(<atom:link\b[^>]*\bhref=")([^"]*)(")~i', function ($m) use ($rewrite) {
            return $m[1] . call_user_func($rewrite, $m[2]) . $m[3];
        }, $content);

        // A guid is an address unless it says otherwise: isPermaLink
        // defaults to true.
        $content = preg_replace_callback('~(<guid\b([^>]*)>)([^<]*)(</guid>)~i', function ($m) use ($rewrite) {
            if (preg_match('~\bisPermaLink\s*=\s*("|\')false\1~i', $m[2])) {
                return $m[0];
            }

            return $m[1] . call_user_func($rewrite, $m[3]) . $m[4];
        }, $content);
    }

    $language = trim((string) $language);

    if (($language === '') || !preg_match('~<channel\b[^>]*>~i', $content, $open, PREG_OFFSET_CAPTURE)) {
        return $content;
    }

    // The channel's own elements are the ones before its first item.
    $start = $open[0][1] + strlen($open[0][0]);
    $first_item = stripos($content, '<item', $start);
    $head = ($first_item === false) ? substr($content, $start) : substr($content, $start, $first_item - $start);

    if (stripos($head, '<language>') !== false) {
        return $content;
    }

    $element = '<language>' . h($language) . '</language>';
    $description = stripos($head, '</description>');

    if ($description === false) {
        return substr($content, 0, $start) . $element . substr($content, $start);
    }

    $eol = (strpos($content, "\r\n") !== false) ? "\r\n" : "\n";
    $indent = preg_match('~([ \t]*)<description>~i', $head, $im) ? $im[1] : '';
    $at = $start + $description + strlen('</description>');

    return substr($content, 0, $at) . $eol . $indent . $element . substr($content, $at);
}

/**
 * A menu item's name in the current language (get_menu_content(),
 * get_menu_sequence()).
 */
function pg_tr_menu_label($name)
{
    return pg_tr_render_text($name, 'text');
}
