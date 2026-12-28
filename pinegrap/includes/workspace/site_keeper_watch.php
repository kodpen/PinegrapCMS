<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what an administrator has to know of a permission of the Site
 * keeper that stands. A person must hold the right to design pages when they
 * give "Mend the pages" or new pages; after that the permission itself counts,
 * so the keeper goes on when they lose the right, and the administrators get
 * one mail to look at it. A template page or a folder that can be used no
 * more makes no page, and that is told once too.
 *
 * A caller loads this file itself, after bootstrap.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/designer_access.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_actor.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_page.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_summary.php');

/**
 * Who gave a duty what takes the right to design pages. Pure.
 *
 * @param array $given ws_keeper_permission()'s
 * @param array $duty  ws_keeper_duty()
 * @return int[]
 */
function ws_keeper_watch_givers($given, $duty)
{
    $parts = array();

    foreach (array('page_design', 'page_new') as $area) {
        if (!empty($duty['can']) && in_array($duty['areas'][$area] ?? 'off', array('propose', 'apply'), true)) {
            $parts[] = $duty['key'] . '|level|' . $area;
        }
    }

    if (ws_keeper_page_named($duty)) {
        $parts[] = $duty['key'] . '|template|' . $duty['template'];
    }

    return array_values(array_unique(array_filter(array_map('intval', array_intersect_key($given, array_flip($parts))))));
}

/**
 * What there is to tell now, each under a key of its own. A permission given
 * anew may be told of anew.
 *
 * @param array $keeper ws_site_keeper()
 * @return array key => code (giver | page | folder), duty (its name), about
 */
function ws_keeper_watch_found($keeper)
{
    $permission = ws_keeper_permission($keeper);
    $out = array();

    foreach ($permission['allowed'] ? $permission['allowed']['duties'] : array() as $duty) {
        $name = ($duty['name'] !== '') ? $duty['name'] : mb_substr($duty['text'], 0, 80);
        $matters = array();

        foreach (ws_keeper_watch_givers($permission['given'], $duty) as $person) {
            $viewer = ws_ai_viewer($person);

            if (!$viewer || !pg_designer_is_full($viewer)) {
                $matters[] = array('code' => 'giver', 'about' => (string) $person);
            }
        }

        if (ws_keeper_page_named($duty)) {
            $why = ws_keeper_page_template_why($duty['template']);

            if ($why !== '') {
                $matters[] = array('code' => 'page', 'about' => $why);
            }

            if (!ws_keeper_page_folder_open($duty['scope']['page_new']['folder'])) {
                $matters[] = array('code' => 'folder', 'about' => (string) $duty['scope']['page_new']['folder']);
            }
        }

        foreach ($matters as $matter) {
            // One person is one matter, however many duties they gave.
            $of = ($matter['code'] === 'giver') ? '' : $duty['key'];
            $key = 'w' . substr(md5($permission['rev'] . '|' . $matter['code'] . '|' . $of . '|' . $matter['about']), 0, 12);
            $out[$key] = isset($out[$key]) ? $out[$key] : $matter + array('duty' => $name);
        }
    }

    return $out;
}

/**
 * A matter in a sentence of the mail. Pure but for lang().
 *
 * @param array $matter one of ws_keeper_watch_found()
 * @return string
 */
function ws_keeper_watch_said($matter)
{
    if ($matter['code'] === 'giver') {
        return lang('The person who allowed it to work on the design of pages may not design pages any more, or their account is closed. It goes on as it was allowed.');
    }

    return lang(array('string' => 'The duty “{var:1}” makes no new pages now: {var:2}', 'vars' => array($matter['duty'],
        ($matter['code'] === 'folder') ? lang('The folder its permission names is gone or in the Recycle Bin.') : ws_keeper_page_said($matter['about']))));
}

/**
 * Tells the administrators what was not told yet, in one mail. It is written
 * down as told first, so of two jobs at the same moment one sends it; one that
 * could not be handed over is tried again after an hour.
 *
 * @param array|null $keeper ws_site_keeper()
 * @param int        $now
 * @return array sent, why ('' | not_due | no_address | told | failed)
 */
function ws_keeper_watch_mail($keeper, $now)
{
    $none = function ($why) {
        return array('sent' => false, 'why' => $why);
    };

    if (empty($keeper['living']) || ($keeper['state'] !== 'set_up') || ($keeper['allowed_at'] < 1)) {
        return $none('not_due');
    }

    $was = ws_keeper_told($keeper['id']);
    // The time it was told, or the time to try again with a minus before it.
    $new = array_filter(ws_keeper_watch_found($keeper), function ($key) use ($was, $now) {
        $told = (int) ($was['told'][$key] ?? 0);

        return ($told === 0) || (($told < 0) && (-$told <= (int) $now));
    }, ARRAY_FILTER_USE_KEY);

    if (!$new) {
        return $none('not_due');
    }

    $people = ws_site_keeper_administrators();
    $to = $people ? array_values(array_filter((array) db_values("SELECT user_email FROM user WHERE user_id IN (" . implode(', ', array_map('intval', $people)) . ")"), 'strlen')) : array();

    if (!$to) {
        return $none('no_address');
    }

    $text = (string) json_encode(array_fill_keys(array_keys($new), (int) $now) + $was['told']);

    if (!pg_config_text_claim(WS_KEEPER_TOLD_ROW, $was['text'], $text)) {
        return $none('told');
    }

    list($subject, $body) = pg_staff_lang(function () use ($new) {
        $title = lang('Look at the Site keeper\'s permission');

        return array(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(ws_keeper_report_site(), $title))),
            ws_keeper_report_html($title, array(array('title' => '', 'lines' => array_values(array_unique(array_map('ws_keeper_watch_said', $new))))), false));
    });

    if (!email(array('to' => $to, 'from_name' => ws_keeper_report_site(), 'from_email_address' => EMAIL_ADDRESS, 'subject' => $subject, 'format' => 'html',
        'body' => $body, 'type' => 'system', 'queue' => true, 'keep_refused' => false))) {
        pg_config_text_claim(WS_KEEPER_TOLD_ROW, $text, (string) json_encode(array_fill_keys(array_keys($new), -((int) $now + WS_KEEPER_REPORT_RETRY)) + $was['told']));

        return $none('failed');
    }

    return array('sent' => true, 'why' => '');
}
