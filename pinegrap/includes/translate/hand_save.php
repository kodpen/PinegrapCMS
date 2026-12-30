<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Front-end translation - a translation typed by hand: the one save behind
 * the Translations screen, the visual editor's Translate section and the
 * Artifact Canvas's Languages list.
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
 * Checks and stores one translation as a person typed it, reviewed by
 * definition. An emptied box takes the translation away: the source shows
 * again and the text is pending once more. It asks no right: the caller has
 * checked the person, the language and whose string it is.
 *
 * @param array  $string   the translation_strings row (id, source_text, format)
 * @param string $language a target language of the site
 * @param string $text     as typed
 * @param int    $user_id
 * @param array  $options  drawn (the translation the box was drawn with; null
 *                         or left out: whatever is stored is written over),
 *                         words (true for a box that shows words, not tags),
 *                         status ('machine' for a draft), skip_same (true: the
 *                         words already stored and reviewed, or an empty box
 *                         of a text with no translation, write nothing)
 * @return array result (saved | unchanged | removed | changed | refused),
 *               message (of refused), text, engine, status, suspicious (as
 *               stored now; status '' for no translation). For changed, a
 *               reviewed translation the box did not show, they are its own.
 */
function pg_tr_hand_save($string, $language, $text, $user_id, $options = array())
{
    $string_id = (int) $string['id'];
    $none = array('result' => 'removed', 'message' => '', 'text' => '', 'engine' => '', 'status' => '', 'suspicious' => 0);

    if (pg_tr_text_loses_words($text, $string['format'])) {
        return array('result' => 'refused', 'message' => lang('Part of the translation reads as an HTML tag, from a “<” sign on, and this text cannot hold tags. Write it without that sign.')) + $none;
    }

    $clean = pg_tr_sanitize_incoming($text, $string['format']);
    $drawn = isset($options['drawn']) ? (string) $options['drawn'] : null;
    $stored = null;

    if (($drawn !== null) || !empty($options['skip_same'])) {
        $row = db_item("SELECT text, engine, status, suspicious FROM translations WHERE string_id = '$string_id' AND language = '" . e($language) . "' LIMIT 1");
        $stored = is_array($row) ? $row : null;
    }

    $kept = $stored ? array(
        'text'       => (string) $stored['text'],
        'engine'     => (string) $stored['engine'],
        'status'     => (string) $stored['status'],
        'suspicious' => (int) $stored['suspicious'],
    ) : array();

    if (pg_tr_screen_row_changed($drawn, $stored, $clean)) {
        return array('result' => 'changed') + $kept + $none;
    }

    if (!empty($options['skip_same']) && ($stored ? (($kept['status'] === 'reviewed') && ($kept['text'] === $clean)) : (trim($clean) === ''))) {
        return array('result' => 'unchanged') + $kept + $none;
    }

    if (trim($clean) === '') {
        db("DELETE FROM translations WHERE string_id = '$string_id' AND language = '" . e($language) . "'");
        pg_tr_invalidate_pages($language);
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/picture_translation.php');
        pg_picture_tr_translations_removed($language);

        return $none;
    }

    $check = pg_tr_result_check($string['source_text'], $clean, $string['format'], pg_tr_keep_terms($language));

    if (!$check['ok']) {
        return array('result' => 'refused', 'message' => pg_tr_hand_save_reason($check['error'], $string['source_text'], !empty($options['words']))) + $none;
    }

    $status = (isset($options['status']) && ($options['status'] === 'machine')) ? 'machine' : 'reviewed';
    $suspicious = $check['suspicious'] ? 1 : 0;
    pg_tr_save_translation($string_id, $language, $clean, 'manual', $status, (int) $user_id, $suspicious, true);

    return array('result' => 'saved', 'message' => '', 'text' => $clean, 'engine' => 'manual', 'status' => $status, 'suspicious' => $suspicious);
}

/**
 * Why a typed translation is refused, for the person who typed it.
 *
 * @param string $error  pg_tr_result_check()'s error
 * @param string $source the source text
 * @param bool   $words  whether the box shows words, not tags
 * @return string
 */
function pg_tr_hand_save_reason($error, $source, $words = false)
{
    switch ($error) {
        case 'placeholders':
            return lang(array('string' => 'The placeholders of the source text ({var:1}) have to appear in the translation as well.', 'vars' => array(implode(' ', pg_tr_tokens_of($source)))));
        case 'markup':
            return $words
                ? lang('The translation has to keep the bold words, links and line breaks of the source text, as many as there. Write over the words part by part.')
                : lang('The translation has to carry the same inline tags as the source text.');
        case 'empty':
            return lang('The translation shows nothing: it has only spaces or invisible characters. Write the translation, or empty the box to take it away.');
    }

    return lang('The translation was not accepted.');
}
