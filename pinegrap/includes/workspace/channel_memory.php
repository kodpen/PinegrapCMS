<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a channel's memory: entries the members and the agents keep
 * (a title, a text, tags, pinned, an expiry) in any channel, and the index
 * every agent brief carries (ids, titles and tags, the pinned entries first,
 * then the newest, then the channel's decision lines, within a size the
 * brief can afford): the agent reads the entries it needs on demand. A
 * record may be filed under a project. ws_memory_kind() tells the three kinds
 * apart: a channel's record, a person's own (user_id), which nobody else
 * reads, and the general memory (channel_id 0 and user_id 0).
 * ws_memory_can_read() and ws_memory_can_write() decide all three. Who marked
 * a message (a person or an application) is read here too.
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
 * The longest title, text and tag of an entry, and its most tags.
 */
define('WS_MEMORY_TITLE_MAX', 150);
define('WS_MEMORY_TEXT_MAX', 4000);
define('WS_MEMORY_TAG_MAX', 32);
define('WS_MEMORY_TAGS_MAX', 10);
define('WS_MEMORY_PROJECT_MAX', 80);

/**
 * The digest's default size in characters: room for the brief's other parts.
 */
define('WS_MEMORY_DIGEST_MAX', 6000);

/**
 * How many of the channel's decisions, the newest, the brief lists; a count
 * line names the rest, which the agent lists with workspace.decisions.list.
 */
define('WS_MEMORY_BRIEF_DECISIONS', 10);

/**
 * The most records a memory's index lists line by line in the brief; past
 * it the brief carries the pinned records and the projects with their counts.
 */
define('WS_MEMORY_DIGEST_LINES', 40);

/** Characters of a record's text a row of the Memory tab shows. */
define('WS_MEMORY_PANEL_LINE', 160);

/** Records of one memory the Memory tab's search shows. */
define('WS_MEMORY_PANEL_SEARCH', 100);

// A writer's memory changes in one channel within this many seconds go into
// one note: the channel's last note is extended rather than a new one written.
define('WS_MEMORY_NOTE_BURST', 300);

// A note longer than this starts a new one, so a long burst stays readable.
define('WS_MEMORY_NOTE_MAX', 3000);

/**
 * Marks and selectors of a letter that nobody sees: the grapheme joiner, the
 * Khmer inherent vowels, the Mongolian and the variation selectors.
 */
define('WS_MEMORY_TAG_UNSEEN', '\x{034F}\x{17B4}\x{17B5}\x{180B}-\x{180F}\x{FE00}-\x{FE0F}\x{E0100}-\x{E01EF}');

/**
 * One tag as stored and as a filter compares it: trimmed, without a leading
 * #, lower case. A dotted capital I is folded to a plain i first, written as
 * one character or as two: lowered alone it becomes an i with a combining
 * dot, another tag than the one typed with an i. A tag holding a combining
 * mark is composed where the intl extension is there, so a word typed with
 * its marks apart is the word typed composed; any other is left as it is,
 * since stored tags that no mark is in are looked for in the form they have.
 * Pure.
 *
 * @param mixed $tag
 * @return string
 */
function ws_memory_tag($tag)
{
    $tag = mb_strtolower(str_replace(array("\u{0130}", "I\u{0307}", "i\u{0307}"), 'i', ltrim(trim((string) $tag), '#')));

    if (class_exists('Normalizer') && preg_match('/\p{M}/u', $tag)) {
        $composed = Normalizer::normalize($tag, Normalizer::FORM_C);
        $tag = is_string($composed) ? $composed : $tag;
    }

    return $tag;
}

/**
 * Whether a folded tag (ws_memory_tag()) may be stored: one word of letters
 * and digits of any script, their combining marks, dots, dashes and
 * underscores, beginning with a letter or a digit. The two joiners, which
 * nobody sees, count only where a script writes with them: after a mark and
 * before a letter without case, and the non-joiner between Arabic letters.
 * Pure.
 *
 * @param mixed $tag
 * @return bool
 */
function ws_memory_tag_allowed($tag)
{
    $letter = '\p{Ll}\p{Lo}\p{Lm}\p{N}';

    return (mb_strlen((string) $tag) <= WS_MEMORY_TAG_MAX)
        && (preg_match('/^(?!.*[' . WS_MEMORY_TAG_UNSEEN . '])[' . $letter . '](?:[' . $letter . '\p{Mn}\p{Mc}_.\-]'
            . '|(?<=\p{M})[\x{200C}\x{200D}](?=\p{Lo})|(?<=\p{Arabic})\x{200C}(?=\p{Arabic}))*\z/u', (string) $tag) === 1);
}

/**
 * A refused tag as its refusal names it: cut at the longest a tag may be, a
 * character nobody sees written as its code ([U+200F]). Pure.
 *
 * @param mixed $tag
 * @return string
 */
function ws_memory_tag_shown($tag)
{
    // What is not UTF-8 becomes a question mark.
    $tag = mb_convert_encoding((string) $tag, 'UTF-8', 'UTF-8');
    $cut = mb_substr($tag, 0, WS_MEMORY_TAG_MAX);

    return preg_replace_callback('/(?! )[\p{C}\p{Z}' . WS_MEMORY_TAG_UNSEEN . ']/u', function ($match) {
        return '[U+' . str_pad(strtoupper(ltrim(bin2hex(mb_convert_encoding($match[0], 'UTF-32BE', 'UTF-8')), '0')), 4, '0', STR_PAD_LEFT) . ']';
    }, $cut) . (($cut === $tag) ? '' : '…');
}

/**
 * An entry's tags as stored: trimmed, lower case, without a leading #,
 * each once, in the order given. Pure.
 *
 * @param string|string[] $tags a list, or one text split at commas and spaces
 * @return string[]
 */
function ws_memory_tags($tags)
{
    if (!is_array($tags)) {
        $tags = preg_split('/[\s,]+/u', (string) $tags);
    }

    $out = array();

    foreach ($tags as $tag) {
        $tag = ws_memory_tag($tag);

        if (($tag !== '') && !in_array($tag, $out, true)) {
            $out[] = $tag;
        }
    }

    return $out;
}

/**
 * A record's project as stored: trimmed, inner spaces folded to one, ''
 * for none. Its case is kept: a project is a heading people read. Pure.
 *
 * @param mixed $project
 * @return string
 */
function ws_memory_project($project)
{
    return trim((string) preg_replace('/\s+/u', ' ', (string) $project));
}

/**
 * The key projects are folded by (the Memory tab's headings, the projects
 * read): lower case, a dotted capital I taken as i first, since PHP lower
 * cases it to i and a combining dot while the column's case-insensitive
 * collation reads it as i. Pure.
 *
 * @param string $project ws_memory_project()
 * @return string
 */
function ws_memory_project_key($project)
{
    return mb_strtolower(str_replace("\u{0130}", 'i', (string) $project), 'UTF-8');
}

/**
 * The kind of a record, or of the place given for one: a person's own
 * (user_id set, whatever the channel), the general memory (in no channel and
 * nobody's) or a channel's. The one function that tells them apart: a
 * channel_id of 0 alone says nothing. Pure.
 *
 * @param array|null $row ws_channel_memory, or a place (a channel row,
 *                        ws_memory_general_channel(), ws_memory_person_place())
 * @param string     $key the field holding the channel id: channel_id of a
 *                        record, id of a place
 * @return string person | general | channel, '' for no record
 */
function ws_memory_kind($row, $key = 'channel_id')
{
    if (!is_array($row) || !array_key_exists($key, $row)) {
        return '';
    }

    if ((int) ($row['user_id'] ?? 0) > 0) {
        return 'person';
    }

    return ((int) $row[$key] === 0) ? 'general' : 'channel';
}

/**
 * Whether a record (or a place given for one) is the general memory. Pure.
 *
 * @param array|null $row as ws_memory_kind()
 * @param string     $key as ws_memory_kind()
 * @return bool
 */
function ws_memory_is_general($row, $key = 'channel_id')
{
    return ws_memory_kind($row, $key) === 'general';
}

/**
 * What ws_memory_check() and the routes take for the general memory where
 * they take a channel: an id of 0 and nothing else.
 *
 * @return array id
 */
function ws_memory_general_channel()
{
    return array('id' => 0);
}

/**
 * What ws_memory_check() takes for a person's own memory where it takes a
 * channel. Pure.
 *
 * @param int $user_id
 * @return array id, user_id
 */
function ws_memory_person_place($user_id)
{
    return array('id' => 0, 'user_id' => (int) $user_id);
}

/**
 * Whether a record is kept in this place: the same kind, the same channel
 * and the same person. Pure.
 *
 * @param array $row   ws_channel_memory
 * @param array $place a channel row, ws_memory_general_channel() or
 *                     ws_memory_person_place()
 * @return bool
 */
function ws_memory_in_place($row, $place)
{
    $kind = ws_memory_kind($row);

    if (($kind === '') || ($kind !== ws_memory_kind($place, 'id'))) {
        return false;
    }

    return ($kind === 'person')
        ? ((int) $row['user_id'] === (int) $place['user_id'])
        : ((int) $row['channel_id'] === (int) $place['id']);
}

/**
 * What is wrong with a memory entry: '' when nothing is. Pure: the time is
 * given so an expiry in the past is refused against the caller's clock.
 *
 * @param array $entry title, text, tags (ws_memory_tags() form), expires_at
 *                     (0 for never), project (optional)
 * @param int   $now
 * @return string
 */
function ws_memory_entry_problem($entry, $now)
{
    $fault = ws_memory_entry_fault($entry, $now);

    return $fault ? $fault['error'] : '';
}

/**
 * The first fault of a memory entry and the field it is in, or null. Pure.
 *
 * @param array $entry as ws_memory_entry_problem()
 * @param int   $now
 * @return array|null field, error
 */
function ws_memory_entry_fault($entry, $now)
{
    $title = trim((string) ($entry['title'] ?? ''));
    $text = trim((string) ($entry['text'] ?? ''));
    $tags = (array) ($entry['tags'] ?? array());
    $expires_at = (int) ($entry['expires_at'] ?? 0);

    $fault = function ($field, $error) {
        return array('field' => $field, 'error' => $error);
    };

    if ($title === '') {
        return $fault('title', lang('A memory entry needs a title.'));
    }

    if (mb_strlen($title) > WS_MEMORY_TITLE_MAX) {
        return $fault('title', lang(array('string' => 'A memory entry\'s title is at most {var:1} characters.', 'vars' => WS_MEMORY_TITLE_MAX)));
    }

    if (mb_strlen(ws_memory_project($entry['project'] ?? '')) > WS_MEMORY_PROJECT_MAX) {
        return $fault('project', lang(array('string' => 'A memory entry\'s project is at most {var:1} characters.', 'vars' => WS_MEMORY_PROJECT_MAX)));
    }

    if (mb_strlen($text) > WS_MEMORY_TEXT_MAX) {
        return $fault('text', lang(array('string' => 'A memory entry\'s text is at most {var:1} characters.', 'vars' => WS_MEMORY_TEXT_MAX)));
    }

    if (count($tags) > WS_MEMORY_TAGS_MAX) {
        return $fault('tags', lang(array('string' => 'A memory entry has at most {var:1} tags.', 'vars' => WS_MEMORY_TAGS_MAX)));
    }

    foreach ($tags as $tag) {
        if (!ws_memory_tag_allowed($tag)) {
            return $fault('tags', lang(array('string' => 'The tag "{var:2}" cannot be used: a tag is one word of letters, digits, dots, dashes or underscores, at most {var:1} characters.', 'vars' => array(WS_MEMORY_TAG_MAX, ws_memory_tag_shown($tag)))));
        }
    }

    if (($expires_at < 0) || (($expires_at > 0) && ($expires_at <= (int) $now))) {
        return $fault('expires_at', lang('A memory entry\'s expiry must be in the future, or left empty.'));
    }

    return null;
}

/**
 * The index of a channel's memory for an agent's brief: the live entries,
 * pinned first and then the newest, each as "- #id title [tags]" on one
 * line (no texts: the agent reads the entries it needs with
 * workspace.memory.get), then the newest WS_MEMORY_BRIEF_DECISIONS decision
 * lines and a line counting the older ones. In an agent channel the
 * general memory's index comes first, each line naming the record's
 * project, inside the same size. A memory of more than
 * WS_MEMORY_DIGEST_LINES live records gives its pinned lines, then its
 * projects with their counts and the reads that list a project. A line that
 * no longer fits is left out whole, never cut, with every line after it,
 * and the count left out closes the digest so the agent knows to read the
 * rest. A person's own index stands after the general one. Pure.
 *
 * @param array[] $entries   id, title, tags, pinned, expires_at, updated_at
 * @param array[]  $decisions body, marked_at (newest first)
 * @param int      $now
 * @param int      $max       characters
 * @param int|null $decisions_total the channel's decisions, when $decisions
 *                                  holds only the newest; null counts $decisions
 * @param array[]  $general   the general memory's records, as $entries plus project
 * @param bool     $across    the decisions are every agent channel's: the
 *                            heading says so and a decision's channel
 *                            (its 'channel' name, '' for this one) leads its line
 * @param array    $projects  'memory' / 'general' => project, count rows of
 *                            all the live records (ws_memory_projects()), when
 *                            the rows given are not all of them; left out, the
 *                            live rows are counted
 * @param array[]  $person    the asker's own records, as $general; the
 *                            caller gives them to that person's private
 *                            window alone
 * @param string   $reader    what reads a record and finds one, for a
 *                            reader told beside the index how it is used;
 *                            '' the workspace.memory routes, each heading
 *                            naming its own
 * @return string '' when there is nothing to tell
 */
function ws_memory_digest($entries, $decisions, $now, $max = WS_MEMORY_DIGEST_MAX, $decisions_total = null, $general = array(), $across = false, $projects = array(), $person = array(), $reader = '')
{
    $given = count((array) $decisions);
    $decisions = array_slice(array_values((array) $decisions), 0, WS_MEMORY_BRIEF_DECISIONS);
    $older = max(0, (($decisions_total === null) ? $given : (int) $decisions_total) - count($decisions));
    $live = function ($rows) use ($now) {
        $out = array();

        foreach ((array) $rows as $entry) {
            $expires_at = (int) ($entry['expires_at'] ?? 0);

            if (($expires_at === 0) || ($expires_at > (int) $now)) {
                $out[] = $entry;
            }
        }

        usort($out, function ($a, $b) {
            $pinned = (int) !empty($b['pinned']) - (int) !empty($a['pinned']);

            if ($pinned !== 0) {
                return $pinned;
            }

            $newer = (int) ($b['updated_at'] ?? 0) - (int) ($a['updated_at'] ?? 0);

            return ($newer !== 0) ? $newer : ((int) ($b['id'] ?? 0) - (int) ($a['id'] ?? 0));
        });

        return $out;
    };

    $one_line = function ($text) {
        return trim(preg_replace('/\s+/u', ' ', (string) $text));
    };

    $sections = array();
    $summed = array();
    // How many lines open each memory's section with its pinned records.
    $pinned = array();

    foreach (array('general' => $general, 'person' => $person, 'memory' => $entries) as $key => $rows) {
        $rows = $live($rows);
        $counts = isset($projects[$key]) ? ws_memory_project_counts($projects[$key]) : null;

        if ($counts === null) {
            $counts = ws_memory_project_counts(array_map(function ($entry) {
                return array('project' => $entry['project'] ?? '', 'count' => 1);
            }, $rows));
        }

        $total = array_sum(array_column($counts, 'count'));

        // A large memory: its pinned records, then its projects counted.
        if ($total > WS_MEMORY_DIGEST_LINES) {
            $summed[$key] = $total;
            $rows = array_values(array_filter($rows, function ($entry) {
                return !empty($entry['pinned']);
            }));

            foreach ($counts as $count) {
                $sections[$key . '_projects'][] = '- ' . (($count['project'] === '') ? '(no project)' : $one_line($count['project'])) . ': ' . (int) $count['count'];
            }
        }

        foreach ($rows as $entry) {
            $tags = ws_memory_tags($entry['tags'] ?? array());
            $project = ws_memory_project($entry['project'] ?? '');
            $line = '- #' . (int) ($entry['id'] ?? 0) . ' ' . (($key !== 'memory') && ($project !== '') ? $one_line($project) . ': ' : '') . $one_line($entry['title'] ?? '');

            if ($tags) {
                $line .= ' [' . implode(', ', $tags) . ']';
            }

            $sections[$key][] = $line;

            if (!empty($entry['pinned'])) {
                $pinned[$key] = ($pinned[$key] ?? 0) + 1;
            }
        }
    }

    foreach ($decisions as $decision) {
        $body = $one_line($decision['body'] ?? '');

        $where = $across ? $one_line($decision['channel'] ?? '') : '';

        if ($body !== '') {
            $sections['decisions'][] = '- ' . (($where !== '') ? '#' . $where . ': ' : '') . $body;
        }
    }

    if (!$sections && ($older === 0)) {
        return '';
    }

    $read = ($reader !== '') ? ':' : ' (read an entry with workspace.memory.get, its id without the #):';
    $by = function ($name, $key, $list = '', $counts = '') use ($summed, $reader) {
        if ($reader !== '') {
            return $name . ' by project, ' . (int) ($summed[$key] ?? 0) . ' records:';
        }

        return $name . ' by project, ' . (int) ($summed[$key] ?? 0) . ' records (list a project\'s index with ' . $list . ' and project=<name>, the counts with ' . $counts . ', or find an entry with search=<words>):';
    };
    $headings = array(
        'general'          => 'General memory of the site' . (isset($summed['general']) ? ', pinned' : '') . $read,
        'general_projects' => $by('General memory', 'general', 'workspace.memory.general.list', 'workspace.memory.projects'),
        'person'           => 'The memory of the person who asked, theirs alone' . (isset($summed['person']) ? ', pinned' : '') . $read,
        'person_projects'  => $by('The memory of the person who asked', 'person'),
        'memory'           => 'Channel memory' . (isset($summed['memory']) ? ', pinned' : '') . $read,
        'memory_projects'  => $by('Channel memory', 'memory', 'workspace.memory.list', 'workspace.memory.projects and channel_id'),
        'decisions' => $across ? 'Decisions in the agent channels (one made in another channel names it first):' : 'Decisions in this channel:',
    );
    $decisions_list = $across ? 'workspace.decisions.list (agent_channels only)' : 'workspace.decisions.list';

    // Lays the lines out within a budget for them; the closing count is not
    // in it, so a digest that runs past $max is laid out again with less.
    // The pinned lines of every memory take their room first, so the
    // general memory's unpinned lines, laid out before the channel's, never
    // push a pinned channel record out of the brief; the order stays.
    $lay = function ($budget) use ($headings, $sections, $pinned, $older, $decisions_list, $reader) {
        $out = array();
        $used = 0;
        $left = 0;
        $left_general = false;
        $kept = array();
        // A pinned line left out holds back every unpinned one as well.
        $full = false;

        foreach (array(true, false) as $pinned_pass) {

            foreach ($headings as $key => $heading) {
                foreach ((array) ($sections[$key] ?? array()) as $index => $line) {
                    if (($index < ($pinned[$key] ?? 0)) !== $pinned_pass) {
                        continue;
                    }

                    $cost = mb_strlen($line) + 1 + (empty($kept[$key]) ? mb_strlen($heading) + 2 : 0);

                    // Once a line does not fit, the lines after it wait too,
                    // so a short old line never takes the place of a newer one.
                    if ($full || ($used + $cost > $budget)) {
                        $full = true;
                        $left++;
                        $left_general = $left_general || (strpos($key, 'general') === 0);
                        continue;
                    }

                    $kept[$key][$index] = $line;
                    $used += $cost;
                }
            }
        }

        foreach ($headings as $key => $heading) {
            if (!empty($kept[$key])) {
                ksort($kept[$key]);
                $out[] = $heading . "\n" . implode("\n", $kept[$key]);
            }
        }

        // One count closes the digest: the lines the size left out and the
        // older decisions together, or the older decisions alone.
        if ($left > 0) {
            $out[] = '(' . ($left + $older) . ' more not shown: list them with ' . (($reader !== '')
                ? ($reader . ' (search or project)' . (!empty($sections['decisions']) ? (', the decisions with ' . $decisions_list) : ''))
                : (($left_general ? 'workspace.memory.general.list, ' : '') . 'workspace.memory.list and ' . $decisions_list)) . '.)';
        } elseif ($older > 0) {
            $out[] = '(' . $older . ' older decisions not shown: list them with ' . $decisions_list . '.)';
        }

        return implode("\n\n", $out);
    };

    $digest = $lay($max);

    for ($budget = $max; (mb_strlen($digest) > $max) && ($budget > 0);) {
        $budget -= mb_strlen($digest) - $max;
        $digest = $lay($budget);
    }

    return $digest;
}

/* ---------------------------------------------------------------------------
   The rows
   --------------------------------------------------------------------------- */

/**
 * Whether the memory table is there: files land before the upgrade runs.
 *
 * @return bool
 */
function ws_memory_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_channel_memory', 'updated_by_id');
    }

    return $ready;
}

/**
 * Whether ws_channel_memory has the project column (step 11.0.236), which
 * the general memory needs too: before it, channel_id 0 is never written.
 *
 * @return bool
 */
function ws_memory_project_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_memory_ready() && pg_schema_has('ws_channel_memory', 'project');
    }

    return $ready;
}

/**
 * Whether ws_channel_memory says whose a record is (user_id) and through
 * which assistant it was written (step 11.0.437): before it, no person has
 * a memory of their own.
 *
 * @return bool
 */
function ws_memory_person_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = ws_memory_project_ready() && pg_schema_has('ws_channel_memory', 'user_id') && pg_schema_has('ws_channel_memory', 'written_via');
    }

    return $ready;
}

/**
 * Whether this number may have a memory of its own to read: the Site
 * keeper's rows are its notebook (site_keeper_notebook.php), which no reader
 * of the memory gives, whoever asks for its number.
 *
 * @param int $user_id
 * @return bool
 */
function ws_memory_person_kept($user_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

    return ((int) $user_id > 0) && !pg_user_id_is_keeper($user_id) && ws_memory_person_ready();
}

/**
 * Leaves every person's own records out of a query over ws_channel_memory:
 * what each read of the table that is not one person's own list carries, a
 * list over channel_id 0 above all. '1 = 1' before the column is there.
 *
 * @param string $alias the table's alias with its dot, '' for none
 * @return string
 */
function ws_memory_shared_sql($alias = '')
{
    return pg_schema_has('ws_channel_memory', 'user_id') ? ($alias . 'user_id = 0') : '1 = 1';
}

/**
 * Whether one of these agent channels opens the general memory: the keeper
 * may post in it and, where $allowed is given (the application Claude works
 * through), Claude may be asked in it too. Pure but for the callables.
 *
 * @param array[]       $channels ws_channels rows
 * @param callable      $can_post channel => bool
 * @param callable|null $allowed  channel => bool, null for no further limit
 * @return bool
 */
function ws_memory_general_reached($channels, $can_post, $allowed = null)
{
    foreach ((array) $channels as $channel) {
        if ($can_post($channel) && (($allowed === null) || $allowed($channel))) {
            return true;
        }
    }

    return false;
}

/**
 * Whether this person keeps the general memory: they may post in an agent
 * channel (the channel memory's rule carried over). Keepers read and write
 * it beside those ws_memory_can_read() and ws_memory_can_write() let in; the
 * API's general routes ask this rule alone. An application
 * acts as the person who owns it; the application Claude works through
 * ($claude) only while Claude may be asked in such a channel, as it reads a
 * channel only where it may be asked (ws_api_channel_or_404()).
 *
 * @param array $viewer
 * @param bool  $claude the caller is the application Claude works through
 * @return bool
 */
function ws_memory_general_can($viewer, $claude = false)
{
    static $cache = array();

    if (!ws_memory_project_ready() || !function_exists('ws_agent_channel_ready') || !ws_agent_channel_ready() || empty($viewer['member'])) {
        return false;
    }

    $claude = $claude && function_exists('ws_claude_channel_allowed');
    $key = (int) ($GLOBALS['ws_membership_generation'] ?? 0) . ':' . ws_person_key($viewer['id'] ?? 0) . ($claude ? ':claude' : '');

    if (!array_key_exists($key, $cache)) {
        $cache[$key] = ws_memory_general_reached(
            (array) db_items("SELECT * FROM ws_channels WHERE agent_channel = 1 AND kind IN ('public', 'private', 'guest') AND archived_at = 0 ORDER BY id LIMIT 200"),
            function ($channel) use ($viewer) {
                return ws_can_post_channel($viewer, $channel);
            },
            $claude ? 'ws_claude_channel_allowed' : null
        );
    }

    return $cache[$key];
}

/**
 * Who reads and who writes the general memory. Read: the team's members who
 * may use assistants, and whoever keeps it. Written: of those members the
 * roles from Administrator to Manager, and whoever keeps it. Pure.
 *
 * @param bool $member     in the team
 * @param int  $role       0 administrator, 1 designer, 2 manager, 3 user
 * @param bool $assistants "May use assistants" is on for them
 * @param bool $keeps      ws_memory_general_can()
 * @param bool $write
 * @return bool
 */
function ws_memory_general_verdict($member, $role, $assistants, $keeps, $write)
{
    if (!$member) {
        return false;
    }

    return $keeps || ($assistants && (!$write || ((int) $role <= 2)));
}

/**
 * Whether a person's own record is this reader's: the person it belongs to
 * and nobody else, whatever their role. A guest has no account (id 0) and
 * an account that left the team reads nothing here, and the Site keeper has
 * its notebook in place of one. Pure.
 *
 * @param array $viewer
 * @param int   $user_id whose record it is
 * @return bool
 */
function ws_memory_person_is($viewer, $user_id)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_keeper_number.php');

    return !empty($viewer['member']) && ((int) $user_id > 0) && !pg_user_id_is_keeper($user_id) && ((int) ($viewer['id'] ?? 0) === (int) $user_id);
}

/**
 * Whether this person reads the general memory, or with $write writes it.
 *
 * @param array $viewer
 * @param bool  $write
 * @return bool
 */
function ws_memory_general_reach($viewer, $write)
{
    if (!ws_memory_project_ready() || empty($viewer['member'])) {
        return false;
    }

    return ws_memory_general_verdict(true, (int) ($viewer['role'] ?? 3), ws_user_may_use_assistants((int) ($viewer['id'] ?? 0)), ws_memory_general_can($viewer), $write);
}

/**
 * Whether assistants may use this person's own memory: their switch "Use my
 * memory" (ws_profiles.assistant_memory), on until they turn it off. It
 * holds assistants alone: the person reads their records all the same.
 *
 * @param int $user_id
 * @return bool false before the columns are there
 */
function ws_memory_person_on($user_id)
{
    if (((int) $user_id <= 0) || !ws_memory_person_ready() || !pg_schema_has('ws_profiles', 'assistant_memory')) {
        return false;
    }

    // A person without a profile row never turned it off; a failed read is
    // no '0', and nothing of theirs is given then.
    return (string) db_value("SELECT COUNT(*) FROM ws_profiles WHERE user_id = '" . (int) $user_id . "' AND assistant_memory = 0") === '0';
}

/**
 * Whether the switch is what keeps assistants from this person's own memory:
 * they turned "Use my memory" off. False where there is no such memory, or
 * where the read failed: ws_memory_person_on() is false there too, and no
 * switch is the reason.
 *
 * @param int $user_id
 * @return bool
 */
function ws_memory_person_off($user_id)
{
    if (((int) $user_id <= 0) || !ws_memory_person_ready() || !pg_schema_has('ws_profiles', 'assistant_memory')) {
        return false;
    }

    return (int) db_value("SELECT COUNT(*) FROM ws_profiles WHERE user_id = '" . (int) $user_id . "' AND assistant_memory = 0") > 0;
}

/**
 * Whether this person may read a record: a channel's by the channel's
 * readers, a person's own by that person alone, the general memory's by
 * ws_memory_general_reach(). An application acts as the person who owns it,
 * and so never reads somebody else's own record. A door whose answer others
 * read (a channel, a flow's report) leaves persons' records out itself.
 *
 * @param array $viewer
 * @param array $row ws_channel_memory
 * @return bool
 */
function ws_memory_can_read($viewer, $row)
{
    switch (ws_memory_kind($row)) {
        case 'person':
            return ws_memory_person_is($viewer, $row['user_id']);

        case 'general':
            return ws_memory_general_reach($viewer, false);

        case 'channel':
            return ws_can_read_channel($viewer, ws_channel($row['channel_id']));
    }

    return false;
}

/**
 * Whether this person may write into a memory: a channel's, the general one
 * (ws_memory_general_channel()) or a person's own (ws_memory_person_place()).
 *
 * @param array      $viewer
 * @param array|null $channel
 * @return bool
 */
function ws_memory_can_write($viewer, $channel)
{
    switch (ws_memory_kind($channel, 'id')) {
        case 'person':
            return ws_memory_person_is($viewer, $channel['user_id']);

        case 'general':
            return ws_memory_general_reach($viewer, true);

        case 'channel':
            return ws_can_post_channel($viewer, $channel);
    }

    return false;
}

/**
 * The memory a panel action addresses, for whoever may read it: general=1
 * the general memory, mine=1 the viewer's own (no person's id is taken from
 * the request), otherwise the channel of channel_id as
 * ws_action_channel() reads it.
 *
 * @param array $viewer
 * @param array $request
 * @return array|string a place as ws_memory_check() takes it, or the refusal
 */
function ws_memory_action_channel($viewer, $request)
{
    $mine = !empty($request['mine']);

    if (!$mine && empty($request['general'])) {
        return ws_action_channel($viewer, $request);
    }

    if ($mine ? !ws_memory_person_ready() : !ws_memory_project_ready()) {
        return lang('The database has to be updated first.');
    }

    if ($mine) {
        return ws_memory_person_is($viewer, $viewer['id'] ?? 0) ? ws_memory_person_place($viewer['id']) : lang('Only a member of the team has a memory of their own.');
    }

    return ws_memory_general_reach($viewer, false) ? ws_memory_general_channel() : lang('The general memory is read by whoever may use assistants or may post in an agent channel.');
}

/**
 * Whether ws_messages says who marked a message as a kind and an id.
 *
 * @return bool
 */
function ws_marks_kind_ready()
{
    static $ready = null;

    if ($ready === null) {
        $ready = pg_schema_has('ws_messages', 'marked_by_kind');
    }

    return $ready;
}

/**
 * Whether an application (an agent) marked the message, not a person.
 *
 * @param array $row ws_messages
 * @return bool
 */
function ws_mark_by_app($row)
{
    return ((string) ($row['marked_by_kind'] ?? 'user') === 'app') && ((int) ($row['marked_by'] ?? 0) > 0);
}

/**
 * The person ids among the markers of these messages, for ws_people().
 *
 * @param array[] $rows ws_messages
 * @return int[]
 */
function ws_mark_people_ids($rows)
{
    $ids = array();

    foreach ((array) $rows as $row) {
        if (((int) ($row['marked_by'] ?? 0) > 0) && !ws_mark_by_app($row)) {
            $ids[] = (int) $row['marked_by'];
        }
    }

    return array_values(array_unique($ids));
}

/**
 * The name of who marked a message: a person from $people, or the
 * application an agent writes through; '' when nobody did.
 *
 * @param array $row    ws_messages
 * @param array $people ws_people()
 * @return string
 */
function ws_mark_by_name($row, $people)
{
    $id = (int) ($row['marked_by'] ?? 0);

    if ($id <= 0) {
        return '';
    }

    if (ws_mark_by_app($row)) {
        return (string) (ws_app_sender($id, (int) ($row['marked_at'] ?? 0))['name'] ?? '');
    }

    return (string) ($people[$id]['name'] ?? '');
}

/**
 * The name of a writer of an entry.
 *
 * @param string $kind user | app
 * @param int    $id
 * @return string
 */
function ws_memory_writer_name($kind, $id)
{
    if ((int) $id <= 0) {
        return '';
    }

    return ($kind === 'app') ? (string) (ws_app_sender((int) $id)['name'] ?? '') : ws_person_name((int) $id);
}

/**
 * Whether a channel shows the Memory tab: an agent is in it (an allowed
 * channel-agent row). Elsewhere its memory opens from the channel settings.
 *
 * @param int $channel_id
 * @return bool
 */
function ws_memory_tab_shown($channel_id)
{
    if (!function_exists('ws_agents_ready') || !ws_agents_ready()) {
        return false;
    }

    return (int) db_value("SELECT COUNT(*) FROM ws_channel_agents WHERE channel_id = '" . (int) $channel_id . "' AND allowed = 1") > 0;
}

/**
 * One entry, or null.
 *
 * @param int $id
 * @return array|null
 */
function ws_memory_row($id)
{
    if (!ws_memory_ready() || ((int) $id <= 0)) {
        return null;
    }

    $row = db_item("SELECT * FROM ws_channel_memory WHERE id = '" . (int) $id . "'");

    return (is_array($row) && $row) ? $row : null;
}

/**
 * Takes an entry in hand: whoever reads it to write it back (a person's save
 * on the Memory screen, a job's working note, an application's correction)
 * waits for the one before, or the later write would put back the text it
 * had read. GET_LOCK names belong to the whole database server, hence the
 * database. After five seconds it goes on without the lock.
 *
 * @param int  $id
 * @param bool $held false gives it back
 * @return void
 */
function ws_memory_in_hand($id, $held = true)
{
    $lock = "CONCAT('pg_ws_memory_', MD5(CONCAT(DATABASE(), ':', " . (int) $id . ")))";

    db_value($held ? ("SELECT GET_LOCK(" . $lock . ", 5)") : ("SELECT RELEASE_LOCK(" . $lock . ")"));
}

/**
 * A memory's entries, pinned first and then the newest: a channel's, the
 * general memory's, or one person's own, which no other list holds.
 *
 * @param int  $channel_id 0 for the general memory
 * @param bool $expired    the expired ones too
 * @param int  $user_id    whose own memory, 0 for a channel's or the general
 * @param bool $whole      the rows whole; false: what an index names of them
 *                         (ws_memory_digest()), with no text
 * @return array[]
 */
function ws_memory_rows($channel_id, $expired = true, $user_id = 0, $whole = true)
{
    if (!ws_memory_ready() || (((int) $user_id > 0) && !ws_memory_person_kept($user_id))) {
        return array();
    }

    $columns = $whole ? '*' : ('id, channel_id, title, tags, pinned, expires_at, updated_at' . (ws_memory_project_ready() ? ', project' : ''));

    return (array) db_items("SELECT " . $columns . " FROM ws_channel_memory
        WHERE " . (((int) $user_id > 0) ? ("user_id = '" . (int) $user_id . "'") : ("channel_id = '" . (int) $channel_id . "' AND " . ws_memory_shared_sql()))
        . ($expired ? '' : " AND (expires_at = 0 OR expires_at > '" . time() . "')") . "
        ORDER BY pinned DESC, updated_at DESC, id DESC
        LIMIT 500");
}

/**
 * The texts of these records. Whoever may read them is decided before.
 *
 * @param int[] $ids
 * @return array id => text
 */
function ws_memory_texts($ids)
{
    $ids = array_filter(array_map('intval', (array) $ids));

    return $ids ? array_column((array) db_items("SELECT id, text FROM ws_channel_memory WHERE id IN (" . implode(', ', $ids) . ")"), 'text', 'id') : array();
}

/**
 * The first line of a record's text as a row of the Memory tab shows it:
 * the first line that is not blank, trimmed, cut at $max characters with an
 * ellipsis. Pure.
 *
 * @param string $text
 * @param int    $max
 * @return string
 */
function ws_memory_first_line($text, $max = 160)
{
    foreach (preg_split('/\R/u', (string) $text) as $line) {
        $line = trim((string) preg_replace('/\s+/u', ' ', $line));

        if ($line !== '') {
            return (mb_strlen($line) > $max) ? rtrim(mb_substr($line, 0, max(1, $max - 1))) . '…' : $line;
        }
    }

    return '';
}

/**
 * Records under their project headings, as the Memory tab folds them: the
 * projects in alphabetical order (case left aside), the records without a
 * project last, each heading's records in the order given (pinned first,
 * then the newest, as ws_memory_rows() reads them). Pure.
 *
 * @param array[] $entries ws_memory_present() (project)
 * @return array[] project ('' for none), entries
 */
function ws_memory_groups($entries)
{
    $groups = array();

    foreach ((array) $entries as $entry) {
        $project = ws_memory_project($entry['project'] ?? '');
        $key = ws_memory_project_key($project);

        if (!isset($groups[$key])) {
            $groups[$key] = array('project' => $project, 'entries' => array());
        }

        $groups[$key]['entries'][] = $entry;
    }

    uksort($groups, function ($a, $b) {
        if (($a === '') || ($b === '')) {
            return ($a === '') - ($b === '');
        }

        return pg_geo_label_compare($a, $b);
    });

    return array_values($groups);
}

/**
 * The line a row of the Memory tab shows under its title: the text's first
 * line, or with a search the text around the first word found
 * (ws_memory_search_snippet()), as long as a first line. Pure.
 *
 * @param string   $text
 * @param string[] $terms ws_memory_search_terms(), none for no search
 * @return string
 */
function ws_memory_panel_line($text, $terms)
{
    $terms = array_values(array_filter(array_map('strval', (array) $terms), 'strlen'));

    if (!$terms) {
        return ws_memory_first_line($text, WS_MEMORY_PANEL_LINE);
    }

    return ws_memory_search_snippet($text, $terms, WS_MEMORY_PANEL_LINE);
}

/**
 * The expiry a save of the Memory tab's form stores. The form's date field
 * holds a day only, run to its end; a day left as the form opened it keeps
 * the moment stored, so an expiry set to a time through the API is not moved
 * to the day's end by an edit of the title, and an expired entry is saved
 * without its past day being refused. Pure but for strtotime().
 *
 * @param string     $day     the date field (YYYY-MM-DD), '' for none
 * @param bool       $kept    the field still holds the day it opened with
 * @param array|null $current the entry changed, null for a new one
 * @return int 0 for never
 */
function ws_memory_panel_expiry($day, $kept, $current)
{
    $day = trim((string) $day);

    if ($kept && is_array($current) && ($day !== '')) {
        return (int) ($current['expires_at'] ?? 0);
    }

    return ($day === '') ? 0 : (int) strtotime($day . ' 23:59:59');
}

/**
 * An entry as the panel and the API give it.
 *
 * @param array $row ws_channel_memory
 * @param bool  $text with its text (the list leaves it out)
 * @return array
 */
function ws_memory_present($row, $text = true)
{
    $expires_at = (int) $row['expires_at'];
    $out = array(
        'id'         => (int) $row['id'],
        'channel_id' => (int) $row['channel_id'],
        'general'    => ws_memory_is_general($row),
        'project'    => ws_memory_project($row['project'] ?? ''),
        'title'      => (string) $row['title'],
        'tags'       => ws_memory_tags((string) $row['tags']),
        'pinned'     => !empty($row['pinned']),
        'expires_at' => $expires_at,
        'expired'    => ($expires_at > 0) && ($expires_at <= time()),
        'author'     => array('kind' => (string) $row['author_kind'], 'id' => (int) $row['author_id'], 'name' => ws_memory_writer_name((string) $row['author_kind'], (int) $row['author_id'])),
        'updated_by' => array('kind' => (string) $row['updated_by_kind'], 'id' => (int) $row['updated_by_id'], 'name' => ws_memory_writer_name((string) $row['updated_by_kind'], (int) $row['updated_by_id'])),
        'created_at' => (int) $row['created_at'],
        'updated_at' => (int) $row['updated_at'],
    );

    if ($text) {
        $out['text'] = (string) $row['text'];
    }

    return $out;
}

/**
 * What whoever may not write into a memory is told. Pure but for lang().
 *
 * @param string $kind ws_memory_kind()
 * @return string
 */
function ws_memory_write_refusal($kind)
{
    if ($kind === 'person') {
        return lang('A person\'s own memory is kept by that person alone.');
    }

    return ($kind === 'general')
        ? lang('The general memory is written by administrators, designers and managers, and by whoever may post in an agent channel.')
        : lang('You cannot post in that channel.');
}

/**
 * What a write of an entry would store, checked: the fields given over the
 * entry as it is (a new one: empty, not pinned, never expiring, no project).
 * ws_memory_can_write() says who may; the entry changed has to be in the
 * place given; the panel and the API share this.
 *
 * @param array      $viewer
 * @param array      $channel a channel row, ws_memory_general_channel() or
 *                            ws_memory_person_place()
 * @param array      $input   title, text, tags (a list or one text), pinned, expires_at (0 never), project
 * @param array|null $current the entry changed, null for a new one
 * @return array ok, error, field, forbidden, values (title, text, tags as text,
 *               pinned, expires_at, project; user_id too for a person's own),
 *               secret (the kind of thing refused, ws_memory_secret_kind(), '' for none)
 */
function ws_memory_check($viewer, $channel, $input, $current = null)
{
    $fail = function ($error, $field = '', $forbidden = false, $secret = '') {
        return array('ok' => false, 'error' => $error, 'field' => $field, 'forbidden' => $forbidden, 'values' => array(), 'secret' => $secret);
    };

    if (!ws_memory_ready()) {
        return $fail(lang('The database has to be updated first.'));
    }

    $kind = ws_memory_kind($channel, 'id');

    if ((($kind === 'general') && !ws_memory_project_ready()) || (($kind === 'person') && !ws_memory_person_ready())) {
        return $fail(lang('The database has to be updated first.'));
    }

    if (!ws_memory_can_write($viewer, $channel)) {
        return $fail(ws_memory_write_refusal($kind), '', true);
    }

    // An entry is changed where it is kept, never into another memory.
    if ($current && !ws_memory_in_place($current, $channel)) {
        return $fail(lang('That memory entry could not be found.'));
    }

    if (!ws_memory_project_ready() && array_key_exists('project', (array) $input) && (ws_memory_project($input['project']) !== '')) {
        return $fail(lang('The database has to be updated first.'), 'project');
    }

    $pick = function ($key, $default) use ($input, $current) {
        if (array_key_exists($key, (array) $input) && ($input[$key] !== null)) {
            return $input[$key];
        }

        return ($current && array_key_exists($key, $current)) ? $current[$key] : $default;
    };

    $entry = array(
        'title'      => trim((string) $pick('title', '')),
        'text'       => trim(str_replace("\r\n", "\n", (string) $pick('text', ''))),
        'tags'       => ws_memory_tags($pick('tags', '')),
        'expires_at' => (int) $pick('expires_at', 0),
        'project'    => ws_memory_project($pick('project', '')),
    );

    // An expiry kept as it was may have passed meanwhile: only a new one is
    // held against the clock.
    $check = $entry;

    if ($current && ((int) $current['expires_at'] === $entry['expires_at'])) {
        $check['expires_at'] = 0;
    }

    $fault = ws_memory_entry_fault($check, time());

    if ($fault) {
        return $fail($fault['error'], $fault['field']);
    }

    // Pinning an entry stored before this check, or giving it an expiry,
    // writes none of its words anew.
    if (!$current || ws_memory_words_changed($current, $entry)) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/memory_secrets.php');

        $secret = ws_memory_secret_fault($entry, $kind === 'person');

        if ($secret) {
            return $fail($secret['error'], $secret['field'], false, $secret['kind']);
        }
    }

    $entry['tags'] = implode(',', $entry['tags']);
    $entry['pinned'] = (int) (bool) $pick('pinned', 0);

    // Whose it is goes with the checked values, so that a person's entry
    // cannot be saved as a general one.
    if ($kind === 'person') {
        $entry['user_id'] = (int) $channel['user_id'];
    }

    return array('ok' => true, 'error' => '', 'field' => '', 'forbidden' => false, 'values' => $entry, 'secret' => '');
}

/**
 * Whether a write changes an entry's title, text, tags or project. Pure.
 *
 * @param array $row   ws_channel_memory
 * @param array $entry title, text, tags (ws_memory_tags() form), project
 * @return bool
 */
function ws_memory_words_changed($row, $entry)
{
    return ((string) ($row['title'] ?? '') !== $entry['title'])
        || (trim(str_replace("\r\n", "\n", (string) ($row['text'] ?? ''))) !== $entry['text'])
        || (ws_memory_tags((string) ($row['tags'] ?? '')) !== $entry['tags'])
        || (ws_memory_project($row['project'] ?? '') !== $entry['project']);
}

/**
 * Whether checked values hold what an entry already stores: title, text,
 * tags (in their stored order), pinned, expires_at and, where the column is
 * there, project. The values come from ws_memory_check(), so a tag in
 * another case or a trailing space is already folded as stored. Pure.
 *
 * @param array $row     ws_channel_memory
 * @param array $values  ws_memory_check()['values']
 * @param bool  $project whether the project column is compared (ws_memory_project_ready())
 * @return bool
 */
function ws_memory_unchanged($row, $values, $project)
{
    if (((string) ($row['title'] ?? '') !== (string) ($values['title'] ?? ''))
        || ((string) ($row['text'] ?? '') !== (string) ($values['text'] ?? ''))
        || (ws_memory_tags((string) ($row['tags'] ?? '')) !== ws_memory_tags((string) ($values['tags'] ?? '')))
        || ((int) ($row['pinned'] ?? 0) !== (int) ($values['pinned'] ?? 0))
        || ((int) ($row['expires_at'] ?? 0) !== (int) ($values['expires_at'] ?? 0))) {
        return false;
    }

    return !$project || (ws_memory_project($row['project'] ?? '') === ws_memory_project($values['project'] ?? ''));
}

/**
 * Writes an entry checked by ws_memory_check(). A person's own entry (the
 * values' user_id) is told to no channel.
 *
 * @param int        $channel_id 0 for the general memory and a person's own
 * @param array      $values  ws_memory_check()['values']
 * @param string     $kind    user | app: who writes
 * @param int        $id      their user or application id
 * @param array|null $current the entry changed, null for a new one
 * @param string     $via     the assistant that wrote it for them (pinegrap_ai,
 *                            claude, model), '' when they wrote it themselves
 * @return int the entry's id; an update that changes nothing writes
 *             nothing (no UPDATE, no note, updated_at and updated_by stay);
 *             0 for a person's own entry before the columns are there
 */
function ws_memory_save($channel_id, $values, $kind, $id, $current = null, $via = '')
{
    $user_id = (int) (is_array($current) ? ($current['user_id'] ?? 0) : ($values['user_id'] ?? 0));

    if (($user_id > 0) && !ws_memory_person_ready()) {
        return 0;
    }

    // A repeated write (an agent sending again after a lost answer) would
    // otherwise move the entry up the brief's index and note the channel.
    if ($current && ws_memory_unchanged($current, $values, ws_memory_project_ready())) {
        return (int) $current['id'];
    }

    $kind = ($kind === 'app') ? 'app' : 'user';
    $now = time();
    $set = "title = '" . e($values['title']) . "',
        text = '" . e($values['text']) . "',
        tags = '" . e($values['tags']) . "',
        pinned = '" . (int) $values['pinned'] . "',
        expires_at = '" . (int) $values['expires_at'] . "',
        updated_by_kind = '" . $kind . "',
        updated_by_id = '" . (int) $id . "',
        updated_at = '" . $now . "'";

    if (ws_memory_project_ready()) {
        $set .= ",
        project = '" . e(ws_memory_project($values['project'] ?? '')) . "'";
    }

    if (ws_memory_person_ready()) {
        $set .= ",
        written_via = '" . e(mb_substr((string) $via, 0, 16)) . "'";
    }

    if ($current) {
        if (($user_id > 0) && ((string) $current['title'] !== (string) $values['title'])) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_kept.php');
            ws_talk_kept_before(array($current));
        }

        db("UPDATE ws_channel_memory SET " . $set . " WHERE id = '" . (int) $current['id'] . "'");
        ws_memory_note_of($current, (string) $values['title'], 'changed', $kind, $id);

        return (int) $current['id'];
    }

    if ($user_id > 0) {
        $channel_id = 0;
        $set .= ",
        user_id = '" . $user_id . "'";
    }

    db("INSERT INTO ws_channel_memory SET " . $set . ",
        channel_id = '" . (int) $channel_id . "',
        author_kind = '" . $kind . "',
        author_id = '" . (int) $id . "',
        created_at = '" . $now . "'");

    $new_id = (int) mysqli_insert_id(db::$con);

    if ($new_id > 0) {
        ws_memory_note_of(array('id' => $new_id, 'channel_id' => (int) $channel_id, 'user_id' => $user_id), (string) $values['title'], 'added', $kind, $id);
    }

    return $new_id;
}

/**
 * The place a record is kept in, as ws_memory_check() and
 * ws_memory_can_write() take it; null when its channel is gone.
 *
 * @param array $row ws_channel_memory
 * @return array|null
 */
function ws_memory_place($row)
{
    switch (ws_memory_kind($row)) {
        case 'person':
            return ws_memory_person_place($row['user_id']);

        case 'general':
            return ws_memory_general_channel();

        case 'channel':
            return ws_channel($row['channel_id']);
    }

    return null;
}

/**
 * Deletes an entry: whoever may write into the memory it is kept in.
 *
 * @param array      $viewer
 * @param array      $row    ws_channel_memory
 * @param array|null $writer kind (user | app) and id of who deletes, for the
 *                           channel's note; null for the viewer as a person
 * @return array ok, error, forbidden
 */
function ws_memory_delete($viewer, $row, $writer = null)
{
    if (!ws_memory_can_write($viewer, ws_memory_place($row))) {
        return array('ok' => false, 'error' => ws_memory_write_refusal(ws_memory_kind($row)), 'forbidden' => true);
    }

    if ((int) ($row['user_id'] ?? 0) > 0) {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_kept.php');
        ws_talk_kept_before(array($row));
    }

    db("DELETE FROM ws_channel_memory WHERE id = '" . (int) $row['id'] . "'");

    $writer = is_array($writer) ? $writer : array('kind' => 'user', 'id' => (int) $viewer['id']);
    ws_memory_note_of($row, (string) $row['title'], 'deleted', (string) $writer['kind'], (int) $writer['id']);

    return array('ok' => true, 'error' => '', 'forbidden' => false);
}

/**
 * Why a channel's record may not move to the general memory, null when it
 * may: a record of an agent channel, moved by whoever may post in that
 * channel and writes the general memory. A person's own record never moves:
 * it may hold what nobody else is to read. Pure.
 *
 * @param array|null $row         ws_channel_memory
 * @param array|null $channel     the record's channel
 * @param bool       $can_post    the mover may post in the channel
 * @param bool       $can_general the mover writes the general memory
 * @return array|null error, forbidden; null when the move may go
 */
function ws_memory_move_fault($row, $channel, $can_post, $can_general)
{
    if (ws_memory_kind($row) === 'person') {
        return array('error' => lang('A person\'s own memory entry does not move to the general memory.'), 'forbidden' => false);
    }

    if (!is_array($row) || ws_memory_is_general($row)) {
        return array('error' => lang('This entry is in the general memory already.'), 'forbidden' => false);
    }

    if (!$can_post) {
        return array('error' => lang('You cannot post in that channel.'), 'forbidden' => true);
    }

    if (!ws_agent_channel_is($channel)) {
        return array('error' => lang('Only an agent channel\'s entries move to the general memory.'), 'forbidden' => false);
    }

    if (!$can_general) {
        return array('error' => ws_memory_write_refusal('general'), 'forbidden' => true);
    }

    return null;
}

/**
 * Checks moving a channel's record to the general memory.
 *
 * @param array $viewer
 * @param array $row ws_channel_memory
 * @return array ok, error, forbidden, unavailable (the database not updated
 *               yet), secret (as ws_memory_check())
 */
function ws_memory_move_check($viewer, $row)
{
    if (!ws_memory_project_ready() || !function_exists('ws_agent_channel_ready') || !ws_agent_channel_ready()) {
        return array('ok' => false, 'error' => lang('The database has to be updated first.'), 'forbidden' => false, 'unavailable' => true, 'secret' => '');
    }

    $channel = (ws_memory_kind($row) === 'channel') ? ws_channel($row['channel_id']) : null;
    $fault = ws_memory_move_fault($row, $channel, is_array($channel) && ws_can_post_channel($viewer, $channel), ws_memory_can_write($viewer, ws_memory_general_channel()));

    if ($fault) {
        return array('ok' => false, 'unavailable' => false, 'secret' => '') + $fault;
    }

    // An entry stored before the check does not reach more readers with what
    // no memory keeps.
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/memory_secrets.php');

    $secret = ws_memory_secret_fault($row, false);

    return array(
        'ok'          => !$secret,
        'error'       => $secret ? $secret['error'] : '',
        'forbidden'   => false,
        'unavailable' => false,
        'secret'      => $secret ? $secret['kind'] : '',
    );
}

/**
 * Moves a record checked by ws_memory_move_check() to the general memory:
 * the same id, project, tags and text, in no channel.
 *
 * @param array  $row  ws_channel_memory
 * @param string $kind user | app: who moves it
 * @param int    $id   their user or application id
 * @return void
 */
function ws_memory_move_general($row, $kind, $id)
{
    // Asked again where it is written: nothing brings a person's own record
    // before everybody.
    if (ws_memory_kind($row) !== 'channel') {
        return;
    }

    db("UPDATE ws_channel_memory SET
        channel_id = 0,
        updated_by_kind = '" . (($kind === 'app') ? 'app' : 'user') . "',
        updated_by_id = '" . (int) $id . "',
        updated_at = '" . time() . "'
        WHERE id = '" . (int) $row['id'] . "' AND " . ws_memory_shared_sql());

    ws_memory_note(0, (int) $row['id'], (string) $row['title'], 'changed', $kind, $id);
}

/* ---------------------------------------------------------------------------
   The channel's note when its memory changes
   --------------------------------------------------------------------------- */

/**
 * The note's first line: which memory changed. Pure but for lang().
 *
 * @param bool $general the general memory (channel_id 0)
 * @return string
 */
function ws_memory_note_head($general)
{
    return $general ? lang('General memory updated') : lang('Channel memory updated');
}

/**
 * One entry's line of the note. Pure but for lang().
 *
 * @param int    $entry_id
 * @param string $title
 * @param string $action added | changed | deleted
 * @return string
 */
function ws_memory_note_entry_line($entry_id, $title, $action)
{
    // One line whatever the title holds.
    $title = trim(preg_replace('/\s+/u', ' ', (string) $title));
    $vars = array((string) (int) $entry_id, $title);

    if ($action === 'deleted') {
        return lang(array('string' => '#{var:1} {var:2} - deleted', 'vars' => $vars));
    }

    if ($action === 'changed') {
        return lang(array('string' => '#{var:1} {var:2} - changed', 'vars' => $vars));
    }

    return lang(array('string' => '#{var:1} {var:2} - added', 'vars' => $vars));
}

/**
 * The note's last line: who changed it. A person by their mention tag, an
 * application by its name. Pure but for lang().
 *
 * @param string $kind user | app
 * @param int    $id
 * @param string $app_name the application's name, for kind app
 * @return string
 */
function ws_memory_note_by_line($kind, $id, $app_name = '')
{
    $who = ($kind === 'app') ? (((string) $app_name !== '') ? (string) $app_name : ('#' . (int) $id)) : ('<@user:' . (int) $id . '>');

    return lang(array('string' => 'by {var:1}', 'vars' => $who));
}

/**
 * The note's whole text. Pure.
 *
 * @param string   $head  ws_memory_note_head()
 * @param string[] $lines ws_memory_note_entry_line() lines
 * @param string   $by    ws_memory_note_by_line()
 * @return string
 */
function ws_memory_note_body($head, $lines, $by)
{
    return $head . "\n" . implode("\n", (array) $lines) . "\n" . $by;
}

/**
 * The burst rule: the text the channel's last note takes with one more
 * entry line, or null when a new note is written instead. The last
 * message is extended only when it is a system note of the same memory
 * (its head) by the same writer (its last line), written within
 * WS_MEMORY_NOTE_BURST seconds and still short enough. A line already in
 * it (the same entry and action) leaves it as it is. Pure.
 *
 * @param array|null $last  the channel's last message: kind, sender_kind, body, created_at, deleted_at
 * @param string     $head
 * @param string     $line
 * @param string     $by
 * @param int        $now
 * @return string|null
 */
function ws_memory_note_merge($last, $head, $line, $by, $now)
{
    if (!is_array($last) || (($last['sender_kind'] ?? '') !== 'system') || (($last['kind'] ?? '') !== 'system')
        || ((int) ($last['deleted_at'] ?? 0) > 0) || (((int) $now - (int) ($last['created_at'] ?? 0)) > WS_MEMORY_NOTE_BURST)) {
        return null;
    }

    $parts = explode("\n", (string) $last['body']);

    if ((count($parts) < 3) || ($parts[0] !== $head) || ($parts[count($parts) - 1] !== $by)) {
        return null;
    }

    $lines = array_slice($parts, 1, -1);

    if (in_array($line, $lines, true)) {
        return (string) $last['body'];
    }

    $lines[] = $line;
    $body = ws_memory_note_body($head, $lines, $by);

    return (mb_strlen($body) > WS_MEMORY_NOTE_MAX) ? null : $body;
}

/**
 * The channels a note goes to: the entry's own channel, or for the general
 * memory every agent channel that is not archived.
 *
 * @param int $channel_id 0 for the general memory
 * @return int[]
 */
function ws_memory_note_channels($channel_id)
{
    if ((int) $channel_id > 0) {
        return array((int) $channel_id);
    }

    if (!function_exists('ws_agent_channel_ready') || !ws_agent_channel_ready()) {
        return array();
    }

    return array_map('intval', array_column((array) db_items("SELECT id FROM ws_channels
        WHERE agent_channel = 1 AND kind IN ('public', 'private', 'guest') AND archived_at = 0 ORDER BY id LIMIT 200"), 'id'));
}

/**
 * Tells of a record's change where its readers are: its channel, or for the
 * general memory the agent channels. A person's own record is told to
 * nobody: its title alone would say what they keep.
 *
 * @param array  $row    id, channel_id, user_id
 * @param string $title
 * @param string $action added | changed | deleted
 * @param string $kind   user | app: who changed it
 * @param int    $id     their user or application id
 * @return int how many channels were told
 */
function ws_memory_note_of($row, $title, $action, $kind, $id)
{
    if (!in_array(ws_memory_kind($row), array('channel', 'general'), true)) {
        return 0;
    }

    return ws_memory_note((int) $row['channel_id'], (int) $row['id'], $title, $action, $kind, $id);
}

/**
 * Tells the channel that its memory changed: a system note (drawn as
 * ws-msg-system) naming the entry, the change and who made it. A system
 * message wakes no agent, makes no agent request and is no step of a reply
 * chain, so the loop guard never counts it. A burst by the same writer
 * extends the channel's last note (ws_memory_note_merge()).
 *
 * @param int    $channel_id 0 for the general memory: the note goes into every agent channel
 * @param int    $entry_id
 * @param string $title
 * @param string $action added | changed | deleted
 * @param string $kind   user | app: who changed it
 * @param int    $id     their user or application id
 * @return int how many channels were told
 */
function ws_memory_note($channel_id, $entry_id, $title, $action, $kind, $id)
{
    $kind = ($kind === 'app') ? 'app' : 'user';
    $head = ws_memory_note_head((int) $channel_id === 0);
    $line = ws_memory_note_entry_line($entry_id, $title, $action);
    $by = ws_memory_note_by_line($kind, $id, ($kind === 'app') ? (string) (ws_app_sender((int) $id)['name'] ?? '') : '');
    $now = time();
    $told = 0;

    foreach (ws_memory_note_channels($channel_id) as $target) {
        $last_id = (int) db_value("SELECT last_message_id FROM ws_channels WHERE id = '" . $target . "'");
        $last = ($last_id > 0) ? db_item("SELECT id, kind, sender_kind, body, created_at, deleted_at FROM ws_messages WHERE id = '" . $last_id . "' AND channel_id = '" . $target . "'") : null;
        $merged = ws_memory_note_merge($last ? $last : null, $head, $line, $by, $now);

        if ($merged !== null) {
            if ($merged !== (string) $last['body']) {
                db("UPDATE ws_messages SET body = '" . e($merged) . "' WHERE id = '" . (int) $last['id'] . "'");

                // Open screens read the message again (interact.php).
                if (function_exists('ws_message_touch')) {
                    ws_message_touch((int) $last['id']);
                }
            }
        } else {
            ws_message_system($target, ws_memory_note_body($head, array($line), $by));
        }

        $told++;
    }

    return $told;
}

/**
 * Deletes the entries expired more than 30 days ago and those of channels
 * that are gone (a discussion deleted with what was said in it). A general
 * record (channel_id 0) has no channel to lose: only its expiry ends it.
 *
 * @param int $limit
 * @return int how many
 */
function ws_memory_sweep($limit = 500)
{
    if (!ws_memory_ready()) {
        return 0;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_memory_write.php');
    ws_memory_records_sweep(time());

    $ids = array_map('intval', (array) db_values("SELECT m.id FROM ws_channel_memory m
        LEFT JOIN ws_channels c ON c.id = m.channel_id
        WHERE (m.expires_at > 0 AND m.expires_at < '" . (time() - 30 * 86400) . "') OR (c.id IS NULL AND m.channel_id > 0)
        LIMIT " . max(1, (int) $limit)));

    if ($ids) {
        $own = ws_memory_person_ready() ? (array) db_items("SELECT user_id, title FROM ws_channel_memory WHERE id IN (" . implode(',', $ids) . ") AND user_id > 0") : array();

        if ($own) {
            require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_kept.php');
            ws_talk_kept_before($own);
        }

        db("DELETE FROM ws_channel_memory WHERE id IN (" . implode(',', $ids) . ")");
    }

    return count($ids);
}

/**
 * Whether this channel shows the general memory, in the brief of an agent
 * that is an application and in the Memory tab: an agent channel, asked by someone who keeps the general
 * memory, while no guest reads along. What an agent answers from its brief
 * is read by the guest too.
 *
 * @param array $viewer
 * @param array $channel
 * @return bool
 */
function ws_memory_brief_general($viewer, $channel)
{
    return function_exists('ws_agent_channel_is') && ws_agent_channel_is($channel) && ws_memory_general_can($viewer) && !ws_memory_guests_read($channel);
}

/**
 * Whether somebody outside the team reads this channel: a guest's room, a
 * channel shared with a guest now, or a discussion of either.
 *
 * @param array|null $channel
 * @return bool
 */
function ws_memory_guests_read($channel)
{
    if (ws_channel_is_guest($channel) || ws_channel_share_open($channel)) {
        return true;
    }

    $parent = ws_thread_parent_channel($channel);

    return is_array($parent) && (ws_channel_is_guest($parent) || ws_channel_share_open($parent));
}

/**
 * The words of the Memory screen (assets/js/workspace_memory.js).
 *
 * @return array key => text
 */
function ws_memory_js_strings()
{
    return array(
        'tab_memory'        => lang('Memory'),
        'mem_open'          => lang('Channel memory'),
        'mem_help'          => lang('What the members and the agents of this channel should keep knowing. Agents see the titles and tags in every request and read the entries they need.'),
        'mem_empty'         => lang('Nothing in this channel\'s memory yet.'),
        'mem_add'           => lang('New record'),
        'mem_edit_title'    => lang('Memory record'),
        'mem_delete'        => lang('Delete'),
        'mem_delete_ask'    => lang('Delete this memory entry? It cannot be undone.'),
        'mem_title'         => lang('Title'),
        'mem_text'          => lang('Text'),
        'mem_tags'          => lang('Tags'),
        'mem_tags_help'     => lang('Up to 10 words, separated by commas.'),
        'mem_pinned'        => lang('Pinned: first in the list agents see'),
        'mem_expires'       => lang('Expires on'),
        'mem_expires_help'  => lang('Left empty, it never expires. An expired entry leaves the agents\' list and is deleted 30 days later.'),
        'mem_save'          => lang('Save'),
        'mem_cancel'        => lang('Cancel'),
        'mem_unsaved'       => lang('Changes not saved'),
        'mem_discard'       => lang('Discard the changes'),
        'mem_saved'         => lang('Saved.'),
        'mem_expired'       => lang('Expired'),
        'mem_pin_mark'      => lang('Pinned'),
        'mem_by'            => ws_js_template('Written by {var:1} on {var:2}', 2),
        'mem_by_via'        => ws_js_template('Written by {var:1} through {var:2} on {var:3}', 3),
        'mem_changed'       => ws_js_template('changed by {var:1} on {var:2}', 2),
        'mem_changed_via'   => ws_js_template('changed by {var:1} through {var:2} on {var:3}', 3),
        'mem_last_via'      => ws_js_template('{var:1}, through {var:2}', 2),
        'mem_new'           => lang('New'),
        'mem_until'         => ws_js_template('Until {var:1}', 1),
        'mem_tab_general'   => lang('General'),
        'mem_tab_channel'   => lang('This channel'),
        'mem_tab_person'    => lang('Mine'),
        'mem_lead_general'  => lang('Every assistant and agent of the site reads this. No passwords, keys or personal details.'),
        'mem_lead_channel'  => lang('Whoever reads this channel, and its assistants. No passwords, keys or personal details.'),
        'mem_lead_person'   => lang('Only you and the assistant working for you. No passwords or keys.'),
        'mem_general_empty' => lang('Nothing in the general memory yet.'),
        'mem_person_empty'  => lang('Nothing in your memory yet.'),
        'mem_use'           => lang('Use my memory'),
        'mem_paused'        => lang('Paused'),
        'mem_not_found'     => lang('That memory entry could not be found.'),
        'mem_example'       => lang('For example: We write to customers formally and sign with the shop\'s name.'),
        'mem_stored'        => ws_js_template('Stored now: {var:1}', 1),
        'mem_stored_none'   => lang('empty'),
        'mem_project'       => lang('Project'),
        'mem_project_help'  => lang('Records are listed under their project. Left empty, under No project.'),
        'mem_no_project'    => lang('No project'),
        'mem_move'          => lang('Move to the general memory'),
        'mem_move_ask'      => lang('Move this entry to the general memory? Every assistant and agent of the site reads it then.'),
        'mem_moved'         => lang('Moved to the general memory.'),
        'mem_search'        => lang('Search the memory'),
        'mem_search_none'   => lang('No entry holds these words.'),
        'mem_search_more'   => lang('Only the first matches are shown. Add a word to narrow them.'),
    );
}
