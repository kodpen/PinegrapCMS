<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which mailing lists the E-mail Preferences page shows a person as being on,
 * what a save of it answers, and which contacts the answer is written to. One
 * address can have several contacts: a guest who joined a list and opened an
 * account later has the guest's contact and the account's.
 *
 * Loaded where it is needed (require_once), not by functions.php.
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
 * Whether a member's save of the page leaves the account's address alone. A
 * browser posts the domain of an e-mail box in its xn-- spelling, so another
 * spelling of the stored one is no new address; another letter case is. An
 * account without an address has none to keep. A page drawn before the address
 * changed (another tab) posts the one it was drawn with: nobody typed it, so
 * the account's stays. Pure.
 *
 * @param mixed $stored the account's address
 * @param mixed $posted
 * @param mixed $drawn  the posted pg_email_preferences_drawn_field()
 * @return bool
 */
function pg_email_preferences_address_kept($stored, $posted, $drawn = null)
{
    $stored = trim((string) $stored);
    $posted = trim((string) $posted);

    if ($stored === '') {
        return false;
    }

    return (pg_email_one_spelling($stored) === pg_email_one_spelling($posted))
        || (($posted !== '') && is_string($drawn) && in_array(pg_email_preferences_address_mark($posted), explode(',', $drawn), true));
}

/**
 * The part of the "drawn" field that says which address the page was drawn
 * with. Pure.
 *
 * @param string $address
 * @return string
 */
function pg_email_preferences_address_mark($address)
{
    return 'address:' . substr(hash('sha256', pg_email_one_spelling(trim((string) $address))), 0, 16);
}

/**
 * The type of the page's address box. In an e-mail box the browser holds
 * every save back for a stored value that is not an address; the save checks
 * what is typed. Pure.
 *
 * @param mixed $stored the address the page opens with
 * @return string 'text' or 'email'
 */
function pg_email_preferences_box_type($stored)
{
    return ((trim((string) $stored) !== '') && !validate_email_address($stored)) ? 'text' : 'email';
}

/**
 * The lists some contacts are in, and whether mail of each still reaches one
 * of them: a member without a refusal (an opt_in row of 0) takes it. Pure.
 *
 * @param mixed $members contacts_contact_groups_xref rows
 * @param mixed $answers opt_in rows of the same contacts
 * @return bool[] by contact group id; a group nobody is in is left out
 */
function pg_email_lists_state($members, $answers)
{
    $refused = array();
    $state = array();

    foreach (is_array($answers) ? $answers : array() as $row) {
        if ((int) $row['opt_in'] !== 1) {
            $refused[(int) $row['contact_id'] . ':' . (int) $row['contact_group_id']] = true;
        }
    }

    foreach (is_array($members) ? $members : array() as $row) {
        $group_id = (int) $row['contact_group_id'];
        $takes = !isset($refused[(int) $row['contact_id'] . ':' . $group_id]);
        $state[$group_id] = $takes || !empty($state[$group_id]);
    }

    return $state;
}

/**
 * Whether the answer to a list is written to a contact. A changed answer goes
 * to every contact of the address. A box that came back unticked as it was
 * drawn is a refusal of the visitor's own contact only: another contact may be
 * on the list without the page having shown it. One that came back ticked
 * changes nothing, so the own contact does not join beside the other. Pure.
 *
 * @param bool $own    the contact is the visitor's own
 * @param bool $shown  the box was drawn ticked
 * @param bool $ticked the box was posted ticked
 * @return bool
 */
function pg_email_list_answer_for($own, $shown, $ticked)
{
    return ((bool) $shown !== (bool) $ticked) || ($own && !$ticked);
}

/**
 * Whether an account has proven that its e-mail address is its own.
 *
 * @param int $user_id
 * @return bool
 */
function pg_email_account_proven($user_id)
{
    return ((int) $user_id > 0)
        && pg_user_email_verified_at_column()
        && ((int) db_value("SELECT user_email_verified_at FROM user WHERE user_id = '" . (int) $user_id . "'") > 0);
}

/**
 * Whether a contact was made for the account by the site: written while the
 * account was signed in, or by the visitor who opened it, right before the
 * account itself. A contact staff, an import or an application wrote, or one
 * that stood before the account, may be somebody else's. Pure.
 *
 * @param mixed $made            the contact's audit_log line of its creation: source, user_id, created_at
 * @param int   $user_id
 * @param int   $account_created user.user_created, 0 when not known
 * @return bool
 */
function pg_email_contact_made_for_account($made, $user_id, $account_created)
{
    if (!is_array($made) || (($made['source'] ?? '') !== 'site') || ((int) $user_id <= 0)) {
        return false;
    }

    $by = (int) ($made['user_id'] ?? 0);

    if ($by > 0) {
        return $by === (int) $user_id;
    }

    // The two rows of a sign-up are written in one request.
    return ((int) $account_created > 0) && (abs((int) $account_created - (int) ($made['created_at'] ?? 0)) <= 10);
}

/**
 * Whether the contact an account holds is the member's own record. No contact
 * at all counts as own: the one made next is. Without the audit line of its
 * creation (aged out, or older than the log) it does not count.
 *
 * @param int $user_id
 * @param int $contact_id user.user_contact
 * @return bool
 */
function pg_email_contact_own($user_id, $contact_id)
{
    if (((int) $contact_id <= 0) || !db_value("SELECT COUNT(*) FROM contacts WHERE id = '" . (int) $contact_id . "'")) {
        return true;
    }

    if (!pg_audit_ready()) {
        return false;
    }

    return pg_email_contact_made_for_account(
        db_item(
            "SELECT source, user_id, created_at FROM audit_log
            WHERE (entity_type = 'contact') AND (entity_id = '" . (int) $contact_id . "') AND (action = 'create')
            ORDER BY id LIMIT 1"),
        $user_id,
        (int) db_value("SELECT user_created FROM user WHERE user_id = '" . (int) $user_id . "'"));
}

/**
 * The contacts the preferences page speaks for. The boxes are read from them
 * and the answers are written to them. Somebody who has proven the address (a
 * signed link of a mail to it, or an account that confirmed it) speaks for
 * every contact that has it, an account that has not only for its own one,
 * and for none when the contact it holds stood before it.
 *
 * @param int    $user_id    the signed-in account, 0 for a signed link
 * @param int    $contact_id the visitor's own contact, 0 for none
 * @param string $address    the address the page is about
 * @param bool   $proven     the address is known to be the visitor's
 * @return string an SQL condition on contacts, '' for no contact
 */
function pg_email_answers_where($user_id, $contact_id, $address, $proven)
{
    if (!$proven && !pg_email_contact_own($user_id, $contact_id)) {
        return '';
    }

    return pg_email_contacts_where($contact_id, $address, $proven);
}

/**
 * The condition of pg_email_answers_where() for a contact known to be the
 * visitor's own. Pure.
 *
 * @param int    $contact_id
 * @param string $address
 * @param bool   $proven
 * @return string
 */
function pg_email_contacts_where($contact_id, $address, $proven)
{
    $where = "(contacts.id = '" . (int) $contact_id . "')";
    $address = trim((string) $address);

    if ($proven && ($address !== '')) {
        $where = "(" . $where . " OR (" . pg_email_address_sql('contacts.email_address', $address) . "))";
    }

    return $where;
}

/**
 * Whether the opt-in box is drawn ticked: campaigns go to an address while one
 * of its contacts is opted in.
 *
 * @param string $where pg_email_answers_where()
 * @return bool
 */
function pg_email_opt_in_shown($where)
{
    return ($where !== '') && ((int) db_value("SELECT COUNT(*) FROM contacts WHERE (contacts.opt_in = '1') AND " . $where) > 0);
}

/**
 * The lists the preferences page shows, as pg_email_lists_state() gives them.
 *
 * @param string $where pg_email_answers_where()
 * @return bool[]
 */
function pg_email_lists_shown($where)
{
    return ($where === '') ? array() : pg_email_lists_where($where);
}

/**
 * The lists of the contacts a condition picks, as pg_email_lists_state()
 * gives them.
 *
 * @param string $where an SQL condition on contacts, its values escaped
 * @return bool[]
 */
function pg_email_lists_where($where)
{
    return pg_email_lists_state(
        db_items(
            "SELECT contacts_contact_groups_xref.contact_id, contacts_contact_groups_xref.contact_group_id
            FROM contacts_contact_groups_xref
            INNER JOIN contacts ON contacts.id = contacts_contact_groups_xref.contact_id
            WHERE " . $where),
        db_items(
            "SELECT opt_in.contact_id, opt_in.contact_group_id, opt_in.opt_in
            FROM opt_in
            INNER JOIN contacts ON contacts.id = opt_in.contact_id
            WHERE " . $where));
}

/**
 * The lists that stood ticked only through a contact that keeps the old
 * address, and were left ticked by a person who moves off it: none of the
 * contacts that move takes their mail. Pure.
 *
 * @param bool[] $answers the boxes as posted, by contact group id
 * @param bool[] $shown   pg_email_lists_shown(), read before the save
 * @param bool[] $held    pg_email_lists_where() of the contacts that move
 * @return int[] contact group ids
 */
function pg_email_lists_left_behind(array $answers, array $shown, array $held)
{
    $left = array();

    foreach ($answers as $id => $ticked) {
        if ($ticked && !empty($shown[$id]) && empty($held[$id])) {
            $left[] = (int) $id;
        }
    }

    return $left;
}

/**
 * What a person's boxes answer. A tick on a mailing list is the person's own
 * yes to marketing e-mail: a list ticked now switches the general opt-in on
 * even where its box, the first one, was left empty or not drawn. The first
 * box cleared stops everything: every list shown goes with it. A first box
 * that was not drawn is never read as a no, and a list that stood ticked
 * already is no new answer. The newsletter form and the confirmation link
 * decide here too (pg_fs_sign_up_opts_in()). Pure.
 *
 * @param array $first drawn, shown (it was drawn ticked), ticked
 * @param array $lists by contact group id, only the lists drawn: shown, ticked
 * @return array  opt_in ('1', '0', null to leave it), lists (bool by id),
 *                ticked_now (ids of the lists switched on by this answer)
 */
function pg_email_preferences_answer(array $first, array $lists)
{
    $ticked = array();
    $ticked_now = array();

    foreach ($lists as $id => $list) {
        $ticked[$id] = (bool) $list['ticked'];

        if ($list['ticked'] && !$list['shown']) {
            $ticked_now[] = $id;
        }
    }

    $cleared = $first['drawn'] && $first['shown'] && !$first['ticked'];

    if (!$cleared && ($ticked_now || ($first['drawn'] && $first['ticked']))) {
        return array('opt_in' => '1', 'lists' => $ticked, 'ticked_now' => $ticked_now);
    }

    if (!$first['drawn']) {
        return array('opt_in' => null, 'lists' => $ticked, 'ticked_now' => array());
    }

    return array('opt_in' => '0', 'lists' => array_fill_keys(array_keys($ticked), false), 'ticked_now' => array());
}

/**
 * The lists as their boxes are drawn: ticked while the list's mail reaches
 * the person, so never while all marketing e-mail is off. A tick beside an
 * empty first box is then always the person's own. Pure.
 *
 * @param bool[] $lists  pg_email_lists_shown()
 * @param bool   $opt_in pg_email_opt_in_shown()
 * @return bool[]
 */
function pg_email_lists_drawn(array $lists, $opt_in)
{
    foreach ($lists as $id => $on) {
        $lists[$id] = $on && $opt_in;
    }

    return $lists;
}

/**
 * The hidden field that says which of the boxes the page drew and which stood
 * ticked. The save reads it, not the database: a form sent twice, or once
 * more after the browser's Back, would else read its own first save as the
 * state the person answered to.
 *
 * @param bool[] $states by control name: opt_in, contact_group_<id>
 * @param string $address the one the account, or the link, has at the drawing
 * @return string
 */
function pg_email_preferences_drawn_field(array $states, $address = '')
{
    $parts = array();

    foreach ($states as $name => $on) {
        $parts[] = $name . ':' . ($on ? '1' : '0');
    }

    if (trim((string) $address) !== '') {
        $parts[] = pg_email_preferences_address_mark($address);
    }

    return '<input type="hidden" name="preferences_drawn" value="' . h(implode(',', $parts)) . '">';
}

/**
 * Reads the posted field back. Pure.
 *
 * @param mixed $posted
 * @return bool[]|null  by control name; null for a page drawn without the field
 */
function pg_email_preferences_drawn_read($posted)
{
    if (!is_string($posted)) {
        return null;
    }

    preg_match_all('/(?:^|,)(opt_in|contact_group_[1-9][0-9]{0,9}):([01])(?=,|$)/', $posted, $parts, PREG_SET_ORDER);
    $states = array();

    foreach ($parts as $part) {
        $states[$part[1]] = ($part[2] === '1');
    }

    return $states;
}

/**
 * The states of the boxes a rendered layout really draws: a site's own layout
 * may leave the first box or a list out. Pure.
 *
 * @param string $html
 * @param bool   $opt_in the first box stands ticked
 * @param bool[] $lists  by contact group id, whether its box stands ticked
 * @return bool[] by control name
 */
function pg_email_preferences_drawn_in($html, $opt_in, array $lists)
{
    $html = (string) preg_replace('/<!--.*?-->/s', '', (string) $html);
    $states = array('opt_in' => (bool) $opt_in);
    $drawn = array();

    foreach ($lists as $id => $on) {
        $states['contact_group_' . $id] = (bool) $on;
    }

    foreach ($states as $name => $on) {
        if (preg_match('/<input\b[^>]*\sname\s*=\s*(["\']?)' . $name . '\1(?=[\s\/>])/i', $html)) {
            $drawn[$name] = $on;
        }
    }

    return $drawn;
}

/**
 * The script that shows the person what the save will do: a list ticked ticks
 * the first box, the first box cleared greys the lists. The first box the
 * script ticked goes back when the last list is unticked again. Without
 * script the save decides the same. Printed inside the form.
 *
 * @return string
 */
function pg_email_preferences_script()
{
    return '<noscript><style>.contact_groups{display:block!important}</style></noscript>'
        . '<script>(function(){var s=document.currentScript;'
        . 'function run(){'
        .   'var f=(s&&s.closest("form"))||document.querySelector("form[action$=\"/email_preferences.php\"]");if(!f)return;'
        .   'var o=f.querySelector("input[type=checkbox][name=opt_in]"),d=f.querySelector("input[name=preferences_drawn]"),'
        .     'l=[].slice.call(f.querySelectorAll("input[type=checkbox][name^=contact_group_]")),off=false,auto=false,own=false;'
        // A site's own layout may still hide the lists until the first box is ticked.
        .   'f.querySelectorAll(".contact_groups").forEach(function(b){b.style.removeProperty("display");b.classList.remove("d-none");});'
        .   'function lab(b){return b.closest("label")||(b.id&&f.querySelector("label[for=\""+b.id+"\"]"));}'
        .   'function fade(b,on){var t=lab(b);[t,t&&t.contains(b)?null:b].forEach(function(e){if(e)e.style.opacity=on?".5":"";});}'
        // A box drawn locked (pg_email_boxes_lock()) stays so.
        .   'function lock(b){return b.hasAttribute("data-pg-locked");}'
        .   'f.querySelectorAll("input[data-pg-locked]").forEach(function(b){fade(b,true);});'
        .   'if(!o||!l.length)return;'
        .   'function grey(){l.forEach(function(b){b.disabled=off||lock(b);fade(b,b.disabled);});}'
        // The label is pressed as a person would: a theme may draw the tick
        // from its own click handler, not from the box.
        .   'function put(v){own=true;(lab(o)||o).click();own=false;if(o.checked!==v)o.checked=v;auto=v;}'
        .   'function read(){auto=false;off=!o.checked&&!!d&&/(^|,)opt_in:1/.test(d.value);'
        .     'if(!off&&!o.checked&&l.some(function(x){return x.checked;}))put(true);grey();}'
        .   'o.addEventListener("change",function(){if(own)return;auto=false;off=!o.checked;grey();});'
        .   'l.forEach(function(b){b.addEventListener("change",function(){'
        .     'if(b.checked){if(!o.checked)put(true);}'
        .     'else if(auto&&!l.some(function(x){return x.checked;}))put(false);});});'
        .   'read();window.addEventListener("pageshow",read);}'
        . 'if(document.readyState==="loading")document.addEventListener("DOMContentLoaded",run);else run();'
        . '})();</script>';
}
