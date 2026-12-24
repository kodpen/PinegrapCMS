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
 * Whether a rendered checkout layout draws the e-mail box, or another
 * control: one of the given name that the visitor can answer, as
 * _eo_tree_asks_opt_in() reads a designed page. Pure.
 *
 * @param string $html
 * @param string $field
 * @return bool
 */
function pg_checkout_layout_asks_opt_in($html, $field = 'opt_in')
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
 * A rendered checkout layout with the opt_in_displayed the server put beside
 * it made true to it: a layout without the box posts no answer ('', as
 * pg_bi_opt_in_displayed() says for a designed page), so its order is no
 * refusal. Pure.
 *
 * @param string $html the layout after the form filled its values in
 * @return string
 */
function pg_checkout_opt_in_marker($html)
{
    if (pg_checkout_layout_asks_opt_in($html)) {
        return $html;
    }

    return preg_replace('/(<input\b[^>]*\sname="opt_in_displayed"[^>]*\svalue=")true(")/i', '$1$2', (string) $html) ?? $html;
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
    $drawn = pg_checkout_layout_asks_opt_in($html, 'update_contact') ? 'true' : 'false';

    return preg_replace('/(<input\b[^>]*\sname="update_contact_displayed"[^>]*\svalue=")[^"]*(")/i', '${1}' . $drawn . '${2}', (string) $html) ?? $html;
}
