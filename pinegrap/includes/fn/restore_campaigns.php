<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a restored backup says about its campaigns that were not finished: a
 * backup knows nothing of what was sent after it was taken, so they may go to
 * the same people again. Loaded by install/index.php.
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
 * The campaigns of the site's tables that can still go out. Campaigns are
 * counted, not recipients: a group filled by a rule is read when it is sent.
 *
 * @param int $now
 * @return array email, automatic, sms => array(open, paused); sms has the half
 *               sent ones among the open as a third number
 */
function pg_restore_campaigns_counts($now)
{
    $counts = array('email' => array(0, 0), 'automatic' => array(0, 0), 'sms' => array(0, 0, 0));

    foreach ((array) db_items("SELECT type, status, COUNT(*) AS number FROM email_campaigns WHERE status IN ('ready', 'paused') GROUP BY type, status") as $row) {
        $counts[((string) $row['type'] === 'automatic') ? 'automatic' : 'email'][((string) $row['status'] === 'paused') ? 1 : 0] += (int) $row['number'];
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/sms_campaigns.php');

    // Without a provider account no text message leaves the site.
    if (!pg_sms_campaigns_ready() || !pg_sms_ready()) {
        return $counts;
    }

    // Queued is half sent while a message of it still waits in the queue, or
    // while the mark of a run cut off before the last number stands.
    $ready = array_map('intval', (array) db_values("SELECT id FROM sms_campaigns WHERE status = 'ready'"));
    $started = array_diff(array_unique(array_map('intval', array_merge(
        (array) db_values("SELECT DISTINCT SUBSTRING_INDEX(SUBSTRING_INDEX(reference, ':', 2), ':', -1) FROM sms_outbox WHERE status = 'queued' AND reference LIKE 'smscampaign:%' AND (expires_at = 0 OR expires_at > " . (int) $now . ")"),
        (array) db_values("SELECT c.id FROM sms_campaigns c INNER JOIN config_text t ON t.name = CONCAT('" . e(rtrim(pg_sms_campaign_queueing_name(0), '0')) . "', c.id) WHERE c.status = 'queued' AND c.queued_at > " . ((int) $now - pg_sms_campaign_expiry()))
    ))), $ready);

    $counts['sms'] = array(
        count($ready) + count($started),
        (int) db_value("SELECT COUNT(*) FROM sms_campaigns WHERE status = 'paused'"),
        count($started),
    );

    return $counts;
}

/**
 * Whether a data/config.php switches the e-mail campaign job on. The file is
 * read, not the constant: the request that restores a backup over a site may
 * still run with the settings of the file it has just replaced. Pure.
 *
 * @param string $content the file's text
 * @return bool
 */
function pg_restore_campaigns_job_on($content)
{
    if (!preg_match('/^[ \t]*define\(\s*[\'"]EMAIL_CAMPAIGN_JOB[\'"]\s*,\s*[\'"]?([A-Za-z0-9]*)[\'"]?\s*\)/mi', (string) $content, $match)) {
        return false;
    }

    return email_campaign_job_value_enabled($match[1]);
}

/**
 * The rows of the warning, one for each kind that has campaigns. Pure.
 *
 * @param array $counts pg_restore_campaigns_counts()'s answer
 * @param bool  $job_on whether the e-mail campaign job is on
 * @return array of array(icon, name, number, line, url)
 */
function pg_restore_campaigns_rows(array $counts, $job_on)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_sends.php');

    $kinds = array(
        'email' => array('bi-megaphone', lang('E-mail campaigns'), array('channel' => 'email', 'source' => 'campaign')),
        'automatic' => array('bi-envelope-arrow-up', lang('Automatic e-mails'), array('channel' => 'email', 'source' => 'profile')),
        'sms' => array('bi-chat-dots', lang('SMS campaigns'), array('channel' => 'sms', 'source' => 'campaign')),
    );

    $rows = array();

    foreach ($kinds as $kind => $words) {
        $open = isset($counts[$kind][0]) ? (int) $counts[$kind][0] : 0;
        $paused = isset($counts[$kind][1]) ? (int) $counts[$kind][1] : 0;

        if (($open + $paused) === 0) {
            continue;
        }

        $line = array();

        if ($open > 0) {
            if ($kind === 'sms') {
                $line[] = lang('The general job can send these without anyone pressing Send.');
            } elseif ($job_on) {
                $line[] = lang('The campaign job is on: it can send these without anyone pressing Send.');
            } else {
                $line[] = lang('The campaign job is off: these go out only when a person sends them.');
            }
        }

        // The Sends list calls such a campaign Completed: all its messages are
        // in the queue.
        if (!empty($counts[$kind][2])) {
            $line[] = lang(array('string' => 'Half sent: {var:1}.', 'vars' => array((int) $counts[$kind][2])));
        }

        if ($paused > 0) {
            $line[] = lang(array('string' => 'Paused, waiting for a person: {var:1}.', 'vars' => array($paused)));
        }

        $rows[] = array(
            'icon' => $words[0],
            'name' => $words[1],
            'number' => $open + $paused,
            'line' => implode(' ', $line),
            'url' => pg_messages_sends_url($words[2] + array('state' => '', 'period' => '90')),
        );
    }

    return $rows;
}

/**
 * How many of each kind, in one line for the run's list. Pure.
 *
 * @param array $rows pg_restore_campaigns_rows()'s answer
 * @return string
 */
function pg_restore_campaigns_line(array $rows)
{
    $parts = array();

    foreach ($rows as $row) {
        $parts[] = $row['name'] . ': ' . $row['number'];
    }

    return implode(', ', $parts);
}

/**
 * The warning under the result of a restore, '' when no campaign waits. Pure.
 *
 * @param array  $rows pg_restore_campaigns_rows()'s answer
 * @param string $base the panel's address, with its last slash
 * @return string HTML
 */
function pg_restore_campaigns_html(array $rows, $base)
{
    if (count($rows) === 0) {
        return '';
    }

    $html = '';

    foreach ($rows as $row) {
        $name = $row['name'] . ': ' . $row['number'];

        $html .= '<div class="pg-value-row">'
            . '<span class="pg-icon-tile pg-tone-gray" aria-hidden="true"><i class="bi ' . h($row['icon']) . '"></i></span>'
            . '<span class="pg-value-row-text"><span class="pg-value-row-name">' . h($name) . '</span><span class="pg-value-row-line">' . h($row['line']) . '</span></span>'
            . '<a class="pg-button pg-button-quiet pg-button-sm" href="' . h($base . $row['url']) . '" target="_blank" aria-label="' . h(lang('Open the list') . ': ' . $row['name']) . '">' . h(lang('Open the list')) . '</a>'
            . '</div>';
    }

    return '<div class="alert theme-warning d-flex gap-3 align-items-start mb-0 small" id="pg_install_campaigns">'
        . '<i class="bi bi-send-exclamation" aria-hidden="true"></i>'
        . '<div class="flex-grow-1 text-break"><b>' . h(lang('Some campaigns may be sent again')) . '</b><br>'
        . h(lang('They were not finished when this backup was taken. The backup does not know what was sent after that, so people who already got one may get it again. Check them before they are sent.')) . '</div>'
        . '</div>'
        . '<div class="pg-card-inner">' . $html . '</div>';
}
