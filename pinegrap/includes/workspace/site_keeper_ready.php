<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the Site keeper's ready duties: a text each that fills a
 * duty's box at the set-up and that the person may change. A ready duty has
 * no right of its own: its plan is worked out from its words like any other
 * duty's, so its words name when it wakes and ask for no more than it does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** Tokens a run is reckoned with at the least, and where nothing tells better: a whole run of "Watch security" took 41,350 (site-keeper-ceilings.md). */
define('WS_KEEPER_DUTY_TOKENS', 45000);

/**
 * The least a run of each ready duty is reckoned with. The figure of a run
 * that was measured with a real model goes here, in the duty's own row. Pure.
 *
 * @return int[] ready duty => tokens
 */
function ws_keeper_ready_tokens()
{
    return array(
        'watch_site'     => WS_KEEPER_DUTY_TOKENS,
        'watch_security' => WS_KEEPER_DUTY_TOKENS,
        'orders'         => WS_KEEPER_DUTY_TOKENS,
        'comments'       => WS_KEEPER_DUTY_TOKENS,
        'forms'          => WS_KEEPER_DUTY_TOKENS,
        'blog'           => WS_KEEPER_DUTY_TOKENS,
        'mend_pages'     => WS_KEEPER_DUTY_TOKENS,
        'news'           => WS_KEEPER_DUTY_TOKENS,
        'catalogue'      => WS_KEEPER_DUTY_TOKENS,
    );
}

/**
 * The ready duties, in the order they are offered. Their words order only
 * what the keeper does here: while it does nothing by itself they ask it to
 * propose. Pure but for lang().
 *
 * @param bool|null $alone whether a keeper acts by itself, null for this site's switch
 * @return array[] key => icon, label, text
 */
function ws_keeper_ready_duties($alone = null)
{
    if ($alone === null) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
        $alone = WS_SITE_KEEPER_ALONE;
    }

    return array(
        'watch_site' => array(
            'icon'  => 'bi-activity',
            'label' => lang('Watch the site'),
            'text'  => lang('Every six hours, look at the site\'s alerts, its backups, its scheduled jobs and the pages visitors asked for and did not find. Tell me at once when something is wrong. Change nothing.'),
        ),
        'watch_security' => array(
            'icon'  => 'bi-shield-check',
            'label' => lang('Watch security'),
            'text'  => lang('Every six hours, look at the site\'s security alerts, what the firewall counted, the sign-ins and the refused sign-ins, the last result of the file integrity check and whether a software update is waiting. Tell me at once when something is unusual. Change nothing.'),
        ),
        'orders' => array(
            'icon'  => 'bi-bag-check',
            'label' => lang('Follow the orders'),
            'text'  => $alone ? lang('When a new order comes and every day at 09:00, look at the orders. Tell me by e-mail about orders unpaid for more than a day, orders not shipped in time and products running out. Hand over to a person, as a task, what needs one. Change no order.')
                : lang('When a new order comes and every day at 09:00, look at the orders. Tell me by e-mail about orders unpaid for more than a day, orders not shipped in time and products running out, and say which of them needs a person. Change no order.'),
        ),
        'comments' => array(
            'icon'  => 'bi-chat-left-text',
            'label' => lang('Answer the comments'),
            'text'  => lang('Every day at 09:00, read the comments that came since the day before and propose an answer to each in the site\'s voice. A person decides whether it is published.'),
        ),
        'forms' => array(
            'icon'  => 'bi-ui-checks',
            'label' => lang('Follow the forms'),
            'text'  => lang('Every day at 09:00, look at the submitted forms. Tell me about those nobody opened for more than a day. Change nothing.'),
        ),
        'blog' => array(
            'icon'  => 'bi-pencil-square',
            'label' => lang('Write a blog post'),
            'text'  => $alone ? lang('Every Monday at 10:00, write one blog post in each of the site\'s languages, on a subject our visitors look for and no post treats yet. Follow the Content rules, give it a picture and link it to related pages of the site. Publish it once it is ready, or propose that where the site asks a person; when it is on the site, propose a link to it in one older post that fits.')
                : lang('Every Monday at 10:00, write one blog post in each of the site\'s languages, on a subject our visitors look for and no post treats yet. Follow the Content rules, give it a picture and link it to related pages of the site. Propose it to me and, once it is ready, propose to publish it; when it is on the site, propose a link to it in one older post that fits.'),
        ),
        'mend_pages' => array(
            'icon'  => 'bi-bandaid',
            'label' => lang('Mend the pages'),
            'text'  => $alone ? lang('Every Monday at 08:00, look at the counts of where visitors get stuck on the pages. Take one page where an element stands out and look at it as a visitor meets it. Where a cause can be seen, change the page\'s design so that it no longer stops them. Tell me what was changed, and what had no cause to be seen. Never change a text\'s meaning.')
                : lang('Every Monday at 08:00, look at the counts of where visitors get stuck on the pages. Take one page where an element stands out and look at it as a visitor meets it. Tell me what stops them there and what would mend it, or that no cause could be seen. Change nothing.'),
        ),
        'news' => array(
            'icon'  => 'bi-newspaper',
            'label' => lang('Follow the news'),
            'text'  => lang('Every 30 minutes, look for what is new at the addresses below. One matter is one article, also when two sources tell it. Write it in your own words, each fact with its source; a quotation is short and marked, and what only one source says stands as "according to" it. Never copy a source\'s text.') . ' ' . ws_keeper_ready_endings()['ask']['text'],
        ),
        'catalogue' => array(
            'icon'  => 'bi-box-seam',
            'label' => lang('Keep the catalogue right'),
            'text'  => lang('Every Monday at 09:00, look for products with no picture, no price or no description. Propose the missing descriptions and tell me the rest. Never change a price or a stock figure.'),
        ),
    );
}

/**
 * The two ways the words of "Follow the news" can end: a person publishes
 * each article, or the keeper does. The words alone ask for the right; the
 * step "Permission" shows what came of them. Pure but for lang().
 *
 * @return array key => label, text; the first is the default
 */
function ws_keeper_ready_endings()
{
    return array(
        'ask'   => array('label' => lang('Propose each article to me'), 'text' => lang('Propose each article to me; I read it and publish it myself.')),
        'alone' => array('label' => lang('Publish it and tell me'), 'text' => lang('When an article is ready, publish it yourself without asking me, and tell me by e-mail at once.')),
    );
}

/**
 * Which ending a duty's words hold. Pure but for lang().
 *
 * @param string $text
 * @return string key of ws_keeper_ready_endings(), '' where the person wrote it otherwise
 */
function ws_keeper_ready_ending($text)
{
    $held = array_keys(array_filter(ws_keeper_ready_endings(), function ($one) use ($text) {
        return strpos((string) $text, $one['text']) !== false;
    }));

    return (count($held) === 1) ? (string) $held[0] : '';
}

/**
 * What the ready watch duties look at, by the kinds of ws_watch_kinds().
 * Pure.
 *
 * @return array ready duty => kinds
 */
function ws_keeper_ready_watches()
{
    return array(
        'watch_site'     => array('site_alerts', 'backup_state', 'scheduled_jobs', 'missing_pages'),
        'watch_security' => array('site_alerts', 'firewall_counts', 'sign_in_counts', 'file_integrity', 'update_state'),
    );
}

/**
 * What the ready watch duties would be refused, as the application they read
 * with lacks the permission a kind asks. Pure but for lang().
 *
 * @param string[] $scopes the application's, with the reads its writes include
 * @param array    $groups api_scope_groups()
 * @return array ready duty => reads (names), permissions (as Application
 *               Access calls them), scopes; none for a duty that lacks nothing
 */
function ws_keeper_ready_lacking($scopes, $groups)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch_reads.php');
    $labels = array_column($groups, 'label', 'read');
    $out = array();

    foreach (ws_keeper_ready_watches() as $duty => $kinds) {
        foreach ($kinds as $kind) {
            $scope = ws_watch_kinds()[$kind]['scope'];

            if (!in_array($scope, $scopes, true)) {
                $out[$duty]['reads'][] = ws_watch_labels()[$kind];
                $out[$duty]['permissions'][$scope] = isset($labels[$scope]) ? lang($labels[$scope]) : $scope;
            }
        }
    }

    return array_map(function ($one) {
        return array('reads' => $one['reads'], 'permissions' => array_values($one['permissions']), 'scopes' => array_keys($one['permissions']));
    }, $out);
}

/**
 * Every permission a ready watch duty reads with. Pure.
 *
 * @param string $duty a key of ws_keeper_ready_watches()
 * @return string[] scopes
 */
function ws_keeper_ready_scopes($duty)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch_reads.php');

    return array_values(array_unique(array_column(array_intersect_key(ws_watch_kinds(), array_flip(ws_keeper_ready_watches()[$duty] ?? array())), 'scope')));
}
