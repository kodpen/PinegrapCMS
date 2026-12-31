<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - whose words the texts of a record are, for the Site keeper
 * (site_keeper_whose_words.php): the last hand that wrote a text decides. A
 * text of an application, a visitor or an import is another hand's until
 * somebody who may edit the record in the panel writes it anew; of a text
 * nobody is known to have written, the site's own.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_reading.php');

/**
 * The kinds of record looked up: their table, its number, the column their
 * right stands on (a folder, a menu), the types of a proposed change that
 * writes them, and the free texts of each, which have a hand of their own. A
 * name, an address, a code or a setting beside them goes with these. Pure.
 *
 * @return array kind => table, id, place, types, texts
 */
function ws_keeper_words_kinds()
{
    $shop = array('short_description', 'full_description', 'details', 'title', 'meta_description', 'meta_keywords', 'keywords', 'notes', 'brand', 'image_alt', 'out_of_stock_message', 'order_receipt_message',
        'custom_field_1', 'custom_field_2', 'custom_field_3', 'custom_field_4', 'gift_card_email_subject', 'gift_card_email_body', 'add_comment_name', 'add_comment_message', 'form_name');

    return array(
        'page'              => array('page', 'page_id', 'page_folder', array('page', 'page_new', 'page_text', 'page_publish'), array('page_title', 'page_meta_description', 'page_meta_keywords', 'page_search_keywords', 'page_text')),
        'product'           => array('products', 'id', '', array('product', 'stock'), $shop),
        'product_group'     => array('product_groups', 'id', '', array('product_group', 'variant_set'), $shop),
        'product_attribute' => array('product_attributes', 'id', '', array('product_attribute'), array('name', 'label', 'options', 'meaning', 'unit')),
        'file'              => array('files', 'id', 'folder', array('file'), array('name', 'description', 'content')),
        'offer'             => array('offers', 'id', '', array('offer'), array('code', 'description', 'upsell_message', 'upsell_action_button_label')),
        'calendar_event'    => array('calendar_events', 'id', '', array('calendar_event'), array('name', 'short_description', 'full_description', 'location', 'notes', 'reserve_button_label', 'no_remaining_spots_message')),
        'folder'            => array('folder', 'folder_id', 'folder_id', array('folder'), array('folder_name')),
        'menu'              => array('menus', 'id', 'id', array('menu'), array('name')),
        'menu_item'         => array('menu_items', 'id', 'menu_id', array('menu_item'), array('name', 'link_url')),
        'short_link'        => array('short_links', 'id', '', array('short_link'), array('name', 'url')),
    );
}

/**
 * What is known of a person who wrote: the account, or, of a deleted one, what
 * the trail kept of it as it went.
 *
 * @param int $user_id
 * @return array|null id, role, rights (what it manages: ecommerce, calendars …), gone; null
 *                    where nothing is known of it any more
 */
function ws_keeper_words_person($user_id)
{
    $user = ((int) $user_id > 0) ? db_item("SELECT * FROM user WHERE user_id = '" . (int) $user_id . "'") : null;
    $gone = !is_array($user) || !isset($user['user_role']);

    if ($gone && ((int) $user_id > 0) && pg_audit_ready()) {
        $user = json_decode((string) db_value("SELECT before_json FROM audit_log WHERE entity_type = 'user' AND entity_id = '" . (int) $user_id . "' AND action = 'delete' ORDER BY id DESC LIMIT 1"), true);
    }

    if (!is_array($user) || !is_numeric($user['user_role'] ?? null)) {
        return null;
    }

    $rights = array();

    foreach ($user as $column => $value) {
        if ((strpos((string) $column, 'user_manage_') === 0) && ($value === 'yes')) {
            $rights[] = substr((string) $column, strlen('user_manage_'));
        }
    }

    return array('id' => (int) $user_id, 'role' => (int) $user['user_role'], 'rights' => $rights, 'gone' => $gone);
}

/**
 * Is a person who wrote the site's own hand for a record of this kind? One who
 * may edit it in the panel is, whatever the role, and so is one of whom
 * nothing is known. Of a deleted account the rights it had count. Pure but for
 * the function given.
 *
 * @param array|null $person ws_keeper_words_person()
 * @param string     $kind   ws_keeper_words_kinds(), or form for a form's record
 * @param int        $place  the folder or the menu it is in, 0 for none
 * @param callable   $edits  what, place, person => bool: folder | menu
 * @return bool
 */
function ws_keeper_words_staff($person, $kind, $place, $edits)
{
    if (!is_array($person) || ($person['role'] < 3)) {
        return true;
    }

    if ($person['gone']) {
        return (bool) $person['rights'];
    }

    switch ($kind) {
        case 'page':
        case 'file':
        case 'folder':
            return ((int) $place > 0) && $edits('folder', (int) $place, $person);

        case 'menu':
        case 'menu_item':
            return ((int) $place > 0) && $edits('menu', (int) $place, $person);

        case 'form':
            return in_array('forms', $person['rights'], true) || (((int) $place > 0) && $edits('folder', (int) $place, $person));

        case 'calendar_event':
            return in_array('calendars', $person['rights'], true);

        case 'short_link':
            return false;
    }

    return in_array('ecommerce', $person['rights'], true);
}

/**
 * Was a line of the audit trail written by the site's own hand? What an
 * import or a feed brought in was not, whoever started it.
 *
 * @param string $kind
 * @param int    $place
 * @param array  $line source, user_id, after_json (its start is enough)
 * @return bool
 */
function ws_keeper_words_hand($kind, $place, $line)
{
    static $persons = array();
    $user = (int) $line['user_id'];

    if (strpos((string) ($line['after_json'] ?? ''), PG_AUDIT_BROUGHT) === 0) {
        return false;
    }

    // A visitor who is not signed in has no number.
    if (((string) $line['source'] === 'api') || (($user <= 0) && ((string) $line['source'] === 'site'))) {
        return false;
    }

    if (!array_key_exists($user, $persons)) {
        $persons[$user] = ws_keeper_words_person($user);
    }

    return ws_keeper_words_staff($persons[$user], $kind, $place, function ($what, $place, $person) {
        return ($what === 'menu') ? in_array($place, array_map('intval', (array) get_items_user_can_edit('menus', $person['id'])), true)
            : pg_folder_edit_right($place, $person['id'], $person['role']);
    });
}

/**
 * Has a value words in it? A figure, a date and one of the software's own
 * codes have none. Pure.
 *
 * @param mixed $value
 * @param bool  $text the field holds a text, where a short word counts too
 * @return bool
 */
function ws_keeper_words_in($value, $text)
{
    if (!is_string($value)) {
        return is_array($value) && $value;
    }

    return (preg_match('/^[-0-9.,: ]*$/', $value) !== 1) && ($text || (preg_match('/^[a-z0-9_]{1,20}$/', $value) !== 1));
}

/**
 * The texts another hand left in a record. Pure.
 *
 * @param string  $kind
 * @param array[] $events  at, rank (within one second), id, own, fields ('*' for all it holds),
 *                          replaced (what a draft that went live was written over)
 * @param array   $row     what it holds now: column => value
 * @return string[] its columns, none where every text is the site's own
 */
function ws_keeper_words_marked($kind, $events, $row)
{
    $texts = ws_keeper_words_kinds()[$kind][4];
    $held = array();
    $marks = array();

    foreach ($row as $column => $value) {
        if (ws_keeper_words_in($value, in_array($column, $texts, true))) {
            $held[$column] = true;
        }
    }

    usort($events, function ($a, $b) {
        return array($a['at'], $a['rank'], $a['id']) <=> array($b['at'], $b['rank'], $b['id']);
    });

    foreach ($events as $event) {
        $fields = array_fill_keys($event['fields'], true);

        if (!$event['own']) {
            $marks = array_diff_key($marks, array_flip($event['replaced'] ?? array()));
            $marks += isset($fields['*']) ? $held : array_intersect_key($fields, $held);
            continue;
        }

        // An address or a file's name goes with the text beside it.
        $marks = array_diff_key(array_intersect_key($fields, array_flip($texts)) ? array_intersect_key($marks, array_flip($texts)) : $marks, $fields);
    }

    return array_keys($marks);
}

/**
 * One line of the audit trail as an event of ws_keeper_words_marked(). Pure.
 *
 * @param string $kind
 * @param array  $line id, created_at, action, after_json
 * @param bool   $own
 * @return array
 */
function ws_keeper_words_line($kind, $line, $own)
{
    $after = json_decode((string) $line['after_json'], true);
    $fields = array();

    if (is_array($after)) {
        unset($after['brought_in']);
    }

    if (is_array($after) && !empty($after['truncated']) && is_array($after['fields'] ?? null)) {
        // Too large to keep: which of them somebody of the site wrote is not told.
        $fields = $own ? array() : array_filter($after['fields'], 'is_string');
    } elseif (is_array($after) && $after) {
        foreach ($after as $column => $value) {
            if ($own || ws_keeper_words_in($value, in_array($column, ws_keeper_words_kinds()[$kind][4], true))) {
                $fields[] = (string) $column;
            }
        }
    } elseif (!$own && ((string) $line['action'] === 'create')) {
        $fields = array('*');
    }

    // The words of a page and of a file, which their rows do not hold. A page's
    // layout is no proof that the site's hand wrote its text.
    $elsewhere = array('page' => array('page_text', 'page_tree_json'), 'file' => array('content', 'content_sha1'))[$kind] ?? null;

    if ($elsewhere && ($fields !== array('*'))) {
        $told = in_array($elsewhere[1], $fields, true) && (!$own || ($kind === 'file'));
        $fields = array_diff($fields, array($elsewhere[1]));

        if ($told || (!$own && ((string) $line['action'] === 'create'))) {
            $fields[] = $elsewhere[0];
        }
    }

    return array('at' => (int) $line['created_at'], 'rank' => 1, 'id' => (int) $line['id'], 'own' => $own, 'fields' => array_values($fields));
}

/**
 * What assistants that knew words from outside wrote into some records with no
 * person's yes.
 *
 * @param string[] $types record types of the journal
 * @param int[]    $ids
 * @return array[] record_id, record_type, action, fields, decided_at
 */
function ws_keeper_words_unasked($types, $ids)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');

    return array_values(array_filter($ids ? (array) db_items("SELECT record_id, record_type, action, fields, decided_at, assist_job_id FROM ws_ai_changes
        WHERE record_type IN ('" . implode("','", $types) . "') AND record_id IN (" . implode(',', array_map('intval', $ids)) . ")
            AND status IN ('applied', 'applying') AND applied_by_kind <> 'user'") : array(), function ($entry) {
        $job = ((int) $entry['assist_job_id'] > 0) ? ws_assist_job((int) $entry['assist_job_id']) : null;

        return !$job || ws_outside_words_read($job);
    }));
}

/**
 * The columns such a change wrote, '*' where that is not told. Pure but for
 * the types.
 *
 * @param array $entry ws_keeper_words_unasked()
 * @return string[]
 */
function ws_keeper_words_unasked_columns($entry)
{
    if (in_array((string) $entry['record_type'], array('page_text', 'page_publish'), true)) {
        return array('page_text');
    }

    $known = ws_change_types()[(string) $entry['record_type']]['fields'] ?? array();

    return ((string) $entry['action'] === 'update') ? array_map(function ($field) use ($known) {
        $column = ws_keeper_reading('replace', '/^__sale_/', $known[(string) ($field['name'] ?? '')][3] ?? '', $read, '');

        // Kept elsewhere than in the record's row, or not read: which text it is, is not told.
        return (($column !== '') && (strpos($column, '__') !== 0)) ? $column : '*';
    }, (array) json_decode((string) $entry['fields'], true)) : array('*');
}

/**
 * Of a page's versions, those of a save in the designer that may have written
 * its text; whether one did, ws_keeper_words_anew() tells. The oldest kept one is the page as a save met it, one with the
 * layout of the one before holds settings, and one kept just before a
 * replacement is the page as that met it. Find and Replace reads no page. An
 * older version put back takes back what was written after it. Pure.
 *
 * @param array[] $versions tree_hash, source, created_at; oldest first
 * @return array[]
 */
function ws_keeper_words_saves($versions)
{
    $versions = array_values($versions);
    $wrote = array();

    foreach ($versions as $at => $version) {
        $next = $versions[$at + 1] ?? null;

        if ((string) $version['source'] === 'publish') {
            if (($at > 0) && ($version['tree_hash'] !== $versions[$at - 1]['tree_hash'])
                && !($next && in_array($next['source'], array('restore', 'bundle'), true) && (($next['created_at'] - $version['created_at']) <= 60))) {
                $wrote[$at] = $version;
            }
        } elseif (!in_array((string) $version['source'], array('ai', 'replace'), true)) {
            $back = array_search($version['tree_hash'], array_column(array_slice($versions, 0, $at), 'tree_hash'), true);
            $wrote = ($back === false) ? array() : array_intersect_key($wrote, array_flip(range(0, $back)));
        }
    }

    return array_values($wrote);
}

/**
 * The letters of a page's texts in one run, as ws_keeper_words_anew() looks
 * words up in them. Pure.
 *
 * @param array|null $tree
 * @param bool       $read ws_keeper_reading()
 * @return string
 */
function ws_keeper_words_letters($tree, &$read = null)
{
    return ws_keeper_reading('replace', '/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower(implode(' ', ws_keeper_words_texts($tree, $read)), 'UTF-8'), $read, '');
}

/**
 * The texts of a page's layout. One that is no layout, or a text whose tags
 * could not be told from its words, is not read. Pure.
 *
 * @param array|null $tree
 * @param bool       $read ws_keeper_reading()
 * @return string[]
 */
function ws_keeper_words_texts($tree, &$read = null)
{
    $read = (($read === null) || $read) && is_array($tree);

    return array_map(function ($text) use (&$read) {
        if ((($text['format'] ?? '') === 'inline') && (strpos($text['value'], '<') !== false)) {
            // Where the pattern gives up, the first hands back the text as it
            // is, its tags as words, and the second hands back nothing.
            pg_tree_search_inline_split($text['value']);
            $read = $read && (preg_last_error() === PREG_NO_ERROR) && (pg_tree_search_inline_attrs($text['value'], function () {
                return null;
            }) !== null);
        }

        return implode(' ', $text['runs']);
    }, is_array($tree) ? pg_tree_search_texts($tree) : array());
}

/**
 * Has a page's layout a word that stood in none of its versions before?
 * Another colour or order, a word taken away, blocks joined or letters made
 * bold bring none. The answer counts only where $read stays true, for this
 * layout and for what stood. Pure.
 *
 * @param array|null $tree
 * @param string     $stood ws_keeper_words_letters() of the versions before
 * @param bool       $read  ws_keeper_reading()
 * @return bool
 */
function ws_keeper_words_anew($tree, $stood, &$read = null)
{
    foreach (ws_keeper_reading('split', '/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower(implode(' ', ws_keeper_words_texts($tree, $read)), 'UTF-8'), $read, PREG_SPLIT_NO_EMPTY) as $word) {
        if ((strpos($stood, $word) === false) && ws_keeper_reading('match', '/\p{L}/u', $word, $read)) {
            return true;
        }
    }

    return false;
}

/**
 * When the site's own hand last wrote a page's text in the designer, of the
 * saves since another hand wrote it: only where there is one are the layouts
 * read. Where the versions of that time are gone, or one could not be read, no
 * word is known to be new.
 *
 * @param int      $id
 * @param int      $place its folder
 * @param int      $since
 * @param int|null $until
 * @return int 0 for never
 */
function ws_keeper_words_designed($id, $place, $since, $until)
{
    $versions = pg_schema_has('page_revisions', 'source') ? (array) db_items("SELECT revision_no, user_id, tree_hash, source, created_at FROM page_revisions
        WHERE page_id = '" . (int) $id . "'" . (($until !== null) ? " AND created_at <= '" . (int) $until . "'" : '') . " ORDER BY revision_no") : array();
    $saves = array_column(array_filter(ws_keeper_words_saves($versions), function ($save) use ($place, $since) {
        return ((int) $save['created_at'] >= $since) && ws_keeper_words_hand('page', $place, array('source' => 'panel', 'user_id' => $save['user_id']));
    }), 'created_at', 'revision_no');

    if (!$saves || (((int) $versions[0]['revision_no'] !== 1) && ((int) $versions[0]['created_at'] > $since))) {
        return 0;
    }

    $stood = array();
    $wrote = 0;
    $read = true;

    foreach ($versions as $version) {
        if (((int) $version['revision_no'] > max(array_keys($saves))) || isset($stood[$version['tree_hash']])) {
            continue;
        }

        $tree = json_decode((string) db_value("SELECT page_tree_json FROM page_revisions WHERE page_id = '" . (int) $id . "' AND revision_no = '" . (int) $version['revision_no'] . "'"), true);

        $anew = isset($saves[$version['revision_no']]) && ws_keeper_words_anew($tree, implode("\n", $stood), $read);
        $wrote = ($anew && $read) ? (int) $version['created_at'] : $wrote;
        $stood[$version['tree_hash']] = ws_keeper_words_letters($tree, $read);

        if (!$read) {
            break;
        }
    }

    return $wrote;
}

/**
 * The marks of a page copied in the designer, by the words it was first saved
 * with: a tab is copied at one time and saved at another. Words no version
 * of the original had are its saver's; the others are of the hand that wrote
 * the version they stood in last. Where a version could not be read, the text
 * counts as another hand's.
 *
 * @param int      $id
 * @param int      $from  the original
 * @param array    $at    at, id of the line that names it
 * @param string[] $marks as the original stood then
 * @param array    $row
 * @param bool     $own   the site's own hand saved it
 * @return string[]
 */
function ws_keeper_words_copied($id, $from, $at, $marks, $row, $own)
{
    $first = pg_schema_has('page_revisions', 'source') ? db_item("SELECT page_tree_json, created_at FROM page_revisions WHERE page_id = '" . (int) $id . "' AND revision_no = 1") : null;
    $versions = $first ? (array) db_items("SELECT revision_no, page_tree_json, created_at FROM page_revisions WHERE page_id = '" . (int) $from . "' AND created_at <= '" . $at['at'] . "' ORDER BY revision_no DESC") : array();

    if (!$versions || (abs((int) $first['created_at'] - $at['at']) > 60)) {
        return $marks;
    }

    $tree = json_decode((string) $first['page_tree_json'], true);
    $until = $at['at'];
    $stood = '';
    $read = true;
    $unread = array_values(array_unique(array_merge($marks, array('page_text'))));

    foreach ($versions as $version) {
        $letters = ws_keeper_words_letters(json_decode((string) $version['page_tree_json'], true), $read);
        $anew = ws_keeper_words_anew($tree, $letters, $read);

        if (!$read) {
            return $unread;
        }

        if (!$anew) {
            $then = ws_keeper_words_marked('page', ws_keeper_words_events('page', $from, ws_keeper_words_places('page', array($from))[$from] ?? 0, $row, array('at' => $until) + $at), $row);

            return array_values(array_unique(array_merge(array_diff($marks, array('page_text')), array_intersect($then, array('page_text')))));
        }

        $stood .= "\n" . $letters;
        $until = (int) $version['created_at'] - 1;
    }

    $anew = ws_keeper_words_anew($tree, $stood, $read);

    if (!$read) {
        return $unread;
    }

    return ($own && ((int) end($versions)['revision_no'] === 1) && $anew) ? array_values(array_diff($marks, array('page_text'))) : $marks;
}

/**
 * Do a page's versions show that what a draft was written over has not come
 * back since? Where the versions of that time are gone, they do not.
 *
 * @param int $id
 * @param int $at when the draft went live
 * @return bool
 */
function ws_keeper_words_live_still($id, $at)
{
    $kept = pg_schema_has('page_revisions', 'source') ? db_item("SELECT MIN(created_at) AS oldest, SUM(CASE WHEN source = 'restore' AND created_at >= '" . (int) $at . "' THEN 1 ELSE 0 END) AS back
        FROM page_revisions WHERE page_id = '" . (int) $id . "'") : null;

    return $kept && ((int) $kept['oldest'] > 0) && ((int) $kept['oldest'] <= $at) && ((int) $kept['back'] === 0);
}

/**
 * What one record was made of, as ws_keeper_words_marked() reads it.
 *
 * @param string $kind
 * @param int    $id
 * @param int    $place its folder or menu
 * @param array  $row   the texts that stand, for the one a copy was made of
 * @param array  $until at, id (of the audit trail): nothing later; null for all
 * @return array[]
 */
function ws_keeper_words_events($kind, $id, $place, $row, $until = null)
{
    $id = (int) $id;
    $all = function ($at) {
        return array('at' => (int) $at, 'rank' => 2, 'id' => 0, 'own' => false, 'fields' => array('*'));
    };
    $events = array();

    foreach (ws_keeper_words_unasked(ws_keeper_words_kinds()[$kind][3], array($id)) as $entry) {
        $events[] = array('fields' => ws_keeper_words_unasked_columns($entry)) + $all($entry['decided_at']);
    }

    if (pg_schema_has('import_items', 'kind')) {
        // One that has not ended writes on.
        foreach ((array) db_values("SELECT i.finished_at FROM import_items t LEFT JOIN imports i ON i.id = t.import_id WHERE t.kind = '" . $kind . "' AND t.item_id = '" . $id . "'") as $at) {
            $events[] = $all(((int) $at > 0) ? $at : PHP_INT_MAX);
        }
    }

    if ($kind === 'file') {
        $file = db_item("SELECT attachment, user FROM files WHERE id = '" . $id . "'");

        if ($file && (((int) $file['attachment'] !== 0) || (((int) $file['user'] > 0) && !ws_keeper_words_hand($kind, $place, array('source' => 'panel', 'user_id' => $file['user']))))) {
            $events[] = $all(0);
        }
    }

    foreach (pg_audit_ready() ? (array) db_items("SELECT id, user_id, source, action, after_json, created_at FROM audit_log WHERE entity_type = '" . $kind . "' AND entity_id = '" . $id . "'
        AND (" . ws_keeper_words_sql() . " OR after_json LIKE '{\"copied_from\":%')" . ($until ? " AND id < '" . (int) $until['id'] . "'" : '') . " ORDER BY id") : array() as $line) {
        $after = json_decode((string) $line['after_json'], true);
        $from = (int) ($after['copied_from'] ?? 0);

        if ($from <= 0) {
            $events[] = ws_keeper_words_line($kind, $line, ws_keeper_words_hand($kind, $place, $line));
            continue;
        }

        // What stood in the original then, a draft that went live too. Each
        // looks at older lines alone, so a chain ends.
        $at = array('at' => (int) $line['created_at'], 'id' => (int) $line['id']);
        $marks = ws_keeper_words_fed($kind, array($from)) ? array('*')
            : ws_keeper_words_marked($kind, ws_keeper_words_events($kind, $from, ws_keeper_words_places($kind, array($from))[$from] ?? 0, $row, $at), $row);

        if (($kind === 'page') && !empty($after['designer_tab'])) {
            $marks = ws_keeper_words_copied($id, $from, $at, $marks, $row, ws_keeper_words_hand($kind, $place, $line));
        }

        $events[] = array('at' => $at['at'], 'rank' => 1, 'id' => $at['id'], 'own' => false, 'fields' => $marks, 'replaced' => (($from > $id) && ws_keeper_words_live_still($id, $at['at'])) ? array('page_text') : array());
    }

    // A save in the designer leaves no line of its own.
    $others = array_filter(($kind === 'page') ? $events : array(), function ($event) {
        return !$event['own'] && array_intersect(array('*', 'page_text'), $event['fields']);
    });

    if ($others && ($saved = ws_keeper_words_designed($id, $place, max(array_column($others, 'at')), $until ? $until['at'] : null))) {
        $events[] = array('own' => true, 'rank' => 0, 'fields' => array('page_text')) + $all($saved);
    }

    return $until ? array_values(array_filter($events, function ($event) use ($until) {
        return $event['at'] <= $until['at'];
    })) : $events;
}

/**
 * Of a line of the audit trail, that it brought words (WS_KEEPER_WORDS_NONE)
 * or made the record; of a scheduled job's, that they came from outside.
 *
 * @return string
 */
function ws_keeper_words_sql()
{
    return "(source IN ('api', 'panel', 'site') OR after_json LIKE '" . PG_AUDIT_BROUGHT . "%') AND (action <> 'update' OR COALESCE(after_json, '') NOT REGEXP '" . WS_KEEPER_WORDS_NONE . "')";
}

/**
 * Of some products, those a supplier's feed writes anew at each reading.
 *
 * @param string $kind
 * @param int[]  $ids
 * @return int[]
 */
function ws_keeper_words_fed($kind, $ids)
{
    return (($kind === 'product') && $ids && pg_schema_has('supplier_feed_items'))
        ? array_map('intval', (array) db_values("SELECT product_id FROM supplier_feed_items WHERE product_id IN (" . implode(',', array_map('intval', $ids)) . ") AND dismissed = 0")) : array();
}

/**
 * The folder or the menu each record is in.
 *
 * @param string $kind
 * @param int[]  $ids
 * @return array id => place
 */
function ws_keeper_words_places($kind, $ids)
{
    list($table, $key, $place) = ws_keeper_words_kinds()[$kind];

    return ($ids && ($place !== '')) ? array_map('intval', array_column((array) db_items("SELECT " . $key . " AS id, " . $place . " AS place FROM " . $table . "
        WHERE " . $key . " IN (" . implode(',', array_map('intval', $ids)) . ")"), 'place', 'id')) : array();
}

/**
 * Of some records, those another hand wrote to at any time, or a copy of one:
 * the only ones whose whole story is read.
 *
 * @param string $kind
 * @param int[]  $ids
 * @return int[]
 */
function ws_keeper_words_touched($kind, $ids)
{
    $in = implode(',', array_map('intval', $ids));
    $out = array_column(ws_keeper_words_unasked(ws_keeper_words_kinds()[$kind][3], $ids), 'record_id');
    $places = ws_keeper_words_places($kind, $ids);

    foreach (pg_audit_ready() ? (array) db_items("SELECT DISTINCT entity_id, user_id, source, CASE WHEN after_json LIKE '" . PG_AUDIT_BROUGHT . "%' THEN '" . PG_AUDIT_BROUGHT . "' ELSE '' END AS after_json FROM audit_log WHERE entity_type = '" . $kind . "' AND entity_id IN (" . $in . ")
        AND " . ws_keeper_words_sql()) : array() as $line) {
        if (!ws_keeper_words_hand($kind, $places[(int) $line['entity_id']] ?? 0, $line)) {
            $out[] = $line['entity_id'];
        }
    }

    // A copy keeps the hand of what it was copied from.
    $out = array_merge($out, pg_audit_ready() ? (array) db_values("SELECT entity_id FROM audit_log WHERE entity_type = '" . $kind . "' AND entity_id IN (" . $in . ") AND action = 'update' AND after_json LIKE '{\"copied_from\":%'") : array(),
        pg_schema_has('import_items', 'kind') ? (array) db_values("SELECT item_id FROM import_items WHERE kind = '" . $kind . "' AND item_id IN (" . $in . ")") : array());

    // Who sent a file in is read with its story.
    return ($kind === 'file') ? $ids : array_values(array_unique(array_map('intval', $out)));
}

/**
 * Of these records, those with a text known to be another hand's now: what an
 * application wrote, somebody with no right to edit the record, an assistant
 * that knew words from outside with no person's yes, an import, a
 * supplier's feed, or whoever sent a file in; a copy of any of these too. A
 * text the site's own people wrote anew is theirs. What left no such mark is
 * not seen here.
 *
 * @param string $kind ws_keeper_words_kinds()
 * @param int[]  $ids
 * @return int[]
 */
function ws_keeper_words_foreign($kind, $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

    if (!$ids || !isset(ws_keeper_words_kinds()[$kind])) {
        return array();
    }

    $out = ws_keeper_words_fed($kind, $ids);
    $places = ws_keeper_words_places($kind, $ids);

    foreach (array_diff(ws_keeper_words_touched($kind, $ids), $out) as $id) {
        $row = ws_keeper_words_row($kind, $id);

        // One that is gone has nothing left to read; its number is no proof of a hand.
        if (!$row || ws_keeper_words_marked($kind, ws_keeper_words_events($kind, $id, $places[$id] ?? 0, $row), $row)) {
            $out[] = $id;
        }
    }

    return array_values(array_unique($out));
}

/**
 * What a record holds, as the audit trail names it.
 *
 * @param string $kind
 * @param int    $id
 * @return array column => value, empty for one that is gone
 */
function ws_keeper_words_row($kind, $id)
{
    list($table, $key) = ws_keeper_words_kinds()[$kind];
    $row = (array) db_item("SELECT * FROM " . $table . " WHERE " . $key . " = '" . (int) $id . "'");

    if (!array_filter($row)) {
        return array();
    }

    if ($kind === 'product_attribute') {
        $row['options'] = (array) db_values("SELECT label FROM product_attribute_options WHERE product_attribute_id = '" . (int) $id . "'");
    }

    // The words of a page and of a text file stand elsewhere.
    unset($row['page_tree_json'], $row['page_tree_code']);
    $more = ($kind === 'page') ? array('page_text' => 'a text') : array();

    if ($kind === 'file') {
        $more = ws_file_is_text($row['name']) ? array('content' => 'a text') : array();
    }

    return pg_audit_volatile($table, $row) + $more;
}

/**
 * Of these records, those whose text the site's own hand is known to have
 * written last.
 *
 * @param string $kind
 * @param string $column
 * @param int[]  $ids none of another hand (ws_keeper_words_foreign())
 * @return int[]
 */
function ws_keeper_words_signed($kind, $column, $ids)
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    $places = ws_keeper_words_places($kind, $ids);
    $signed = array();

    foreach (($ids && pg_audit_ready()) ? (array) db_items("SELECT id, entity_id, user_id, source, after_json FROM audit_log WHERE entity_type = '" . $kind . "' AND entity_id IN (" . implode(',', $ids) . ")
        AND source IN ('panel', 'site', 'job') AND (after_json LIKE '%\"" . $column . "\":%' OR after_json LIKE '{\"copied_from\":%') ORDER BY id") : array() as $line) {
        $id = (int) $line['entity_id'];
        $from = (int) (json_decode((string) $line['after_json'], true)['copied_from'] ?? 0);

        // What a copy holds was written in the original; a draft that went live is newer than its page.
        if ($from > 0) {
            $signed[$id] = ($from < $id) ? (bool) ws_keeper_words_signed($kind, $column, array($from)) : !empty($signed[$id]);
        } elseif (ws_keeper_words_hand($kind, $places[$id] ?? 0, $line)) {
            $signed[$id] = true;
        }
    }

    return array_keys(array_filter($signed));
}
