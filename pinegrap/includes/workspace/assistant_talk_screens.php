<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The screens an assistant may name as links: the Workspace's sections
 * (ws_nav_groups()) told in the brief as one short block, the panel screens
 * of the Ctrl+K list (pg_panel_search_screens()) found by find_screen, both
 * under the reader's own gates. A link an answer writes to one of this
 * site's screens is kept only when the reader's list holds its address; a
 * made-up panel address stays text. The link buttons under an answer in the
 * panel's Assistant column also carry the screens it links.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/markdown.php');

// At most this many screens a find_screen answer.
if (!defined('WS_TALK_FIND_SCREENS')) {
    define('WS_TALK_FIND_SCREENS', 8);
}

/**
 * The software folder's full address, ending in /: a link in an answer is
 * opened from a notification or another tab too, so it is never relative.
 *
 * @return string
 */
function ws_talk_screens_base()
{
    // Not set up (a test run, a broken config): no address, so nothing is
    // linked or checked.
    if (!defined('URL_SCHEME') || !defined('HOSTNAME_SETTING') || !defined('PATH') || !defined('SOFTWARE_DIRECTORY')) {
        return '';
    }

    return URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/';
}

/**
 * The Workspace's sections in ws_nav_groups() as screens: the address under
 * the software folder (what follows the folder's path), the label as the
 * main menu draws it (with its short name, for the brief), its name alone
 * (for a button), its English key and icon. Pure but for lang().
 *
 * @param array  $groups ws_nav_groups()
 * @param string $folder the address prefix ws_nav_groups() was given
 * @return array relative address => label, english, icon, keys
 */
function ws_talk_screens_from_nav($groups, $folder)
{
    $out = array();

    foreach (array('top', 'tools', 'more', 'head') as $group) {
        foreach ((array) ($groups[$group] ?? array()) as $item) {
            $url = (string) ($item['url'] ?? '');

            if (($folder !== '') && (strpos($url, $folder) === 0)) {
                $url = substr($url, strlen($folder));
            }

            if (($url === '') || isset($out[$url])) {
                continue;
            }

            $label = (string) ($item['label'] ?? '');
            $short = (string) ($item['short'] ?? '');

            $out[$url] = array(
                'label'   => (($short !== '') && ($short !== $label)) ? $label . ' (' . $short . ')' : $label,
                'name'    => $label,
                'english' => (string) ($item['key'] ?? ''),
                'icon'    => (string) ($item['icon'] ?? 'bi-box-arrow-up-right'),
                'keys'    => array(),
            );
        }
    }

    return $out;
}

/**
 * The panel screens of the Ctrl+K list a viewer with the chip gates $gate
 * opens; a header dialog (a # address) is none. Pure but for lang().
 *
 * @param array[] $screens pg_panel_search_screens()
 * @param array   $gate    pg_panel_search_viewer_gates(); null: every screen
 * @return array relative address => label, english, icon, keys
 */
function ws_talk_screens_from_panel($screens, $gate)
{
    $out = array();

    foreach ((array) $screens as $screen) {
        $url = (string) $screen['url'];

        if ((substr($url, 0, 1) === '#') || (($gate !== null) && empty($gate[$screen['gate']])) || isset($out[$url])) {
            continue;
        }

        $action = pg_panel_search_screen_action($screen, '');
        $out[$url] = array(
            'label'   => (string) $action['label'],
            'name'    => (string) $action['label'],
            'english' => pg_panel_search_screen_label($screen),
            'icon'    => (string) $screen['icon'],
            'keys'    => array_merge(array((string) $screen['group']), (array) $screen['keys']),
        );
    }

    return $out;
}

/**
 * The screens a person may open, read once a request: the Workspace's
 * sections (sections) and the panel screens of the Ctrl+K list (panel),
 * each under their own gates. The panel's are the ones the list offers the
 * same person signed in: a disabled account, or one with no role, has none.
 *
 * @param array $viewer ws_viewer() of the reader
 * @return array sections, panel: relative address => label, english, icon, keys
 */
function ws_talk_screens_of($viewer)
{
    static $cache = array();

    $id = (int) ($viewer['id'] ?? 0);

    if ($id <= 0) {
        return array('sections' => array(), 'panel' => array());
    }

    $key = ws_person_key($id);

    if (isset($cache[$key])) {
        return $cache[$key];
    }

    $folder = OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY . '/';
    $sections = (!empty($viewer['member']) && function_exists('ws_nav_groups')) ? ws_talk_screens_from_nav(ws_nav_groups($viewer), $folder) : array();
    $user = pg_agent_guide_panel_account($id);
    $gate = ($user === null) ? array() : pg_panel_search_viewer_gates($user);

    $cache[$key] = array('sections' => $sections, 'panel' => ws_talk_screens_from_panel(pg_panel_search_screens(), $gate));

    return $cache[$key];
}

/**
 * Every screen address there is, whoever reads: what the link check takes
 * for a screen's address. Pure but for lang().
 *
 * @return array relative address => label
 */
function ws_talk_screens_all()
{
    $flags = array('notes' => true, 'wtables' => true, 'calendar_feed' => true, 'actions' => true, 'messages' => true, 'flows' => true, 'mcp' => true, 'meeting_link' => true, 'memory' => true, 'base' => '');
    $all = function_exists('ws_nav_groups') ? ws_talk_screens_from_nav(ws_nav_groups(array('id' => 0, 'role' => 0, 'settings' => true), $flags), '') : array();
    $all += ws_talk_screens_from_panel(pg_panel_search_screens(), null);
    $out = array();

    foreach ($all as $url => $screen) {
        $out[$url] = $screen['label'];
    }

    return $out;
}

/**
 * The Workspace's sections as the brief's block: one "label: address" a
 * line. Pure.
 *
 * @param array  $sections ws_talk_screens_of()['sections']
 * @param string $base     ws_talk_screens_base()
 * @return string
 */
function ws_talk_screens_text($sections, $base)
{
    $lines = array();

    foreach ((array) $sections as $url => $screen) {
        $lines[] = $screen['label'] . ': ' . $base . $url;
    }

    return implode("\n", $lines);
}

/**
 * What the brief says of the screens a person may open: the rule, the
 * Workspace's sections as a data block, and where the panel screens are
 * found (find_screen; for Claude the guide's panel topic).
 *
 * @param array $asker  ws_ai_viewer()
 * @param bool  $claude
 * @return string[]
 */
function ws_talk_screens_parts($asker, $claude)
{
    $base = ws_talk_screens_base();
    $text = ws_talk_screens_text(ws_talk_screens_of($asker)['sections'], $base);
    $find = $claude
        ? 'The panel screens they may open (Pages, Orders, Visitors and the rest) are listed in the guide\'s panel topic, under ' . $base . '.'
        : 'The panel screens they may open (Pages, Orders, Visitors and the rest) are found with find_screen.';

    $parts = array('A screen you name for the person is written as a Markdown link to its address, [Notes](address): only an address given here or by ' . ($claude ? 'the guide' : 'find_screen') . ', never a made-up one. Never say you do not know the site\'s address. The link only offers the screen; you open nothing.');

    if ($text !== '') {
        $parts[] = 'The Workspace\'s sections this person may open:';
        $parts[] = pg_ai_data_block('screens', $text);
    }

    $parts[] = $find;
    $parts[] = '';

    return $parts;
}

/**
 * Folds a text for matching: lower case, marked Latin letters as their
 * plain ones. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_talk_screens_fold($text)
{
    return mb_strtolower(pg_transliterate_to_ascii((string) $text), 'UTF-8');
}

/**
 * The screens whose label, English name or search words hold the most of
 * the words asked, best first, at most $most. Pure.
 *
 * @param array  $screens relative address => label, english, icon, keys
 * @param string $words
 * @param string $base    ws_talk_screens_base()
 * @param int    $most
 * @return array[] label, address
 */
function ws_talk_screens_find($screens, $words, $base, $most = WS_TALK_FIND_SCREENS)
{
    $asked = array_values(array_filter(preg_split('/[\s,.;:!?()"\']+/u', ws_talk_screens_fold($words)), function ($word) {
        return mb_strlen($word) >= 2;
    }));
    $scored = array();
    $order = 0;

    foreach ((array) $screens as $url => $screen) {
        $hay = ws_talk_screens_fold($screen['label'] . ' ' . $screen['english'] . ' ' . implode(' ', (array) $screen['keys']));
        $score = 0;

        foreach ($asked as $word) {
            if (strpos($hay, $word) !== false) {
                $score++;
            }
        }

        if ($score > 0) {
            $scored[] = array($score, $order, array('label' => $screen['label'], 'address' => $base . $url));
        }

        $order++;
    }

    usort($scored, function ($a, $b) {
        return ($a[0] === $b[0]) ? ($a[1] - $b[1]) : ($b[0] - $a[0]);
    });

    return array_slice(array_map(function ($item) {
        return $item[2];
    }, $scored), 0, $most);
}

/**
 * find_screen as Pinegrap AI calls it: the screens of the person who asked
 * that match the words, the Workspace's sections and the panel's.
 *
 * @param array $asker
 * @param array $args words
 * @return array what the model is told
 */
function ws_talk_find_screen_run($asker, $args)
{
    $words = trim((string) ($args['words'] ?? ''));

    if ($words === '') {
        return array('error' => 'words is empty: write the screen\'s name or what it is for.');
    }

    $screens = ws_talk_screens_of($asker);
    $found = ws_talk_screens_find($screens['sections'] + $screens['panel'], $words, ws_talk_screens_base(), WS_TALK_FIND_SCREENS + 1);

    if (empty($found)) {
        return array('screens' => array(), 'note' => 'No screen this person may open matches. Name no screen with a link; a screen not found is one they cannot open.');
    }

    $more = (count($found) > WS_TALK_FIND_SCREENS) ? array('more' => true) : array();

    return array('screens' => array_slice($found, 0, WS_TALK_FIND_SCREENS)) + $more + array('note' => 'Link a screen as [label](address) with the address exactly as given.');
}

/**
 * find_screen, in the chat API's function format.
 *
 * @param callable $tool ws_ai_tools()'s maker
 * @return array
 */
function ws_talk_find_screen_tool($tool)
{
    return $tool('find_screen', 'Find a screen of the panel or the Workspace the person who asked may open, and its address, to name it as a link in the answer. Only screens they may open are found.', array(
        'words' => array('type' => 'string', 'description' => 'The screen\'s name or what it is for, in any language (orders, notes, page speed).'),
    ), array('words'));
}

/**
 * The links an answer writes to this site's panel, checked against the
 * reader's screens: a link to a screen address they may open stays (a
 * relative one gets the full address); a screen address they may not open,
 * or an address under the software folder whose file is not there (made
 * up), stays text, its label alone; any other address (a record, a file,
 * another site) is left as written. Pure but for $exists.
 *
 * @param string   $text    the answer
 * @param array    $allowed relative address => label: the reader's screens
 * @param array    $all     ws_talk_screens_all()
 * @param string   $base    ws_talk_screens_base()
 * @param callable $exists  function (string $file): bool, the file is in the software folder
 * @return array text, links (relative addresses of the screens linked, in order)
 */
function ws_talk_screen_links_check($text, $allowed, $all, $base, $exists)
{
    $parts = parse_url($base);
    $host = preg_quote((string) ($parts['host'] ?? ''), '#');
    $path = (string) ($parts['path'] ?? '/');
    $links = array();

    // The address under the software folder, or null for another one.
    $relative = function ($url) use ($host, $path) {
        if (preg_match('#^https?://' . $host . '(?::\d+)?' . preg_quote($path, '#') . '(.*)$#i', $url, $match)) {
            return $match[1];
        }

        return (strpos($url, $path) === 0) ? substr($url, strlen($path)) : null;
    };

    // What becomes of one address: keep (with its full address), or text.
    $judge = function ($url) use ($relative, $allowed, $all, $base, $exists, &$links) {
        $rel = $relative($url);

        if ($rel === null) {
            return array('keep', $url);
        }

        if (isset($allowed[$rel])) {
            $links[] = $rel;

            return array('keep', $base . $rel);
        }

        $file = (string) preg_replace('/[?#].*$/s', '', $rel);

        if (isset($all[$rel]) || ($file === '') || !preg_match('/^[A-Za-z0-9_\-\/.]+$/', $file) || (strpos($file, '..') !== false) || !$exists($file)) {
            return array('text', $all[$rel] ?? '');
        }

        return array('keep', ($url === $rel) ? $url : $base . $rel);
    };

    $text = preg_replace_callback('#\[([^\]\n]{1,300}|' . pg_markdown_words_nested() . ')\]\(((?:https?://[^\s()<>"]+)|(?:/[^\s()<>"]*))\)#i', function ($match) use ($judge, $relative) {
        if ((substr($match[2], 0, 1) === '/') && ($relative($match[2]) === null)) {
            return $match[0];
        }

        $verdict = $judge($match[2]);

        return ($verdict[0] === 'keep') ? '[' . $match[1] . '](' . $verdict[1] . ')' : $match[1];
    }, (string) $text);

    // A bare address of this site's panel: a screen they may not open is
    // its name alone, a made-up one its address as plain words.
    $text = preg_replace_callback('#(?<![(\w/])https?://' . $host . '(?::\d+)?' . preg_quote($path, '#') . '[^\s()<>"\]]*#i', function ($match) use ($judge, $relative) {
        $url = rtrim($match[0], '.,;:!?');
        $tail = substr($match[0], strlen($url));
        $verdict = $judge($url);

        if ($verdict[0] === 'keep') {
            return $verdict[1] . $tail;
        }

        return (($verdict[1] !== '') ? $verdict[1] : (string) $relative($url)) . $tail;
    }, $text);

    return array('text' => $text, 'links' => array_values(array_unique($links)));
}

/**
 * An answer's words with the screens they name in bold or in quotes made
 * links, each where it is named first, so the reader can open it and its
 * button follows (ws_talk_screen_link_buttons()). The name is the whole of
 * what is marked. A name of one word ("Orders") is a screen only beside the
 * word screen; one of more words ("Page Speed") is one by itself. Code, a
 * link's own words and a screen the answer links already stay as written.
 * Pure.
 *
 * @param string $text
 * @param array  $screens relative address => label, name, english: the reader's
 * @param string $base    ws_talk_screens_base()
 * @return string
 */
function ws_talk_screens_named($text, $screens, $base)
{
    $text = (string) $text;
    $names = array();

    foreach ((array) $screens as $url => $screen) {
        foreach (array($screen['name'] ?? '', $screen['label'] ?? '', $screen['english'] ?? '') as $name) {
            $name = ws_talk_screens_fold(trim((string) $name));

            if (($name !== '') && !isset($names[$name])) {
                $names[$name] = (string) $url;
            }
        }
    }

    $linked = array();
    $pairs = array('**' => '**', '“' => '”', '"' => '"');
    $word = '(?:screen|ekran|bildschirm|pantalla|[ée]cran)';
    $pattern = '/(?:```|~~~).*?(?:```|~~~|\z)|`[^`\n]*`|\[[^\]\n]{1,300}\]\([^)\n]*\)|(\*\*|“|")([^*“”"\[\]\n]{2,80})(\*\*|”|")/su';
    $out = '';
    $done = 0;

    if (empty($names) || !preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        return $text;
    }

    foreach ($matches as $match) {
        $name = isset($match[2]) ? trim($match[2][0]) : '';
        $url = ($name !== '') ? ($names[ws_talk_screens_fold($name)] ?? null) : null;

        if (($url === null) || ($pairs[$match[1][0]] !== $match[3][0]) || isset($linked[$url]) || (strpos($text, '](' . $base . $url . ')') !== false)) {
            continue;
        }

        $end = $match[0][1] + strlen($match[0][0]);

        if (!preg_match('/\s/u', $name)
            && !preg_match('/^\**[ \t]*' . $word . '/iu', substr($text, $end))
            && !preg_match('/' . $word . '\p{L}*[ \t]*:?[ \t]*\**\z/iu', substr($text, 0, $match[0][1]))) {
            continue;
        }

        $linked[$url] = true;
        $out .= substr($text, $done, $match[0][1] - $done) . $match[1][0] . '[' . $name . '](' . $base . $url . ')' . $match[3][0];
        $done = $end;
    }

    return $out . substr($text, $done);
}

/**
 * An answer's words with its links to this site's screens checked for the
 * person who asked (ws_talk_screen_links_check()), and the screens it names
 * without a link linked (ws_talk_screens_named()). Words that hold no
 * address under the software folder and mark no name are given back
 * untouched, with nothing read.
 *
 * @param int    $user_id the person who asked
 * @param string $text
 * @return string
 */
function ws_talk_screen_links_keep($user_id, $text)
{
    $base = ws_talk_screens_base();
    $path = (string) (parse_url($base, PHP_URL_PATH) ?: '/');

    if (($base === '') || ($path === '/') || !function_exists('ws_ai_viewer')
        || ((strpos((string) $text, $path) === false) && !preg_match('/\*\*|[“"]/u', (string) $text))) {
        return (string) $text;
    }

    $viewer = ws_ai_viewer((int) $user_id);
    $screens = $viewer ? ws_talk_screens_of($viewer) : array('sections' => array(), 'panel' => array());

    $mine = $screens['sections'] + $screens['panel'];

    $checked = ws_talk_screen_links_check($text, $mine, ws_talk_screens_all(), $base, function ($file) {
        return is_file(PG_FUNCTIONS_DIR . '/' . $file);
    });

    return ws_talk_screens_named($checked['text'], $mine, $base);
}

/**
 * The link buttons of the screens an answer links that the reader may
 * open, each once: what ws_talk_link_buttons() adds after the reports.
 * Pure.
 *
 * @param string $body    the answer's words
 * @param array  $screens relative address => label, name, icon: the reader's
 * @param string $base    ws_talk_screens_base()
 * @param string $open    the panel's address the buttons open, ending in /
 * @return array[] text, url, icon
 */
function ws_talk_screen_link_buttons($body, $screens, $base, $open)
{
    $checked = ws_talk_screen_links_check($body, array_map(function ($screen) {
        return $screen['label'];
    }, (array) $screens), array(), $base, function () {
        return true;
    });
    $out = array();

    foreach ($checked['links'] as $rel) {
        $out[] = array('text' => (string) ($screens[$rel]['name'] ?? $screens[$rel]['label']), 'url' => $open . $rel, 'icon' => ((string) $screens[$rel]['icon'] !== '') ? (string) $screens[$rel]['icon'] : 'bi-box-arrow-up-right');
    }

    return $out;
}
