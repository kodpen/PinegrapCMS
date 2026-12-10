<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The lines of Compare on the Waiting Content Changes screen
 * (content_changes.php): one change's kind, what the site shows and what is
 * proposed.
 *
 * A value is shown as its words, tags stripped. When the words of both sides
 * are the same but their HTML is not (a link's address or target, bold or
 * italic, an inline picture, a styled span), the stripped words would hide
 * the change: such a line shows the HTML of both sides as code instead.
 * When the words and the tags both changed, the HTML is shown under the
 * words, and words that differ only past the cut are printed whole: two
 * values that differ never print the same. Every value is escaped; nothing
 * reaches the page raw.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// pg_content_proposals_local_picture() decides which pictures get a small image.
require_once(PG_FUNCTIONS_DIR . '/includes/fn/content_proposals.php');

// The most characters of a value's words a line prints.
define('PG_CONTENT_PROPOSALS_COMPARE_WIDTH', 600);

/**
 * A value's words as Compare reads them: a script's or a style's text
 * dropped (it is no word of the page), tags stripped, a line break or a
 * block tag read as a space so the words beside it stay apart, runs of
 * spaces read as one (as the page shows them), entities read as the
 * characters they stand for (the line escapes them again), trimmed; an
 * array or object as JSON.
 *
 * @param mixed $value
 * @return string
 */
function pg_content_proposals_compare_words($value)
{
    if (is_scalar($value) || ($value === null)) {
        $text = preg_replace('~<(script|style)\b[^>]*>.*?(?:</\1\s*>|$)~is', ' ', (string) $value) ?? (string) $value;
        $text = preg_replace('~<(?:br|hr|/?(?:p|div|li|ul|ol|dl|dt|dd|h[1-6]|table|thead|tbody|tfoot|tr|td|th|caption|blockquote|pre|section|article|aside|header|footer|nav|figure|figcaption|address))\b[^>]*>~i', ' ', (string) $text);
        $text = preg_replace('~[ \t\r\n\f]+~', ' ', strip_tags((string) $text));

        return trim(html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    return (string) json_encode($value, JSON_UNESCAPED_UNICODE);
}

/**
 * A value's tags with their attributes, in order: two values whose lists
 * differ have other links, formatting or styles.
 *
 * @param string $value
 * @return string[]
 */
function pg_content_proposals_compare_tags($value)
{
    return preg_match_all('~<[^>]*>~', (string) $value, $found) ? $found[0] : array();
}

/**
 * How a line shows its change: 'markup' when the words are the same and the
 * HTML is not (the HTML alone), 'both' when the words and the tags changed
 * (the words, and the HTML under them), 'plain' otherwise (the words).
 *
 * @param mixed $was
 * @param mixed $now
 * @return string
 */
function pg_content_proposals_compare_kind($was, $now)
{
    if (!(is_scalar($was) || ($was === null)) || !(is_scalar($now) || ($now === null))
        || (trim((string) $was) === trim((string) $now))) {
        return 'plain';
    }

    if (pg_content_proposals_compare_words($was) === pg_content_proposals_compare_words($now)) {
        return 'markup';
    }

    return (pg_content_proposals_compare_tags($was) !== pg_content_proposals_compare_tags($now)) ? 'both' : 'plain';
}

/**
 * The width the words of a line are cut at: PG_CONTENT_PROPOSALS_COMPARE_WIDTH,
 * or 0 (whole) when the cut would print two different values the same.
 *
 * @param mixed $was
 * @param mixed $now
 * @return int
 */
function pg_content_proposals_compare_width($was, $now)
{
    $a = pg_content_proposals_compare_words($was);
    $b = pg_content_proposals_compare_words($now);
    $cut = function ($text) {
        return mb_strimwidth($text, 0, PG_CONTENT_PROPOSALS_COMPARE_WIDTH, '…');
    };

    return (($a !== $b) && ($cut($a) === $cut($b))) ? 0 : PG_CONTENT_PROPOSALS_COMPARE_WIDTH;
}

/**
 * One side of a line as HTML. $kind 'markup' prints the value's HTML alone,
 * 'both' its words and its HTML under them; the HTML is escaped, in a code
 * block, whole. $width cuts the words (0: whole). A picture of the site's
 * own files gets its small image above the address.
 *
 * @param mixed  $value
 * @param bool   $picture
 * @param string $kind
 * @param int    $width
 * @return string
 */
function pg_content_proposals_compare_value($value, $picture = false, $kind = 'plain', $width = PG_CONTENT_PROPOSALS_COMPARE_WIDTH)
{
    $raw = ($kind !== 'plain') ? trim((string) $value) : '';
    $code = ($raw !== '') ? '<code class="d-block bg-1 border rounded p-2 small font-monospace text-break">' . h($raw) . '</code>' : '';

    if (($kind === 'markup') && ($code !== '')) {
        return $code;
    }

    $text = pg_content_proposals_compare_words($value);

    if ($text === '') {
        return '<span class="pg-text-meta">' . h(lang('(empty)')) . '</span>' . $code;
    }

    $thumb = ($picture && pg_content_proposals_local_picture($text))
        ? '<img src="' . h($text) . '" alt="" height="64" loading="lazy" class="d-block mb-1 rounded">' : '';
    $words = ($width > 0) ? mb_strimwidth($text, 0, $width, '…') : $text;

    return $thumb . '<span class="text-break' . (($code !== '') ? ' d-block mb-1' : '') . '">' . h($words) . '</span>' . $code;
}

/**
 * One change of the comparison: its kind, what the site shows, what is
 * proposed; side by side from md up, one under the other on a phone. A
 * change in the markup says so under its kind and shows both sides' HTML,
 * so two values that differ never print the same.
 *
 * @param string $label
 * @param mixed  $was
 * @param mixed  $now
 * @param bool   $picture
 * @return string
 */
function pg_content_proposals_compare_line($label, $was, $now, $picture = false)
{
    $kind = $picture ? 'plain' : pg_content_proposals_compare_kind($was, $now);
    $width = pg_content_proposals_compare_width($was, $now);
    $notes = array(
        'markup' => lang('Only the markup changed: links, formatting or styles.'),
        'both'   => lang('The markup changed too: links, formatting or styles.'),
    );

    return '<div class="row g-2 py-2 border-top">'
        . '<div class="col-12 md:col-2 pg-text-2"><strong>' . h($label) . '</strong>'
        . (isset($notes[$kind]) ? '<div class="pg-text-meta">' . h($notes[$kind]) . '</div>' : '')
        . '</div>'
        . '<div class="col-12 md:col-5"><div class="pg-text-meta">' . h(lang('On the site')) . '</div>' . pg_content_proposals_compare_value($was, $picture, $kind, $width) . '</div>'
        . '<div class="col-12 md:col-5"><div class="pg-text-meta">' . h(lang('Proposed')) . '</div>' . pg_content_proposals_compare_value($now, $picture, $kind, $width) . '</div>'
        . '</div>';
}

/**
 * A page setting's name on a Compare line, as the page settings panel of the
 * Page Design Studio names it; a key the list does not know stays as it is.
 *
 * @param string $key a key of pg_content_proposals_field_keys()
 * @return string
 */
function pg_content_proposals_compare_field_label($key)
{
    $labels = array(
        'page_title'                   => 'Page Title',
        'page_meta_description'        => 'Meta Description',
        'page_search'                  => 'Include in site search',
        'page_search_keywords'         => 'Search Keywords',
        'page_sitemap'                 => 'Include in the site map',
        'page_noindex'                 => 'Close to Search Engines (noindex)',
        'page_nofollow'                => 'Do Not Follow Links on This Page (nofollow)',
        'page_noarchive'               => 'Do Not Keep a Cached Copy (noarchive)',
        'page_max_snippet'             => 'Snippet Length (max-snippet)',
        'page_canonical_url'           => 'Canonical Address',
        'page_custom_jsonld'           => 'Structured Data',
        'page_meta_tags'               => 'Meta Tags',
        'pg_comments'                  => 'Comments',
        'pg_comments_label'            => 'Comment title',
        'pg_comments_allow_new'        => 'New Comment',
        'pg_comments_rating'           => 'Scoring',
        'pg_comments_auto_publish'     => 'Publish at once',
        'pg_comments_show_date'        => 'Show the date',
        'pg_comments_login'            => 'Signed-in visitors only',
        'pg_comments_email_page'       => 'E-mail page',
        'pg_comments_email_subject'    => 'E-mail subject',
        'pg_comments_notify_email'     => 'Notify the staff',
        'pg_comments_attachments'      => 'File attachments',
        'pg_comments_select_name'      => 'Members choose their name',
        'pg_comments_message'          => 'Intro message',
        'pg_comments_closed_message'   => 'Closed message',
        'pg_comments_watchers_managed' => 'Sender manages watchers',
    );

    return isset($labels[$key]) ? lang($labels[$key]) : (string) $key;
}

/**
 * A page setting's value as a Compare line shows it: a switch as On or Off
 * (the editor sends true or false, the page keeps '1' or '0'), the comments'
 * e-mail page by its name (a page deleted since by its number), any other
 * setting as it is.
 *
 * @param string $key
 * @param mixed  $value
 * @param array  $names page id => page name (pg_content_proposals_compare_page_ids())
 * @return mixed
 */
function pg_content_proposals_compare_field_shown($key, $value, $names = array())
{
    if ((string) $key === 'pg_comments_email_page') {
        $id = is_scalar($value) ? (int) $value : 0;

        if ($id <= 0) {
            return lang('— No e-mail —');
        }

        return isset($names[$id]) ? (string) $names[$id] : '#' . $id;
    }

    $switches = array(
        'page_search', 'page_sitemap', 'page_noindex', 'page_nofollow', 'page_noarchive',
        'pg_comments', 'pg_comments_allow_new', 'pg_comments_rating', 'pg_comments_auto_publish',
        'pg_comments_show_date', 'pg_comments_login', 'pg_comments_attachments',
        'pg_comments_select_name', 'pg_comments_watchers_managed',
    );

    if (!in_array((string) $key, $switches, true) || !(is_scalar($value) || ($value === null))) {
        return $value;
    }

    return (pg_content_proposals_field_value($value) === '1') ? lang('On') : lang('Off');
}

/**
 * The page ids a change's operations name as the comments' e-mail page, on
 * either side, for the names Compare shows them by.
 *
 * @param mixed $ops the decoded operations
 * @return int[]
 */
function pg_content_proposals_compare_page_ids($ops)
{
    $ids = array();

    foreach (is_array($ops) ? $ops : array() as $op) {
        if (!is_array($op) || (($op['op'] ?? '') !== 'fields')) {
            continue;
        }

        foreach (array('was', 'fields') as $side) {
            $value = $op[$side]['pg_comments_email_page'] ?? null;

            if (is_scalar($value) && ((int) $value > 0)) {
                $ids[] = (int) $value;
            }
        }
    }

    sort($ids);

    return array_values(array_unique($ids));
}

/**
 * The number of lines Compare shows for a change's operations: one for each
 * page setting of a 'fields' operation, one for every other operation.
 *
 * @param mixed $ops the decoded operations
 * @return int
 */
function pg_content_proposals_compare_count($ops)
{
    $count = 0;

    foreach (is_array($ops) ? $ops : array() as $op) {
        $count += (is_array($op) && (($op['op'] ?? '') === 'fields')) ? count((array) ($op['fields'] ?? array())) : 1;
    }

    return $count;
}

/**
 * "1 change" or "{n} changes".
 *
 * @param int $count
 * @return string
 */
function pg_content_proposals_compare_count_text($count)
{
    return ((int) $count === 1) ? lang('1 change') : lang(array('string' => '{var:1} changes', 'vars' => array((int) $count)));
}

/**
 * A person's name on the list; an account deleted since (the join finds no
 * row) reads "Former user" instead of nothing.
 *
 * @param mixed $name
 * @return string
 */
function pg_content_proposals_compare_person($name)
{
    return ((string) $name !== '') ? (string) $name : lang('Former user');
}
