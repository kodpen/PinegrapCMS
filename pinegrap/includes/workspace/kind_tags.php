<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace: a tag that names a kind of change instead of a kind of record
 * (<#product_attribute:5>), read as words. An assistant writes one for a
 * record it knows by its kind and id; only the types of ws_tag_type_keys()
 * are drawn, so any other stayed in the text as it was typed. A kind whose
 * card is headed by a tag becomes that tag; a kind with none becomes its
 * label and number, or its record's name where the text is read by one
 * person alone who may open the record.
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
 * A text with the tags of kinds that are no tag type said in words. Pure but
 * for lang().
 *
 * @param string        $text
 * @param array         $types   ws_change_types()
 * @param callable|null $names   (type, id) => the record's name, '' for one
 *                               its reader may not open; null where others
 *                               read the text too
 * @param bool          $unknown a tag of a type nobody knows is said as "a
 *                               record" (an assistant's answer); a person's
 *                               text keeps it
 * @return string
 */
function ws_kind_tags_said($text, $types, $names = null, $unknown = false)
{
    $keys = ws_tag_type_keys();
    $offset = 0;
    $out = '';
    $text = (string) $text;

    if (!preg_match_all('/<[@#]([a-z][a-z_]{1,40}):([0-9]{1,10})>/', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        return $text;
    }

    foreach ($matches as $match) {
        $type = $match[1][0];
        $id = (int) $match[2][0];
        $kind = $types[$type] ?? null;

        if (in_array($type, $keys, true) || (($kind === null) && !$unknown)) {
            continue;
        }

        $out .= substr($text, $offset, $match[0][1] - $offset);
        $offset = $match[0][1] + strlen($match[0][0]);

        if ($kind === null) {
            $out .= lang('a record');
            continue;
        }

        if ((string) ($kind['tag'] ?? '') !== '') {
            $out .= '<#' . $kind['tag'] . ':' . $id . '>';
            continue;
        }

        $name = ($names !== null) ? trim((string) $names($type, $id)) : '';

        if ($name === '') {
            $out .= $kind['label'] . (ws_change_decision_numbered($type) ? ' #' . $id : '');
            continue;
        }

        // A name the sentence has just said is not said again.
        if (mb_strpos(mb_substr($out, -(mb_strlen($name) + 6)), $name) !== false) {
            $out = rtrim($out);
            continue;
        }

        $out .= '“' . $name . '” (' . $kind['label'] . ')';
    }

    return $out . substr($text, $offset);
}

/**
 * A record's name for one person who may open it; '' for anybody else.
 *
 * @param array  $viewer
 * @param string $type
 * @param int    $id
 * @return string
 */
function ws_answer_record_name($viewer, $type, $id)
{
    $name = ws_change_reader_name($viewer, $type, $id);

    // A kind that function does not name: whoever may change the record
    // reads its name, never a customer's.
    if (($name === '') && !ws_change_decision_private($type) && !ws_change_decision_kept($type) && ws_change_allowed($viewer, $type, $id)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
        $record = ws_change_record($type, $id);
        $name = is_array($record) ? ws_change_card_name($type, $record) : '';
    }

    return $name;
}

/**
 * An assistant's answer with no tag left that would not be drawn, and
 * without what only the assistant works with (answer_inner.php). In the
 * person's own talk a record without a tag is named to them with their
 * rights; an answer others read too says its kind and number.
 *
 * @param string $text
 * @param int    $asker_id   the person who asked, 0 for nobody
 * @param int    $channel_id where the answer is written, 0 for none
 * @return string
 */
function ws_answer_tags_said($text, $asker_id = 0, $channel_id = 0)
{
    $text = ws_answer_inner_said($text, $asker_id, $channel_id);

    if (!preg_match('/<[@#][a-z][a-z_]{1,40}:[0-9]{1,10}>/', (string) $text)) {
        return (string) $text;
    }

    $channel = ((int) $channel_id > 0) ? ws_channel((int) $channel_id) : null;
    $own = is_array($channel) && ws_channel_is_assistant_talk($channel);
    $viewer = ($own && ((int) $asker_id > 0)) ? ws_ai_viewer((int) $asker_id) : null;

    $names = !$viewer ? null : function ($type, $id) use ($viewer) {
        return ws_answer_record_name($viewer, $type, $id);
    };

    return ws_kind_tags_said($text, ws_change_types(), $names, true);
}
