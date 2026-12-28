<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - the engines: the registry, and what every engine
 * shares - how a text is split into the runs an engine may translate, how its
 * answer is put back together, and how that answer is checked before it is
 * written.
 *
 * An engine only ever writes to the translation table, and what it returns is
 * untrusted input: the tokens and tags the source carried have to come back,
 * the markup is reduced to what a text may hold, and an answer whose length
 * is out of all proportion to the source is marked suspicious.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/context.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/engine_google.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/engine_ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/claude.php');

/**
 * The engines, keyed as site_languages.engine stores them.
 *
 *   kind     server  - runs here, in the request or the scheduled job
 *            browser - runs in the operator's browser (the panel sends texts
 *                      and takes answers back): the Translator API in runs
 *                      of plain text (chrome), or the browser's built-in
 *                      language model, Gemini Nano through the Prompt API,
 *                      one whole text at a time with its context, the
 *                      glossary and the style note (chrome_ai)
 *            queue   - an outside agent (Claude's routine) is told there is
 *                      work and fetches it through the external API
 *            panel   - no engine at all: typed or imported by hand
 *   html     the engine takes inline markup as it is; otherwise texts are
 *            split into plain runs
 *   ready    whether it can run on this site right now
 *   reason   why not, when it cannot
 *   retry    the reason is temporary (a hold after a failed call): a job
 *            waits rather than failing
 *
 * @return array
 */
function pg_tr_engines()
{
    static $engines = null;

    if ($engines !== null) {
        return $engines;
    }

    $google_key = pg_tr_google_key();

    // Only whether each can work is asked here, not the whole module.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/parts.php');
    ws_part('assistant');

    $ai = pg_ai_state_read();
    $claude = pg_tr_claude_state_read();

    $engines = array(
        'manual' => array(
            'label'  => lang('By hand'),
            'kind'   => 'panel',
            'html'   => true,
            'ready'  => true,
            'reason' => '',
        ),
        'google' => array(
            'label'  => lang('Google Cloud Translation'),
            'kind'   => 'server',
            'html'   => true,
            'ready'  => ($google_key !== ''),
            'reason' => ($google_key !== '') ? '' : lang('No Google Cloud API key is stored. Enter one on Google Cloud Translation\'s page of Connections.'),
        ),
        'chrome' => array(
            'label'  => lang('Browser (Chrome Translator API)'),
            'kind'   => 'browser',
            'html'   => false,
            'ready'  => true,
            'reason' => '',
        ),
        'chrome_ai' => array(
            'label'  => lang('Browser AI (Gemini Nano)'),
            'kind'   => 'browser',
            'html'   => true,
            'ready'  => true,
            'reason' => '',
        ),
        'ai' => array(
            'label'  => 'Pinegrap AI',
            'kind'   => 'server',
            'html'   => true,
            'ready'  => $ai['ready'],
            'reason' => $ai['reason'],
            'retry'  => $ai['retry'],
        ),
        'claude' => array(
            'label'  => 'Claude',
            'kind'   => 'queue',
            'html'   => true,
            'ready'  => $claude['ready'],
            'reason' => $claude['reason'],
        ),
        'import' => array(
            'label'  => lang('CSV import'),
            'kind'   => 'panel',
            'html'   => true,
            'ready'  => true,
            'reason' => '',
        ),
    );

    return $engines;
}

/**
 * One engine's entry, or null.
 */
function pg_tr_engine($key)
{
    $engines = pg_tr_engines();

    return isset($engines[$key]) ? $engines[$key] : null;
}

/**
 * The engines a language may be set to: everything but CSV import, which is
 * not an engine. Pinegrap AI and Claude are offered only while the Workspace
 * module, whose connections they use, is switched on.
 *
 * @param mixed $keep true for every engine whatever the Workspace says (what
 *                    a saved value is checked against), or the keys to list
 *                    anyway - the engine a language is set to now, so a
 *                    select never shows another one than the stored value
 * @return array key => label
 */
function pg_tr_engine_options($keep = array())
{
    $options = array();
    $workspace = defined('WORKSPACE_ENABLED') && WORKSPACE_ENABLED;

    foreach (pg_tr_engines() as $key => $engine) {
        if ($key === 'import') {
            continue;
        }

        if (in_array($key, array('ai', 'claude'), true) && !$workspace && ($keep !== true) && !in_array($key, (array) $keep, true)) {
            continue;
        }

        $options[$key] = $engine['label'];
    }

    return $options;
}

/**
 * Where a browser shows the state of its on-device translation models. These
 * are browser pages: a web page cannot open them with a link, so the screens
 * print them to be copied into the address bar.
 *
 * @return array of array(label, address, what it shows)
 */
function pg_tr_browser_pages()
{
    return array(
        array('Chrome', 'chrome://on-device-translation-internals', lang('The language packs: installed, or install one by hand.')),
        array('Chrome', 'chrome://components', lang('The TranslateKit component the packs run on: "Check for update" when it shows 0.0.0.0.')),
        array('Edge', 'edge://components', lang('The TranslateKit component the packs run on: "Check for update" when it shows 0.0.0.0.')),
    );
}

/**
 * The browser pages as a small list with a copy button each, for the
 * Translations screen and the settings card.
 *
 * @return string HTML
 */
function pg_tr_browser_pages_html()
{
    $rows = '';

    foreach (pg_tr_browser_pages() as $page) {
        $rows .= '<div class="d-flex align-items-center gap-3 mt-1 flex-wrap">'
            . '<span class="badge badge-subtle theme-secondary fw-normal">' . h($page[0]) . '</span>'
            . '<code class="user-select-all">' . h($page[1]) . '</code>'
            . '<button type="button" class="btn btn-sm btn-text theme-secondary btn-icon py-0 pg-tr-copy" data-copy="' . h($page[1]) . '" title="' . h(lang('Copy')) . '" aria-label="' . h(lang('Copy')) . '"><i class="bi bi-clipboard" aria-hidden="true"></i></button>'
            . '<span class="fg-secondary">' . h($page[2]) . '</span>'
            . '</div>';
    }

    // The status sits in the list itself, so it is heard inside the
    // settings window too. The listener is bound once per page, also when
    // the list arrives over Ajax.
    return '<div class="small mt-3">' . h(lang('Copy the address into the browser\'s address bar; browsers do not open these pages from a link.')) . $rows
        . '<span class="visually-hidden" role="status" aria-live="polite" data-copied="' . h(lang('Copied')) . '" data-refused="' . h(lang('The browser did not let the text be copied. Select it and copy it from here.')) . '"></span>'
        . '<script>
        (function () {
            if (window.pgTrCopyBound) {
                return;
            }
            window.pgTrCopyBound = true;
            document.addEventListener("click", function (event) {
                var button = event.target.closest ? event.target.closest(".pg-tr-copy") : null;
                if (!button) {
                    return;
                }
                var list = button.parentNode.parentNode;
                var code = button.parentNode.querySelector("code");
                var status = list.querySelector("[role=\'status\']");
                var icon = button.querySelector("i");
                var done = function () {
                    icon.className = "bi bi-clipboard-check";
                    status.textContent = status.getAttribute("data-copied");
                    setTimeout(function () {
                        icon.className = "bi bi-clipboard";
                        status.textContent = "";
                    }, 1500);
                };
                // Without the clipboard API, or when the write is refused,
                // select the address and copy it the old way; when that fails
                // too, leave it selected and say so.
                var fallback = function () {
                    var copied = false;
                    window.getSelection().selectAllChildren(code);
                    try { copied = document.execCommand("copy"); } catch (e) {}
                    if (copied) {
                        done();
                    } else {
                        status.textContent = status.getAttribute("data-refused");
                    }
                };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(button.getAttribute("data-copy")).then(done, fallback);
                    return;
                }
                fallback();
            });
        })();
        </script></div>';
}

/* ---------------------------------------------------------------------------
   Runs: what an engine may translate, what it must leave alone
   --------------------------------------------------------------------------- */

/**
 * The patterns of the fixed parts of a text, for a /u pattern: a field the
 * renderer or an e-mail fills in, with its format (^^date^^%%d.m.Y%%), and a
 * placeholder of the language file. A form's owner names its fields, so a
 * name may hold spaces and letters of any script (^^Full Name^^). In a text
 * with a field, the marks of a block drawn only while the field has a value
 * ("[[Dear ^^name^^||Hello]]") are fixed too: with one of them lost, the
 * e-mail would print the rest.
 *
 * @param string $text
 * @return array of pattern fragments
 */
function pg_tr_token_patterns($text)
{
    $patterns = array(
        '\^\^[^\^\r\n<>]+\^\^(?:%%[^%]*%%)?',
        '\{(?i:[a-z_]+)(?::[0-9]+)?(?:\|(?i:[a-z]))?\}',
    );

    if (preg_match('/\[\[.*?\^\^.*?\]\]/s', (string) $text)) {
        array_push($patterns, '\[\[', '\]\]', '\|\|');
    }

    return $patterns;
}

/**
 * The fixed parts of a text (pg_tr_token_patterns()), in order.
 */
function pg_tr_tokens_of($text)
{
    preg_match_all('/' . implode('|', pg_tr_token_patterns($text)) . '/u', (string) $text, $matches);

    return $matches[0] ?? array();
}

/**
 * The patterns that match glossary terms an engine must leave as written,
 * as whole words; a term the glossary spells with capitals is matched as
 * spelled, the others in any case. For a /u pattern with the / delimiter.
 *
 * Inline texts are stored as HTML, so the term's &, < and > also match their
 * entities and each space also matches a no-break space (&nbsp;, &#160; or
 * the character): "Ben & Jerry" is found in "Ben &amp; Jerry".
 *
 * @param array $keep_terms array of term, or of array(term, case_sensitive)
 * @return array of pattern fragments
 */
function pg_tr_keep_patterns($keep_terms)
{
    $patterns = array();

    foreach ((array) $keep_terms as $keep) {
        $term = is_array($keep) ? (string) $keep[0] : (string) $keep;
        $case_sensitive = is_array($keep) && !empty($keep[1]);

        if ($term === '') {
            continue;
        }

        $quoted = '';

        foreach (preg_split('/([&<> ])/', $term, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $part) {
            if ($part === '&') {
                $quoted .= '(?:&|&amp;|&#0*38;)';
            } elseif ($part === '<') {
                $quoted .= '(?:<|&lt;|&#0*60;)';
            } elseif ($part === '>') {
                $quoted .= '(?:>|&gt;|&#0*62;)';
            } elseif ($part === ' ') {
                $quoted .= '(?: |&nbsp;|&#0*160;|\x{00A0})';
            } else {
                $quoted .= preg_quote($part, '/');
            }
        }

        $patterns[] = '(?<![\p{L}\p{N}])' . ($case_sensitive ? $quoted : '(?i:' . $quoted . ')') . '(?![\p{L}\p{N}])';
    }

    return $patterns;
}

/**
 * A text split into pieces: the runs of words an engine translates and the
 * fixed pieces (tags, tokens) that are put back around its answers.
 *
 * An inline text is split at every tag, a plain text at its line breaks; both
 * at their tokens. A
 * run of whitespace alone is a fixed piece.
 *
 * @param string $text   normalised text
 * @param string $format text | inline
 * @return array of array('type' => 'run'|'fixed', 'text' => string)
 */
function pg_tr_runs_split($text, $format = 'text', $keep_terms = array())
{
    $fixed = pg_tr_token_patterns($text);

    if ($format === 'inline') {
        array_unshift($fixed, '<[^>]+>');
    } else {
        // The lines of a plain text (an e-mail's body) stay its lines.
        $fixed[] = '\n+';
    }

    // Glossary terms that are never translated are fixed pieces too.
    $fixed = array_merge($fixed, pg_tr_keep_patterns($keep_terms));

    $alternation = '(' . implode('|', $fixed) . ')';
    $pattern = '/' . $alternation . '/u';

    $parts = preg_split($pattern, (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
    $pieces = array();

    foreach ($parts as $part) {
        // A tag, a token, a kept term, whitespace, or a piece without a letter
        // in it (a dash, an ampersand, a number) is nothing an engine should
        // be asked.
        $is_fixed = preg_match('/^' . $alternation . '$/u', $part) || (trim($part) === '') || !preg_match('/\p{L}/u', $part);

        if ($is_fixed) {
            $pieces[] = array('type' => 'fixed', 'text' => $part);
            continue;
        }

        // Leading and trailing spaces stay fixed, so an engine that trims
        // does not glue two words together across a tag.
        $lead = (preg_match('/^\s+/', $part, $m)) ? $m[0] : '';
        $trail = (preg_match('/\s+$/', $part, $m)) ? $m[0] : '';
        $core = trim($part);

        if ($lead !== '') {
            $pieces[] = array('type' => 'fixed', 'text' => $lead);
        }

        // An inline run is HTML text: entities are resolved for the engine
        // and escaped again when the answer is joined.
        $pieces[] = array('type' => 'run', 'text' => ($format === 'inline') ? html_entity_decode($core, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $core);

        if ($trail !== '') {
            $pieces[] = array('type' => 'fixed', 'text' => $trail);
        }
    }

    return $pieces;
}

/**
 * The runs alone, in order, for an engine that takes plain text.
 *
 * @return array index => text
 */
function pg_tr_runs_only($pieces)
{
    $runs = array();

    foreach ($pieces as $piece) {
        if ($piece['type'] === 'run') {
            $runs[] = $piece['text'];
        }
    }

    return $runs;
}

/**
 * The pieces joined back with the engine's answers in place of the runs.
 *
 * @param array  $pieces   from pg_tr_runs_split()
 * @param array  $answers  index => translated run, same count and order
 * @param string $format
 * @return string|false false when the answers do not fit the runs
 */
function pg_tr_runs_join($pieces, $answers, $format = 'text')
{
    $answers = array_values((array) $answers);
    $expected = count(pg_tr_runs_only($pieces));

    if (count($answers) !== $expected) {
        return false;
    }

    $out = '';
    $i = 0;

    foreach ($pieces as $piece) {
        if ($piece['type'] === 'fixed') {
            $out .= $piece['text'];
            continue;
        }

        $answer = trim((string) $answers[$i++]);

        if ($answer === '') {
            return false;
        }

        $out .= ($format === 'inline') ? pg_tr_text_escape($answer) : $answer;
    }

    return $out;
}

/**
 * Does a text show nothing: no character but spaces of any script and
 * invisible ones (\p{Z}, \p{C}, the Hangul fillers, the braille blank), once its tags are left out and its
 * entities read? PHP's trim() knows ASCII spaces only, so an ideographic or
 * no-break space, `&nbsp;`, a zero-width space, a BOM, a word joiner or a
 * direction mark passed as text. Pure.
 *
 * @param string $text
 * @return bool
 */
function pg_tr_text_blank($text)
{
    $shown = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    // The Hangul fillers (U+115F, U+1160, U+3164, U+FFA0) and the braille
    // blank (U+2800) are letters or symbols to Unicode but draw nothing.
    $left = preg_replace('/[\p{Z}\p{C}\s\x{115F}\x{1160}\x{3164}\x{FFA0}\x{2800}]+/u', '', $shown);

    // Not UTF-8: only the ASCII spaces are known.
    return ($left === null) ? (trim($shown) === '') : ($left === '');
}

/**
 * Whether a translation's length is out of proportion to its source: shorter
 * than a fifth of it or longer than five times, tags left out. A source of
 * three characters or fewer tells nothing. Pure.
 *
 * @param string $source
 * @param string $translated
 * @return bool
 */
function pg_tr_result_length_off($source, $translated)
{
    $source_length = max(1, mb_strlen(trim(strip_tags((string) $source))));
    $ratio = mb_strlen(trim(strip_tags((string) $translated))) / $source_length;

    return ($source_length > 3) && (($ratio < 0.2) || ($ratio > 5));
}

/**
 * Whether an engine's answer may be written: the tokens of the source are all
 * there, the same number of times, and nothing came back empty (or showing
 * nothing where the source shows words, pg_tr_text_blank()). Also whether
 * it is worth a second look: a length out of proportion (shorter than a fifth
 * or longer than five times the source).
 *
 * @param string $source     normalised source
 * @param string $translated sanitised answer
 * @param string $format
 * @param array  $keep_terms the language's terms kept as written (pg_tr_keep_terms())
 * @return array('ok' => bool, 'suspicious' => bool, 'error' => string)
 */
function pg_tr_result_check($source, $translated, $format = 'text', $keep_terms = array())
{
    $translated = (string) $translated;

    if ((trim($translated) === '') || (pg_tr_text_blank($translated) && !pg_tr_text_blank((string) $source))) {
        return array('ok' => false, 'suspicious' => false, 'error' => 'empty');
    }

    $source_tokens = pg_tr_tokens_of($source);
    $result_tokens = pg_tr_tokens_of($translated);
    sort($source_tokens);
    sort($result_tokens);

    if ($source_tokens !== $result_tokens) {
        return array('ok' => false, 'suspicious' => false, 'error' => 'placeholders');
    }

    if ($format === 'inline') {
        // The same tags, the same number of times, in any order.
        preg_match_all('/<\/?([a-z][a-z0-9]*)\b/i', $source, $s);
        preg_match_all('/<\/?([a-z][a-z0-9]*)\b/i', $translated, $t);
        $s = array_map('strtolower', $s[1]);
        $t = array_map('strtolower', $t[1]);
        sort($s);
        sort($t);

        if ($s !== $t) {
            return array('ok' => false, 'suspicious' => false, 'error' => 'markup');
        }
    }

    $suspicious = pg_tr_result_length_off($source, $translated);

    // An answer that is the source word for word is written - "Blog" is
    // "Blog" in most languages, and refusing it would send it again on every
    // run - but marked for a look, unless nothing in it was there to
    // translate (a brand name the glossary keeps).
    if ((mb_strtolower(trim($translated)) === mb_strtolower(trim($source))) && pg_tr_runs_only(pg_tr_runs_split($source, $format, $keep_terms))) {
        $suspicious = true;
    }

    return array('ok' => true, 'suspicious' => $suspicious, 'error' => '');
}

/**
 * A text's words as they are compared: lower case, without tags and signs.
 * A script written without spaces (Chinese, Japanese) gives its characters.
 * Beside them two measures that hold across scripts: 'length' counts such a
 * character for the two or three letters it stands for, 'words' two of them
 * for a word, and ten letters at most (Thai writes its words together).
 * Pure.
 *
 * @param string $text
 * @return array('tokens' => string[], 'length' => int, 'words' => float)
 */
function pg_tr_text_measure($text)
{
    $shown = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $shown = trim((string) preg_replace('/\s+/u', ' ', $shown));
    $han = (int) preg_match_all('/\p{Han}/u', $shown);
    $kana = (int) preg_match_all('/[\p{Hiragana}\p{Katakana}]/u', $shown);
    $hangul = (int) preg_match_all('/\p{Hangul}/u', $shown);

    preg_match_all('/[\p{Han}\p{Hiragana}\p{Katakana}]|(?:(?![\p{Han}\p{Hiragana}\p{Katakana}])[\p{L}\p{M}\p{N}])+/u', mb_strtolower($shown, 'UTF-8'), $found);

    $tokens = isset($found[0]) ? $found[0] : array();
    $length = max(1, mb_strlen($shown) + (2 * $han) + $kana + $hangul);

    return array(
        'tokens' => $tokens,
        'length' => $length,
        'words'  => max(count($tokens) - (($han + $kana) / 2), $length / 10),
    );
}

/**
 * Whether two measured texts say the same in nearly the same words: four
 * words in five are in both. Pure.
 *
 * @param array $a pg_tr_text_measure()
 * @param array $b
 * @return bool
 */
function pg_tr_texts_alike($a, $b)
{
    if (!$a['tokens'] || !$b['tokens']) {
        return false;
    }

    $left = array_count_values($b['tokens']);
    $common = 0;

    foreach ($a['tokens'] as $token) {
        if (!empty($left[$token])) {
            $left[$token]--;
            $common++;
        }
    }

    return (2 * $common) >= (0.8 * (count($a['tokens']) + count($b['tokens'])));
}

/**
 * Whether an answer is really the translation of the text before or after
 * the one that was asked for. Two signs tell it:
 *
 * - it has the words of the neighbour's own translation, and it is out of
 *   measure for its source or too long for two texts to share by chance. Two
 *   short labels may share one ("Adınız" and "Gönderen adınız" are both
 *   "Your name"), so few words are no sign;
 * - it is twice as long as its source, or shorter than two fifths of it, and
 *   has the length of the neighbour instead. The neighbour need not be
 *   translated for this one.
 *
 * An abbreviation is written out in translation, so its length alone is no
 * sign.
 * Pure.
 *
 * @param array  $item    of pg_tr_package_items() (text, beside)
 * @param string $answer
 * @param array  $answers string_id => answers newer than the stored ones
 * @return bool
 */
function pg_tr_answer_is_beside($item, $answer, $answers = array())
{
    $own = pg_tr_text_measure($item['text']);
    $got = pg_tr_text_measure($answer);
    $shown = trim(html_entity_decode(strip_tags((string) $item['text']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

    if (!$own['tokens'] || !$got['tokens'] || pg_tr_texts_alike($own, $got)) {
        return false;
    }

    $abbreviation = (bool) preg_match('/^(?=.*\p{Lu})[\p{Lu}\p{N}.&\/-]{1,6}$/u', $shown);

    $ratio = $got['length'] / $own['length'];

    foreach ((isset($item['beside']) ? (array) $item['beside'] : array()) as $near) {
        $source = pg_tr_text_measure($near['text']);

        // The same words stand twice on the page: one translation is right.
        if (!$source['tokens'] || pg_tr_texts_alike($own, $source)) {
            continue;
        }

        $near_ratio = $got['length'] / $source['length'];
        $near_id = (string) $near['string_id'];
        $translation = isset($answers[$near_id]) ? (string) $answers[$near_id] : (string) $near['translation'];

        if (($translation !== '') && pg_tr_texts_alike($got, pg_tr_text_measure($translation))) {
            $off = (max($ratio, 1 / $ratio) >= 1.8) || (($got['words'] / max(1, $own['words'])) >= 2);

            if ($off && (max($got['words'], $own['words']) >= 4)) {
                return true;
            }

            // Of about one length: the neighbour may hold this text's
            // translation, which its own length then tells.
            if (($got['words'] >= 6) && (max($near_ratio, 1 / $near_ratio) < 1.5 * max($ratio, 1 / $ratio))) {
                return true;
            }
        }

        $fits = !$abbreviation && ($near_ratio >= 0.6) && ($near_ratio <= 1.7);

        if ($fits && ($ratio >= 2) && ($got['words'] >= 4) && ($source['length'] >= 2 * $own['length'])) {
            return true;
        }

        if ($fits && ($ratio <= 0.4) && ($own['words'] >= 4) && ($own['length'] >= 2 * $source['length'])) {
            return true;
        }
    }

    return false;
}

/**
 * Judges one engine answer for a string without writing it: sanitised for
 * its format, its tags and tokens in place.
 *
 * @param array  $string     translation_strings row
 * @param string $language
 * @param string $translated raw answer (joined text, or the engine's HTML)
 * @return array('ok' => bool, 'error' => string, 'suspicious' => bool, 'clean' => string)
 */
function pg_tr_result_judge($string, $language, $translated)
{
    $format = $string['format'];
    $clean = pg_tr_sanitize_incoming($translated, $format);
    $check = pg_tr_result_check($string['source_text'], $clean, $format, pg_tr_keep_terms($language));

    if (!$check['ok']) {
        return array('ok' => false, 'error' => $check['error'], 'suspicious' => false, 'clean' => '');
    }

    return array('ok' => true, 'error' => '', 'suspicious' => (bool) $check['suspicious'], 'clean' => $clean);
}

/**
 * Writes one engine answer for a string, after sanitising and checking it.
 *
 * @param array  $string     translation_strings row
 * @param string $language
 * @param string $translated raw answer (joined text, or the engine's HTML)
 * @param string $engine
 * @param int    $user_id
 * @param bool   $doubtful   marked suspicious whatever its length says: the
 *                           answer looks like the neighbour's (pg_tr_answer_is_beside())
 * @return array('ok' => bool, 'error' => string, 'suspicious' => bool)
 */
function pg_tr_accept_result($string, $language, $translated, $engine, $user_id = 0, $doubtful = false)
{
    $judged = pg_tr_result_judge($string, $language, $translated);

    if (!$judged['ok']) {
        return array('ok' => false, 'error' => $judged['error'], 'suspicious' => false);
    }

    $suspicious = $judged['suspicious'] || $doubtful;

    pg_tr_save_translation((int) $string['id'], $language, $judged['clean'], $engine, 'machine', $user_id, $suspicious ? 1 : 0);

    return array('ok' => true, 'error' => '', 'suspicious' => $suspicious);
}
