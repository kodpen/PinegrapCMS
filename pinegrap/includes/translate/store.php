<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - the store: texts, their hashes, the translations of
 * a language, where a text is used, and the languages themselves.
 *
 * The unit is the text (a segment). Every source text is normalised, its
 * SHA-1 is its key, and it is kept once in translation_strings however many
 * pages carry it. A translation is one row per string and language. Nothing
 * here touches a page: the engines and the panel only write to these tables.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// Untranslated texts of a request asked for one by one before all of the
// language's are read at once (pg_tr_untranslated_in_use()).
define('PG_TR_UNTRANSLATED_SINGLE_READS', 10);

/* ---------------------------------------------------------------------------
   Normalisation and hashing
   --------------------------------------------------------------------------- */

/**
 * The canonical form of a text, the one that is hashed and shown.
 *
 * Whitespace is trimmed and collapsed. An inline text (a heading's words
 * with a <strong> in them) is additionally reduced to the inline tags the
 * editor itself allows, with its text nodes escaped the way the editor
 * escapes them, so two spellings of the same markup are one segment.
 *
 * @param string $text
 * @param string $format text | inline
 * @return string
 */
function pg_tr_normalize($text, $format = 'text')
{
    $text = (string) $text;
    $text = str_replace(array("\r\n", "\r"), "\n", $text);
    $text = preg_replace('/[ \t\x0B\f]+/u', ' ', $text);
    $text = preg_replace('/ *\n */u', "\n", $text);
    $text = trim($text);

    if ($text === '') {
        return '';
    }

    if ($format === 'inline') {
        // Line breaks inside inline markup are spaces to the browser.
        $text = preg_replace('/\s*\n\s*/u', ' ', $text);

        if ((strpos($text, '<') !== false) || (strpos($text, '&') !== false)) {
            $text = pg_tr_clean_inline($text);
        }
    }

    return $text;
}

/**
 * The key of a text: the format is part of it, because "Welcome" as plain
 * text and "Welcome" as inline markup are escaped differently on output.
 */
function pg_tr_hash($normalized, $format = 'text')
{
    return sha1($format . "\n" . $normalized);
}

/**
 * Whether a text is worth translating: it has letters, it is not only a
 * token the renderer fills in later, it is not a data value
 * (pg_tr_data_value()), and it is not placeholder Latin.
 */
function pg_tr_translatable($text)
{
    if (pg_tr_data_value($text)) {
        return false;
    }

    $plain = trim(strip_tags((string) $text));

    if ($plain === '') {
        return false;
    }

    // ^^field^^ tokens and {var:1} placeholders are data, not words.
    $plain = preg_replace('/\^\^[a-z0-9_]+\^\^(%%[^%]*%%)?/i', '', $plain);
    $plain = preg_replace('/\{[a-z_]+(:[0-9]+)?(\|[a-z])?\}/i', '', $plain);

    // A code - a product's stock code, a model number (D10, KT-1, M20/B) - is
    // one word of capitals and digits with a digit in it, and an engine
    // would only spoil it.
    if (preg_match('/^[\p{Lu}0-9._\/-]+$/u', trim($plain)) && preg_match('/[0-9]/', $plain)) {
        return false;
    }

    if (!preg_match('/\p{L}/u', $plain)) {
        return false;
    }

    return !pg_tr_placeholder_latin($plain);
}

/**
 * Whether a text is a value kept as text rather than words: a data: URI (an
 * inline SVG icon, an image), a JSON object or array, or code that makes up
 * the whole value. A form record or a field holds such values, and an
 * engine has nothing to translate in them: it answers with the value itself
 * or breaks it. Read on the raw value, markup included, since stripping the
 * tags would leave "data:image/svg+xml," or a script's statements behind as
 * words. Only whole values are data: a sentence with inline <code> or
 * <kbd>, or one that names a <script> tag, is still a sentence. A lone
 * address (a URL, an e-mail address) is not data either: a site can give a
 * language its own address, and a reviewed translation of it has to keep
 * being drawn.
 *
 * @param string $text
 * @return bool
 */
function pg_tr_data_value($text)
{
    $value = trim((string) $text);

    if ($value === '') {
        return false;
    }

    // data:[<media type>][;<parameter>]...,<data> - the media type and the
    // comma tell it from a label such as "Data: 2024".
    if (preg_match('~^data:(?:[a-z0-9!#$&^_.+-]+/[a-z0-9!#$&^_.+-]+)?(?:;[^,;\s]*)*,~i', $value)) {
        return true;
    }

    if ((($value[0] === '{') || ($value[0] === '[')) && is_array(json_decode($value, true))) {
        return true;
    }

    // Code inside <code> or <kbd> sits in a sentence (both are inline tags,
    // so the paragraph arrives as one value): such a value is words. So is
    // a text with a {var:1} placeholder, which the site fills into its own
    // sentences ("Showing {var:1} of {var:2}" would read as CSS rules).
    if ((preg_replace('~<(code|kbd)\b[^>]*>.*?</\1>~is', '', $value) !== $value)
        || preg_match('~\{var:\d+\}~', $value)) {
        return false;
    }

    // Code, on whole values only: a script or style element that opens and
    // closes the value; a function statement; an arrow function assigned to
    // a name; a call whose argument is a function or an arrow with a block;
    // a declaration whose call takes an arrow; one or more CSS rules with an
    // ASCII selector and ASCII property names. An inline text has its >
    // escaped, hence the &gt; spellings. Each pattern is anchored at both
    // ends, so a sentence that names a tag or holds an arrow stays words.
    $patterns = array(
        '~^<(script|style)\b[^>]*>.*</\1>$~is',
        '~^(?:(?:var|let|const)\s+)?(?:[\w$.]+\s*=\s*)?(?:async\s+)?function\b\s*[\w$]*\s*\([^()]*\)\s*\{.*\}\s*;?$~is',
        '~^(?:(?:var|let|const)\s+)?[\w$.]+\s*=\s*(?:async\s*)?(?:\([^()]*\)|[\w$]+)\s*=(?:>|&gt;).*[;}]$~is',
        '~^(?:(?:var|let|const)\s+[\w$]+\s*=\s*)?[\w$.]+\s*\(.*(?:\bfunction\b\s*[\w$]*\s*\([^()]*\)\s*|=(?:>|&gt;)\s*)\{.*\}\s*\)\s*;?$~is',
        '~^(?:var|let|const)\s+[\w$]+\s*=\s*[\w$.]+\s*\(.*=(?:>|&gt;).*\)\s*;$~is',
        '~^(?:[a-z0-9_.#*:\[\]="\' >+\~,()-]+\{\s*(?:[a-z-]+\s*:\s*[^{};]+;\s*)*[a-z-]+\s*:\s*[^{};]+;?\s*\}\s*)+$~i',
    );

    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $value)) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a text is placeholder Latin, the "Lorem ipsum dolor sit amet" a
 * template or a demo fills its places with. An engine has nothing to
 * translate in it: it answers with half-Latin, half-made-up words in the
 * target language, so the text is shown as written in every language. Read
 * on the longer words (four letters or more), most of which have to come
 * from the generators' vocabulary: "Ad", "et" or "in" alone say nothing.
 *
 * @param string $plain text without tags
 * @return bool
 */
function pg_tr_placeholder_latin($plain)
{
    static $vocabulary = null;

    if ($vocabulary === null) {
        $vocabulary = array_flip(explode(' ',
            'accumsan adipiscing aenean aliqua aliquam aliquet aliquip amet anim ante aptent arcu auctor augue aute '
            . 'bibendum blandit cillum class commodo condimentum congue consectetur consequat conubia convallis cras '
            . 'cubilia culpa cupidatat curabitur curae cursus dapibus deserunt diam dictum dictumst dignissim dolor '
            . 'dolore donec duis efficitur egestas eget eiusmod eleifend elementum elit enim erat eros esse etiam '
            . 'euismod excepteur exercitation facilisi facilisis fames faucibus felis fermentum feugiat finibus '
            . 'fringilla fugiat fusce gravida habitant habitasse hendrerit himenaeos iaculis imperdiet inceptos '
            . 'incididunt integer interdum ipsum irure justo labore laboris laborum lacinia lacus laoreet lectus '
            . 'libero ligula litora lobortis lorem luctus maecenas magna magnis malesuada massa mattis mauris maximus '
            . 'metus minim molestie mollis montes morbi nascetur natoque neque netus nibh nisi nisl nostra nostrud '
            . 'nulla nullam nunc occaecat odio officia orci ornare pariatur parturient pellentesque penatibus '
            . 'pharetra phasellus placerat platea porta porttitor posuere potenti praesent pretium primis proident '
            . 'proin pulvinar purus quam quis quisque reprehenderit rhoncus ridiculus risus rutrum sagittis sapien '
            . 'scelerisque semper senectus sint sociosqu sodales sollicitudin sunt suscipit suspendisse taciti tellus '
            . 'tempor tempus tincidunt torquent tortor tristique turpis ullamco ullamcorper ultrices ultricies urna '
            . 'varius vehicula velit veniam venenatis vestibulum vitae vivamus viverra volutpat voluptate vulputate'));
    }

    $lower = function_exists('mb_strtolower') ? mb_strtolower((string) $plain, 'UTF-8') : strtolower((string) $plain);

    if (!preg_match_all('/\p{L}{4,}/u', $lower, $matches)) {
        return false;
    }

    $latin = 0;

    foreach ($matches[0] as $word) {
        if (isset($vocabulary[$word])) {
            $latin++;
        }
    }

    $words = count($matches[0]);

    return ($words >= 2) && (($latin * 10) >= ($words * 8));
}

/**
 * The inline tags a translated text may carry: the editor's own list.
 */
function pg_tr_inline_tags()
{
    static $tags = array('b' => 1, 'strong' => 1, 'i' => 1, 'em' => 1, 'u' => 1, 's' => 1, 'small' => 1,
                         'span' => 1, 'sup' => 1, 'sub' => 1, 'code' => 1, 'mark' => 1, 'abbr' => 1,
                         'br' => 1, 'wbr' => 1, 'a' => 1, 'time' => 1, 'kbd' => 1, 'q' => 1, 'cite' => 1);

    return $tags;
}

/**
 * The attributes an inline tag of a translated text may carry: the editor's
 * own list as well (pg_design_ai_clean_inline()).
 */
function pg_tr_inline_attrs()
{
    static $attrs = array('class' => 1, 'title' => 1, 'href' => 1, 'target' => 1, 'rel' => 1, 'aria-label' => 1,
                          'aria-hidden' => 1, 'lang' => 1, 'dir' => 1, 'datetime' => 1, 'style' => 1, 'data-pg-year' => 1);

    return $attrs;
}

/**
 * Inline markup reduced to the allowed tags and attributes, text escaped.
 *
 * Mirrors the editor's cleaner (pg_design_ai_clean_inline()): a block element
 * inside words keeps its words and loses the element; attributes other than
 * the harmless few are dropped; `&` is escaped only where it would read as an
 * entity. Self-contained so a front-end request does not have to load the
 * editor's assistant to draw a heading.
 *
 * @param string $html
 * @return string
 */
function pg_tr_clean_inline($html)
{
    $html = (string) $html;

    if (!class_exists('DOMDocument')) {
        return pg_tr_text_escape(strip_tags($html));
    }

    $doc = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $ok = $doc->loadHTML('<?xml encoding="UTF-8"><div id="pg-tr-root">' . $html . '</div>', LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $root = $ok ? $doc->getElementById('pg-tr-root') : null;

    if (!$root) {
        return pg_tr_text_escape(strip_tags($html));
    }

    return trim(pg_tr_clean_inline_walk($root));
}

function pg_tr_clean_inline_walk($node)
{
    $inline = pg_tr_inline_tags();
    $keep_attrs = pg_tr_inline_attrs();
    $out = '';

    foreach ($node->childNodes as $child) {
        if (($child->nodeType === XML_TEXT_NODE) || ($child->nodeType === XML_CDATA_SECTION_NODE)) {
            $out .= pg_tr_text_escape((string) $child->nodeValue);
            continue;
        }

        if ($child->nodeType !== XML_ELEMENT_NODE) {
            continue;
        }

        $tag = strtolower($child->nodeName);

        // Code and embedded content go with their words; any other block
        // element inside words keeps its words and loses the element.
        if (in_array($tag, array('script', 'style', 'template', 'iframe', 'object', 'embed', 'noscript', 'svg', 'math'), true)) {
            continue;
        }

        if (!isset($inline[$tag])) {
            $out .= pg_tr_clean_inline_walk($child);
            continue;
        }

        $attrs = '';

        foreach ($child->attributes as $attr) {
            $name = strtolower($attr->name);

            if (!isset($keep_attrs[$name])) {
                continue;
            }

            $value = (string) $attr->value;

            // A link may not run code.
            if (($name === 'href') && preg_match('/^\s*(javascript|data|vbscript):/i', $value)) {
                continue;
            }

            $attrs .= ' ' . $name . '="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"';
        }

        if (($tag === 'br') || ($tag === 'wbr')) {
            $out .= '<' . $tag . $attrs . '>';
            continue;
        }

        $out .= '<' . $tag . $attrs . '>' . pg_tr_clean_inline_walk($child) . '</' . $tag . '>';
    }

    return $out;
}

/**
 * Words for markup: < and > always escaped, & only where it would read as an
 * entity, so "Ev & Yaşam" stays as it was typed.
 */
function pg_tr_text_escape($text)
{
    $text = preg_replace('/&(?=[a-zA-Z][a-zA-Z0-9]*;|#[0-9]+;|#x[0-9a-fA-F]+;)/', '&amp;', (string) $text);

    return str_replace(array('<', '>'), array('&lt;', '&gt;'), $text);
}

/**
 * A translation that came from outside, made safe for the page: the software's
 * own markers and pseudo tags defused (the renderers emit a heading's text
 * raw, so a marker typed into one would be expanded), tags reduced to the
 * inline set for an inline text, all tags removed for a plain one.
 *
 * @param string $text
 * @param string $format
 * @return string
 */
function pg_tr_sanitize_incoming($text, $format = 'text')
{
    $text = (string) $text;

    // <!--pg-…--> is expanded by the page pipeline; "<!-- pg-" is inert.
    if (stripos($text, '<!--pg-') !== false) {
        $text = str_ireplace('<!--pg-', '<!-- pg-', $text);
    }

    // The region pseudo tags get_page_content.php scans for afterwards, and the
    // conditional tag, must not come in through a translation.
    $text = preg_replace('/<\/?(cregion|pregion|dregion|menu|menu_sequence|system|login|ad|cart|tcloud|pdf|mobile_switch|if|else|php)\b[^>]*>/i', '', $text);

    if ($format === 'inline') {
        return pg_tr_normalize($text, 'inline');
    }

    // A plain text: the renderer escapes it, so it is kept as words. Markup
    // that came back anyway is stripped; entities the engine wrote are
    // resolved so the page does not show "&amp;". A "<" no tag can start with
    // ("<5 kg") is a sign to the browser too; strip_tags() would take the
    // rest of the text with it.
    $text = preg_replace('~<(?![a-zA-Z/!?])~', '&lt;', $text);
    $text = strip_tags($text);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    return pg_tr_normalize($text, 'text');
}

/**
 * Whether pg_tr_sanitize_incoming() would leave out part of a plain text
 * because it reads as a tag ("Size <M>"). For a text typed by hand, which is
 * then refused instead of stored without those words. An inline text's tags
 * are compared with the source's by pg_tr_result_check().
 *
 * @param string $text
 * @param string $format text | inline
 * @return bool
 */
function pg_tr_text_loses_words($text, $format)
{
    if ($format === 'inline') {
        return false;
    }

    $whole = pg_tr_normalize(html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'text');

    return $whole !== pg_tr_sanitize_incoming($text, 'text');
}

/* ---------------------------------------------------------------------------
   Languages
   --------------------------------------------------------------------------- */

/**
 * The languages the settings screen offers, with the defaults a new target
 * language starts with. Codes are BCP 47 as Google and the browser spell
 * them. The number format is the "1,234.56" sample lang() uses, the date a
 * PHP date() format. The last one is a negative amount of money: where the
 * minus, the currency sign (¤) and the figure (1) stand, as the Unicode CLDR
 * 49.1 standard currency pattern of the language has them, without its
 * direction marks (pg_money_sign_pattern()).
 *
 * @return array code => array(label, native, og_locale, number, date, rtl, money)
 */
function pg_tr_known_languages()
{
    static $list = null;

    if ($list !== null) {
        return $list;
    }

    $list = array(
        'en'    => array('English', 'English', 'en_US', '1,234.56', 'n/j/Y', 0, '-¤1'),
        'tr'    => array('Turkish', 'Türkçe', 'tr_TR', '1.234,56', 'j.n.Y', 0, '-¤1'),
        'de'    => array('German', 'Deutsch', 'de_DE', '1.234,56', 'j.n.Y', 0, '-1 ¤'),
        'fr'    => array('French', 'Français', 'fr_FR', '1 234,56', 'j/n/Y', 0, '-1 ¤'),
        'es'    => array('Spanish', 'Español', 'es_ES', '1.234,56', 'j/n/Y', 0, '-1 ¤'),
        'it'    => array('Italian', 'Italiano', 'it_IT', '1.234,56', 'j/n/Y', 0, '-1 ¤'),
        'pt'    => array('Portuguese', 'Português', 'pt_PT', '1 234,56', 'j/n/Y', 0, '-1 ¤'),
        'pt-BR' => array('Portuguese (Brazil)', 'Português (Brasil)', 'pt_BR', '1.234,56', 'j/n/Y', 0, '-¤ 1'),
        'nl'    => array('Dutch', 'Nederlands', 'nl_NL', '1.234,56', 'j-n-Y', 0, '¤ -1'),
        'ru'    => array('Russian', 'Русский', 'ru_RU', '1 234,56', 'j.n.Y', 0, '-1 ¤'),
        'uk'    => array('Ukrainian', 'Українська', 'uk_UA', '1 234,56', 'j.n.Y', 0, '-1 ¤'),
        'pl'    => array('Polish', 'Polski', 'pl_PL', '1 234,56', 'j.n.Y', 0, '-1 ¤'),
        'cs'    => array('Czech', 'Čeština', 'cs_CZ', '1 234,56', 'j. n. Y', 0, '-1 ¤'),
        'sk'    => array('Slovak', 'Slovenčina', 'sk_SK', '1 234,56', 'j. n. Y', 0, '-1 ¤'),
        'hu'    => array('Hungarian', 'Magyar', 'hu_HU', '1 234,56', 'Y. n. j.', 0, '-1 ¤'),
        'ro'    => array('Romanian', 'Română', 'ro_RO', '1.234,56', 'j.n.Y', 0, '-1 ¤'),
        'bg'    => array('Bulgarian', 'Български', 'bg_BG', '1 234,56', 'j.n.Y', 0, '-1 ¤'),
        'el'    => array('Greek', 'Ελληνικά', 'el_GR', '1.234,56', 'j/n/Y', 0, '-1 ¤'),
        'sv'    => array('Swedish', 'Svenska', 'sv_SE', '1 234,56', 'Y-m-d', 0, '-1 ¤'),
        'da'    => array('Danish', 'Dansk', 'da_DK', '1.234,56', 'j.n.Y', 0, '-1 ¤'),
        'fi'    => array('Finnish', 'Suomi', 'fi_FI', '1 234,56', 'j.n.Y', 0, '-1 ¤'),
        'no'    => array('Norwegian', 'Norsk', 'nb_NO', '1 234,56', 'j.n.Y', 0, '-1 ¤'),
        'sr'    => array('Serbian', 'Srpski', 'sr_RS', '1.234,56', 'j.n.Y.', 0, '-1 ¤'),
        'hr'    => array('Croatian', 'Hrvatski', 'hr_HR', '1.234,56', 'j.n.Y.', 0, '-1 ¤'),
        'sl'    => array('Slovenian', 'Slovenščina', 'sl_SI', '1.234,56', 'j. n. Y', 0, '-1 ¤'),
        'sq'    => array('Albanian', 'Shqip', 'sq_AL', '1 234,56', 'j.n.Y', 0, '-1 ¤'),
        'bs'    => array('Bosnian', 'Bosanski', 'bs_BA', '1.234,56', 'j.n.Y.', 0, '-1 ¤'),
        'mk'    => array('Macedonian', 'Македонски', 'mk_MK', '1.234,56', 'j.n.Y', 0, '-1 ¤'),
        'lt'    => array('Lithuanian', 'Lietuvių', 'lt_LT', '1 234,56', 'Y-m-d', 0, '-1 ¤'),
        'lv'    => array('Latvian', 'Latviešu', 'lv_LV', '1 234,56', 'j.n.Y', 0, '-1 ¤'),
        'et'    => array('Estonian', 'Eesti', 'et_EE', '1 234,56', 'j.n.Y', 0, '-1 ¤'),
        'ar'    => array('Arabic', 'العربية', 'ar_AR', '1,234.56', 'j/n/Y', 1, '-1 ¤'),
        'he'    => array('Hebrew', 'עברית', 'he_IL', '1,234.56', 'j.n.Y', 1, '-1 ¤'),
        'fa'    => array('Persian', 'فارسی', 'fa_IR', '1,234.56', 'Y/n/j', 1, '-¤ 1'),
        'ur'    => array('Urdu', 'اردو', 'ur_PK', '1,234.56', 'j/n/Y', 1, '-¤1'),
        'hi'    => array('Hindi', 'हिन्दी', 'hi_IN', '1,234.56', 'j/n/Y', 0, '-¤1'),
        'bn'    => array('Bengali', 'বাংলা', 'bn_BD', '1,234.56', 'j/n/Y', 0, '-1¤'),
        'id'    => array('Indonesian', 'Bahasa Indonesia', 'id_ID', '1.234,56', 'j/n/Y', 0, '-¤1'),
        'ms'    => array('Malay', 'Bahasa Melayu', 'ms_MY', '1,234.56', 'j/n/Y', 0, '-¤1'),
        'th'    => array('Thai', 'ไทย', 'th_TH', '1,234.56', 'j/n/Y', 0, '-¤1'),
        'vi'    => array('Vietnamese', 'Tiếng Việt', 'vi_VN', '1.234,56', 'j/n/Y', 0, '-1 ¤'),
        'zh-CN' => array('Chinese (Simplified)', '简体中文', 'zh_CN', '1,234.56', 'Y/n/j', 0, '-¤1'),
        'zh-TW' => array('Chinese (Traditional)', '繁體中文', 'zh_TW', '1,234.56', 'Y/n/j', 0, '-¤1'),
        'ja'    => array('Japanese', '日本語', 'ja_JP', '1,234.56', 'Y/n/j', 0, '-¤1'),
        'ko'    => array('Korean', '한국어', 'ko_KR', '1,234.56', 'Y. n. j.', 0, '-¤1'),
        'az'    => array('Azerbaijani', 'Azərbaycanca', 'az_AZ', '1.234,56', 'j.n.Y', 0, '-1 ¤'),
        'kk'    => array('Kazakh', 'Қазақша', 'kk_KZ', '1 234,56', 'j.n.Y', 0, '-1 ¤'),
        'uz'    => array('Uzbek', 'Oʻzbekcha', 'uz_UZ', '1 234,56', 'j.n.Y', 0, '-1 ¤'),
        'ka'    => array('Georgian', 'ქართული', 'ka_GE', '1 234,56', 'j.n.Y', 0, '-1 ¤'),
        'hy'    => array('Armenian', 'Հայերեն', 'hy_AM', '1,234.56', 'j.n.Y', 0, '-1 ¤'),
        'ku'    => array('Kurdish', 'Kurdî', 'ku_TR', '1.234,56', 'j.n.Y', 0, '-1 ¤'),
        'sw'    => array('Swahili', 'Kiswahili', 'sw_KE', '1,234.56', 'j/n/Y', 0, '-¤ 1'),
        'af'    => array('Afrikaans', 'Afrikaans', 'af_ZA', '1 234,56', 'Y-m-d', 0, '-¤1'),
        'ca'    => array('Catalan', 'Català', 'ca_ES', '1.234,56', 'j/n/Y', 0, '-1 ¤'),
        'gl'    => array('Galician', 'Galego', 'gl_ES', '1.234,56', 'j/n/Y', 0, '-1 ¤'),
        'eu'    => array('Basque', 'Euskara', 'eu_ES', '1.234,56', 'Y/n/j', 0, '-1 ¤'),
        'ga'    => array('Irish', 'Gaeilge', 'ga_IE', '1,234.56', 'j/n/Y', 0, '-¤1'),
        'is'    => array('Icelandic', 'Íslenska', 'is_IS', '1.234,56', 'j.n.Y', 0, '-1 ¤'),
        'mt'    => array('Maltese', 'Malti', 'mt_MT', '1,234.56', 'j/n/Y', 0, '-¤1'),
        'tl'    => array('Filipino', 'Filipino', 'tl_PH', '1,234.56', 'n/j/Y', 0, '-¤1'),
    );

    return $list;
}

/**
 * The display label of a language code, from its row or the known list.
 */
function pg_tr_language_label($code)
{
    $row = pg_tr_language_row($code);

    if (is_array($row) && ($row['label'] !== '')) {
        return (string) $row['label'];
    }

    $known = pg_tr_known_languages();

    return isset($known[$code]) ? $known[$code][1] : (string) $code;
}

/**
 * Writes config.translation_prefixes from the enabled languages, so the
 * router (which reads that one column with raw mysqli) sees the same list the
 * settings screen saved. The source language never gets a prefix; a save
 * that just changed it passes the new one, since the constant still holds
 * the old. A prefix is written in lower case, the only case the router
 * matches: a language without one is served under its code lower-cased.
 *
 * @param string|null $source the source language code; null = the current one
 */
function pg_tr_prefixes_rewrite($source = null)
{
    if (!pg_tr_ready()) {
        return;
    }

    $pairs = array();

    if ($source === null) {
        $source = pg_tr_source_language();
    }

    foreach (pg_tr_languages(true, true) as $code => $row) {
        if ($code === $source) {
            continue;
        }

        $prefix = strtolower(($row['prefix'] !== '') ? $row['prefix'] : $code);
        $pairs[] = $prefix . '=' . $code;
    }

    db("UPDATE config SET translation_prefixes = '" . e(implode(',', $pairs)) . "'");
}

/**
 * The address prefix each target language is saved with. A prefix is lower
 * case, the only case the router matches. A wanted prefix that is empty,
 * malformed or already taken falls back to the language's code, lower-cased
 * (pt-BR is served under /pt-br/); when another language holds that too, the
 * language is a conflict and gets no prefix.
 *
 * A language that keeps the prefix it was saved with settles first, then the
 * others in the screen's order: a language asking for a prefix another one
 * keeps is the one that falls back or conflicts, never the language left as
 * it was.
 *
 * @param array $wanted code => the prefix asked for, in the screen's order
 * @param array $stored code => the prefix saved now ('' for the code); a
 *                      language not in it (being added) keeps nothing
 * @return array array(code => prefix, list of conflicting codes)
 */
function pg_tr_prefixes_settle($wanted, $stored = array())
{
    $kept = array();
    $rest = array();

    foreach ((array) $wanted as $code => $prefix) {
        $code = (string) $code;
        $prefix = strtolower(trim((string) $prefix));

        if (($prefix === '') || !preg_match('/^[a-z]{2,8}(-[a-z]{2,4})?$/', $prefix)) {
            $prefix = strtolower($code);
        }

        $saved = array_key_exists($code, (array) $stored) ? strtolower(trim((string) $stored[$code])) : null;

        if (($saved !== null) && ($prefix === (($saved !== '') ? $saved : strtolower($code)))) {
            $kept[$code] = $prefix;
        } else {
            $rest[$code] = $prefix;
        }
    }

    $settled = array();
    $taken = array();
    $conflicts = array();

    foreach (array($kept, $rest) as $round) {
        foreach ($round as $code => $prefix) {
            if (isset($taken[$prefix])) {
                $prefix = strtolower($code);
            }

            if (isset($taken[$prefix])) {
                $conflicts[] = $code;
                continue;
            }

            $taken[$prefix] = true;
            $settled[$code] = $prefix;
        }
    }

    // The screen's order, as the callers read it.
    $prefixes = array();

    foreach ((array) $wanted as $code => $unused) {
        if (isset($settled[(string) $code])) {
            $prefixes[(string) $code] = $settled[(string) $code];
        }
    }

    return array($prefixes, $conflicts);
}

/**
 * What the Languages screen asks of the prefixes, for pg_tr_prefixes_settle().
 * A language whose row is not on the form (the source language keeps the row
 * it had as a target) holds the prefix it is saved with, ahead of the others:
 * given to another language, it left two under one address, one of them
 * unreachable, once the source language was changed back. A removed language
 * holds nothing. Pure.
 *
 * @param array $existing code => row of site_languages
 * @param array $posted   code => the row's posted values
 * @return array array(code => the prefix asked for, code => the prefix saved now)
 */
function pg_tr_prefixes_posted($existing, $posted)
{
    $wanted = array();
    $stored = array();
    $drawn = array();

    foreach ((array) $existing as $code => $row) {
        $values = $posted[$code] ?? null;

        if (!is_array($values)) {
            $wanted[$code] = $stored[$code] = (string) $row['prefix'];
        } elseif (empty($values['remove'])) {
            $drawn[$code] = (string) ($values['prefix'] ?? '');
            $stored[$code] = (string) $row['prefix'];
        }
    }

    return array($wanted + $drawn, $stored);
}

/**
 * The prefixes a save changes: each settled prefix that differs from the one
 * the language is saved with ('' standing for its code, lower-cased). A
 * language being added is not listed; its code is checked when it is added.
 * Pure.
 *
 * @param array $settled code => prefix (pg_tr_prefixes_settle())
 * @param array $stored  code => the prefix saved now
 * @return array code => the new prefix
 */
function pg_tr_prefixes_changed($settled, $stored)
{
    $changed = array();

    foreach ((array) $settled as $code => $prefix) {
        if (!array_key_exists($code, (array) $stored)) {
            continue;
        }

        $saved = strtolower(trim((string) $stored[$code]));

        if ((string) $prefix !== (($saved !== '') ? $saved : strtolower((string) $code))) {
            $changed[(string) $code] = (string) $prefix;
        }
    }

    return $changed;
}

/**
 * Removes a target language with everything that belongs to it: its
 * translations, its jobs and their items, the glossary terms written for it
 * alone, its drawn bodies, its pictures' language versions and its row.
 * Glossary terms for every language (language '') and the source texts are
 * shared and stay. The items go before the jobs, since they are found
 * through them.
 *
 * @param string $code
 */
function pg_tr_language_purge($code)
{
    $code = e($code);

    db("DELETE FROM translation_job_items WHERE job_id IN (SELECT id FROM translation_jobs WHERE language = '$code')");
    db("DELETE FROM translation_jobs WHERE language = '$code'");
    db("DELETE FROM translations WHERE language = '$code'");
    db("DELETE FROM translation_glossary WHERE language = '$code'");
    db("DELETE FROM page_translations WHERE language = '$code'");

    // The language's pictures were drawn with the translations just deleted.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');
    pg_picture_tr_language_forget($code);

    if (function_exists('pg_tr_item_verdict_ready') && pg_tr_item_verdict_ready()) {
        db("DELETE FROM page_item_translations WHERE language = '$code'");
    }
    db("DELETE FROM site_languages WHERE code = '$code'");
}

/**
 * The Google Cloud key, decrypted for the request that calls Google; '' when
 * none is stored.
 */
function pg_tr_google_key()
{
    if (!defined('TRANSLATION_GOOGLE_KEY_ENC') || (TRANSLATION_GOOGLE_KEY_ENC === '')) {
        return '';
    }

    $stored = (string) TRANSLATION_GOOGLE_KEY_ENC;

    if (strpos($stored, ':') === false) {
        return '';
    }

    list($cipher, $iv) = explode(':', $stored, 2);

    return (string) decode_ssl_keys($cipher, $iv);
}

/**
 * Whether a typed Google Cloud API key has a key's shape: 1 to 200 letters,
 * digits, dashes and underscores. Google's keys are 39 such characters; the
 * looser rule only keeps spaces, quotes and line breaks out. Pure.
 *
 * @param mixed $plain
 * @return bool
 */
function pg_tr_google_key_valid($plain)
{
    return is_string($plain) && (preg_match('/^[A-Za-z0-9_-]{1,200}$/', $plain) === 1);
}

/**
 * Stores the Google Cloud key encrypted (cipher:iv), or clears it.
 */
function pg_tr_google_key_store($plain)
{
    $plain = trim((string) $plain);
    $value = '';

    if ($plain !== '') {
        list($cipher, $iv) = encrypt_string_with_iv($plain);
        $value = $cipher . ':' . $iv;
    }

    db("UPDATE config SET translation_google_key = '" . e($value) . "'");
}

/* ---------------------------------------------------------------------------
   Strings and translations
   --------------------------------------------------------------------------- */

/**
 * The id of a source text, inserted when it is new. The text is stored in its
 * normalised form; last_seen moves on every extraction that finds it.
 *
 * @param string $normalized
 * @param string $format
 * @param string $kind
 * @return int
 */
function pg_tr_string_upsert($normalized, $format = 'text', $kind = 'content')
{
    $hash = pg_tr_hash($normalized, $format);
    $now = time();

    db("INSERT INTO translation_strings (hash, source_text, format, kind, chars, first_seen, last_seen)
        VALUES ('" . e($hash) . "', '" . e($normalized) . "', '" . e($format) . "', '" . e($kind) . "', '" . mb_strlen($normalized) . "', '$now', '$now')
        ON DUPLICATE KEY UPDATE last_seen = '$now', id = LAST_INSERT_ID(id)");

    return (int) mysqli_insert_id(db::$con);
}

/**
 * The rows of translation_strings for a set of hashes. A text that was
 * changed on the site keeps its row, with no place that uses it: $in_use
 * leaves those out, since a translation written there shows nowhere.
 *
 * @param array $hashes
 * @param bool  $in_use
 * @return array hash => row
 */
function pg_tr_strings_by_hash($hashes, $in_use = false)
{
    $out = array();
    $hashes = array_values(array_unique(array_filter(array_map('strval', (array) $hashes))));

    if (!$hashes) {
        return $out;
    }

    foreach (array_chunk($hashes, 500) as $chunk) {
        $list = "'" . implode("','", array_map('e', $chunk)) . "'";
        $rows = db_items("SELECT * FROM translation_strings s WHERE s.hash IN ($list)"
            . ($in_use ? " AND EXISTS (SELECT 1 FROM translation_uses u WHERE u.string_id = s.id)" : ''));

        if (is_array($rows)) {
            foreach ($rows as $row) {
                $out[$row['hash']] = $row;
            }
        }
    }

    return $out;
}

/**
 * Every translation of a language, keyed by the string's hash. Loaded once per
 * request, the first time a render asks for it: a page draws many texts and a
 * query per text would be the slow part of the page.
 *
 * Only the translations of texts something still uses: a text taken out of
 * the store's reach (a stock code, a field no longer extracted, a sentence
 * since reworded) keeps its translation for when it comes back, but is no
 * longer swapped where the same characters happen to be printed.
 *
 * @param string $language
 * @param bool   $reload
 * @return array hash => array(text, engine, status)
 */
function pg_tr_map($language, $reload = false)
{
    static $maps = array();

    if (isset($maps[$language]) && !$reload) {
        return $maps[$language];
    }

    $map = array();
    $rows = db_items("SELECT s.hash, t.text, t.engine, t.status
                      FROM translations t
                      INNER JOIN translation_strings s ON s.id = t.string_id
                      WHERE t.language = '" . e($language) . "'
                        AND EXISTS (SELECT 1 FROM translation_uses u WHERE u.string_id = t.string_id)");

    if (is_array($rows)) {
        foreach ($rows as $row) {
            $map[$row['hash']] = array('text' => $row['text'], 'engine' => $row['engine'], 'status' => $row['status']);
        }
    }

    $maps[$language] = $map;

    return $map;
}

/**
 * The translation of one hash in a language, or null. Reads the loaded map
 * when there is one, otherwise a single indexed query (titles, menus).
 *
 * @return array|null array(text, engine, status)
 */
function pg_tr_lookup($hash, $language)
{
    static $single = array();

    $map = pg_tr_map_if_loaded($language);

    if ($map !== null) {
        return isset($map[$hash]) ? $map[$hash] : null;
    }

    $key = $language . '|' . $hash;

    if (array_key_exists($key, $single)) {
        return $single[$key];
    }

    $row = db_item("SELECT t.text, t.engine, t.status
                    FROM translations t
                    INNER JOIN translation_strings s ON s.id = t.string_id
                    WHERE s.hash = '" . e($hash) . "' AND t.language = '" . e($language) . "'
                      AND EXISTS (SELECT 1 FROM translation_uses u WHERE u.string_id = t.string_id) LIMIT 1");

    $single[$key] = is_array($row) ? array('text' => $row['text'], 'engine' => $row['engine'], 'status' => $row['status']) : null;

    return $single[$key];
}

/**
 * Whether a text without a translation in a language (pg_tr_lookup() found
 * none) is one the site uses for more than the interface's own words. The
 * first few texts of a request are one indexed read each; a page with more
 * of them reads all such texts of the language at once, so a site not
 * translated yet does not cost a query a text.
 *
 * @param string $hash
 * @param string $language
 * @return bool
 */
function pg_tr_untranslated_in_use($hash, $language)
{
    static $asked = array();
    static $all = array();

    if (isset($all[$language])) {
        return isset($all[$language][$hash]);
    }

    $in_use = "EXISTS (SELECT 1 FROM translation_uses u WHERE u.string_id = s.id AND u.owner_type <> 'ui')";
    $asked[$language] = ($asked[$language] ?? 0) + 1;

    if ($asked[$language] <= PG_TR_UNTRANSLATED_SINGLE_READS) {
        return (bool) db_value("SELECT s.id FROM translation_strings s WHERE s.hash = '" . e($hash) . "' AND " . $in_use . " LIMIT 1");
    }

    $all[$language] = array_fill_keys((array) db_values(
        "SELECT s.hash FROM translation_strings s
         WHERE " . $in_use . "
           AND NOT EXISTS (SELECT 1 FROM translations t WHERE t.string_id = s.id AND t.language = '" . e($language) . "')"
    ), true);

    return isset($all[$language][$hash]);
}

/**
 * Whether a translation is the source text itself, letter case and the
 * spaces around it aside: a name, a code, a word the engine gave back as it
 * was. The page shows its own words there, so a machine translation like
 * that does not keep the page from the search engines the way engine output
 * does (pg_tr_render_text()).
 *
 * @param string $source normalised source
 * @param string $text   the translation
 * @return bool
 */
function pg_tr_same_as_source($source, $text)
{
    return mb_strtolower(trim((string) $text), 'UTF-8') === mb_strtolower(trim((string) $source), 'UTF-8');
}

/**
 * The map of a language if a render already loaded it; null otherwise. Lets a
 * title lookup stay a single query on a request that never drew a tree.
 */
function pg_tr_map_if_loaded($language, $set = null)
{
    static $loaded = array();

    if ($set !== null) {
        $loaded[$language] = true;
    }

    if (empty($loaded[$language])) {
        return null;
    }

    return pg_tr_map($language);
}

/**
 * Loads the whole map of a language and marks it loaded for pg_tr_lookup().
 */
function pg_tr_map_load($language)
{
    pg_tr_map_if_loaded($language, true);

    return pg_tr_map($language);
}

/**
 * Writes the translation of a string in a language, replacing the one there.
 * A reviewed translation is not overwritten by a machine one unless $force
 * says so: the operator's correction outlives the next engine run.
 *
 * @param int    $string_id
 * @param string $language
 * @param string $text       already sanitised (pg_tr_sanitize_incoming)
 * @param string $engine
 * @param string $status     machine | reviewed
 * @param int    $user_id
 * @param int    $suspicious
 * @param bool   $force
 * @return bool whether a row was written
 */
function pg_tr_save_translation($string_id, $language, $text, $engine, $status = 'machine', $user_id = 0, $suspicious = 0, $force = false)
{
    $string_id = (int) $string_id;
    $status = ($status === 'reviewed') ? 'reviewed' : 'machine';
    $now = time();

    if (pg_tr_reviewed_kept($string_id, $language, $status, $force)) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    // A picture drawn with the earlier text is out of date once it changes.
    pg_picture_tr_translation_written($string_id, $language, $text);

    // Read from the text's own row: an engine may answer after the text left
    // the store with its record (record_texts.php).
    db("INSERT INTO translations (string_id, language, text, engine, status, suspicious, updated_by, created_at, updated_at)
        SELECT id, '" . e($language) . "', '" . e($text) . "', '" . e($engine) . "', '$status', '" . ((int) $suspicious) . "', '" . ((int) $user_id) . "', '$now', '$now'
        FROM translation_strings WHERE id = '$string_id'
        ON DUPLICATE KEY UPDATE
            text = VALUES(text), engine = VALUES(engine), status = VALUES(status), suspicious = VALUES(suspicious),
            updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)");

    if (!db_value("SELECT id FROM translation_strings WHERE id = '$string_id'")) {
        return false;
    }

    pg_tr_invalidate_pages($language, 0, !pg_tr_write_keeps_verdicts($status));

    return true;
}

/**
 * Whether a write would leave the translation there as it is: a machine
 * answer does not replace a reviewed one unless forced.
 *
 * @param int    $string_id
 * @param string $language
 * @param string $status     machine | reviewed, as it would be written
 * @param bool   $force
 * @return bool
 */
function pg_tr_reviewed_kept($string_id, $language, $status, $force = false)
{
    if ($force || ($status === 'reviewed')) {
        return false;
    }

    return pg_tr_reviewed_kept_status(db_value("SELECT status FROM translations WHERE string_id = '" . ((int) $string_id) . "' AND language = '" . e($language) . "' LIMIT 1"), $status, $force);
}

/**
 * pg_tr_reviewed_kept()'s rule on a status already read: a machine write
 * leaves a reviewed translation as it is unless forced.
 *
 * @param string|null $current the stored status, null when there is none
 * @param string      $status  machine | reviewed, as it would be written
 * @param bool        $force
 * @return bool
 */
function pg_tr_reviewed_kept_status($current, $status, $force = false)
{
    return !$force && ($status !== 'reviewed') && ($current === 'reviewed');
}

/**
 * Whether writing a translation leaves the pages' "may be indexed" answers
 * standing (pg_tr_page_verdicts()). A page answered "index" only when no text
 * it drew counted as engine output, so a reviewed translation cannot turn
 * that answer. Any machine translation can, a text's first one included: a
 * text printed from the database (pg_tr_db_text(): catalog, widget output,
 * custom HTML, a rich-text record field) is not counted while it has no
 * translation, but once it has a machine one it counts as engine output and
 * pg_tr_render_finalize() prints noindex.
 *
 * @param string $status machine | reviewed, as written
 * @return bool
 */
function pg_tr_write_keeps_verdicts($status)
{
    return ($status === 'reviewed');
}

/**
 * Marks a translation reviewed (or back to machine) without changing its text.
 */
function pg_tr_set_status($string_id, $language, $status, $user_id = 0)
{
    $status = ($status === 'reviewed') ? 'reviewed' : 'machine';

    db("UPDATE translations SET status = '$status', updated_by = '" . ((int) $user_id) . "', updated_at = '" . time() . "'
        WHERE string_id = '" . ((int) $string_id) . "' AND language = '" . e($language) . "'");

    pg_tr_invalidate_pages($language, 0, ($status !== 'reviewed'));
}

/**
 * The machine translations of a language in a scope of the Translations
 * screen ('all', 'page:12', 'group:catalog') that one click may mark
 * reviewed. The ones flagged suspicious are left to be looked at one by one
 * unless $suspicious takes them in as well.
 *
 * @param string $language
 * @param string $scope
 * @param bool   $suspicious whether the flagged ones are marked too
 * @return string SQL condition on translations t
 */
function pg_tr_review_all_where($language, $scope = 'all', $suspicious = false)
{
    $owner_where = pg_tr_owner_where(pg_tr_scope_owners($scope));

    return "t.language = '" . e($language) . "' AND t.status = 'machine'" . ($suspicious ? '' : ' AND t.suspicious = 0') . "
        AND EXISTS (SELECT 1 FROM translation_uses u WHERE u.string_id = t.string_id"
        . (($owner_where !== '') ? " AND ($owner_where)" : '') . ')';
}

/**
 * How many translations pg_tr_review_all() would mark.
 *
 * @return int
 */
function pg_tr_review_all_count($language, $scope = 'all', $suspicious = false)
{
    return (int) db_value('SELECT COUNT(*) FROM translations t WHERE ' . pg_tr_review_all_where($language, $scope, $suspicious));
}

/**
 * Marks the machine translations of a language in a scope reviewed in one
 * go, for a translation that is trusted as it came from the engine. The
 * suspicious flag stays on the ones that had it, as it does when a
 * translation is reviewed on its own.
 *
 * @return int how many were marked
 */
function pg_tr_review_all($language, $scope = 'all', $user_id = 0, $suspicious = false)
{
    db("UPDATE translations t SET t.status = 'reviewed', t.updated_by = '" . ((int) $user_id) . "', t.updated_at = '" . time() . "'
        WHERE " . pg_tr_review_all_where($language, $scope, $suspicious));

    $count = (int) mysqli_affected_rows(db::$con);

    if ($count > 0) {
        pg_tr_invalidate_pages($language, 0, false);
    }

    return $count;
}

/**
 * The translations of a language in a scope of the Translations screen that
 * "Clear translations" deletes: the machine ones, and the reviewed ones too
 * when $with_reviewed says so. A text has one translation wherever it is
 * used, so a text of the scope that is used elsewhere as well loses it there
 * too.
 *
 * @return string SQL condition on translations t
 */
function pg_tr_clear_where($language, $scope = 'all', $with_reviewed = false)
{
    $owner_where = pg_tr_owner_where(pg_tr_scope_owners($scope));

    return "t.language = '" . e($language) . "'" . ($with_reviewed ? '' : " AND t.status = 'machine'") . "
        AND EXISTS (SELECT 1 FROM translation_uses u WHERE u.string_id = t.string_id"
        . (($owner_where !== '') ? " AND ($owner_where)" : '') . ')';
}

/**
 * How many translations pg_tr_clear() would delete.
 *
 * @return int
 */
function pg_tr_clear_count($language, $scope = 'all', $with_reviewed = false)
{
    return (int) db_value('SELECT COUNT(*) FROM translations t WHERE ' . pg_tr_clear_where($language, $scope, $with_reviewed));
}

/**
 * Deletes the translations of a language in a scope, so the next update
 * finds the texts pending and sends them to the engine again.
 *
 * @return int how many were deleted
 */
function pg_tr_clear($language, $scope = 'all', $with_reviewed = false)
{
    db('DELETE t FROM translations t WHERE ' . pg_tr_clear_where($language, $scope, $with_reviewed));

    $count = (int) mysqli_affected_rows(db::$con);

    if ($count > 0) {
        pg_tr_invalidate_pages($language);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');
        pg_picture_tr_translations_removed($language);
    }

    return $count;
}

/**
 * Drops the drawn bodies of a language (or of one page in every language),
 * so the next visit draws them again with the translations as they are now,
 * and with them what the pages and the items below them answered the search
 * engines (pg_tr_page_verdicts(), pg_tr_item_verdicts()): until a page or an
 * item is drawn again its language address is offered nowhere. With $verdicts false (a change that can only let pages
 * be indexed) a page that answered "index" keeps that answer; only its body
 * goes. Many writes in one request drop them once.
 *
 * @param string $language '' for every language
 * @param int    $page_id  0 for every page
 * @param bool   $verdicts whether the answers go as well
 * @return int how many rows were dropped or emptied
 */
function pg_tr_invalidate_pages($language = '', $page_id = 0, $verdicts = true)
{
    static $done = array();

    $key = $language . '|' . (int) $page_id;

    // After a drop with the answers there is nothing left for a lighter one.
    if (isset($done[$key]) && ($done[$key] || !$verdicts)) {
        return 0;
    }

    $done[$key] = (bool) $verdicts;

    $where = array();

    if ($language !== '') {
        $where[] = "language = '" . e($language) . "'";
    }

    if ((int) $page_id > 0) {
        $where[] = "page_id = '" . (int) $page_id . "'";
    }

    $count = 0;

    foreach (pg_tr_invalidate_sql($where, $verdicts, function_exists('pg_tr_page_verdict_ready') && pg_tr_page_verdict_ready()) as $sql) {
        db($sql);
        $count += (int) mysqli_affected_rows(db::$con);
    }

    // The answers of the items below the page go the same way; they are not
    // drawn bodies, so they stay out of the count.
    if (function_exists('pg_tr_item_verdict_ready') && pg_tr_item_verdict_ready()) {
        foreach (pg_tr_item_invalidate_sql($where, $verdicts) as $sql) {
            db($sql);
        }
    }

    return $count;
}

/**
 * The statements pg_tr_invalidate_pages() runs on page_item_translations.
 * Dropping the answers deletes the rows; keeping them deletes only the
 * "noindex" answers, as for a page's own row (an item row has no body to
 * empty).
 *
 * @param array $where    SQL conditions on page_id and language, escaped
 * @param bool  $verdicts whether the answers go as well
 * @return array of SQL statements
 */
function pg_tr_item_invalidate_sql($where, $verdicts)
{
    $where = array_values((array) $where);

    if (!$verdicts) {
        $where[] = 'indexable = 0';
    }

    return array("DELETE FROM page_item_translations" . ($where ? ' WHERE ' . implode(' AND ', $where) : ''));
}

/**
 * The statements pg_tr_invalidate_pages() runs. Dropping the answers deletes
 * the rows. Keeping them (and only when the schema has the column) empties
 * the body of a row that answered "index", so the body cache draws it again,
 * and deletes the rest: a "noindex" or no answer is offered nowhere either
 * way.
 *
 * @param array $where         SQL conditions on page_translations, escaped
 * @param bool  $verdicts      whether the answers go as well
 * @param bool  $verdict_ready whether page_translations.indexable exists
 * @return array of SQL statements
 */
function pg_tr_invalidate_sql($where, $verdicts, $verdict_ready)
{
    $where = array_values((array) $where);

    if ($verdicts || !$verdict_ready) {
        return array("DELETE FROM page_translations" . ($where ? ' WHERE ' . implode(' AND ', $where) : ''));
    }

    return array(
        "UPDATE page_translations SET tree_code = '', fingerprint = '' WHERE " . implode(' AND ', array_merge($where, array('indexable = 1'))),
        "DELETE FROM page_translations WHERE " . implode(' AND ', array_merge($where, array('(indexable IS NULL OR indexable = 0)'))),
    );
}

/* ---------------------------------------------------------------------------
   Uses
   --------------------------------------------------------------------------- */

/**
 * The wording a place of a text had before the one it has now. A wording
 * replaced before anybody translated it gives way to the one before it, so
 * two changes in a row still lead to the translation of the first.
 *
 * @param array|null $use        the place as it was: string_id, prev_string_id;
 *                               null for a new place
 * @param int        $string_id  the text it has now
 * @param array      $translated string id => true of the texts that have a
 *                               translation in any language
 * @return int string id, 0 for none
 */
function pg_tr_use_previous_id($use, $string_id, $translated)
{
    if (!is_array($use)) {
        return 0;
    }

    $was = (int) $use['string_id'];
    $earlier = (int) $use['prev_string_id'];

    if ($was === (int) $string_id) {
        return $earlier;
    }

    return (!isset($translated[$was]) && isset($translated[$earlier]) && ($earlier !== (int) $string_id)) ? $earlier : $was;
}

/**
 * Which of these strings have a translation in any language.
 *
 * @param array $string_ids
 * @return array string id => true
 */
function pg_tr_translated_ids($string_ids)
{
    $translated = array();

    foreach (array_chunk(array_values(array_unique(array_filter(array_map('intval', $string_ids)))), 500) as $chunk) {
        foreach ((array) db_values("SELECT DISTINCT string_id FROM translations WHERE string_id IN (" . implode(',', $chunk) . ")") as $string_id) {
            $translated[(int) $string_id] = true;
        }
    }

    return $translated;
}

/**
 * Puts rows of translation_uses in place of the ones $where names. The
 * stored rows go after the new ones are in; a refused write takes the new
 * ones back and ends with the error page.
 *
 * @param string   $where  SQL
 * @param string[] $values one "(…)" a row: string_id, owner_type, owner_id,
 *                         node_id, field, position, prev_string_id, seen_at
 * @return void
 */
function pg_tr_uses_replace($where, $values)
{
    $last = (int) db_value("SELECT MAX(id) FROM translation_uses WHERE " . $where);

    foreach (array_chunk($values, 200) as $chunk) {
        if (!db_q("INSERT INTO translation_uses (string_id, owner_type, owner_id, node_id, field, position, prev_string_id, seen_at)
            VALUES " . implode(',', $chunk))) {
            db_q("DELETE FROM translation_uses WHERE " . $where . " AND id > " . $last);
            output_error('Query failed.');
        }
    }

    db("DELETE FROM translation_uses WHERE " . $where . " AND id <= " . $last);
}

/**
 * Rewrites where an owner's texts are. The previous rows of the owner are
 * read first so a text that changed in place (same node, same field, a new
 * hash) remembers the string it replaced: the review screen shows the old
 * translation beside the new source, and the engines get it as context.
 *
 * @param string $owner_type page | shared | menu_item | page_seo | widget_config
 * @param int    $owner_id
 * @param array  $segments   array of array(string_id, node_id, field, position)
 * @param string $part       only the owner's rows whose field starts so are
 *                           replaced ("r12:", one record of a form); '' for all
 * @return array the rows whose text changed or whose place is gone, as they
 *               were: array(string_id, node_id, field, prev_string_id)
 */
function pg_tr_uses_rewrite($owner_type, $owner_id, $segments, $part = '')
{
    $owner_id = (int) $owner_id;
    $now = time();
    $where = "owner_type = '" . e($owner_type) . "' AND owner_id = '$owner_id'" . (($part !== '') ? " AND LEFT(field, " . strlen($part) . ") = '" . e($part) . "'" : '');

    $previous = array();
    $rows = db_items("SELECT string_id, node_id, field, prev_string_id FROM translation_uses
                      WHERE " . $where);

    if (is_array($rows)) {
        foreach ($rows as $row) {
            $previous[$row['node_id'] . '|' . $row['field']] = $row;
        }
    }

    // Only a changed text that had an earlier wording needs the question.
    $asked = array();

    foreach ($segments as $segment) {
        $key = $segment['node_id'] . '|' . $segment['field'];

        if (isset($previous[$key]) && ((int) $previous[$key]['prev_string_id'] > 0) && ((int) $previous[$key]['string_id'] !== (int) $segment['string_id'])) {
            $asked[] = $previous[$key]['string_id'];
            $asked[] = $previous[$key]['prev_string_id'];
        }
    }

    $translated = pg_tr_translated_ids($asked);
    $values = array();
    $changed = $previous;

    foreach ($segments as $segment) {
        $string_id = (int) $segment['string_id'];
        $node_id = (string) $segment['node_id'];
        $field = (string) $segment['field'];
        $position = (int) $segment['position'];
        $key = $node_id . '|' . $field;
        $prev = pg_tr_use_previous_id(isset($previous[$key]) ? $previous[$key] : null, $string_id, $translated);

        $values[] = "('$string_id', '" . e($owner_type) . "', '$owner_id', '" . e($node_id) . "', '" . e($field) . "', '$position', '$prev', '$now')";

        if (isset($previous[$key]) && ((int) $previous[$key]['string_id'] === $string_id)) {
            unset($changed[$key]);
        }
    }

    pg_tr_uses_replace($where, $values);

    return array_values($changed);
}

/**
 * The strings that have no translation in a language, among those an owner
 * uses (or among every used string).
 *
 * @param string $language
 * @param array  $owners    array of array(owner_type, owner_id); empty = all
 * @return array string ids
 */
function pg_tr_pending_string_ids($language, $owners = array())
{
    $where = pg_tr_owner_where($owners);

    $rows = db_items("SELECT DISTINCT u.string_id
                      FROM translation_uses u
                      INNER JOIN translation_strings s ON s.id = u.string_id
                      LEFT JOIN translations t ON t.string_id = u.string_id AND t.language = '" . e($language) . "'
                      WHERE t.id IS NULL" . ($where !== '' ? " AND ($where)" : ''));

    $ids = array();

    if (is_array($rows)) {
        foreach ($rows as $row) {
            $ids[] = (int) $row['string_id'];
        }
    }

    return $ids;
}

/**
 * The condition on translation_uses u that keeps a picture's texts to the
 * pictures a page in another language has shown: those with a row in
 * file_translation (the page pass writes it, PT2). Before the table exists
 * no picture qualifies. Pure but for the table check.
 *
 * @return string SQL
 */
function pg_tr_picture_owner_bound()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    return pg_tr_picture_owner_bound_sql(pg_picture_tr_ready());
}

/**
 * @param bool $ready whether file_translation exists
 * @return string SQL
 */
function pg_tr_picture_owner_bound_sql($ready)
{
    if (!$ready) {
        return '0 = 1';
    }

    return "u.owner_type = 'file' AND u.owner_id IN (SELECT ft.file_id FROM file_translation ft)";
}

/**
 * The whole site's share of the pictures' texts, as an OR to the rest: the
 * same bound as the Pictures group, so "translate the whole site" counts
 * and sends no picture that group leaves out.
 *
 * @return string SQL, '' before the table exists
 */
function pg_tr_picture_owner_or()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    return pg_tr_picture_owner_or_sql(pg_picture_tr_ready());
}

/**
 * @param bool $ready whether file_translation exists
 * @return string SQL. Pure.
 */
function pg_tr_picture_owner_or_sql($ready)
{
    return $ready ? ' OR (' . pg_tr_picture_owner_bound_sql(true) . ')' : '';
}

/**
 * SQL for a set of owners. No owner is the whole site: every text but the
 * cookie window (owner 'ui'), which is translated on its own, as the
 * "Cookie window" group, and only for a language with no language file
 * (pg_tr_ui_text()), and but a picture's (owner 'file') no page in another
 * language has shown: every Design Canvas picture with words has uses, and
 * only those with a file_translation row are counted and sent, in the whole
 * site as in the Pictures group (pg_tr_picture_owner_bound()).
 */
function pg_tr_owner_where($owners)
{
    if (!$owners) {
        return "u.owner_type NOT IN ('ui', 'file')" . pg_tr_picture_owner_or();
    }

    $parts = array();

    foreach ((array) $owners as $owner) {
        if (!is_array($owner) || empty($owner[0])) {
            continue;
        }

        // A picture's texts only while a page in another language has shown
        // it: never every picture with words.
        if (($owner[0] === 'file') && ($owner[1] === '*')) {
            $parts[] = '(' . pg_tr_picture_owner_bound() . ')';
            continue;
        }

        // "*" for every owner of the type (a group of the Translations
        // screen: the whole catalog).
        $parts[] = ($owner[1] === '*')
            ? "(u.owner_type = '" . e($owner[0]) . "')"
            : "(u.owner_type = '" . e($owner[0]) . "' AND u.owner_id = '" . (int) $owner[1] . "')";
    }

    return implode(' OR ', $parts);
}

/**
 * The owners a page draws: itself, its SEO fields, the shared components and
 * widgets it references and the menus it shows. Read from translation_uses,
 * so it reflects the last extraction.
 *
 * @param int $page_id
 * @return array of array(owner_type, owner_id)
 */
function pg_tr_page_owners($page_id)
{
    $page_id = (int) $page_id;
    $owners = array(array('page', $page_id), array('page_seo', $page_id));

    // Stored as rows of owner_type 'page_ref' with string_id 0, whose node_id
    // carries the referenced owner's type and field its id (see
    // pg_tr_extract_page()).
    $rows = db_items("SELECT node_id AS ref_type, field AS ref_id FROM translation_uses
                      WHERE owner_type = 'page_ref' AND owner_id = '$page_id'");

    if (is_array($rows)) {
        foreach ($rows as $row) {
            $owners[] = array((string) $row['ref_type'], (int) $row['ref_id']);
        }
    }

    return $owners;
}

/**
 * Whether a string is one of the texts of a page edited in the visual
 * editor: its body, title and description as last read, or its tree as
 * stored now, or wording typed in the editor since the page was last saved,
 * used nowhere yet. Texts of shared components and widgets are not the
 * page's. Who may change the translation is pg_tr_string_page_scope().
 *
 * @param int $string_id
 * @param int $page_id
 * @return bool
 */
function pg_tr_string_on_page($string_id, $page_id)
{
    $string_id = (int) $string_id;
    $page_id = (int) $page_id;

    if (($string_id <= 0) || ($page_id <= 0)) {
        return false;
    }

    if ((int) db_value("SELECT COUNT(*) FROM translation_uses
                        WHERE string_id = '$string_id' AND owner_type IN ('page', 'page_seo') AND owner_id = '$page_id'") > 0) {
        return true;
    }

    if ((int) db_value("SELECT COUNT(*) FROM translation_uses WHERE string_id = '$string_id'") === 0) {
        return true;
    }

    // The uses are as fresh as the page's last update of translations; the
    // stored tree is what the page says now.
    $hash = (string) db_value("SELECT hash FROM translation_strings WHERE id = '$string_id' LIMIT 1");
    $tree_json = pg_page_tree_json($page_id);
    $tree = ($tree_json !== '') ? json_decode($tree_json, true) : null;

    if (($hash === '') || !is_array($tree)) {
        return false;
    }

    $segments = array();
    $refs = array('shared' => array(), 'menu' => array());
    $position = 0;

    pg_tr_walk_tree($tree, $segments, $refs, $position);

    foreach ($segments as $segment) {
        if ($segment['hash'] === $hash) {
            return true;
        }
    }

    return false;
}

/**
 * The same question with the rest of the site in view. A text has one
 * translation wherever it appears, so a change made from one page reaches
 * every other place that draws the same text. The user may make it when
 * each of those places is one they may edit as well: a page that passes
 * $may_edit_page, never a shared component, a widget, a menu or a form.
 * Pages deleted since or sitting in the recycle bin draw nothing and do not
 * count.
 *
 * @param int      $string_id
 * @param int      $page_id        the page being edited
 * @param callable $may_edit_page  page id => bool
 * @return string  'yes'; 'elsewhere' when the text is on the page and also
 *                 in a place the user may not edit; 'no' when it is not on
 *                 the page at all
 */
function pg_tr_string_page_scope($string_id, $page_id, $may_edit_page)
{
    $string_id = (int) $string_id;
    $page_id = (int) $page_id;

    if (($string_id <= 0) || ($page_id <= 0)) {
        return 'no';
    }

    $uses = db_items("SELECT DISTINCT u.owner_type, u.owner_id, p.page_folder
                      FROM translation_uses u
                      LEFT JOIN page p ON (p.page_id = u.owner_id AND u.owner_type IN ('page', 'page_seo'))
                      WHERE u.string_id = '$string_id'
                        AND NOT (u.owner_type IN ('page', 'page_seo') AND u.owner_id = '$page_id')");

    $binned = function_exists('pg_recycle_bin_folder_ids') ? pg_recycle_bin_folder_ids() : array();
    $outside = false;

    foreach ((array) $uses as $use) {
        if (in_array($use['owner_type'], array('page', 'page_seo'), true)) {
            if (($use['page_folder'] === null) || in_array((int) $use['page_folder'], $binned, true)) {
                continue;
            }

            if (call_user_func($may_edit_page, (int) $use['owner_id'])) {
                continue;
            }
        }

        $outside = true;
        break;
    }

    if (!$outside) {
        return 'yes';
    }

    return pg_tr_string_on_page($string_id, $page_id) ? 'elsewhere' : 'no';
}

/**
 * Per-page counts for the Translations screen: how many texts the page
 * draws, how many have a translation, how many of those are reviewed.
 *
 * @param string $language
 * @return array page_id => array(total, translated, reviewed, seen_at)
 */
function pg_tr_page_stats($language)
{
    $stats = array();

    $rows = db_items("SELECT u.owner_id AS page_id,
                             COUNT(DISTINCT u.string_id) AS total,
                             COUNT(DISTINCT t.string_id) AS translated,
                             COUNT(DISTINCT CASE WHEN t.status = 'reviewed' THEN t.string_id END) AS reviewed,
                             MAX(u.seen_at) AS seen_at
                      FROM translation_uses u
                      LEFT JOIN translations t ON t.string_id = u.string_id AND t.language = '" . e($language) . "'
                      WHERE u.owner_type IN ('page', 'page_seo')
                      GROUP BY u.owner_id");

    if (is_array($rows)) {
        foreach ($rows as $row) {
            $stats[(int) $row['page_id']] = array(
                'total'      => (int) $row['total'],
                'translated' => (int) $row['translated'],
                'reviewed'   => (int) $row['reviewed'],
                'seen_at'    => (int) $row['seen_at'],
            );
        }
    }

    return $stats;
}

/**
 * Counts for one language: site-wide, or for the texts the given owner
 * condition selects (a page or a group of the Translations screen).
 *
 * @param string $language
 * @param string $owner_where condition on translation_uses u, from
 *                            pg_tr_owner_where(); empty for the whole site
 * @return array total, translated, reviewed, machine, pending, suspicious (the
 *               translations flagged suspicious, the screen's tile)
 */
function pg_tr_language_stats($language, $owner_where = '')
{
    if ($owner_where === '') {
        $owner_where = pg_tr_owner_where(array());
    }

    $row = db_item("SELECT COUNT(DISTINCT u.string_id) AS total,
                           COUNT(DISTINCT t.string_id) AS translated,
                           COUNT(DISTINCT CASE WHEN t.status = 'reviewed' THEN t.string_id END) AS reviewed,
                           COUNT(DISTINCT CASE WHEN t.suspicious = 1 THEN t.string_id END) AS suspicious
                    FROM translation_uses u
                    LEFT JOIN translations t ON t.string_id = u.string_id AND t.language = '" . e($language) . "'
                    WHERE u.string_id > 0 AND (" . $owner_where . ")");

    $total = is_array($row) ? (int) $row['total'] : 0;
    $translated = is_array($row) ? (int) $row['translated'] : 0;
    $reviewed = is_array($row) ? (int) $row['reviewed'] : 0;

    return array(
        'total'      => $total,
        'translated' => $translated,
        'reviewed'   => $reviewed,
        'machine'    => $translated - $reviewed,
        'pending'    => max(0, $total - $translated),
        'suspicious' => is_array($row) ? (int) $row['suspicious'] : 0,
    );
}

/**
 * How many of the site's texts each language has a translation for, read in
 * one pass: the Translations screen's language menu shows every target
 * language's share, and a count for each language walked every use again
 * once per language.
 *
 * @param array $codes the languages
 * @return array code => translated (0 for a language with none)
 */
function pg_tr_languages_translated($codes)
{
    $counts = array_fill_keys(array_map('strval', (array) $codes), 0);
    $sql = pg_tr_languages_translated_sql(array_keys($counts), pg_tr_owner_where(array()));

    if ($sql === '') {
        return $counts;
    }

    foreach ((array) db_items($sql) as $row) {
        if (isset($counts[(string) $row['language']])) {
            $counts[(string) $row['language']] = (int) $row['translated'];
        }
    }

    return $counts;
}

/**
 * pg_tr_languages_translated()'s query. A text has one translation a
 * language (uniq_string_language), so COUNT(*) of the translations whose
 * text is used in the scope equals pg_tr_language_stats()'s translated.
 * Pure.
 *
 * @param array  $codes       the languages
 * @param string $owner_where condition on translation_uses u (pg_tr_owner_where())
 * @return string SQL, '' with no language
 */
function pg_tr_languages_translated_sql($codes, $owner_where)
{
    $codes = array_values(array_unique(array_filter(array_map('strval', (array) $codes), 'strlen')));

    if (!$codes) {
        return '';
    }

    return "SELECT t.language, COUNT(*) AS translated
            FROM translations t
            WHERE t.language IN ('" . implode("', '", array_map('e', $codes)) . "')
              AND EXISTS (SELECT 1 FROM translation_uses u WHERE u.string_id = t.string_id AND u.string_id > 0"
            . (($owner_where !== '') ? " AND (" . $owner_where . ")" : '') . ")
            GROUP BY t.language";
}

/**
 * The counts of a scope's bulk dialogs in one read: the machine translations
 * "Approve" marks (not flagged), the machine ones in all (flagged too: also
 * what "Clear translations" deletes without the reviewed ones), and every
 * translation of the scope (what it deletes with them). The same as
 * pg_tr_review_all_count() and pg_tr_clear_count(), which ran four times.
 *
 * @param string $language
 * @param string $scope 'all', 'page:12', 'group:catalog'
 * @return array('machine_plain' => int, 'machine' => int, 'all' => int)
 */
function pg_tr_scope_translation_counts($language, $scope = 'all')
{
    $row = db_item(pg_tr_scope_translation_counts_sql($language, pg_tr_owner_where(pg_tr_scope_owners($scope))));

    return array(
        'machine_plain' => is_array($row) ? (int) $row['machine_plain'] : 0,
        'machine'       => is_array($row) ? (int) $row['machine'] : 0,
        'all'           => is_array($row) ? (int) $row['total'] : 0,
    );
}

/**
 * pg_tr_scope_translation_counts()'s query, on the rows
 * pg_tr_clear_where($language, $scope, true) selects. Pure.
 *
 * @param string $language
 * @param string $owner_where condition on translation_uses u
 * @return string SQL
 */
function pg_tr_scope_translation_counts_sql($language, $owner_where)
{
    return "SELECT COUNT(*) AS total,
                   COALESCE(SUM(t.status = 'machine'), 0) AS machine,
                   COALESCE(SUM(t.status = 'machine' AND t.suspicious = 0), 0) AS machine_plain
            FROM translations t
            WHERE t.language = '" . e($language) . "'
              AND EXISTS (SELECT 1 FROM translation_uses u WHERE u.string_id = t.string_id"
            . (($owner_where !== '') ? " AND (" . $owner_where . ")" : '') . ')';
}

/**
 * The rail's figures of the groups below the pages (the catalog, the forms,
 * the pictures, the cookie window) in one read, where each group read every
 * use again. A group's owner types are its own, so each use falls in one
 * group.
 *
 * @param string $language
 * @param array  $group_wheres group key => condition on translation_uses u
 * @return array group key => array('total' => int, 'translated' => int)
 */
function pg_tr_group_stats($language, $group_wheres)
{
    $stats = array();

    foreach ((array) $group_wheres as $key => $where) {
        $stats[$key] = array('total' => 0, 'translated' => 0);
    }

    $sql = pg_tr_group_stats_sql($language, $group_wheres);

    if ($sql === '') {
        return $stats;
    }

    foreach ((array) db_items($sql) as $row) {
        if (isset($stats[(string) $row['group_key']])) {
            $stats[(string) $row['group_key']] = array('total' => (int) $row['total'], 'translated' => (int) $row['translated']);
        }
    }

    return $stats;
}

/**
 * pg_tr_group_stats()'s query. Pure.
 *
 * @param string $language
 * @param array  $group_wheres group key => condition on translation_uses u
 * @return string SQL, '' with no group
 */
function pg_tr_group_stats_sql($language, $group_wheres)
{
    $cases = array();
    $any = array();

    foreach ((array) $group_wheres as $key => $where) {
        if (((string) $where === '') || !preg_match('/^[a-z_]+$/', (string) $key)) {
            continue;
        }

        $cases[] = "WHEN (" . $where . ") THEN '" . $key . "'";
        $any[] = '(' . $where . ')';
    }

    if (!$cases) {
        return '';
    }

    return "SELECT g.group_key, COUNT(DISTINCT g.string_id) AS total, COUNT(DISTINCT t.string_id) AS translated
            FROM (SELECT u.string_id, CASE " . implode(' ', $cases) . " END AS group_key
                  FROM translation_uses u
                  WHERE u.string_id > 0 AND (" . implode(' OR ', $any) . ")) g
            LEFT JOIN translations t ON t.string_id = g.string_id AND t.language = '" . e($language) . "'
            GROUP BY g.group_key";
}

/* ---------------------------------------------------------------------------
   Names a language directory would shadow
   --------------------------------------------------------------------------- */

/**
 * The pages, files and short links whose name is one of the given names:
 * each would be shadowed by a language directory of that name, so a language
 * is not added while any exist. A short link an earlier save wrote for an old
 * language address (pg_short_link_language_own()) is no obstacle: the save
 * that serves the name deletes it.
 *
 * @param array $names codes and prefixes
 * @return array of array(kind, name) - kind is page | file | short_link
 */
function pg_tr_name_conflicts($names)
{
    $conflicts = array();
    $names = array_values(array_unique(array_filter(array_map('trim', (array) $names))));

    if (!$names) {
        return $conflicts;
    }

    $list = "'" . implode("','", array_map('e', $names)) . "'";

    $own = array();
    $served = array_keys(pg_short_link_language_prefixes());

    foreach (pg_short_link_language_rows($names) as $link) {
        if (pg_short_link_language_own($link, $served, defined('PATH') ? PATH : '/') !== null) {
            $own[] = (string) $link['name'];
        }
    }

    foreach (array('page' => array('page', 'page_name'), 'file' => array('files', 'name'), 'short_link' => array('short_links', 'name')) as $kind => $spec) {
        $rows = db_items("SELECT " . $spec[1] . " AS name FROM " . $spec[0] . " WHERE " . $spec[1] . " IN ($list)");

        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (($kind === 'short_link') && in_array((string) $row['name'], $own, true)) {
                    continue;
                }

                $conflicts[] = array($kind, (string) $row['name']);
            }
        }
    }

    return $conflicts;
}
