<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What is said of the answers a visitor's save did not take, because the
 * form item view page does not offer their fields for editing: one sentence
 * to the visitor on the page they see next, and one Site Log line a day for
 * a page and field.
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
 * Remember that the next page has to say the sentence, and give it for the
 * save's own warnings. It names no field and no reason.
 *
 * @return string  HTML
 */
function pg_form_refused_sentence()
{
    $sentence = h(lang('Some answers could not be changed.'));
    $_SESSION['software']['form_refused_sentence'] = $sentence;

    return $sentence;
}

/**
 * A page's HTML that says a waiting sentence. A record page and a page with
 * a Messages part print it with the save's other messages; any other page a
 * save leads to gets it at its top. Said once.
 *
 * @param string $content
 * @return string
 */
function pg_form_refused_said($content)
{
    $sentence = $_SESSION['software']['form_refused_sentence'] ?? '';

    if (!is_string($sentence) || ($sentence === '') || !preg_match('/<body\b/i', (string) $content)) {
        return $content;
    }

    unset($_SESSION['software']['form_refused_sentence']);

    // A record page opened later does not say it again.
    $warnings = $_SESSION['software']['liveforms']['form_item_view'][0]['warnings'] ?? null;

    if (is_array($warnings)) {
        $_SESSION['software']['liveforms']['form_item_view'][0]['warnings'] = array_values(array_diff($warnings, array($sentence)));
    }

    if (strpos($content, $sentence) !== false) {
        return $content;
    }

    $liveform = new liveform('form_refused_answers');
    $liveform->add_warning($sentence);
    $box = $liveform->get_warnings();
    $liveform->remove_form();

    return pg_form_refused_after_body($content, $box);
}

/**
 * A box put right after a page's opening body tag. Pure.
 *
 * @param string $content
 * @param string $box
 * @return string
 */
function pg_form_refused_after_body($content, $box)
{
    $placed = preg_replace_callback('/<body\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>/i', function ($match) use ($box) {
        return $match[0] . $box;
    }, $content, 1);

    return is_string($placed) ? $placed : $content;
}

/**
 * The refused fields the Site Log does not name yet that day, and the kept
 * text with them added. Pure.
 *
 * @param string $kept     {"day": "2026-01-31", "seen": ["<page>:<field>", …]}, or ''
 * @param int    $page_id
 * @param array  $ids      field ids
 * @param string $day      Y-m-d
 * @return array  array(field ids to name, text to keep)
 */
function pg_form_refused_new_today($kept, $page_id, $ids, $day)
{
    $row = json_decode((string) $kept, true);
    $seen = (is_array($row) && (($row['day'] ?? '') === $day) && is_array($row['seen'] ?? null)) ? $row['seen'] : array();
    $new = array();

    foreach ($ids as $id) {
        $key = (int) $page_id . ':' . (int) $id;

        // The row holds 65535 bytes; a day that fills it names no more.
        if (!in_array($key, $seen, true) && (count($seen) < 2500)) {
            $seen[] = $key;
            $new[] = (int) $id;
        }
    }

    return array($new, (string) json_encode(array('day' => $day, 'seen' => $seen)));
}

/**
 * The refused fields to name in the Site Log now: each once a day for a
 * page. Kept in the form_refused_today row of config_text, read fresh and
 * written only while it holds what was read, so two saves at once do not
 * both name a field.
 *
 * @param int   $page_id
 * @param array $fields  form_fields rows
 * @return array  form_fields rows
 */
function pg_form_refused_to_log($page_id, $fields)
{
    if (!pg_schema_has('config_text')) {
        return $fields;
    }

    for ($try = 0; $try < 5; $try++) {
        $kept = (string) db_value("SELECT value FROM config_text WHERE name = 'form_refused_today'");
        list($new, $text) = pg_form_refused_new_today($kept, $page_id, array_column($fields, 'id'), date('Y-m-d'));

        if (!$new) {
            return array();
        }

        if (pg_config_text_claim('form_refused_today', $kept, $text)) {
            return array_values(array_filter($fields, function ($field) use ($new) {
                return in_array((int) $field['id'], $new, true);
            }));
        }
    }

    return $fields;
}
