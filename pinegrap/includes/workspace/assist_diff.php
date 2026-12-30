<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the difference drawer of an assistant's proposal: "See the
 * difference" on a proposal row of the work card (assist_card.php). The
 * drawer is drawn on the server for the reader, from the change, the job's
 * log and the record: its head (the record, its kind, address and last
 * edit, the proposal's place among the card's proposals), a tab for each
 * changed field, the value on the site now beside the proposed one with
 * the changed words marked, the reason, where the assistant looked and the
 * rule it followed, and the foot (Approve and apply, Edit, Dismiss, Open
 * the record).
 *
 * Edit lets a person who may approve the proposal change a proposed value
 * while it waits: the value is checked as the proposal was and kept on the
 * change, and the job's log gets an edited line, so the card's row says
 * the change was edited once it is approved.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The words one side may hold before the middle of a long text is laid
// against the other as one block: the comparison grows with the product of
// the two sides' word counts.
define('WS_ASSIST_DIFF_CELLS', 4000000);

/**
 * A text cut into words and the spaces between them, each a token of its
 * own, so the marks fall on words and the spaces keep their place. Pure.
 *
 * @param string $text
 * @return string[]
 */
function ws_assist_diff_tokens($text)
{
    $tokens = preg_split('/(\s+)/u', (string) $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);

    return is_array($tokens) ? $tokens : array((string) $text);
}

/**
 * Adds a token to a side's segments, joining it to the segment before when
 * both are of the same kind. Pure.
 *
 * @param array[] $segments
 * @param string  $kind  same | del | ins
 * @param string  $text
 * @return array[]
 */
function ws_assist_diff_push($segments, $kind, $text)
{
    $last = count($segments) - 1;

    if (($last >= 0) && ($segments[$last]['kind'] === $kind)) {
        $segments[$last]['text'] .= $text;
    } else {
        $segments[] = array('kind' => $kind, 'text' => $text);
    }

    return $segments;
}

/**
 * The words that changed between the value on the site and the proposed
 * one: each side as segments (kind same, del on the site's side, ins on
 * the proposal's), and how many changed places there are. Spaces only
 * between two changed words are marked with them. A long text keeps the
 * words both ends share and lays its middle against the other side's as
 * one block when it is too long to compare word by word. Pure.
 *
 * @param string $from
 * @param string $to
 * @return array from (segments), to (segments), count
 */
function ws_assist_diff_words($from, $to)
{
    $a = ws_assist_diff_tokens($from);
    $b = ws_assist_diff_tokens($to);
    $head = 0;

    while (($head < count($a)) && ($head < count($b)) && ($a[$head] === $b[$head])) {
        $head++;
    }

    $tail = 0;

    while (($tail < count($a) - $head) && ($tail < count($b) - $head) && ($a[count($a) - 1 - $tail] === $b[count($b) - 1 - $tail])) {
        $tail++;
    }

    $mid_a = array_slice($a, $head, count($a) - $head - $tail);
    $mid_b = array_slice($b, $head, count($b) - $head - $tail);
    $ops = array();

    if (count($mid_a) * count($mid_b) > WS_ASSIST_DIFF_CELLS) {
        foreach ($mid_a as $token) {
            $ops[] = array('del', $token);
        }

        foreach ($mid_b as $token) {
            $ops[] = array('ins', $token);
        }
    } else {
        $ops = ws_assist_diff_ops($mid_a, $mid_b);
    }

    $all = array();

    foreach (array_slice($a, 0, $head) as $token) {
        $all[] = array('same', $token);
    }

    $all = array_merge($all, $ops);

    foreach (array_slice($a, count($a) - $tail) as $token) {
        $all[] = array('same', $token);
    }

    $all = ws_assist_diff_spaces($all);
    $out = array('from' => array(), 'to' => array(), 'count' => 0);
    $open = false;

    foreach ($all as $op) {
        if ($op[0] !== 'ins') {
            $out['from'] = ws_assist_diff_push($out['from'], $op[0], $op[1]);
        }

        if ($op[0] !== 'del') {
            $out['to'] = ws_assist_diff_push($out['to'], $op[0], $op[1]);
        }

        // A changed place is a run of changed words, whatever its side.
        if (($op[0] !== 'same') && !$open) {
            $out['count']++;
        }

        $open = ($op[0] !== 'same');
    }

    return $out;
}

/**
 * The steps from one list of tokens to the other by their longest common
 * part: same, del and ins in reading order, a removal before the insertion
 * that takes its place. Pure.
 *
 * @param string[] $a
 * @param string[] $b
 * @return array[] each array(kind, token)
 */
function ws_assist_diff_ops($a, $b)
{
    $n = count($a);
    $m = count($b);
    $length = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));

    for ($i = $n - 1; $i >= 0; $i--) {
        for ($j = $m - 1; $j >= 0; $j--) {
            $length[$i][$j] = ($a[$i] === $b[$j]) ? $length[$i + 1][$j + 1] + 1 : max($length[$i + 1][$j], $length[$i][$j + 1]);
        }
    }

    $ops = array();
    $i = 0;
    $j = 0;

    while (($i < $n) || ($j < $m)) {
        if (($i < $n) && ($j < $m) && ($a[$i] === $b[$j])) {
            $ops[] = array('same', $a[$i]);
            $i++;
            $j++;
        } elseif (($i < $n) && (($j >= $m) || ($length[$i + 1][$j] >= $length[$i][$j + 1]))) {
            $ops[] = array('del', $a[$i]);
            $i++;
        } else {
            $ops[] = array('ins', $b[$j]);
            $j++;
        }
    }

    return $ops;
}

/**
 * A space kept by both sides between two changed words joins their marks,
 * so "89,90 TL" changed to "104,90 TL" is one place, not two; the removed
 * words come before the inserted ones of a place. Pure.
 *
 * @param array[] $ops
 * @return array[]
 */
function ws_assist_diff_spaces($ops)
{
    $count = count($ops);

    for ($i = 1; $i < $count - 1; $i++) {
        if (($ops[$i][0] === 'same') && (trim($ops[$i][1]) === '') && ($ops[$i - 1][0] !== 'same') && ($ops[$i + 1][0] !== 'same')) {
            $ops[$i] = array('both', $ops[$i][1]);
        }
    }

    // Each run of changed tokens: its removed words, then its inserted ones.
    $out = array();
    $run = array('del' => array(), 'ins' => array());
    $flush = function () use (&$out, &$run) {
        foreach ($run['del'] as $token) {
            $out[] = array('del', $token);
        }

        foreach ($run['ins'] as $token) {
            $out[] = array('ins', $token);
        }

        $run = array('del' => array(), 'ins' => array());
    };

    foreach ($ops as $op) {
        if ($op[0] === 'same') {
            $flush();
            $out[] = $op;
            continue;
        }

        if ($op[0] === 'both') {
            $run['del'][] = $op[1];
            $run['ins'][] = $op[1];
            continue;
        }

        $run[$op[0]][] = $op[1];
    }

    $flush();

    return $out;
}

/**
 * A value as the drawer lays it out: a text keeps its paragraphs (a break,
 * a closed paragraph or a line ends one, a blank line between them), markup
 * and runs of spaces go; any
 * other kind is shown as the card shows it, uncut. Pure but for lang() and
 * the form a file's field is of.
 *
 * @param string $type
 * @param string $name
 * @param array  $field ws_change_field()
 * @param mixed  $value
 * @param int    $record_id the record changed (ws_change_show())
 * @return string
 */
function ws_assist_diff_text($type, $name, $field, $value, $record_id = 0)
{
    // A form record's files by the labels of their fields, as on the card.
    if ($field[0] === 'record_files') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_record_title.php');
        $value = ws_change_answers_by_label($value, ws_change_form_known(ws_change_form_id_of(array('record_id' => $record_id), array()))['fields']);
    }

    if (($field[0] === 'answers') && is_array($value) && $value) {
        return ws_assist_diff_answers($value);
    }

    if (!in_array($field[0], array('text', 'long', 'email'), true) || is_array($value)) {
        return ws_change_show($type, $name, $value, 60000, $record_id);
    }

    // A name whole: "<M>" in it is no markup.
    $name_text = ws_change_name_value(ws_change_types()[$type] ?? array(), $field, $value);

    if ($name_text !== null) {
        return $name_text;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_plain_fields.php');

    if (ws_plain_field_sort($type, $name) === 'plain') {
        return trim(str_replace("\r\n", "\n", (string) $value));
    }

    return ws_assist_diff_lines($value);
}

/**
 * A submission's answers in the drawer, each from a line of its own after
 * its field's name: one that holds HTML by its paragraphs, any other as it
 * is stored, its lines kept.
 *
 * @param array $answers field name => answer
 * @return string
 */
function ws_assist_diff_answers($answers)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_plain_fields.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
    $pointed = ws_answers_pointed_names($answers);
    $out = array();

    foreach ($answers as $name => $answer) {
        $answer = is_scalar($answer) ? (string) ($pointed[(string) $answer] ?? $answer) : '';
        // Where a line of HTML ends in its source says nothing to a reader.
        $text = (count(ws_plain_field_tags($answer)) > 0)
            ? ws_assist_diff_lines(preg_replace('/\s+/u', ' ', $answer) ?? $answer)
            : str_replace("\r\n", "\n", ws_change_name_text($answer));
        $out[] = $name . ': ' . (($text === '') ? '—' : $text);
    }

    return implode("\n\n", $out);
}

/**
 * A text's words, a paragraph or a line of it apart from the next, without
 * its markup. Pure.
 *
 * @param mixed $value
 * @return string
 */
function ws_assist_diff_lines($value)
{
    $text = html_entity_decode(ws_assist_diff_untag(ws_change_blocks_apart($value)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $lines = array();

    foreach (preg_split('/\R/u', $text) as $line) {
        $line = trim((string) preg_replace('/[^\S\n]+/u', ' ', $line));

        if ($line !== '') {
            $lines[] = $line;
        }
    }

    // A blank line between paragraphs, as the site shows them apart.
    return implode("\n\n", $lines);
}

/**
 * A text without its tags and comments. Only a "<" that opens a tag (a
 * letter or "/" and a letter after it, closed by ">") or a comment is
 * dropped: strip_tags() cuts "Size<10cm" or "x<y" at the "<" and drops the
 * rest, so a change after it would not show on either side. Pure.
 *
 * @param string $text
 * @return string
 */
function ws_assist_diff_untag($text)
{
    $out = preg_replace('~<!--.*?(-->|$)|<\s*/?\s*[a-z][a-z0-9:-]*(\s[^<>]*)?/?\s*>~isu', '', (string) $text);

    // Text that is not UTF-8: the tags dropped byte by byte.
    if ($out === null) {
        $out = preg_replace('~<!--.*?(-->|$)|<\s*/?\s*[a-z][a-z0-9:-]*(\s[^<>]*)?/?\s*>~is', '', (string) $text);
    }

    return (string) $out;
}

/**
 * Whether a field's proposed value may be typed again in the drawer: the
 * kinds a single box holds. Pure.
 *
 * @param array $field
 * @return bool
 */
function ws_assist_diff_editable($field)
{
    return in_array($field[0], array('text', 'long', 'email', 'int', 'decimal'), true);
}

/**
 * The tabs of a change, one a changed field: its label, the value on the
 * site now (the record's, the proposal's own "from" where the record
 * cannot be read) and the proposed one, the words marked, how many places
 * changed, and whether it may be typed again. Pure but for lang().
 *
 * @param string     $type
 * @param string     $action
 * @param array[]    $fields ws_ai_changes.fields (name, from, to)
 * @param array|null $record ws_change_record(), null when gone or new
 * @param int        $record_id the record changed (ws_change_show())
 * @param string[]   $shown  field => its new value as the card gives it to
 *                           this reader (ws_change_reader_shown())
 * @return array[]
 */
function ws_assist_diff_tabs($type, $action, $fields, $record, $record_id = 0, $shown = array())
{
    $types = ws_change_types();
    $tabs = array();

    if (!isset($types[$type])) {
        return $tabs;
    }

    // A translation: a tab a language, its texts beside their source.
    if (isset(ws_assist_tr_kinds()[$type])) {
        pg_tr_load();

        return ws_assist_tr_diff_tabs($types, $type, $fields, $record, pg_tr_language_label(pg_tr_source_language()));
    }

    // A page's words: one tab, its texts a paragraph each (assist_page_text.php).
    $words = ws_assist_pt_diff_tabs($fields, $type);

    if ($words !== null) {
        return $words;
    }

    // A redirect: the address and the page it is sent to (assist_upkeep.php).
    $redirect = ws_assist_up_diff_tabs($type, $fields, $record);

    if ($redirect !== null) {
        return $redirect;
    }

    foreach ((array) $fields as $item) {
        $name = (string) ($item['name'] ?? '');
        $field = ws_change_field($types[$type], $name);

        if ($field === null) {
            continue;
        }

        $now = $item['from'] ?? '';

        if (is_array($record) && ($action === 'update') && ($field[3] !== '')) {
            $now = ws_change_current_value($field, $record);
        }

        $from = in_array($action, array('update', 'delete'), true) ? ws_assist_diff_text($type, $name, $field, $now, $record_id) : '';
        $to = ($action === 'delete') ? '' : ws_assist_diff_text($type, $name, $field, $item['to'] ?? '', $record_id);

        // A checklist item by its words, which are not typed again here:
        // they tell which item the number meant (change_moves.php).
        $is_item = ws_change_is_item($type, $name);

        if ($is_item) {
            $from = '';
            $to = ws_change_item_show($type, $item, 60000);
        }

        $to = (string) ($shown[$name] ?? $to);

        $diff = ws_assist_diff_words($from, $to);

        $tabs[] = array(
            'name'     => $name,
            'label'    => ws_change_measure_label($field),
            'diff'     => $diff,
            'count'    => max(1, (int) $diff['count']),
            'editable' => ($action !== 'delete') && !$is_item && ws_assist_diff_editable($field),
            'raw'      => is_array($item['to'] ?? null) ? '' : (string) ws_change_measure_box($field, $item['to'] ?? ''),
            'long'     => ($field[0] === 'long'),
        );
    }

    return $tabs;
}

/**
 * Where the assistant looked for a record: the titles of the records read
 * in its item's turn, then the memory entries the job read that the reader
 * may read, each once. Pure.
 *
 * @param array[]  $lines  ws_assist_log_lines()
 * @param int      $item   the record's item
 * @param string[] $memory the readable memory entries' titles
 * @return string[]
 */
function ws_assist_diff_looked($lines, $item, $memory)
{
    $out = array();

    foreach ((array) $lines as $line) {
        $title = trim((string) ($line['values']['title'] ?? ''));

        if (((string) ($line['kind'] ?? '') === 'record_read') && ((int) $item > 0) && ((int) ($line['item'] ?? 0) === (int) $item) && ($title !== '')) {
            $out[$title] = $title;
        }
    }

    foreach ((array) $memory as $title) {
        $title = trim((string) $title);

        if ($title !== '') {
            $out[$title] = $title;
        }
    }

    return array_values($out);
}

/**
 * The rule the assistant followed for a record: the last rule line its
 * proposals gave (propose_change's rule), '' for none. A product's stock
 * is proposed on the product's tag. Pure.
 *
 * @param array[] $lines ws_assist_log_lines()
 * @param string  $type  the change's kind
 * @param string  $tag   the kind's tag
 * @param int     $id
 * @return string
 */
function ws_assist_diff_rule($lines, $type, $tag, $id)
{
    $rule = '';

    foreach ((array) $lines as $line) {
        $values = (array) ($line['values'] ?? array());

        if (((string) ($line['kind'] ?? '') === 'rule') && ((int) ($values['record_id'] ?? 0) === (int) $id)
            && in_array((string) ($values['record_type'] ?? ''), array((string) $type, (string) $tag), true)) {
            $rule = trim((string) ($values['rule'] ?? ''));
        }
    }

    return $rule;
}

/**
 * The changes of a job a person typed again before deciding. Pure.
 *
 * @param array[] $lines ws_assist_log_lines()
 * @return int[] change id => change id
 */
function ws_assist_diff_edited_ids($lines)
{
    $out = array();

    foreach ((array) $lines as $line) {
        $change = (int) ($line['values']['change'] ?? 0);

        if (((string) ($line['kind'] ?? '') === 'edited') && ($change > 0)) {
            $out[$change] = $change;
        }
    }

    return $out;
}

/**
 * A change's place among the card's proposals: its number, how many there
 * are, and the ones before and after it (0 at either end). Pure.
 *
 * @param int[] $ids the proposals in the card's order
 * @param int   $id
 * @return array index (from 1), total, prev, next
 */
function ws_assist_diff_place($ids, $id)
{
    $ids = array_values(array_map('intval', (array) $ids));
    $at = array_search((int) $id, $ids, true);

    if ($at === false) {
        return array('index' => 0, 'total' => count($ids), 'prev' => 0, 'next' => 0);
    }

    return array(
        'index' => $at + 1,
        'total' => count($ids),
        'prev'  => ($at > 0) ? $ids[$at - 1] : 0,
        'next'  => ($at < count($ids) - 1) ? $ids[$at + 1] : 0,
    );
}

/**
 * When a record was last edited and by whom, from the columns the site's
 * tables keep it in; 0 where it keeps none. Pure.
 *
 * @param array|null $record
 * @return array time, user (id)
 */
function ws_assist_diff_last_edit($record)
{
    $record = (array) $record;
    $time = 0;
    $user = 0;

    foreach (array('page_timestamp', 'last_modified_timestamp', 'timestamp', 'updated_at') as $column) {
        if ((int) ($record[$column] ?? 0) > 0) {
            $time = (int) $record[$column];
            break;
        }
    }

    foreach (array('page_user', 'last_modified_user_id', 'user', 'updated_by') as $column) {
        if ((int) ($record[$column] ?? 0) > 0) {
            $user = (int) $record[$column];
            break;
        }
    }

    return array('time' => $time, 'user' => $user);
}

/**
 * The record's address on the site: the path of its link where the link
 * goes to the site, not to the panel; '' otherwise. Pure.
 *
 * @param string $url
 * @param string $panel the panel's path (OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY)
 * @return string
 */
function ws_assist_diff_address($url, $panel)
{
    $url = (string) $url;

    if (($url === '') || (($panel !== '') && (strpos($url, (string) $panel) === 0))) {
        return '';
    }

    $path = parse_url($url, PHP_URL_PATH);

    return is_string($path) ? rawurldecode($path) : '';
}

/**
 * Why a person may not type a proposed value again, '' when they may: the
 * change still waits, the person may approve it (a decider of the box, or
 * the person who asked where the box names none), nobody has approved it
 * yet, and the field is one of the change's that a box can hold. Pure but
 * for lang().
 *
 * @param array  $change    ws_ai_changes (status, action, record_type, fields)
 * @param array  $entry     its ws_changes_map() entry for the person, deciders applied
 * @param string $name      the field
 * @param int    $approvals approvals already given
 * @return string
 */
function ws_assist_diff_edit_refusal($change, $entry, $name, $approvals)
{
    if ((string) ($change['status'] ?? '') !== 'pending') {
        return lang('Somebody has already decided about this proposal.');
    }

    if (empty($entry['can_apply']) || !empty($entry['hidden'])) {
        return lang('Only a person who may approve this proposal can edit it.');
    }

    if ((int) $approvals > 0) {
        return lang('This proposal already has an approval: approve or dismiss it as it is.');
    }

    $types = ws_change_types();
    $type = (string) ($change['record_type'] ?? '');
    $field = isset($types[$type]) ? ws_change_field($types[$type], (string) $name) : null;
    $listed = false;

    foreach ((array) json_decode((string) ($change['fields'] ?? ''), true) as $item) {
        $listed = $listed || ((string) ($item['name'] ?? '') === (string) $name);
    }

    if (!$field || !$listed || ((string) ($change['action'] ?? '') === 'delete') || ws_change_is_item($type, $name) || !ws_assist_diff_editable($field)) {
        return lang('This field cannot be edited here.');
    }

    return '';
}

/**
 * A change's fields with one proposed value replaced, the value on the
 * site kept. Pure.
 *
 * @param array[] $fields ws_ai_changes.fields
 * @param string  $name
 * @param mixed   $to
 * @return array[]
 */
function ws_assist_diff_fields_with($fields, $name, $to)
{
    $out = array();

    foreach ((array) $fields as $item) {
        if ((string) ($item['name'] ?? '') === (string) $name) {
            $item['to'] = $to;
        }

        $out[] = $item;
    }

    return $out;
}

/**
 * A change of an assistant's job, with the job and the reader's entry for
 * it, when the reader reads the job's report channel; null otherwise.
 *
 * @param array $viewer
 * @param int   $change_id
 * @return array|null change, job, entry
 */
function ws_assist_diff_context($viewer, $change_id)
{
    if (!ws_changes_ready() || !function_exists('ws_assist_ready') || !ws_assist_ready()) {
        return null;
    }

    $change = db_item("SELECT * FROM ws_ai_changes WHERE id = '" . (int) $change_id . "' AND assist_job_id > 0");
    $job = is_array($change) ? ws_assist_job((int) $change['assist_job_id']) : null;
    $channel = $job ? ws_channel((int) $job['channel_id']) : null;

    if (!$job || !$channel || !ws_can_read_channel($viewer, $channel)) {
        return null;
    }

    $entries = array();

    foreach ((array) (ws_changes_map($viewer, array((int) $change['message_id']))[(int) $change['message_id']] ?? array()) as $entry) {
        $entries[(int) $entry['id']] = $entry;
    }

    $entries = ws_assist_decide_entries($viewer, $job, $entries);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_trial.php');

    // A trial's proposal has no card: its entry is read by its request,
    // and it is shown as a trial's (assist_trial.php).
    if (ws_assist_trial_is($job)) {
        $change['status'] = 'trial';
        $entries = ws_assist_trial_entries($viewer, $change);
    }

    if (!isset($entries[(int) $change['id']])) {
        return null;
    }

    return array('change' => $change, 'job' => $job, 'entry' => $entries[(int) $change['id']]);
}

/**
 * Everything the drawer of one proposal draws for the reader. A kind the
 * reader may not read shows no values.
 *
 * @param array $viewer
 * @param int   $change_id
 * @return array|null
 */
function ws_assist_diff_data($viewer, $change_id)
{
    $context = ws_assist_diff_context($viewer, $change_id);

    if ($context === null) {
        return null;
    }

    $change = $context['change'];
    $job = $context['job'];
    $entry = $context['entry'];
    $types = ws_change_types();
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_names.php');
    $type = (string) $change['record_type'];
    $tag = (string) ($types[$type]['tag'] ?? '');
    $hidden = !empty($entry['hidden']);
    $many = ((string) $change['action'] === 'bulk');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_bulk.php');

    // The pictures the job puts on it, and their names for the texts.
    $pictures = array();

    if (!$hidden && ws_change_job_pictures($change)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_card.php');
        $pictures = ws_assist_picture_sides($viewer, array($change))[(int) $change['id']] ?? array();
        $change = ws_assist_picture_worded($viewer, array($change))[0];
    }

    $record = (!$hidden && ((int) $change['record_id'] > 0)) ? ws_change_record($type, (int) $change['record_id']) : null;
    $ref = (!$hidden && ($tag !== '') && ((int) $change['record_id'] > 0)) ? (ws_refs_resolve($viewer, array(array('type' => $tag, 'id' => (int) $change['record_id'])))[$tag . ':' . (int) $change['record_id']] ?? null) : null;
    $known = is_array($ref) && !empty($ref['known']);
    $lines = ws_assist_log_lines((string) $job['log']);
    $item = (int) db_value("SELECT id FROM ws_assist_items WHERE job_id = '" . (int) $job['id'] . "' AND record_id = '" . (int) $change['record_id'] . "' AND record_type IN ('" . e($type) . "', '" . e($tag) . "') LIMIT 1");
    $memory = $hidden ? array() : (array) (ws_assist_record_reader($viewer, $job, false)['memory'] ?? array());
    $ids = array_map('intval', (array) db_values("SELECT id FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND record_type <> 'flow' AND status IN ('pending', 'applying') ORDER BY id"));

    // A decided proposal opened from its row still has its own place.
    if (!in_array((int) $change['id'], $ids, true)) {
        $ids = array_map('intval', (array) db_values("SELECT id FROM ws_ai_changes WHERE assist_job_id = '" . (int) $job['id'] . "' AND record_type <> 'flow' ORDER BY id"));
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
    $last = ws_assist_diff_last_edit($record);
    $title = $known ? (string) $ref['label'] : (((string) ($entry['record_label'] ?? '') !== '') ? (string) $entry['record_label'] : lang('A record'));
    $approvals = function_exists('ws_assist_approvals_of') ? count(ws_assist_approvals_of($lines, (int) $change['id'])) : 0;

    return array(
        'change_id' => (int) $change['id'],
        'job_id'    => (int) $job['id'],
        'title'     => $title,
        'kind'      => (string) ($entry['type_label'] ?? ''),
        'action'    => (string) ($entry['action_label'] ?? ''),
        'address'   => $known ? ws_assist_diff_address((string) $ref['url'], OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY) : '',
        'edited'    => ($last['time'] > 0) ? trim(ws_time_label($last['time']) . (($last['user'] > 0) ? ', ' . ws_person_name($last['user']) : '')) : '',
        'url'       => $known ? (string) $ref['url'] : '',
        'icon'      => $known ? (string) $ref['icon'] : 'bi-journal-text',
        'place'     => ws_assist_diff_place($ids, (int) $change['id']),
        'tabs'      => ($hidden || $many) ? array() : ws_assist_diff_tabs($type, (string) $change['action'], (array) json_decode((string) $change['fields'], true), $record,
            (int) $change['record_id'], ws_change_reader_shown($type, (array) ($entry['fields'] ?? array()))),
        'hidden'    => $hidden,
        'bulk'      => ($many && !$hidden) ? ws_assist_bulk_diff_html($entry) : '',
        'reason'    => (string) ($entry['reason'] ?? ''),
        // "Note:" of a page's words, "Review date: <old> → <new>", a
        // comment's words and reply, a redirect's count (assist_upkeep.php).
        'notes'     => $hidden ? array() : array_merge(ws_assist_pt_diff_notes($type, (array) json_decode((string) $change['fields'], true), (int) $job['id'], (int) $change['record_id']), ws_assist_up_diff_notes($type, $record)),
        'open'      => ($tag === 'page') ? lang('Open the page') : lang('Open the record'),
        'looked'    => $hidden ? array() : ws_assist_diff_looked(ws_assist_lines_as_read($viewer, $lines), $item, $memory),
        'rule'      => $hidden ? '' : ws_assist_diff_rule($lines, $type, $tag, (int) $change['record_id']),
        'status'    => (string) $change['status'],
        'warning'   => trim((((string) $change['status'] === 'pending') && !$hidden && ((string) ($change['error'] ?? '') !== '') ? lang(array('string' => 'Not applied yet: {var:1}', 'vars' => (string) $change['error'])) . ' ' : '') . implode(' ', array_merge(array(!empty($entry['record_gone']) ? (string) $entry['blocked'] : (string) ($entry['warning'] ?? ''), (string) ($entry['binned'] ?? '')), $hidden ? array() : ws_cp_told($entry)))),
        'fields'    => (string) $change['fields'],
        'pictures'  => $pictures,
        'choices_html' => (string) ($entry['choices_html'] ?? ''),
        'chosen'    => implode(' ', (array) ($entry['chosen'] ?? array())),
        'approvals' => (string) ($entry['approvals'] ?? ''),
        'may_apply' => !empty($entry['can_apply']) && ((string) $change['status'] === 'pending'),
        'words'     => $entry['words'] ?? null,
        'may_dismiss' => !empty($entry['can_dismiss']) && ((string) $change['status'] === 'pending'),
        'may_edit'  => !$hidden && !empty($entry['can_apply']) && ((string) $change['status'] === 'pending') && ($approvals === 0),
        // A decider's reply under the card corrects it (assist_answers.php).
        'may_correct' => !$hidden && ((string) $change['status'] === 'pending') && ((string) $job['status'] === 'waiting') && ws_assist_reply_may($viewer, $job),
        // What the yes asks first, as the change's own card does.
        'asks'      => ws_change_press_asks((array) $entry),
    );
}

/**
 * One side of a field as marked markup: the changed words in <del> on the
 * site's side and <ins> on the proposal's, every word escaped; "(empty)"
 * for a side with no value. Pure but for lang().
 *
 * @param array[] $segments ws_assist_diff_words() from or to
 * @return string
 */
function ws_assist_diff_side_html($segments)
{
    // A side with no value says so rather than standing blank.
    if (empty($segments)) {
        return '<span class="pg-text-meta">' . h(lang('(empty)')) . '</span>';
    }

    $html = '';

    foreach ((array) $segments as $segment) {
        $text = h((string) $segment['text']);
        $html .= ($segment['kind'] === 'del') ? '<del>' . $text . '</del>' : (($segment['kind'] === 'ins') ? '<ins>' . $text . '</ins>' : $text);
    }

    return $html;
}

/**
 * The drawer's markup from ws_assist_diff_data(): head, body and foot, the
 * screen binding its buttons by their data-ws-diff attribute. Pure but for
 * lang().
 *
 * @param array $data
 * @return array head, body, foot (markup)
 */
function ws_assist_diff_html($data)
{
    $place = $data['place'];
    $meta = array_values(array_filter(array(
        trim($data['kind'] . (($data['action'] !== '') ? ' · ' . $data['action'] : '')),
        $data['address'],
        ($data['edited'] !== '') ? lang(array('string' => 'last edit {var:1}', 'vars' => $data['edited'])) : '',
    ), 'strlen'));
    $nav = function ($what, $id, $icon, $label) {
        return '<button type="button" class="pg-icon-button pg-icon-button-sm" data-ws-diff="go" data-change="' . (int) $id . '"' . (($id > 0) ? '' : ' disabled')
            . ' title="' . h($label) . '" aria-label="' . h($label) . '" data-ws-diff-nav="' . h($what) . '"><i class="bi ' . h($icon) . '" aria-hidden="true"></i></button>';
    };

    $head = '<div class="ws-diff-head">'
        . '<span class="pg-icon-tile pg-tone-blue" aria-hidden="true"><i class="bi ' . h(($data['icon'] !== '') ? $data['icon'] : 'bi-journal-text') . '"></i></span>'
        . '<div class="ws-diff-head-text"><h5 class="drawer-title ws-diff-title" title="' . h($data['title']) . '">' . h($data['title']) . '</h5>'
        . (!empty($meta) ? '<p class="pg-text-meta ws-diff-meta">' . h(implode(' · ', $meta)) . '</p>' : '') . '</div>'
        . '<div class="ws-diff-head-side">'
        . (($place['total'] > 0) ? '<span class="pg-pill pg-tone-amber">' . h(lang(array('string' => 'Proposal {var:1} / {var:2}', 'vars' => array($place['index'], $place['total'])))) . '</span>' : '')
        . $nav('prev', $place['prev'], 'bi-chevron-left', lang('Previous proposal'))
        . $nav('next', $place['next'], 'bi-chevron-right', lang('Next proposal'))
        . '</div></div>';

    $body = '';

    if ($data['hidden']) {
        $body .= '<p class="pg-text-2 ws-diff-empty">' . h(lang('You may not read this record, so the values are not shown.')) . '</p>';
    } elseif (($data['bulk'] ?? '') !== '') {
        $body .= $data['bulk'];
    } elseif (empty($data['tabs'])) {
        $body .= '<p class="pg-text-2 ws-diff-empty">' . h(lang('This proposal changes no field that can be shown side by side.')) . '</p>';
    } else {
        $tabs = '';
        $panes = '';

        foreach ($data['tabs'] as $index => $tab) {
            $id = 'ws-diff-pane-' . (int) $data['change_id'] . '-' . $index;
            $pictures = $data['pictures'][$tab['name']] ?? null;
            $tabs .= '<button type="button" class="pg-seg-item" role="tab" data-ws-diff="tab" aria-controls="' . h($id) . '" aria-selected="' . ($index ? 'false' : 'true') . '"' . ($index ? ' tabindex="-1"' : '') . '>'
                . h($tab['label']) . ' <span class="pg-seg-count">' . h($pictures ? (string) count(array_filter(array_column($pictures['to'], 'new'))) : (isset($tab['counted']) ? $tab['counted'] : (string) (int) $tab['count'])) . '</span></button>';

            // A language of a translation: its texts, folded (assist_translation.php).
            if (isset($tab['texts'])) {
                $panes .= ws_assist_tr_pane_html($tab, $id, $index > 0);
                continue;
            }

            // Pictures stand as pictures, old beside new.
            if ($pictures !== null) {
                require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_card.php');
                $panes .= '<div class="ws-diff-pane" role="tabpanel" id="' . h($id) . '" data-field="' . h($tab['name']) . '"' . ($index ? ' hidden' : '') . '>'
                    . '<div class="ws-diff-cols"><section class="ws-diff-col"><h6 class="pg-field-label">' . h(lang('On the site now')) . '</h6>' . ws_assist_picture_list_html($pictures['from']) . '</section>'
                    . '<section class="ws-diff-col"><h6 class="pg-field-label">' . h(lang('The assistant\'s proposal')) . '</h6>' . ws_assist_picture_list_html($pictures['to']) . '</section></div></div>';
                continue;
            }

            $panes .= '<div class="ws-diff-pane" role="tabpanel" id="' . h($id) . '" data-field="' . h($tab['name']) . '"' . ($index ? ' hidden' : '') . '>'
                . '<div class="ws-diff-cols">'
                . '<section class="ws-diff-col"><h6 class="pg-field-label">' . h(lang('On the site now')) . '</h6><div class="ws-diff-text">' . ws_assist_diff_side_html($tab['diff']['from']) . '</div></section>'
                . '<section class="ws-diff-col"><h6 class="pg-field-label">' . h(lang('The assistant\'s proposal')) . '</h6><div class="ws-diff-text" data-ws-diff-shown>' . ws_assist_diff_side_html($tab['diff']['to']) . '</div>'
                . (($data['may_edit'] && $tab['editable'])
                    ? '<textarea class="pg-input ws-diff-input" rows="' . ($tab['long'] ? 8 : 3) . '" aria-label="' . h(lang(array('string' => 'New value of {var:1}', 'vars' => $tab['label']))) . '" hidden>' . h($tab['raw']) . '</textarea>'
                    : '')
                . '</section></div></div>';
        }

        $body .= '<div class="ws-diff-tabs"><span class="pg-seg" role="tablist" aria-label="' . h(lang('Changed fields')) . '">' . $tabs . '</span></div>' . $panes;
    }

    $notes = '';
    $lines = array_merge(array(array(lang('Why:'), $data['reason'], '')), (array) ($data['notes'] ?? array()), array(array(lang('Where it looked:'), implode(' · ', $data['looked']), ''), array(lang('Rule followed:'), ($data['rule'] !== '') ? '"' . $data['rule'] . '"' : '', '')));

    foreach ($lines as $note) {
        // A new value is marked as the proposal's side marks it.
        if (trim((string) $note[1]) !== '') {
            $notes .= '<p class="ws-diff-note"><strong>' . h($note[0]) . '</strong> ' . h($note[1]) . (((string) ($note[2] ?? '') !== '') ? '<ins>' . h($note[2]) . '</ins>' : '') . '</p>';
        }
    }

    if ($data['warning'] !== '') {
        $notes .= '<p class="pg-text-meta ws-diff-note">' . h($data['warning']) . '</p>';
    }

    if (($data['chosen'] ?? '') !== '') {
        $notes .= '<p class="pg-text-meta ws-diff-note">' . h($data['chosen']) . '</p>';
    }

    // Server-drawn and escaped in ws_change_choices_html().
    $notes .= $data['choices_html'] ?? '';

    if ($data['approvals'] !== '') {
        $notes .= '<p class="pg-text-meta ws-diff-note">' . h($data['approvals']) . '</p>';
    }

    $body .= ($notes !== '') ? '<div class="ws-diff-notes">' . $notes . '</div>' : '';

    $foot = '';

    if ($data['may_apply']) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_card_warning.php');
        $foot .= '<button type="button" class="pg-button pg-button-fill" data-ws-diff="apply"' . ws_change_asks_attribute($data['asks'] ?? '') . '><i class="bi bi-check2" aria-hidden="true"></i>' . h((string) ($data['words']['apply'] ?? lang('Approve and apply'))) . '</button>';
    }

    if ($data['may_edit'] && !empty(array_filter(array_column($data['tabs'], 'editable')))) {
        $foot .= '<button type="button" class="pg-button pg-button-quiet" data-ws-diff="edit"><i class="bi bi-pencil" aria-hidden="true"></i>' . h(lang('Edit')) . '</button>'
            . '<button type="button" class="pg-button pg-button-fill" data-ws-diff="save" hidden>' . h(lang('Save')) . '</button>'
            . '<button type="button" class="pg-button pg-button-quiet" data-ws-diff="cancel" hidden>' . h(lang('Cancel')) . '</button>';
    }

    $foot .= ws_assist_diff_correct_html($data);

    if (!$data['may_apply'] && ($data['status'] !== 'pending')) {
        $foot .= '<span class="pg-text-meta">' . h(ws_assist_diff_status_text($data['status'])) . '</span>';
    }

    $foot .= '<span class="flex-grow-1"></span>';

    if ($data['may_dismiss']) {
        $foot .= '<button type="button" class="pg-button pg-button-ghost" data-ws-diff="dismiss">' . h((string) ($data['words']['dismiss'] ?? lang('Dismiss'))) . '</button>';
    }

    if ($data['url'] !== '') {
        $foot .= '<a class="pg-button pg-button-ghost" href="' . h($data['url']) . '" target="_blank" rel="noopener" data-ws-diff="open">' . h((string) ($data['open'] ?? lang('Open the record'))) . '</a>';
    }

    return array('head' => $head, 'body' => $body, 'foot' => $foot);
}

/**
 * "Have the assistant correct it": opens the reply field under the card
 * with the record named, for a decider while the job waits. Pure but for
 * lang().
 *
 * @param array $data ws_assist_diff_data() (title, may_correct)
 * @return string
 */
function ws_assist_diff_correct_html($data)
{
    if (empty($data['may_correct'])) {
        return '';
    }

    return '<button type="button" class="pg-button pg-button-quiet" data-ws-diff="correct" data-title="' . h((string) $data['title']) . '"><i class="bi bi-chat-left-text" aria-hidden="true"></i>'
        . h(lang('Have the assistant correct it')) . '</button>';
}

/**
 * A decided proposal's state in the drawer's foot. Pure but for lang().
 *
 * @param string $status
 * @return string
 */
function ws_assist_diff_status_text($status)
{
    switch ((string) $status) {
        case 'applied':
            return lang('Applied');

        case 'undone':
            return lang('Undone');

        case 'dismissed':
        case 'rejected':
            return lang('Dismissed');

        case 'applying':
            return lang('Being applied');

        case 'trial':
            return lang('Trial · nothing is written');
    }

    return lang('Not applied');
}

/**
 * The drawer of one proposal for the reader.
 *
 * @param array $viewer
 * @param int   $change_id
 * @return array ok, error, head, body, foot, job_id
 */
function ws_assist_diff($viewer, $change_id)
{
    $data = ws_assist_diff_data($viewer, $change_id);

    if ($data === null) {
        return array('ok' => false, 'error' => lang('This change is no longer on the card.'));
    }

    // What a record's upload fields get, whichever kind of picture it is.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_picture_card.php');
    $data = ws_assist_picture_record_files($viewer, $data);

    // A new form draws a drawer of its own (assist_form_new.php).
    $form = function_exists('ws_assist_fn_diff') ? ws_assist_fn_diff($data) : null;

    if ($form !== null) {
        return array('ok' => true, 'error' => '', 'job_id' => $data['job_id']) + $form;
    }

    // So does a new record or product (assist_record_new.php).
    $made = function_exists('ws_assist_rn_diff') ? ws_assist_rn_diff($data) : null;

    if ($made !== null) {
        return array('ok' => true, 'error' => '', 'job_id' => $data['job_id']) + $made;
    }

    // And a new page (assist_page_new.php).
    $page = function_exists('ws_assist_pn_diff') ? ws_assist_pn_diff($data) : null;

    if ($page !== null) {
        return array('ok' => true, 'error' => '', 'job_id' => $data['job_id']) + $page;
    }

    return array('ok' => true, 'error' => '', 'job_id' => $data['job_id']) + ws_assist_diff_html($data);
}

/**
 * Edit in the drawer: a person who may approve a waiting proposal types a
 * field's value again. The value is checked as a proposed one is, kept on
 * the change in place of the assistant's, and the job's log gets an edited
 * line naming the person, so the card redraws and its row says the change
 * was edited once it is approved. The field take_out is a card of pictures
 * for many products (bulk_pictures.php) or of work (bulk_work.php) losing the
 * row the value names; apply_row applies one row of a card of work.
 *
 * @param array  $viewer
 * @param int    $change_id
 * @param string $name  the field
 * @param mixed  $value
 * @return array ok, error
 */
function ws_assist_change_edit($viewer, $change_id, $name, $value)
{
    if ((string) $name === 'take_out') {
        return ws_bulk_pictures_take_out($viewer, (int) $change_id, (int) $value);
    }

    if ((string) $name === 'apply_row') {
        return ws_bulk_work_apply_row($viewer, (int) $change_id, (int) $value);
    }

    $context = ws_assist_diff_context($viewer, $change_id);

    if ($context === null) {
        return array('ok' => false, 'error' => lang('This change is no longer on the card.'));
    }

    $change = $context['change'];

    // A step's values are what the steps after it were checked against.
    if ((int) ($change['chain_id'] ?? 0) > 0) {
        return array('ok' => false, 'error' => lang('This is one step of several proposed together. They are applied in order, by the person who asked.'));
    }

    $lines = ws_assist_log_lines((string) $context['job']['log']);
    $refusal = ws_assist_diff_edit_refusal($change, $context['entry'], (string) $name, count(ws_assist_approvals_of($lines, (int) $change['id'])));

    if ($refusal !== '') {
        return array('ok' => false, 'error' => $refusal);
    }

    $types = ws_change_types();
    $field = ws_change_field($types[(string) $change['record_type']], (string) $name);
    // Typed in the box of the site's Units.
    $value = ws_change_measure_typed($field, $value);
    $to = ws_change_value($field, $value);

    if ($to === null) {
        return array('ok' => false, 'error' => ws_change_value_refusal($field, $value, (string) $field[2]));
    }

    if (($field[0] === 'email') && ($to !== '') && function_exists('validate_email_address') && !validate_email_address($to)) {
        return array('ok' => false, 'error' => lang('That is not an e-mail address.'));
    }

    $kept = (array) json_decode((string) $change['fields'], true);
    $fields = ws_assist_diff_fields_with($kept, (string) $name, $to);

    // A value the field keeps as already proposed ("12.5" for "12.50")
    // changes nothing: MySQL counts no changed row for it, which would read
    // as a decision taken meanwhile.
    if ($fields === $kept) {
        return array('ok' => true, 'error' => '');
    }

    // Only while it still waits: a decision taken meanwhile keeps its value.
    db_q("UPDATE ws_ai_changes SET fields = ? WHERE id = ? AND status = 'pending'",
        array((string) json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int) $change['id']));

    if (mysqli_affected_rows(db::$con) < 1) {
        return array('ok' => false, 'error' => lang('Somebody has already decided about this proposal.'));
    }

    ws_assist_log((int) $change['assist_job_id'], 'edited', array('change' => (int) $change['id'], 'field' => (string) $name, 'by' => (int) $viewer['id'],
        'record_type' => (string) $change['record_type'], 'record_id' => (int) $change['record_id']));

    return array('ok' => true, 'error' => '');
}
