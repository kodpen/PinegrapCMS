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
 * person alone who may open the record. A tag an assistant wrote with
 * &lt; and &gt;, or without its brackets, is read as the tag it is.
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
 * An assistant's text with a tag it wrote as &lt;#product:203&gt; or as
 * #product:204 read as the tag it is. Where the record's name stands beside
 * such a tag already, the tag goes, with the brackets it stood alone in.
 * Only a known type before a number is read so: a colour, a hashtag, code
 * and an address stay. A second pass changes nothing. Pure but for the
 * callable.
 *
 * @param string        $text
 * @param callable|null $names (tokens) => "type:id" => the names it may stand
 *                             beside; null where nobody is asked. Called only
 *                             for a text with a tag to look at
 * @param bool          $all   a tag written right goes beside its name too: a
 *                             text whose tags are read as words, not as links
 * @return string
 */
function ws_loose_tags_read($text, $names = null, $all = false)
{
    $text = (string) $text;
    $types = '([@#])(' . ws_token_types_pattern() . '):([1-9][0-9]{0,9})';
    $open = '&(?:amp;)?lt;';
    $close = '&(?:amp;)?gt;';
    $loose = '(?:<|' . $open . ')' . $types . '(?:>|' . $close . ')'
        . '|(?<![\p{L}\p{N}_#@\/&;=?.:<\-])' . $types . '(?![\p{L}\p{N}_:\/<\-]|[.,][0-9]|' . $close . ')';

    // The marks that hold a kept part's place are not in the text itself.
    if ((strpos($text, "\x02") !== false) || !preg_match('/' . $loose . '/u', $text)) {
        return $text;
    }

    $kept = array();
    $held = preg_replace_callback(ws_answer_inner_kept_pattern(), function ($match) use (&$kept) {
        if ($match[0][0] === '<') {
            return $match[0];
        }

        $kept[] = $match[0];

        return "\x02" . (count($kept) - 1) . "\x03";
    }, $text);

    if (!is_string($held) || !preg_match_all('/' . $loose . '/u', $held, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        return $text;
    }

    $found = array();

    foreach ($matches as $match) {
        $at = (($match[1][0] ?? '') !== '') ? 1 : 4;
        $token = array('sigil' => $match[$at][0], 'type' => $match[$at + 1][0], 'id' => (int) $match[$at + 2][0]);
        $tag = '<' . $token['sigil'] . $token['type'] . ':' . $token['id'] . '>';

        // Written right, or a person with # or a record with @, which is no tag.
        if (((!$all || ($names === null)) && ($match[0][0] === $tag))
            || (($token['sigil'] === '@') !== in_array($token['type'], array('user', 'dept', 'app'), true))) {
            continue;
        }

        $found[] = array('from' => $match[0][1], 'to' => $match[0][1] + strlen($match[0][0]), 'tag' => $tag, 'token' => $token);
    }

    if (!$found) {
        return $text;
    }

    $beside = ($names !== null) ? (array) $names(array_column($found, 'token')) : array();
    $out = '';
    $offset = 0;

    foreach ($found as $one) {
        $before = $out . substr($held, $offset, $one['from'] - $offset);
        $after = substr($held, $one['to']);
        $offset = $one['to'];
        $bare = $before;
        $rest = $after;
        $alone = preg_match('/[ \t]*([(\[])[ \t]*$/', $before, $left) && preg_match('/^[ \t]*[)\]]/', $after, $right)
            && (strpos($right[0], ($left[1] === '(') ? ')' : ']') !== false);

        if ($alone) {
            $bare = substr($before, 0, -strlen($left[0]));
            $rest = substr($after, strlen($right[0]));
        }

        $stands = ws_loose_tag_named($bare, $rest, (array) ($beside[$one['token']['type'] . ':' . $one['token']['id']] ?? array()));

        if ($stands === '') {
            $out = $before . $one['tag'];
            continue;
        }

        $offset = strlen($held) - strlen($rest);

        if ($stands === 'before') {
            $out = rtrim($bare, " \t");
            continue;
        }

        // The words after it stand where the tag began.
        $out = $bare . (($alone && ($bare !== '') && !preg_match('/\s$/', $bare)) ? ' ' : '');
        $offset += strlen($rest) - strlen(ltrim($rest, " \t"));
    }

    return (string) preg_replace_callback("/\x02([0-9]+)\x03/", function ($match) use ($kept) {
        return $kept[(int) $match[1]] ?? '';
    }, $out . substr($held, $offset));
}

/**
 * On which side of a tag one of its record's names stands, quotes and marks
 * between them or an ending after an apostrophe allowed. Pure.
 *
 * @param string   $before
 * @param string   $after
 * @param string[] $names
 * @return string 'before', 'after' or ''
 */
function ws_loose_tag_named($before, $after, $names)
{
    foreach ($names as $name) {
        $name = trim((string) $name);

        if ($name === '') {
            continue;
        }

        $name = preg_quote($name, '/');

        if (preg_match('/(?<![\p{L}\p{N}_])' . $name . '(?:[\'’]\p{L}{1,6})?["“”\'’*_»]*[ \t]*$/iu', $before)) {
            return 'before';
        }

        if (preg_match('/^[ \t]*["“”\'‘*_«]*' . $name . '(?![\p{L}\p{N}_])/iu', $after)) {
            return 'after';
        }
    }

    return '';
}

/**
 * The names a person reads for records, for ws_loose_tags_read(); a record
 * they may not open has none.
 *
 * @param int     $person_id 0 for nobody
 * @param array[] $tokens    ws_tokens() rows
 * @return array "type:id" => names
 */
function ws_loose_tag_names($person_id, $tokens)
{
    $viewer = ((int) $person_id > 0) ? ws_ai_viewer((int) $person_id) : null;

    return $viewer ? ws_loose_tag_labels(ws_refs_resolve($viewer, $tokens)) : array();
}

/**
 * The names a text may write beside the tag of a record its reader may open.
 * Pure.
 *
 * @param array $refs ws_refs_resolve()
 * @return array "type:id" => names
 */
function ws_loose_tag_labels($refs)
{
    $out = array();

    foreach ((array) $refs as $key => $ref) {
        if (empty($ref['known'])) {
            continue;
        }

        $label = (string) $ref['label'];
        // A task's label is its number and its title; # and @ are signs.
        $out[$key] = array_merge(array($label, ltrim($label, '#@')), ($ref['type'] === 'task') ? array_slice(explode(' · ', $label, 2), 1) : array());
    }

    return $out;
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
    $text = ws_loose_tags_read($text, function ($tokens) use ($asker_id) {
        return ws_loose_tag_names((int) $asker_id, $tokens);
    });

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
