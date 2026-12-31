<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - the texts that do not live in a page's tree: the
 * catalog (products, product groups, attributes and their options), the
 * bookable services, the shipping methods and the mailing lists, the
 * custom forms (title, confirmation message, field labels and options) and
 * the records of those a list or detail widget includes in the translation,
 * the texts a system widget's settings hold and the custom HTML blocks of the
 * visual pages. The software's own wording (lang()) comes from the language
 * files in includes/local/; for a language that has none, the texts of the
 * cookie window are taken in here as well (pg_tr_ui_translate()).
 *
 * Extraction puts them in the store like any page text; drawing them is one
 * pass over the finished page (pg_tr_render_db_texts()): every text node,
 * every leaf block of HTML and the worded attributes whose source text has a
 * translation are swapped for it. The widgets that print these texts are not
 * touched one by one - a product name is translated wherever it is printed,
 * in a listing, a breadcrumb, a cart row or a structured-data block.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/addresses.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/mail_links.php');

/**
 * The groups of non-page owners the Translations screen lists below the
 * pages, each with the owner types it covers.
 *
 * @return array key => array(label, icon, types)
 */
function pg_tr_owner_groups()
{
    return array(
        // The offers' texts (pg_tr_offer_segments()) go with the catalog:
        // the cart and the express order print them beside its products.
        'catalog' => array(
            'label' => lang('Products, product groups and offers'),
            'icon'  => 'bi-bag',
            'types' => array('product', 'product_picture', 'product_form', 'product_group', 'attribute', 'offer'),
        ),
        // The rows a visitor reads by name and description
        // (pg_tr_named_row_specs()): the services of the booking widget, the
        // checkout's shipping methods, the lists of E-mail Preferences.
        'services' => array(
            'label' => lang('Bookable services'),
            'icon'  => 'bi-calendar-check',
            'types' => array('booking_service'),
        ),
        // The events a visitor can still find (calendar_events.php).
        'events' => array(
            'label' => lang('Calendar Events'),
            'icon'  => 'bi-calendar-event',
            'types' => array('calendar_event'),
        ),
        'shipping' => array(
            'label' => lang('Shipping methods'),
            'icon'  => 'bi-truck',
            'types' => array('shipping_method'),
        ),
        'lists' => array(
            'label' => lang('Mailing Lists'),
            'icon'  => 'bi-envelope',
            'types' => array('contact_group'),
        ),
        // The words of the e-mails sent by themselves about an order
        // (pg_tr_campaign_profile_segments()).
        'mails' => array(
            'label' => lang('Automatic e-mails'),
            'icon'  => 'bi-envelope-at',
            'types' => array('campaign_profile'),
        ),
        // The forms, and the records of those a list or detail widget
        // includes in the translation (pg_tr_extract_form_records()).
        'forms' => array(
            'label' => lang('Forms'),
            'icon'  => 'bi-ui-checks',
            'types' => array('form', 'form_records'),
        ),
        // What a photo gallery shows (photo_gallery.php).
        'gallery' => array(
            'label' => lang('Photo Gallery'),
            'icon'  => 'bi-images',
            'types' => array('gallery_album', 'gallery_photo'),
        ),
        // The texts of Design Canvas pictures (owner type 'file',
        // includes/fn/picture_translation.php): only those of a picture a
        // page in another language has shown, i.e. one with a row in
        // file_translation (pg_tr_picture_owner_bound()).
        'pictures' => array(
            'label' => lang('Images'),
            'icon'  => 'bi-image',
            'types' => array('file'),
        ),
        // The cookie window (pg_consent_ui_keys(), pg_tr_ui_translate()):
        // the one part of the software's wording the site translates, and
        // only for a language with no language file. Left out of the
        // whole-site scope. The owner type keeps its old name, 'ui'.
        'ui' => array(
            'label' => lang('Cookie window'),
            'icon'  => 'bi-shield-check',
            'types' => array('ui'),
        ),
    );
}

/**
 * The read of the pictures that use the given texts, within the Pictures
 * group's bound: one row per text and picture, by the picture's name. Pure.
 *
 * @param int[]  $string_ids
 * @param string $bound pg_tr_picture_owner_bound()
 * @return string SQL, '' with no text
 */
function pg_tr_picture_files_sql($string_ids, $bound)
{
    $string_ids = array_values(array_unique(array_filter(array_map('intval', (array) $string_ids))));

    if (!$string_ids) {
        return '';
    }

    return "SELECT DISTINCT u.string_id, f.id, f.name
            FROM translation_uses u
            INNER JOIN files f ON f.id = u.owner_id
            WHERE u.string_id IN (" . implode(',', $string_ids) . ") AND ($bound)
            ORDER BY f.name, f.id";
}

/**
 * The pictures each listed text of the Pictures group comes from, so a row
 * can name the file and open it in the Design Canvas.
 *
 * @param int[] $string_ids
 * @return array string id => list of array('id' => int, 'name' => string)
 */
function pg_tr_picture_files($string_ids)
{
    $sql = pg_tr_picture_files_sql($string_ids, pg_tr_picture_owner_bound());
    $files = array();

    foreach (($sql !== '') ? (array) db_items($sql) : array() as $row) {
        $files[(int) $row['string_id']][] = array('id' => (int) $row['id'], 'name' => (string) $row['name']);
    }

    return $files;
}

/**
 * Whether a picture of the Pictures group is named as an animation: a GIF,
 * MP4 or WebM file, whose badge carries the film icon. An APNG or animated
 * WebP keeps the picture icon, as its extension is a still's too. Pure.
 *
 * @param string $name file name
 * @return bool
 */
function pg_tr_picture_is_animation($name)
{
    return in_array(strtolower((string) pathinfo((string) $name, PATHINFO_EXTENSION)), array('gif', 'mp4', 'webm'), true);
}

/* ---------------------------------------------------------------------------
   The cookie window, for a language with no language file
   ---------------------------------------------------------------------------
   lang() draws the software's wording from includes/local/<code>/ (shards)
   or includes/local/<code>.json (pg_lang_map()). The
   software ships Turkish and English; a site may add any language. The
   software's interface is not part of the site's translations - on a page in
   a language with no file it stays English - with one exception: the cookie
   window, which every visitor reads first and which has to be understood.
   For its keys (pg_consent_ui_keys()) lang() asks here: the template the
   site's source language has for the key, with its {var} placeholders, is
   taken into the "Cookie window" group of the Translations screen, and its
   translation is the wording from then on. Until there is one, the English
   wording stays. A language with a file never comes here. */

/**
 * The translation of a lang() key on a page in a language with no language
 * file: a template whose {var} placeholders lang() fills in, or null while
 * there is none.
 *
 * @param string $key
 * @return string|null
 */
function pg_tr_ui_translate($key)
{
    static $memo = array();

    $key = (string) $key;

    if (array_key_exists($key, $memo)) {
        return $memo[$key];
    }

    $memo[$key] = null;

    $string = pg_tr_ui_string($key);

    if ($string === null) {
        return null;
    }

    list($hash, $normalized, $format) = $string;

    pg_tr_ui_record($hash, $normalized, $format);

    $map = pg_tr_map_load(pg_tr_language());

    if (!isset($map[$hash]) || ((string) $map[$hash]['text'] === '')) {
        return null;
    }

    $memo[$key] = (string) $map[$hash]['text'];

    return $memo[$key];
}

/**
 * A lang() key as the store keeps it: the source-language template,
 * normalized, with its hash and format. Null for a key the software does not
 * know or a template with nothing to translate.
 *
 * @param string $key
 * @return array|null array(hash, normalized, format)
 */
function pg_tr_ui_string($key)
{
    $template = pg_tr_ui_source_template($key);

    if ($template === null) {
        return null;
    }

    $format = (strpos($template, '<') !== false) ? 'inline' : 'text';
    $normalized = pg_tr_normalize($template, $format);

    if (($normalized === '') || !pg_tr_translatable($normalized)) {
        return null;
    }

    return array(pg_tr_hash($normalized, $format), $normalized, $format);
}

/**
 * The "Cookie window" group made to hold the cookie window and nothing else.
 *
 * Takes the window's texts in before a visitor has seen them, so the group
 * lists them and "Update translations" sends them - written at once, because
 * the caller asks for the pending texts right after. And lets go of what an
 * earlier release took in under the same owner: every other text of the
 * software a page drew in such a language (the toolbar, the dynamic code
 * block, the widgets' labels). Their uses go, and the translations of a
 * text left with no use at all; the source strings stay, as source texts
 * always do. Runs on every extraction of the group, a few queries that
 * change nothing once the group is clean.
 *
 * @return int the texts of the window in the group
 */
function pg_tr_ui_sync()
{
    $hashes = array();

    foreach (pg_consent_ui_keys() as $key) {
        $string = pg_tr_ui_string($key);

        if ($string !== null) {
            pg_tr_ui_record($string[0], $string[1], $string[2]);
            $hashes[$string[0]] = "'" . e($string[0]) . "'";
        }
    }

    pg_tr_ui_record_flush();

    $keep = $hashes ? " AND string_id NOT IN (SELECT id FROM translation_strings WHERE hash IN (" . implode(',', $hashes) . "))" : '';

    db("DELETE FROM translation_uses WHERE owner_type = 'ui'" . $keep);

    db("DELETE t FROM translations t
        INNER JOIN translation_strings s ON s.id = t.string_id
        WHERE s.kind = 'ui'
          AND NOT EXISTS (SELECT 1 FROM translation_uses u WHERE u.string_id = s.id)");

    return count($hashes);
}

/**
 * What a lang() key says in the site's source language, placeholders kept,
 * or null for a string the software does not know. Only the software's own
 * wording is taken in: every key the code uses is in the Turkish file
 * (tools/check_lang.php), text a caller passes through lang() - a label read
 * from the database, say - is not.
 *
 * @param string $key
 * @return string|null
 */
function pg_tr_ui_source_template($key)
{
    $turkish = lang(array('string' => $key, 'language' => 'tr', 'if_known' => true));

    if ($turkish === null) {
        return null;
    }

    $source = pg_tr_source_language();

    if ($source === 'tr') {
        return $turkish;
    }

    // A source language with a file speaks its file; one without one has
    // the software's English wording.
    return pg_tr_ui_has_file($source) ? lang(array('string' => $key, 'language' => $source)) : $key;
}

/**
 * Notes a template a visitor was shown, so "Update translations" of the
 * Cookie window group finds it. The ones already in the store are read
 * once a request; the new ones are written when the request ends, in one go.
 *
 * @param string $hash
 * @param string $normalized
 * @param string $format
 */
function pg_tr_ui_record($hash, $normalized, $format)
{
    static $known = null;

    if ($known === null) {
        $known = array();

        foreach ((array) db_items("SELECT s.hash
                                   FROM translation_uses u
                                   INNER JOIN translation_strings s ON s.id = u.string_id
                                   WHERE u.owner_type = 'ui'") as $row) {
            $known[$row['hash']] = true;
        }

        register_shutdown_function('pg_tr_ui_record_flush');
    }

    if (isset($known[$hash])) {
        return;
    }

    $known[$hash] = true;
    pg_tr_ui_record_queue($hash, array($normalized, $format));
}

/**
 * The templates waiting to be written: adds one, or hands the lot over and
 * empties the list.
 *
 * @return array hash => array(normalized, format)
 */
function pg_tr_ui_record_queue($hash = null, $row = null)
{
    static $queue = array();

    if ($hash === null) {
        $out = $queue;
        $queue = array();

        return $out;
    }

    $queue[$hash] = $row;

    return $queue;
}

/**
 * Writes the templates noted during the request: the strings (kind 'ui'
 * unless the same words are already a page's text) and one use each. A use
 * another request wrote in the meantime is not written twice.
 */
function pg_tr_ui_record_flush()
{
    $queue = pg_tr_ui_record_queue();

    if (!$queue || !isset(db::$con) || !db::$con) {
        return;
    }

    $now = time();

    foreach (array_chunk($queue, 100, true) as $chunk) {
        $values = array();

        foreach ($chunk as $hash => $row) {
            $values[] = "('" . e($hash) . "', '" . e($row[0]) . "', '" . e($row[1]) . "', 'ui', '" . mb_strlen($row[0]) . "', '$now', '$now')";
        }

        db("INSERT INTO translation_strings (hash, source_text, format, kind, chars, first_seen, last_seen)
            VALUES " . implode(',', $values) . "
            ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen)");

        db("INSERT INTO translation_uses (string_id, owner_type, owner_id, node_id, field, position, prev_string_id, seen_at)
            SELECT s.id, 'ui', 0, 'lang', 'text', 0, 0, '$now'
            FROM translation_strings s
            WHERE s.hash IN ('" . implode("','", array_map('e', array_keys($chunk))) . "')
              AND NOT EXISTS (SELECT 1 FROM translation_uses x WHERE x.owner_type = 'ui' AND x.string_id = s.id)");
    }
}

/* ---------------------------------------------------------------------------
   HTML split into the pieces a translator works on
   --------------------------------------------------------------------------- */

/**
 * The block elements a piece of HTML is split at.
 */
function pg_tr_block_tags()
{
    return array('p', 'li', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'td', 'th', 'dd', 'dt', 'figcaption',
        'blockquote', 'div', 'caption', 'summary', 'label', 'legend', 'address', 'section', 'article',
        'header', 'footer', 'aside', 'main', 'nav', 'ul', 'ol', 'dl', 'table', 'thead', 'tbody', 'tfoot',
        'tr', 'figure', 'details', 'form', 'fieldset');
}

/**
 * The elements whose content is not words to translate: inside a text they
 * are drawn as they are, content and all.
 */
function pg_tr_opaque_tags()
{
    return array('script', 'style', 'template', 'noscript', 'textarea', 'select', 'svg', 'math',
        'iframe', 'object', 'video', 'audio', 'canvas', 'pre');
}

/**
 * The attributes whose value is words a visitor reads or a screen reader
 * says: an image's description, a tooltip, a field's hint, an accessible
 * name. One list for every path: a designer node's attributes
 * (pg_tr_node_fields()), the tags inside an inline text or a piece of
 * stored HTML (pg_tr_html_attr_texts()) and the finished-page pass that
 * draws them (pg_tr_render_attrs()).
 *
 * @return array
 */
function pg_tr_worded_attrs()
{
    return array('alt', 'title', 'placeholder', 'aria-label', 'aria-description', 'data-bs-title', 'data-bs-content');
}

/**
 * Whether an element shows its value attribute as its label: only an input
 * of type submit, button or reset. Any other input's value is what the form
 * posts and stays as it is; so is a <button>'s value, whose label is its
 * content. One rule for a node's attributes and for tags in HTML.
 *
 * @param string $tag  the element's tag name
 * @param string $type its type attribute
 * @return bool
 */
function pg_tr_input_value_is_label($tag, $type)
{
    return (strtolower(trim((string) $tag)) === 'input')
        && in_array(strtolower(trim((string) $type)), array('submit', 'button', 'reset'), true);
}

/**
 * Whether a tag's attributes (the text after its name) mark it as not to be
 * translated, by the word walk's rules: translate="no", or notranslate as
 * one of the class names.
 *
 * @param string $attrs
 * @return bool
 */
function pg_tr_attrs_marked($attrs)
{
    if (!preg_match_all('~(\s+)([^\s"\'>/=]+)(?:(\s*=\s*)("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?~', (string) $attrs, $found, PREG_SET_ORDER)) {
        return false;
    }

    foreach ($found as $m) {
        $name = strtolower($m[2]);

        if ((($name !== 'translate') && ($name !== 'class')) || !isset($m[4])) {
            continue;
        }

        $value = $m[4];

        if (($value[0] === '"') || ($value[0] === "'")) {
            $value = substr($value, 1, -1);
        }

        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if ((($name === 'translate') && (strtolower($value) === 'no'))
            || (($name === 'class') && preg_match('~(^|\s)notranslate(\s|$)~', $value))) {
            return true;
        }
    }

    return false;
}

/**
 * A piece of HTML with every element marked not to be translated
 * (pg_tr_attrs_marked()) held out, subtree and all, behind a comment
 * placeholder: the word passes cannot read its words, and
 * pg_tr_release_marked() puts it back as it was. A marked element that is
 * never closed holds the rest of the HTML, as pg_tr_html_attrs_map() leaves
 * the rest alone.
 *
 * @param string $html
 * @param array  $held filled with the pieces held, by placeholder
 * @return string
 */
function pg_tr_hold_marked($html, &$held)
{
    $html = (string) $html;
    $held = array();

    if (stripos($html, 'translate') === false) {
        return $html;
    }

    $void = array_flip(array('area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'));
    $tag_body = '(?:"[^"]*"|\'[^\']*\'|[^"\'>])*';

    // Tokens: a comment; a closing tag (1: its name); an opening tag (2: its
    // name, 3: its attributes).
    if (!preg_match_all('~<!--.*?-->|</([a-zA-Z][a-zA-Z0-9-]*)\s*>|<([a-zA-Z][a-zA-Z0-9-]*)(' . $tag_body . ')>~s', $html, $tokens, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        return $html;
    }

    $out = '';
    $done = 0;
    $start = -1;
    $name = '';
    $depth = 0;

    foreach ($tokens as $t) {
        $offset = $t[0][1];
        $closing = (isset($t[1]) && ($t[1][1] >= 0)) ? strtolower($t[1][0]) : '';
        $opening = (isset($t[2]) && ($t[2][1] >= 0)) ? strtolower($t[2][0]) : '';
        $self_closing = (substr($t[0][0], -2) === '/>');

        if ($start >= 0) {
            if (($opening === $name) && !$self_closing) {
                $depth++;
            } elseif (($closing === $name) && (--$depth === 0)) {
                $end = $offset + strlen($t[0][0]);
                $key = '<!--pg-tr-held:' . count($held) . '-->';
                $held[$key] = substr($html, $start, $end - $start);
                $out .= $key;
                $done = $end;
                $start = -1;
            }

            continue;
        }

        if (($opening === '') || isset($void[$opening]) || $self_closing || !pg_tr_attrs_marked($t[3][0])) {
            continue;
        }

        $out .= substr($html, $done, $offset - $done);
        $start = $offset;
        $name = $opening;
        $depth = 1;
    }

    if ($start >= 0) {
        $key = '<!--pg-tr-held:' . count($held) . '-->';
        $held[$key] = substr($html, $start);
        $out .= $key;
        $done = strlen($html);
    }

    return $held ? $out . substr($html, $done) : $html;
}

/**
 * The HTML pg_tr_hold_marked() held out, put back.
 *
 * @param string $html
 * @param array  $held
 * @return string
 */
function pg_tr_release_marked($html, $held)
{
    return $held ? strtr((string) $html, $held) : (string) $html;
}

/**
 * Goes over the worded attributes (pg_tr_worded_attrs()) of the tags in a
 * piece of HTML and lets a callback replace each value. The content of a
 * script, style, text area, pre or code element and comments are passed
 * over (a text area's own tag is not: its placeholder is a hint). An element
 * marked translate="no" or with the class notranslate is passed over with
 * its whole subtree, as the word walk (pg_tr_html_text_segments()) does:
 * translate is inherited in HTML. A marked element that is never closed
 * leaves the rest of the HTML untouched. The value of a submit, button or
 * reset input is its label and is gone over as well
 * (pg_tr_input_value_is_label()); the input's first type attribute decides,
 * as in a browser. Values are read whole, so the words of one attribute are
 * never taken for another attribute.
 *
 * Extraction and drawing both go through here, so the value a page looks up
 * is the value extraction stored.
 *
 * @param string   $html
 * @param callable $callback function (string $value, string $name): string|null -
 *                           the value with entities resolved; returns the new
 *                           plain-text value, or null to keep the attribute
 * @return string the HTML, changed attributes written with double quotes
 */
function pg_tr_html_attrs_map($html, $callback)
{
    $worded = array_flip(pg_tr_worded_attrs());
    $void = array_flip(array('area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'));
    $tag_body = '(?:"[^"]*"|\'[^\']*\'|[^"\'>])*';
    $attr_pattern = '~(\s+)([^\s"\'>/=]+)(?:(\s*=\s*)("[^"]*"|\'[^\']*\'|[^\s"\'>]+))?~';

    // The element whose subtree is passed over, and how deep the scan is
    // inside it: '' and 0 outside a marked element.
    $skip_name = '';
    $skip_depth = 0;

    $marked = 'pg_tr_attrs_marked';

    $tag = function ($source) use ($worded, $callback, $attr_pattern, $marked) {
        if (!preg_match('~^<([a-zA-Z][a-zA-Z0-9-]*)(.*?)(/?>)$~s', $source, $parts) || call_user_func($marked, $parts[2])) {
            return $source;
        }

        // Read before the values, so a type written after value counts. A
        // browser keeps the first of a repeated attribute, so the first
        // type decides; one without a value is not a button type.
        $value_is_label = false;

        if ((strtolower($parts[1]) === 'input') && preg_match_all($attr_pattern, $parts[2], $found, PREG_SET_ORDER)) {
            foreach ($found as $attr) {
                if (strtolower($attr[2]) === 'type') {
                    $value_is_label = isset($attr[4])
                        && pg_tr_input_value_is_label($parts[1], html_entity_decode(trim($attr[4], '"\''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    break;
                }
            }
        }

        $attrs = preg_replace_callback($attr_pattern, function ($m) use ($worded, $callback, $value_is_label) {
            $name = strtolower($m[2]);

            if ((!isset($worded[$name]) && (($name !== 'value') || !$value_is_label)) || !isset($m[4])) {
                return $m[0];
            }

            $raw = $m[4];

            if (($raw[0] === '"') || ($raw[0] === "'")) {
                $raw = substr($raw, 1, -1);
            }

            $value = call_user_func($callback, html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $name);

            return ($value === null) ? $m[0] : $m[1] . $m[2] . '="' . h($value) . '"';
        }, $parts[2]);

        return '<' . $parts[1] . $attrs . $parts[3];
    };

    // Tokens: a comment; a protected block (1: its opening tag, 2: its name,
    // 3: the rest); a closing tag (4: its name); an opening tag (5: its name).
    $pattern = '~<!--.*?-->|(<(script|style|textarea|pre|code)\b' . $tag_body . '>)(.*?</\2\s*>)|</([a-zA-Z][a-zA-Z0-9-]*)\s*>|<([a-zA-Z][a-zA-Z0-9-]*)' . $tag_body . '>~is';

    return preg_replace_callback($pattern, function ($m) use ($tag, $marked, $void, &$skip_name, &$skip_depth) {
        $closing = isset($m[4]) ? strtolower($m[4]) : '';
        $opening = isset($m[5]) ? strtolower($m[5]) : '';

        // Inside a marked element: everything as it is, counting the
        // element's own name in and out until it closes.
        if ($skip_depth > 0) {
            if (($opening === $skip_name) && (substr($m[0], -2) !== '/>')) {
                $skip_depth++;
            } elseif ($closing === $skip_name) {
                $skip_depth--;
            }

            return $m[0];
        }

        if ((strpos($m[0], '<!--') === 0) || ($closing !== '')) {
            return $m[0];
        }

        if (isset($m[1]) && ($m[1] !== '')) {
            return $tag($m[1]) . $m[3];
        }

        if (($opening !== '') && !isset($void[$opening]) && (substr($m[0], -2) !== '/>')
            && preg_match('~^<[a-zA-Z][a-zA-Z0-9-]*(.*)>$~s', $m[0], $body) && call_user_func($marked, $body[1])) {
            $skip_name = $opening;
            $skip_depth = 1;

            return $m[0];
        }

        return $tag($m[0]);
    }, (string) $html);
}

/**
 * The worded attribute values of a piece of HTML as texts to translate, in
 * the order they stand: what pg_tr_render_attrs() looks up on the page.
 *
 * @param string $html
 * @return array of array(text, 'text', attribute name) - normalised, translatable
 */
function pg_tr_html_attr_texts($html)
{
    $out = array();

    if (strpos((string) $html, '<') === false) {
        return $out;
    }

    pg_tr_html_attrs_map($html, function ($value, $name) use (&$out) {
        $normalized = pg_tr_normalize($value, 'text');

        if (($normalized !== '') && pg_tr_translatable($normalized)) {
            $out[] = array($normalized, 'text', $name);
        }

        return null;
    });

    return $out;
}

/**
 * A piece of the page with its worded attributes in the current language:
 * every value that has a translation is swapped for it.
 *
 * @param string        $html
 * @param callable|null $lookup pg_tr_db_text() unless given
 * @return string
 */
function pg_tr_render_attrs($html, $lookup = null)
{
    if ($lookup === null) {
        $lookup = 'pg_tr_db_text';
    }

    return pg_tr_html_attrs_map($html, function ($value) use ($lookup) {
        if (!preg_match('~\p{L}~u', $value)) {
            return null;
        }

        $found = call_user_func($lookup, $value, array('text'));

        return ($found === null) ? null : strip_tags((string) $found[0]);
    });
}

/**
 * A piece of inline HTML cut where a translated text could not carry what is
 * there. A translation holds words and the editor's inline tags
 * (pg_tr_clean_inline()); an image, a form control, a button, an embed is
 * none of those, and a block swapped whole for its translation lost it. Every
 * other tag is a cut, an element whose content is not words
 * (pg_tr_opaque_tags()) is one cut with its content, and so is a comment. A
 * stretch whose inline tags do not close inside it (a <b> around a button)
 * is cut at those tags as well. The stretches between the cuts are the
 * texts; the cuts are drawn as they are. Extraction and drawing cut alike,
 * so the text a translator gets is the text the page looks up.
 *
 * @param string $html
 * @return array of array('text' | 'keep', html), in order
 */
function pg_tr_inline_pieces($html)
{
    $inline = pg_tr_inline_tags();
    $opaque = array_flip(pg_tr_opaque_tags());
    $tag_pattern = '~^(?:<!--.*?-->|<[a-zA-Z/!][^>]*>)$~s';
    $tokens = preg_split('~(<!--.*?-->|<[a-zA-Z/!][^>]*>)~s', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
    $pieces = array();
    $run = array();

    // A stretch of words and inline tags: one text when its tags close
    // inside it, otherwise its tags are cuts too.
    $flush = function () use (&$run, &$pieces, $tag_pattern) {
        if (!$run) {
            return;
        }

        $open = array();
        $balanced = true;

        foreach ($run as $token) {
            if (!preg_match($tag_pattern, $token) || !preg_match('~^<(/?)([a-zA-Z][a-zA-Z0-9]*)~', $token, $tag)) {
                continue;
            }

            $name = strtolower($tag[2]);

            if (($name === 'br') || ($name === 'wbr') || (substr($token, -2) === '/>')) {
                continue;
            }

            if ($tag[1] === '') {
                $open[] = $name;
            } elseif (array_pop($open) !== $name) {
                $balanced = false;
                break;
            }
        }

        $balanced = $balanced && !$open;
        $text = '';

        foreach ($run as $token) {
            if ($balanced || !preg_match($tag_pattern, $token)) {
                $text .= $token;
                continue;
            }

            if ($text !== '') {
                $pieces[] = array((trim(strip_tags($text)) === '') ? 'keep' : 'text', $text);
                $text = '';
            }

            $pieces[] = array('keep', $token);
        }

        if ($text !== '') {
            $pieces[] = array((trim(strip_tags($text)) === '') ? 'keep' : 'text', $text);
        }

        $run = array();
    };

    $count = count($tokens);

    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];

        if (!preg_match($tag_pattern, $token)) {
            $run[] = $token;
            continue;
        }

        $name = preg_match('~^<(/?)([a-zA-Z][a-zA-Z0-9-]*)~', $token, $tag) ? strtolower($tag[2]) : '';

        if (($name !== '') && isset($inline[$name])) {
            $run[] = $token;
            continue;
        }

        $flush();

        // An element whose content is not words: up to its own end tag.
        if (($name !== '') && ($tag[1] === '') && isset($opaque[$name]) && (substr($token, -2) !== '/>')) {
            $depth = 1;

            while (($depth > 0) && ($i + 1 < $count)) {
                $next = $tokens[++$i];
                $token .= $next;

                if (preg_match($tag_pattern, $next) && preg_match('~^<(/?)' . preg_quote($name, '~') . '\b~i', $next, $inner)) {
                    $depth += ($inner[1] === '') ? 1 : -1;
                }
            }
        }

        $pieces[] = array('keep', $token);
    }

    $flush();

    return $pieces;
}

/**
 * A translation of inline markup with the attributes put back that the
 * cleaner took off the page's tags (pg_tr_inline_attrs(): an id, data-*,
 * the attributes a collapse link or a tooltip works by). The store keeps the
 * cleaned tag; the page's own tag replaces each one the translation carries,
 * in order, so a link opens what it opened in the source language.
 *
 * @param string $raw        the text as the page printed it
 * @param string $translated its translation, cleaned tags
 * @return string
 */
function pg_tr_inline_restore_attrs($raw, $translated)
{
    $translated = (string) $translated;

    if ((strpos($translated, '<') === false) || !preg_match_all('~<([a-zA-Z][a-zA-Z0-9]*)(\s[^>]*)?>~', (string) $raw, $tags, PREG_SET_ORDER)) {
        return $translated;
    }

    $inline = pg_tr_inline_tags();
    $kept = pg_tr_inline_attrs();
    $queues = array();

    foreach ($tags as $tag) {
        $name = strtolower($tag[1]);

        if (!isset($inline[$name]) || empty($tag[2])) {
            continue;
        }

        // Only a tag that loses an attribute in the cleaner; a value is
        // consumed whole, so the words in a title are not read as names.
        preg_match_all('~([^\s"\'>/=]+)(?:\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'>]+))?~', $tag[2], $attrs);
        $lossy = false;

        foreach ($attrs[1] as $attr) {
            if (!isset($kept[strtolower($attr)])) {
                $lossy = true;
                break;
            }
        }

        if (!$lossy) {
            continue;
        }

        $void = in_array($name, array('br', 'wbr'), true);
        $clean = pg_tr_clean_inline($tag[0] . ($void ? '' : '</' . $name . '>'));

        if (!$void) {
            $clean = substr($clean, 0, -strlen('</' . $name . '>'));
        }

        $queues[$clean][] = $tag[0];
    }

    if (!$queues) {
        return $translated;
    }

    return preg_replace_callback('~<[a-z][a-z0-9]*\b[^>]*>~', function ($m) use (&$queues) {
        return empty($queues[$m[0]]) ? $m[0] : array_shift($queues[$m[0]]);
    }, $translated);
}

/**
 * A stretch of inline HTML the page printed, its texts in the current
 * language: cut by pg_tr_inline_pieces(), each text looked up, the cuts and
 * the tags' own attributes kept. Null when no text of it has a translation.
 *
 * @param string        $html
 * @param callable|null $lookup pg_tr_db_text() unless given
 * @param string|null   $path   the site's directory; PATH unless given
 * @return string|null
 */
function pg_tr_render_inline($html, $lookup = null, $path = null)
{
    if ($lookup === null) {
        $lookup = 'pg_tr_db_text';
    }

    $out = '';
    $changed = false;

    foreach (pg_tr_inline_pieces($html) as $piece) {
        if ($piece[0] !== 'text') {
            $out .= $piece[1];
            continue;
        }

        preg_match('~^(\s*)(.*?)(\s*)$~s', $piece[1], $parts);
        $core = $parts[2];
        $plain = (strpos($core, '<') === false);

        $found = $plain
            ? call_user_func($lookup, html_entity_decode($core, ENT_QUOTES | ENT_HTML5, 'UTF-8'), array('text'))
            : pg_tr_find_inline($core, array('inline'), $lookup, $path);

        if ($found === null) {
            $out .= $piece[1];
            continue;
        }

        $changed = true;
        $out .= $parts[1] . (($found[1] === 'inline') ? pg_tr_inline_restore_attrs($core, $found[0]) : h($found[0])) . $parts[3];
    }

    return $changed ? $out : null;
}

/**
 * A piece of stored HTML (a product description, a confirmation message, a
 * custom HTML block) as the texts a translator gets: every leaf block - one
 * with no block inside it - as one text, inline tags kept; text that sits
 * beside blocks as a text of its own. HTML with no block at all is one text.
 * An element a text cannot carry (an image, a form control, a button) cuts
 * it into the texts around it (pg_tr_inline_pieces()). Scripts, styles,
 * code and anything marked translate="no" are left out. The worded
 * attributes (an image's alt, a link's aria-label) follow the texts, each
 * a plain text of its own (pg_tr_html_attr_texts()).
 *
 * @param string $html
 * @return array of array(text, format) - normalised, translatable; an
 *               attribute's value as array(text, 'text', attribute name)
 */
function pg_tr_html_segments($html)
{
    $html = (string) $html;
    $attrs = pg_tr_html_attr_texts($html);
    $out = pg_tr_html_text_segments($html);

    return $attrs ? array_merge($out, $attrs) : $out;
}

/**
 * The words of pg_tr_html_segments(), the attributes left out.
 *
 * @param string        $html
 * @param callable|null $serializer node => HTML, pg_dom_html() unless given
 * @return array of array(text, format)
 */
function pg_tr_html_text_segments($html, $serializer = null)
{
    $out = array();

    if (trim(strip_tags($html)) === '') {
        return $out;
    }

    $push = function ($html) use (&$out) {
        foreach (pg_tr_inline_pieces($html) as $piece) {
            $inner = trim($piece[1]);

            if (($piece[0] !== 'text') || ($inner === '')) {
                continue;
            }

            $plain = (strpos($inner, '<') === false);
            $format = $plain ? 'text' : 'inline';
            $value = $plain ? html_entity_decode($inner, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $inner;
            $normalized = pg_tr_normalize($value, $format);

            if (($normalized !== '') && pg_tr_translatable($normalized)) {
                $out[] = array($normalized, $format);
            }
        }
    };

    $blocks = pg_tr_block_tags();

    if (!preg_match('~<(' . implode('|', $blocks) . ')\b~i', $html)) {
        $push(trim($html));
        return $out;
    }

    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8"?><div id="pg-tr-root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $root = $document->getElementById('pg-tr-root');

    if (!$root) {
        return $out;
    }

    // The serializer percent-encodes an address, the page does not: the
    // addresses pass it by.
    $held = pg_tr_addresses_hold($document);
    $serialize = function ($node) use ($held, $serializer) {
        return strtr((string) call_user_func(($serializer === null) ? 'pg_dom_html' : $serializer, $node), $held);
    };

    $skip = array('script' => 1, 'style' => 1, 'template' => 1, 'noscript' => 1, 'code' => 1, 'pre' => 1, 'textarea' => 1, 'svg' => 1, 'math' => 1, 'iframe' => 1, 'object' => 1);
    $block_set = array_flip($blocks);

    $inner_html = function ($node) use ($serialize) {
        $html = '';

        foreach ($node->childNodes as $child) {
            $html .= $serialize($child);
        }

        return $html;
    };

    $has_block = function ($node) use (&$has_block, $block_set) {
        foreach ($node->childNodes as $child) {
            if (($child->nodeType === XML_ELEMENT_NODE) && (isset($block_set[strtolower($child->nodeName)]) || $has_block($child))) {
                return true;
            }
        }

        return false;
    };

    $walk = function ($node) use (&$walk, $push, $inner_html, $serialize, $has_block, $skip, $block_set) {
        $run = '';

        $flush = function () use (&$run, $push) {
            if (trim(strip_tags($run)) !== '') {
                $push(trim($run));
            }

            $run = '';
        };

        foreach ($node->childNodes as $child) {
            if ($child->nodeType === XML_ELEMENT_NODE) {
                $name = strtolower($child->nodeName);

                if (isset($skip[$name]) || ($child->getAttribute('translate') === 'no') || preg_match('~(^|\s)notranslate(\s|$)~', (string) $child->getAttribute('class'))) {
                    $flush();
                    continue;
                }

                if (isset($block_set[$name]) || $has_block($child)) {
                    $flush();

                    if ($has_block($child)) {
                        $walk($child);
                    } else {
                        $push(trim($inner_html($child)));
                    }

                    continue;
                }
            }

            if (($child->nodeType === XML_ELEMENT_NODE) || ($child->nodeType === XML_TEXT_NODE)) {
                $run .= $serialize($child);
            }
        }

        $flush();
    };

    $walk($root);

    return $out;
}

/**
 * The segments of one stored field, ready for pg_tr_store_segments().
 *
 * @param string $field the field name; a field split into several texts
 *                      gets "#n" after it, an attribute's value
 *                      "@<attribute>#n"
 * @param string $html
 * @param int    $position running counter
 * @return array
 */
function pg_tr_field_segments($field, $html, &$position)
{
    $segments = array();
    $parts = pg_tr_html_segments($html);
    $texts = 0;

    foreach ($parts as $part) {
        $texts += isset($part[2]) ? 0 : 1;
    }

    $many = ($texts > 1);
    $i = 0;
    $a = 0;

    foreach ($parts as $part) {
        list($text, $format) = $part;

        if (isset($part[2])) {
            $name = $field . '@' . $part[2] . '#' . $a++;
        } else {
            $name = $many ? $field . '#' . $i : $field;
            $i++;
        }

        $segments[] = array(
            'hash'     => pg_tr_hash($text, $format),
            'text'     => $text,
            'format'   => $format,
            'node_id'  => 'field',
            'field'    => $name,
            'position' => $position++,
        );
    }

    return $segments;
}

/**
 * The segment of a stored plain text that is sent as it is (the body of a
 * plain-text e-mail), read whole by pg_tr_text(): never cut or cleaned as
 * HTML, so an address in angle brackets or an "&amp;" somebody typed stays
 * part of it. None for a text with nothing to translate.
 *
 * @param string $field
 * @param string $text
 * @param int    $position in the owner; moves on
 * @param string $node_id
 * @return array one segment, or none
 */
function pg_tr_plain_segments($field, $text, &$position, $node_id = 'field')
{
    $normalized = pg_tr_normalize((string) $text, 'text');

    if (($normalized === '') || !pg_tr_translatable($normalized)) {
        return array();
    }

    return array(array(
        'hash'     => pg_tr_hash($normalized, 'text'),
        'text'     => $normalized,
        'format'   => 'text',
        'node_id'  => $node_id,
        'field'    => $field,
        'position' => $position++,
    ));
}

/* ---------------------------------------------------------------------------
   Extraction
   --------------------------------------------------------------------------- */

/**
 * Writes the segments of many owners of one type at once: the strings in
 * batches, then the uses replaced for the whole type. Used where there are
 * thousands of owners (the catalog), where one round trip per owner would be
 * the slow part of an update.
 *
 * @param string $owner_type
 * @param array  $by_owner owner_id => segments; owners not listed keep nothing
 * @param string $kind
 * @param array  $kinds    field => kind, for fields of another kind (seo)
 * @param array|null $only owner ids whose uses are replaced, the others of
 *                   the type kept (one item read again on its save); null
 *                   for the whole type
 * @return int segments written
 */
function pg_tr_store_owner_type($owner_type, $by_owner, $kind = 'content', $kinds = array(), $only = null)
{
    $now = time();
    $where = "owner_type = '" . e($owner_type) . "'";

    if (is_array($only)) {
        $only = array_values(array_filter(array_map('intval', $only)));
        $where .= $only ? " AND owner_id IN (" . implode(',', $only) . ")" : " AND 0";
    }

    $strings = array();

    foreach ($by_owner as $segments) {
        foreach ($segments as $segment) {
            $base = preg_replace('~#\d+$~', '', $segment['field']);
            $strings[$segment['hash']] = array($segment['text'], $segment['format'], isset($kinds[$base]) ? $kinds[$base] : $kind);
        }
    }

    // The strings, a few hundred to a statement.
    $ids = array();

    foreach (array_chunk($strings, 200, true) as $chunk) {
        $values = array();

        foreach ($chunk as $hash => $row) {
            $values[] = "('" . e($hash) . "', '" . e($row[0]) . "', '" . e($row[1]) . "', '" . e($row[2]) . "', '" . mb_strlen($row[0]) . "', '$now', '$now')";
        }

        db("INSERT INTO translation_strings (hash, source_text, format, kind, chars, first_seen, last_seen)
            VALUES " . implode(',', $values) . "
            ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen)");
    }

    foreach (array_chunk(array_keys($strings), 500) as $chunk) {
        foreach ((array) db_items("SELECT id, hash FROM translation_strings WHERE hash IN ('" . implode("','", array_map('e', $chunk)) . "')") as $row) {
            $ids[$row['hash']] = (int) $row['id'];
        }
    }

    // The wording a field had before, so a changed text keeps the old
    // translation beside it as context.
    $previous = array();

    foreach ((array) db_items("SELECT owner_id, field, string_id, prev_string_id FROM translation_uses WHERE $where") as $row) {
        $previous[$row['owner_id'] . '|' . $row['field']] = $row;
    }

    $values = array();
    $count = 0;

    // Which of the wordings a changed text had were translated.
    $asked = array();

    foreach ($previous as $row) {
        if ((int) $row['prev_string_id'] > 0) {
            $asked[] = $row['string_id'];
            $asked[] = $row['prev_string_id'];
        }
    }

    $translated = pg_tr_translated_ids($asked);

    foreach ($by_owner as $owner_id => $segments) {
        foreach ($segments as $segment) {
            if (!isset($ids[$segment['hash']])) {
                continue;
            }

            $string_id = $ids[$segment['hash']];
            $key = (int) $owner_id . '|' . $segment['field'];
            $prev = pg_tr_use_previous_id(isset($previous[$key]) ? $previous[$key] : null, $string_id, $translated);

            $values[] = "('$string_id', '" . e($owner_type) . "', '" . (int) $owner_id . "', '" . e($segment['node_id']) . "', '" . e($segment['field']) . "', '" . (int) $segment['position'] . "', '$prev', '$now')";
            $count++;
        }
    }

    pg_tr_uses_replace($where, $values);

    pg_tr_addresses_hand_over($strings, $ids);

    return $count;
}

/**
 * Whether a table has a column, for the catalog fields that arrived over the
 * years.
 */
function pg_tr_has_column($table, $column)
{
    static $cache = array();
    $key = $table . '.' . $column;

    if (!isset($cache[$key])) {
        $cache[$key] = (bool) db_value("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '" . e($table) . "' AND COLUMN_NAME = '" . e($column) . "'");
    }

    return $cache[$key];
}

/**
 * The catalog: every enabled product and product group (the name as the
 * visitor reads it - short_description, and a group's name -
 * descriptions, details, keywords, SEO title and description) and every
 * attribute with its options.
 *
 * @return array('owners' => int, 'segments' => int)
 */
function pg_tr_extract_catalog()
{
    $summary = array('owners' => 0, 'segments' => 0);

    if (!defined('ECOMMERCE') || !ECOMMERCE) {
        return $summary;
    }

    if (function_exists('set_time_limit')) {
        pg_time_limit(300);
    }

    $seo = pg_tr_catalog_seo_kinds();

    foreach (array('product', 'product_group') as $owner_type) {
        $by_owner = pg_tr_catalog_owner_segments($owner_type);
        $summary['owners'] += count($by_owner);
        $summary['segments'] += pg_tr_store_owner_type($owner_type, $by_owner, 'content', $seo);
    }

    // The alt texts of the products' pictures; the products are counted.
    $summary['segments'] += pg_tr_store_owner_type('product_picture', pg_tr_product_picture_segments());

    // The questions the products ask in the cart.
    $summary['segments'] += pg_tr_store_owner_type('product_form', pg_tr_product_form_segments());

    // Attributes: the label (or the name, when there is no label) and every
    // option.
    if (pg_tr_has_column('product_attributes', 'id')) {
        $by_owner = array();
        $label_column = pg_tr_has_column('product_attributes', 'label') ? 'label' : 'name';

        foreach ((array) db_items("SELECT id, name, $label_column AS label FROM product_attributes ORDER BY id") as $row) {
            $position = 0;
            $label = pg_product_attribute_title($row['label'], $row['name']);
            $by_owner[(int) $row['id']] = pg_tr_field_segments('label', $label, $position);
        }

        // The unit a page prints after a number (pg_product_attribute_value_text()).
        if (pg_tr_has_column('product_attributes', 'unit')) {
            foreach ((array) db_items("SELECT id, unit FROM product_attributes WHERE unit != '' ORDER BY id") as $row) {
                $position = count($by_owner[(int) $row['id']]);

                foreach (pg_tr_field_segments('unit', (string) $row['unit'], $position) as $segment) {
                    $segment['node_id'] = 'option';
                    $by_owner[(int) $row['id']][] = $segment;
                }
            }
        }

        if (pg_tr_has_column('product_attribute_options', 'product_attribute_id')) {
            foreach ((array) db_items("SELECT id, product_attribute_id AS attribute_id, label FROM product_attribute_options ORDER BY product_attribute_id, sort_order, id") as $row) {
                $aid = (int) $row['attribute_id'];
                $position = isset($by_owner[$aid]) ? count($by_owner[$aid]) : 0;

                foreach (pg_tr_field_segments('option:' . (int) $row['id'], (string) $row['label'], $position) as $segment) {
                    $segment['node_id'] = 'option';
                    $by_owner[$aid][] = $segment;
                }
            }
        }

        $by_owner = array_filter($by_owner);
        $summary['owners'] += count($by_owner);
        $summary['segments'] += pg_tr_store_owner_type('attribute', $by_owner, 'option');
    }

    // Offers: every enabled offer's texts (pg_tr_offer_segments()). The
    // pass over the finished page swaps them where a page prints them.
    $by_owner = pg_tr_catalog_owner_segments('offer');
    $summary['owners'] += count($by_owner);
    $summary['segments'] += pg_tr_store_owner_type('offer', $by_owner, 'content');

    return $summary;
}

/**
 * The fields of a product or product group whose kind is seo.
 *
 * @return array field => kind
 */
function pg_tr_catalog_seo_kinds()
{
    return array('title' => 'seo', 'meta_description' => 'seo');
}

/**
 * The columns of a product or a product group that hold words a visitor
 * reads, in the order the Translations screen lists them. A group's name
 * is one of them (the tree of groups and the breadcrumb print it); a
 * product's name is its unique stock code. A group has no out of stock
 * message.
 *
 * @param string $owner_type product | product_group
 * @return string[]
 */
function pg_tr_catalog_text_fields($owner_type)
{
    $fields = array('short_description', 'full_description', 'details', 'keywords', 'title', 'meta_description');

    if ($owner_type === 'product') {
        $fields[] = 'out_of_stock_message';
    } else {
        array_unshift($fields, 'name');
    }

    return $fields;
}

/**
 * The segments of the enabled products, product groups or offers, or of the
 * one with $owner_id (none when it is disabled or gone).
 *
 * @param string $owner_type product | product_group | offer
 * @param int    $owner_id   0 for all of them
 * @return array owner_id => segments
 */
function pg_tr_catalog_owner_segments($owner_type, $owner_id = 0)
{
    $owner_id = (int) $owner_id;
    $by_owner = array();

    if ($owner_type === 'offer') {
        $fields = array_values(array_filter(pg_tr_offer_fields(), function ($field) {
            return pg_tr_has_column('offers', $field);
        }));

        if (!$fields) {
            return $by_owner;
        }

        foreach ((array) db_items("SELECT id, " . implode(', ', $fields) . " FROM offers WHERE status = 'enabled'" . (($owner_id > 0) ? " AND id = '$owner_id'" : '') . " ORDER BY id") as $row) {
            $segments = pg_tr_offer_segments($row, $fields);

            if ($segments) {
                $by_owner[(int) $row['id']] = $segments;
            }
        }

        return $by_owner;
    }

    // A product is shown by its short_description; its name is a unique stock
    // code and is never offered. A group is shown by both: its card and
    // heading print short_description (the name where that is empty), the tree
    // of groups and the breadcrumb print name.
    $tables = array('product' => 'products', 'product_group' => 'product_groups');

    if (!isset($tables[$owner_type])) {
        return $by_owner;
    }

    $table = $tables[$owner_type];
    $fields = array_values(array_filter(pg_tr_catalog_text_fields($owner_type), function ($field) use ($table) {
        return pg_tr_has_column($table, $field);
    }));

    if (!$fields) {
        return $by_owner;
    }

    $conditions = array();

    if (pg_tr_has_column($table, 'enabled')) {
        $conditions[] = "enabled = '1'";
    }

    if ($owner_id > 0) {
        $conditions[] = "id = '$owner_id'";
    }

    $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
    $offset = 0;

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');

    do {
        $rows = db_items("SELECT id, " . implode(', ', $fields) . " FROM $table$where ORDER BY id LIMIT $offset, 1000");
        $rows = is_array($rows) ? $rows : array();

        // One item read on its save: its rich texts are kept for the
        // pictures in them (pg_picture_tr_item_saved()), read no second time.
        if ($owner_id > 0) {
            pg_picture_tr_item_texts($owner_type, $owner_id, $rows ? pg_picture_tr_item_row_texts($rows[0]) : array());
        }

        foreach ($rows as $row) {
            $position = 0;
            $segments = array();

            // The same words in both boxes are one text.
            if (isset($row['name'], $row['short_description']) && (pg_tr_normalize($row['name']) === pg_tr_normalize($row['short_description']))) {
                $row['name'] = '';
            }

            foreach ($fields as $field) {
                $segments = array_merge($segments, pg_tr_field_segments($field, (string) $row[$field], $position));
            }

            if ($segments) {
                $by_owner[(int) $row['id']] = $segments;
            }
        }

        $offset += 1000;
    } while (count($rows) === 1000);

    return $by_owner;
}

/**
 * The alt texts of the enabled products' pictures, or of the one with
 * $owner_id (none when it is disabled or gone): an owner type of their own,
 * so that the shop's search, which reads a product's translated texts, finds
 * no product by its pictures.
 *
 * @param int $owner_id 0 for all of them
 * @return array product id => segments, the main picture first
 */
function pg_tr_product_picture_segments($owner_id = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_picture_text.php');

    $by_owner = array();

    if (!pg_product_pictures_ready()) {
        return $by_owner;
    }

    $ids = (array) db_values("SELECT id FROM products WHERE enabled = '1'" . (((int) $owner_id > 0) ? " AND id = '" . (int) $owner_id . "'" : '') . " ORDER BY id");

    foreach (array_chunk($ids, 1000) as $chunk) {
        $alts = pg_product_image_alts($chunk);

        if (!$alts) {
            continue;
        }

        $more_images = pg_product_more_images(array_keys($alts));

        foreach ((array) db_items("SELECT id, image_name FROM products WHERE id IN (" . implode(',', array_keys($alts)) . ") ORDER BY id") as $row) {
            $id = (int) $row['id'];
            $position = 0;

            foreach (array_merge(array($row['image_name']), $more_images[$id] ?? array()) as $name) {
                $key = pg_product_picture_key($name);

                // By the picture, so another order of the pictures changes no text.
                foreach (pg_tr_plain_segments('image_alt:' . substr(md5($key), 0, 16), $alts[$id][$key] ?? '', $position) as $segment) {
                    $by_owner[$id][] = $segment;
                }
            }
        }
    }

    return $by_owner;
}

/**
 * The product forms of the enabled products, or of the one with $owner_id
 * (none when it is disabled, asks nothing or is gone): the title over the
 * questions, and every question's label, help text and options. An owner type
 * of their own, so that the shop's search, which reads a product's translated
 * texts, finds no product by what it asks.
 *
 * @param int $owner_id 0 for all of them
 * @return array product id => segments
 */
function pg_tr_product_form_segments($owner_id = 0)
{
    $by_owner = array();
    $where = "enabled = '1' AND form = '1'" . (((int) $owner_id > 0) ? " AND id = '" . (int) $owner_id . "'" : '');

    foreach ((array) db_items("SELECT id, form_name FROM products WHERE " . $where . " ORDER BY id") as $row) {
        $position = 0;
        $by_owner[(int) $row['id']] = pg_tr_field_segments('form_name', (string) $row['form_name'], $position);
    }

    return $by_owner ? array_filter(pg_tr_form_field_segments('product_id', "IN (SELECT id FROM products WHERE " . $where . ")", $by_owner)) : $by_owner;
}

/**
 * Lets go of the picture and form texts of products deleted since they were
 * read.
 *
 * @return int uses removed
 */
function pg_tr_product_pictures_prune()
{
    return db("DELETE FROM translation_uses WHERE owner_type IN ('product_picture', 'product_form') AND owner_id NOT IN (SELECT id FROM products)")
        ? (int) mysqli_affected_rows(db::$con) : 0;
}

/**
 * The owner types whose rows a visitor reads by a name and a description,
 * with the table and the rows a visitor is offered: a service open to
 * booking (as pg_booking_widget_data() reads them), an enabled shipping
 * method, a contact group that is a mailing list of E-mail Preferences.
 *
 * @return array owner type => array(table, condition)
 */
function pg_tr_named_row_specs()
{
    return array(
        'booking_service' => array('booking_services', 'enabled = 1 AND length_minutes > 0'),
        'shipping_method' => array('shipping_methods', "status = 'enabled'"),
        'contact_group'   => array('contact_groups', 'email_subscription = 1'),
    );
}

/**
 * The read of the rows of one of these types a visitor is offered, or of the
 * one with $owner_id (none when it is closed or gone). Pure.
 *
 * @param string $owner_type a key of pg_tr_named_row_specs()
 * @param int    $owner_id   0 for all of them
 * @return string SQL, '' for another type
 */
function pg_tr_named_rows_sql($owner_type, $owner_id = 0)
{
    $specs = pg_tr_named_row_specs();

    if (!isset($specs[$owner_type])) {
        return '';
    }

    return 'SELECT id, name, description FROM ' . $specs[$owner_type][0] . ' WHERE ' . $specs[$owner_type][1]
        . (((int) $owner_id > 0) ? " AND id = '" . (int) $owner_id . "'" : '') . ' ORDER BY id';
}

/**
 * The segments of one of these rows: its name, then its description. Pure.
 *
 * @param array $row name, description
 * @return array
 */
function pg_tr_named_row_segments($row)
{
    $position = 0;

    return array_merge(
        pg_tr_field_segments('name', trim((string) ($row['name'] ?? '')), $position),
        pg_tr_field_segments('description', trim((string) ($row['description'] ?? '')), $position)
    );
}

/**
 * The segments of the booking texts the site wrote in Settings › Bookings
 * and a visitor reads whatever service they book: the words after a booking
 * and for a time just taken. They are plain text, so none is cut or decoded
 * as markup. Pure.
 *
 * @param string $stored   config_text booking_texts (JSON)
 * @param int    $position of the first one
 * @return array
 */
function pg_tr_booking_text_segments($stored, $position)
{
    $texts = json_decode((string) $stored, true);
    $texts = pg_booking_settings_texts_clean(is_array($texts) ? $texts : array());
    $segments = array();

    foreach (array('done', 'taken') as $field) {
        $text = pg_tr_normalize($texts[$field] ?? '', 'text');

        if (($text === '') || !pg_tr_translatable($text)) {
            continue;
        }

        $segments[] = array(
            'hash'     => pg_tr_hash($text, 'text'),
            'text'     => $text,
            'format'   => 'text',
            'node_id'  => 'field',
            'field'    => $field,
            'position' => $position++,
        );
    }

    return $segments;
}

/**
 * Reads the rows of one of these types and replaces the uses of the type, or
 * only those of the row with $owner_id. Nothing is touched while the shop is
 * off (shipping methods) or the table is not there yet.
 *
 * @param string $owner_type a key of pg_tr_named_row_specs()
 * @param int    $owner_id   0 for all of them
 * @return array('owners' => int, 'segments' => int)
 */
function pg_tr_extract_named_rows($owner_type, $owner_id = 0)
{
    $summary = array('owners' => 0, 'segments' => 0);
    $specs = pg_tr_named_row_specs();

    if (!isset($specs[$owner_type]) || !pg_schema_has($specs[$owner_type][0])
        || (($owner_type === 'shipping_method') && (!defined('ECOMMERCE') || !ECOMMERCE))) {
        return $summary;
    }

    $by_owner = array();

    // Read from the table: pg_config_text() keeps the value it read first,
    // which in the save that changed them is the one before.
    $booking_texts = (($owner_type === 'booking_service') && pg_schema_has('config_text'))
        ? (string) db_value("SELECT value FROM config_text WHERE name = 'booking_texts'") : '';

    foreach ((array) db_items(pg_tr_named_rows_sql($owner_type, $owner_id)) as $row) {
        $segments = pg_tr_named_row_segments($row);
        $by_owner[(int) $row['id']] = array_merge($segments, pg_tr_booking_text_segments($booking_texts, count($segments)));
    }

    $by_owner = array_filter($by_owner);
    $summary['owners'] = count($by_owner);
    $summary['segments'] = pg_tr_store_owner_type($owner_type, $by_owner, 'content', array(), ((int) $owner_id > 0) ? array((int) $owner_id) : null);

    return $summary;
}

/**
 * Reads one product, product group, offer, form, bookable service, shipping
 * method, mailing list, automatic e-mail, calendar event, photo gallery
 * album or photo, or menu again, as
 * its save left it, and replaces only its own uses: the rest of its group is not read. A
 * disabled or deleted one keeps no uses. A menu no translatable page shows
 * is not read (pg_tr_menu_shown()).
 *
 * @param string $owner_type one of pg_tr_saved_owner_types()
 * @param int    $owner_id
 * @return int segments written
 */
function pg_tr_extract_owner($owner_type, $owner_id)
{
    $owner_id = (int) $owner_id;

    if ($owner_id <= 0) {
        return 0;
    }

    if ($owner_type === 'form') {
        return pg_tr_store_owner_type('form', pg_tr_form_owner_segments($owner_id), 'content', array(), array($owner_id));
    }

    if ($owner_type === 'menu') {
        return pg_tr_menu_shown($owner_id) ? pg_tr_extract_menu($owner_id) : 0;
    }

    if (in_array($owner_type, array('gallery_album', 'gallery_photo'), true)) {
        return pg_tr_extract_gallery($owner_type, $owner_id)['segments'];
    }

    if ($owner_type === 'calendar_event') {
        require_once(PG_FUNCTIONS_DIR . '/includes/translate/calendar_events.php');
        return pg_tr_extract_calendar_events($owner_id)['segments'];
    }

    if (isset(pg_tr_named_row_specs()[$owner_type])) {
        return pg_tr_extract_named_rows($owner_type, $owner_id)['segments'];
    }

    if ($owner_type === 'campaign_profile') {
        return pg_tr_extract_campaign_profiles($owner_id)['segments'];
    }

    if (!in_array($owner_type, array('product', 'product_group', 'offer'), true) || !defined('ECOMMERCE') || !ECOMMERCE) {
        return 0;
    }

    $kinds = ($owner_type === 'offer') ? array() : pg_tr_catalog_seo_kinds();
    $beside = ($owner_type === 'product')
        ? pg_tr_store_owner_type('product_picture', pg_tr_product_picture_segments($owner_id), 'content', array(), array($owner_id))
            + pg_tr_store_owner_type('product_form', pg_tr_product_form_segments($owner_id), 'content', array(), array($owner_id)) : 0;

    return $beside + pg_tr_store_owner_type($owner_type, pg_tr_catalog_owner_segments($owner_type, $owner_id), 'content', $kinds, array($owner_id));
}

/**
 * The texts of an offer a visitor reads: the message an applied offer shows
 * (description; without one the code is shown, which is not translated),
 * the message and the button label of an offer the cart suggests.
 *
 * @return array
 */
function pg_tr_offer_fields()
{
    return array('description', 'upsell_message', 'upsell_action_button_label');
}

/**
 * The segments of one offers row: its $fields in order, each one text.
 *
 * @param array $row    an offers row
 * @param array $fields the fields of pg_tr_offer_fields() the table has
 * @return array
 */
function pg_tr_offer_segments($row, $fields)
{
    $position = 0;
    $segments = array();

    foreach ($fields as $field) {
        $text = isset($row[$field]) ? trim((string) $row[$field]) : '';

        if ($text !== '') {
            $segments = array_merge($segments, pg_tr_field_segments($field, $text, $position));
        }
    }

    return $segments;
}

/**
 * The body of a form's plain-text e-mail to its sender, while that e-mail is
 * on. A body left empty is written from the fields' labels, which are texts
 * of their own (pg_cf_email_body_or_default()). Pure.
 *
 * @param array $row      custom_form_pages: submitter_email,
 *                        submitter_email_format, submitter_email_body
 * @param int   $position
 * @return array
 */
function pg_tr_form_mail_body_segments($row, &$position)
{
    if (empty($row['submitter_email']) || ((string) $row['submitter_email_format'] !== 'plain_text')) {
        return array();
    }

    return pg_tr_plain_segments('submitter_email_body', (string) $row['submitter_email_body'], $position);
}

/**
 * The texts of the order receipt a checkout page sends: its subject, and the
 * header and footer of a plain-text one (an HTML receipt is a page of its
 * own). None while the page sends no receipt. Pure.
 *
 * @param array|null $row      pg_order_checkout_page_row()
 * @param int        $position
 * @return array
 */
function pg_tr_receipt_segments($row, &$position)
{
    if (!is_array($row) || empty($row['order_receipt_email'])) {
        return array();
    }

    $fields = array('order_receipt_email_subject');

    if ((string) $row['order_receipt_email_format'] === 'plain_text') {
        $fields[] = 'order_receipt_email_header';
        $fields[] = 'order_receipt_email_footer';
    }

    // The built-in subject is offered in the site's own language, as the mail asks for it.
    $row['order_receipt_email_subject'] = pg_order_receipt_subject_in($row['order_receipt_email_subject'], pg_tr_source_language());

    $segments = array();

    foreach ($fields as $field) {
        $segments = array_merge($segments, pg_tr_plain_segments($field, (string) $row[$field], $position, 'page'));
    }

    return $segments;
}

/**
 * The actions of a campaign profile whose e-mail is about an order, so it is
 * written in the order's language (pg_auto_campaign_lang()). An e-mail of
 * another action names no order and goes out as the profile is written.
 *
 * @return string[]
 */
function pg_tr_campaign_profile_actions()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/forms/email_campaign_profile_form.php');

    return array_merge(pg_email_campaign_profile_commerce_actions(), pg_email_campaign_profile_access_actions());
}

/**
 * The read of the campaign profiles whose words are translated, or of the
 * one with $profile_id (none when it is off, gone or of another action).
 *
 * @param int $profile_id 0 for all of them
 * @return string SQL
 */
function pg_tr_campaign_profiles_sql($profile_id = 0)
{
    return "SELECT id, enabled, action, subject, format, body FROM email_campaign_profiles
        WHERE enabled = 1 AND action IN ('" . implode("', '", pg_tr_campaign_profile_actions()) . "')"
        . (((int) $profile_id > 0) ? " AND id = '" . (int) $profile_id . "'" : '') . ' ORDER BY id';
}

/**
 * The words of an automatic e-mail: the subject and, when it goes as plain
 * text, the body (an HTML one is a page of its own). Each is one whole text,
 * its ^^field^^ names kept by pg_tr_result_check().
 *
 * @param array $row email_campaign_profiles: enabled, action, subject, format, body
 * @return array
 */
function pg_tr_campaign_profile_segments($row)
{
    if (empty($row['enabled']) || !in_array((string) $row['action'], pg_tr_campaign_profile_actions(), true)) {
        return array();
    }

    $position = 0;
    $segments = pg_tr_plain_segments('subject', (string) $row['subject'], $position);

    return ((string) $row['format'] === 'plain_text')
        ? array_merge($segments, pg_tr_plain_segments('body', (string) $row['body'], $position)) : $segments;
}

/**
 * Reads the automatic e-mails and replaces the uses of all of them, or only
 * those of the profile with $profile_id: one that is off or deleted keeps
 * none. Nothing is touched while the shop is off, which sends none of them.
 *
 * @param int $profile_id 0 for all of them
 * @return array('owners' => int, 'segments' => int)
 */
function pg_tr_extract_campaign_profiles($profile_id = 0)
{
    $summary = array('owners' => 0, 'segments' => 0);
    $rows = (defined('ECOMMERCE') && ECOMMERCE) ? db_items(pg_tr_campaign_profiles_sql($profile_id)) : null;

    if (!is_array($rows)) {
        return $summary;
    }

    $by_owner = array();

    foreach ($rows as $row) {
        $by_owner[(int) $row['id']] = pg_tr_campaign_profile_segments($row);
    }

    $by_owner = array_filter($by_owner);
    $summary['owners'] = count($by_owner);
    $summary['segments'] = pg_tr_store_owner_type('campaign_profile', $by_owner, 'content', array(), ((int) $profile_id > 0) ? array((int) $profile_id) : null);

    return $summary;
}

/**
 * The texts of the custom forms, or of the one on page $page_id: the title,
 * the button's label, the confirmation message, the message shown to whoever
 * answered it already, the subject of the e-mail sent to the sender and
 * its body when it goes as plain text (an HTML one is a page of its own),
 * and every field's label, help text and options.
 *
 * @param int $page_id 0 for every form
 * @return array page_id => segments
 */
function pg_tr_form_owner_segments($page_id = 0)
{
    $page_id = (int) $page_id;
    $only = ($page_id > 0) ? " WHERE page_id = '$page_id'" : '';
    $by_owner = array();

    foreach ((array) db_items("SELECT page_id, form_name, submit_button_label, confirmation_message, return_message, submitter_email, submitter_email_subject, submitter_email_format, submitter_email_body FROM custom_form_pages" . $only . " ORDER BY page_id") as $row) {
        $position = 0;
        $pid = (int) $row['page_id'];
        $by_owner[$pid] = array_merge(
            pg_tr_field_segments('form_name', (string) $row['form_name'], $position),
            pg_tr_field_segments('submit_button_label', (string) $row['submit_button_label'], $position),
            pg_tr_field_segments('confirmation_message', (string) $row['confirmation_message'], $position),
            pg_tr_field_segments('return_message', (string) $row['return_message'], $position),
            // Read whole by pg_cf_form_mails_send() in the form's e-mails;
            // its ^^field^^ tokens are kept by pg_tr_result_check().
            pg_tr_field_segments('submitter_email_subject', (string) $row['submitter_email_subject'], $position),
            pg_tr_form_mail_body_segments($row, $position)
        );
    }

    return array_filter(pg_tr_form_field_segments('page_id', ($page_id > 0) ? "= '$page_id'" : '> 0', $by_owner));
}

/**
 * The texts of the fields of forms - each one's label, help text, refusal
 * and options - after those read already.
 *
 * @param string $owner_column form_fields' column that names the form's owner: page_id | product_id
 * @param string $which        the SQL condition on it
 * @param array  $by_owner     owner_id => segments
 * @return array owner_id => segments
 */
function pg_tr_form_field_segments($owner_column, $which, $by_owner)
{
    $columns = array('label');

    foreach (array('information', 'validation_message') as $column) {
        if (pg_tr_has_column('form_fields', $column)) {
            $columns[] = $column;
        }
    }

    foreach ((array) db_items("SELECT id, $owner_column, " . implode(', ', $columns) . " FROM form_fields WHERE $owner_column $which ORDER BY $owner_column, sort_order") as $row) {
        $owner = (int) $row[$owner_column];
        $position = isset($by_owner[$owner]) ? count($by_owner[$owner]) : 0;

        foreach ($columns as $column) {
            foreach (pg_tr_field_segments($column . ':' . (int) $row['id'], (string) $row[$column], $position) as $segment) {
                $segment['node_id'] = 'field';
                $by_owner[$owner][] = $segment;
            }
        }
    }

    if (pg_tr_has_column('form_field_options', 'label')) {
        foreach ((array) db_items("SELECT o.id, o.label, f.$owner_column FROM form_field_options o INNER JOIN form_fields f ON f.id = o.form_field_id WHERE f.$owner_column $which ORDER BY f.$owner_column, o.id") as $row) {
            $owner = (int) $row[$owner_column];
            $position = isset($by_owner[$owner]) ? count($by_owner[$owner]) : 0;

            foreach (pg_tr_field_segments('option:' . (int) $row['id'], (string) $row['label'], $position) as $segment) {
                $segment['node_id'] = 'option';
                $by_owner[$owner][] = $segment;
            }
        }
    }

    return $by_owner;
}

/**
 * The custom forms: the title, the confirmation message, the subject of the
 * e-mail sent to the sender, and every field's label, help text and
 * options - the texts the validation messages, the confirmation and the
 * sender's e-mail repeat. One owner per form page.
 *
 * @return array('owners' => int, 'segments' => int)
 */
function pg_tr_extract_forms()
{
    $summary = array('owners' => 0, 'segments' => 0);
    $by_owner = pg_tr_form_owner_segments();
    $summary['owners'] = count($by_owner);
    $summary['segments'] = pg_tr_store_owner_type('form', $by_owner);

    // The records of the forms a widget includes in the translation; a form
    // no widget includes any more keeps none.
    $record_forms = pg_tr_record_forms();

    foreach ($record_forms as $form_page_id) {
        $summary['segments'] += pg_tr_extract_form_records($form_page_id);
    }

    db("DELETE FROM translation_uses WHERE owner_type = 'form_records'"
        . ($record_forms ? " AND owner_id NOT IN (" . implode(',', array_map('intval', $record_forms)) . ")" : ''));

    return $summary;
}

/* ---------------------------------------------------------------------------
   The records of a form a widget shows
   --------------------------------------------------------------------------- */

/**
 * The widget types that show a form's records: the record's own page first,
 * then the list with its earlier names, which render the same widget
 * (_expand_system_widgets()).
 *
 * @return array
 */
function pg_tr_record_widget_types()
{
    return array('form_item_view', 'form_list_view', 'submitted_forms_list', 'form_list', 'blog_list');
}

/**
 * The custom form a form list or form item view widget shows. With
 * $included, only when the widget includes the form's records in the
 * translation (its "include the contents in translation" setting).
 *
 * @param string|null $config_json system_region_config
 * @param bool        $included
 * @return int the form's page id, 0 for none
 */
function pg_tr_widget_record_form($config_json, $included = true)
{
    $config = ($config_json !== null && $config_json !== '') ? json_decode((string) $config_json, true) : null;

    if (!is_array($config) || ($included && empty($config['translate_records']))) {
        return 0;
    }

    $type = isset($config['regionType']) ? (string) $config['regionType'] : '';

    if (!in_array($type, pg_tr_record_widget_types(), true)) {
        return 0;
    }

    foreach (array('custom_form_page_id', 'form_page_id') as $key) {
        if (isset($config[$key]) && ((int) $config[$key] > 0)) {
            return (int) $config[$key];
        }
    }

    if (!empty($config['source_page']) && is_string($config['source_page'])) {
        return (int) db_value("SELECT page_id FROM page WHERE page_name = '" . e($config['source_page']) . "' LIMIT 1");
    }

    return 0;
}

/**
 * The settings of a new widget, or of one just given another form, with
 * "Include the contents in translation" on where it comes on: the widget
 * shows the records of a form used as a collection, and not to each person
 * only their own. Everywhere else the setting is not written, and a widget
 * without it reads as off. A setting already there stays. The visual
 * designer's twin is _swNewRecordWidget().
 *
 * @param array $config     system_region_config, decoded
 * @param bool  $collection whether the widget's form is used as a collection
 * @return array
 */
function pg_tr_new_record_widget($config, $collection)
{
    $type = isset($config['regionType']) ? (string) $config['regionType'] : '';
    $access = isset($config['access_control']) ? (string) $config['access_control'] : '';

    if ($collection
        && !isset($config['translate_records'])
        && in_array($type, pg_tr_record_widget_types(), true)
        && ($access !== 'submitter_only')
    ) {
        $config['translate_records'] = true;
    }

    return $config;
}

/**
 * A ready design with the rule of pg_tr_new_record_widget() applied to its
 * widgets, which name their form as '{{tab:<page key>}}'. The staff
 * directory's form, 'staff_entry' in every design, is left out: it is a
 * contact list, whose names and phone numbers go to a translation engine
 * only once a person turns the switch on.
 *
 * @param array $tpl a design as its file returns it
 * @return array
 */
function pg_tr_template_record_widgets($tpl)
{
    if (empty($tpl['widgets']) || !is_array($tpl['widgets'])) {
        return $tpl;
    }

    $collections = array();

    foreach ($tpl['pages'] as $page) {
        if (isset($page['key']) && $page['key'] !== 'staff_entry' && !empty($page['form']['collection'])) {
            $collections['{{tab:' . $page['key'] . '}}'] = true;
        }
    }

    foreach ($tpl['widgets'] as $key => $widget) {
        if (isset($widget['config']['custom_form_page_id'])) {
            $form = (string) $widget['config']['custom_form_page_id'];
            $tpl['widgets'][$key]['config'] = pg_tr_new_record_widget($widget['config'], isset($collections[$form]));
        }
    }

    return $tpl;
}

/**
 * Every custom form whose records a list or detail widget includes in the
 * translation. Read once a request: an extraction asks for every widget of
 * every page and changes no widget on the way.
 *
 * @return array form page ids
 */
function pg_tr_record_forms()
{
    static $cached = null;

    if ($cached !== null) {
        return $cached;
    }

    $forms = array();
    $rows = db_items("SELECT system_region_config FROM shared_components WHERE system_region_config LIKE '%translate_records%'");

    foreach ((array) $rows as $row) {
        $form_page_id = pg_tr_widget_record_form($row['system_region_config']);

        if ($form_page_id > 0) {
            $forms[$form_page_id] = true;
        }
    }

    $cached = array_keys($forms);

    return $cached;
}

/**
 * The page a form's records are shown on: a visitor's before others and one
 * record's before a list's. Mails and staff pages draw the same records.
 *
 * @param int  $form_page_id
 * @param bool $public_only  only a page every visitor may open
 * @return array|null the page's row of pg_sw_widget_page_index(), null when
 *                    no such page draws them
 */
function pg_tr_record_form_page($form_page_id, $public_only = false)
{
    $form_page_id = (int) $form_page_id;

    if ($form_page_id <= 0) {
        return null;
    }

    $pages = array();

    foreach (pg_tr_record_widget_types() as $type) {
        $pages = array_merge($pages, pg_sw_widget_pages($type, function ($config) use ($form_page_id) {
            return pg_tr_widget_record_form(json_encode($config), false) === $form_page_id;
        }));
    }

    $public = pg_sw_first_viewable_page($pages, function ($folder) {
        return get_access_control_type($folder) === 'public';
    });

    return $public ?: ($public_only ? null : ($pages[0] ?? null));
}

/**
 * The address of a page in the designer, where a person selects the widget
 * and includes its records in the translation.
 *
 * @param array|null $page pg_tr_record_form_page()
 * @return string unescaped, '' for no page
 */
function pg_tr_record_page_url($page)
{
    return $page ? OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/edit_system_style.php?id=' . (int) $page['page_style'] . '&page=' . (int) $page['page_id'] : '';
}

/**
 * The forms whose records a list or detail widget shows on a public page and
 * no widget includes in the translation. Their texts are in no language's
 * list. A form drawn only behind a sign-in is not among them: it may be an
 * inbox, and its visitors' messages are not to be sent to an engine. A form
 * in the recycle bin or with no complete record leaves nothing out either.
 *
 * @return array form page id => array('name' => the form's name, 'page' =>
 *               the row of pg_tr_record_form_page()), by name
 */
function pg_tr_record_forms_left_out()
{
    $likes = array();

    foreach (pg_tr_record_widget_types() as $type) {
        $likes[] = "system_region_config LIKE '%\"" . $type . "\"%'";
    }

    $shown = array();

    foreach ((array) db_items('SELECT system_region_config FROM shared_components WHERE ' . implode(' OR ', $likes)) as $row) {
        $form_page_id = pg_tr_widget_record_form($row['system_region_config'], false);

        if ($form_page_id > 0) {
            $shown[$form_page_id] = $form_page_id;
        }
    }

    $shown = array_diff($shown, array_map('intval', pg_tr_record_forms()));

    if (!$shown) {
        return array();
    }

    $rows = db_items("SELECT page.page_id, page.page_name, custom_form_pages.form_name
                      FROM page
                      LEFT JOIN custom_form_pages ON custom_form_pages.page_id = page.page_id
                      WHERE page.page_id IN (" . implode(',', $shown) . ")" . pg_designer_not_binned_sql() . "
                        AND EXISTS (SELECT 1 FROM forms WHERE forms.page_id = page.page_id AND forms.complete = '1')");
    $forms = array();

    foreach ((array) $rows as $row) {
        $page = pg_tr_record_form_page($row['page_id'], true);

        if ($page) {
            $forms[(int) $row['page_id']] = array('name' => ((string) $row['form_name'] !== '') ? (string) $row['form_name'] : (string) $row['page_name'], 'page' => $page);
        }
    }

    uasort($forms, function ($a, $b) {
        return strnatcasecmp($a['name'], $b['name']);
    });

    return $forms;
}

/**
 * The records of one custom form, the way a widget that includes them in the
 * translation shows them: the text boxes and text areas of every complete
 * record, a rich-text area split into its blocks like any stored HTML.
 * Choices, addresses, dates and codes are left out - a choice prints its
 * option, whose label pg_tr_extract_forms() reads. One owner per form; the
 * field names the record and the form field ("r12:34"). Read once a
 * request: a widget on every page would otherwise read its form's records
 * again for each of them.
 *
 * @param int  $form_page_id
 * @param bool $again read them although this request has: a record was saved
 *                    since (an import, a job that saves several)
 * @return int segments
 */
function pg_tr_extract_form_records($form_page_id, $again = false)
{
    static $done = array();

    $form_page_id = (int) $form_page_id;

    if ($form_page_id <= 0) {
        return 0;
    }

    if (!$again && isset($done[$form_page_id])) {
        return $done[$form_page_id];
    }

    if (function_exists('set_time_limit')) {
        pg_time_limit(300);
    }

    $done[$form_page_id] = pg_tr_store_owner_segments('form_records', $form_page_id, pg_tr_form_record_segments($form_page_id));

    return $done[$form_page_id];
}

/**
 * The texts of a form's complete records, or of one of them, as
 * pg_tr_extract_form_records() keeps them.
 *
 * @param int $form_page_id
 * @param int $record_id    0 for all
 * @param int $position     of the first text
 * @return array segments
 */
function pg_tr_form_record_segments($form_page_id, $record_id = 0, $position = 0)
{
    $segments = array();

    // A field out of the translation (icon names, codes, JSON, one only
    // staff see) gives no texts; its earlier ones leave the store with this extraction.
    $field_filter = pg_tr_has_column('form_fields', 'translate_values')
        ? ' AND ' . pg_tr_field_on_sql(pg_tr_has_column('custom_form_pages', 'collection')) : '';

    $one = ((int) $record_id > 0) ? " AND forms.id = '" . (int) $record_id . "'" : '';
    $rows = db_items("SELECT form_data.form_id, form_data.form_field_id, form_data.data, form_fields.type, form_fields.wysiwyg
                      FROM form_data
                      INNER JOIN forms ON forms.id = form_data.form_id
                      INNER JOIN form_fields ON form_fields.id = form_data.form_field_id
                      WHERE forms.page_id = '$form_page_id'$one
                        AND forms.complete = '1'
                        AND form_fields.type IN ('text box', 'text area')$field_filter
                      ORDER BY forms.id, form_fields.sort_order, form_data.id");

    foreach ((array) $rows as $row) {
        $field = 'r' . (int) $row['form_id'] . ':' . (int) $row['form_field_id'];
        $value = (string) $row['data'];

        foreach (pg_tr_record_value_segments($field, $value, ($row['type'] === 'text area') && !empty($row['wysiwyg']), $position) as $segment) {
            $segments[] = $segment;
        }
    }

    return $segments;
}

/**
 * The segments of one answer of a record: one written in the rich-text
 * editor is HTML, split like a description. A plain one is kept whole, line
 * breaks included: the widget escapes it and turns the breaks into <br>,
 * after the translation (pg_tr_record_fields()).
 *
 * @param string $field    r<record>:<form field>
 * @param string $value
 * @param bool   $rich     written in the rich-text editor
 * @param int    $position running counter
 * @return array segments
 */
function pg_tr_record_value_segments($field, $value, $rich, &$position)
{
    if (!$rich) {
        return pg_tr_plain_segments($field, $value, $position, 'record');
    }

    $segments = pg_tr_field_segments($field, $value, $position);

    foreach ($segments as $i => $segment) {
        $segments[$i]['node_id'] = 'record';
    }

    return $segments;
}

/**
 * Reads the texts of one record again and leaves the form's other records as
 * they are: a record just put on the site gets its texts without a scan of
 * all. None while no widget includes the form's records in the translation,
 * and a record that is not complete loses the ones it had.
 *
 * @param int $form_page_id
 * @param int $record_id    forms.id
 * @return int segments
 */
function pg_tr_extract_form_record($form_page_id, $record_id)
{
    $form_page_id = (int) $form_page_id;
    $record_id = (int) $record_id;

    if (($record_id <= 0) || !in_array($form_page_id, pg_tr_record_forms(), true)) {
        return 0;
    }

    // After the other records' texts, as a scan of all would put a new one.
    $last = db_value("SELECT MAX(position) FROM translation_uses WHERE owner_type = 'form_records' AND owner_id = '$form_page_id'");

    return pg_tr_store_owner_segments('form_records', $form_page_id, pg_tr_form_record_segments($form_page_id, $record_id, is_numeric($last) ? (int) $last + 1 : 0), 'content', 'r' . $record_id . ':');
}

/**
 * After a widget was read (pg_tr_extract_shared()): the records of its form,
 * when it includes them in the translation. The form of a list or detail
 * widget that does not include them loses its records from the store unless
 * another widget still includes them.
 *
 * @param string|null $config_json system_region_config
 * @return int the form whose records were read, 0 for none
 */
function pg_tr_extract_widget_records($config_json)
{
    $form_page_id = pg_tr_widget_record_form($config_json);

    if ($form_page_id > 0) {
        pg_tr_extract_form_records($form_page_id);

        return $form_page_id;
    }

    $shown = pg_tr_widget_record_form($config_json, false);

    if (($shown > 0) && !in_array($shown, pg_tr_record_forms(), true)) {
        db("DELETE FROM translation_uses WHERE owner_type = 'form_records' AND owner_id = '$shown'");
    }

    return 0;
}

/**
 * pg_tr_store_segments() for an owner with many texts (the records of a
 * form): the strings are written many to a statement instead of one round
 * trip each, then the owner's uses are replaced. A statement holds up to 200
 * strings and stops short of half a megabyte, well inside the smallest
 * max_allowed_packet a server ships with: blog posts are long.
 *
 * @param string $owner_type
 * @param int    $owner_id
 * @param array  $segments
 * @param string $kind
 * @param string $part of pg_tr_uses_rewrite()
 * @return int uses written
 */
function pg_tr_store_owner_segments($owner_type, $owner_id, $segments, $kind = 'content', $part = '')
{
    $now = time();
    $strings = array();

    foreach ($segments as $segment) {
        $strings[$segment['hash']] = array($segment['text'], $segment['format']);
    }

    $values = array();
    $bytes = 0;

    $flush = function () use (&$values, &$bytes) {
        if ($values) {
            db("INSERT INTO translation_strings (hash, source_text, format, kind, chars, first_seen, last_seen)
                VALUES " . implode(',', $values) . "
                ON DUPLICATE KEY UPDATE last_seen = VALUES(last_seen)");
        }

        $values = array();
        $bytes = 0;
    };

    foreach ($strings as $hash => $row) {
        $value = "('" . e($hash) . "', '" . e($row[0]) . "', '" . e($row[1]) . "', '" . e($kind) . "', '" . mb_strlen($row[0]) . "', '$now', '$now')";

        if ($values && ((count($values) >= 200) || ($bytes + strlen($value) > 524288))) {
            $flush();
        }

        $values[] = $value;
        $bytes += strlen($value) + 1;
    }

    $flush();

    $ids = array();

    foreach (array_chunk(array_keys($strings), 500) as $chunk) {
        foreach ((array) db_items("SELECT id, hash FROM translation_strings WHERE hash IN ('" . implode("','", array_map('e', $chunk)) . "')") as $row) {
            $ids[$row['hash']] = (int) $row['id'];
        }
    }

    $uses = array();

    foreach ($segments as $segment) {
        if (isset($ids[$segment['hash']])) {
            $uses[] = array(
                'string_id' => $ids[$segment['hash']],
                'node_id'   => $segment['node_id'],
                'field'     => $segment['field'],
                'position'  => $segment['position'],
            );
        }
    }

    $changed = pg_tr_uses_rewrite($owner_type, $owner_id, $uses, $part);
    pg_tr_addresses_hand_over($strings, $ids);

    // After the hand-over, which reads the old wording's translation.
    if ($changed && ($owner_type === 'form_records')) {
        require_once(PG_FUNCTIONS_DIR . '/includes/translate/record_texts.php');
        pg_tr_records_reworded($changed);
    }

    return count($uses);
}

/**
 * The texts a system widget's settings hold for the visitor: the messages
 * and labels the operator typed (empty_message, checkout_button_label, ...).
 * Any setting whose name ends in _message, _label, _heading, _title, _text or
 * _subject, or is one of those words, and that holds words.
 *
 * @param string|null $config_json system_region_config
 * @param int         $position running counter
 * @return array segments
 */
function pg_tr_widget_config_segments($config_json, &$position)
{
    $config = ($config_json !== null && $config_json !== '') ? json_decode((string) $config_json, true) : null;
    $segments = array();

    if (!is_array($config)) {
        return $segments;
    }

    // A widget's settings sit under "config" in some widgets and at the top
    // in others.
    $settings = (isset($config['config']) && is_array($config['config'])) ? array_merge($config, $config['config']) : $config;

    foreach ($settings as $key => $value) {
        if (!is_string($key) || !is_string($value) || (strpos($value, '^^') !== false)) {
            continue;
        }

        if (!preg_match('~(^|_)(message|label|heading|title|text|subject)$~', $key)) {
            continue;
        }

        foreach (pg_tr_field_segments('cfg:' . $key, $value, $position) as $segment) {
            $segment['node_id'] = 'cfg';
            $segments[] = $segment;
        }
    }

    return $segments;
}

/**
 * The texts of a custom HTML block of a tree, for pg_tr_walk_tree().
 *
 * @param string $html
 * @param string $node_id
 * @param int    $position
 * @return array segments
 */
function pg_tr_custom_html_segments($html, $node_id, &$position)
{
    $segments = array();

    // The editor's own markers, not content.
    if (preg_match('~^\s*<!--pg-[a-z-]+-->\s*$~', (string) $html)) {
        return $segments;
    }

    foreach (pg_tr_field_segments('html', (string) $html, $position) as $segment) {
        $segment['node_id'] = $node_id;
        $segments[] = $segment;
    }

    return $segments;
}

/* ---------------------------------------------------------------------------
   Drawing: one pass over the finished page
   --------------------------------------------------------------------------- */

/**
 * The translation of one text as the page printed it, or null.
 *
 * @param string $value  the text (entities resolved)
 * @param array  $formats the formats to try, in order
 * @param bool   $earlier whether $value is already an earlier wording of the text
 * @return string|null the translation (HTML for an inline text)
 */
function pg_tr_db_text($value, $formats = array('text', 'inline'), $earlier = false)
{
    foreach ($formats as $format) {
        $normalized = pg_tr_normalize($value, $format);

        if (($normalized === '') || !pg_tr_translatable($normalized)) {
            continue;
        }

        $found = pg_tr_lookup(pg_tr_hash($normalized, $format), pg_tr_language());

        if ($found !== null) {
            if (($found['status'] !== 'reviewed') && !pg_tr_same_as_source($normalized, $found['text'])) {
                pg_tr_render_counter('machine');

                if ($found['engine'] === 'google') {
                    pg_tr_render_counter('google');
                }
            }

            return array((string) $found['text'], $format);
        }
    }

    $seeded = pg_tr_seed_text($value);

    if ($seeded !== null) {
        return array($seeded, 'text');
    }

    $joined = pg_tr_joined_text($value, function ($part) {
        return pg_tr_db_text($part, array('text'));
    });

    if ($joined !== null) {
        return array($joined, 'text');
    }

    $ended = in_array('text', $formats, true) ? pg_tr_ended_text($value, function ($part) use ($earlier) {
        return pg_tr_db_text($part, array('text'), $earlier);
    }) : null;

    if ($ended !== null) {
        return array($ended, 'text');
    }

    // A text that names the site's address was translated before the site
    // moved to it: the wording with the earlier address still finds it until
    // the next scan hands the translation over.
    return $earlier ? null : pg_tr_moved_find($value, pg_tr_moved_hosts(), function ($spelling) use ($formats) {
        return pg_tr_db_text($spelling, $formats, true);
    });
}

/**
 * The translation of a text the page wrote an ending to, or null: the star of
 * a required question ("Shirt size*") and the count over a form asked once a
 * piece ("Guest details (1 of 2)", "(1 / 2)" in the cart widget). The text is
 * looked up without the ending; the count is written in the page's language,
 * also where a layout has the English "of". Other words in brackets are the
 * text's own.
 *
 * @param string   $value
 * @param callable $lookup text => array(text, format) or null, as pg_tr_db_text()
 * @return string|null plain text
 */
function pg_tr_ended_text($value, $lookup)
{
    $value = preg_replace('~\s+~u', ' ', trim((string) $value));
    $count = function ($number, $total) {
        return lang(array('string' => '{var:1} of {var:2}', 'vars' => array($number, $total)));
    };
    // The two wordings the software's own pages write the count with.
    $words = str_replace('0', '\d+', preg_quote($count(0, 0), '~') . '|0' . preg_quote(lang(' of '), '~') . '0');

    if (!preg_match('~^(.*\S)( ?\*| ?\((?:(\d+) of (\d+)|\d+ / \d+|' . $words . ')\))$~su', (string) $value, $m)) {
        return null;
    }

    $found = call_user_func($lookup, $m[1]);

    if ($found === null) {
        return null;
    }

    return $found[0] . (isset($m[3]) ? ' (' . $count($m[3], $m[4]) . ')' : $m[2]);
}

/**
 * The translation of several answers printed as one text ("Vegetarian,
 * Contains nuts"),
 * or null: a field with more than one choice prints its answers joined with
 * ", ", while each choice is a text of its own on the Translations screen.
 * Given only when every part has a translation, so a sentence with commas in
 * it is never half translated.
 *
 * @param string   $value
 * @param callable $lookup part => array(text, format) or null, as pg_tr_db_text()
 * @return string|null plain text
 */
function pg_tr_joined_text($value, $lookup)
{
    if (strpos((string) $value, ', ') === false) {
        return null;
    }

    $parts = explode(', ', trim((string) $value));

    // A text longer than a list of answers is not looked up piece by piece.
    if (count($parts) > 30) {
        return null;
    }

    foreach ($parts as $index => $part) {
        $found = (trim($part) === '') ? null : call_user_func($lookup, $part);

        if ($found === null) {
            return null;
        }

        $parts[$index] = (string) $found[0];
    }

    return implode(', ', $parts);
}

/**
 * A text of the settings or the arrival dates as the installer wrote it, in
 * the page's language, or null. These rows are no owner of the Translations
 * screen, so "Send me offers" on the sign-up form and "At Once" at the
 * checkout stayed in the site's language. A text the operator wrote is not
 * the software's wording and comes back null.
 *
 * @param string $value
 * @return string|null plain text
 */
function pg_tr_seed_text($value)
{
    static $keys = null;

    if ($keys === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_seed.php');

        $language = (defined('ENFORCEMENT_SOFTWARE_LANGUAGE') && ENFORCEMENT_SOFTWARE_LANGUAGE)
            ? ENFORCEMENT_SOFTWARE_LANGUAGE
            : ((defined('SOFTWARE_LANGUAGE') && SOFTWARE_LANGUAGE) ? SOFTWARE_LANGUAGE : 'en');
        $keys = pg_tr_seed_keys(pg_install_seed_rows(), function ($entry) use ($language) {
            return lang(array('string' => $entry['string'], 'language' => (string) $language));
        });
    }

    $normalized = pg_tr_normalize($value, 'text');

    return isset($keys[$normalized]) ? (string) lang(array('string' => $keys[$normalized])) : null;
}

/**
 * The installer's texts a visitor reads, by their wording in the site's own
 * language: wording => lang() key. The site's name and description stay out,
 * they are the operator's to write. Pure.
 *
 * @param array    $rows    pg_install_seed_rows()
 * @param callable $wording lang() entry => its wording in the site's language
 * @return array
 */
function pg_tr_seed_keys(array $rows, $wording)
{
    $columns = array('member_id_label', 'opt_in_label', 'ecommerce_tax_exempt_label', 'ecommerce_product_restriction_message', 'ecommerce_no_shipping_methods_message');
    $entries = array_values(array_intersect_key(isset($rows['config']['']) ? $rows['config'][''] : array(), array_flip($columns)));

    foreach (isset($rows['arrival_dates']) ? $rows['arrival_dates'] : array() as $texts) {
        $entries = array_merge($entries, array_values($texts));
    }

    if (isset($rows['config']['']['ecommerce_tax_exempt_label'])) {
        // The wording sites installed before 2026.11.0 hold.
        $entries[] = array('string' => 'Check this box if you are exempt from sales tax.');
    }

    $keys = array();

    foreach ($entries as $entry) {
        $keys[pg_tr_normalize((string) call_user_func($wording, $entry), 'text')] = $entry['string'];
    }

    return $keys;
}

/**
 * The texts a widget, a form or the catalog printed from the database,
 * swapped for their translations: leaf blocks of HTML first (a description
 * paragraph with its bold words), then single text nodes and the
 * description metas, then the worded attributes of the whole page in one
 * pass, so an element marked translate="no" keeps its subtree's attributes
 * even when a script or a code block stands inside it. The structured data
 * of a product variant (window.pgCivVariants, and the choices of the classic
 * product page, software.init_product_attributes()) is translated in its script;
 * other scripts, styles, code and text areas are left alone.
 *
 * What it swaps is counted as data (pg_tr_render_scope()): a database text
 * with no reviewed translation never keeps the page out of the search
 * engines. A custom HTML block's texts are the page's own and are counted at
 * its node (pg_tr_render_props()).
 *
 * @param string $content the page
 * @return string
 */
function pg_tr_render_db_texts($content)
{
    $scope = pg_tr_render_scope('data');
    $content = pg_tr_render_db_pass($content);
    pg_tr_render_scope($scope);

    return $content;
}

/**
 * pg_tr_render_db_texts() without the counting scope.
 *
 * @param string $content the page
 * @return string
 */
function pg_tr_render_db_pass($content)
{
    pg_tr_map_load(pg_tr_language());

    $parts = preg_split('~(<(script|style|textarea|pre|code)\b[^>]*>.*?</\2>)~is', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
    $out = '';
    $count = count($parts);

    for ($i = 0; $i < $count; $i++) {
        $part = $parts[$i];

        // preg_split hands the tag name back as its own piece after each
        // protected block; it is skipped.
        if (($i % 3) === 2) {
            continue;
        }

        // A protected block keeps its content; its own tag's worded
        // attributes (a text area's placeholder) are drawn with the rest.
        if (($i % 3) === 1) {
            $out .= preg_match('~pgCivVariants|software\.init_product_attributes\(~i', $part) ? pg_tr_render_json_strings($part) : $part;
            continue;
        }

        $out .= pg_tr_render_db_words($part);
    }

    return pg_tr_render_attrs($out);
}

/**
 * pg_tr_render_db_texts() for a stretch of HTML with no script in it.
 *
 * @param string        $html
 * @param callable|null $lookup pg_tr_db_text() unless given
 * @return string
 */
function pg_tr_render_db_html($html, $lookup = null)
{
    return pg_tr_render_attrs(pg_tr_render_db_words($html, $lookup), $lookup);
}

/**
 * The words of a stretch of HTML with no script in it in the current
 * language: its leaf blocks, its single text nodes and the description
 * metas. The worded attributes are left to pg_tr_render_attrs().
 *
 * @param string        $html
 * @param callable|null $lookup pg_tr_db_text() unless given
 * @return string
 */
function pg_tr_render_db_words($html, $lookup = null)
{
    if ($lookup === null) {
        $lookup = 'pg_tr_db_text';
    }

    $leaf = 'p|li|h[1-6]|td|th|dd|dt|figcaption|blockquote|div|caption|summary|label|legend|address';
    $nested = $leaf . '|ul|ol|dl|table|thead|tbody|tfoot|tr|section|article|header|footer|aside|main|nav|form|fieldset|figure|details|select|option|svg';

    // Leaf blocks with inline markup inside: the whole inner HTML is one
    // text, or the texts around the elements a text cannot carry.
    $html = preg_replace_callback('~<(' . $leaf . ')\b([^>]*)>((?:(?!</?(?:' . $nested . ')\b)[\s\S])*?)</\1>~i', function ($m) use ($lookup) {
        // A block of text alone is the text pass's.
        if ((strpos($m[3], '<') === false) || preg_match('~\stranslate="no"|\bnotranslate\b~i', $m[2])) {
            return $m[0];
        }

        // A block whose words all stand in elements marked translate="no"
        // (a language switcher's row: its link names a language in that
        // language) has nothing to translate. A marked word inside a
        // sentence stays part of the sentence, which is the text stored.
        if (!preg_match('~\p{L}~u', strip_tags(pg_tr_hold_marked($m[3], $held)))) {
            return $m[0];
        }

        $translated = pg_tr_render_inline($m[3], $lookup);

        return ($translated === null) ? $m[0] : '<' . $m[1] . $m[2] . '>' . $translated . '</' . $m[1] . '>';
    }, $html);

    // Single text nodes, those inside an element marked translate="no" held
    // out of reach.
    $html = pg_tr_hold_marked($html, $held);
    $html = preg_replace_callback('~>([^<>]+)<~', function ($m) use ($lookup) {
        $raw = $m[1];

        if ((trim($raw) === '') || !preg_match('~\p{L}~u', $raw)) {
            return $m[0];
        }

        $value = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $found = call_user_func($lookup, $value, array('text', 'inline'));

        if ($found === null) {
            return $m[0];
        }

        preg_match('~^\s*~', $raw, $lead);
        preg_match('~\s*$~', $raw, $trail);

        $text = ($found[1] === 'inline') ? $found[0] : h($found[0]);

        return '>' . $lead[0] . $text . $trail[0] . '<';
    }, $html);
    $html = pg_tr_release_marked($html, $held);

    // The title and description metas a product, group or record page sets.
    // One tag is the search engine's and the share card's description:
    // property="og:description" name="description".
    return preg_replace_callback('~(<meta\s+(?:property="og:description"\s+)?(?:name|property)="(?:description|og:title|og:description|twitter:title|twitter:description)"\s+content=")([^"]*)(")~i', function ($m) use ($lookup) {
        $found = call_user_func($lookup, html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'), array('text'));

        return ($found === null) ? $m[0] : $m[1] . h(strip_tags($found[0])) . $m[3];
    }, $html);
}

/**
 * A stored piece of HTML (a record's rich-text field) with its texts in the
 * current language, taken apart the way pg_tr_html_segments() stored it: HTML
 * with no block in it is one text, anything else goes by its leaf blocks and
 * loose texts. The worded attributes are drawn in every case, also for HTML
 * with no words at all (an image-only description), whose alt extraction
 * stored.
 *
 * @param string        $html
 * @param callable|null $lookup pg_tr_db_text() unless given
 * @return string
 */
function pg_tr_render_html_value($html, $lookup = null)
{
    $html = (string) $html;

    if (trim(strip_tags($html)) === '') {
        return pg_tr_render_attrs($html, $lookup);
    }

    if (!preg_match('~<(' . implode('|', pg_tr_block_tags()) . ')\b~i', $html)) {
        $translated = pg_tr_render_inline(trim($html), $lookup);

        return pg_tr_render_attrs(($translated === null) ? $html : $translated, $lookup);
    }

    return pg_tr_render_db_html($html, $lookup);
}

/**
 * The string values of a script's JSON (a product's variants), translated.
 * A value with tags in it has its worded attributes drawn as well: the
 * finished-page pass leaves script content alone, and the variant chooser
 * writes these values into the page.
 *
 * @param string        $script
 * @param callable|null $lookup pg_tr_db_text() unless given
 * @return string
 */
function pg_tr_render_json_strings($script, $lookup = null)
{
    if ($lookup === null) {
        $lookup = 'pg_tr_db_text';
    }

    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG;

    return preg_replace_callback('~"((?:[^"\\\\]|\\\\.)*)"~', function ($m) use ($lookup, $flags) {
        $decoded = json_decode('"' . $m[1] . '"');

        if (!is_string($decoded) || !preg_match('~\p{L}~u', $decoded)) {
            return $m[0];
        }

        // A rich-text value with blocks in it (a variant's description of
        // two paragraphs) was stored block by block (pg_tr_html_segments()),
        // never as one text: translated the same way the page's own copy is.
        if (preg_match('~<(' . implode('|', pg_tr_block_tags()) . ')\b~i', $decoded)) {
            $html = pg_tr_render_html_value($decoded, $lookup);

            return ($html === $decoded) ? $m[0] : json_encode($html, $flags);
        }

        $found = pg_tr_find_inline($decoded, array('text', 'inline'), $lookup);

        // An inline value (a link with a title in a sentence): the text
        // whole, then the attributes its tags carry, each stored as a text
        // of its own.
        if (strpos($decoded, '<') !== false) {
            $html = pg_tr_render_attrs(($found === null) ? $decoded : (string) $found[0], $lookup);

            return ($html === $decoded) ? $m[0] : json_encode($html, $flags);
        }

        if ($found === null) {
            return $m[0];
        }

        return json_encode($found[0], $flags);
    }, $script);
}

/* ---------------------------------------------------------------------------
   Number and date formats
   --------------------------------------------------------------------------- */

/**
 * The number or date format the current language is set to, '' for none
 * (the software's own then applies).
 *
 * @param string      $what number | date
 * @param string|null $code another language than the current one
 * @return string
 */
function pg_tr_locale_value($what, $code = null)
{
    $code = ($code === null) ? pg_tr_language() : (string) $code;
    $row = pg_tr_language_row($code);

    $value = '';

    if (is_array($row)) {
        $value = ($what === 'number') ? (string) $row['locale_number'] : (string) $row['locale_date'];
    } elseif ($what !== 'number') {
        return '';
    }

    if ($value === '') {
        $known = pg_tr_known_languages();

        if (isset($known[$code])) {
            $value = ($what === 'number') ? (string) $known[$code][3] : (string) $known[$code][4];
        }
    }

    return $value;
}
