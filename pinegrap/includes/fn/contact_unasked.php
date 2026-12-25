<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The contact nobody asked: contacts.opt_in_unasked is 1 while the contact's
 * opt_in of 0 was written by the code because no screen asked the question.
 * Such a 0 is no refusal: the contact is not mailed itself, and it takes no
 * other contact of its address off the campaigns. Every write of opt_in that
 * carries an answer sets the mark back to 0, and what asks whether an address
 * refused reads it here.
 *
 * Until the upgrade has added the column everything here writes and reads
 * opt_in alone.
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
 * Whether the contacts table has the mark. The answer is kept for the
 * request (pg_schema_has()).
 *
 * @return bool
 */
function pg_contact_unasked_ready()
{
    return (bool) pg_schema_has('contacts', 'opt_in_unasked');
}

/**
 * The columns a sign-up, a checkout or a new contact writes for the e-mail
 * opt-in, both from one place: opt_in as pg_consent_contact_opt_in() says,
 * and the mark, 0 with an answer and 1 without one.
 *
 * @param bool      $asked       the question was asked
 * @param bool      $new_contact the contact is made here
 * @param mixed     $answer      1 or '1' for a yes
 * @param bool|null $ready       the column is there, null to ask
 * @return array  column => '0' or '1'; empty where nothing is written
 */
function pg_contact_opt_in_columns($asked, $new_contact, $answer, $ready = null)
{
    $opt_in = pg_consent_contact_opt_in($asked, $new_contact, $answer);

    if ($opt_in === null) {
        return array();
    }

    $columns = array('opt_in' => $opt_in);

    if (($ready === null) ? pg_contact_unasked_ready() : $ready) {
        $columns['opt_in_unasked'] = $asked ? '0' : '1';
    }

    return $columns;
}

/**
 * pg_contact_opt_in_columns() as the SET list of an INSERT or UPDATE. The
 * values are 0 and 1 only.
 *
 * @param bool  $asked
 * @param bool  $new_contact
 * @param mixed $answer
 * @return string  "opt_in = '0', opt_in_unasked = '1'", '' where nothing is written
 */
function pg_contact_opt_in_sql($asked, $new_contact, $answer)
{
    $set = array();

    foreach (pg_contact_opt_in_columns($asked, $new_contact, $answer) as $column => $value) {
        $set[] = $column . " = '" . $value . "'";
    }

    return implode(', ', $set);
}

/**
 * What a write of contacts.opt_in that carries an answer adds behind it: the
 * mark goes.
 *
 * @return string  ", opt_in_unasked = '0'", '' without the column
 */
function pg_contact_answered_sql()
{
    return pg_contact_unasked_ready() ? ", opt_in_unasked = '0'" : '';
}

/**
 * The SQL condition of a contact that refused: opted out, and not only
 * because nobody asked.
 *
 * @param string $table the table's name or alias in the query, '' for none
 * @return string
 */
function pg_contact_refused_sql($table = '')
{
    $prefix = ($table === '') ? '' : ($table . '.');

    return "(" . $prefix . "opt_in = '0')" . (pg_contact_unasked_ready() ? " AND (" . $prefix . "opt_in_unasked = '0')" : '');
}

/**
 * The same of a row already read. Pure.
 *
 * @param array $row opt_in, and opt_in_unasked where the column is there
 * @return bool
 */
function pg_contact_refused(array $row)
{
    return ((int) ($row['opt_in'] ?? 0) !== 1) && ((int) ($row['opt_in_unasked'] ?? 0) !== 1);
}

/**
 * Takes the mark off contacts an answer reaches whose opt_in it leaves at 0:
 * a writer that changes only the opted-in contacts of an address passes the
 * others by.
 *
 * @param string $where  condition on contacts, written by the caller
 * @param array  $values its placeholders' values
 * @return void
 */
function pg_contact_answered($where, array $values = array())
{
    if (pg_contact_unasked_ready()) {
        db_q("UPDATE contacts SET opt_in_unasked = '0' WHERE (" . $where . ") AND (opt_in_unasked = '1')", $values);
    }
}

/**
 * The opt-in of the contact that stays when duplicates become one: a refusal
 * of any of them holds, else a yes of any of them, and only contacts nobody
 * asked leave one nobody asked. Pure.
 *
 * @param array[] $rows opt_in, and opt_in_unasked where the column is there
 * @return array  column => value, opt_in_unasked only when the rows have it
 */
function pg_contact_merged_opt_in(array $rows)
{
    $refused = false;
    $opted_in = false;
    $marked = false;

    foreach ($rows as $row) {
        $refused = $refused || pg_contact_refused($row);
        $opted_in = $opted_in || ((int) ($row['opt_in'] ?? 0) === 1);
        $marked = $marked || array_key_exists('opt_in_unasked', $row);
    }

    return array('opt_in' => (!$refused && $opted_in) ? 1 : 0)
        + ($marked ? array('opt_in_unasked' => (!$refused && !$opted_in) ? 1 : 0) : array());
}

/**
 * Whether a rendered layout draws the e-mail box, or another control: one of the given name that the visitor can answer, as
 * _eo_tree_asks_opt_in() reads a designed page. Pure.
 *
 * @param string $html
 * @param string $field
 * @return bool
 */
function pg_layout_asks_opt_in($html, $field = 'opt_in')
{
    $html = (string) preg_replace('/<!--.*?-->/s', '', (string) $html);

    preg_match_all('/<(?:input|select|textarea)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', $html, $tags);

    foreach ($tags[0] as $tag) {
        if (preg_match('/\sname\s*=\s*(["\']?)' . preg_quote($field, '/') . '\1(?=[\s\/>])/i', $tag)
            && !preg_match('/\stype\s*=\s*["\']?(?:hidden|submit|reset|button|image)\b/i', $tag)) {
            return true;
        }
    }

    return false;
}

/**
 * A rendered layout of a checkout or a sign-up with the opt_in_displayed the
 * server put beside it made true to it: a layout without the box posts no
 * answer ('', as pg_bi_opt_in_displayed() says for a designed page), so its
 * order or sign-up is no refusal. A box a layout adds by script is not seen
 * here. Pure.
 *
 * @param string $html the layout after the form filled its values in
 * @return string
 */
function pg_layout_opt_in_marker($html)
{
    if (pg_layout_asks_opt_in($html)) {
        return $html;
    }

    return preg_replace('/(<input\b[^>]*\sname="opt_in_displayed"[^>]*\svalue=")true(")/i', '$1$2', (string) $html) ?? $html;
}

/**
 * Whether a sign-up posted from a legacy entrance screen asked the e-mail
 * question. The form says it in opt_in_displayed. A post without that field
 * (a page opened before the field was there, a form a site wrote by hand)
 * counts as asked only with a ticked box: an absent box may as well not have
 * been drawn, and no refusal is written that nobody gave. Pure.
 *
 * @param array $post
 * @return bool
 */
function pg_sign_up_opt_in_asked(array $post)
{
    if (array_key_exists('opt_in_displayed', $post)) {
        return $post['opt_in_displayed'] === 'true';
    }

    $answer = $post['opt_in'] ?? '';

    return is_string($answer) && !in_array(trim($answer), array('', '0'), true);
}

/**
 * The hidden field a custom form posts for the e-mail questions it holds but
 * does not draw: a field deleted from the design is kept while it has
 * answers, and a classic form's own layout may leave one out. '' when every one of them is drawn. Pure.
 *
 * @param string $html   the rendered form
 * @param array  $fields form_fields rows (id, contact_field, office_use_only)
 * @return string
 */
function pg_form_opt_in_undrawn_field($html, array $fields)
{
    $ids = array();

    foreach ($fields as $field) {
        if ((($field['contact_field'] ?? '') !== 'opt_in') || ((int) ($field['office_use_only'] ?? 0) === 1)) {
            continue;
        }

        $id = (int) $field['id'];

        // A group of check boxes is named with brackets.
        if (!pg_layout_asks_opt_in($html, (string) $id) && !pg_layout_asks_opt_in($html, $id . '[]')) {
            $ids[] = $id;
        }
    }

    return $ids ? '<input type="hidden" name="opt_in_not_drawn" value="' . implode(',', $ids) . '">' : '';
}

/**
 * A classic custom form drawn by a layout of its own, with the empty
 * opt_in_not_drawn the server put into it naming the e-mail questions the
 * layout leaves out; with every one drawn the field goes. A box a layout adds
 * by script is not seen here. Pure.
 *
 * @param string $html   the layout after the form filled its values in
 * @param array  $fields form_fields rows (id, contact_field, office_use_only)
 * @return string
 */
function pg_form_opt_in_undrawn_marker($html, array $fields)
{
    $html = (string) $html;

    return preg_replace('/<input\b[^>]*\sname="opt_in_not_drawn"[^>]*>/i', pg_form_opt_in_undrawn_field($html, $fields), $html) ?? $html;
}

/**
 * Whether a custom form's field bound to opt_in was not drawn, as the form
 * said (pg_form_opt_in_undrawn_field()). A field that posted a value was
 * there whatever the form said. Pure.
 *
 * @param array $field a form_fields row (id, contact_field, office_use_only)
 * @param array $post
 * @return bool
 */
function pg_form_opt_in_undrawn(array $field, array $post)
{
    $listed = $post['opt_in_not_drawn'] ?? '';

    return (($field['contact_field'] ?? '') === 'opt_in')
        && ((int) ($field['office_use_only'] ?? 0) === 0)
        && is_string($listed)
        && in_array((string) $field['id'], explode(',', $listed), true)
        && in_array($post[$field['id']] ?? '', array('', array()), true);
}

/**
 * A rendered checkout layout with the update_contact_displayed the server
 * put beside it made true to it. An unticked "Update my contact info" box
 * posts nothing, as a layout without the box does; the mark tells the
 * handlers which of the two it was. Pure.
 *
 * @param string $html the layout after the form filled its values in
 * @return string
 */
function pg_checkout_update_contact_marker($html)
{
    $drawn = pg_layout_asks_opt_in($html, 'update_contact') ? 'true' : 'false';

    return preg_replace('/(<input\b[^>]*\sname="update_contact_displayed"[^>]*\svalue=")[^"]*(")/i', '${1}' . $drawn . '${2}', (string) $html) ?? $html;
}
