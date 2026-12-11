<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Page Design Studio - a page's details and its design's details as an
 * Assistant proposal: the operations page_details and design_details.
 *
 * page_details carries the fields of the page's settings (title,
 * description, address, site search, keywords, site map, search engines,
 * the page's meta tags for sharing); design_details carries the design's
 * name and the meta tags every page of it shares. Neither touches the tree:
 * they ride in a proposal beside its tree operations and are written by the
 * screens' own saves (pg_designer_save_page() for a page, the Studio's Save
 * for the design), whose checks stay. A content-level user never gets
 * design details.
 *
 * Everything here is pure: no query, so the tests run it without a
 * database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/meta_tags.php');

/**
 * The fields an operation may carry, by kind ('page' or 'design'): the
 * operation's key => the key the page row (pg_designer_load_pages()) or the
 * Studio's design form uses, its type (text, line, flag, tags) and, for
 * text, its most characters.
 *
 * @param string $kind page or design
 * @return array key => array(column, type, max)
 */
function pg_design_ai_details_fields($kind)
{
    if ($kind === 'design') {
        return array(
            'name'      => array('name', 'line', 100),
            'meta_tags' => array('style_meta_tags', 'tags', 0),
        );
    }

    return array(
        'title'       => array('page_title', 'line', 255),
        'description' => array('page_meta_description', 'line', 255),
        'address'     => array('page_name', 'line', 100),
        'search'      => array('page_search', 'flag', 0),
        'keywords'    => array('page_search_keywords', 'text', 1000),
        'sitemap'     => array('page_sitemap', 'flag', 0),
        'noindex'     => array('page_noindex', 'flag', 0),
        'nofollow'    => array('page_nofollow', 'flag', 0),
        'meta_tags'   => array('page_meta_tags', 'tags', 0),
    );
}

/**
 * The kind of a details operation by its name: 'page', 'design' or '' for
 * any other operation.
 *
 * @param mixed $op an operation
 * @return string
 */
function pg_design_ai_details_kind($op)
{
    $name = (is_array($op) && isset($op['op']) && is_scalar($op['op'])) ? strtolower((string) $op['op']) : '';

    if ($name === 'page_details') {
        return 'page';
    }

    return ($name === 'design_details') ? 'design' : '';
}

/**
 * A field's name in words, as a proposal's line shows it.
 *
 * @param string $kind page or design
 * @param string $key
 * @return string
 */
function pg_design_ai_details_label($kind, $key)
{
    if ($kind === 'design') {
        return ($key === 'name') ? lang('name') : lang('meta tags');
    }

    switch ($key) {
        case 'title':
            return lang('title');
        case 'description':
            return lang('description');
        case 'address':
            return lang('address');
        case 'search':
            return lang('site search');
        case 'keywords':
            return lang('search keywords');
        case 'sitemap':
            return lang('site map');
        case 'noindex':
            return lang('search engines');
        case 'nofollow':
            return lang('links followed');
    }

    return lang('meta tags');
}

/**
 * A yes or no as an operation writes it: true, false, 1, 0, "yes", "no".
 *
 * @param mixed $value
 * @return int|null 1, 0, or null when it is neither
 */
function pg_design_ai_details_flag($value)
{
    if (is_bool($value)) {
        return $value ? 1 : 0;
    }

    if (!is_scalar($value)) {
        return null;
    }

    $word = strtolower(trim((string) $value));

    if (in_array($word, array('1', 'true', 'yes', 'on'), true)) {
        return 1;
    }

    return in_array($word, array('0', 'false', 'no', 'off', ''), true) ? 0 : null;
}

/**
 * Meta tags as an operation writes them: a list of {name, content}, or an
 * object of name => content. An empty content takes the tag away.
 *
 * @param mixed $value
 * @return array ok, error, rows (name, content)
 */
function pg_design_ai_details_tags($value)
{
    $fail = function ($error) {
        return array('ok' => false, 'error' => $error, 'rows' => array());
    };

    if (!is_array($value)) {
        return $fail('meta_tags: a list of {"name":"…","content":"…"}.');
    }

    $rows = array();

    foreach ($value as $key => $row) {
        if (is_array($row) && isset($row['name'])) {
            $name = $row['name'];
            $content = isset($row['content']) ? $row['content'] : '';
        } elseif (is_string($key) && !is_array($row)) {
            $name = $key;
            $content = $row;
        } else {
            return $fail('meta_tags: a list of {"name":"…","content":"…"}.');
        }

        if (!is_scalar($name) || !is_scalar($content)) {
            return $fail('meta_tags: name and content are strings.');
        }

        $name = trim((string) $name);
        $limits = pg_meta_tags_limits();

        if (!pg_meta_tags_name_ok($name)) {
            return $fail('meta_tags: "' . mb_substr($name, 0, 60) . '" is not a meta tag name.');
        }

        if (in_array(strtolower($name), pg_meta_tags_reserved(), true)) {
            return $fail('meta_tags: "' . $name . '" is written by another setting (the title and the description are fields of their own).');
        }

        if (mb_strlen((string) $content) > $limits['content']) {
            return $fail('meta_tags: the content of "' . $name . '" is longer than ' . $limits['content'] . ' characters.');
        }

        $rows[] = array('name' => $name, 'content' => trim(preg_replace('/[\x00-\x1f\x7f]+/', ' ', (string) $content)));
    }

    if (count($rows) > pg_meta_tags_limits()['tags']) {
        return $fail('meta_tags: at most ' . pg_meta_tags_limits()['tags'] . ' tags.');
    }

    return array('ok' => true, 'error' => '', 'rows' => $rows);
}

/**
 * Checks a page_details or design_details operation and reads its fields.
 * The screens' saves check the rest (a page address in use, a reserved
 * name) when the proposal is applied.
 *
 * @param array $op
 * @return array ok, error, kind, fields (operation key => value read:
 *               string, 0 / 1, or rows of meta tags)
 */
function pg_design_ai_details_check($op)
{
    $kind = pg_design_ai_details_kind($op);
    $fail = function ($error) use ($kind) {
        return array('ok' => false, 'error' => $error, 'kind' => $kind, 'fields' => array());
    };

    if ($kind === '') {
        return $fail('op: page_details or design_details.');
    }

    $known = pg_design_ai_details_fields($kind);
    $fields = array();

    foreach ($op as $key => $value) {
        if ($key === 'op') {
            continue;
        }

        if (!isset($known[$key])) {
            return $fail($op['op'] . ': unknown field "' . $key . '". One of: ' . implode(', ', array_keys($known)) . '.');
        }

        list(, $type, $max) = $known[$key];

        if ($type === 'flag') {
            $flag = pg_design_ai_details_flag($value);

            if ($flag === null) {
                return $fail($key . ': true or false.');
            }

            $fields[$key] = $flag;
            continue;
        }

        if ($type === 'tags') {
            $tags = pg_design_ai_details_tags($value);

            if (!$tags['ok']) {
                return $fail($tags['error']);
            }

            $fields[$key] = $tags['rows'];
            continue;
        }

        if (!is_scalar($value) || is_bool($value)) {
            return $fail($key . ': a string.');
        }

        $text = (string) $value;

        if (function_exists('mb_check_encoding') && !mb_check_encoding($text, 'UTF-8')) {
            return $fail($key . ': not UTF-8 text.');
        }

        // A title, a description, a name: one line.
        $text = ($type === 'line') ? trim(preg_replace('/\s+/u', ' ', $text)) : trim($text);

        if (mb_strlen($text) > $max) {
            return $fail($key . ': at most ' . $max . ' characters.');
        }

        if ((($key === 'address') || ($key === 'name')) && ($text === '')) {
            return $fail($key . ': it cannot be empty.');
        }

        if (($key === 'address') && preg_match('/[?%+\/\\\\\x00-\x1f\x7f]/', $text)) {
            return $fail('address: no ?, %, +, / or \\ - the page would not open at its address.');
        }

        $fields[$key] = $text;
    }

    if (!$fields) {
        return $fail($op['op'] . ': give at least one field: ' . implode(', ', array_keys($known)) . '.');
    }

    return array('ok' => true, 'error' => '', 'kind' => $kind, 'fields' => $fields);
}

/**
 * The operation's line in a proposal's steps: its name and the fields it
 * writes.
 *
 * @param array $check pg_design_ai_details_check()
 * @return string
 */
function pg_design_ai_details_step($check)
{
    return ($check['kind'] === 'design' ? 'design_details' : 'page_details') . ': ' . implode(', ', array_keys($check['fields']));
}

/**
 * What the details operations of a list write, over what a page and its
 * design hold now: only the values that change, by the page row's and the
 * design form's keys. Meta tags are merged by name, the later operation
 * winning; an empty content takes a tag away.
 *
 * @param mixed $ops     a list of operations (any other kind is passed by)
 * @param array $current page => (page row keys), design => (design form keys)
 * @return array page => (key => value), design => (key => value)
 */
function pg_design_ai_details_merge($ops, $current)
{
    $out = array('page' => array(), 'design' => array());

    foreach (is_array($ops) ? $ops : array() as $op) {
        $check = pg_design_ai_details_kind($op) !== '' ? pg_design_ai_details_check($op) : null;

        if (!$check || !$check['ok']) {
            continue;
        }

        $kind = $check['kind'];
        $known = pg_design_ai_details_fields($kind);
        $now = (isset($current[$kind]) && is_array($current[$kind])) ? $current[$kind] : array();

        foreach ($check['fields'] as $key => $value) {
            $column = $known[$key][0];
            $was = array_key_exists($column, $out[$kind]) ? $out[$kind][$column] : (isset($now[$column]) ? $now[$column] : '');

            if ($known[$key][1] === 'tags') {
                $value = pg_design_ai_details_tags_merge((string) $was, $value);
            }

            $out[$kind][$column] = $value;
        }
    }

    // Only what changes: a field the operation gives as it already is
    // leaves the page as it is.
    foreach ($out as $kind => $values) {
        $now = (isset($current[$kind]) && is_array($current[$kind])) ? $current[$kind] : array();

        foreach ($values as $column => $value) {
            if (array_key_exists($column, $now) && ((string) $now[$column] === (string) $value)) {
                unset($out[$kind][$column]);
            }
        }
    }

    return $out;
}

/**
 * A meta tag list as stored (its JSON) with rows set over it by name.
 *
 * @param string $stored pg_meta_tags_encode() text, '' for none
 * @param array  $rows   name, content; an empty content removes the tag
 * @return string the list's JSON, '' for none
 */
function pg_design_ai_details_tags_merge($stored, $rows)
{
    $list = pg_meta_tags_normalize($stored);

    foreach ($rows as $row) {
        $at = -1;

        foreach ($list as $i => $have) {
            if (strtolower($have['name']) === strtolower($row['name'])) {
                $at = $i;
                break;
            }
        }

        if ($row['content'] === '') {
            if ($at >= 0) {
                array_splice($list, $at, 1);
            }
        } elseif ($at >= 0) {
            $list[$at]['content'] = $row['content'];
        } else {
            $list[] = array('name' => $row['name'], 'content' => $row['content']);
        }
    }

    return pg_meta_tags_encode(pg_meta_tags_normalize($list));
}

/**
 * The details a proposal writes, as its card shows them: one entry an
 * operation, its line ("Page details: title, description") and each value.
 *
 * @param mixed $ops a list of operations
 * @return array[] kind, line, values (label, value)
 */
function pg_design_ai_details_present($ops)
{
    $out = array();

    foreach (is_array($ops) ? $ops : array() as $op) {
        if (pg_design_ai_details_kind($op) === '') {
            continue;
        }

        $check = pg_design_ai_details_check($op);

        if (!$check['ok']) {
            continue;
        }

        $labels = array();
        $values = array();

        foreach ($check['fields'] as $key => $value) {
            $label = pg_design_ai_details_label($check['kind'], $key);
            $labels[] = $label;

            if (is_array($value)) {
                $value = implode(', ', array_map(function ($row) {
                    return $row['name'] . ($row['content'] === '' ? ' ×' : ' = ' . $row['content']);
                }, $value));
            } elseif (pg_design_ai_details_fields($check['kind'])[$key][1] === 'flag') {
                $value = $value ? lang('on') : lang('off');
            }

            $values[] = array('label' => $label, 'value' => mb_substr((string) $value, 0, 160));
        }

        $line = ($check['kind'] === 'design')
            ? lang(array('string' => 'Design details: {var:1}', 'vars' => array(implode(', ', $labels))))
            : lang(array('string' => 'Page details: {var:1}', 'vars' => array(implode(', ', $labels))));

        $out[] = array('kind' => $check['kind'], 'line' => $line, 'values' => $values);
    }

    return $out;
}

/**
 * Which kinds of details a list of operations carries.
 *
 * @param mixed $ops
 * @return array page => bool, design => bool
 */
function pg_design_ai_details_kinds($ops)
{
    $out = array('page' => false, 'design' => false);

    foreach (is_array($ops) ? $ops : array() as $op) {
        $kind = pg_design_ai_details_kind($op);

        if ($kind !== '') {
            $out[$kind] = true;
        }
    }

    return $out;
}

/**
 * Why a proposal's details may not be kept, or '' when they may: a page's
 * or a design's details belong to a page, never to a shared component, and
 * only a designer (full access) proposes the design's.
 *
 * @param mixed $ops
 * @param bool  $component the proposal is for a shared component
 * @param bool  $full      the person who asked is a designer
 * @return string
 */
function pg_design_ai_details_refusal($ops, $component, $full)
{
    $kinds = pg_design_ai_details_kinds($ops);

    if ($component && ($kinds['page'] || $kinds['design'])) {
        return 'page_details and design_details belong to a page, not to a shared component: give them with a page.';
    }

    if ($kinds['design'] && !$full) {
        return 'design_details: only a designer changes the design\'s details.';
    }

    return '';
}

/**
 * A page's or a design's details as an assistant reads them, by the
 * operation's keys: from the page row (pg_designer_load_pages()) or the
 * design's form values.
 *
 * @param string $kind page or design
 * @param array  $row
 * @return array
 */
function pg_design_ai_details_view($kind, $row)
{
    $out = array();

    foreach (pg_design_ai_details_fields($kind) as $key => $field) {
        list($column, $type) = $field;

        if (!is_array($row) || !array_key_exists($column, $row)) {
            continue;
        }

        if ($type === 'flag') {
            $out[$key] = !empty($row[$column]);
        } elseif ($type === 'tags') {
            $out[$key] = pg_meta_tags_normalize((string) $row[$column]);
        } else {
            $out[$key] = (string) $row[$column];
        }
    }

    return $out;
}
