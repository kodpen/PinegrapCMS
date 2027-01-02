<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - The sentences of an article visitors read today that a change of
 * the Site keeper's leaves as they stand. The second check asks a source for
 * what a change brings; a person's own sentence that stood there before has
 * none, and the check is told which those are; whether the change is suitable
 * stays its own word. They are found by comparing the two texts, never by the word of the
 * check or of the writer: whatever is not plainly the old sentence counts as new.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_try_guard.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_sentences.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_sources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_links.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_second_spelling.php');

/** Under which name an item of the check lists them. */
define('WS_KEEPER_STOOD_KEY', 'sentences that stood on the site before');

/** Most of them in a change; the ones past it count as new. */
define('WS_KEEPER_STOOD_MOST', 300);

/** Short forms that ws_keeper_sentence_ends() does not know in small letters. */
define('WS_KEEPER_STOOD_SHORT', array('co', 'rev', 'abb', 'exkl', 'okt', 'dez', 'uzm', 'şti', 'tel', 'janv', 'févr', 'déc'));

/**
 * Can the sentences of a paragraph be told apart? Not where one ends without
 * an end sign, in a short number or what may be an abbreviation, where the
 * next begins with a small letter or a short number, or where a tag, a
 * quotation or brackets go over its end. A number of four digits or more, a
 * year, ends a sentence and begins one. Pure.
 *
 * @param string[]  $texts sentences (ws_keeper_try_pieces())
 * @param bool|null $read  ws_keeper_reading()
 * @return bool
 */
function ws_keeper_stood_apart($texts, &$read)
{
    foreach ($texts as $at => $text) {
        $open = array();

        foreach (array_column(ws_keeper_reading('all', '/<\/?[a-z](?:"[^"]*"|\'[^\']*\'|[^>"\'])*+>/iu', $text, $read), 0) as $tag) {
            $name = strtolower((string) (ws_keeper_reading('match', '/\A<\/?([a-z][a-z0-9-]*)/i', $tag, $read)[1] ?? ''));

            if ($tag[1] !== '/') {
                $open[] = $name;
            } elseif (array_pop($open) !== $name) {
                return false;
            }
        }

        $plain = html_entity_decode(ws_keeper_reading('replace', '/<[^>]*>/u', $text, $read, ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $quotes = substr_count(strtr($plain, array('“' => '"', '”' => '"', '„' => '"')), '"');

        if ($open || ($quotes % 2) || (substr_count($plain, '(') !== substr_count($plain, ')')) || (substr_count($plain, '[') !== substr_count($plain, ']')) || (substr_count($plain, '«') !== substr_count($plain, '»'))) {
            return false;
        }

        if (($at > 0) && ws_keeper_reading('match', '/\A[^\p{L}\p{N}]*(?:\p{Ll}|(?!\d{4})\p{N})/u', $plain, $read)) {
            return false;
        }

        if ($at === count($texts) - 1) {
            continue;
        }

        $end = ws_keeper_reading('match', '/(\S*?)([.!?…]+)[^\p{L}\p{N}.!?…]*\z/u', $plain, $read);

        // "3.", "e.g.", "Dr.", "etc." and "bzw." do not end a sentence for sure. In small letters, as "Rome." does.
        if (!$end || (($end[2] === '.') && (!ws_keeper_sentence_ends(mb_strtolower($end[1], 'UTF-8'), $read)
            || ws_keeper_reading('match', '/\p{N}(?<!\d{4})\z|\A[^\p{L}]*(?:' . implode('|', WS_KEEPER_STOOD_SHORT) . '|[^aeiouyıöüäáàâéèêíîóôúû\P{L}]+)\z/iu', $end[1], $read)))) {
            return false;
        }
    }

    return true;
}

/**
 * A text as its sentences in their order. A heading, and a paragraph whose
 * sentences cannot be told apart, is one of them as a whole. Pure.
 *
 * @param string $value
 * @return array[]|null mark (its tags and words, letter for letter but for the
 *                      space between), text, run (the number of its paragraph),
 *                      head (is it a heading), heads (level => the place of
 *                      each heading it stands under), parts (the tags around
 *                      it, is it a whole paragraph, its texts); null where it cannot be read
 */
function ws_keeper_stood_units($value)
{
    $read = true;
    // A line of a text without tags is a paragraph, unless the next goes on with it.
    $runs = (strpos((string) $value, '<') === false) ? ws_keeper_reading('split', '/\R\s*(?!\s|\p{Ll})/u', (string) $value, $read) : array((string) $value);
    $units = array();
    $heads = array();
    $number = 0;
    $add = function ($around, $texts) use (&$units, &$heads, &$number, &$read) {
        $level = 0;
        $number++;

        foreach ($around as $tag) {
            $level = in_array($tag['name'], array('h1', 'h2', 'h3', 'h4', 'h5', 'h6'), true) ? (int) $tag['name'][1] : $level;
        }

        if ($level > 0) {
            $heads = array_filter($heads, function ($other) use ($level) {
                return $other < $level;
            }, ARRAY_FILTER_USE_KEY);
        }

        $whole = ($level > 0) || !ws_keeper_stood_apart($texts, $read);

        foreach ($whole ? array(implode(' ', $texts)) : $texts as $text) {
            $parts = array(array_column($around, 'raw'), $whole, $whole ? $texts : array($text));
            $units[] = array('mark' => md5(serialize($parts)), 'text' => $text, 'run' => $number, 'head' => $level > 0, 'heads' => $heads, 'parts' => $parts);
        }

        if ($level > 0) {
            $heads[$level] = count($units) - 1;
        }
    };

    foreach ($runs as $run) {
        $pieces = ws_keeper_try_pieces($run);

        if (($pieces === null) || !$read) {
            return null;
        }

        $around = array();
        $texts = array();

        foreach ($pieces as $piece) {
            if ($piece['kind'] === 'text') {
                $texts[] = $piece['raw'];
                continue;
            }

            // A picture may stand inside a sentence.
            if ($piece['kind'] === 'mark') {
                continue;
            }

            if ($texts) {
                $add($around, $texts);
                $texts = array();
            }

            if ($piece['kind'] === 'open') {
                $around[] = $piece;
            } elseif (!$around || (array_pop($around)['name'] !== $piece['name'])) {
                return null;
            }
        }

        if ($texts) {
            $add($around, $texts);
        }
    }

    return $read ? $units : null;
}

/**
 * Which sentence of a text is which of another one, in their order: what both
 * begin and end with, and between that the next one that is the same. Pure.
 *
 * @param array[] $was ws_keeper_stood_units()
 * @param array[] $is
 * @return int[] the place in $is => the place in $was
 */
function ws_keeper_stood_matched($was, $is)
{
    $was = array_column($was, 'mark');
    $is = array_column($is, 'mark');
    $most = min(count($was), count($is));
    $pairs = array();

    for ($head = 0; ($head < $most) && ($was[$head] === $is[$head]); $head++) {
        $pairs[$head] = $head;
    }

    for ($tail = 1; ($tail <= $most - $head) && ($was[count($was) - $tail] === $is[count($is) - $tail]); $tail++) {
        $pairs[count($is) - $tail] = count($was) - $tail;
    }

    $from = $head;

    for ($at = $head; $at <= count($is) - $tail; $at++) {
        $found = array_search($is[$at], array_slice($was, $from, max(0, count($was) - $tail + 1 - $from)), true);

        if ($found !== false) {
            $pairs[$at] = $from + $found;
            $from += $found + 1;
        }
    }

    return $pairs;
}

/**
 * Does something new stand right before a sentence, in its paragraph or at the
 * end of the one before? Wherever in the text: on top of an article too, as
 * "They were fined." then speaks of whoever the news names. A heading between
 * the two breaks that. A line of sources between them says nothing of anybody,
 * so what stands before it counts. Pure.
 *
 * @param array[] $units ws_keeper_stood_units() of the new text
 * @param int[]   $pairs ws_keeper_stood_matched()
 * @param int     $at    the place of the sentence
 * @param array   $end   ws_keeper_sources_places()
 * @return bool
 */
function ws_keeper_stood_after_new($units, $pairs, $at, $end = array())
{
    $before = $at - 1;

    while (isset($end[$before]) && !$units[$before]['head']) {
        $before--;
    }

    return ($before >= 0) && !isset($pairs[$before]) && !$units[$at]['head'];
}

/**
 * The sentences of a text by whether they stood in the one before: the same
 * as a whole letter for letter, in the same order and under the same headings.
 * One new word makes a sentence new. So does something new right before it
 * (ws_keeper_stood_after_new()), and that the one before it went or was
 * altered: whom or what it speaks of ("They were fined.") may hang on that
 * one. The line of sources and the note about AI that end an article speak of
 * nobody: as they stood before they stay old, whatever stands before them. One
 * that differs in links to open pages of the site alone is old too, and named
 * apart; so is one whose spelling alone may have been mended, with the old
 * sentence beside it. Pure but for the note's language and $open.
 *
 * @param string $was
 * @param string $is
 * @param callable $mark the note of a text, as for ws_keeper_marked_texts()
 * @param callable|null $open ws_keeper_links_open(); null where a link makes a sentence new
 * @param bool          $spell are sentences with a mended spelling named apart; they are new otherwise
 * @return array stood, linked, fresh (string[]), spelled (before and after of each)
 */
function ws_keeper_stood_sentences($was, $is, $mark = 'ws_keeper_mark_said', $open = null, $spell = false)
{
    $before = ws_keeper_stood_units($was);
    $after = ws_keeper_stood_units($is);

    if (($before === null) || ($after === null)) {
        return array('stood' => array(), 'linked' => array(), 'spelled' => array(), 'fresh' => array((string) $is));
    }

    $after = $open ? ws_keeper_links_marked($before, $after, $open) : $after;
    $after = $spell ? ws_keeper_spelled_marked($before, $after) : $after;
    $pairs = ws_keeper_stood_matched($before, $after);
    $kept = array_flip($pairs);
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_posts.php');
    $end = ws_keeper_sources_places($after, $pairs, (string) $mark($was));
    $out = array('stood' => array(), 'linked' => array(), 'spelled' => array(), 'fresh' => array());

    foreach ($after as $at => $unit) {
        $old = $pairs[$at] ?? null;
        $same = isset($end[$at]) || (($old !== null) && (($old === 0) || isset($kept[$old - 1])) && !ws_keeper_stood_after_new($after, $pairs, $at, $end) && (array_map(function ($head) use ($pairs) {
            return $pairs[$head] ?? -1;
        }, $unit['heads']) === $before[$old]['heads']));

        if ($same && isset($unit['spelled'])) {
            $out['spelled'][] = array('before' => $unit['spelled'], 'after' => $unit['text']);
            continue;
        }

        $out[$same ? (empty($unit['linked']) ? 'stood' : 'linked') : 'fresh'][] = $unit['text'];
    }

    return $out;
}

/**
 * The old sentences of a change of an article's answers. One that stands in
 * anything new too, alone or as a part of it, counts as new, as does all of
 * them where the title changes. Pure.
 *
 * @param mixed $from  the answers before
 * @param mixed $after the changed answers
 * @param array $roles field => role (ws_keeper_article_form()['writes'])
 * @param callable|null $open   ws_keeper_links_open(); null where a link makes a sentence new
 * @param array         $linked set to those with such a link, as the rest is handed back
 * @param bool          $spell   are those with a mended spelling told apart
 * @param array         $spelled set to them: field => before and after of each
 * @return array field => sentences as they stand there
 */
function ws_keeper_stood_of($from, $after, $roles, $open = null, &$linked = array(), $spell = false, &$spelled = array())
{
    $linked = array();
    $spelled = array();

    if (!is_array($from) || !is_array($after) || array_intersect(array_keys(array_intersect($roles, array('title'))), array_keys($after))) {
        return array();
    }

    $stood = array();
    $fresh = array();

    foreach ($after as $name => $value) {
        if (!is_string($value)) {
            continue;
        }

        $was = (in_array($roles[$name] ?? '', array('summary', 'text'), true) && is_string($from[$name] ?? null)) ? $from[$name] : null;
        $found = ($was === null) ? array('stood' => array(), 'linked' => array(), 'spelled' => array(), 'fresh' => array($value)) : ws_keeper_stood_sentences($was, $value, 'ws_keeper_mark_said', $open, $spell);
        $stood[$name] = array('stood' => $found['stood'], 'linked' => $found['linked'], 'spelled' => $found['spelled']);
        $fresh = array_merge($fresh, $found['fresh']);
    }

    $read = true;
    $news = mb_strtolower(implode("\n", array_map(function ($text) use (&$read) {
        return ws_keeper_try_plain($text, $read);
    }, $fresh)));
    $room = WS_KEEPER_STOOD_MOST;
    $out = array('stood' => array(), 'linked' => array(), 'spelled' => array());

    foreach ($stood as $name => $lists) {
        foreach ($lists as $list => $sentences) {
            foreach ($sentences as $sentence) {
                $plain = mb_strtolower(ws_keeper_try_plain(is_array($sentence) ? $sentence['after'] : $sentence, $read));

                if (($plain !== '') && (strpos($news, $plain) === false) && ($room-- > 0)) {
                    $out[$list][$name][] = $sentence;
                }
            }
        }
    }

    $linked = $read ? $out['linked'] : array();
    $spelled = $read ? $out['spelled'] : array();

    return $read ? $out['stood'] : array();
}

/**
 * Is a change one of the words of an article visitors read today, as it stood
 * before the run began and stands there now? Not its publication, not with
 * anything beside its words, and not where anyone wrote on it since then. A
 * draft of the run that waits or was sent back is no text of the site.
 *
 * @param array $job ws_assist_jobs row
 * @param array $row ws_ai_changes row
 * @return bool
 */
function ws_keeper_stood_on_site($job, $row)
{
    $fields = (array) json_decode((string) $row['fields'], true);
    $from = $fields[0]['from'] ?? null;
    $id = (int) $row['record_id'];

    if (((string) $row['record_type'] !== 'form') || ((string) $row['action'] !== 'update') || ($id <= 0) || (array_column($fields, 'name') !== array('answers')) || !is_array($from) || !$from) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_fields.php');
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_look_after.php');
    $record = ws_change_record('form', $id);

    // The run began with its first job.
    $run = "(id = '" . (int) $job['id'] . "' OR (run_id = '" . (int) ($job['run_id'] ?? 0) . "' AND run_id > 0))";
    $written = is_array($record) ? (int) ($record['last_modified_timestamp'] ?? 0) : 0;

    return ($written > 0) && ($written < (int) db_value("SELECT MIN(created_at) FROM ws_assist_jobs WHERE " . $run)) && (ws_answers_now(ws_change_current_value(array('answers', array(), '', '__answers'), $record), $from) === $from)
        && (ws_keeper_look_address($row, 'post')['url'] !== '')
        && ((int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE record_type IN ('form', 'record_new') AND record_id = '" . $id . "' AND id <> '" . (int) $row['id'] . "' AND status IN ('applying', 'applied', 'undone')
            AND assist_job_id IN (SELECT id FROM ws_assist_jobs WHERE " . $run . ")") === 0);
}

/**
 * The changes as the check reads them, each with its old sentences, those with
 * a link of the site's own added or taken away by a run that read nothing on
 * the web, those whose spelling alone may have been mended, and the old source
 * addresses beside it. But for the old spelling they all stand in the new text.
 * One with none, or too long with them, stays as it is.
 *
 * @param array   $job
 * @param array[] $changes id => ws_keeper_second_change()
 * @param array[] $rows    ws_ai_changes rows
 * @return array[] the changes
 */
function ws_keeper_stood_listed($job, $changes, $rows)
{
    $seen = array();
    $open = ws_keeper_facts_read_outside(json_decode((string) ($job['config'] ?? ''), true)) ? null : function ($href) use (&$seen) {
        $seen[$href] = $seen[$href] ?? ws_keeper_links_open($href);

        return $seen[$href];
    };

    $spell = null;

    foreach ($rows as $row) {
        $id = (int) $row['id'];
        $after = $changes[$id]['fields']['answers']['after'] ?? null;

        if (!is_array($after) || isset($changes[$id]['article']) || !ws_keeper_stood_on_site($job, $row)) {
            continue;
        }

        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_fields.php');
        $form = ws_keeper_article_form((int) db_value("SELECT page_id FROM forms WHERE id = '" . (int) $row['record_id'] . "'"), true);
        $roles = (array) ($form['writes'] ?? array());
        $from = json_decode((string) $row['fields'], true)[0]['from'];
        $linked = array();
        $spelled = array();
        $spell = $spell ?? ws_keeper_spelled_asked($job);
        $stood = ws_keeper_stood_of($from, $after, $roles, $open, $linked, $spell, $spelled);
        $lists = array(WS_KEEPER_STOOD_KEY => $stood, WS_KEEPER_LINKED_KEY => $linked, WS_KEEPER_SPELLED_KEY => $spelled, WS_KEEPER_SOURCES_KEY => ws_keeper_sources_of($from, $after, 'kept'));

        foreach (array_filter($lists) as $key => $list) {
            $with = $changes[$id] + array($key => $list);

            if (mb_strlen((string) ws_keeper_second_item_text($with)) <= WS_KEEPER_SECOND_CHARS) {
                $changes[$id] = $with;
            }
        }
    }

    return $changes;
}

/**
 * The old sentences a piece of a text still holds. Pure.
 *
 * @param array  $stood field => sentences, or before and after of each
 * @param string $text
 * @return array
 */
function ws_keeper_stood_within($stood, $text)
{
    return array_filter(array_map(function ($sentences) use ($text) {
        return array_values(array_filter($sentences, function ($sentence) use ($text) {
            return strpos((string) $text, is_array($sentence) ? (string) $sentence['after'] : $sentence) !== false;
        }));
    }, $stood));
}

/**
 * What the check is told of them, only where an item lists some. Pure.
 *
 * @return string[]
 */
function ws_keeper_stood_rules()
{
    return array(
        '- Where an item has "' . WS_KEEPER_STOOD_KEY . '", this site compared the two texts itself: visitors read those sentences there today, word for word. The change does not bring them, so that no quote or source states one of them is no reason against it, whatever a rule above says, and sentence lists none of them. That is all the list says: for every other reason they are judged as the rest is. Every sentence that is not on it is new and needs its source as before; it is never suitable because it stands beside old ones. Where a new sentence changes whom or what an old one speaks of, that old one is new too.',
    );
}

/**
 * Where a run is told to put news, for a duty that may change an article by
 * itself; no other place names it. At the end nothing old stands after it: an
 * old sentence right after something new counts as new, so news in the middle
 * or on top waits for a person. So does a change that takes a source away
 * (ws_keeper_sources_held()). Pure.
 *
 * @param array|null $duty
 * @return string '' for every other duty
 */
function ws_keeper_stood_writer($duty)
{
    return (($duty['areas']['records'] ?? '') === 'apply')
        ? "\n\n" . 'What you add to an article that is on the site goes at its end and nowhere else. Where a line of sources or a note about AI ends the article, its end is before them, after the last paragraph. The sources that stand in an article stay where they are, letter for letter; a new one is added beside them.' : '';
}
