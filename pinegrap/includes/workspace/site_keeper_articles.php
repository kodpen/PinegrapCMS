<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the Site keeper keeps to when it writes for the site: the
 * site's voice, read by each run whose duty writes what visitors or customers
 * read; links that lead to content a visitor finds, in the article's own
 * language; and no second article on a subject the site already has. What is
 * there comes from the site's own list of its content
 * (includes/fn/site_content.php).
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

// ----------------------------------------------------------------------------
// The voice
// ----------------------------------------------------------------------------

/**
 * How the site speaks and what it never writes or promises: its Content
 * rules. The one reader of it for the keeper, its second check and its screen.
 *
 * @return string '' while the site has written none
 */
function ws_keeper_voice()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');

    return ws_content_rules();
}

/**
 * The voice as the keeper's screen shows it: its first lines, whether there is
 * more, and the setting it is written in.
 *
 * @param string $voice ws_keeper_voice()
 * @param int    $most  lines shown
 * @return array lines (string[]), more (bool), url
 */
function ws_keeper_voice_shown($voice, $most = 3)
{
    $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $voice)), 'strlen'));

    return array(
        'lines' => array_map(function ($line) {
            return (mb_strlen($line) > 160) ? rtrim(mb_substr($line, 0, 160)) . '…' : $line;
        }, array_slice($lines, 0, $most)),
        'more'  => count($lines) > $most,
        'url'   => 'settings_workspace_assistants.php#pgset-ws-content-rules',
    );
}

/**
 * Does a duty write what visitors or customers read? Pure.
 *
 * @param array|null $duty ws_keeper_job_duty()
 * @return bool
 */
function ws_keeper_duty_writes($duty)
{
    foreach (is_array($duty) ? (array) ($duty['areas'] ?? array()) : array() as $area => $level) {
        if (in_array($level, array('propose', 'apply'), true) && !in_array($area, array('redirects', 'review_dates', 'workspace'), true)) {
            return true;
        }
    }

    return false;
}

/**
 * The voice as a run is told it, none where the duty writes nothing. Pure.
 *
 * @param array|null $duty
 * @param string     $voice ws_keeper_voice()
 * @return string[]
 */
function ws_keeper_voice_lines($duty, $voice)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/content_rules.php');

    return ws_keeper_duty_writes($duty) ? ws_content_rules_lines($voice, 'job') : array();
}

// ----------------------------------------------------------------------------
// No second article
// ----------------------------------------------------------------------------

/**
 * The new article a call writes: the collection it goes to (0 for a page) and
 * its texts; null for a call that writes none. Pure.
 *
 * @param string $name
 * @param array  $args
 * @return array|null home, values
 */
function ws_keeper_article_new($name, $args)
{
    $list = function ($value) {
        $value = is_string($value) ? json_decode($value, true) : $value;

        return is_array($value) ? $value : array();
    };

    if ($name === 'propose_page') {
        $title = is_scalar($args['title'] ?? null) ? trim((string) $args['title']) : '';
        $words = implode(' ', array_filter($list($args['words'] ?? null), 'is_string'));

        return ($title === '') ? null : array('home' => 0, 'values' => array('title' => $title, 'text' => $words));
    }

    if (($name === 'propose_change') && (($args['action'] ?? '') === 'create')) {
        $args = array('type' => $args['type'] ?? '') + $list($args['fields'] ?? null);
    } elseif ($name !== 'propose_record') {
        return null;
    }

    $values = $list($args['answers'] ?? null);

    return ((($args['type'] ?? '') === 'record_new') && $values) ? array('home' => is_scalar($args['form'] ?? null) ? (int) $args['form'] : 0, 'values' => $values) : null;
}

/**
 * The refusal of a new article on a subject the site already has, with its
 * line in the run's log; '' for any other call.
 *
 * @param array  $job
 * @param string $name
 * @param array  $args
 * @return string what the assistant is told
 */
function ws_keeper_twin_refused($job, $name, $args)
{
    $new = ws_keeper_article_new($name, $args);

    if (!$new) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_content_look.php');
    $there = ws_content_look_home($new['home'], $new['values']);

    if (!$there) {
        return '';
    }

    ws_assist_log((int) $job['id'], 'refused', array('why' => 'twin', 'what' => mb_substr((string) $there[0]['url'], 0, 200)));

    return 'Not written: the site already has an article on this subject. Read it and renew it where it needs it, or choose another subject. It is ' . ws_keeper_twin_named($job, (string) $there[0]['url']) . '.';
}

/**
 * An article of the site as the refusal names it: by its address, which holds
 * the words of its title. A run that may still write by itself is given one of
 * another hand by its number (ws_keeper_posts_given()).
 *
 * @param array  $job
 * @param string $url
 * @return string
 */
function ws_keeper_twin_named($job, $url)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_site_text.php');

    if (!ws_keeper_run_clean($job)) {
        return 'at ' . $url;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_whose_words.php');
    $item = (string) parse_url($url, PHP_URL_PATH);
    $row = ws_keeper_content_at((strpos($item, PATH) === 0) ? (string) substr($item, strlen(PATH)) : $item, (string) parse_url($url, PHP_URL_QUERY));
    $form = (int) ($row['form'] ?? 0);
    $page = (int) ($row['page'] ?? 0);

    // One found nowhere is not named: whose it is cannot be told.
    if (($form <= 0) && ($page <= 0)) {
        return 'one whose address was left out';
    }

    if (($form > 0) ? ws_keeper_texts_foreign(array($form)) : ws_keeper_words_foreign('page', array($page))) {
        return ($form > 0) ? '<#form:' . $form . '>' : '<#page:' . $page . '>';
    }

    return 'at ' . $url;
}

// ----------------------------------------------------------------------------
// Links between articles
// ----------------------------------------------------------------------------

/**
 * Why an article may not link to an address of the site: 'unlisted' for one
 * that is no content a visitor finds, 'language' for content in another
 * language than the article's, '' where it may. Pure but for $at.
 *
 * @param string   $link
 * @param string   $language the article's (pg_site_content_language())
 * @param callable $at       ws_keeper_content_at()
 * @return string
 */
function ws_keeper_article_link($link, $language, $at)
{
    $there = $at($link);

    if (!$there) {
        return 'unlisted';
    }

    $known = array('tr', 'en');

    return (in_array($language, $known, true) && in_array($there['language'], $known, true) && ($there['language'] !== $language)) ? 'language' : '';
}

/**
 * The addresses of the content list a link may mean, the nearer first: a post
 * named by its code in the query, then the page alone, which answers for
 * every other query. A record page without its record is in no list. Pure.
 *
 * @param string $name  the path below the site
 * @param string $query
 * @return string[]
 */
function ws_keeper_content_addresses($name, $query)
{
    parse_str(str_replace('&amp;', '&', (string) $query), $asked);
    $code = is_string($asked['r'] ?? null) ? trim($asked['r']) : '';

    return ($code !== '') ? array($name . '?r=' . rawurlencode($code), $name) : array($name);
}

/**
 * What stands at an address of the site, as its content list has it; a
 * product, a group and a file have no language. Null for an address that is
 * not in the list.
 *
 * @param string $item  the path below the site (pg_link_parse())
 * @param string $query the address's query, which may name a record
 * @return array|null language (null for none), title; form and page of a row of the list
 */
function ws_keeper_content_at($item, $query = '')
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_content.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/short_link_answer.php');
    $languages = pg_tr_prefix_map();
    $split = pg_link_split_language($item, $languages);
    $name = (string) $split['item'];

    if ($name === '') {
        return array('language' => null, 'title' => '');
    }

    $folders = pg_site_content_folders();
    $found = null;

    foreach (ws_keeper_content_addresses($name, $query) as $address) {
        $found = $found ?? pg_site_content_at($folders, $address, false, 700);
    }

    if ($found) {
        $row = pg_site_content_present($found);

        // The site gives its translation under the language's own address.
        return array('language' => ((string) $split['language'] !== '') ? (string) $languages[$split['language']] : (string) $row['language'], 'title' => (string) $row['title'],
            'form' => (int) ($found['form'] ?? 0), 'page' => (int) ($found['page_id'] ?? 0));
    }

    $target = pg_short_link_address_target($name);

    if ($target && ($target['script'] === 'file')) {
        return array('language' => null, 'title' => '');
    }

    $slug = (strpos($name, '/') !== false) ? e(trim((string) substr($name, strpos($name, '/') + 1), '/')) : '';

    return (($slug !== '') && (((int) db_value("SELECT COUNT(*) FROM products WHERE address_name = '" . $slug . "' AND enabled = '1'") > 0)
        || ((int) db_value("SELECT COUNT(*) FROM product_groups WHERE address_name = '" . $slug . "' AND enabled = '1'") > 0))) ? array('language' => null, 'title' => '') : null;
}
