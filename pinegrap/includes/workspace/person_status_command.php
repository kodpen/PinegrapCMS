<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - /mystatus (/durumum): a person sets, clears or reads their own
 * status (includes/fn/person_status.php) from the writing box, through the
 * same save as the Status dialog (ws_person_status_save()). A kind word, an
 * optional end word or time, then the note; "clear" clears it; alone it
 * shows the status in force. Every answer is to the writer alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/commands.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_status.php');

/**
 * The kind words /mystatus reads, folded (ws_command_fold()), in Turkish and
 * English. Pure.
 *
 * @return array word => kind
 */
function ws_person_status_command_kind_words()
{
    return array(
        'musait' => 'available', 'available' => 'available', 'free' => 'available',
        'mesgul' => 'busy', 'busy' => 'busy',
        'toplanti' => 'meeting', 'toplantida' => 'meeting', 'meeting' => 'meeting',
        'disarida' => 'out', 'disari' => 'out', 'out' => 'out',
        'uyuyor' => 'sleeping', 'uykuda' => 'sleeping', 'sleeping' => 'sleeping', 'asleep' => 'sleeping',
        'izinde' => 'leave', 'izin' => 'leave', 'leave' => 'leave',
    );
}

/**
 * The end words /mystatus reads, folded. Pure.
 *
 * @return array word => end
 */
function ws_person_status_command_end_words()
{
    return array(
        '30m' => '30m', '30dk' => '30m', '30min' => '30m',
        '1h' => '1h', '1s' => '1h', '1sa' => '1h', '1saat' => '1h',
        '4h' => '4h', '4s' => '4h', '4sa' => '4h', '4saat' => '4h',
        'today' => 'today', 'bugun' => 'today',
        'morning' => 'morning', 'sabah' => 'morning', 'sabaha' => 'morning',
        'suresiz' => 'none', 'noend' => 'none',
    );
}

/**
 * What a /mystatus line asks. The first word is a kind or "clear"
 * (temizle, sil); the second may be an end word or a time such as 18:00
 * (18:00'e or 18:00’e, with "until" / "kadar" around it dropped); the rest is the note,
 * as written. Pure.
 *
 * @param string $rest the line after the command's name
 * @return array action (show | clear | set | unknown), kind, end, clock (HH:MM or ''), note, word
 */
function ws_person_status_command_read($rest)
{
    $out = array('action' => 'show', 'kind' => '', 'end' => '', 'clock' => '', 'note' => '', 'word' => '');
    $words = preg_split('/\s+/u', trim((string) $rest), -1, PREG_SPLIT_NO_EMPTY);

    if (empty($words)) {
        return $out;
    }

    $first = array_shift($words);
    $folded = ws_command_fold(trim($first, " \t.,;:!"));
    $out['word'] = $first;

    if (in_array($folded, array('clear', 'temizle', 'sil'), true)) {
        $out['action'] = 'clear';

        return $out;
    }

    $kinds = ws_person_status_command_kind_words();

    if (!isset($kinds[$folded])) {
        $out['action'] = 'unknown';

        return $out;
    }

    $out['action'] = 'set';
    $out['kind'] = $kinds[$folded];

    if (!empty($words) && in_array(ws_command_fold($words[0]), array('until', 'till'), true)) {
        array_shift($words);
    }

    if (!empty($words)) {
        $word = ws_command_fold(trim($words[0], " \t.,;:!"));
        $ends = ws_person_status_command_end_words();

        if (isset($ends[$word])) {
            $out['end'] = $ends[$word];
            array_shift($words);
        } elseif (preg_match('/^([01]?[0-9]|2[0-3])[:.]([0-5][0-9])([\'’]\p{L}*)?$/u', $word, $match)) {
            $out['end'] = 'at';
            $out['clock'] = sprintf('%02d:%02d', (int) $match[1], (int) $match[2]);
            array_shift($words);

            if (!empty($words) && (ws_command_fold($words[0]) === 'kadar')) {
                array_shift($words);
            }
        }
    }

    $out['note'] = implode(' ', $words);

    return $out;
}

/**
 * The next moment the person's clock reads HH:MM: today, or tomorrow once
 * it has passed. Pure.
 *
 * @param string $clock HH:MM
 * @param int    $now
 * @param string $zone
 * @return int
 */
function ws_person_status_command_clock_until($clock, $now, $zone)
{
    if (!preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])$/', (string) $clock, $match)) {
        return 0;
    }

    $local = new DateTime('@' . (int) $now);
    $local->setTimezone(pg_person_status_zone($zone));
    $local->setTime((int) $match[1], (int) $match[2]);

    if ($local->getTimestamp() <= (int) $now) {
        $local->modify('+1 day');
        $local->setTime((int) $match[1], (int) $match[2]);
    }

    return $local->getTimestamp();
}

/**
 * The request the save takes for a read line: kind, note, and the end, a
 * time typed as 'at' with its moment. Pure.
 *
 * @param array  $read ws_person_status_command_read()
 * @param int    $now
 * @param string $zone
 * @return array kind, note, end, until
 */
function ws_person_status_command_request($read, $now, $zone)
{
    if ($read['action'] === 'clear') {
        return array('kind' => '');
    }

    $request = array('kind' => (string) $read['kind'], 'note' => (string) $read['note'], 'end' => (string) $read['end']);

    if ($read['end'] === 'at') {
        $request['until'] = ws_person_status_command_clock_until($read['clock'], $now, $zone);
    }

    return $request;
}

/**
 * The words /mystatus reads, as its answers name them, in the screen's
 * language. Pure.
 *
 * @param bool $turkish
 * @return array kinds, ends, clear
 */
function ws_person_status_command_hints($turkish)
{
    if ($turkish) {
        return array('kinds' => 'müsait, meşgul, toplantıda, dışarıda, uyuyor, izinde', 'ends' => '30dk, 1sa, 4sa, bugün, sabah, 18:00', 'clear' => 'temizle');
    }

    return array('kinds' => 'available, busy, meeting, out, sleeping, leave', 'ends' => '30m, 1h, 4h, today, morning, 18:00', 'clear' => 'clear');
}

/**
 * The refusal for a first word that is no kind.
 *
 * @return string
 */
function ws_person_status_command_unknown()
{
    $hints = ws_person_status_command_hints(ws_command_turkish());

    return lang(array('string' => 'Write a status first: {var:1}, or {var:2}.', 'vars' => array($hints['kinds'], $hints['clear'])));
}

/**
 * A status in one line: its label, the words of its end and the note in
 * quotes. Pure.
 *
 * @param array $present pg_person_status_present()
 * @return string
 */
function ws_person_status_command_line($present)
{
    $parts = array((string) $present['label']);

    if ((string) $present['until_words'] !== '') {
        $parts[] = (string) $present['until_words'];
    }

    if ((string) $present['note'] !== '') {
        $parts[] = '“' . $present['note'] . '”';
    }

    return implode(' · ', $parts);
}

/**
 * /mystatus's answer to its writer: the status in force or just set (or
 * none), then how to change it. Pure.
 *
 * @param array|null $present pg_person_status_present(), null for none
 * @param string     $done    '' (only shown), set or clear
 * @return string
 */
function ws_person_status_command_html($present, $done)
{
    $hints = ws_person_status_command_hints(ws_command_turkish());

    if ($done === 'clear') {
        $line = lang('Your status is cleared.');
    } elseif (!is_array($present)) {
        $line = lang('You have no status set.');
    } elseif ($done === 'set') {
        $line = lang(array('string' => 'Now set: {var:1}', 'vars' => ws_person_status_command_line($present)));
    } else {
        $line = lang(array('string' => 'Now: {var:1}', 'vars' => ws_person_status_command_line($present)));
    }

    return '<div class="ws-ephemeral-title">' . h(lang('Your status')) . '</div>'
        . '<div>' . h($line) . '</div>'
        . '<div class="fg-secondary">' . h(lang(array('string' => 'Status: {var:1}. When it ends: {var:2}. Then a note. {var:3} clears it.', 'vars' => array($hints['kinds'], $hints['ends'], $hints['clear'])))) . '</div>';
}

/**
 * /mystatus: offered to a team member once the status column is there.
 * Without a person, listed like the rest.
 *
 * @param array|null $viewer
 * @return bool
 */
function ws_command_gate_mystatus($viewer)
{
    if (!is_array($viewer)) {
        return true;
    }

    return !empty($viewer['member']) && function_exists('ws_person_status_ready') && ws_person_status_ready();
}

/**
 * The person's own time zone, as the save reads an end in it.
 *
 * @param array $viewer
 * @return string
 */
function ws_person_status_command_zone($viewer)
{
    $user_id = (int) ($viewer['id'] ?? 0);

    return ws_person_status_zone_name(($user_id > 0) ? (string) db_value("SELECT timezone FROM user WHERE user_id = '" . $user_id . "'") : '');
}

/**
 * /mystatus: sets, clears or shows the writer's own status through
 * ws_person_status_save(), the Status dialog's save, with its refusals. The
 * answer is the writer's alone and carries the status, so the screen's marks
 * and the account menu's row follow it.
 *
 * @return array
 */
function ws_command_run_mystatus($viewer, $channel, $rest)
{
    $read = ws_person_status_command_read($rest);

    if ($read['action'] === 'unknown') {
        return array('type' => 'error', 'error' => ws_person_status_command_unknown());
    }

    if ($read['action'] === 'show') {
        return array('type' => 'ephemeral', 'html' => ws_person_status_command_html(ws_person_status_get((int) $viewer['id']), ''));
    }

    $result = ws_person_status_save($viewer, ws_person_status_command_request($read, time(), ws_person_status_command_zone($viewer)));

    if (!$result['ok']) {
        return array('type' => 'error', 'error' => $result['error']);
    }

    return array(
        'type'          => 'ephemeral',
        'html'          => ws_person_status_command_html($result['value'], $read['action']),
        'person_status' => $result['value'],
        'person_status_set' => true,
    );
}

/**
 * /mystatus's live line: the status Enter will set, or that it will clear,
 * with the save's own refusal as a warning.
 *
 * @return array line, warnings
 */
function ws_command_live_mystatus($viewer, $channel, $rest)
{
    $out = array('line' => '', 'warnings' => array());
    $read = ws_person_status_command_read($rest);

    if ($read['action'] === 'show') {
        return $out;
    }

    if ($read['action'] === 'unknown') {
        $out['warnings'][] = ws_person_status_command_unknown();

        return $out;
    }

    if ($read['action'] === 'clear') {
        $out['line'] = lang('Will clear your status');

        return $out;
    }

    $check = ws_person_status_save_check($viewer, ws_person_status_command_request($read, time(), ws_person_status_command_zone($viewer)));

    if (!$check['ok']) {
        $out['warnings'][] = $check['error'];

        return $out;
    }

    $out['line'] = lang(array('string' => 'Will set your status: {var:1}', 'vars' => ws_person_status_command_line($check['present'])));

    return $out;
}
