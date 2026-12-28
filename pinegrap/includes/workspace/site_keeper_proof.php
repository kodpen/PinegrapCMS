<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what a run of the Site keeper may claim: nothing it did not
 * read in that run. A change names only records the run opened, a link leads
 * to an address of the site any visitor opens or to a source the run read,
 * an amount stands in what the run was told, and what comes from the web
 * carries its address. A change that does not hold is refused; a sentence of
 * the report that does not hold becomes "Not verified". Each refusal is a
 * line of the run (why "unread").
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');

/** From how many characters a text written after a read of the web is an article. */
define('WS_KEEPER_ARTICLE_CHARS', 500);

// ----------------------------------------------------------------------------
// Figures and addresses in a text
// ----------------------------------------------------------------------------

/**
 * A number as one key however it is written: 1.250,00 and 1,250 and 1250.
 * One separator with three digits after it is a thousands one, unless the
 * number begins with 0. Pure.
 *
 * @param string $number
 * @return string
 */
function ws_keeper_figure_key($number)
{
    $number = (string) preg_replace('/[^0-9.,]/u', '', (string) $number);
    $last = max((int) strrpos($number, '.'), (int) strrpos($number, ','));
    $decimals = '';

    if ($last > 0) {
        $mixed = (strpos($number, '.') !== false) && (strpos($number, ',') !== false);
        $once = (substr_count($number, $number[$last]) === 1);
        $after = strlen($number) - $last - 1;

        if ($once && ($mixed || ($after !== 3) || ($number[0] === '0'))) {
            $decimals = rtrim(substr($number, $last + 1), '0');
            $number = substr($number, 0, $last);
        }
    }

    $whole = ltrim((string) preg_replace('/[^0-9]/', '', $number), '0');

    return (($whole === '') ? '0' : $whole) . (($decimals !== '') ? '.' . $decimals : '');
}

/**
 * The figures of a text: dates and times under a key of their own, numbers
 * under ws_keeper_figure_key(), and whether a sign, a code or a percentage
 * makes one an amount. Digits inside a word (3D, A4) are no figure. Pure.
 *
 * @param string $text
 * @return array[] text, key, amount
 */
function ws_keeper_figures_in($text)
{
    $out = array();
    $text = (string) preg_replace('/<[@#][a-z_]+:\d+>/', ' ', (string) $text);
    $take = function ($pattern, $key) use (&$text, &$out) {
        $text = (string) preg_replace_callback($pattern, function ($found) use ($key, &$out) {
            $out[] = array('text' => $found[0], 'key' => $key($found), 'amount' => false);

            return ' ';
        }, $text);
    };

    $take('/(?<!\d)(\d{4})-(\d{2})-(\d{2})(?!\d)/', function ($m) {
        return 'd' . $m[1] . $m[2] . $m[3];
    });
    $take('/(?<!\d)(\d{1,2})[.\/](\d{1,2})[.\/](\d{4})(?!\d)/', function ($m) {
        return 'd' . $m[3] . sprintf('%02d%02d', $m[2], $m[1]);
    });
    $take('/(?<!\d)(\d{1,2}):(\d{2})(?::\d{2})?(?!\d)/', function ($m) {
        return 't' . sprintf('%02d%02d', $m[1], $m[2]);
    });

    $sign = '(?:[₺$€£¥%]|(?<!\p{L})(?:TL|TRY|USD|EUR|GBP|lira|euro|dolar|dollars?|percent|yüzde)(?!\p{Ll}))';
    preg_match_all('/(' . $sign . '[\h]?)?(?<![\p{L}\p{N}])(\d+(?:[.,\x{00A0}\x{202F}]\d+)*)([\h]?(?:[₺$€£¥%]|(?:TL|TRY|USD|EUR|GBP|lira|euro|dolar|dollars?|percent)))?(?!\p{N})(\p{L})?/ui', $text, $found, PREG_SET_ORDER);

    foreach ($found as $one) {
        $amount = ($one[1] !== '') || (($one[3] ?? '') !== '');

        if ($amount || (($one[4] ?? '') === '')) {
            $out[] = array('text' => trim($one[1] . $one[2] . ($one[3] ?? '')), 'key' => ws_keeper_figure_key($one[2]), 'amount' => $amount);
        }
    }

    return $out;
}

/**
 * The keys a text's figures are known by once it was read; a date also by
 * its parts (p), as a report may write its month as a word. Pure.
 *
 * @param string $text
 * @return array key => 1
 */
function ws_keeper_figure_keys($text)
{
    $keys = array();

    foreach (ws_keeper_figures_in($text) as $one) {
        $keys['k' . $one['key']] = 1;

        if ($one['key'][0] === 'd') {
            $keys += array('p' . (int) substr($one['key'], 1, 4) => 1, 'p' . (int) substr($one['key'], 5, 2) => 1, 'p' . (int) substr($one['key'], 7, 2) => 1);
        }
    }

    return $keys;
}

/**
 * Is a text one value (an amount, a date, a number with its unit) and no
 * sentence? A sentence a visitor wrote is not taken for a figure of the site.
 * Pure.
 *
 * @param string $text
 * @return bool
 */
function ws_keeper_value_like($text)
{
    return (mb_strlen((string) $text) <= 40) && (preg_match_all('/\p{L}/u', (string) $text) <= 4);
}

/**
 * The addresses in a text: of links and pictures in HTML and Markdown, and
 * those written out, mail addresses among them. Pure.
 *
 * @param string $text
 * @return string[]
 */
function ws_keeper_links_in($text)
{
    $text = (string) $text;
    preg_match_all('/\b(?:href|src|action|poster)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i', $text, $html, PREG_SET_ORDER);
    preg_match_all('/\]\(\s*<?([^)\s>]+)/', $text, $marked);
    preg_match_all('~(?<![\w/])(?:https?:)?//[^\s<>"\'()\[\]]+~iu', $text, $written);
    preg_match_all('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $text, $mails);
    $out = array_merge($marked[1], $written[0], $mails[0]);

    foreach ($html as $one) {
        $out[] = (string) end($one);
    }

    return array_values(array_unique(array_filter(array_map(function ($link) {
        return rtrim(html_entity_decode(trim((string) $link), ENT_QUOTES, 'UTF-8'), '.,;:!?');
    }, $out), 'strlen')));
}

/** An address as it is compared: no scheme, no www, no closing slash. Pure. */
function ws_keeper_link_key($link)
{
    return mb_strtolower(rtrim((string) preg_replace('~^(?:mailto:|tel:|(?:https?:)?//(?:www\.)?)~i', '', trim((string) $link)), '/'));
}

// ----------------------------------------------------------------------------
// What a run was told
// ----------------------------------------------------------------------------

/**
 * Adds a text to what a run was told: every figure and address of a text the
 * site or its team wrote, of any other only what is a value by itself. Pure.
 *
 * @param array  $told figures, links, numbers (of the opened records),
 *                     names, own (record => its text's figures and links),
 *                     web (figures), sources (address => page | found)
 * @param string $text
 * @param bool   $whole
 * @return array
 */
function ws_keeper_told_add($told, $text, $whole)
{
    $told = (array) $told + array('figures' => array(), 'links' => array(), 'numbers' => array(), 'names' => array(), 'own' => array(), 'web' => array(), 'sources' => array());

    if ($whole || ws_keeper_value_like($text)) {
        $told['figures'] = array_slice($told['figures'] + ws_keeper_figure_keys($text), 0, WS_KEEPER_TOLD_MAX, true);
    }

    if ($whole) {
        $told['links'] = array_slice($told['links'] + array_fill_keys(array_map('ws_keeper_link_key', ws_keeper_links_in($text)), 1), 0, WS_KEEPER_TOLD_MAX, true);
    }

    return $told;
}

/**
 * Adds a tool's answer to what a run was told. Pure but for the list of what
 * only the team writes (outside_words.php).
 *
 * @param array    $told
 * @param string   $name
 * @param array    $args
 * @param array    $result
 * @param string[] $opened kind:id
 * @return array
 */
function ws_keeper_told_by($told, $name, $args, $result, $opened)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_reading.php');
    $told = ws_keeper_told_add($told, '', false);

    if ($name === 'read_outside_source') {
        $data = (string) ($result['data'] ?? '');

        if ($data !== '') {
            $told['web'] = array_slice($told['web'] + ws_keeper_figure_keys($data), 0, WS_KEEPER_TOLD_MAX, true);
            // The page read is a source. So is what a search tool found, where
            // its address is a value or a line of its own: one inside a
            // sentence is that text's word.
            $page = ws_keeper_links_in((string) ($result['source'] ?? ''));
            preg_match_all('~(?:^|"\s*:\s*")\s*(?:[\p{L}]{1,12}:\s*)?(https?://[^\s"<>]+)\s*(?=$|"\s*[,}\]])~mu', $page ? '' : $data, $found);
            $told['sources'] = array_slice($told['sources'] + array_fill_keys(array_map('ws_keeper_link_key', $page ?: $found[1]), $page ? 'page' : 'found'), 0, WS_KEEPER_TOLD_MAX, true);
        }

        return $told;
    }

    // What the run itself wrote is no reading.
    if (!in_array($name, array('read_record', 'search_records', 'read_page'), true) && (ws_assist_reading_of($name) === null)) {
        return $told;
    }

    $inside = !ws_outside_words_tool($name, $args);
    $texts = array();
    array_walk_recursive($result, function ($value) use (&$told, &$texts, $inside) {
        if (is_scalar($value) && !is_bool($value) && ((string) $value !== '')) {
            $told = ws_keeper_told_add($told, (string) $value, $inside);
            $texts[] = (string) $value;
        }
    });

    foreach ($opened as $record) {
        $type = explode(':', $record)[0];
        $told['numbers'][$type]['k' . substr($record, strlen($type) + 1)] = 1;

        if (($name === 'read_record') && is_string($result['name'] ?? null)) {
            // The site writes a record's own number after a # (Order #100234).
            preg_match_all('/#(\d+)(?!\d)/', $result['name'], $own);
            $told['numbers'][$type] += (ws_keeper_value_like($result['name']) ? ws_keeper_figure_keys($result['name']) : array()) + ws_keeper_figure_keys(implode(' ', $own[1]));
            $told['names'][$record] = $result['name'];
        }

        if (count($opened) === 1) {
            $text = implode("\n", $texts);
            $told['own'][$record] = array('figures' => array_slice(ws_keeper_figure_keys($text), 0, 200, true),
                'links' => array_slice(array_fill_keys(array_map('ws_keeper_link_key', ws_keeper_links_in($text)), 1), 0, 200, true));
        }
    }

    return $told;
}

// ----------------------------------------------------------------------------
// The site's addresses
// ----------------------------------------------------------------------------

/**
 * Does any visitor open this address of the site? A page of a folder open to
 * everybody, a file, a short link that answers; after a page's name a
 * product, a group or a record that is on the site.
 *
 * @param string $item  the path below the site (pg_link_parse())
 * @param string $query
 * @param int    $depth a short link leads on once
 * @return bool
 */
function ws_keeper_address_open($item, $query = '', $depth = 0)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_answer.php');
    $name = pg_link_split_language($item, pg_tr_prefix_map())['item'];

    if ($name === '') {
        return true;
    }

    $target = pg_short_link_address_target($name);

    if (!$target) {
        $link = ($depth > 0) ? null : db_item("SELECT short_links.*, page.page_name, files.name AS file_name FROM short_links
            LEFT JOIN page ON short_links.page_id = page.page_id LEFT JOIN files ON short_links.file_id = files.id
            WHERE short_links.name = '" . e($name) . "' LIMIT 1");

        if (!is_array($link) || (pg_link_short_link_answers($link, time()) !== 'exact')) {
            return false;
        }

        $to = (string) ((((string) $link['destination_type'] === 'file') ? $link['file_name'] : $link['page_name']) ?? '');

        return ($to === '') || ws_keeper_address_open($to, '', 1);
    }

    parse_str((string) $query, $asked);
    $code = is_string($asked['r'] ?? null) ? $asked['r'] : '';

    // A form page asks a visitor for nothing before it shows its form, and a
    // record page shows its record.
    if (!$target['open'] && (($target['access'] !== 'public') || ($target['script'] !== 'page') || !ws_keeper_page_shows($name, $target['item'] || ($code !== '')))) {
        return false;
    }

    if ($code !== '') {
        return (int) db_value("SELECT COUNT(*) FROM forms WHERE reference_code = '" . e($code) . "' AND complete = '1'") > 0;
    }

    if (!$target['item']) {
        return true;
    }

    $slug = e(trim((string) substr($name, strpos($name, '/') + 1), '/'));

    return ((int) db_value("SELECT COUNT(*) FROM forms WHERE address_name = '" . $slug . "' AND complete = '1'") > 0)
        || ((int) db_value("SELECT COUNT(*) FROM products WHERE address_name = '" . $slug . "' AND enabled = '1'") > 0)
        || ((int) db_value("SELECT COUNT(*) FROM product_groups WHERE address_name = '" . $slug . "' AND enabled = '1'") > 0);
}

/**
 * Is a page of a public folder one that opens for everybody though its kind
 * is left to its own script: a form, or a record page asked for a record?
 *
 * @param string $name
 * @param bool   $record a record is named
 * @return bool
 */
function ws_keeper_page_shows($name, $record)
{
    $page = db_item("SELECT page.page_type, folder.folder_archived FROM page LEFT JOIN folder ON page.page_folder = folder.folder_id
        WHERE page.page_name IN ('" . e($name) . "', '" . e((string) strtok($name, '/')) . "') LIMIT 1");

    return is_array($page) && ((string) $page['folder_archived'] !== '1')
        && (((string) $page['page_type'] === 'custom form') || ($record && ((string) $page['page_type'] === 'form item view')));
}

/**
 * Is a link one the keeper may write: an address of the site any visitor
 * opens, or one it read in this run?
 *
 * @param string $link
 * @param array  $told ws_keeper_told_add()
 * @param array  $own  addresses of the changed record's own text
 * @return bool
 */
function ws_keeper_link_stands($link, $told, $own = array())
{
    $site = pg_link_resolve_env();
    // A run has no request: the site's own host is the one of its settings.
    $site['host'] = defined('HOSTNAME_SETTING') ? (string) HOSTNAME_SETTING : $site['host'];
    $link = str_ireplace(array('{path}', '{software_directory}'), array($site['path'], (string) $site['software_directory']), (string) $link);
    $key = ws_keeper_link_key($link);
    $parsed = pg_link_parse($link, $site);

    if ($parsed['result'] === null) {
        return ws_keeper_address_open($parsed['item'], (string) parse_url($link, PHP_URL_QUERY));
    }

    if (in_array($parsed['result']['class'], array('anchor', 'self', 'robots'), true) && (strpos($key, '@') === false)) {
        return true;
    }

    return !in_array($parsed['result']['class'], array('script', 'data', 'backend', 'empty', 'invalid'), true)
        && (isset($told['links'][$key]) || (($told['sources'][$key] ?? '') === 'page') || isset($own[$key]));
}

// ----------------------------------------------------------------------------
// The checks
// ----------------------------------------------------------------------------

/** The fields of a change that hold the numbers of other records. Pure. */
function ws_keeper_record_fields()
{
    return array(
        'product_ids' => 'product', 'group_ids' => 'product_group', 'contact_id' => 'contact', 'order_id' => 'order',
        'task_id' => 'task', 'blocked_by' => 'task', 'file_id' => 'file', 'account_id' => 'erp_account',
    );
}

/**
 * The records a change names and the run did not open: its own, those in its
 * fields, and those written as a tag in its texts. Pure.
 *
 * @param string   $type
 * @param string   $action
 * @param mixed    $id
 * @param array    $fields field => value
 * @param string[] $opened kind:id
 * @param array    $types  ws_change_types()
 * @return string[] kind:id
 */
function ws_keeper_unopened($type, $action, $id, $fields, $opened, $types)
{
    $tag = ((string) $type === 'stock') ? 'product' : (string) ($types[$type]['tag'] ?? '');
    $named = array();

    // A step of a chain may name the record an earlier step makes.
    if (((string) $action !== 'create') && (ws_change_chain_ref($id) === 0)) {
        $named[] = (($tag !== '') ? $tag : $type) . ':' . (int) $id;
    }

    foreach ($fields as $name => $value) {
        $of = ws_keeper_record_fields()[$name] ?? ((($type === 'redirect') && ($name === 'page')) ? 'page' : '');

        foreach (($of === '') ? array() : (is_array($value) ? $value : preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY)) as $one) {
            if (is_scalar($one) && ((int) $one > 0)) {
                $named[] = $of . ':' . (int) $one;
            }
        }
    }

    preg_match_all('/<[@#]([a-z_]+:\d+)>/', ws_keeper_change_texts($fields), $tags);

    return array_values(array_diff(array_unique(array_merge($named, $tags[1])), $opened));
}

/** Every text of a change's values, a line each. Pure. */
function ws_keeper_change_texts($fields)
{
    $texts = array();
    $fields = array_map(function ($value) {
        $read = is_string($value) && preg_match('/^\s*[\[{]/', $value) ? json_decode($value, true) : null;

        return is_array($read) ? $read : $value;
    }, (array) $fields);
    array_walk_recursive($fields, function ($value) use (&$texts) {
        if (is_string($value) && preg_match('/\D/', $value)) {
            $texts[] = $value;
        }
    });

    return implode("\n", $texts);
}

/**
 * A call of a page tool that changes the page's design as the change it is;
 * null for any other. A style holds no amount, only the addresses it loads.
 * Pure.
 *
 * @param string $name
 * @param array  $args
 * @return array|null type, action, id, fields
 */
function ws_keeper_design_change($name, $args)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_design.php');

    if ((ws_assist_design_tool_kinds()[(string) $name] ?? '') !== 'change') {
        return null;
    }

    foreach (array('css', 'style') as $look) {
        if (isset($args[$look])) {
            $args[$look] = implode("\n", ws_keeper_links_in(is_scalar($args[$look]) ? (string) $args[$look] : (string) json_encode($args[$look], JSON_UNESCAPED_SLASHES)));
        }
    }

    return array('type' => 'page_text', 'action' => 'update', 'id' => $args['page_id'] ?? 0, 'fields' => array_diff_key($args, array('page_id' => 1, 'node' => 1)));
}

/** A text without its tags, what stands in their attributes with them. Pure. */
function ws_keeper_plain($text)
{
    return (string) preg_replace('~<(style|script)\b.*?</\1\s*>|</?[a-z!][^>]*>~is', '', (string) $text);
}

/**
 * The part of a text under its last heading "Sources", '' for none. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_keeper_sources_part($text)
{
    preg_match_all('/(?:sources|kaynaklar|kaynakça|quellen|fuentes|fontes|fonti|bronnen|источники|المصادر)/iu', (string) $text, $heads, PREG_OFFSET_CAPTURE);
    $last = end($heads[0]);

    return $last ? substr((string) $text, (int) $last[1]) : '';
}

/**
 * An address a search found that stands in the sources without the words that
 * say so, '' for none. Pure but for lang().
 *
 * @param string $part    ws_keeper_sources_part()
 * @param array  $sources address => page | found
 * @return string
 */
function ws_keeper_found_unsaid($part, $sources)
{
    foreach (preg_split('~\n|<br|</li>|</p>~i', $part) as $line) {
        foreach (ws_keeper_links_in($line) as $link) {
            if ((($sources[ws_keeper_link_key($link)] ?? '') === 'found') && (mb_stripos($line, ws_keeper_found_words()) === false)) {
                return $link;
            }
        }
    }

    return '';
}

/** What stands beside an address the run found and did not open, in the site's own language. */
function ws_keeper_found_words()
{
    return pg_site_lang(function () {
        return lang('found by a search, not checked');
    });
}

/**
 * Why a change does not hold, null when it does.
 *
 * @param array    $job
 * @param array    $told   what the run was told
 * @param string[] $opened kind:id
 * @param array    $change type, action, id, fields
 * @return array|null about (record | link | amount | source | found), what
 */
function ws_keeper_change_unread($job, $told, $opened, $change)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_standing.php');
    $told = ws_keeper_told_add($told, '', false);
    $type = (string) $change['type'];
    $fields = (array) $change['fields'];
    $types = ws_change_types();
    $tag = ((string) ($types[$type]['tag'] ?? '') !== '') ? (string) $types[$type]['tag'] : $type;
    $unopened = ws_keeper_unopened($type, $change['action'], $change['id'], $fields, $opened, $types);

    // The draft this run made itself, and what stands alone, has no reading.
    if ((ws_ai_standing_id($type) !== 0) || (($type === 'page_publish') && ws_assist_pn_own_draft($job, (int) $change['id']))) {
        $unopened = array_values(array_diff($unopened, array($tag . ':' . (int) $change['id'])));
    }

    if ($unopened) {
        return array('about' => 'record', 'what' => $unopened[0]);
    }

    $text = ws_keeper_change_texts($fields);
    // A record's text keeps what stands in it. An answer to a comment is a new
    // text: what the visitor wrote is not the site's to say.
    $own = (($type !== 'comment') ? ($told['own'][$tag . ':' . (int) $change['id']] ?? null) : null) ?: array('figures' => array(), 'links' => array());

    // What was read outside is named under "Sources" and nowhere else.
    $listed = array_map('ws_keeper_link_key', ws_keeper_links_in(ws_keeper_sources_part($text)));
    $sourced = (bool) array_intersect($listed, array_keys($told['sources']));

    foreach (ws_keeper_links_in($text) as $link) {
        $key = ws_keeper_link_key($link);

        if (isset($told['sources'][$key])) {
            if (!in_array($key, $listed, true)) {
                return array('about' => 'source', 'what' => '');
            }
        } elseif (!ws_keeper_link_stands($link, $told, $own['links'])) {
            return array('about' => 'link', 'what' => $link);
        }
    }

    $unsaid = ws_keeper_found_unsaid(ws_keeper_sources_part($text), $told['sources']);

    if ($unsaid !== '') {
        return array('about' => 'found', 'what' => $unsaid);
    }

    $web = false;

    foreach (ws_keeper_figures_in(ws_keeper_plain($text)) as $one) {
        $key = 'k' . $one['key'];

        if (!$one['amount'] || isset($told['figures'][$key]) || isset($own['figures'][$key])) {
            continue;
        }

        if (!isset($told['web'][$key])) {
            return array('about' => 'amount', 'what' => $one['text']);
        }

        $web = true;
    }

    $article = in_array($type, array('page_new', 'page_text', 'record_new', 'form'), true) && (mb_strlen(ws_keeper_plain($text)) >= WS_KEEPER_ARTICLE_CHARS);

    return (($web || ($article && $told['sources'])) && !$sourced) ? array('about' => 'source', 'what' => '') : null;
}

/**
 * The refusal of a change that rests on nothing the run read, with its line
 * in the run's log; '' for any other call (from ws_keeper_call_refused()).
 *
 * @param array  $job
 * @param array  $state
 * @param string $name
 * @param array  $args
 * @return string what the assistant is told
 */
function ws_keeper_unread_refused($job, $state, $name, $args)
{
    $design = ws_keeper_design_change($name, $args);

    if (!$design && ($name !== 'propose_change')) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_change_fields.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_chain.php');
    $changes = $design ? array($design) : (!empty($args['chain']) ? ws_ai_chain_steps($args['chain'])
        : array(array('type' => strtolower(trim((string) ($args['type'] ?? ''))), 'action' => strtolower(trim((string) ($args['action'] ?? 'update'))), 'id' => $args['id'] ?? 0, 'fields' => (array) ws_ai_fields_sent($args))));
    $changes = array_filter($changes, function ($change) {
        return $change['type'] !== '';
    });

    if (!$changes) {
        return '';
    }

    $opened = ws_keeper_run_kept($job['id'] ?? 0)['opened'];

    foreach ($changes as $change) {
        $change += array('id' => 0);
        $unread = ws_keeper_change_unread($job, (array) ($state['keeper_told'] ?? array()), $opened, $change);

        if ($unread) {
            ws_keeper_unread_log($job, $unread, $change['type']);
            $said = array(
                'record' => 'the record <#' . $unread['what'] . '> was not opened. Open it with read_record first, or leave it out.',
                'link'   => 'the address ' . mb_substr($unread['what'], 0, 200) . ' is not on the site for any visitor, nor one you read. Leave it out, or take one from read_site kind site_content.',
                'amount' => 'the amount ' . $unread['what'] . ' stands in nothing you read. Leave it out, or read the record that has it.',
                'source' => 'the text uses what you read on the web without its source. End it with "Sources" and the address you read.',
                'found'  => 'the address ' . mb_substr($unread['what'], 0, 200) . ' was found by a search and not opened. Write beside it, on its line: ' . ws_keeper_found_words() . '.',
            );

            return 'Refused, not read in this run: ' . $said[$unread['about']];
        }
    }

    return '';
}

/**
 * The line of a refusal in the run's log.
 *
 * @param array  $job
 * @param array  $unread about, what
 * @param string $type   the change's kind, '' for a line of the report
 */
function ws_keeper_unread_log($job, $unread, $type)
{
    $record = explode(':', ($unread['about'] === 'record') ? $unread['what'] : '') + array('', 0);

    ws_assist_log((int) $job['id'], 'refused', array('why' => 'unread', 'about' => $unread['about'], 'record_type' => ($record[0] !== '') ? $record[0] : (string) $type,
        'record_id' => (int) $record[1]) + (($unread['about'] === 'link') ? array('what' => mb_substr($unread['what'], 0, 120)) : array()));
}

/**
 * What a sentence of the report claims and the run did not read, null when it
 * holds. A record named by its kind's word and a number has to be an opened
 * one; a small whole number may count what the run did.
 *
 * @param string $said
 * @param array  $told
 * @param array  $kept  ws_keeper_run_kept()
 * @param array  $words word => kind (ws_record_kinds()' prefixes)
 * @return array|null about, what
 */
function ws_keeper_sentence_unread($said, $told, $kept, $words)
{
    preg_match_all('/<[@#]([a-z_]+:\d+)>/', $said, $tags);

    foreach (array_diff($tags[1], $kept['opened']) as $record) {
        return array('about' => 'record', 'what' => $record);
    }

    foreach (ws_keeper_links_in($said) as $link) {
        if (!ws_keeper_link_stands($link, $told)) {
            return array('about' => 'link', 'what' => $link);
        }
    }

    $numbered = '/(?<![\p{L}\p{N}])(\p{L}{3,})\h*(?:no|number|numarası|id)?[.:]?\h*#?\h*(\d+)(?![\p{L}\p{N}]|[.,:]\d)|(?<![\p{L}\p{N}])#?(\d+)\h*(?:numaralı|no\'?lu|nolu)\h+(\p{L}{3,})/ui';
    preg_match_all($numbered, $said, $found, PREG_SET_ORDER);

    foreach ($found as $one) {
        $kind = $words[mb_strtolower((($one[1] ?? '') !== '') ? $one[1] : $one[4])] ?? '';
        $number = (($one[1] ?? '') !== '') ? $one[2] : $one[3];

        if (($kind !== '') && !isset($told['numbers'][$kind]['k' . $number])) {
            return array('about' => 'record', 'what' => $kind . ':' . $number);
        }
    }

    // The names of the records it opened may hold numbers.
    foreach (ws_keeper_figures_in(str_replace(array_values($told['names']), ' ', $said)) as $one) {
        $did = !$one['amount'] && ctype_digit($one['key']) && ((int) $one['key'] <= max($kept['calls'], count($kept['opened'])));
        $number = !$one['amount'] && isset($told['figures']['p' . $one['key']]);

        foreach ($told['numbers'] as $keys) {
            $number = $number || isset($keys['k' . $one['key']]);
        }

        if (!$did && !$number && !isset($told['figures']['k' . $one['key']])) {
            return array('about' => 'amount', 'what' => $one['text']);
        }
    }

    return null;
}

/**
 * The words a run leaves, as they may stand: a sentence that rests on nothing
 * the run read gives way to "Not verified". Judged by what the assistant had
 * been told when it wrote them (from ws_ai_deliver()).
 *
 * @param array  $row  ws_ai_requests as kept: assist_job_id, ai_state
 * @param string $text
 * @return string
 */
function ws_keeper_words_said($row, $text)
{
    // The second check answers by the numbers of the changes it was given.
    if (ws_assist_second_is($row)) {
        return (string) $text;
    }

    $job = ws_assist_job((int) $row['assist_job_id']);
    $state = json_decode((string) ($row['ai_state'] ?? ''), true);
    $told = ws_keeper_told_add((array) ($state['keeper_told'] ?? array()), '', false);
    $kept = ws_keeper_run_kept((int) $row['assist_job_id']);
    $words = array();

    foreach (ws_record_kinds() as $kind => $of) {
        $words += array_fill_keys(array_filter($of['prefixes'], function ($word) {
            return mb_strlen($word) >= 3;
        }), $kind);
    }

    $out = '';
    $last = '';

    foreach (preg_split('/((?<=[.!?…])\s+|\n+)/u', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE) as $at => $part) {
        $unread = (($at % 2) === 0) && (trim($part) !== '') ? ws_keeper_sentence_unread($part, $told, $kept, $words) : null;

        if ($unread) {
            ws_keeper_unread_log($job, $unread, '');
            $part = ($last === 'unread') ? '' : lang('Not verified') . '.';
        }

        $last = (($at % 2) === 0) ? ($unread ? 'unread' : '') : $last;
        $out .= $part;
    }

    return trim($out);
}

/**
 * The lines of a mail at once as they may go: a record that was not opened
 * in the run takes its line with it, and a count that no tool gave becomes
 * the number of lines, one. Names and amounts are the template's own
 * (ws_keeper_report_sentences()): the lines hold codes and numbers alone.
 *
 * @param array $job
 * @param array $state  the conversation
 * @param array $matter duty, saw, did, waits (ws_keeper_tell_now())
 * @return array
 */
function ws_keeper_matter_read($job, $state, $matter)
{
    $opened = ws_keeper_run_kept($job['id'])['opened'];
    $told = ws_keeper_told_add((array) ($state['keeper_told'] ?? array()), '', false);

    foreach (array('saw', 'did', 'waits') as $part) {
        foreach (is_array($matter[$part] ?? null) ? $matter[$part] : array() as $at => $line) {
            $id = is_array($line) && is_scalar($line['id'] ?? null) ? (int) $line['id'] : 0;
            $type = is_array($line) && is_scalar($line['type'] ?? null) ? (string) $line['type'] : '';

            if (($id > 0) && !in_array($type . ':' . $id, $opened, true)) {
                ws_keeper_unread_log($job, array('about' => 'record', 'what' => $type . ':' . $id), '');
                unset($matter[$part][$at]);
            } elseif (is_array($line) && ((int) (is_scalar($line['count'] ?? null) ? $line['count'] : 1) > 1) && !isset($told['figures']['k' . (int) $line['count']])) {
                ws_keeper_unread_log($job, array('about' => 'amount', 'what' => (string) (int) $line['count']), $type);
                $matter[$part][$at]['count'] = 1;
            }
        }
    }

    return $matter;
}

/**
 * Was a run refused so often that it counts as failed?
 *
 * @param int $job_id
 * @return bool
 */
function ws_keeper_refused_many($job_id)
{
    $lines = array_filter(ws_assist_log_lines((string) db_value("SELECT log FROM ws_assist_jobs WHERE id = '" . (int) $job_id . "'")), function ($line) {
        return ((string) $line['kind'] === 'refused') && ((string) ($line['values']['why'] ?? '') === 'unread');
    });

    return count($lines) >= ws_keeper_context_settings(pg_config_text(WS_KEEPER_CONTEXT_ROW))['refusals'];
}
