<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The new dashboard's card gallery: for every card of the card list the
 * line the gallery shows under its title, whether it is new with this
 * dashboard (no old widget grew into it), and the small sketch drawn above
 * it; and the edit mode's side panel parts the page sends the script (the
 * Recommended lists, the look choices).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_DASHBOARD_V2')) {
    exit;
}

/**
 * The sketch kinds pg_dash_panel.js draws, in the drawing's order. A kind
 * the script does not know draws rows.
 *
 * @return string[]
 */
function pg_dashboard_v2_sketches()
{
    return array(
        'line', 'bars', 'funnel', 'rows', 'check', 'timeline', 'rings', 'avatars', 'chat', 'note',
        'boxes', 'tiles', 'cells', 'week', 'map', 'regions', 'live', 'gauge', 'flow', 'lanes',
    );
}

/**
 * The gallery's part of every card: desc (one line, through lang()), new
 * (1 for a card with no old widget behind it) and sketch (a kind of
 * pg_dashboard_v2_sketches()). Keyed like pg_dashboard_v2_cards().
 *
 * @return array id => array(desc, new, sketch)
 */
function pg_dashboard_v2_gallery_cards()
{
    $g = function ($desc, $new, $sketch) {
        return array('desc' => $desc, 'new' => $new, 'sketch' => $sketch);
    };

    return array(
        'launch'     => $g(lang('The steps before going live, marked from the settings'), 1, 'check'),
        'firstweek'  => $g(lang('The seven days after going live: first order or entry, visitors, mail, alerts'), 1, 'check'),
        'starthere'  => $g(lang('A new team member\'s first screens for their role'), 1, 'check'),
        'ai'         => $g(lang('A daily summary, what waits for you and jobs for the site\'s assistants'), 1, 'chat'),
        'goals'      => $g(lang('Goals you set yourself, progress ring by ring'), 1, 'rings'),
        'pipeline'   => $g(lang('From visit to result step by step; named after the kind of site'), 1, 'funnel'),
        'queue'      => $g(lang('Work waiting for you in the modules that are on'), 1, 'rows'),
        'activity'   => $g(lang('Content, form, team and security events on a timeline'), 0, 'timeline'),
        'flows'      => $g(lang('Running flows, steps waiting for approval, failed runs'), 1, 'flow'),
        'pins'       => $g(lang('The pages and screens you open often, box by box'), 1, 'boxes'),
        'notes'      => $g(lang('A note added to My Notes, your latest notes one click away'), 1, 'note'),
        'mail'       => $g(lang('The newest incoming e-mail, unread ones in bold, one click from the inbox'), 1, 'rows'),
        'content'    => $g(lang('Pages edited lately, drafts, scheduled ones'), 1, 'boxes'),
        'comments'   => $g(lang('Comments waiting for approval, like a chat'), 0, 'chat'),
        'files'      => $g(lang('Storage ring and the files uploaded lately'), 0, 'rings'),
        'seo'        => $g(lang('The average SEO score and what pages miss, each a Pages filter'), 1, 'gauge'),
        'forms'      => $g(lang('Submissions form by form, and the ones not answered yet'), 1, 'bars'),
        'visitors'   => $g(lang('Visit chart, most read pages, sources'), 0, 'line'),
        'moves'      => $g(lang('Articles and products whose views rose or fell most in the last 30 days'), 1, 'rows'),
        'visitmap'   => $g(lang('Visitors city by city on a map'), 1, 'map'),
        'engagement' => $g(lang('Who is on the site now, the last 30 minutes, and when users were last online'), 0, 'live'),
        'gsearch'    => $g(lang('Search Console clicks, impressions and queries'), 0, 'tiles'),
        'ga'         => $g(lang('GA4 figures and traffic sources'), 0, 'bars'),
        'sitesearch' => $g(lang('What people look for on the site, and the words that found nothing'), 1, 'rows'),
        'notfound'   => $g(lang('Addresses people ask for that are not there, each with Redirect'), 1, 'rows'),
        'chats'      => $g(lang('Visitors waiting for an answer in the site chat, and for how long'), 1, 'chat'),
        'firewall'   => $g(lang('Blocked requests, bots, failed sign-ins'), 0, 'bars'),
        'team'       => $g(lang('Who is online and who is on what'), 0, 'avatars'),
        'mytasks'    => $g(lang('The tasks on your list; tick them off'), 0, 'check'),
        'waiting'    => $g(lang('Work your teammates are waiting on you for'), 0, 'rows'),
        'week'       => $g(lang('This week day by day'), 0, 'week'),
        'calendars'  => $g(lang('The next five weeks at a glance'), 0, 'cells'),
        'bookings'   => $g(lang('Today\'s appointments in order, and the ones waiting for a yes'), 1, 'timeline'),
        'shop'       => $g(lang('Revenue, daily sales, best sellers, stock'), 0, 'bars'),
        'salesmap'   => $g(lang('Sales region by region on a map'), 0, 'regions'),
        'ops'        => $g(lang('Shipping, returns and products that do not sell'), 0, 'lanes'),
        'orders'     => $g(lang('The latest orders and their status'), 0, 'rows'),
        'offers'     => $g(lang('Active campaigns and coupons'), 0, 'rows'),
        'recovery'   => $g(lang('Left carts the messages brought back, by channel'), 1, 'funnel'),
        'fx'         => $g(lang('Rates and their weekly course'), 0, 'line'),
        'packing'    => $g(lang('Parcels waiting to be packed and each packer\'s week'), 1, 'lanes'),
        'customers'  => $g(lang('Customers of the last 12 months, how many came back, first orders month by month'), 1, 'bars'),
        'markets'    => $g(lang('Each marketplace account, whether it works, its orders today and the queue'), 1, 'boxes'),
        'perf'       => $g(lang('Response time gauge and slow pages'), 0, 'gauge'),
        'subs'       => $g(lang('The state of the Pinegrap subscription'), 0, 'boxes'),
    );
}

/**
 * A preset's Recommended list cut to the cards the person may see. Pure.
 *
 * @param string[] $recommended the preset's list
 * @param array    $visible     id => card
 * @return string[]
 */
function pg_dashboard_v2_recommended($recommended, $visible)
{
    return array_values(array_filter((array) $recommended, function ($id) use ($visible) {
        return is_string($id) && isset($visible[$id]);
    }));
}

/**
 * The gallery's category pills cut to the categories that hold a card the
 * person may see, in the list's order: a pill with no card behind it would
 * open on "No card matches this search." Pure.
 *
 * @param array $categories key => title (pg_dashboard_v2_categories())
 * @param array $visible    id => card with its category
 * @return array key => title
 */
function pg_dashboard_v2_gallery_categories($categories, $visible)
{
    $used = array();

    foreach ((array) $visible as $card) {
        if (isset($card['category'])) {
            $used[(string) $card['category']] = true;
        }
    }

    return array_intersect_key((array) $categories, $used);
}

/**
 * The look section's choices and the backdrop "Auto" draws for each card
 * style (pg_dashboard_v2_styles()), so the script shows a pick at once. The
 * styles are the new dashboard's eight; Site Settings > Appearance keeps
 * its four.
 *
 * @return array style, backdrop (value => title), auto (style => backdrop)
 */
function pg_dashboard_v2_look_choices()
{
    return array(
        'style' => array(
            'flat'    => lang('Flat'),
            'neon'    => lang('Neon'),
            'glass'   => lang('Glass'),
            'aurora'  => lang('Aurora'),
            'paper'   => lang('Paper'),
            'outline' => lang('Outline'),
            'tinted'  => lang('Tinted'),
            'sunset'  => lang('Sunset'),
        ),
        'backdrop' => array(
            'auto'  => lang('Auto'),
            'none'  => lang('None'),
            'mesh'  => lang('Mesh'),
            'dusk'  => lang('Dusk'),
            'ember' => lang('Ember'),
        ),
        'auto' => pg_dashboard_v2_styles(),
    );
}

/**
 * The side panel's texts.
 *
 * @return array
 */
function pg_dashboard_v2_gallery_strings()
{
    return array(
        'add_card'     => lang('Add card'),
        'add_from'     => lang('Choose from {var:1} cards'),
        'search_label' => lang('Search cards'),
        'search'       => lang('Search cards: map, flow, order…'),
        'cat_all'      => lang('All'),
        'recommended'  => lang('Recommended'),
        'tag_new'      => lang('New'),
        'add'          => lang('Add'),
        'add_named'    => lang('Add the {var:1} card'),
        'on_board'     => lang('On the dashboard · Remove'),
        'on_board_title' => lang('On the dashboard'),
        'none_left'    => lang('Every card here is on the dashboard.'),
        'remove_named' => lang('Remove the {var:1} card'),
        'added'        => lang('{var:1} added'),
        'no_match'     => lang('No card matches this search.'),
        'panel'        => lang('Card gallery and look'),
        'top_title'    => lang('Top section'),
        'top_since'    => lang('Since your last sign-in'),
        'top_actions'  => lang('Shortcuts'),
        'top_tiles'    => lang('Tiles'),
        'top_status'   => lang('System Status'),
        'top_brief'    => lang("Today's brief"),
        'look_title'   => lang('Look'),
        'look_style'   => lang('Card style'),
        'look_back'    => lang('Panel backdrop'),
        'look_dense'   => lang('Density'),
        'dense'        => array(lang('Comfortable'), lang('Compact')),
        'look_calm'    => lang('Lights and shadows'),
        'calm'         => array(lang('On'), lang('Off')),
        'calm_hint'    => lang('Off runs smoother on weak devices.'),
    );
}
