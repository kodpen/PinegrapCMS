<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - what the Site keeper reports by e-mail: who gets it, the mail
 * at once for the unusual, and the site's quiet hours, which hold a
 * customer's mail and a publication but never a report. No word of the
 * assistant stands in a mail: a line is a code of this file with a record's
 * kind and number. Nothing here runs by itself; its caller loads the
 * Workspace's bootstrap.php, site_keeper.php and site_keeper_plan.php first.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/** The row of config_text that keeps the quiet hours. */
define('WS_KEEPER_QUIET_ROW', 'ws_site_keeper_quiet');

/** Quiet hours of a site where nobody set them. */
define('WS_KEEPER_QUIET_START', '22:00');
define('WS_KEEPER_QUIET_END', '08:00');

/** Lines a mail at once takes, and records it names on one line. */
define('WS_KEEPER_REPORT_LINES_MAX', 50);
define('WS_KEEPER_REPORT_NAMES_MAX', 10);

/** A mail that could not be handed over is tried again after this long. */
define('WS_KEEPER_REPORT_RETRY', 3600);

/** When the last test mail went, and how long the next one waits, in seconds. */
define('WS_KEEPER_TEST_ROW', 'ws_site_keeper_test');
define('WS_KEEPER_TEST_WAIT', 300);

// ----------------------------------------------------------------------------
// Who gets a report, and when
// ----------------------------------------------------------------------------

/**
 * The report's settings with every key there, each value of its kind. Pure.
 *
 * @param mixed $report ws_site_keepers.report, decoded
 * @return array to (addresses), every (daily | weekly), day (1 Monday),
 *               hour (the site's clock), channel_id (0 for none)
 */
function ws_keeper_report($report)
{
    $report = is_array($report) ? $report : array();
    $number = function ($key, $least, $most, $default) use ($report) {
        $value = $report[$key] ?? null;

        return (is_numeric($value) && ((int) $value >= $least) && ((int) $value <= $most)) ? (int) $value : $default;
    };

    return array(
        'to'         => ws_scheduled_draft_addresses(is_array($report['to'] ?? null) ? $report['to'] : array()),
        'every'      => (($report['every'] ?? '') === 'daily') ? 'daily' : 'weekly',
        'day'        => $number('day', 1, 7, 1),
        'hour'       => $number('hour', 0, 23, 8),
        'channel_id' => $number('channel_id', 1, 4294967295, 0),
    );
}

/**
 * The addresses a report may go to now, asked at each sending: those of the
 * keeper's row that the person who allowed it saw as well, and of them those
 * that may still get it (site_keeper_readers.php). One that stands in one of
 * the two only gets nothing.
 *
 * @param array|null $keeper ws_site_keeper()
 * @return string[]
 */
function ws_keeper_report_to($keeper)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_readers.php');

    return ws_keeper_readers_open(ws_keeper_report_named($keeper), $keeper['report']['whose'] ?? null);
}

/**
 * The addresses named for the report, those that may not get it now too.
 * Pure.
 *
 * @param array|null $keeper ws_site_keeper()
 * @return string[]
 */
function ws_keeper_report_named($keeper)
{
    $allowed = ws_keeper_permission($keeper)['allowed'];

    return $allowed ? array_values(array_intersect(ws_keeper_report($keeper['report'] ?? null)['to'], $allowed['report_to'])) : array();
}

/**
 * What System Status says of a keeper whose mails reach nobody, '' otherwise.
 *
 * @param array|null $keeper ws_site_keeper()
 * @return string
 */
function ws_keeper_report_problem($keeper)
{
    return (!empty($keeper['living']) && ($keeper['allowed_at'] > 0) && !ws_keeper_report_to($keeper))
        ? (ws_keeper_report_named($keeper) ? lang('None of these addresses may get the Site keeper\'s mails, so nobody gets them.') : lang('The Site keeper has no report address, so nobody gets its mails.'))
        : '';
}

/**
 * Sets when the summary goes. The addresses and the channel are asked of a
 * person with the permission and are not written here.
 *
 * @param array|null $viewer ws_viewer()
 * @param array      $fields every, day, hour
 * @param int        $now
 * @return array ok, error
 */
function ws_keeper_report_save($viewer, $fields, $now)
{
    $keeper = ws_site_keeper_may($viewer) ? ws_site_keeper() : null;

    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets up or changes the Site keeper.'));
    }

    $was = !empty($keeper['living']) ? (string) db_value("SELECT report FROM ws_site_keepers WHERE id = '" . (int) $keeper['id'] . "'") : '';
    $kept = json_decode($was, true);
    $kept = is_array($kept) ? $kept : array();
    $wanted = ws_keeper_report(array_intersect_key((array) $fields, array_flip(array('every', 'day', 'hour'))) + $kept);
    $text = (string) json_encode(array_intersect_key($wanted, array_flip(array('every', 'day', 'hour'))) + $kept, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    // The text it was read with is asked again by the write, as the
    // permission writes the same column.
    if (!empty($keeper['living']) && ($text !== $was)) {
        db_q("UPDATE ws_site_keepers SET report = ?, updated_by = ?, updated_at = ? WHERE id = ? AND living = 1 AND COALESCE(report, '') = ?",
            array($text, (int) $viewer['id'], (int) $now, $keeper['id'], $was));
    }

    if (empty($keeper['living']) || (($text !== $was) && ((int) mysqli_affected_rows(db::$con) !== 1))) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    return array('ok' => true, 'error' => '');
}

// ----------------------------------------------------------------------------
// Quiet hours
// ----------------------------------------------------------------------------

/**
 * The site's time zone.
 *
 * @return string
 */
function ws_keeper_zone()
{
    return (defined('TIMEZONE') && (TIMEZONE !== '')) ? (string) TIMEZONE : date_default_timezone_get();
}

/**
 * The site's quiet hours, null where an administrator set none. Pure.
 *
 * @param string $stored the row of config_text, '' while nobody set them
 * @return array|null start, end
 */
function ws_keeper_quiet_hours($stored)
{
    $set = json_decode((string) $stored, true);

    return pg_quiet_hours_decode(is_array($set) ? $set : array('start' => WS_KEEPER_QUIET_START, 'end' => WS_KEEPER_QUIET_END));
}

/**
 * Sets the quiet hours; both times empty is none.
 *
 * @param array|null $viewer ws_viewer()
 * @param mixed      $start  HH:MM
 * @param mixed      $end    HH:MM
 * @return array ok, error, field
 */
function ws_keeper_quiet_save($viewer, $start, $end)
{
    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets up or changes the Site keeper.'), 'field' => '');
    }

    $read = pg_quiet_hours_input($start, $end, 0);

    if ($read['ok'] && !pg_config_text_save(WS_KEEPER_QUIET_ROW, (string) json_encode($read['value'] ?? array('none' => 1)))) {
        return array('ok' => false, 'error' => lang('The Site keeper could not be saved. Try again.'), 'field' => '');
    }

    return array('ok' => $read['ok'], 'error' => $read['error'], 'field' => $read['field']);
}

/**
 * When the quiet hours that run now end, 0 outside them. Pure.
 *
 * @param array|null $hours ws_keeper_quiet_hours()
 * @param string     $zone  ws_keeper_zone()
 * @param int        $now
 * @return int unix time
 */
function ws_keeper_quiet_until($hours, $zone, $now)
{
    $left = pg_quiet_hours_left($hours, $zone, 0, (int) $now);

    return ($left > 0) ? (int) $now + $left : 0;
}

/**
 * Until when an act of the keeper waits, 0 when it may go now: a mail to a
 * customer and a publication wait for the end of the quiet hours, a report
 * never does.
 *
 * @param string $act customer_mail | publish | report
 * @param int    $now
 * @return int unix time
 */
function ws_keeper_held_until($act, $now)
{
    return in_array($act, array('customer_mail', 'publish'), true)
        ? ws_keeper_quiet_until(ws_keeper_quiet_hours(pg_config_text(WS_KEEPER_QUIET_ROW)), ws_keeper_zone(), $now)
        : 0;
}

// ----------------------------------------------------------------------------
// The mail
// ----------------------------------------------------------------------------

/**
 * Where a mail's link leads: the keeper's own screen. The panel asks for the
 * sign-in first.
 *
 * @return string
 */
function ws_keeper_report_url()
{
    return URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/site_keeper.php';
}

/**
 * The site's name in a mail.
 *
 * @return string
 */
function ws_keeper_report_site()
{
    return (defined('ORGANIZATION_NAME') && (trim((string) ORGANIZATION_NAME) !== '')) ? (string) ORGANIZATION_NAME : (string) HOSTNAME_SETTING;
}

/**
 * A mail's body: its parts, the link and the foot. The colours read on a
 * light and on a dark ground. Pure but for lang().
 *
 * @param string  $title
 * @param array[] $parts each: title ('' for none), lines (string[]), maybe link (url, text) or links (several), pictures (url, alt, credit)
 * @param bool    $trial the trial week runs
 * @param string  $seen  the mark of a mail that waits to be seen (site_keeper_seen.php)
 * @return string HTML
 */
function ws_keeper_report_html($title, $parts, $trial, $seen = '')
{
    $line = '<p style="font-size: 14px; line-height: 1.5; margin: 0 0 6px 0; overflow-wrap: anywhere;">';
    $html = '<p style="font-size: 18px; font-weight: bold; margin: 0 0 16px 0;">' . h($title) . '</p>';

    if ($trial) {
        $html .= $line . h(lang('This is its trial week: it changes nothing by itself, a change waits for a person.')) . '</p>';
    }

    foreach ($parts as $part) {
        $html .= ($part['title'] !== '') ? '<p style="font-size: 14px; font-weight: bold; margin: 16px 0 4px 0; overflow-wrap: anywhere;">' . h($part['title']) . '</p>' : '';

        foreach ($part['lines'] as $text) {
            $html .= $line . h($text) . '</p>';
        }

        foreach ($part['pictures'] ?? array() as $picture) {
            $html .= '<p style="margin: 10px 0 4px 0;"><img src="' . h($picture['url']) . '" alt="' . h($picture['alt']) . '" width="320" style="display: block; width: 100%; max-width: 320px; height: auto; border: 0;"></p>'
                . (($picture['credit'] !== '') ? '<p style="font-size: 12px; line-height: 1.5; color: #767676; margin: 0 0 6px 0; overflow-wrap: anywhere;">' . h($picture['credit']) . '</p>' : '');
        }

        foreach ($part['links'] ?? (isset($part['link']) ? array($part['link']) : array()) as $link) {
            $html .= $line . '<a href="' . h($link['url']) . '" style="color: #2b7de9;">' . h($link['text']) . '</a></p>';
        }
    }

    return '<div' . pg_guest_page_html_attrs() . ' style="font-family: Arial, Helvetica, sans-serif; max-width: 600px;">' . $html
        . '<p style="font-size: 14px; margin: 18px 0 0 0;"><a href="' . h(ws_keeper_report_url() . (($seen !== '') ? '?keeper_seen=' . rawurlencode($seen) : '')) . '" style="color: #2b7de9;">' . h(($seen !== '') ? lang('Seen: open the Site keeper in the panel') : lang('Open the Site keeper in the panel')) . '</a></p>'
        . '<p style="font-size: 12px; line-height: 1.5; color: #767676; margin: 18px 0 0 0;">'
        . h(lang('A reply to this e-mail is not an order: the Site keeper does not read it. What it does is changed in the panel, after signing in.')) . '</p></div>';
}

/**
 * Sends one mail to the report addresses, each in its reader's language: the
 * panel's for the account of a team member, the site's for anybody else.
 *
 * @param array    $keeper ws_site_keeper()
 * @param callable $build  gives array(subject, HTML); run once a language
 * @param string   $only   one address of the list, '' for all of them
 * @param bool     $keep   a mail the server refuses is kept on Communication > Sends
 * @return array sent, why ('' | no_address | not_allowed | failed)
 */
function ws_keeper_report_send($keeper, $build, $only = '', $keep = false)
{
    $to = ws_keeper_report_to($keeper);

    if ((string) $only !== '') {
        $to = array_values(array_intersect($to, ws_scheduled_draft_addresses(array($only))));

        if (!$to) {
            return array('sent' => false, 'why' => 'not_allowed');
        }
    }

    return $to ? ws_keeper_report_deliver($to, $build, $keep) : array('sent' => false, 'why' => 'no_address');
}

/**
 * Hands one mail over to these addresses, a mail a language.
 *
 * @param string[] $to
 * @param callable $build returns array(subject, HTML)
 * @param bool     $keep  as ws_keeper_report_send()
 * @return array sent, why ('' | failed)
 */
function ws_keeper_report_deliver($to, $build, $keep = false)
{
    $readers = array('pg_staff_lang' => array(), 'pg_site_lang' => array());

    foreach ($to as $address) {
        $member = false;

        foreach ((array) db_values("SELECT user_id FROM user WHERE " . pg_email_address_sql('user_email', $address) . pg_user_enabled_sql()) as $user_id) {
            $member = $member || ws_is_team_member($user_id);
        }

        $readers[$member ? 'pg_staff_lang' : 'pg_site_lang'][] = $address;
    }

    $sent = false;
    $refused = array();

    foreach (array_filter($readers) as $language => $addresses) {
        list($subject, $body) = $language($build);
        $mail = array(
            'to'                 => $addresses,
            'from_name'          => ws_keeper_report_site(),
            'from_email_address' => EMAIL_ADDRESS,
            'subject'            => $subject,
            'format'             => 'html',
            'body'               => $body,
            'type'               => 'system',
            'queue'              => true,
            // The caller tells it again after an hour: a copy kept beside
            // that would go twice. A publication is told by nobody again.
            'keep_refused'       => (bool) $keep,
        );

        if (email($mail)) {
            $sent = true;
        } else {
            $refused[] = $mail;
        }
    }

    // Told to some, it is not told again: the others' mail is kept with its
    // Retry on Communication > Sends.
    foreach (($sent && !$keep) ? $refused : array() as $mail) {
        $mail['keep_refused'] = 'handed';
        email($mail);
    }

    return array('sent' => $sent, 'why' => $sent ? '' : 'failed');
}

/**
 * "Send a test mail": one mail to the addresses a report goes to, marked as
 * a test. It tells no matter, so it leaves no stamp of one; between two of
 * them the site waits, whoever presses.
 *
 * @param array|null $viewer ws_viewer()
 * @param array|null $keeper ws_site_keeper()
 * @param int        $now
 * @return array ok, error
 */
function ws_keeper_report_test($viewer, $keeper, $now)
{
    if (!ws_site_keeper_may($viewer)) {
        return array('ok' => false, 'error' => lang('Only an administrator sets up or changes the Site keeper.'));
    }

    if (empty($keeper['living'])) {
        return array('ok' => false, 'error' => lang('The Site keeper has changed in the meantime. Look again.'));
    }

    if (!ws_keeper_report_to($keeper)) {
        return array('ok' => false, 'error' => lang('The Site keeper has no report address, so nobody gets its mails.'));
    }

    $last = pg_config_text(WS_KEEPER_TEST_ROW);

    // A time ahead of the clock, which was set back since, holds nothing up.
    if ((((int) $last <= (int) $now) && ((int) $last > (int) $now - WS_KEEPER_TEST_WAIT)) || !pg_config_text_claim(WS_KEEPER_TEST_ROW, $last, (string) (int) $now)) {
        return array('ok' => false, 'error' => lang('A test mail has just been sent. Wait five minutes before the next.'));
    }

    $done = ws_keeper_report_send($keeper, function () {
        $title = lang('Test mail of the Site keeper');

        return array(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(ws_keeper_report_site(), $title))),
            ws_keeper_report_html($title, array(array('title' => '', 'lines' => array(lang('This is a test. The Site keeper\'s mails reach this address.')))), false));
    });

    if (!$done['sent']) {
        pg_config_text_claim(WS_KEEPER_TEST_ROW, (string) (int) $now, '0');

        return array('ok' => false, 'error' => lang('Test email could not be sent.'));
    }

    return array('ok' => true, 'error' => '');
}

// ----------------------------------------------------------------------------
// At once
// ----------------------------------------------------------------------------

/**
 * What a mail at once can say, by its three parts. A code that is not here
 * is not said. Not kept for the request: two readers may read two languages.
 *
 * @return array saw, did, waits => code => sentence
 */
function ws_keeper_report_codes()
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_watched.php');

    return array(
        'saw' => ws_keeper_watched_codes() + array(
            'payment_failed'  => lang('The payment of an order failed'),
            'order_unpaid'    => lang('An order is still not paid'),
            'order_late'      => lang('An order was not shipped in time'),
            'stock_low'       => lang('A product is running out'),
            'form_unread'     => lang('A form submission was not opened within a day'),
            'comment_waiting' => lang('A comment waits for an answer'),
            'page_error'      => lang('A page answers with an error'),
            'site_alert'      => lang('The site raised an alert'),
            'share_spent'     => lang('Too little is left of its share of the day\'s tokens, so a duty waits until the day turns'),
            'allowance_unread' => lang('The assistant\'s allowance could not be read, so no duty starts'),
            'allowance_spent' => lang('The assistant\'s allowance is used up, so no duty starts until it renews'),
            'assistant_unfit' => lang('Its assistant has not passed its test, or its model changed since, so no duty starts'),
            'assistant_silent' => lang('Its assistant\'s service has answered no run for a day or longer; the duties go on by themselves once it answers'),
            'server_cut'      => lang('The server has ended the site\'s work before its assistant could answer for a day or longer. The host\'s time limit for PHP is the thing to raise; the duties go on by themselves then'),
            'licence_ended'   => lang('The subscription is not valid now, so no duty starts'),
            'model_stopped'   => lang('The version of its assistant must not work unattended for now, so no duty starts'),
            'duty_paused'     => lang('A duty failed three times in a row and is paused; the other duties go on'),
            'duty_failed'     => lang('The duty could not finish'),
            'tool_changed'    => lang('An update changed what a duty works with, so it is paused until you look at it; the other duties go on'),
            'article_live'    => lang('Published by itself. Undo on its card takes it back and pauses the duty'),
            'article_back'    => lang('Published by itself and taken back, as it was broken for a visitor. The duty is paused'),
            'article_left'    => lang('Published by itself; something on it is broken for a visitor'),
            'article_unseen'  => lang('Published by itself; it could not be checked as a visitor sees it'),
        ),
        'did' => array(
            'changed'   => lang('Changed'),
            'published' => lang('Published'),
            'mailed'    => lang('Wrote to the customer with the site\'s template'),
            'task'      => lang('Made a task for a person'),
            'nothing'   => lang('Changed nothing'),
            'box_left'  => lang('Left a required box empty, as only a person ticks it'),
        ),
        'waits' => array(
            'proposal' => lang('A change waits for your decision'),
            'question' => lang('A question waits for your answer'),
            'outside'  => lang('Not done: outside the permission'),
            'failed'   => lang('The duty could not finish'),
            'look'     => lang('Somebody has to look at it'),
        ),
    );
}

/**
 * The codes the site alone says, of the keeper's own stops and failures: a
 * run may not name them. "about" tells one matter of theirs from another, the
 * day, or the duty with its kind of failure. Pure.
 *
 * @return string[]
 */
function ws_keeper_report_own()
{
    return array('share_spent', 'allowance_unread', 'allowance_spent', 'licence_ended', 'assistant_unfit', 'assistant_silent', 'server_cut', 'model_stopped', 'duty_paused', 'duty_failed', 'tool_changed', 'article_live', 'article_back', 'article_left', 'article_unseen');
}

/**
 * The lines of a matter the site knows, each value of its kind; the number
 * of those left out beside them. Pure but for lang().
 *
 * @param array $matter saw, did, waits => array[] code, type, id, count, about
 * @return array saw, did, waits, left_out
 */
function ws_keeper_report_lines($matter)
{
    $out = array('left_out' => 0);
    $alerts = pg_ops_alert_codes();

    foreach (ws_keeper_report_codes() as $part => $codes) {
        $out[$part] = array();

        foreach (is_array($matter[$part] ?? null) ? $matter[$part] : array() as $line) {
            $code = is_array($line) && is_string($line['code'] ?? null) ? $line['code'] : '';
            $about = is_string($line['about'] ?? null) ? $line['about'] : '';

            if (!isset($codes[$code]) || (($code === 'site_alert') && !isset($alerts[$about])) || (count($out[$part]) >= WS_KEEPER_REPORT_LINES_MAX)) {
                $out['left_out']++;
                continue;
            }

            $id = max(0, ws_scheduled_draft_int($line['id'] ?? 0));
            $out[$part][] = array(
                'code'  => $code,
                'type'  => (($id > 0) && is_string($line['type'] ?? null)) ? $line['type'] : '',
                'id'    => $id,
                'count' => max(1, ws_scheduled_draft_int($line['count'] ?? 1)),
                'about' => (($code === 'site_alert') || in_array($code, ws_keeper_report_own(), true) || isset(ws_keeper_watched_codes()[$code])) ? $about : '',
            );
        }
    }

    return $out;
}

/**
 * One part of a mail as sentences, a code once with the records it names:
 * their kind and number, never a name. Pure but for lang().
 *
 * @param array $lines   one part of ws_keeper_report_lines()
 * @param array $codes   the same part of ws_keeper_report_codes()
 * @param array $numbers orders: id => order number
 * @return string[]
 */
function ws_keeper_report_sentences($lines, $codes, $numbers)
{
    $kinds = array(
        'order' => lang('Order'), 'product' => lang('Product'), 'page' => lang('Page'), 'comment' => lang('Comment'), 'form' => lang('Form submission'),
        'post' => lang('Post'), 'task' => lang('Task'), 'contact' => lang('Contact'), 'file' => lang('File'), 'booking' => lang('Booking'),
    );
    $alerts = pg_ops_alert_codes();
    $groups = array();
    $out = array();

    foreach ($lines as $line) {
        // A watcher's figure has a period: it is a sentence of its own.
        if (ws_keeper_watched_said($line) !== '') {
            $out = array_values(array_unique(array_merge($out, array(ws_keeper_watched_said($line)))));
            continue;
        }

        $name = isset($kinds[$line['type']]) ? $kinds[$line['type']] . ' ' . $line['id'] : '';

        // An order is known by its number; one without a number is counted only.
        if ($line['type'] === 'order') {
            $name = !empty($numbers[$line['id']]) ? $kinds['order'] . ' ' . $numbers[$line['id']] : '';
        } elseif ($line['code'] === 'site_alert') {
            $name = $alerts[$line['about']]['label'];
        } elseif ($line['code'] === 'duty_failed') {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_told.php');
            $name = ws_assist_told_kind_said(explode(':', $line['about'])[1] ?? '');
        }

        // How many records wait is the whole number: one that is named beside
        // it is among them.
        if (($line['id'] === 0) && in_array($line['code'], array('payment_failed', 'order_unpaid', 'order_late', 'stock_low', 'form_unread', 'comment_waiting'), true)) {
            $groups[$line['code']]['whole'] = max($groups[$line['code']]['whole'] ?? 0, $line['count']);
        } else {
            $groups[$line['code']]['count'] = ($groups[$line['code']]['count'] ?? 0) + $line['count'];
        }

        $groups[$line['code']]['names'][] = $name;
    }

    foreach ($groups as $code => $group) {
        $group['count'] = max($group['count'] ?? 0, $group['whole'] ?? 0);
        $names = array_slice(array_values(array_unique(array_filter($group['names'], 'strlen'))), 0, WS_KEEPER_REPORT_NAMES_MAX);
        $out[] = $codes[$code] . (($group['count'] > 1) ? ' (' . pg_format_number($group['count'], 0) . ')' : '')
            . ($names ? ': ' . implode(', ', $names) . (($group['count'] > count($names)) ? ', …' : '') : '');
    }

    return $out;
}

/**
 * The names of the duties the person allowed, as they wrote them. Pure.
 *
 * @param array $keeper ws_site_keeper()
 * @return array key => name
 */
function ws_keeper_report_duties($keeper)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_permission.php');
    $plan = ws_keeper_permission($keeper)['allowed'];
    $names = array();

    foreach (($plan !== null) ? $plan['duties'] : array() as $duty) {
        if ($duty['can']) {
            $names[$duty['key']] = ($duty['name'] !== '') ? $duty['name'] : ws_scheduled_draft_line($duty['text'], 80);
        }
    }

    return $names;
}

/**
 * The mail of a matter told at once, as ws_keeper_report_send() takes it.
 *
 * What was published is read as the mail is built, so its title is kept
 * nowhere.
 *
 * @param array  $lines ws_keeper_report_lines(), with made (ws_keeper_made_split())
 *                      and pages (ids of pages it changed by itself)
 *                      and from (duty, run)
 * @param string $duty  its name, '' for none
 * @param bool   $trial
 * @param string $seen  ws_keeper_report_html()
 * @param array|null $keeper ws_site_keeper(), for what was published
 * @return callable
 */
function ws_keeper_matter_mail($lines, $duty, $trial, $seen = '', $keeper = null)
{
    $orders = array();

    foreach (array_merge($lines['saw'], $lines['did'], $lines['waits']) as $line) {
        if ($line['type'] === 'order') {
            $orders[(int) $line['id']] = (int) $line['id'];
        }
    }

    $numbers = $orders ? array_column((array) db_items("SELECT id, order_number FROM orders WHERE id IN (" . implode(',', $orders) . ")"), 'order_number', 'id') : array();

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report_made.php');
    $made = ($keeper && !empty($lines['made'])) ? ws_keeper_made_read($lines['made'], $keeper, (string) ($lines['from']['duty'] ?? '')) : array();
    $run = (int) ($lines['from']['run'] ?? 0);
    $pages = array_map('intval', (array) ($lines['pages'] ?? array()));

    if ($pages) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_pages_changed.php');
    }

    $called = $pages ? ws_keeper_pages_called($pages) : array();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_changed_told.php');
    $changed = ws_keeper_changes_lines((array) ($lines['changes'] ?? array()));

    return function () use ($lines, $numbers, $duty, $trial, $seen, $made, $run, $pages, $called, $changed) {
        $codes = ws_keeper_report_codes();
        // Nothing a mail may say: what it saw stands in the panel alone.
        $more = !$lines['saw'] && !$made && !$pages && !$changed;
        $saw = $more ? array(lang('More is in the panel')) : ws_keeper_report_sentences($lines['saw'], $codes['saw'], $numbers);
        $parts = array_merge($saw ? array(array('title' => lang('What it saw'), 'lines' => $saw)) : array(), ws_keeper_made_parts($made), ws_keeper_changes_parts($changed, $run, $pages ? ws_keeper_pages_parts($pages, $run, $called) : array()));

        foreach (array('did' => lang('What it did'), 'waits' => lang('What waits for you')) as $part => $name) {
            $said = ws_keeper_report_sentences($lines[$part], $codes[$part], $numbers);

            if ($said) {
                $parts[] = array('title' => $name, 'lines' => $said) + ((($part === 'waits') && ($run > 0)) ? array('link' => array('url' => ws_keeper_made_run_url($run), 'text' => lang('See this run in the panel'))) : array());
            }
        }

        if ($duty !== '') {
            $parts[] = array('title' => lang('Duty'), 'lines' => array($duty));
        }

        if (!$more && ($lines['left_out'] > 0)) {
            $parts[] = array('title' => '', 'lines' => array(lang(array('string' => 'More is in the panel: {var:1}', 'vars' => pg_format_number($lines['left_out'], 0)))));
        }

        return array(
            lang(array('string' => '{var:1}: {var:2}', 'vars' => array(ws_keeper_report_site(), $saw ? (($more && ($duty !== '')) ? $duty : reset($saw)) : ($made ? ws_keeper_made_subject($made) : ($changed ? ws_keeper_changes_subject($changed, count($pages)) : ws_keeper_pages_subject($pages, $called)))))),
            ws_keeper_report_html($saw ? lang('The Site keeper saw something unusual') : (!$made ? lang('The Site keeper changed the site by itself') : (in_array(false, array_column($made, 'alone'), true) ? lang('The Site keeper published something new') : lang('The Site keeper published by itself'))), $parts, $trial, $seen),
        );
    };
}

/**
 * Tells the report addresses of something unusual at once, quiet hours or
 * not. What was seen is told once a day at most, by the operations alerts'
 * own rule and in their own record; only what was not told yet goes out.
 *
 * @param array|null $keeper      ws_site_keeper()
 * @param array      $matter      duty (the plan's key), and the lines of
 *                                ws_keeper_report_lines(); run: the job
 *                                whose changes wait; tell: the duty
 *                                says yes, so it goes out without a line the
 *                                site knows too, once a day a duty; pages:
 *                                the numbers of the pages it changed by
 *                                itself, which the caller tells once
 * @param int        $trial_until the end of the trial week, 0 for none
 * @param int        $now
 * @param string     $only        one address of the list, '' for all
 * @return array sent, why ('' | no_keeper | no_address | not_allowed | empty | told | failed)
 */
function ws_keeper_tell_now($keeper, $matter, $trial_until, $now, $only = '')
{
    if (empty($keeper['living'])) {
        return array('sent' => false, 'why' => 'no_keeper');
    }

    // Asked before the claim: a matter nobody can be told of stays untold.
    if (!ws_keeper_report_to($keeper)) {
        return array('sent' => false, 'why' => 'no_address');
    }

    $lines = ws_keeper_report_lines($matter);

    // What it published has parts of its own, with its address on the site.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report_made.php');
    list($made, $lines['did'], $lines['saw']) = ws_keeper_made_split($lines['did'], $lines['saw']);

    $pages = array_values(array_filter(array_map('intval', (array) ($matter['pages'] ?? array()))));
    $changes = array_values(array_filter(array_map('intval', (array) ($matter['changes'] ?? array()))));

    if (!$lines['saw'] && !$made && !$pages && !$changes && empty($matter['tell'])) {
        return array('sent' => false, 'why' => 'empty');
    }

    $record = function ($line) {
        return $line['type'] . ':' . $line['id'];
    };
    $claimed = array();
    $told = array();

    $known = false;

    // Each publication by itself: the second article of a day is told too.
    // The run and the look after it both know of one: whoever tells first
    // tells it, and only that it broke is news after that.
    foreach ($made as $at => $line) {
        $subject = md5($keeper['id'] . ':published:' . $record($line));
        $broke = in_array($line['state'], array('back', 'left'), true) ? md5($keeper['id'] . ':' . $line['state'] . ':' . $record($line)) : '';

        if (pg_ops_alert_claim('site_keeper', $subject, $now)) {
            $claimed[$subject] = ':0';
        } elseif ($broke === '') {
            unset($made[$at]);
            $known = true;
            continue;
        }

        if ($broke !== '') {
            if (pg_ops_alert_claim('site_keeper', $broke, $now)) {
                $claimed[$broke] = ':0';
            } else {
                unset($made[$at]);
                $known = true;
            }
        }
    }

    // A yes of the run for nothing but an article told before is no news.
    $more = !$lines['saw'] && !$made && !empty($matter['tell']) && (!$known || $lines['did'] || $lines['waits']);
    $subject = md5($keeper['id'] . ':more:' . (string) ($matter['duty'] ?? ''));

    if ($more && pg_ops_alert_claim('site_keeper', $subject, $now)) {
        $claimed[$subject] = ':0';
    }

    foreach ($lines['saw'] as $at => $line) {
        $subject = md5($keeper['id'] . ':' . $line['code'] . ':' . $record($line) . ':' . $line['about']);

        if (isset($claimed[$subject]) || pg_ops_alert_claim('site_keeper', $subject, $now)) {
            $claimed[$subject] = $record($line);
        } else {
            $told[] = $record($line);
            unset($lines['saw'][$at]);
        }
    }

    if (!$claimed && !$pages && !$changes) {
        return array('sent' => false, 'why' => 'told');
    }

    // What was done about a record told before was told with it.
    $told = array_diff($told, $claimed, array(':0'));

    foreach (array('did', 'waits') as $part) {
        $lines[$part] = array_filter($lines[$part], function ($line) use ($record, $told) {
            return !in_array($record($line), $told, true);
        });
    }

    $duty = ws_keeper_report_duties($keeper)[(string) ($matter['duty'] ?? '')] ?? '';
    $trial = ((int) $trial_until > (int) $now);
    // Read anew at each sending: an article may be taken back in between.
    $lines['made'] = array_values($made);
    $lines['from'] = array('duty' => (string) ($matter['duty'] ?? ''), 'run' => (int) ($matter['run'] ?? 0));
    $lines['pages'] = $pages;
    $lines['changes'] = $changes;
    // Nobody tells of what the keeper did by itself twice: a refused mail is kept.
    $keep = ($made || $pages || $changes) && !$lines['saw'];

    // To the first of the list alone, and to the next one where nobody has
    // seen it (ws_keeper_seen_look()).
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_seen.php');
    $done = ((string) $only !== '') ? ws_keeper_report_send($keeper, ws_keeper_matter_mail($lines, $duty, $trial, '', $keeper), $only, $keep) : ws_keeper_seen_send($keeper, $lines, $duty, $trial, $now, $keep);

    if (!$done['sent'] && !($keep && ($done['why'] === 'failed'))) {
        foreach (array_keys($claimed) as $subject) {
            pg_ops_alert_claim_back('site_keeper', $subject, $now, WS_KEEPER_REPORT_RETRY);
        }
    }

    return $done;
}
