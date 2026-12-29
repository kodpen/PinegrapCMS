<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Accessibility report: WCAG 2.2 checks over a page's rendered markup, and
 * the nightly pass (seo_a11y_job.php) that runs them over every published
 * page.
 *
 * The findings live in seo_issue beside the SEO structure findings, told
 * apart by their code: every accessibility code starts with a11y_. They are
 * not part of the SEO score; the SEO readers (pg_seo_load_issues(), the flag
 * map, GET /seo/issues) leave them out unless asked for them.
 *
 * Only what the server can answer from the markup is checked. Contrast is
 * computable only where both colours are written inline, and target size only
 * where the size is; the visual designer measures both on the canvas
 * (assets/js/pg_contrast.js).
 *
 * Loaded by the job and the screens that read the report, not by
 * functions.php.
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
 * Every check: its severity, the WCAG 2.2 success criterion it reads and that
 * criterion's level, in checklist order; read from the audit rule registry
 * (includes/fn/audit_rules.php). 'document' rules need a whole page and are
 * skipped for output that is not one (seo-structure-non-html-output.md).
 *
 * @return array<string,array>
 */
function pg_a11y_rules()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/audit_rules.php');

    $rules = array();

    foreach (pg_audit_rules() as $rule) {
        if ($rule['a11y'] !== '') {
            $rules[$rule['a11y']] = array(
                'severity'  => $rule['severity']['a11y'],
                'criterion' => $rule['criterion'],
                'level'     => $rule['level'],
                'document'  => in_array('a11y', $rule['document'], true),
            );
        }
    }

    return $rules;
}

// WCAG 2.2 success criteria the checks read, by number, with their names.
function pg_a11y_criteria()
{
    return array(
        '1.1.1' => lang('Non-text Content'),
        '1.3.1' => lang('Info and Relationships'),
        '1.4.2' => lang('Audio Control'),
        '1.4.3' => lang('Contrast (Minimum)'),
        '2.4.1' => lang('Bypass Blocks'),
        '2.4.2' => lang('Page Titled'),
        '2.4.4' => lang('Link Purpose (In Context)'),
        '2.5.8' => lang('Target Size (Minimum)'),
        '3.1.1' => lang('Language of Page'),
        '3.3.1' => lang('Error Identification'),
        '4.1.2' => lang('Name, Role, Value'),
    );
}

// What a finding means, in a sentence for the report.
function pg_a11y_issue_label($code)
{
    switch ($code) {
        case 'a11y_page_title':
            return lang('The page has no title');
        case 'a11y_html_lang':
            return lang('The page does not state its language');
        case 'a11y_main_missing':
            return lang('No main content area to skip to');
        case 'a11y_heading_order':
            return lang('A heading level is skipped');
        case 'a11y_img_alt':
            return lang('Image without alternative text');
        case 'a11y_form_label':
            return lang('Form field without a label');
        case 'a11y_idref_broken':
            return lang('A label or description points to an element that is not on the page');
        case 'a11y_error_association':
            return lang('A field marked invalid does not point to its error message');
        case 'a11y_link_name':
            return lang('Link without text');
        case 'a11y_link_generic':
            return lang('Link text that does not say where it leads');
        case 'a11y_button_name':
            return lang('Button without a name');
        case 'a11y_frame_title':
            return lang('Frame without a title');
        case 'a11y_media_autoplay':
            return lang('Sound that plays by itself');
        case 'a11y_contrast':
            return lang('Text with too little contrast');
        case 'a11y_target_size':
            return lang('Link or button smaller than 24 by 24 pixels');
    }

    return $code;
}

/**
 * One example of a finding, and the editor node it was drawn from: the
 * nearest element at or above $element carrying data-pg-node (the editor's
 * audit render writes it; a served page has none) is noted for
 * pg_a11y_example_nodes().
 *
 * @param DOMNode $element
 * @param string  $text the example
 * @return string $text
 */
function pg_a11y_example($element, $text)
{
    for ($n = $element; $n instanceof DOMElement; $n = $n->parentNode) {
        if ($n->hasAttribute('data-pg-node')) {
            pg_a11y_example_nodes(false, $n->getAttribute('data-pg-node'));
            break;
        }
    }

    return $text;
}

/**
 * The node ids noted by pg_a11y_example() since the last reset, once each,
 * in the order found.
 *
 * @param bool        $reset start a new list
 * @param string|null $add   a node id to note
 * @return string[]
 */
function pg_a11y_example_nodes($reset = false, $add = null)
{
    static $nodes = array();

    if ($reset) {
        $nodes = array();
    }
    if (($add !== null) && ($add !== '') && !in_array($add, $nodes, true)) {
        $nodes[] = (string) $add;
    }

    return $nodes;
}

/**
 * Every finding of the checks over one piece of markup, keyed by code: code,
 * severity, occurrences and the first example as detail.
 *
 * The document rules run only when the markup carries an <html> tag: a page
 * may answer JSON or a fragment, and DOMDocument wraps anything in html and
 * body, so the parsed tree cannot tell.
 *
 * @param string $html
 * @return array<string,array>
 */
function pg_a11y_check_html($html)
{
    $findings = array();
    $html = (string) $html;

    if (!class_exists('DOMDocument') || (strpos($html, '<') === false)) {
        return $findings;
    }

    $previous = libxml_use_internal_errors(true);
    $document = new DOMDocument();
    $loaded = $document->loadHTML('<?xml encoding="UTF-8">' . $html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    if (!$loaded) {
        return $findings;
    }

    $xpath = new DOMXPath($document);
    $is_document = (stripos($html, '<html') !== false);

    foreach (pg_a11y_rules() as $code => $rule) {

        if ($rule['document'] && !$is_document) {
            continue;
        }

        pg_a11y_example_nodes(true);
        $examples = call_user_func('pg_a11y_rule_' . substr($code, 5), $xpath);
        $nodes = pg_a11y_example_nodes();

        if ($examples) {
            $findings[$code] = array(
                'code'        => $code,
                'severity'    => $rule['severity'],
                'occurrences' => count($examples),
                'detail'      => mb_substr((string) $examples[0], 0, 250),
            );
            // The editor's audit render marks elements with their node
            // (data-pg-node); the finding names them for the canvas badges.
            if ($nodes) {
                $findings[$code]['nodes'] = array_slice($nodes, 0, 50);
            }
        }
    }

    return $findings;
}

// ---- Shared readers -------------------------------------------------------

// Text of a node with script, style and template content left out, spaces
// collapsed.
function pg_a11y_text($node)
{
    $text = '';

    foreach ($node->childNodes as $child) {
        if ($child->nodeType === XML_TEXT_NODE) {
            $text .= $child->nodeValue;
        } elseif (($child->nodeType === XML_ELEMENT_NODE) && !in_array($child->nodeName, array('script', 'style', 'template', 'noscript'), true)) {
            $text .= ' ' . pg_a11y_text($child) . ' ';
        }
    }

    return trim(preg_replace('/\s+/u', ' ', $text));
}

// Text of a node as a screen reader reads it for a name: pg_a11y_text()
// without what it never reads (aria-hidden, hidden, display: none), the
// same text the designer's Accessibility view names a control by.
function pg_a11y_read_text($node)
{
    $text = '';

    foreach ($node->childNodes as $child) {
        if ($child->nodeType === XML_TEXT_NODE) {
            $text .= $child->nodeValue;
        } elseif (($child->nodeType === XML_ELEMENT_NODE) && !in_array($child->nodeName, array('script', 'style', 'template', 'noscript'), true)
            && !$child->hasAttribute('hidden') && (strtolower($child->getAttribute('aria-hidden')) !== 'true')
            && !preg_match('/(^|;)\s*display\s*:\s*none/i', $child->getAttribute('style'))) {
            $text .= ' ' . pg_a11y_read_text($child) . ' ';
        }
    }

    return trim(preg_replace('/\s+/u', ' ', $text));
}

// Whether the node or an ancestor is out of the accessibility tree. The
// content of <noscript> counts as out: a browser with scripts on shows none
// of it (a tracking pixel, a fallback button).
function pg_a11y_hidden($node)
{
    for ($n = $node; $n && ($n->nodeType === XML_ELEMENT_NODE); $n = $n->parentNode) {
        if ($n->hasAttribute('hidden') || (strtolower($n->getAttribute('aria-hidden')) === 'true') || ($n->nodeName === 'noscript')) {
            return true;
        }

        if (preg_match('/(^|;)\s*display\s*:\s*none/i', $n->getAttribute('style'))) {
            return true;
        }
    }

    return false;
}

// The ids an idref attribute names, in order.
function pg_a11y_idrefs($value)
{
    return preg_split('/\s+/', trim((string) $value), -1, PREG_SPLIT_NO_EMPTY);
}

// The element with an id, or null. Looked up by walking the id attributes
// rather than with an XPath literal, which cannot hold a quote.
function pg_a11y_by_id($xpath, $id)
{
    // The map of the last document asked about. The document itself is the
    // key: holding it keeps it alive, so a later document cannot reuse its
    // object id and be answered from the wrong map.
    static $document = null;
    static $map = array();

    if ($document !== $xpath->document) {
        $document = $xpath->document;
        $map = array();

        foreach ($xpath->query('//*[@id]') as $element) {
            if (!isset($map[$element->getAttribute('id')])) {
                $map[$element->getAttribute('id')] = $element;
            }
        }
    }

    return isset($map[$id]) ? $map[$id] : null;
}

// Accessible name of an element, close to the browser's computation for the
// cases a page carries: aria-labelledby, aria-label, content (text, image
// alt, svg title), then title.
function pg_a11y_name($xpath, $element)
{
    if ($element->hasAttribute('aria-labelledby')) {
        $parts = array();

        foreach (pg_a11y_idrefs($element->getAttribute('aria-labelledby')) as $id) {
            $target = pg_a11y_by_id($xpath, $id);

            if ($target) {
                $parts[] = pg_a11y_text($target);
            }
        }

        $name = trim(implode(' ', $parts));

        if ($name !== '') {
            return $name;
        }
    }

    if (trim($element->getAttribute('aria-label')) !== '') {
        return trim($element->getAttribute('aria-label'));
    }

    // A select or textarea takes no name from its content: option texts and
    // the default text are its value, not a label.
    $name = in_array($element->nodeName, array('select', 'textarea'), true) ? '' : pg_a11y_read_text($element);

    if (($name === '') && !in_array($element->nodeName, array('select', 'textarea'), true)) {
        foreach ($xpath->query('.//img[@alt]|.//*[local-name()="svg"]/*[local-name()="title"]|.//*[@aria-label]', $element) as $inner) {
            // An image or label inside that is not read names nothing.
            if (pg_a11y_hidden($inner)) {
                continue;
            }

            $value = ($inner->nodeName === 'img') ? $inner->getAttribute('alt')
                : ($inner->hasAttribute('aria-label') ? $inner->getAttribute('aria-label') : $inner->textContent);

            if (trim($value) !== '') {
                $name = trim($value);
                break;
            }
        }
    }

    if ($name === '') {
        $name = trim($element->getAttribute('title'));
    }

    return $name;
}

// ---- Rules: one per code, each returns one example per occurrence ---------

// 2.4.2: the page has a title. An inline svg's <title> names the icon, not
// the page: the HTML parser gives svg elements no namespace, so they are told
// apart by their svg ancestor.
function pg_a11y_rule_page_title($xpath)
{
    $title = $xpath->query('//title[not(ancestor::*[local-name()="svg"])]')->item(0);

    return ($title && (trim($title->textContent) !== '')) ? array() : array('');
}

// 3.1.1: the page names its language, in the form BCP 47 gives it.
function pg_a11y_rule_html_lang($xpath)
{
    $html = $xpath->query('/html')->item(0);
    $lang = $html ? trim($html->getAttribute('lang')) : '';

    if (($lang !== '') && preg_match('/^[a-z]{2,3}(-[a-z0-9]{1,8})*$/i', $lang)) {
        return array();
    }

    return array($lang);
}

// 2.4.1: a main landmark lets a keyboard or screen reader user step over the
// header and menus to the content.
function pg_a11y_rule_main_missing($xpath)
{
    return ($xpath->query('//main|//*[@role="main"]')->length > 0) ? array() : array('');
}

// 1.3.1: headings go down one level at a time (h2 then h3, not h2 then h4).
// A designed pop-up is printed in a <template> (auto_dialogs.php) and shown
// on its own: its headings are an outline of their own, read apart from the
// page's.
function pg_a11y_rule_heading_order($xpath)
{
    $examples = array();
    // The last level per outline: the page (key 0) and each template.
    $previous_by = array();
    $templates = array();

    foreach ($xpath->query('//h1|//h2|//h3|//h4|//h5|//h6|//*[@role="heading"][@aria-level]') as $heading) {

        if (pg_a11y_hidden($heading)) {
            continue;
        }

        // A heading element given another role (presentation, tab) is no
        // heading to a screen reader; the designer's reader leaves it too.
        $role = strtolower((string) strtok(trim($heading->getAttribute('role')), " \t\n"));

        if (($role !== '') && ($role !== 'heading')) {
            continue;
        }

        $level = ($role === 'heading') ? (int) $heading->getAttribute('aria-level') : (int) substr($heading->nodeName, 1);

        if (($level < 1) || ($level > 6)) {
            continue;
        }

        $template = $xpath->query('ancestor::template[1]', $heading)->item(0);
        $key = 0;

        if ($template) {
            $key = array_search($template, $templates, true);

            if ($key === false) {
                $templates[] = $template;
                $key = count($templates);
            } else {
                $key++;
            }
        }

        $previous = isset($previous_by[$key]) ? $previous_by[$key] : 0;

        if ($previous && ($level > $previous + 1)) {
            $examples[] = pg_a11y_example($heading, 'h' . $previous . ' → h' . $level . ': ' . mb_substr(pg_a11y_text($heading), 0, 80));
        }

        $previous_by[$key] = $level;
    }

    return $examples;
}

// 1.1.1: every image says what it shows, or alt="" says it is decoration.
function pg_a11y_rule_img_alt($xpath)
{
    $examples = array();

    foreach ($xpath->query('//img|//input[translate(@type,"IMAGE","image")="image"]|//area[@href]') as $image) {

        if ($image->hasAttribute('alt') && (($image->nodeName === 'img') || (trim($image->getAttribute('alt')) !== ''))) {
            continue;
        }

        if (in_array(strtolower($image->getAttribute('role')), array('presentation', 'none'), true) || pg_a11y_hidden($image)) {
            continue;
        }

        if ((trim($image->getAttribute('aria-label')) !== '') || $image->hasAttribute('aria-labelledby')) {
            continue;
        }

        $examples[] = pg_a11y_example($image, $image->hasAttribute('src') ? $image->getAttribute('src') : $image->getAttribute('href'));
    }

    return $examples;
}

// 1.3.1: every data entry control has a label. A placeholder is no label: it
// is gone as soon as the visitor types.
function pg_a11y_rule_form_label($xpath)
{
    // A label names its field only when it holds something to read: an empty
    // label, pointed at the field or wrapped round it, names nothing.
    $labelled = array();

    foreach ($xpath->query('//label[@for]') as $label) {
        if (pg_a11y_label_text($label) !== '') {
            $labelled[$label->getAttribute('for')] = true;
        }
    }

    $examples = array();

    foreach ($xpath->query('//input|//select|//textarea') as $control) {

        if (($control->nodeName === 'input') && in_array(strtolower($control->getAttribute('type')), array('hidden', 'submit', 'button', 'reset', 'image'), true)) {
            continue;
        }

        if (pg_a11y_hidden($control)) {
            continue;
        }

        if (($control->getAttribute('id') !== '') && isset($labelled[$control->getAttribute('id')])) {
            continue;
        }

        $wrapping = $xpath->query('ancestor::label[1]', $control)->item(0);

        if (($wrapping && (pg_a11y_label_text($wrapping) !== '')) || (pg_a11y_name($xpath, $control) !== '')) {
            continue;
        }

        $examples[] = pg_a11y_example($control, ($control->getAttribute('name') !== '') ? $control->getAttribute('name') : $control->nodeName);
    }

    return $examples;
}

// What a label gives the field it names: its text as read, with a child's
// aria-label, an image's alt and an svg's title, leaving out the fields inside
// it, whose value or options are no label. The designer's reader takes the
// same (contentText() in assets/js/pg_a11y_reader.js).
function pg_a11y_label_text($label)
{
    $text = '';

    foreach ($label->childNodes as $child) {
        if ($child->nodeType === XML_TEXT_NODE) {
            $text .= $child->nodeValue;
        } elseif (($child->nodeType === XML_ELEMENT_NODE) && !in_array($child->nodeName, array('script', 'style', 'template', 'noscript', 'input', 'select', 'textarea'), true)
            && !pg_a11y_hidden($child)) {
            if (trim($child->getAttribute('aria-label')) !== '') {
                $part = $child->getAttribute('aria-label');
            } elseif (in_array($child->nodeName, array('img', 'area'), true)) {
                $part = $child->getAttribute('alt');
            } elseif ($child->nodeName === 'svg') {
                $title = null;

                foreach ($child->childNodes as $inner) {
                    if (($inner->nodeType === XML_ELEMENT_NODE) && ($inner->nodeName === 'title')) {
                        $title = $inner;
                        break;
                    }
                }

                $part = $title ? $title->textContent : '';
            } else {
                $part = pg_a11y_label_text($child);
            }

            $text .= ' ' . $part . ' ';
        }
    }

    return trim(preg_replace('/\s+/u', ' ', $text));
}

// 1.3.1: a label or description that points at an id nobody has ties
// nothing to the control.
function pg_a11y_rule_idref_broken($xpath)
{
    $examples = array();

    foreach ($xpath->query('//label[@for]') as $label) {
        if ((trim($label->getAttribute('for')) !== '') && !pg_a11y_by_id($xpath, $label->getAttribute('for'))) {
            $examples[] = pg_a11y_example($label, 'for="' . $label->getAttribute('for') . '"');
        }
    }

    foreach ($xpath->query('//*[@aria-labelledby or @aria-describedby or @aria-errormessage]') as $element) {
        foreach (array('aria-labelledby', 'aria-describedby', 'aria-errormessage') as $attribute) {
            foreach (pg_a11y_idrefs($element->getAttribute($attribute)) as $id) {
                if (!pg_a11y_by_id($xpath, $id)) {
                    $examples[] = pg_a11y_example($element, $attribute . '="' . $id . '"');
                }
            }
        }
    }

    return $examples;
}

// 3.3.1: a field marked invalid points at the text that says what is wrong.
function pg_a11y_rule_error_association($xpath)
{
    $examples = array();

    foreach ($xpath->query('//*[translate(@aria-invalid,"TRUE","true")="true"]') as $control) {

        $described = false;

        foreach (array('aria-describedby', 'aria-errormessage') as $attribute) {
            foreach (pg_a11y_idrefs($control->getAttribute($attribute)) as $id) {
                $target = pg_a11y_by_id($xpath, $id);

                if ($target && (pg_a11y_text($target) !== '')) {
                    $described = true;
                }
            }
        }

        if (!$described) {
            $examples[] = pg_a11y_example($control, ($control->getAttribute('name') !== '') ? $control->getAttribute('name') : $control->nodeName);
        }
    }

    return $examples;
}

// 2.4.4: every link has a name: text, an image's alt, a label.
function pg_a11y_rule_link_name($xpath)
{
    $examples = array();

    foreach ($xpath->query('//a[@href]') as $link) {
        if (!pg_a11y_hidden($link) && (pg_a11y_name($xpath, $link) === '')) {
            $examples[] = pg_a11y_example($link, $link->getAttribute('href'));
        }
    }

    return $examples;
}

// 2.4.4: "click here" and "read more" say nothing out of context, which is how
// a screen reader's list of links reads them. The word list is the SEO
// check's (pg_seo_is_generic_anchor()), when it is loaded.
function pg_a11y_rule_link_generic($xpath)
{
    if (!function_exists('pg_seo_is_generic_anchor')) {
        return array();
    }

    // pg_seo_is_generic_anchor() folds the Turkish dotted and dotless i into
    // one letter, so TIKLA or İNCELE meet tıkla or incele in the list.
    $examples = array();

    foreach ($xpath->query('//a[@href]') as $link) {

        // The edge characters ("Devamını oku →") are the SEO check's, so
        // both reports read a link text the same way.
        $text = pg_seo_trim_anchor_text(pg_a11y_name($xpath, $link));
        $name = mb_strtolower($text);

        if (($name !== '') && pg_seo_is_generic_anchor($text) && !pg_a11y_hidden($link)) {
            $examples[] = pg_a11y_example($link, $name);
        }
    }

    return $examples;
}

// 4.1.2: every button has a name. An icon alone is no name.
function pg_a11y_rule_button_name($xpath)
{
    $examples = array();

    foreach ($xpath->query('//button|//*[@role="button"]|//input[translate(@type,"BUTON","buton")="button"]') as $button) {

        if (pg_a11y_hidden($button)) {
            continue;
        }

        $name = ($button->nodeName === 'input') ? trim($button->getAttribute('value')) : '';

        if (($name === '') && (pg_a11y_name($xpath, $button) === '')) {
            $examples[] = pg_a11y_example($button, ($button->getAttribute('class') !== '') ? $button->nodeName . '.' . preg_replace('/\s+/', '.', trim($button->getAttribute('class'))) : $button->nodeName);
        }
    }

    return $examples;
}

// 4.1.2: a frame says what it holds.
function pg_a11y_rule_frame_title($xpath)
{
    $examples = array();

    foreach ($xpath->query('//iframe|//frame') as $frame) {

        // Only a label or a title names a frame; text inside the tag is
        // fallback content for browsers without frames.
        $named = (trim($frame->getAttribute('title')) !== '') || (trim($frame->getAttribute('aria-label')) !== '') || $frame->hasAttribute('aria-labelledby');

        if (!$named && !pg_a11y_hidden($frame)) {
            $examples[] = pg_a11y_example($frame, $frame->getAttribute('src'));
        }
    }

    return $examples;
}

// 1.4.2: sound that starts by itself drowns out the screen reader. Muted
// audio or video makes no sound and is fine.
function pg_a11y_rule_media_autoplay($xpath)
{
    $examples = array();

    foreach ($xpath->query('//audio[@autoplay][not(@muted)]|//video[@autoplay][not(@muted)]') as $media) {
        $source = $media->getAttribute('src');

        if ($source === '') {
            $inner = $xpath->query('.//source[@src]', $media)->item(0);
            $source = $inner ? $inner->getAttribute('src') : $media->nodeName;
        }

        $examples[] = pg_a11y_example($media, $source);
    }

    return $examples;
}

// One declaration of an inline style attribute, lower case, or ''.
function pg_a11y_style_value($element, $property)
{
    if (preg_match_all('/(?:^|;)\s*' . preg_quote($property, '/') . '\s*:\s*([^;]+)/i', $element->getAttribute('style'), $m)) {
        return strtolower(trim(str_ireplace('!important', '', end($m[1]))));
    }

    return '';
}

// A CSS colour as array(r, g, b), or null for anything that is not an opaque
// colour this check can be sure of (a variable, a gradient, transparency).
function pg_a11y_color($value)
{
    $value = strtolower(trim((string) $value));
    $named = array('white' => '#ffffff', 'black' => '#000000');

    if (isset($named[$value])) {
        $value = $named[$value];
    }

    if (preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/', $value)) {
        return _pg_theme_rgb($value);
    }

    if (preg_match('/^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)\s*(?:[,\/]\s*([\d.]+%?)\s*)?\)$/', $value, $m)) {
        if (isset($m[4]) && ($m[4] !== '') && ($m[4] !== '1') && ($m[4] !== '100%')) {
            return null;
        }

        return array(min(255, (int) $m[1]), min(255, (int) $m[2]), min(255, (int) $m[3]));
    }

    return null;
}

// 1.4.3: text reads at 4.5:1 against its background, 3:1 when large (24px, or
// 18.66px bold). Only text whose colour and background are both written
// inline, on it or on an ancestor, can be measured here.
function pg_a11y_rule_contrast($xpath)
{
    $examples = array();

    foreach ($xpath->query('//body//*[text()[normalize-space()]][ancestor-or-self::*[@style]]') as $element) {

        if (in_array($element->nodeName, array('script', 'style', 'noscript', 'template'), true) || pg_a11y_hidden($element)) {
            continue;
        }

        $foreground = null;
        $background = null;
        $size = '';
        $weight = '';

        $unsure = false;

        // Up from the text: the colours stop at the first ones written; the
        // size and weight that make text large may sit higher still.
        for ($n = $element; $n && ($n->nodeType === XML_ELEMENT_NODE); $n = $n->parentNode) {

            $measured = ($foreground !== null) && ($background !== null);

            if ($n->hasAttribute('style')) {

                if (($foreground === null) && (($value = pg_a11y_style_value($n, 'color')) !== '')) {
                    $foreground = pg_a11y_color($value);

                    if ($foreground === null) {
                        $unsure = true;
                        break;
                    }
                }

                if ($background === null) {
                    // A background image between the text and a colour below
                    // it: no single colour under the text.
                    $image = pg_a11y_style_value($n, 'background-image');

                    if (($image !== '') && ($image !== 'none')) {
                        $unsure = true;
                        break;
                    }

                    $value = pg_a11y_style_value($n, 'background-color');

                    if ($value === '') {
                        $value = pg_a11y_style_value($n, 'background');
                    }

                    if ($value !== '') {
                        $background = pg_a11y_color($value);

                        // A background image or gradient under the text: no
                        // single colour to measure against.
                        if ($background === null) {
                            $unsure = true;
                            break;
                        }
                    }
                }

                if ($size === '') {
                    $size = pg_a11y_style_value($n, 'font-size');
                }

                if ($weight === '') {
                    $weight = pg_a11y_style_value($n, 'font-weight');
                }
            }

            if ($measured && ($size !== '') && ($weight !== '')) {
                break;
            }

            // A link, button or field takes its colour from the style sheets
            // (the browser's link colour at least), not from an ancestor's
            // inline colour: with none written on it or inside it, its text
            // colour is unknown here.
            if (($foreground === null) && ((($n->nodeName === 'a') && $n->hasAttribute('href')) || in_array($n->nodeName, array('button', 'input', 'select', 'textarea'), true))) {
                $unsure = true;
                break;
            }
        }

        if ($unsure || ($foreground === null) || ($background === null)) {
            continue;
        }

        $pixels = 0;

        // rem is the root size, 16px unless the site changes it; em and %
        // depend on the parent and stay unknown.
        if (preg_match('/^([\d.]+)(px|pt|rem)$/', $size, $m)) {
            $pixels = ($m[2] === 'pt') ? (float) $m[1] * 4 / 3 : (($m[2] === 'rem') ? (float) $m[1] * 16 : (float) $m[1]);
        }

        $bold = in_array($weight, array('bold', 'bolder'), true) || ((int) $weight >= 700)
            || in_array($element->nodeName, array('b', 'strong', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'th'), true);
        $large = ($pixels >= 24) || ($bold && ($pixels >= 18.66));
        $ratio = _pg_theme_contrast($foreground, $background);

        if ($ratio < ($large ? 3 : 4.5)) {
            $examples[] = pg_a11y_example($element, sprintf('%.2f:1 %s / %s', floor($ratio * 100) / 100, _pg_theme_hex($foreground), _pg_theme_hex($background)));
        }
    }

    return $examples;
}

// 2.5.8: a target is at least 24 by 24 CSS pixels. Only links and buttons
// whose width and height are written inline in pixels can be measured here,
// and the spacing exception cannot be: this is a notice to look at, not a
// failure.
function pg_a11y_rule_target_size($xpath)
{
    $examples = array();

    foreach ($xpath->query('//a[@href][@style]|//button[@style]|//*[@role="button"][@style]') as $target) {

        $width = pg_a11y_style_value($target, 'width');
        $height = pg_a11y_style_value($target, 'height');

        if (!preg_match('/^([\d.]+)px$/', $width, $w) || !preg_match('/^([\d.]+)px$/', $height, $h)) {
            continue;
        }

        // A larger min-width or min-height is the size the browser draws.
        if (preg_match('/^([\d.]+)px$/', pg_a11y_style_value($target, 'min-width'), $m) && ((float) $m[1] > (float) $w[1])) {
            $w[1] = $m[1];
        }

        if (preg_match('/^([\d.]+)px$/', pg_a11y_style_value($target, 'min-height'), $m) && ((float) $m[1] > (float) $h[1])) {
            $h[1] = $m[1];
        }

        if ((((float) $w[1] < 24) || ((float) $h[1] < 24)) && !pg_a11y_hidden($target)) {
            $examples[] = pg_a11y_example($target, $w[1] . '×' . $h[1]);
        }
    }

    return $examples;
}

// ---- The nightly pass -----------------------------------------------------

// Where an unfinished pass keeps its place. Losing the file (the clean up
// tool empties data/temp) only starts the pass from the first page again.
function pg_a11y_state_path()
{
    return PG_FUNCTIONS_DIR . '/data/temp/seo_a11y.json';
}

/**
 * The pages the report covers, page_id => row: the audits' scope
 * (pg_render_pass_scope('a11y'): public folder, not archived, a type the
 * structure pass can render). Classic pages are read like visual ones;
 * nothing in their markup is changed.
 *
 * @return array<int,array>
 */
function pg_a11y_pages()
{
    // The scope's page types come from the structure pass: without it loaded
    // no page would be covered (a reader outside the report, the dashboard).
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/background_render.php');
    require_once(PG_FUNCTIONS_DIR . '/seo.php');
    require_once(PG_FUNCTIONS_DIR . '/seo_structure.php');

    $scope = pg_render_pass_scope('a11y');
    $pages = array();

    $rows = db_items(
        "SELECT page.page_id, page.page_name, page.page_type, page.page_folder, folder.folder_archived
        FROM page
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE (folder.folder_archived IS NULL) OR (folder.folder_archived <> '1')
        ORDER BY page.page_id ASC");

    // Asked once per folder: every run lists the whole site again.
    $public = array();

    foreach ($rows as $row) {

        if (!in_array($row['page_type'], $scope['types'], true)) {
            continue;
        }

        if (!isset($public[$row['page_folder']])) {
            $public[$row['page_folder']] = (get_access_control_type($row['page_folder']) === 'public');
        }

        $row['folder_public'] = $public[$row['page_folder']];

        if (pg_render_pass_covers($scope, $row)) {
            $pages[(int) $row['page_id']] = $row;
        }
    }

    return $pages;
}

/**
 * Check one page and store what was found. False when the page could not be
 * rendered: its earlier findings are then kept rather than cleared, since a
 * render error says nothing about the markup.
 *
 * @param int $page_id
 * @param array $page_row page_name, page_type
 * @return bool
 */
function pg_a11y_check_page($page_id, $page_row)
{
    $render = pg_seo_render_page($page_id, $page_row);

    if (($render === null) || ($render['error'] !== '')) {
        return false;
    }

    pg_seo_store_issues('page', $page_id, pg_a11y_check_html($render['html']), 'a11y');

    return true;
}

/**
 * One bounded run of the pass. The pass walks the pages in id order and
 * carries on from where the last run stopped; when it reaches the end it
 * removes the findings of pages that left the report (made private, folder
 * archived) and reports done, which is when the job records its run.
 *
 * @param int $time_budget Seconds of work before the run stops.
 * @return array checked, failed, done, ready
 */
function pg_a11y_run($time_budget)
{
    if (!pg_seo_structure_schema_ready() || !class_exists('DOMDocument')) {
        return array('checked' => 0, 'failed' => 0, 'done' => true, 'ready' => false);
    }

    $started = microtime(true);
    $state = json_decode((string) @file_get_contents(pg_a11y_state_path()), true);
    $after = (is_array($state) && isset($state['after'])) ? (int) $state['after'] : 0;
    // The whole pass's counts, kept with its place: a pass spans many runs.
    // Without a place ('after') a new pass starts and counts from zero.
    $pass_checked = (is_array($state) && isset($state['after'], $state['checked'])) ? (int) $state['checked'] : 0;
    $pass_failed = (is_array($state) && isset($state['after'], $state['failed'])) ? (int) $state['failed'] : 0;
    // When this pass began and when the last finished one did: the Search
    // and audits card shows the failure lines from the last finished pass on.
    $cursor = array(
        'started'      => (is_array($state) && isset($state['after'], $state['started'])) ? (int) $state['started'] : time(),
        'last_started' => (is_array($state) && isset($state['last_started'])) ? (int) $state['last_started'] : 0,
    );
    $pages = pg_a11y_pages();
    $checked = 0;
    $failed = 0;

    // The last run ended inside a page: nobody could tell it then.
    if (is_array($state) && isset($state['after'], $state['page'])) {
        log_activity(lang(array(
            'string' => 'The accessibility check ended while it rendered the page {var:1}. The page was left out and the check goes on.',
            'vars'   => (string) $state['page'])), '');
    }

    foreach ($pages as $page_id => $row) {

        if ($page_id <= $after) {
            continue;
        }

        if ((microtime(true) - $started) > max(1, (int) $time_budget)) {
            return array('checked' => $checked, 'failed' => $failed, 'done' => false, 'ready' => true);
        }

        // The place is kept before the page is rendered, the page counted as
        // failed and named: one whose own code ends the process (exit, the
        // memory limit) would otherwise be the first page of every run, and
        // no page behind it would be checked again.
        $place = array(
            'after'   => $page_id,
            'checked' => $pass_checked + $checked,
            'failed'  => $pass_failed + $failed + 1,
        ) + $cursor;
        @file_put_contents(pg_a11y_state_path(), json_encode($place + array('page' => (string) $row['page_name'])), LOCK_EX);

        if (pg_a11y_check_page($page_id, $row)) {
            $checked++;
        } else {
            $failed++;
        }

        // And after it: a process stopped from outside (a runner's time
        // limit) between two pages has lost none.
        $place['checked'] = $pass_checked + $checked;
        $place['failed'] = $pass_failed + $failed;
        @file_put_contents(pg_a11y_state_path(), json_encode($place), LOCK_EX);
    }

    db(
        "DELETE FROM seo_issue
        WHERE
            (entity_type = 'page')
            AND (LEFT(code, 5) = 'a11y_')
            AND (entity_id NOT IN (" . ($pages ? implode(',', array_keys($pages)) : '0') . "))");

    // Finished: no cursor ('after') is left, so the next run starts again
    // from the first page; only the start of this pass is kept.
    @file_put_contents(pg_a11y_state_path(), json_encode(array('last_started' => $cursor['started'])), LOCK_EX);

    // What the report, its PDF and the statement say was checked: the pages
    // this pass rendered, not every page in the scope.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/config_text.php');
    pg_config_text_save('a11y_last_pass', json_encode(array('checked' => $pass_checked + $checked, 'failed' => $pass_failed + $failed)));

    return array('checked' => $checked, 'failed' => $failed, 'done' => true, 'ready' => true);
}

// ---- Measured in the editor -----------------------------------------------

/**
 * The seo_issue.source of a finding measured on the visual editor's canvas:
 * "editor:" and the time of the save that sent it. The nightly pass leaves
 * these rows alone (pg_seo_store_issues()); the next save of the page
 * replaces them (pg_a11y_store_measured()).
 *
 * @param int $time
 * @return string
 */
function pg_a11y_measured_source($time)
{
    return 'editor:' . (int) $time;
}

/**
 * When a stored finding was measured in the editor: the save time its source
 * names, 0 for a finding of the server's checks.
 *
 * @param string $source seo_issue.source
 * @return int
 */
function pg_a11y_measured_time($source)
{
    return preg_match('/^editor:(\d{1,10})$/', (string) $source, $m) ? (int) $m[1] : 0;
}

/**
 * The findings to store for what the editor measured on the canvas, keyed by
 * code: only the browser-only concepts of the audit rule registry (contrast,
 * target size), by their editor rule ids; occurrences counted, the first
 * label as the example. Anything else the request carries is dropped.
 *
 * @param mixed $measured list of array('rule' => editor rule id, 'label' => text)
 * @param int   $time     the save's time
 * @return array<string,array>
 */
function pg_a11y_measured_findings($measured, $time)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/audit_rules.php');

    $codes = array();

    foreach (pg_audit_rules() as $rule) {
        if ($rule['browser'] && ($rule['a11y'] !== '')) {
            foreach ($rule['editor'] as $editor_rule) {
                $codes[$editor_rule] = array($rule['a11y'], $rule['severity']['a11y']);
            }
        }
    }

    $findings = array();

    foreach (array_slice(is_array($measured) ? $measured : array(), 0, 1000) as $item) {

        if (!is_array($item) || !isset($item['rule']) || !is_string($item['rule']) || !isset($codes[$item['rule']])) {
            continue;
        }

        list($code, $severity) = $codes[$item['rule']];

        if (isset($findings[$code])) {
            $findings[$code]['occurrences']++;
            continue;
        }

        $findings[$code] = array(
            'code'        => $code,
            'severity'    => $severity,
            'occurrences' => 1,
            'source'      => pg_a11y_measured_source($time),
            'detail'      => mb_substr(trim((string) (isset($item['label']) && is_scalar($item['label']) ? $item['label'] : '')), 0, 250),
        );
    }

    return $findings;
}

/**
 * Replace a page's findings measured in the editor with those of this save.
 * $measured null (the save measured nothing: another tab, the API, the AI
 * editor) clears them, since they described the page before the save.
 *
 * @param int        $page_id
 * @param array|null $measured as for pg_a11y_measured_findings()
 * @return void
 */
function pg_a11y_store_measured($page_id, $measured)
{
    $page_id = (int) $page_id;

    if (($page_id <= 0) || !pg_schema_has('seo_issue')) {
        return;
    }

    db(
        "DELETE FROM seo_issue
        WHERE
            (entity_type = 'page') AND (entity_id = '" . $page_id . "')
            AND (LEFT(code, 5) = 'a11y_') AND (LEFT(source, 7) = 'editor:')");

    // A page the report does not cover (a private folder, a type the
    // passes do not render) keeps none, as the nightly pass would leave it.
    $findings = pg_a11y_measured_findings($measured, time());

    if (!$findings || !pg_a11y_page_covered($page_id)) {
        return;
    }

    foreach ($findings as $finding) {
        db(
            "INSERT INTO seo_issue (entity_type, entity_id, code, severity, occurrences, source, detail)
            VALUES (
                'page',
                '" . $page_id . "',
                '" . e($finding['code']) . "',
                '" . e($finding['severity']) . "',
                '" . min(65535, (int) $finding['occurrences']) . "',
                '" . e($finding['source']) . "',
                '" . e($finding['detail']) . "')");
    }
}

/**
 * Whether the report covers one page, as pg_a11y_pages() decides for all.
 *
 * @param int $page_id
 * @return bool
 */
function pg_a11y_page_covered($page_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/background_render.php');
    require_once(PG_FUNCTIONS_DIR . '/seo.php');
    require_once(PG_FUNCTIONS_DIR . '/seo_structure.php');

    $row = db_item(
        "SELECT page.page_type, page.page_folder, folder.folder_archived
        FROM page
        LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE page.page_id = '" . (int) $page_id . "'");

    if (!$row) {
        return false;
    }

    $row['folder_public'] = (get_access_control_type($row['page_folder']) === 'public');

    return pg_render_pass_covers(pg_render_pass_scope('a11y'), $row);
}

// ---- The report -----------------------------------------------------------

/**
 * The ids of the pages the report covers now (pg_a11y_pages()), listed once
 * per request.
 *
 * @return int[]
 */
function pg_a11y_covered_page_ids()
{
    static $ids = null;

    if ($ids === null) {
        $ids = array_keys(pg_a11y_pages());
    }

    return $ids;
}

/**
 * The SQL condition that keeps a page id column to the given pages. The
 * report reads only the pages it covers now: a page moved to the Recycle
 * Bin, made private or archived keeps its findings until the end of the next
 * full pass, and was listed and counted until then. Pure.
 *
 * @param string $column e.g. 'seo_issue.entity_id'
 * @param array  $ids    page ids
 * @return string
 */
function pg_a11y_page_scope_sql($column, $ids)
{
    $clean = array();

    foreach ((array) $ids as $id) {
        if ((int) $id > 0) {
            $clean[(int) $id] = (int) $id;
        }
    }

    ksort($clean);

    return $clean ? '(' . $column . ' IN (' . implode(',', $clean) . '))' : '(1 = 0)';
}

/**
 * Pages and occurrences per code across the site, for the checklist.
 *
 * @return array<string,array> code => array('pages' => int, 'occurrences' => int)
 */
function pg_a11y_report_summary()
{
    $summary = array();

    foreach (db_items(
        "SELECT code, COUNT(DISTINCT entity_id) AS pages, SUM(occurrences) AS occurrences
        FROM seo_issue
        WHERE (entity_type = 'page') AND (LEFT(code, 5) = 'a11y_') AND " . pg_a11y_page_scope_sql('entity_id', pg_a11y_covered_page_ids()) . "
        GROUP BY code") as $row) {

        $summary[$row['code']] = array('pages' => (int) $row['pages'], 'occurrences' => (int) $row['occurrences']);
    }

    return $summary;
}

/**
 * The dashboard's Accessibility issues figure (includes/dashboard/v2/figures.php):
 * occurrences and pages over the pages the report covers now, as the report
 * counts them; a page binned, made private or archived kept counting until
 * the next full pass ended. Pure.
 *
 * @param array $ids page ids, pg_a11y_covered_page_ids()
 * @return string
 */
function pg_a11y_figure_sql($ids)
{
    return "SELECT COALESCE(SUM(occurrences), 0) AS issues, COUNT(DISTINCT entity_id) AS pages
        FROM seo_issue
        WHERE (entity_type = 'page') AND (LEFT(code, 5) = 'a11y_') AND " . pg_a11y_page_scope_sql('entity_id', $ids);
}

/**
 * What a checklist row says about a rule: 'found' when the stored findings
 * have it, 'ok' when a full pass has finished without it, 'unchecked' when no
 * full pass has finished yet, so an unchecked site never reads as compliant.
 *
 * @param array|null $found    The rule's summary row, null when none.
 * @param int        $last_run Time the last full pass ended, 0 for never.
 * @return string
 */
function pg_a11y_result_state($found, $last_run)
{
    if ($found) {
        return 'found';
    }

    return $last_run ? 'ok' : 'unchecked';
}

/**
 * The checks a filter value of the report stands for: a check's code is that
 * check, a criterion's number ('1.4.3') every check of the criterion. Pure.
 *
 * @param mixed $filter The address's 'code' value.
 * @param array $rules  pg_a11y_rules()
 * @return string[] none for an empty or unknown value: every finding
 */
function pg_a11y_filter_codes($filter, $rules)
{
    if (!is_string($filter) || ($filter === '')) {
        return array();
    }

    if (isset($rules[$filter])) {
        return array($filter);
    }

    $codes = array();

    foreach ($rules as $code => $rule) {
        if ((string) $rule['criterion'] === $filter) {
            $codes[] = (string) $code;
        }
    }

    return $codes;
}

/**
 * The SQL condition that keeps the findings to the given checks. Pure.
 *
 * @param string[] $codes pg_a11y_filter_codes(); none for every check
 * @return string
 */
function pg_a11y_filter_sql($codes)
{
    if (!$codes) {
        return "(LEFT(seo_issue.code, 5) = 'a11y_')";
    }

    // Check codes hold lower case letters, digits and underscores only.
    return "(seo_issue.code IN ('" . implode("', '", preg_replace('/[^a-z0-9_]/', '', $codes)) . "'))";
}

/**
 * The name of a filter value: "1.4.3 Contrast (Minimum)" for a criterion, the
 * criterion's number and the check's sentence for a check, '' for none.
 *
 * @param string $filter
 * @param array  $rules pg_a11y_rules()
 * @return string plain text
 */
function pg_a11y_filter_label($filter, $rules)
{
    if (!pg_a11y_filter_codes($filter, $rules)) {
        return '';
    }

    if (isset($rules[$filter])) {
        return $rules[$filter]['criterion'] . ' ' . pg_a11y_issue_label($filter);
    }

    $criteria = pg_a11y_criteria();

    return trim($filter . ' ' . (isset($criteria[$filter]) ? $criteria[$filter] : ''));
}

/**
 * The Automatic check picklist: every check in the order given and, before
 * the checks of a criterion that has several, the criterion itself.
 *
 * @param array $rules pg_a11y_rules_by_criterion()
 * @return array<string,string> filter value => plain text
 */
function pg_a11y_filter_options($rules)
{
    $options = array('' => lang('All checks'));

    foreach ($rules as $code => $rule) {
        $criterion = (string) $rule['criterion'];

        if (!isset($options[$criterion]) && (count(pg_a11y_filter_codes($criterion, $rules)) > 1)) {
            $options[$criterion] = lang(array('string' => '{var:1} (all checks)', 'vars' => array(pg_a11y_filter_label($criterion, $rules))));
        }

        $options[$code] = pg_a11y_filter_label($code, $rules);
    }

    return $options;
}

/**
 * Pages and occurrences the filtered findings add up to, counted as
 * pg_a11y_report_summary() counts them for one check.
 *
 * @param string $filter One check or criterion, or '' for all.
 * @return array pages, occurrences
 */
function pg_a11y_report_totals($filter)
{
    $row = db_item(
        "SELECT COUNT(DISTINCT seo_issue.entity_id) AS pages, COALESCE(SUM(seo_issue.occurrences), 0) AS occurrences
        FROM seo_issue
        WHERE (seo_issue.entity_type = 'page') AND " . pg_a11y_filter_sql(pg_a11y_filter_codes($filter, pg_a11y_rules())) . " AND " . pg_a11y_page_scope_sql('seo_issue.entity_id', pg_a11y_covered_page_ids()));

    return array('pages' => (int) ($row['pages'] ?? 0), 'occurrences' => (int) ($row['occurrences'] ?? 0));
}

/**
 * Findings with their page, worst first, at most $limit of them.
 *
 * @param string $filter One check or criterion, or '' for all (pg_a11y_filter_codes()).
 * @param int $limit
 * @return array
 */
function pg_a11y_report_rows($filter, $limit)
{
    return db_items(
        "SELECT seo_issue.entity_id AS page_id, page.page_name, seo_issue.code, seo_issue.severity, seo_issue.occurrences, seo_issue.detail, seo_issue.source
        FROM seo_issue
        JOIN page ON page.page_id = seo_issue.entity_id
        WHERE (seo_issue.entity_type = 'page') AND " . pg_a11y_filter_sql(pg_a11y_filter_codes($filter, pg_a11y_rules())) . " AND " . pg_a11y_page_scope_sql('seo_issue.entity_id', pg_a11y_covered_page_ids()) . "
        ORDER BY FIELD(seo_issue.severity, 'error', 'warning', 'notice'), seo_issue.code, page.page_name
        LIMIT " . (int) $limit);
}

/**
 * How many findings the report holds, for the note under a cut list.
 *
 * @param string $filter One check or criterion, or '' for all (pg_a11y_filter_codes()).
 * @return int
 */
function pg_a11y_report_count($filter)
{
    return (int) db_value(
        "SELECT COUNT(*)
        FROM seo_issue
        JOIN page ON page.page_id = seo_issue.entity_id
        WHERE (seo_issue.entity_type = 'page') AND " . pg_a11y_filter_sql(pg_a11y_filter_codes($filter, pg_a11y_rules())) . " AND " . pg_a11y_page_scope_sql('seo_issue.entity_id', pg_a11y_covered_page_ids()));
}

/**
 * The note under a findings list cut at its limit; '' when nothing is left
 * out.
 *
 * @param int $shown Rows listed.
 * @param int $total Rows the report holds.
 * @return string plain text
 */
function pg_a11y_rows_cut_note($shown, $total)
{
    if ((int) $total <= (int) $shown) {
        return '';
    }

    return lang(array('string' => 'The first {var:1} of {var:2} findings are shown. Choose a check to narrow the list.', 'vars' => array((int) $shown, (int) $total)));
}

/**
 * The checks in criterion number order (1.1.1, 1.3.1, ... 2.4.11), the
 * checks of one criterion together in registry order: the screen's
 * checklist, its filter and the PDF read the same order.
 *
 * @param array $rules pg_a11y_rules()
 * @return array
 */
function pg_a11y_rules_by_criterion($rules)
{
    $groups = array();

    foreach ($rules as $code => $rule) {
        $groups[(string) $rule['criterion']][$code] = $rule;
    }

    ksort($groups, SORT_NATURAL);

    $ordered = array();

    foreach ($groups as $codes) {
        $ordered += $codes;
    }

    return $ordered;
}

/**
 * The pages the last full pass checked, from its config_text record
 * 'a11y_last_pass'. Before a pass has kept one, the scope stands in.
 *
 * @param string $stored config_text value (JSON)
 * @param int $pages Pages the report covers now.
 * @return array checked, failed, pages
 */
function pg_a11y_pass_record($stored, $pages)
{
    $pages = max(0, (int) $pages);
    $record = json_decode((string) $stored, true);

    if (!is_array($record) || !isset($record['checked'])) {
        return array('checked' => $pages, 'failed' => 0, 'pages' => $pages);
    }

    return array(
        'checked' => min($pages, max(0, (int) $record['checked'])),
        'failed'  => isset($record['failed']) ? max(0, (int) $record['failed']) : 0,
        'pages'   => $pages,
    );
}

/**
 * "N published pages checked", or "M of N" when the last pass could not
 * render some of them.
 *
 * @param int $checked
 * @param int $pages
 * @return string plain text
 */
function pg_a11y_pages_checked_text($checked, $pages)
{
    if ((int) $checked < (int) $pages) {
        return lang(array('string' => '{var:1} of {var:2} published pages checked', 'vars' => array((int) $checked, (int) $pages)));
    }

    return lang(array('string' => '{var:1} published pages checked', 'vars' => array((int) $pages)));
}

/**
 * The notice after Check Pages Now, naming the pages that could not be
 * rendered.
 *
 * @param array $run pg_a11y_run()
 * @return string plain text
 */
function pg_a11y_run_notice($run)
{
    $checked = (int) $run['checked'];
    $failed = (int) $run['failed'];

    if ($run['done']) {
        return $failed
            ? lang(array('string' => 'The check reached the last page: {var:1} pages were checked in this run, {var:2} could not be rendered.', 'vars' => array($checked, $failed)))
            : lang(array('string' => 'Every published page has been checked ({var:1} in this run).', 'vars' => array($checked)));
    }

    return $failed
        ? lang(array('string' => '{var:1} pages were checked, {var:2} could not be rendered. Click again to continue with the rest.', 'vars' => array($checked, $failed)))
        : lang(array('string' => '{var:1} pages were checked. Click again to continue with the rest.', 'vars' => array($checked)));
}

/**
 * Where a finding was measured, for the screen and the PDF: '' for the
 * server's checks of the published markup, else "Measured in the editor" and
 * the time of the save that kept it.
 *
 * @param string $source seo_issue.source
 * @return string plain text
 */
function pg_a11y_measured_note($source)
{
    $time = pg_a11y_measured_time($source);

    return $time ? lang(array('string' => 'Measured in the editor, {var:1}', 'vars' => array(date('Y-m-d ' . pg_time_format_code(), $time)))) : '';
}

/**
 * The checklist report as a printable HTML document, for the PDF export:
 * one row per criterion with the checks under it, then the findings.
 *
 * @param array $summary pg_a11y_report_summary()
 * @param array $rows pg_a11y_report_rows()
 * @param int $pages Pages the report covers.
 * @param int $last_run Time the last full pass ended, 0 for never.
 * @param string $site The site's host name.
 * @param int|null $checked Pages the last full pass checked; null for $pages.
 * @param int|null $total_rows Findings the report holds; null for count($rows).
 * @return string
 */
function pg_a11y_report_html($summary, $rows, $pages, $last_run, $site, $checked = null, $total_rows = null)
{
    $criteria = pg_a11y_criteria();
    $by_criterion = array();

    foreach (pg_a11y_rules_by_criterion(pg_a11y_rules()) as $code => $rule) {
        $by_criterion[$rule['criterion']][$code] = $rule;
    }

    // A comment or text before the charset meta makes dompdf read the page
    // as Latin-1 (core/dompdf-embedding.md).
    $html = '<!DOCTYPE html><html' . pg_pdf_rtl_mirror_attr(lang(array('info' => ''))) . '><head><meta charset="utf-8"><title>' . h(lang('Accessibility report')) . '</title><style>'
        . 'body{font-family:"DejaVu Sans",sans-serif;font-size:9pt;color:#212529}h1{font-size:15pt;margin:0 0 4pt}h2{font-size:11pt;margin:14pt 0 4pt}'
        // A fixed layout with breaking words keeps a long page name or image
        // address inside its column: an automatic one widened the findings
        // table past the page edge and cut its last columns off.
        . 'table{width:100%;border-collapse:collapse;table-layout:fixed}th,td{border:0.5pt solid #adb5bd;padding:3pt 4pt;text-align:left;vertical-align:top;word-wrap:break-word}th{background:#e9ecef}'
        . '.muted{color:#6c757d}.ok{color:#146c43}.fail{color:#b02a37}</style></head><body>'
        . '<h1>' . h(lang('Accessibility report')) . '</h1>'
        . '<p>' . h($site) . ' · ' . h(pg_a11y_pages_checked_text(($checked === null) ? $pages : $checked, $pages)) . ' · '
        . h($last_run ? lang(array('string' => 'last full check {var:1}', 'vars' => array(date('Y-m-d ' . pg_time_format_code(), $last_run)))) : lang('no full check has finished yet')) . '</p>'
        . '<p class="muted">' . h(lang('The checks read the published markup of each page against WCAG 2.2. They cover only what can be checked automatically; every criterion still needs a person to review the rest.')) . ' '
        . h(lang('Contrast and target size are also measured in the Page Design Studio when a page is saved; those findings say so and when.')) . '</p>'
        . '<h2>' . h(lang('Checklist')) . '</h2><table><tr><th style="width:28%">' . h(lang('Criterion')) . '</th><th style="width:9%">' . h(lang('Level')) . '</th><th style="width:40%">' . h(lang('Automatic check')) . '</th><th style="width:23%">' . h(lang('Result')) . '</th></tr>';

    foreach ($by_criterion as $number => $codes) {
        foreach ($codes as $code => $rule) {
            $found = isset($summary[$code]) ? $summary[$code] : null;
            $state = pg_a11y_result_state($found, $last_run);

            if ($state === 'found') {
                $result = '<span class="fail">' . h(lang(array('string' => '{var:1} page(s), {var:2} time(s)', 'vars' => array($found['pages'], $found['occurrences'])))) . '</span>';
            } elseif ($state === 'ok') {
                $result = '<span class="ok">' . h(lang('No problem found')) . '</span>';
            } else {
                $result = '<span class="muted">' . h(lang('Not checked yet')) . '</span>';
            }

            $html .= '<tr><td>' . h($number . ' ' . (isset($criteria[$number]) ? $criteria[$number] : '')) . '</td><td>' . h($rule['level']) . '</td><td>' . h(pg_a11y_issue_label($code)) . '</td><td>'
                . $result . '</td></tr>';
        }
    }

    $html .= '</table>';

    if ($rows) {
        $html .= '<h2>' . h(lang('Findings')) . '</h2><table><tr><th style="width:24%">' . h(lang('Page')) . '</th><th style="width:30%">' . h(lang('Problem')) . '</th><th style="width:9%">' . h(lang('Times')) . '</th><th style="width:37%">' . h(lang('Example')) . '</th></tr>';

        foreach ($rows as $row) {
            $note = pg_a11y_measured_note(isset($row['source']) ? $row['source'] : '');
            $html .= '<tr><td>' . h($row['page_name']) . '</td><td>' . h(pg_a11y_issue_label($row['code']))
                . (($note !== '') ? '<br><span class="muted">' . h($note) . '</span>' : '') . '</td><td>' . (int) $row['occurrences'] . '</td><td>' . h($row['detail']) . '</td></tr>';
        }

        $html .= '</table>';

        $cut = pg_a11y_rows_cut_note(count($rows), ($total_rows === null) ? count($rows) : $total_rows);

        if ($cut !== '') {
            $html .= '<p class="muted">' . h($cut) . '</p>';
        }
    }

    return $html . '</body></html>';
}
