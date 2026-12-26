<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The values an option of a form field had before its present one.
 *
 * A submission stores the option's value of its day, so an option given
 * another value would leave its earlier answers to nobody. Whoever writes a
 * field's options calls pg_cf_save_option_names() first, which finds out
 * which stored option each new one is and keeps the values it had in
 * form_fields.rules: `earlier` = a list of array('is' => today's value,
 * 'was' => the earlier ones, the latest first), and `option_keys` = the
 * design's element id of each stored option, in their order. What reads an
 * answer by an option's value asks pg_cf_option_today(). The stored answers
 * are never rewritten.
 *
 * tests/form_option_names_test.php lists the writers and the readers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// How many earlier texts of one option are kept, of an "Other" option too.
function pg_cf_earlier_max()
{
    return 20;
}

/**
 * An option's earlier texts, the latest first: each once, none empty, none
 * its text of today, at most pg_cf_earlier_max(). Pure.
 *
 * @param mixed    $texts
 * @param string   $now   the option's text of today
 * @param callable $clean a text in its stored form
 * @return string[]
 */
function pg_cf_earlier_texts($texts, $now, $clean)
{
    $out = array();

    foreach (is_array($texts) ? $texts : array() as $text) {
        $text = is_scalar($text) ? (string) call_user_func($clean, (string) $text) : '';

        if (($text === '') || ($text === (string) $now) || in_array($text, $out, true)) {
            continue;
        }

        if (count($out) >= pg_cf_earlier_max()) {
            break;
        }

        $out[] = $text;
    }

    return $out;
}

// An option's value as its column holds it.
function pg_cf_option_text_clean($text)
{
    return mb_substr(trim((string) $text), 0, 255, 'UTF-8');
}

/**
 * A field's `earlier` list in its one shape, without the options that have
 * no earlier value. The rules column holds 64 KB: of a list that would not
 * fit, every option loses its oldest values first. Pure.
 *
 * @param mixed $list
 * @return array list of array('is' => string, 'was' => string[])
 */
function pg_cf_option_earlier_clean($list)
{
    $out = array();

    foreach (is_array($list) ? $list : array() as $entry) {
        $is = (is_array($entry) && isset($entry['is']) && is_scalar($entry['is'])) ? pg_cf_option_text_clean($entry['is']) : '';
        $was = ($is === '') ? array() : pg_cf_earlier_texts($entry['was'] ?? array(), $is, 'pg_cf_option_text_clean');

        if ($was) {
            $out[] = array('is' => $is, 'was' => $was);
        }
    }

    for ($most = pg_cf_earlier_max() - 1; ($most > 0) && (strlen((string) json_encode($out, JSON_UNESCAPED_UNICODE)) > 40000); $most--) {
        foreach ($out as $i => $entry) {
            $out[$i]['was'] = array_slice($entry['was'], 0, $most);
        }
    }

    return $out;
}

/**
 * A field's `option_keys` list in its one shape: an element id or '' for
 * each stored option; empty when no option has one. Pure.
 *
 * @param mixed $keys
 * @return string[]
 */
function pg_cf_option_keys_clean($keys)
{
    $out = array();

    foreach (is_array($keys) ? array_slice(array_values($keys), 0, 1000) : array() as $key) {
        $out[] = (is_scalar($key) && preg_match('/^[A-Za-z0-9_-]{1,24}$/', (string) $key)) ? (string) $key : '';
    }

    return array_filter($out, 'strlen') ? $out : array();
}

/**
 * The earlier values of a field's options, each with the value its option
 * has today. Pure.
 *
 * @param array $field a form_fields row (type, rules)
 * @return array earlier value => today's value
 */
function pg_cf_option_earlier($field)
{
    $rules = (is_array($field) && isset($field['rules'])) ? $field['rules'] : array();

    if (is_string($rules)) {
        // Read once for each answer of a list: most fields have none.
        $rules = (strpos($rules, '"earlier"') === false) ? array() : json_decode($rules, true);
    }

    if (!is_array($rules) || empty($rules['earlier']) || (isset($field['type']) && !pg_cf_type_has_options($field['type']))) {
        return array();
    }

    $out = array();

    foreach (pg_cf_option_earlier_clean($rules['earlier']) as $entry) {
        foreach ($entry['was'] as $text) {
            $out += array($text => $entry['is']);
        }
    }

    return $out;
}

/**
 * A stored answer as the option it was given for is called today; any other
 * answer as it came. Pure.
 *
 * @param array  $field a form_fields row (type, rules)
 * @param string $value one stored answer
 * @return string
 */
function pg_cf_option_today($field, $value)
{
    $earlier = pg_cf_option_earlier($field);

    return isset($earlier[(string) $value]) ? (string) $earlier[(string) $value] : (string) $value;
}

/**
 * What a save does with the values the options had. An option given another
 * value takes its last one and those before it along. A value that an option
 * has now is that option's alone, whoever had it before, so no answer counts
 * for two; a value two renamed options both had is neither's. Pure.
 *
 * @param array[] $stored  the options before the save (value)
 * @param array[] $list    the options after it (value)
 * @param array   $same    key of $list => key of $stored, the option it is
 * @param array[] $earlier the stored `earlier` list
 * @return array 'earlier' => the list to store, 'renamed' => value before =>
 *               value now, 'moved' => the values an option had that are
 *               another's now, 'lost' => the ones two options had
 */
function pg_cf_option_names_plan($stored, $list, $same, $earlier)
{
    $before = array();

    foreach (pg_cf_option_earlier_clean($earlier) as $entry) {
        $before[$entry['is']] = $entry['was'];
    }

    $now = array();

    foreach ($list as $option) {
        $now[pg_cf_option_text_clean($option['value'])] = true;
    }

    $claims = array();
    $holders = array();
    $out = array('earlier' => array(), 'renamed' => array(), 'moved' => array(), 'lost' => array());

    foreach ($same as $i => $k) {
        $is = pg_cf_option_text_clean($list[$i]['value']);
        $was = pg_cf_option_text_clean($stored[$k]['value']);

        if (($is === '') || ($was === '')) {
            continue;
        }

        $texts = isset($before[$was]) ? $before[$was] : array();

        if ($was !== $is) {
            array_unshift($texts, $was);

            if (!isset($now[$was])) {
                $out['renamed'][$was] = $is;
            }
        }

        foreach ($texts as $text) {
            if ((string) $text === $is) {
                continue;
            }

            if (isset($now[$text])) {
                $out['moved'][$text] = (string) $text;
                continue;
            }

            $claims[$is][] = (string) $text;
            $holders[$text][$is] = true;
        }
    }

    foreach ($claims as $is => $texts) {
        foreach ($texts as $n => $text) {
            if (count($holders[$text]) > 1) {
                $out['lost'][$text] = $text;
                unset($texts[$n]);
            }
        }

        $out['earlier'][] = array('is' => (string) $is, 'was' => $texts);
    }

    $out['earlier'] = pg_cf_option_earlier_clean($out['earlier']);
    $out['renamed'] = array_diff_key($out['renamed'], $out['lost']);
    $out['moved'] = array_values($out['moved']);
    $out['lost'] = array_values($out['lost']);

    return $out;
}

/**
 * Whether the writer knows which option this one was, or that it is new: the
 * editor says so, or the design's element ids do. Pure.
 *
 * @param array    $option
 * @param string[] $keys the stored options' element ids
 * @return bool
 */
function pg_cf_option_is_known($option, $keys)
{
    return isset($option['choice']) || (!empty($option['key']) && $keys);
}

/**
 * Called by every writer of a field's options before the stored ones go:
 * which stored option each new one is, and the values they had kept with the
 * field. What the save has to tell is collected for pg_cf_option_notes().
 *
 * An option is recognised by its element in the design, by what the editor
 * says it was (`choice`), else by its value or its label, never by its
 * place (pg_cf_kept_choices()).
 *
 * @param int     $field_id
 * @param array[] $stored pg_cf_stored_choices()
 * @param array[] $list   the options about to be written (value, label, and
 *                        `key`, `choice` where the writer has them)
 * @return array key of $list => key of $stored
 */
function pg_cf_save_option_names($field_id, $stored, $list)
{
    $field_id = (int) $field_id;

    if (!pg_schema_has('form_fields', 'rules')) {
        return pg_cf_kept_choices($stored, $list);
    }

    $field = db_item("SELECT page_id, name, label, type, rules FROM form_fields WHERE id = '" . $field_id . "'");

    if (!is_array($field)) {
        return pg_cf_kept_choices($stored, $list);
    }

    $rules = json_decode((string) ($field['rules'] ?? ''), true);
    $rules = is_array($rules) ? $rules : array();
    $had = array_intersect_key($rules, array('earlier' => true, 'option_keys' => true));
    $keys = pg_cf_option_keys_clean($rules['option_keys'] ?? array());
    $keys = (count($keys) === count($stored)) ? $keys : array();
    $names = pg_cf_option_earlier(array('rules' => $rules));

    // An editor open since before another save names an option by a value it
    // had then.
    $values = array_map('strval', array_column($stored, 'value'));

    foreach ($list as $i => $option) {
        $from = $option['choice']['from'] ?? null;

        if (is_array($from) && !in_array((string) $from['value'], $values, true) && isset($names[$from['value']])) {
            $list[$i]['choice']['from']['value'] = (string) $names[$from['value']];
        }
    }

    $same = pg_cf_kept_choices($stored, $list, $keys);

    // The numbers of a rating or a scale are no names.
    if (pg_cf_kind_numbers(pg_cf_field_kind($field))) {
        return $same;
    }

    $plan = pg_cf_option_names_plan($stored, $list, $same, $rules['earlier'] ?? array());
    $new_keys = array();

    foreach ($list as $i => $option) {
        $new_keys[] = !empty($option['key']) ? $option['key'] : (isset($same[$i], $keys[$same[$i]]) ? $keys[$same[$i]] : '');
    }

    $keep = array_filter(array('earlier' => $plan['earlier'], 'option_keys' => pg_cf_option_keys_clean($new_keys)));

    if ($keep != $had) {
        $rules = array_diff_key($rules, $had) + $keep;
        db_q('UPDATE form_fields SET rules = ? WHERE id = ?',
            array($rules ? json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null, $field_id));
    }

    pg_cf_option_targets_renamed($field_id, $plan['renamed']);

    // Options that went while others came, and nothing says whether one is
    // the other: their answers, under an earlier value too, are nobody's.
    $new = array_diff_key($list, $same);
    $unknown = array_filter($new, function ($option) use ($keys) {
        return !pg_cf_option_is_known($option, $keys);
    });
    $gone = $unknown ? array_diff(array_map('strval', array_column(array_diff_key($stored, array_flip($same)), 'value')),
        array_map('strval', array_column($list, 'value')), array('')) : array();
    $gone = array_merge($gone, array_diff(array_map('strval', array_keys(array_intersect($names, $gone))), array_map('strval', array_column($list, 'value'))));
    $said = array('renamed' => $plan['renamed'], 'moved' => $plan['moved'], 'unsure' => array_values(array_unique(array_merge($plan['lost'], $gone))));

    if (array_filter($said)) {
        pg_cf_option_saves(array('id' => $field_id) + $field + $said);
    }

    return $same;
}

/**
 * The options of this field another pick list shows for a choice
 * (target_options) under their new values.
 *
 * @param int   $field_id
 * @param array $renamed value before => value now
 * @return void
 */
function pg_cf_option_targets_renamed($field_id, $renamed)
{
    if (!$renamed) {
        return;
    }

    foreach ((array) db_items(
        "SELECT target_options.id, target_options.value
        FROM target_options
        INNER JOIN form_field_options ON form_field_options.id = target_options.trigger_option_id
        WHERE form_field_options.target_form_field_id = '" . (int) $field_id . "'") as $row) {
        $value = trim((string) $row['value']);

        if (isset($renamed[$value])) {
            db_q('UPDATE target_options SET value = ? WHERE id = ?', array((string) $renamed[$value], (int) $row['id']));
        }
    }
}

/**
 * The fields this request's saves renamed options of. A field adds one;
 * without one the list is returned and emptied.
 *
 * @param array|null $field id, page_id, name, label, renamed, moved, unsure
 * @return array[]
 */
function pg_cf_option_saves($field = null)
{
    static $list = array();

    if ($field !== null) {
        $list[] = $field;

        return array();
    }

    $saves = $list;
    $list = array();

    return $saves;
}

/**
 * What this request's saves have to tell about renamed options, as plain
 * sentences: which earlier answers go on counting for an option, which now
 * belong to another one, which stay under their own text because nothing
 * says what became of the option, and what still names an option by the
 * value it had. Texts nobody answered with are not mentioned.
 *
 * @return array list of array('text' => string, 'warning' => bool)
 */
function pg_cf_option_notes()
{
    $notes = array();
    $note = function ($warning, $text) {
        return array('text' => $text, 'warning' => $warning);
    };

    foreach (pg_cf_option_saves() as $save) {
        $label = pg_cf_option_note_label($save);
        $texts = array_map('strval', array_merge(array_keys($save['renamed']), $save['moved'], $save['unsure']));
        $answered = array_fill_keys(array_map('strval', (array) db_values(
            "SELECT DISTINCT CAST(data AS BINARY) FROM form_data
            WHERE form_field_id = '" . (int) $save['id'] . "' AND data IN ('" . implode("', '", array_map('e', $texts)) . "')")), true);
        $pairs = array();

        foreach (array_intersect_key($save['renamed'], $answered) as $was => $is) {
            $pairs[] = '“' . $was . '” → “' . $is . '”';
        }

        $quoted = function ($list) use ($answered) {
            return array_map(function ($text) { return '“' . $text . '”'; }, array_filter($list, function ($text) use ($answered) {
                return isset($answered[$text]);
            }));
        };
        $moved = $quoted($save['moved']);
        $unsure = $quoted($save['unsure']);

        if ($pairs) {
            $notes[] = $note(false, lang(array('string' => '“{var:1}”: the earlier answers go on counting for the renamed option ({var:2}). Exports and the API give each answer as it was written.',
                'vars' => array($label, pg_cf_option_note_list($pairs)))));
        }

        if ($moved) {
            $notes[] = $note(true, lang(array('string' => '“{var:1}”: the answers {var:2} now belong to the option that has this text, not to the one that had it before.',
                'vars' => array($label, pg_cf_option_note_list($moved)))));
        }

        if ($unsure) {
            $notes[] = $note(true, lang(array('string' => '“{var:1}”: the answers {var:2} stay under their own text, because the save could not tell which option they belong to now. If you renamed the option, give it its old text back and save, then change only that text and save again.',
                'vars' => array($label, pg_cf_option_note_list($unsure)))));
        }

        foreach ($save['renamed'] as $was => $is) {
            $places = pg_cf_option_pointers($save, (string) $was);

            if ($places) {
                $notes[] = $note(true, lang(array('string' => '“{var:1}”: the old text “{var:2}” is still used in {var:3}. Change it to “{var:4}” there.',
                    'vars' => array($label, (string) $was, pg_cf_option_note_list($places), (string) $is))));
            }
        }
    }

    // Two pages with one form widget say the same.
    return array_values(array_unique($notes, SORT_REGULAR));
}

// A field as a note names it: its label without markup, cut, else its name.
function pg_cf_option_note_label($field)
{
    $label = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $field['label']), ENT_QUOTES, 'UTF-8')));

    return mb_strimwidth(($label !== '') ? $label : (string) $field['name'], 0, 80, '…', 'UTF-8');
}

// The first five of a note's items, then how many more there are.
function pg_cf_option_note_list($items)
{
    $items = array_values(array_unique($items));
    $text = implode(', ', array_slice($items, 0, 5));

    return (count($items) > 5) ? lang(array('string' => '{var:1}, {var:2} more', 'vars' => array($text, count($items) - 5))) : $text;
}

/**
 * Where a field's option is still named by a value it had: the rules of the
 * page's other fields, the filters of lists of the form's records, flows
 * that read its answers, and an application programme.
 *
 * @param array  $field id, page_id, name
 * @param string $was   the value the option had
 * @return string[] the places, named for a person
 */
function pg_cf_option_pointers($field, $was)
{
    $page_id = (int) $field['page_id'];

    if ($page_id <= 0) {
        return array();
    }

    $name = mb_strtolower((string) $field['name'], 'UTF-8');
    $out = array();
    $quoted = function ($string, $var) {
        return lang(array('string' => $string, 'vars' => array($var)));
    };

    foreach ((array) db_items("SELECT name, label, type, rules FROM form_fields WHERE page_id = '" . $page_id . "' AND rules IS NOT NULL AND rules <> ''") as $row) {
        if (pg_cf_rules_name_answer(pg_cf_rules_clean((string) $row['rules'], (string) $row['type']), $name, $was)) {
            $out[] = $quoted('the condition of the field “{var:1}”', pg_cf_option_note_label($row));
        }
    }

    foreach ((array) db_values(
        "SELECT DISTINCT page.page_name FROM page
        INNER JOIN form_list_view_filters ON form_list_view_filters.page_id = page.page_id
        WHERE form_list_view_filters.form_field_id = '" . (int) $field['id'] . "' AND CAST(form_list_view_filters.value AS BINARY) = CAST('" . e($was) . "' AS BINARY)") as $page) {
        $out[] = $quoted('a filter of the list on the page “{var:1}”', $page);
    }

    // A stored tree or graph holds the text as it is or as \u escapes.
    $like = function ($column) use ($was) {
        $forms = array(trim((string) json_encode($was, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '"'), trim((string) json_encode($was), '"'));

        return '(' . implode(' OR ', array_map(function ($text) use ($column) {
            return $column . " LIKE '%" . e(escape_like($text)) . "%'";
        }, array_unique($forms))) . ')';
    };

    if (pg_schema_has('shared_components', 'system_region_config')) {
        foreach ((array) db_items("SELECT name, system_region_config FROM shared_components WHERE " . $like('system_region_config')) as $row) {
            $config = json_decode((string) $row['system_region_config'], true);

            if (is_array($config) && ((int) ($config['custom_form_page_id'] ?? $config['form_page_id'] ?? 0) === $page_id)
                && pg_cf_option_in_rows(pg_cf_option_filters_by_text($config['filters'] ?? array()), $name, $was)) {
                $out[] = $quoted('a filter of the widget “{var:1}”', $row['name']);
            }
        }
    }

    if (pg_schema_has('ws_flows', 'draft')) {
        foreach ((array) db_items(
            "SELECT ws_flows.name, ws_flows.draft, ws_flow_versions.graph
            FROM ws_flows LEFT JOIN ws_flow_versions ON ws_flow_versions.id = ws_flows.version_id
            WHERE ws_flows.binned_at = 0 AND (" . $like('ws_flows.draft') . ' OR ' . $like('ws_flow_versions.graph') . ')') as $row) {
            foreach (array($row['draft'], $row['graph']) as $graph) {
                if (pg_cf_option_in_graph(json_decode((string) $graph, true), $page_id, (int) $field['id'], $was)) {
                    $out[] = $quoted('the flow “{var:1}”', $row['name']);
                    break;
                }
            }
        }
    }

    if (pg_schema_has('application_programs', 'eligibility')) {
        foreach ((array) db_items("SELECT id, name, eligibility, category_field_id FROM application_programs WHERE page_id = '" . $page_id . "'") as $row) {
            $reviewers = ((int) $row['category_field_id'] === (int) $field['id'])
                ? (array) db_values("SELECT categories FROM application_reviewers WHERE program_id = '" . (int) $row['id'] . "' AND revoked_at = 0 AND " . $like('categories')) : array();

            if (pg_cf_option_in_rows(json_decode((string) $row['eligibility'], true), $name, $was) || $reviewers) {
                $out[] = $quoted('the application programme “{var:1}”', $row['name']);
            }
        }
    }

    return $out;
}

/**
 * The filters of a designed list that compare an answer's text. "Is (not)
 * equal to" finds a renamed option by the value it had
 * (pg_cf_option_answers()), so such a filter needs no change. Pure.
 *
 * @param mixed $filters
 * @return array
 */
function pg_cf_option_filters_by_text($filters)
{
    return array_filter(is_array($filters) ? $filters : array(), function ($filter) {
        return !is_array($filter) || !in_array($filter['operator'] ?? '', array('is equal to', 'is not equal to'), true);
    });
}

/**
 * Whether a field's visitor rules wait for this answer of another field.
 * Pure.
 *
 * @param array  $rules pg_cf_rules_clean()
 * @param string $name  the other field's name in lower case
 * @param string $value
 * @return bool
 */
function pg_cf_rules_name_answer($rules, $name, $value)
{
    $all = isset($rules['shown_with']) ? $rules['shown_with'] : array();

    foreach (array('shown_when', 'required_when') as $kind) {
        if (isset($rules[$kind])) {
            $all[] = $rules[$kind];
        }
    }

    foreach ($all as $rule) {
        foreach (pg_cf_rule_conds($rule)['conds'] as $cond) {
            if ((mb_strtolower((string) $cond['field'], 'UTF-8') === $name) && in_array($value, array_map('strval', (array) $cond['answers']), true)) {
                return true;
            }
        }
    }

    return false;
}

/**
 * Whether one of these filters or rules compares the field `field` with the
 * value. Pure.
 *
 * @param mixed  $rows
 * @param string $name  the field's name in lower case
 * @param string $value
 * @return bool
 */
function pg_cf_option_in_rows($rows, $name, $value)
{
    foreach (is_array($rows) ? $rows : array() as $row) {
        if (!is_array($row) || !is_scalar($row['field'] ?? null) || (mb_strtolower(trim((string) $row['field']), 'UTF-8') !== $name)) {
            continue;
        }

        unset($row['field']);
        $held = false;
        array_walk_recursive($row, function ($text) use ($value, &$held) {
            $held = $held || (is_scalar($text) && (trim((string) $text) === $value));
        });

        if ($held) {
            return true;
        }
    }

    return false;
}

/**
 * Whether a flow reads this form's answers and holds the value: a setting
 * equal to it, in a graph that names the form's page or the field's answer.
 * Pure.
 *
 * @param mixed  $graph
 * @param int    $page_id
 * @param int    $field_id
 * @param string $value
 * @return bool
 */
function pg_cf_option_in_graph($graph, $page_id, $field_id, $value)
{
    $held = false;
    $reads = false;

    if (is_array($graph)) {
        array_walk_recursive($graph, function ($text, $key) use ($page_id, $field_id, $value, &$held, &$reads) {
            if (!is_scalar($text)) {
                return;
            }

            $text = trim((string) $text);
            $held = $held || ($text === $value);
            $reads = $reads || ((strpos((string) $key, 'page_id') !== false) && ($text === (string) $page_id))
                || (bool) preg_match('/\bform_answer_' . (int) $field_id . '\b/', $text);
        });
    }

    return $held && $reads;
}

/**
 * The condition of a query over form_data and form_field_options that the
 * answer was given for the option, under its value of today or one it had:
 * who is written to for a choice goes on hearing of its earlier answers. To
 * the columns' collation "Istanbul" and "İstanbul" are one text, so an
 * answer that is exactly another option's is left out. It
 * holds no question mark, so db_q() may carry it.
 *
 * @param int $page_id the form's page
 * @return string SQL
 */
function pg_cf_option_answer_sql($page_id)
{
    $exact = 'CAST(form_data.data AS BINARY)';
    $sql = array();
    $others = '';
    $text = function ($text) {
        return (strpos($text, '?') === false) ? "'" . e($text) . "'" : "CONVERT(X'" . bin2hex($text) . "' USING utf8mb4)";
    };

    if (pg_schema_has('form_fields', 'rules')) {
        foreach ((array) db_items("SELECT id, type, rules FROM form_fields WHERE page_id = '" . (int) $page_id . "' AND rules LIKE '%\"earlier\"%'") as $field) {
            foreach (pg_cf_option_earlier($field) as $was => $is) {
                $sql[] = "(form_field_options.form_field_id = '" . (int) $field['id'] . "' AND CAST(form_field_options.value AS BINARY) = CAST(" . $text((string) $is) . " AS BINARY) AND " . $exact . " = CAST(" . $text((string) $was) . " AS BINARY))";
                $others .= " AND NOT (form_field_options.form_field_id = '" . (int) $field['id'] . "' AND " . $exact . " = CAST(" . $text((string) $was) . " AS BINARY))";
            }
        }
    }

    array_unshift($sql, '(form_data.data = form_field_options.value AND (' . $exact . ' = CAST(form_field_options.value AS BINARY) OR (NOT EXISTS (
        SELECT 1 FROM form_field_options AS other_option
        WHERE other_option.form_field_id = form_field_options.form_field_id AND CAST(other_option.value AS BINARY) = ' . $exact . ')' . $others . ')))');

    return '(' . implode(' OR ', $sql) . ')';
}
