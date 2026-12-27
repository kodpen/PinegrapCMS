<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: what of a person's own talk with an assistant stays in it when
 * a channel's request reads that talk (the person chose "Remember" there,
 * assistant_talk_channel.php). A channel's members read the answer, so the
 * words of the person's memory and of their own plans are never given:
 *
 * - from the first line whose request read a record of the person's memory
 *   or a plan of theirs, every answer, until New conversation, and then no
 *   card either (the marks of ws_talk_kept_marks() in the work files);
 * - an answer that holds the title of one of the person's records;
 * - a line or a card that shows a record of the memory, by its kind.
 *
 * The person's own lines stay. A record deleted or renamed takes its title
 * with it, so the answers that held it are marked first
 * (ws_talk_kept_before()). Files only: no table or column.
 *
 * Loaded by its callers, never with the module.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_own_plans.php');

/**
 * The fewest characters of a title that is looked for: of one with several
 * words, and of a single word, which any answer may hold by itself.
 */
define('WS_TALK_KEPT_TITLE', 8);
define('WS_TALK_KEPT_WORD', 12);

/**
 * The line of a talk's current conversation from which on the answers may
 * hold the person's own words; 0 when none does.
 *
 * @param array $talk id
 * @return int message id
 */
function ws_talk_kept_since($talk)
{
    return ws_ai_own_plans_since($talk, ws_ai_own_marks());
}

/**
 * Words as titles are compared: without case (the four i's of Turkish as
 * one), emphasis marks, doubled spaces, and spaces and marks at the ends.
 * Pure.
 *
 * @param string $text
 * @return string
 */
function ws_talk_kept_words($text)
{
    $text = mb_strtolower(strtr((string) $text, array('İ' => 'i', 'I' => 'i', 'ı' => 'i', '’' => '\'', '‘' => '\'', '*' => '', '_' => '', '`' => '')), 'UTF-8');
    // An i with its dot as a mark of its own.
    $text = str_replace("i\u{0307}", 'i', $text);

    return (string) preg_replace(array('/[\s\p{Z}]+/u', '/^[\p{P}\p{S}\p{Z}]+|[\p{P}\p{S}\p{Z}]+$/u'), array(' ', ''), $text);
}

/**
 * The titles long enough to be looked for, as they are compared. Pure.
 *
 * @param string[] $titles
 * @return string[]
 */
function ws_talk_kept_titles($titles)
{
    return array_values(array_unique(array_filter(array_map('ws_talk_kept_words', (array) $titles), function ($title) {
        return mb_strlen($title, 'UTF-8') >= ((strpos($title, ' ') !== false) ? WS_TALK_KEPT_TITLE : WS_TALK_KEPT_WORD);
    })));
}

/**
 * Do these words hold one of the titles? Pure.
 *
 * @param string   $text
 * @param string[] $titles ws_talk_kept_titles()
 * @return bool
 */
function ws_talk_kept_named($text, $titles)
{
    $text = $titles ? ws_talk_kept_words($text) : '';

    foreach ((array) $titles as $title) {
        if (strpos($text, $title) !== false) {
            return true;
        }
    }

    return false;
}

/**
 * Does a line (ws_messages.kind) or a card (its kind, or the record it
 * changes) of this kind show a record of the memory? Every such kind begins
 * with "memory". Pure.
 *
 * @param string $kind
 * @return bool
 */
function ws_talk_kept_kind($kind)
{
    return strncmp((string) $kind, 'memory', 6) === 0;
}

/**
 * The titles of the person's records, expired ones and those of a paused
 * memory too: a line written before keeps them.
 *
 * @param int $user_id
 * @return string[] ws_talk_kept_titles()
 */
function ws_talk_kept_titles_of($user_id)
{
    return (((int) $user_id > 0) && ws_memory_person_ready())
        ? ws_talk_kept_titles((array) db_values("SELECT title FROM ws_channel_memory WHERE user_id = '" . (int) $user_id . "'"))
        : array();
}

/**
 * The lines of a talk a channel's request is given. Pure.
 *
 * @param array[]  $rows   ws_talk_lines()
 * @param int      $since  ws_talk_kept_since()
 * @param string[] $titles ws_talk_kept_titles()
 * @return array[]
 */
function ws_talk_kept_rows($rows, $since, $titles)
{
    return array_values(array_filter((array) $rows, function ($row) use ($since, $titles) {
        if (ws_talk_kept_kind($row['kind'] ?? '')) {
            return false;
        }

        return ((string) $row['sender_kind'] === 'user')
            || ((((int) $since <= 0) || ((int) $row['id'] < (int) $since)) && !ws_talk_kept_named($row['text'] ?? '', $titles));
    }));
}

/**
 * Is a card of the talk kept from a channel's request, by its kind or for a
 * title it holds? Pure.
 *
 * @param array    $card   ws_ai_card_view()
 * @param string   $type   the record a change's card is about, '' for another card
 * @param string[] $titles ws_talk_kept_titles()
 * @return bool
 */
function ws_talk_kept_card($card, $type, $titles)
{
    return ws_talk_kept_kind($type) || ws_talk_kept_kind($card['kind'] ?? '')
        || ws_talk_kept_named(implode("\n", array_merge(array((string) ($card['title'] ?? ''), (string) ($card['text'] ?? ''), (string) ($card['file']['name'] ?? '')), (array) ($card['rows'] ?? array()))), $titles);
}

/**
 * A card of the asker's talk as a channel's request reads it: null for one
 * that is not there or is kept in the talk, as is every card once the
 * person's own was read, and a Studio proposal.
 *
 * @param array  $asker
 * @param array  $talk
 * @param string $handle
 * @return array|null ws_ai_card_view()
 */
function ws_talk_kept_card_read($asker, $talk, $handle)
{
    $parsed = ws_ai_card_handle_parse($handle);

    if (!$parsed || ($parsed['letter'] === 's') || (ws_talk_kept_since($talk) > 0)) {
        return null;
    }

    $card = ws_ai_card_read($asker, $talk, $handle);
    $type = ($parsed['letter'] === 'c') ? (string) db_value("SELECT record_type FROM ws_ai_changes WHERE id = '" . (int) $parsed['id'] . "'") : '';

    return ($card && !ws_talk_kept_card($card, $type, ws_talk_kept_titles_of((int) $talk['created_by']))) ? $card : null;
}

/**
 * Before records of people's own memory are deleted or renamed: their
 * titles can be looked for no longer, so the first answer of each of the
 * person's talks that holds one is marked as if its request had read the
 * record. No title is kept.
 *
 * @param array[] $records ws_channel_memory rows: user_id, title
 * @return void
 */
function ws_talk_kept_before($records)
{
    $titles = array();

    foreach ((array) $records as $record) {
        if ((int) ($record['user_id'] ?? 0) > 0) {
            $titles[(int) $record['user_id']][] = (string) $record['title'];
        }
    }

    foreach (array_filter(array_map('ws_talk_kept_titles', $titles)) as $user_id => $kept) {
        $asker = ws_ai_viewer($user_id);

        foreach ($asker ? (array) db_items("SELECT id, created_by FROM ws_channels WHERE kind = 'assistant' AND created_by = '" . (int) $user_id . "'") : array() as $talk) {
            $line = ws_talk_kept_first_named($asker, $talk, $kept);
            // The request it answers, or one asked after that and before it.
            $request = ($line > 0) ? (int) db_value("SELECT id FROM ws_ai_requests WHERE channel_id = '" . (int) $talk['id'] . "' AND message_id > 0 AND message_id < '" . $line . "' ORDER BY message_id DESC, id DESC LIMIT 1") : 0;

            if ($request > 0) {
                ws_ai_own_plans_mark_read($request, 'own_memory_read');
            }
        }
    }
}

/**
 * The first answer of a talk's current conversation that holds one of these
 * titles.
 *
 * @param array    $asker
 * @param array    $talk
 * @param string[] $titles ws_talk_kept_titles()
 * @return int message id, 0 for none
 */
function ws_talk_kept_first_named($asker, $talk, $titles)
{
    $after = 0;

    do {
        $rows = ws_talk_lines($asker, $talk, " AND sender_kind = 'app' AND id > '" . $after . "'", 'ASC', 500);

        foreach ($rows as $row) {
            $after = (int) $row['id'];

            if (ws_talk_kept_named($row['text'], $titles)) {
                return $after;
            }
        }
    } while (count($rows) === 500);

    return 0;
}
