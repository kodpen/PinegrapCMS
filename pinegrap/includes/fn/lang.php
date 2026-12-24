<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * lang() and the readers of the language files it depends on, the choice of
 * the software language from config.php and the config row, and the language
 * a site log line is written in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: the translation function and its loader.
//
// Loaded by functions.php through require_once. get_file.php, which the
// router dispatches without functions.php, loads it on its own together with
// includes/fn/lang_files.php (the compiled cache helpers pg_lang_map() uses)
// and calls pg_software_language_define() for the constant init.php sets.

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The software language a request without a chosen language speaks, in the
// order init.php reads it: the language config.php enforces, else the one
// the site settings store (config.software_language; "undefined" is what an
// old settings screen saved for none), else config.php's default. '' when
// none is set, and lang() then speaks English.
function pg_software_language_pick($enforcement, $stored, $default)
{
    foreach (array($enforcement, $stored, $default) as $code) {
        $code = (string) $code;

        if (($code !== '') && ($code !== 'undefined')) {
            return $code;
        }
    }

    return '';
}

// The software language a settings save has just switched the panel to, ''
// when it keeps speaking $current (lang(array('info' => true))). $stored is
// config.software_language after the save; with nothing set anywhere lang()
// speaks English, so that is the language then. The page behind the Site
// Settings dialog was drawn in $current, and the dialog reloads it when this
// names another one.
function pg_software_language_changed($current, $enforcement, $stored, $default)
{
    $next = pg_software_language_pick($enforcement, $stored, $default);

    if ($next === '') {
        $next = 'en';
    }

    return ($next === (string) $current) ? '' : $next;
}

// Defines SOFTWARE_LANGUAGE for a request that does not pass through
// init.php, from config.php's constants and $stored, the config row's
// software_language. Nothing changes when the constant is already defined.
function pg_software_language_define($stored = '')
{
    if (defined('SOFTWARE_LANGUAGE')) {
        return;
    }

    $code = pg_software_language_pick(
        defined('ENFORCEMENT_SOFTWARE_LANGUAGE') ? ENFORCEMENT_SOFTWARE_LANGUAGE : '',
        $stored,
        defined('DEFAULT_SOFTWARE_LANGUAGE') ? DEFAULT_SOFTWARE_LANGUAGE : ''
    );

    if ($code !== '') {
        define('SOFTWARE_LANGUAGE', $code);
    }
}

// The language map kept as shards in $dir (includes/local/<code>/): every
// *.json there in name order, merged; null when $dir is not a folder or holds
// no shard, so the caller falls back to the single <code>.json file. A shard
// that is not valid JSON is skipped, as a broken single file is.
function pg_lang_read_folder($dir)
{
    $dir = rtrim((string) $dir, '/\\');

    if (($dir === '') || !is_dir($dir)) {
        return null;
    }

    $files = glob($dir . '/*.json');

    if (!is_array($files) || (count($files) === 0)) {
        return null;
    }

    sort($files, SORT_STRING);

    $map = array();

    foreach ($files as $file) {
        $decoded = @json_decode((string) @file_get_contents($file), true);

        if (!is_array($decoded)) {
            continue;
        }

        foreach ($decoded as $key => $value) {
            $map[$key] = $value;
        }
    }

    return $map;
}

// Where language $code keeps its wording under $local (by default
// includes/local): its folder of shards when that holds a *.json, else its
// single <code>.json; null when it has neither, or when $code is not a plain
// name (no path may be built from it). A <code>.json left beside a folder by
// an update that could not delete it is never read: the folder wins.
function pg_lang_source($code, $local = null)
{
    $code = (string) $code;

    if (!preg_match('/^[A-Za-z0-9_-]{1,32}$/', $code)) {
        return null;
    }

    $local = rtrim(($local === null) ? PG_FUNCTIONS_DIR . '/includes/local' : (string) $local, '/\\');

    $shards = glob($local . '/' . $code . '/*.json');

    if (is_array($shards) && (count($shards) > 0)) {
        return $local . '/' . $code;
    }

    return is_file($local . '/' . $code . '.json') ? $local . '/' . $code . '.json' : null;
}

// Every file language $source (a folder of shards or a single file) is read
// from, file name => array(mtime, size), for pg_lang_cache_signature().
function pg_lang_source_stats($source)
{
    $files = is_dir($source) ? glob(rtrim($source, '/\\') . '/*.json') : array($source);
    $stats = array();

    foreach ((is_array($files) ? $files : array()) as $file) {
        $stat = @stat($file);

        if (is_array($stat)) {
            $stats[basename($file)] = array($stat['mtime'], $stat['size']);
        }
    }

    return $stats;
}

// The map in compiled cache file $path when it was built from files with
// $signature; null when there is no such file, it does not parse, or the
// language files changed since it was written.
function pg_lang_cache_read($path, $signature)
{
    if (!is_file($path)) {
        return null;
    }

    try {
        $data = @include $path;
    } catch (Throwable $e) {
        return null;
    }

    if (!is_array($data) || !isset($data['signature'], $data['map']) || !is_array($data['map'])
        || ((string) $data['signature'] !== (string) $signature)) {
        return null;
    }

    return $data['map'];
}

// Writes the compiled cache of $map to $path through a temporary file and
// rename(), so a request never includes a half-written file, and drops the
// old copy from opcache (which may not check file times at all). false when
// the folder is missing or does not take the file: lang() then decodes the
// JSON each request, as it did before the cache. The write answers, not
// is_writable(): PHP on Windows calls a folder with the read-only attribute
// (set by OneDrive and Explorer, enforced by nothing) closed.
function pg_lang_cache_write($path, $signature, array $map)
{
    if (!is_dir(dirname($path))) {
        return false;
    }

    if (!pg_lang_write_file($path, pg_lang_cache_text($signature, $map))) {
        return false;
    }

    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($path, true);
    }

    return true;
}

// The wording of language $code as lang() reads it, key => text, from where
// pg_lang_source() finds it. Every reader of a language file goes through
// here, so none of them can read a stale single file beside the folder.
// array() when the language has no file, or its single file does not decode.
//
// Decoding the Turkish shards (about 2.8 MB of JSON) costs every request
// tens of milliseconds, so the map is also compiled into a PHP array in
// $temp (by default data/temp) and read from there while its signature
// matches the language files' names, times and sizes. A caller that names
// its own $local gets the cache only when it names a $temp as well.
function pg_lang_map($code, $local = null, $temp = null)
{
    $source = pg_lang_source($code, $local);

    if ($source === null) {
        return array();
    }

    $cache = (($local === null) || ($temp !== null)) ? pg_lang_cache_path($code, $temp) : null;
    $signature = '';

    if ($cache !== null) {
        $signature = pg_lang_cache_signature(pg_lang_source_stats($source));
        $map = pg_lang_cache_read($cache, $signature);

        if ($map !== null) {
            return $map;
        }
    }

    $map = is_dir($source) ? pg_lang_read_folder($source) : @json_decode((string) @file_get_contents($source), true);

    if (!is_array($map)) {
        return array();
    }

    if ($cache !== null) {
        pg_lang_cache_write($cache, $signature, $map);
    }

    return $map;
}

// The site language lang() speaks before the software language: one held for
// a part of the request (pg_tr_hold_language()), else the page's
// (FRONTEND_LANGUAGE); '' for none, or while pg_tr_suspend() holds the
// request in the software language for staff text.
function pg_lang_frontend_language()
{
    if (function_exists('pg_tr_suspend') && pg_tr_suspend()) {
        return '';
    }

    $held = function_exists('pg_tr_held_language') ? pg_tr_held_language() : '';

    if ($held !== '') {
        return $held;
    }

    return (defined('FRONTEND_LANGUAGE') && FRONTEND_LANGUAGE) ? (string) FRONTEND_LANGUAGE : '';
}

// The language the software speaks by itself: the one config.php enforces,
// else the settings', else English. A page or a held language is not asked.
function pg_software_language_spoken()
{
    if (defined('ENFORCEMENT_SOFTWARE_LANGUAGE') && ENFORCEMENT_SOFTWARE_LANGUAGE) {
        return (string) ENFORCEMENT_SOFTWARE_LANGUAGE;
    }

    return (defined('SOFTWARE_LANGUAGE') && SOFTWARE_LANGUAGE) ? (string) SOFTWARE_LANGUAGE : 'en';
}

/**
 * Marks that a page of the site is being drawn for as long as the object
 * lives, whoever asked for it: the panel's preview, a campaign, the job. Each
 * mark keeps whether the request was already held for staff text
 * (pg_tr_suspend()) when the page began: an e-mail's page is drawn that way
 * and is still written in the site's language, while a line for the staff
 * begun inside a page is not.
 */
final class PgPageDrawing
{
    private static $begun = array();

    public function __construct()
    {
        self::$begun[] = function_exists('pg_tr_suspend') && pg_tr_suspend();
    }

    public function __destruct()
    {
        array_pop(self::$begun);
    }

    /**
     * @return bool|null null while no page is drawn, else whether the
     *                   innermost one began inside staff text
     */
    public static function inside_staff_text()
    {
        return self::$begun ? self::$begun[count(self::$begun) - 1] : null;
    }
}

/**
 * Whether the request is a visitor's: a page of the site, a script its forms
 * and links go to (pg_tr_request_scripts()), or an api.php action open to
 * visitors, which api.php says itself. The panel, a job, the API and a
 * payment service's message are not.
 *
 * @param bool|null $set what api.php found; null to ask
 * @return bool
 */
function pg_visitor_request($set = null)
{
    static $visitor = null;

    if ($set !== null) {
        $visitor = (bool) $set;
    } elseif ($visitor === null) {
        $visitor = !defined('PG_API_ENTRY') && function_exists('waf_script_name')
            && function_exists('pg_tr_request_scripts')
            && in_array(waf_script_name(), pg_tr_request_scripts(), true);
    }

    return $visitor;
}

/**
 * The language the text being written is in, for what does not depend on the
 * software having texts for it: the separators of a figure
 * (pg_number_separators()), a country's name and the order of names. A held
 * language or a translated page's comes first; a page in the site's source
 * language has that one, where lang() speaks the panel's. Everything else,
 * and a line written for the staff, has the panel's language.
 *
 * @return string
 */
function pg_page_language()
{
    $language = pg_lang_frontend_language();

    if ($language !== '') {
        return $language;
    }

    // With no source language chosen the pages are in the panel's.
    if (!defined('TRANSLATION_SOURCE_CHOSEN') || !TRANSLATION_SOURCE_CHOSEN || !function_exists('pg_tr_suspend')) {
        return pg_software_language_spoken();
    }

    $drawing = PgPageDrawing::inside_staff_text();
    $page = pg_tr_suspend() ? ($drawing === true) : (($drawing !== null) || pg_visitor_request());

    return $page ? pg_tr_source_language() : pg_software_language_spoken();
}

// Software localization / translation helper.
// Usage scenarios:
//   echo lang('Hello World');
//   echo lang(array('string' => 'Hello {var:1}', 'vars' => array('World')));
//   echo lang(array('string' => 'Welcome {var:1|c}', 'vars' => array('john doe'))); // capitalize variable
//   echo lang(array('string' => 'Count: {var:1}', 'vars' => 5));
//   $lang = lang(array('info' => true)); // returns enforced or configured SOFTWARE_LANGUAGE (e.g. 'en' or 'tr')
//   echo lang(array('string' => 'Save', 'language' => 'tr')); // one language explicitly
//   $tr = lang(array('string' => 'Save', 'language' => 'tr', 'if_known' => true)); // the file's wording, null when it has none
//
// Notes:
// - Works on PHP 7.1 up to PHP 8.6.
// - Reads a language through pg_lang_map(): its shards in includes/local/{lang}/, else includes/local/{lang}.json.
// - If mbstring is not available, falls back to single-byte string helpers.
// - in english language file you can overwrite strings.
function lang($properties = false)
{
    static $translations = array(); // cache translations per language

    // Helper: safe multibyte case conversion with fallbacks
    $safe_case = function ($text, $mode) {
        if (!is_string($text)) {
            $text = (string) $text;
        }
        if (function_exists('mb_convert_case')) {
            switch ($mode) {
                case 'title':
                    return mb_convert_case($text, MB_CASE_TITLE, "UTF-8");
                case 'upper':
                    return mb_convert_case($text, MB_CASE_UPPER, "UTF-8");
                case 'lower':
                    return mb_convert_case($text, MB_CASE_LOWER, "UTF-8");
                default:
                    return $text;
            }
        }
        // Fallbacks when mbstring not available
        switch ($mode) {
            case 'title':
                return ucwords(strtolower($text));
            case 'upper':
                return strtoupper($text);
            case 'lower':
                return strtolower($text);
            default:
                return $text;
        }
    };

    // If explicit info request (get current software language)
    if (is_array($properties) && isset($properties['info'])) {
        // A front-end page drawn in another language (router.php found a
        // language prefix) speaks that language, whatever the panel is set to;
        // so does a part of the request held in one (pg_tr_hold_language()).
        if (pg_lang_frontend_language() !== '') {
            return pg_lang_frontend_language();
        }
        if (defined('ENFORCEMENT_SOFTWARE_LANGUAGE') && ENFORCEMENT_SOFTWARE_LANGUAGE) {
            return ENFORCEMENT_SOFTWARE_LANGUAGE;
        }
        if (defined('SOFTWARE_LANGUAGE') && SOFTWARE_LANGUAGE) {
            return SOFTWARE_LANGUAGE;
        }
        return 'en';
    }

    // Normalize input: allow lang('text') or lang(array(...))
    $string = '';
    $vars = null;
    $suffixes = null;
    if (is_array($properties)) {
        if (isset($properties['string'])) {
            $string = (string) $properties['string'];
        }
        if (isset($properties['vars'])) {
            $vars = $properties['vars'];
        }
        if (isset($properties['suffix'])) {
            $suffixes = $properties['suffix'];
        }
    } else {
        // properties may be scalar string or null/false
        $string = ($properties === null || $properties === false) ? '' : (string) $properties;
    }

    // quick return for empty string
    if ($string === '') {
        return '';
    }

    // Determine selected language (en default). A front-end page drawn in
    // another language comes first: the enforced language is the panel's.
    $selected_software_language = 'en';
    $frontend_language_selected = false;
    if (pg_lang_frontend_language() !== '') {
        $selected_software_language = pg_lang_frontend_language();
        $frontend_language_selected = true;
    } elseif (defined('ENFORCEMENT_SOFTWARE_LANGUAGE') && ENFORCEMENT_SOFTWARE_LANGUAGE) {
        $selected_software_language = ENFORCEMENT_SOFTWARE_LANGUAGE;
    } elseif (defined('SOFTWARE_LANGUAGE') && SOFTWARE_LANGUAGE) {
        $selected_software_language = SOFTWARE_LANGUAGE;
    }

    // A caller may ask for one language explicitly - the source language of
    // the site, say, to recognise a label the designer saved in it.
    if (is_array($properties) && isset($properties['language']) && is_string($properties['language'])
        && preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $properties['language'])) {
        $selected_software_language = $properties['language'];
        $frontend_language_selected = false;
    }

    // Load translations for language (cache)
    if (!isset($translations[$selected_software_language])) {
        // The shards in includes/local/<code>/, else includes/local/<code>.json;
        // an empty map when the language has neither or it does not decode.
        // Without OPcache the map would be some 20 MB of the request, so a
        // word is then read from the language's index (an object).
        $translations[$selected_software_language] = pg_lang_index_open($selected_software_language) ?: pg_lang_map($selected_software_language);
    }

    $known = is_array($translations[$selected_software_language])
        ? (isset($translations[$selected_software_language][$string]) ? $translations[$selected_software_language][$string] : null)
        : pg_lang_index_word($translations[$selected_software_language], $string);

    // if_known: the wording the language's file has for the string, or null
    // when the file does not know it - nothing filled in.
    if (is_array($properties) && !empty($properties['if_known'])) {
        return $known;
    }

    // If translation exists, replace string
    if ($known !== null) {
        $string = $known;
    } elseif ($frontend_language_selected && function_exists('pg_tr_ui_text')) {
        // A front-end page in a language with no language file: the site's
        // own translation of the wording, while it has one.
        $ui_template = pg_tr_ui_text($string);
        if ($ui_template !== null) {
            $string = $ui_template;
        }
    }


    // Fill the placeholders in one strtr() pass, so a value that itself holds
    // placeholder text ("{var:2}", "{suffix}") is printed as it is, and a
    // modifier changes only its own placeholder:
    //   {var:N} the value; {var:N|c} {var:N|u} {var:N|l} (or {var|N|c}...)
    //   title, upper or lower case; {var|c} {var|u} {var|l} the first value;
    //   {suffix:N} a suffix; {suffix} the first suffix.
    // Plain {var} is left alone: JavaScript templates fill it in the browser.
    $pairs = array();

    if ($vars !== null) {
        // A single scalar is the first value.
        if (!is_array($vars)) {
            $vars = array($vars);
        }

        $modes = array('c' => 'title', 'u' => 'upper', 'l' => 'lower');

        foreach ($vars as $index => $value) {
            if (!is_int($index)) {
                continue;
            }

            $pos = $index + 1;
            $value = is_array($value) ? 'Array' : (string) $value;
            $pairs['{var:' . $pos . '}'] = $value;

            foreach ($modes as $modifier => $mode) {
                $cased = $safe_case($value, $mode);
                $pairs['{var:' . $pos . '|' . $modifier . '}'] = $cased;
                $pairs['{var|' . $pos . '|' . $modifier . '}'] = $cased;

                if ($pos === 1) {
                    $pairs['{var|' . $modifier . '}'] = $cased;
                }
            }
        }
    }

    if ($suffixes !== null) {
        if (!is_array($suffixes)) {
            $suffixes = array($suffixes);
        }

        foreach ($suffixes as $index => $suffix) {
            if (is_int($index)) {
                $pairs['{suffix:' . ($index + 1) . '}'] = is_array($suffix) ? 'Array' : (string) $suffix;
            }
        }

        $pairs['{suffix}'] = (isset($suffixes[0]) && !is_array($suffixes[0])) ? (string) $suffixes[0] : '';
    }

    if (count($pairs) > 0) {
        $string = strtr($string, $pairs);
    }

    return $string;
}

/**
 * A site log line written by a request a visitor makes. A page drawn in
 * another site language (FRONTEND_LANGUAGE) would write the line in that
 * language; the log is read in the panel, so the line takes the software
 * language like the panel's own lines. Where the translation module is not
 * loaded (get_file.php) the language is named instead of held.
 *
 * @param array $properties lang()'s array form ('string', 'vars', 'suffix').
 * @return string
 */
function pg_log_lang($properties)
{
    $held = function_exists('pg_tr_suspend');

    if ($held) {
        pg_tr_suspend(true);
    } elseif (defined('FRONTEND_LANGUAGE') && FRONTEND_LANGUAGE) {
        $properties['language'] = (defined('ENFORCEMENT_SOFTWARE_LANGUAGE') && ENFORCEMENT_SOFTWARE_LANGUAGE)
            ? ENFORCEMENT_SOFTWARE_LANGUAGE
            : ((defined('SOFTWARE_LANGUAGE') && SOFTWARE_LANGUAGE) ? SOFTWARE_LANGUAGE : 'en');
    }

    $text = lang($properties);

    if ($held) {
        pg_tr_suspend(false);
    }

    return $text;
}

/**
 * Runs a builder of staff text (an e-mail to the moderators, the store or
 * the operator) that a visitor's request sends. A page or form in another
 * site language (FRONTEND_LANGUAGE, pg_lang) would turn its lang() calls
 * into that language; staff read the software language, so the builder runs
 * while pg_tr_suspend() holds, and the hold is let go even when it throws.
 * A page the builder draws gets no cookie notice (pg_consent_without_notice()).
 *
 * @param callable $build
 * @return mixed what the builder returns
 */
function pg_staff_lang(callable $build)
{
    $held = function_exists('pg_tr_suspend');

    if ($held) {
        pg_tr_suspend(true);
    }

    try {
        return function_exists('pg_consent_without_notice') ? pg_consent_without_notice($build) : $build();
    } finally {
        if ($held) {
            pg_tr_suspend(false);
        }
    }
}

// One key's wording in a shard's text, null when the shard does not know it.
// A shard keeps a key and its value on one line (pg_lang_file_encode()), so
// one word of a language is read without decoding the file or its language.
function pg_lang_shard_wording($text, $key)
{
    $text = (string) $text;
    $start = strpos($text, "\n    " . json_encode((string) $key, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS) . ': ');

    if ($start === false) {
        return null;
    }

    $end = strpos($text, "\n", $start + 1);
    $line = ($end === false) ? substr($text, $start) : substr($text, $start, $end - $start);
    $pair = json_decode('{' . rtrim(trim($line), ',') . '}', true);

    return (is_array($pair) && isset($pair[$key]) && is_string($pair[$key])) ? $pair[$key] : null;
}

/**
 * A built-in text's wording in one language, the English text when the
 * language has none. Only the text's own line is read, the language is not
 * loaded.
 *
 * @param string $string the English text, a literal lang() is called with too
 * @param string $code   an offered language
 * @return string
 */
function pg_lang_wording($string, $code)
{
    $string = (string) $string;
    $source = pg_lang_source($code);

    // A language kept in one file (English, its few changed texts) is small.
    $word = (($source !== null) && is_dir($source))
        ? pg_lang_shard_wording((string) @file_get_contents($source . '/' . pg_lang_shard_of($string) . '.json'), $string)
        : lang(array('string' => $string, 'language' => (string) $code, 'if_known' => true));

    return (is_string($word) && (trim($word) !== '')) ? $word : $string;
}

/**
 * A built-in text as it may have been stored: the English text, then its
 * wording in every offered language, each once. The panel's language can be
 * switched, so a stored word is recognised by all of them, never by lang()
 * of the request alone. Only the word's own line of each language is read:
 * the maps of all languages together take tens of megabytes.
 *
 * @param string $string the English text, a literal lang() is called with too
 * @return string[]
 */
function pg_lang_wordings($string)
{
    static $cache = array();

    $string = (string) $string;

    if (isset($cache[$string])) {
        return $cache[$string];
    }

    $words = array($string);

    foreach (array_keys(pg_software_languages()) as $code) {
        $words[] = pg_lang_wording($string, $code);
    }

    $cache[$string] = array_values(array_unique($words));

    return $cache[$string];
}

/**
 * A text a settings form posted, as it is stored: '' for the built-in one,
 * so it follows the language and a later wording. The panel's language may
 * have been switched while the form was open, so the built-in text of the
 * language the form was drawn in counts as untouched too. A stored text sent
 * back as it was stays stored, even one that is a built-in text; another
 * language's built-in text was put there by hand and is kept.
 *
 * @param string   $value    the posted text, normalised as it is stored
 * @param string   $stored   the text stored now, '' for the built-in one
 * @param mixed    $drawn    the posted language the form was drawn in
 * @param callable $built_in the built-in text of a language code, normalised
 *                           like $value
 * @param string   $language the language of the request that saves
 * @return string
 */
function pg_built_in_text_posted($value, $stored, $drawn, callable $built_in, $language)
{
    if (($value === '') || ($value === $stored)) {
        return $value;
    }

    $codes = array((string) $language);

    if (pg_software_language_offered($drawn)) {
        $codes[] = $drawn;
    }

    foreach (array_unique($codes) as $code) {
        if (($code !== '') && ($value === $built_in($code))) {
            return '';
        }
    }

    return $value;
}

/**
 * The note under a settings text that is stored as the site's own but is a
 * built-in text of some language, word for word: such a text no longer
 * follows the language. It is not changed unasked; the note says how.
 *
 * @param string $stored  the stored text, '' for the built-in one
 * @param string $english the built-in text in English
 * @return string HTML, '' when there is nothing to say
 */
function pg_built_in_text_note($stored, $english)
{
    if (($stored === '') || !in_array($stored, pg_lang_wordings($english), true)) {
        return '';
    }

    return '<div class="form-text">' . lang('This is a built-in text saved as the site\'s own, so it stays in this language. Empty the box and save to use the built-in text again.') . '</div>';
}

/**
 * Runs a builder of text for somebody outside the panel (a customer, a
 * volunteer, a comment's watcher) whose own language is not known, in the
 * site's source language. Whoever makes the request (a member of staff, the
 * general job, another visitor on a translated page) lends the text neither
 * the panel's language nor their own. The request gets its language back
 * after, even when the builder throws.
 *
 * @param callable $build
 * @param bool     $own   the request may be the reader's own: a page of
 *                        theirs in another site language keeps its language
 * @return mixed what the builder returns
 */
function pg_site_lang(callable $build, $own = false)
{
    if ($own && function_exists('pg_tr_active') && pg_tr_active()) {
        return $build();
    }

    return function_exists('pg_tr_hold_language') ? pg_tr_hold_language(pg_tr_source_language(), $build) : $build();
}

/**
 * The language of a page that only somebody outside the panel opens, by a
 * link they were mailed: the one its address names (pg_lang), otherwise the
 * site's source language, which the mail was written in (pg_site_lang()).
 * Without it lang() would answer in the panel's language. Such a page calls
 * this right after init.php, before its first lang(); what it writes for the
 * staff stays in theirs through pg_staff_lang() and pg_log_lang(). A page a
 * signed-in customer or the staff open too does not call it.
 *
 * @return string the language taken
 */
function pg_guest_page_language()
{
    if (pg_tr_active()) {
        return pg_tr_language();
    }

    // Defined, not held: a held language counts as a translated page
    // (pg_tr_active()), whose addresses and texts would be rewritten.
    if (!defined('FRONTEND_LANGUAGE')) {
        define('FRONTEND_LANGUAGE', pg_tr_source_language());
    }

    return pg_tr_source_language();
}

/**
 * The lang and dir attributes of a page's <html>, with a leading space; dir
 * only for a language written from right to left.
 *
 * @param string|null $code null for the language lang() answers in
 * @return string
 */
function pg_guest_page_html_attrs($code = null)
{
    $code = ($code === null) ? (string) lang(array('info' => '')) : (string) $code;
    $code = ($code !== '') ? $code : 'en';

    pg_tr_load();
    $known = pg_tr_known_languages();

    return ' lang="' . h($code) . '"' . ((isset($known[$code]) && ($known[$code][5] === 1)) ? ' dir="rtl"' : '');
}
