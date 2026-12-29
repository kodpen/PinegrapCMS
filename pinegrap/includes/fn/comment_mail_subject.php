<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The record a comment e-mail is about, by name: in the subject the page's
 * comment settings give it, and in the e-mail's text (^^__comments_item_name^^
 * of a comments widget). The name is typed by a member, so what goes into the
 * subject is one line without direction marks, cut at a word.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// A module of functions.php: comment_mail_subject.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

// The longest subject of a comment e-mail, and the longest name in its text.
const PG_COMMENT_MAIL_LINE_MAX = 150;

/**
 * A design template's subject for a page's comment e-mail: its sentence, then
 * the record's field ("There is a new reply: ^^title^^"), with the colon as
 * the language writes it. An empty field leaves the sentence alone, or names
 * the record by $fallback. Pure but for the translation.
 *
 * @param string $sentence translated
 * @param string $field    name of a field of the page's form
 * @param string $fallback name of another field, for a $field that may be empty
 * @return string
 */
function pg_comment_mail_subject($sentence, $field, $fallback = '')
{
    $named = function ($name) {
        return lang(array('string' => '{var:1}: {var:2}', 'vars' => array('', '^^' . $name . '^^')));
    };

    return $sentence . '[[' . $named($field) . (($fallback !== '') ? '||' . $named($fallback) : '') . ']]';
}

/**
 * A text as one line of at most $max characters. Line breaks, tabs, control
 * characters and runs of blanks are one space; the marks that turn the
 * direction of what follows them go, as the cut could leave one open. A
 * longer text ends at the last whole word with "…"; a word too long for the
 * line is cut between two characters as they are read, never inside an emoji
 * or a letter and its accent. Pure.
 *
 * @param mixed $text
 * @param int   $max
 * @return string
 */
function pg_comment_mail_line($text, $max = PG_COMMENT_MAIL_LINE_MAX)
{
    $text = is_scalar($text) ? (string) $text : '';
    $line = preg_replace('/[\x{202A}-\x{202E}\x{2066}-\x{2069}]+/u', '', $text);

    // Not UTF-8: only the bytes a header may not hold are taken out.
    if (!is_string($line)) {
        return trim((string) preg_replace('/[\x00-\x20\x7F]+/', ' ', $text));
    }

    $line = trim((string) preg_replace('/[\p{Z}\p{Cc}]+/u', ' ', $line));

    if (mb_strlen($line, 'UTF-8') <= $max) {
        return $line;
    }

    // One character more than fits tells whether the last word is whole.
    $cut = mb_substr($line, 0, $max, 'UTF-8');
    $space = mb_strrpos($cut, ' ', 0, 'UTF-8');

    if (($space !== false) && ($space >= $max / 2)) {
        $cut = mb_substr($cut, 0, $space, 'UTF-8');
    } else {
        $cut = '';
        $length = 0;
        // A flag's two halves or one character, with its accents, its skin
        // tone and what a joiner ties to it. PCRE's \X takes a run of emoji
        // for one character.
        preg_match_all('/(?:[\x{1F1E6}-\x{1F1FF}]{2}|.)(?:\p{M}|[\x{1F3FB}-\x{1F3FF}]|\x{200D}.?)*/us', mb_substr($line, 0, $max * 2, 'UTF-8'), $read);

        foreach ($read[0] as $character) {
            $length += mb_strlen($character, 'UTF-8');

            if ($length > $max - 1) {
                break;
            }

            $cut .= $character;
        }
    }

    return preg_replace('/[\s,.;:\-]+$/u', '', $cut) . "\u{2026}";
}

/**
 * A subject whose bare date fields are written as the e-mail's text writes
 * them (pg_sw_default_date_format()); a token without a format would read
 * "10/1/2027" on a site that writes "10.01.2027". A format the site gave
 * stays. Pure but for the site's date format.
 *
 * @param string $subject
 * @param array  $types   the form's fields, name => type
 * @return string
 */
function pg_comment_mail_subject_dated($subject, array $types)
{
    foreach ($types as $name => $type) {
        if (in_array($type, array('date', 'date and time'), true)) {
            $subject = pg_cf_subject_date_format($subject, array($name), pg_sw_default_date_format($type));
        }
    }

    return $subject;
}

/**
 * The subject of a record's comment e-mail: its fields filled in, as one line.
 *
 * @param int    $page_id the page the thread belongs to
 * @param int    $form_id the record
 * @param string $subject as the page's comment settings keep it
 * @return string
 */
function pg_comment_mail_subject_filled($page_id, $form_id, $subject)
{
    if (is_string($subject) && (strpos($subject, '^^') !== false)) {
        $rows = db_items("SELECT form_fields.name, form_fields.type
            FROM form_fields
            INNER JOIN forms ON forms.page_id = form_fields.page_id
            WHERE (forms.id = '" . (int) $form_id . "') AND form_fields.type IN ('date', 'date and time')");
        $subject = pg_comment_mail_subject_dated($subject, array_column($rows, 'type', 'name'));
    }

    return pg_comment_mail_line(get_variable_submitted_form_data_for_content($page_id, $form_id, $subject, false));
}

/**
 * The part of a subject that names the record, as a text to fill in: the
 * field of its first [[…]], with the field after || when it has one, else its
 * first field. '' for a subject without a field. Pure.
 *
 * @param mixed $subject
 * @return string
 */
function pg_comment_mail_name_fields($subject)
{
    $subject = is_string($subject) ? $subject : '';

    if (preg_match('/\[\[[^\]]*?\^\^([^\^\]|]+)\^\^[^\]|]*(?:\|\|[^\]]*?\^\^([^\^\]|]+)\^\^[^\]]*)?\]\]/u', $subject, $match)) {
        return '[[^^' . $match[1] . '^^' . (isset($match[2]) ? '||^^' . $match[2] . '^^' : '') . ']]';
    }

    return preg_match('/\^\^([^\^]+)\^\^/u', $subject, $match) ? '^^' . $match[1] . '^^' : '';
}

/**
 * What a comment e-mail's text calls the thread it is about: a product, group
 * or event by its name; a record by what the page's comment subject names it
 * by, else by the title its record page gives it; a page by its title. ''
 * when it has none.
 *
 * @param int    $page_id
 * @param string $item_type comments.item_type
 * @param int    $item_id
 * @return string
 */
function pg_comment_mail_item_name($page_id, $item_type, $item_id)
{
    if (($item_type !== '') && ($item_type !== 'submitted_form')) {
        return pg_comment_item_name($item_type, $item_id);
    }

    $page = db_item("SELECT page_title, comments_watcher_email_subject FROM page WHERE page_id = '" . (int) $page_id . "'");

    if (!is_array($page)) {
        return '';
    }

    if ($item_type === '') {
        return pg_comment_mail_line(pg_tr_data_text((string) $page['page_title'], 'text', 'seo'));
    }

    $fields = pg_comment_mail_name_fields($page['comments_watcher_email_subject']);
    $name = ($fields === '') ? '' : pg_comment_mail_subject_filled($page_id, $item_id, $fields);

    // A field the form does not have stays as it was written.
    if (($name !== '') && ($name !== $fields)) {
        return $name;
    }

    $view = pg_sw_page_widget($page_id, 'form_item_view');

    if (!$view) {
        return '';
    }

    $title_field = (isset($view['cfg']['title_field']) && is_scalar($view['cfg']['title_field'])) ? $view['cfg']['title_field'] : '';
    pg_widget_load('comments');
    $rows = db_items(pg_comments_recent_titles_sql(array((int) $item_id), array($title_field)));

    return pg_comment_mail_line(pg_comments_recent_title($view['cfg'], $rows, '', '', ''));
}

/**
 * What the staff's e-mail about a comment is about: the thread's name and,
 * for a record, its reference code. Several requests of one day share a name
 * (the service asked for), so the code is what tells them apart.
 *
 * @param int    $page_id
 * @param string $item_type comments.item_type
 * @param int    $item_id
 * @return array{0: string, 1: string} name, reference code
 */
function pg_comment_admin_mail_thread($page_id, $item_type, $item_id)
{
    $item_type = is_string($item_type) ? $item_type : '';
    $code = ($item_type === 'submitted_form')
        ? (string) db_value("SELECT reference_code FROM forms WHERE id = '" . (int) $item_id . "'")
        : '';

    return array(pg_comment_mail_item_name($page_id, $item_type, $item_id), $code);
}

/**
 * The subject of that e-mail when the page gives none: the sentence, then the
 * record's code, else the thread's name. A record's name stays out of it: it
 * may tell of a private matter, and a locked phone shows the subject. Pure
 * but for the translation.
 *
 * @param string $sentence translated
 * @param array  $thread   as pg_comment_admin_mail_thread() gives it
 * @return string
 */
function pg_comment_admin_mail_subject($sentence, array $thread)
{
    $mark = ($thread[1] !== '') ? $thread[1] : $thread[0];

    if ($mark === '') {
        return $sentence;
    }

    return pg_comment_mail_line(lang(array('string' => '{var:1}: {var:2}', 'vars' => array(rtrim($sentence, " .:"), $mark))));
}

/**
 * The line of that e-mail's text that names the thread, with the empty line
 * after it, or '' for a thread without a name. Pure but for the translation.
 *
 * @param array $thread as pg_comment_admin_mail_thread() gives it
 * @return string
 */
function pg_comment_admin_mail_about(array $thread)
{
    list($name, $code) = $thread;

    if (($name !== '') && ($code !== '') && ($name !== $code)) {
        $name = lang(array('string' => '{var:1} ({var:2})', 'vars' => array($name, $code)));
    } elseif ($name === '') {
        $name = $code;
    }

    return ($name === '') ? '' : lang(array('string' => 'About: {var:1}', 'vars' => $name)) . "\n\n";
}
