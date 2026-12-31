<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - the single changes a duty of the Site keeper may make by itself
 * although its run read words from outside: a kind, a field and the values
 * allowed there ("comment.update.published" to on, "stock.update.quantity"
 * from 0 to 500). An order's note may then ask for what it likes: only these
 * fields and these values are within reach. A free text, a record's number,
 * an address, a new record and a deletion are never in the list.
 *
 * site_keeper_plan.php loads it; the functions are pure but for the
 * catalogue.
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

// Entries of a duty and values of one entry at most.
const WS_KEEPER_ALONE_MAX = 30;
const WS_KEEPER_ALONE_VALUES_MAX = 20;

/**
 * The whole numbers that count something. Any other whole number may be the
 * number of a record, which no range narrows, so it is never offered. Pure.
 *
 * @return string[]
 */
function ws_keeper_alone_counts()
{
    return array('stock.update.quantity', 'product.update.minimum_quantity', 'product.update.maximum_quantity', 'product.update.reward_points');
}

/**
 * The fields the list may name: a switch, a named state, an amount or a
 * count of an area's kind. Publishing is not among them, which no run does
 * after words from outside, nor what the team alone meets, which needs no
 * list.
 *
 * @param array|null $types ws_change_types()
 * @return array name => type, field, area, label, form (values | range), values (list) or from, to and money
 */
function ws_keeper_alone_names($types = null)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_texts.php');
    $team = array_merge(ws_outside_texts_kinds()['team'], ws_outside_texts_kinds()['room']);
    $types = ($types === null) ? ws_change_types() : $types;
    $out = array();

    foreach (ws_assist_area_rows() as $area => $row) {
        foreach ($row['ready'] ? $row['kinds'] : array() as $type => $actions) {
            if (!isset($types[$type]) || !in_array('update', $actions, true) || (ws_keeper_never_of($type) !== '') || ws_assist_pn_publishes($type)) {
                continue;
            }

            foreach ((array) $types[$type]['fields'] as $field => $spec) {
                $name = $type . '.update.' . $field;
                $entry = array('type' => (string) $type, 'field' => (string) $field, 'area' => (string) $area, 'label' => $types[$type]['label'] . ' · ' . ($spec[2] ?? $field));

                if (in_array($type, $team, true) && !ws_keeper_by_name($type, 'update', array($field), $types)) {
                    continue;
                }

                if ($spec[0] === 'bool') {
                    $out[$name] = $entry + array('form' => 'values', 'values' => array(true, false));
                } elseif ($spec[0] === 'enum') {
                    $out[$name] = $entry + array('form' => 'values', 'values' => array_values((array) $spec[1]));
                } elseif ($spec[0] === 'money') {
                    $out[$name] = $entry + array('form' => 'range', 'money' => true, 'from' => 0, 'to' => ((int) $spec[1] > 0) ? (int) $spec[1] : PHP_INT_MAX);
                } elseif (($spec[0] === 'decimal') || (($spec[0] === 'int') && in_array($name, ws_keeper_alone_counts(), true))) {
                    $out[$name] = $entry + array('form' => 'range', 'money' => false, 'from' => $spec[1][0], 'to' => $spec[1][1]);
                }
            }
        }
    }

    return $out;
}

/**
 * A number as the list keeps it, null when it is none: 5.0 and 5 are one, so
 * a stored entry reads back as it was written.
 *
 * @param mixed $value
 * @return int|float|null
 */
function ws_keeper_alone_number($value)
{
    if (is_bool($value) || !is_numeric($value) || !is_finite((float) $value)) {
        return null;
    }

    return ((float) $value == (int) $value) ? (int) $value : (float) $value;
}

/**
 * The list of a duty as the plan keeps it: an entry of another shape, a
 * second one of a name and a range that is upside down are none.
 *
 * @param mixed $list
 * @return array[] name, words, and values (list) or from and to
 */
function ws_keeper_alone($list)
{
    $out = array();

    foreach (is_array($list) ? $list : array() as $entry) {
        $name = is_array($entry) ? ws_scheduled_draft_line($entry['name'] ?? '', 120) : '';

        if (!ws_keeper_reading('match', '/^[a-z_]+\.update\.[a-z0-9_]+$/D', $name, $read) || isset($out[$name]) || (count($out) >= WS_KEEPER_ALONE_MAX)) {
            continue;
        }

        $kept = array('name' => $name, 'words' => ws_scheduled_draft_line($entry['words'] ?? '', 200));

        if (is_array($entry['values'] ?? null)) {
            $values = array();

            foreach ($entry['values'] as $value) {
                if ((is_bool($value) || is_string($value)) && !in_array($value, $values, true) && (count($values) < WS_KEEPER_ALONE_VALUES_MAX)) {
                    $values[] = is_string($value) ? mb_substr($value, 0, 100) : $value;
                }
            }

            if ($values) {
                $out[$name] = $kept + array('values' => $values);
            }

            continue;
        }

        $from = ws_keeper_alone_number($entry['from'] ?? null);
        $to = ws_keeper_alone_number($entry['to'] ?? null);

        if (($from !== null) && ($to !== null) && ($from <= $to)) {
            $out[$name] = $kept + array('from' => $from, 'to' => $to);
        }
    }

    return array_values($out);
}

/**
 * The numbers a duty's words state, read as a person types them. Words not
 * read to their end state none.
 *
 * @param string $text
 * @return float[]
 */
function ws_keeper_alone_stated($text)
{
    return array_map(function ($number) {
        return (float) pg_parse_amount(rtrim($number, '.,'));
    }, array_column(ws_keeper_reading('all', '/(?<![\p{L}\d])\d[\d.,]*/u', $text, $read), 0));
}

/**
 * The answer's list against the site's: only a field and values that are
 * there, words that stand in the duty's text, and a range whose end the text
 * states. A lower end that the text leaves out is the field's least.
 *
 * @param mixed    $given
 * @param string   $text  the duty's words
 * @param array    $names ws_keeper_alone_names()
 * @param callable $note  (code, about)
 * @return array[] ws_keeper_alone()
 */
function ws_keeper_alone_check($given, $text, $names, $note)
{
    $out = array();
    $stated = ws_keeper_alone_stated($text);

    foreach (is_array($given) ? array_slice($given, 0, 100) : array() as $entry) {
        $entry = is_array($entry) ? $entry : array();
        $name = ws_scheduled_draft_line($entry['name'] ?? '', 120);
        $offered = $names[$name] ?? null;

        if ($offered === null) {
            $note('alone', $name);
            continue;
        }

        if (!ws_keeper_words_stand($entry['words'] ?? '', $text)) {
            $note('words', $name);
            continue;
        }

        if ($offered['form'] === 'values') {
            $asked = array_map(function ($value) use ($offered) {
                return is_bool($offered['values'][0]) ? filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) : (is_scalar($value) ? (string) $value : null);
            }, array_values((array) ($entry['values'] ?? array())));
            $kept = array_values(array_filter($asked, function ($value) use ($offered) {
                return in_array($value, $offered['values'], true);
            }));

            if (!$kept || (count($kept) < count($asked))) {
                $note('alone', $name);
                continue;
            }

            $out[] = array('name' => $name, 'words' => $entry['words'], 'values' => $kept);
            continue;
        }

        // Amounts are kept in hundredths, as a change writes them.
        $times = $offered['money'] ? 100 : 1;
        $to = ws_keeper_alone_number($entry['to'] ?? null);
        $from = isset($entry['from']) ? ws_keeper_alone_number($entry['from']) : $offered['from'];
        $says = function ($number) use ($stated, $times) {
            foreach ($stated as $one) {
                if (abs($one * $times - $number) < 0.0001) {
                    return true;
                }
            }

            return false;
        };

        if (($to === null) || ($from === null) || ($from > $to) || ($from < $offered['from']) || ($to > $offered['to'])
            || !$says($to) || (($from != $offered['from']) && ($from != 0) && !$says($from))) {
            $note('alone_range', $name);
            continue;
        }

        $out[] = array('name' => $name, 'words' => $entry['words'], 'from' => $from, 'to' => $to);
    }

    return ws_keeper_alone($out);
}

/**
 * The entries whose change the duty makes by itself at all: its area
 * applies, and a change that stands by its name is named. The list only
 * keeps a door open that the permission opened.
 *
 * @param array $duty ws_keeper_duty()
 * @param array $named names that stand by themselves (ws_keeper_tier3_names())
 * @return array array(kept, names of what goes)
 */
function ws_keeper_alone_settled($duty, $named)
{
    $kept = array();
    $gone = array();

    foreach ($duty['alone'] as $entry) {
        $type = explode('.', $entry['name'])[0];

        if ((($duty['areas'][ws_assist_area_of($type, 'update')] ?? '') === 'apply') && (!isset($named[$entry['name']]) || in_array($entry['name'], $duty['tier3'], true))) {
            $kept[] = $entry;
        } else {
            $gone[] = $entry['name'];
        }
    }

    return array($kept, $gone);
}

/**
 * Does an allowed entry hold another: the same field, no new value, no wider
 * range? The words are not compared.
 *
 * @param array $old
 * @param array $new
 * @return bool
 */
function ws_keeper_alone_covers($old, $new)
{
    if (($old['name'] !== $new['name']) || (isset($old['values']) !== isset($new['values']))) {
        return false;
    }

    if (isset($new['values'])) {
        foreach ($new['values'] as $value) {
            if (!in_array($value, $old['values'], true)) {
                return false;
            }
        }

        return true;
    }

    return ($new['from'] >= $old['from']) && ($new['to'] <= $old['to']);
}

/**
 * The entries that an older list does not hold.
 *
 * @param array[] $list
 * @param array[] $was
 * @return array[]
 */
function ws_keeper_alone_new($list, $was)
{
    return array_values(array_filter($list, function ($entry) use ($was) {
        foreach ($was as $old) {
            if (ws_keeper_alone_covers($old, $entry)) {
                return false;
            }
        }

        return true;
    }));
}

/**
 * The record a run's wake was about, "kind:id": '' for a wake by the clock or
 * by hand, which is about none; "none:0" for an event that names no record
 * and any start of another key, or one not read, so that the list reaches
 * nothing then. Pure.
 *
 * @param array|null $config the job's config: started, keeper_run
 * @return string
 */
function ws_keeper_alone_about($config)
{
    $about = (string) ($config['started'] ?? '');

    if ($about !== '') {
        return $about;
    }

    return ws_keeper_reading('match', '/^(?:at|manual):/', $config['keeper_run']['wake'] ?? '', $read) ? '' : 'none:0';
}

/**
 * The records a record points to by itself, as the site keeps it and never
 * as a text says it. A closed list: an order points to the products of its
 * own lines. Any other kind points to nothing.
 *
 * @param string $kind
 * @param int    $id
 * @return string[] "kind:id"
 */
function ws_keeper_points_to($kind, $id)
{
    if (((string) $kind !== 'order') || ((int) $id <= 0)) {
        return array();
    }

    return array_map(function ($product_id) {
        return 'product:' . (int) $product_id;
    }, (array) db_values("SELECT DISTINCT product_id FROM order_items WHERE order_id = '" . (int) $id . "' AND product_id > 0"));
}

/**
 * Does a duty's list hold a change: an update whose every field stands in it
 * with a value it allows? One field beside them that does not, and the whole
 * change waits. A run that an event of a record woke reaches that record alone and those
 * it points to (ws_keeper_points_to()).
 *
 * @param array|null $duty   ws_keeper_duty_of()
 * @param array      $change ws_ai_changes row
 * @param array|null $types  ws_change_types()
 * @return bool
 */
function ws_keeper_alone_holds($duty, $change, $types = null)
{
    $fields = json_decode((string) $change['fields'], true);

    if (empty($duty['alone']) || ((string) $change['action'] !== 'update') || !is_array($fields) || !$fields) {
        return false;
    }

    $list = array_column($duty['alone'], null, 'name');

    foreach ($fields as $field) {
        $entry = $list[$change['record_type'] . '.update.' . ($field['name'] ?? '')] ?? null;
        $to = is_array($field) ? ($field['to'] ?? null) : null;

        if ($entry === null) {
            return false;
        }

        if (isset($entry['values'])) {
            if (!in_array($to, $entry['values'], true)) {
                return false;
            }

            continue;
        }

        $number = ws_keeper_alone_number($to);

        if (($number === null) || ($number < $entry['from']) || ($number > $entry['to'])) {
            return false;
        }
    }

    if (($duty['about'] ?? '') === '') {
        return true;
    }

    $types = ($types === null) ? ws_change_types() : $types;
    $record = ((string) ($types[$change['record_type']]['tag'] ?? '') ?: (string) $change['record_type']) . ':' . (int) $change['record_id'];
    $about = explode(':', $duty['about']) + array('', '0');

    return ($record === $duty['about']) || in_array($record, ws_keeper_points_to($about[0], (int) $about[1]), true);
}

/**
 * An entry in words, as the Permission step and the difference say it:
 * "Comment · Published: yes", "Stock · Quantity: from 0 to 500".
 *
 * @param array $entry
 * @return string
 */
function ws_keeper_alone_text($entry)
{
    $parts = explode('.', $entry['name']);
    $show = function ($value) use ($parts) {
        return is_bool($value) ? ($value ? lang('on') : lang('off')) : ws_change_show($parts[0], $parts[2], $value, 100);
    };
    $about = ws_keeper_named($entry['name']);

    return isset($entry['values'])
        ? $about . ': ' . implode(', ', array_map($show, $entry['values']))
        : lang(array('string' => '{var:1}: from {var:2} to {var:3}', 'vars' => array($about, $show($entry['from']), $show($entry['to']))));
}

/**
 * What the Permission step says over the list of a duty; '' for none.
 *
 * @param array $duty ws_keeper_duty()
 * @return string
 */
function ws_keeper_alone_head($duty)
{
    return empty($duty['alone']) ? '' : lang('Also after reading what visitors or customers wrote, I do these by myself, only to these values. Woken by a record, I do them on that record and the products of its order alone; woken by the clock, on any record I opened:');
}
