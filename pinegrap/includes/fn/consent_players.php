<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Video players of known services (YouTube, Vimeo) under the cookie notice
 * (includes/fn/consent.php): with "Hold video players until consent" on, a
 * player waits until the visitor allows its category. Its frame keeps its
 * place and shows a box of the software's own that names the service and has
 * a button that plays this one video; nothing is asked of the service before.
 *
 * Also the walk over a page's tags that every hold uses: what a browser
 * reads as text or does not run (a comment, a script's own text, a template)
 * is not touched.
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
 * The config_text row of the switch: '1' on, missing off. A new site gets it
 * with its first day's steps (pg_install_players_wait_write()).
 *
 * @return string
 */
function pg_consent_players_setting_name()
{
    return 'cookie_consent_players';
}

/**
 * Whether known players wait on this site: the switch, while the notice is on.
 *
 * @return bool
 */
function pg_consent_players_on()
{
    return pg_consent_enabled() && function_exists('pg_config_text') && (pg_config_text(pg_consent_players_setting_name()) === '1');
}

/**
 * The services whose players are known, with the category their own cookies
 * put them in: YouTube's tell viewers apart for advertising
 * (VISITOR_INFO1_LIVE, YSC, DoubleClick); Vimeo's vuid measures views.
 *
 * @return array key => name, category, hosts (a host's subdomains count)
 */
function pg_consent_player_services()
{
    return array(
        'youtube' => array('name' => 'YouTube', 'category' => 'marketing', 'hosts' => array('youtube.com', 'youtube-nocookie.com')),
        'vimeo' => array('name' => 'Vimeo', 'category' => 'analytics', 'hosts' => array('vimeo.com')),
    );
}

/**
 * The known service an address belongs to. Pure.
 *
 * @param string $url
 * @return string a key of pg_consent_player_services(), '' for none
 */
function pg_consent_player_service($url)
{
    if (!preg_match('~^\s*(?:https?:)?//(?:[^/?#@]*@)?([^/?#:]+)~i', (string) $url, $match)) {
        return '';
    }

    foreach (pg_consent_player_services() as $key => $service) {
        foreach ($service['hosts'] as $host) {
            if (preg_match('/(?:^|\.)' . preg_quote($host, '/') . '\.?$/i', $match[1])) {
                return $key;
            }
        }
    }

    return '';
}

/**
 * The query of a player's address. Pure.
 *
 * @param string $url
 * @return array
 */
function pg_consent_player_query($url)
{
    $query = array();
    parse_str((string) parse_url(trim((string) $url), PHP_URL_QUERY), $query);

    return $query;
}

/**
 * Whether a player only moves behind the page's text: Vimeo's background=1,
 * or one that starts by itself, muted and without controls. It has nothing
 * to press, so it gets no box. Pure.
 *
 * @param string $url
 * @return bool
 */
function pg_consent_player_background($url)
{
    $query = pg_consent_player_query($url);
    $is = function ($name, $value) use ($query) {
        return isset($query[$name]) && ((string) (is_string($query[$name]) ? $query[$name] : '') === $value);
    };

    return $is('background', '1')
        || ($is('autoplay', '1') && ($is('mute', '1') || $is('muted', '1')) && $is('controls', '0'));
}

/**
 * The video's own page at its service, for a visitor whose browser runs no
 * script; the service's front page when the address names no video. Pure.
 *
 * @param string $service key of pg_consent_player_services()
 * @param string $url     the player's address
 * @return string
 */
function pg_consent_player_page($service, $url)
{
    $path = (string) parse_url(trim((string) $url), PHP_URL_PATH);
    $query = pg_consent_player_query($url);

    if ($service === 'vimeo') {
        $hash = (isset($query['h']) && is_string($query['h']) && preg_match('/^[a-z0-9]+$/i', $query['h'])) ? '/' . $query['h'] : '';

        return 'https://vimeo.com/' . (preg_match('~/video/(\d+)~', $path, $match) ? $match[1] . $hash : '');
    }

    if (isset($query['list']) && is_string($query['list']) && ($query['list'] !== '')) {
        return 'https://www.youtube.com/playlist?list=' . rawurlencode($query['list']);
    }

    return 'https://www.youtube.com/' . (preg_match('~/(?:embed|v|shorts|live)/([\w-]+)~', $path, $match) ? 'watch?v=' . $match[1] : '');
}

/**
 * The document a held player's frame shows. It is drawn inside the frame, so
 * it takes the player's size whatever the design does with the frame. The
 * button is shown by pg_consent.js, which answers it; without scripts the
 * link to the video's page stands there instead.
 *
 * @param string $service key of pg_consent_player_services()
 * @param string $url
 * @return string
 */
function pg_consent_player_box($service, $url)
{
    $services = pg_consent_player_services();
    $name = $services[$service]['name'];
    $language = (string) lang(array('info' => true));
    $assets = (defined('OUTPUT_PATH') ? OUTPUT_PATH : '/') . (defined('OUTPUT_SOFTWARE_DIRECTORY') ? OUTPUT_SOFTWARE_DIRECTORY : '') . '/assets';

    return '<!DOCTYPE html><html lang="' . h($language) . '"' . (in_array(strtolower(substr($language, 0, 2)), array('ar', 'fa', 'he', 'ur'), true) ? ' dir="rtl"' : '') . '><head><meta charset="utf-8">'
        . '<title>' . h($name) . '</title>'
        . '<link rel="stylesheet" href="' . $assets . '/css/pg_consent.css?v=' . @filemtime(PG_FUNCTIONS_DIR . '/assets/css/pg_consent.css') . '"></head>'
        . '<body class="pg-cc-player"><p>' . h(($service === 'vimeo') ? lang('This video is loaded from Vimeo.') : lang('This video is loaded from YouTube.')) . '</p>'
        . '<button type="button" hidden>' . h(lang('Play the video')) . '</button>'
        . '<a href="' . h(pg_consent_player_page($service, $url)) . '" target="_blank" rel="noopener noreferrer">' . h(($service === 'vimeo') ? lang('Watch on Vimeo') : lang('Watch on YouTube')) . '</a>'
        . '</body></html>';
}

/**
 * Walks the <script> and <iframe> start tags a browser acts on and puts what
 * $change returns in each one's place. Left as written: comments, a
 * script's own text (a tag in a string, JSON), <style>, <textarea>,
 * <title>, <template> and <noscript>.
 *
 * @param string   $content
 * @param callable $change function ($kind, $tag, $attributes): 'script' or
 *                         'iframe', the start tag, its attributes as written
 * @return string the page as it was when it cannot be read
 */
function pg_consent_walk($content, $change)
{
    $content = (string) $content;
    $text = function ($names) {
        return '<(' . $names . ')(?=[\s\/>])[^>]*+>(?:[^<]++|<(?!\/\g{-1}[\s\/>]))*+';
    };
    $pattern = '~<!--.*?(?:-->|$)'
        . '|(?<template><template(?=[\s/>])[^>]*+>(?:[^<]++|<(?!/?template[\s/>])|(?&template))*+</template)'
        . '|' . str_replace('\/', '/', $text('style|textarea|title|noscript'))
        . '|(?<script><script(?=[\s/>])(?<script_attributes>[^>]*+)>)(?:[^<]++|<(?!/script[\s/>]))*+'
        . '|(?<iframe>' . substr(pg_consent_player_pattern(), 1, -2) . ')~is';

    $walked = preg_replace_callback($pattern, function ($match) use ($change) {
        if (isset($match['script']) && ($match['script'] !== '')) {
            return $change('script', $match['script'], $match['script_attributes']) . substr($match[0], strlen($match['script']));
        }

        if (isset($match['iframe']) && ($match['iframe'] !== '')) {
            // "<iframe" and ">" around the attributes.
            return $change('iframe', $match['iframe'], substr($match['iframe'], 7, -1));
        }

        return $match[0];
    }, $content);

    return is_string($walked) ? $walked : $content;
}

/**
 * The known service of one <iframe>, '' for none and for a player its author
 * marked, which waits by that mark whatever the switch says.
 *
 * @param array $rows pg_consent_player_attributes()
 * @return array 'service', 'url'
 */
function pg_consent_player_known(array $rows)
{
    foreach ($rows as $row) {
        if ($row['name'] === 'data-pg-player') {
            return array('service' => '', 'url' => '');
        }
    }

    if (pg_consent_player_mark($rows)['category'] === '') {
        foreach ($rows as $row) {
            if ($row['name'] === 'src') {
                return array('service' => pg_consent_player_service($row['value']), 'url' => $row['value']);
            }
        }
    }

    return array('service' => '', 'url' => '');
}

/**
 * Holds the page's players of a known service whose category the visitor has
 * not allowed: the frame keeps its place without an address
 * (pg_consent_hold_player()) and shows the box; a background player shows
 * nothing. pg_consent.js starts one on its button and all of them once the
 * category is allowed. A page held already comes out the same.
 *
 * @param string $content
 * @param array  $choices category => bool, the stored answers
 * @return string
 */
function pg_consent_hold_players($content, $choices)
{
    $services = pg_consent_player_services();

    return pg_consent_walk($content, function ($kind, $tag, $attributes) use ($services, $choices) {
        if ($kind !== 'iframe') {
            return $tag;
        }

        $rows = pg_consent_player_attributes($attributes);
        $known = pg_consent_player_known($rows);

        if ($known['service'] === '') {
            return $tag;
        }

        $category = $services[$known['service']]['category'];

        if (!empty($choices[$category])) {
            return $tag;
        }

        // Of the author's own limits only sandbox would keep the page's
        // script out of the box; it comes back with the address.
        $tag = '<iframe';

        foreach ($rows as $row) {
            $tag .= ($row['name'] === 'sandbox') ? $row['lead'] . 'data-pg-sandbox' . $row['rest'] : $row['written'];
        }

        $held = substr(pg_consent_hold_player($tag . '>', $category), 7);
        $box = pg_consent_player_background($known['url']) ? '' : ' srcdoc="' . h(pg_consent_player_box($known['service'], $known['url'])) . '"';

        return '<iframe data-pg-player="' . $known['service'] . '"' . $box . $held;
    });
}

/**
 * The known services whose players the page has, held or allowed, in the
 * order of pg_consent_player_services().
 *
 * @param string $content
 * @return array keys of pg_consent_player_services()
 */
function pg_consent_page_players($content)
{
    $found = array();

    pg_consent_walk($content, function ($kind, $tag, $attributes) use (&$found) {
        if ($kind === 'iframe') {
            $rows = pg_consent_player_attributes($attributes);
            $names = array_column($rows, 'value', 'name');
            $found[] = isset($names['data-pg-player']) ? $names['data-pg-player'] : pg_consent_player_known($rows)['service'];
        }

        return $tag;
    });

    return array_values(array_intersect(array_keys(pg_consent_player_services()), $found));
}
