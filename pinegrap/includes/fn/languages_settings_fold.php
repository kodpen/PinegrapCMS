<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Site Settings > Languages and Translation as folded rows
 * (includes/settings/fold.php): the rows' order, names and icons, and each
 * part's one line of state with its pill. The pg_languages_fold_<part>()
 * lines are pure but for lang(); includes/settings/languages.php reads the
 * facts they take.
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
 * The rows' keys in reading order. A key is its card's id without pgset-.
 *
 * @return string[]
 */
function pg_languages_fold_order()
{
    return array('languages', 'language-redirect', 'translation-engines');
}

/**
 * A row's name, icon and tone.
 *
 * @param string $key one of pg_languages_fold_order()
 * @return array name, icon, tone
 */
function pg_languages_fold_face($key)
{
    switch ($key) {
        case 'languages':
            return array('name' => lang('Site languages'), 'icon' => 'bi-globe', 'tone' => 'pg-tone-blue');
        case 'language-redirect':
            return array('name' => lang('Automatic language redirect'), 'icon' => 'bi-signpost-split', 'tone' => 'pg-tone-teal');
        default:
            return array('name' => lang('Translation engines'), 'icon' => 'bi-translate', 'tone' => 'pg-tone-violet');
    }
}

/**
 * Names joined for a line: "A", "A and B", "A, B and C", "A, B, C and D",
 * and past four "A, B, C and 2 more languages" (or engines). The count has
 * its own words: the shared "{var:1} and {var:2} more" counts people in
 * Turkish ("kişi daha").
 *
 * @param string[] $names
 * @param string   $kind  languages or engines: what the count counts
 * @return string '' for none
 */
function pg_languages_fold_names($names, $kind = 'languages')
{
    $names = array_values(array_filter(array_map('strval', (array) $names), 'strlen'));
    $count = count($names);

    if ($count === 0) {
        return '';
    }

    if ($count === 1) {
        return $names[0];
    }

    // Four names are shown whole, so the count is never "1 more".
    if ($count > 4) {
        $vars = array(implode(', ', array_slice($names, 0, 3)), $count - 3);

        return ($kind === 'engines')
            ? lang(array('string' => '{var:1} and {var:2} more engines', 'vars' => $vars))
            : lang(array('string' => '{var:1} and {var:2} more languages', 'vars' => $vars));
    }

    return lang(array('string' => '{var:1} and {var:2}', 'vars' => array(implode(', ', array_slice($names, 0, -1)), $names[$count - 1])));
}

/**
 * The row of a part whose columns the database upgrade has not added yet.
 *
 * @return array line, pill, attention
 */
function pg_languages_fold_not_ready()
{
    return array('line' => lang('Waits for the database upgrade'), 'pill' => null, 'attention' => true);
}

/**
 * Site languages' line: the source language by name, then the target
 * languages; the pill counts the targets that are not served.
 *
 * @param string $source  the source language's name
 * @param array  $targets list of name, served (bool)
 * @return array line, pill, attention
 */
function pg_languages_fold_languages($source, $targets)
{
    $names = array();
    $off = 0;

    foreach ((array) $targets as $target) {
        $names[] = (string) $target['name'];

        if (empty($target['served'])) {
            $off++;
        }
    }

    if (!$names) {
        return array(
            'line'      => lang(array('string' => 'Only {var:1}: no other language yet', 'vars' => array((string) $source))),
            'pill'      => null,
            'attention' => false,
        );
    }

    return array(
        'line'      => (string) $source . ' · ' . lang(array('string' => 'also in {var:1}', 'vars' => array(pg_languages_fold_names($names)))),
        'pill'      => ($off > 0) ? array(lang(array('string' => '{var:1} not served', 'vars' => array($off))), 'pg-tone-gray') : null,
        'attention' => false,
    );
}

/**
 * Automatic language redirect's line: what decides the language and which
 * pages are redirected; "Off"; on with no served target language it asks
 * for attention, as no visitor is sent anywhere, and so does "The home page
 * only" while the home page is not drawn from a design: only such a page
 * exists in the other languages, so the redirect leaves it where it is
 * (pg_lang_redirect_page()).
 *
 * @param bool   $on            the Send visitors to their language switch
 * @param string $mode          both, language or country
 * @param string $scope         home or all
 * @param int    $served        the served target languages
 * @param bool   $home_designed the home page is drawn from a design
 * @return array line, pill, attention
 */
function pg_languages_fold_redirect($on, $mode, $scope, $served, $home_designed = true)
{
    if (!$on) {
        return array('line' => lang('Off'), 'pill' => null, 'attention' => false);
    }

    if ((int) $served < 1) {
        return array('line' => lang('On, but no language is served'), 'pill' => array(lang('On'), 'pg-tone-amber'), 'attention' => true);
    }

    if (($scope !== 'all') && !$home_designed) {
        return array('line' => lang('On, but the home page is not drawn from a design'), 'pill' => array(lang('On'), 'pg-tone-amber'), 'attention' => true);
    }

    switch ($mode) {
        case 'language':
            $decides = lang('By browser language only');
            break;
        case 'country':
            $decides = lang('By location only');
            break;
        default:
            $decides = lang('By browser language, then location');
    }

    return array(
        'line'      => $decides . ' · ' . (($scope === 'all') ? lang('every page') : lang('the home page only')),
        'pill'      => array(lang('On'), 'pg-tone-teal'),
        'attention' => false,
    );
}

/**
 * Translation engines' line: the engines that are ready by name, then
 * Google Cloud Translation when it is not connected. Google is one choice
 * among several, so its missing key asks for no attention.
 *
 * @param string[] $ready  the ready engines' names, Google among them when connected
 * @param bool     $google Google Cloud Translation is connected
 * @return array line, pill, attention
 */
function pg_languages_fold_engines($ready, $google)
{
    $parts = array();
    $names = pg_languages_fold_names($ready, 'engines');

    if ($names !== '') {
        $parts[] = lang(array('string' => '{var:1} ready', 'vars' => array($names)));
    }

    if (!$google) {
        $parts[] = lang('Google Cloud Translation not connected');
    }

    return array(
        'line'      => $parts ? implode(' · ', $parts) : lang('No engine is ready'),
        'pill'      => null,
        'attention' => false,
    );
}

/**
 * A target language's line in the opened Site languages list: its address,
 * its engine with the fallback, "translated on save" when it is, and the
 * index policy when it is not the default (reviewed texts only).
 *
 * @param string    $prefix   the address prefix, without slashes
 * @param string    $engine   the engine's name
 * @param string    $fallback the fallback engine's name, '' for none
 * @param bool|null $auto     Translate on save; null before its column exists
 * @param string    $policy   reviewed, all or none
 * @return string
 */
function pg_languages_target_line($prefix, $engine, $fallback, $auto, $policy)
{
    $parts = array('/' . trim((string) $prefix, '/') . '/');
    $engine = (string) $engine;
    $fallback = (string) $fallback;

    if ($engine !== '') {
        $parts[] = (($fallback !== '') && ($fallback !== $engine))
            ? lang(array('string' => '{var:1}, then {var:2}', 'vars' => array($engine, $fallback)))
            : $engine;
    }

    if ($auto) {
        $parts[] = lang('translated on save');
    }

    if ($policy === 'all') {
        $parts[] = lang('machine translations too in search engines');
    } elseif ($policy === 'none') {
        $parts[] = lang('not in search engines');
    }

    return implode(' · ', $parts);
}

/**
 * The opened Translation engines row's value rows: one an engine a language
 * can wait for, with its tile, a sentence and whether it can run now. Google
 * Cloud Translation has its own connect row; By hand and CSV import are no
 * engines to wait for.
 *
 * @param array $engines key => label, ready, reason (pg_tr_engines())
 * @return array list of key, name, icon, tone, line, ready
 */
function pg_languages_engine_rows($engines)
{
    $faces = array(
        'chrome'    => array('bi-browser-chrome', 'blue', lang('Runs in your browser from the Translations screen: desktop Chrome 138 or Edge 148 and newer, no key.')),
        'chrome_ai' => array('bi-cpu', 'blue', lang('Runs in your browser from the Translations screen, no key.')),
        'ai'        => array('bi-stars', 'violet', lang('Uses the site\'s model connection, with the style note and the glossary.')),
        'claude'    => array('bi-robot', 'amber', lang('Uses the routine under Site Settings › Assistants and agents, with the style note and the glossary.')),
    );
    $rows = array();

    foreach ($faces as $key => $face) {
        if (!isset($engines[$key])) {
            continue;
        }

        $ready = !empty($engines[$key]['ready']);
        $reason = isset($engines[$key]['reason']) ? (string) $engines[$key]['reason'] : '';

        $rows[] = array(
            'key'   => $key,
            'name'  => (string) $engines[$key]['label'],
            'icon'  => $face[0],
            'tone'  => $face[1],
            'line'  => ($ready || ($reason === '')) ? $face[2] : $reason,
            'ready' => $ready,
        );
    }

    return $rows;
}
