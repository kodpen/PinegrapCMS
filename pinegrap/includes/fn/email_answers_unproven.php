<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Marketing answers given for an e-mail address nobody has proven yet: they
 * change the person's own contact only, a yes never lifts a refusal, and what
 * is kept back is applied when the account proves the address.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_unasked.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/marketing_refusal.php');

/**
 * The opt-in columns of an answer given for an address that is not proven to
 * be the person's: as pg_contact_opt_in_columns() has them, but a yes for an
 * address that refused is kept back, and the contact is then one nobody asked.
 * Ask before the contact is written.
 *
 * @param bool      $asked       the question was asked
 * @param bool      $new_contact the contact is made here
 * @param mixed     $answer      1 or '1' for a yes
 * @param string    $email
 * @param bool|null $refused     whether the address refused, null to ask
 * @param bool|null $ready       as pg_contact_opt_in_columns() takes it
 * @return array  columns (column => '0' or '1'), kept (bool)
 */
function pg_email_unproven_opt_in($asked, $new_contact, $answer, $email, $refused = null, $ready = null)
{
    $kept = $asked
        && (pg_consent_contact_opt_in(true, $new_contact, $answer) === '1')
        && (($refused === null) ? pg_marketing_address_refused($email) : (bool) $refused);

    return array(
        'columns' => pg_contact_opt_in_columns($asked && !$kept, $new_contact, $answer, $ready),
        'kept'    => $kept,
    );
}

/**
 * What of a member's E-mail Preferences answers is written while the address
 * is not proven: a no is, a yes is kept back. Pure.
 *
 * @param array  $answer      pg_email_preferences_answer()
 * @param bool   $locked      the page drew its unticked boxes locked: one that
 *                            came back empty is then no answer
 * @param bool   $own_on      the member's own contact is opted in
 * @param bool   $first_shown the first box was drawn ticked
 * @param bool[] $lists_shown the lists the member is on, by contact group id
 * @return array  answer (as $answer, without what is not written), kept
 *                (purposes of the consent log: marketing, group:<id>)
 */
function pg_email_unproven_answer(array $answer, $locked, $own_on, $first_shown, array $lists_shown)
{
    $kept = array();

    if ($answer['opt_in'] === '1') {
        $answer['opt_in'] = null;

        if (!$own_on) {
            $kept[] = 'marketing';
        }
    } elseif (($answer['opt_in'] === '0') && $locked && !$first_shown) {
        $answer['opt_in'] = null;
    }

    foreach ($answer['lists'] as $id => $on) {
        $shown = !empty($lists_shown[$id]);

        if ($on && !$shown) {
            $kept[] = 'group:' . $id;
        }

        if ($on || ($locked && !$shown)) {
            unset($answer['lists'][$id]);
        }
    }

    $answer['ticked_now'] = array();

    return array('answer' => $answer, 'kept' => $kept);
}

/**
 * An account's newest answer of each purpose given before it proved an
 * address, unless the address has a later one from elsewhere. Pure.
 *
 * @param array[] $rows    consent_log rows of the address
 * @param int     $user_id
 * @return bool[] by purpose, true for a yes
 */
function pg_email_answers_kept(array $rows, $user_id)
{
    $kept = array();

    foreach ($rows as $row) {
        // A no at a sign-up or a checkout is written to the own contact and
        // waits by its own row; there is none where the box was not shown.
        $unproven = ((int) $row['user_id'] === (int) $user_id)
            && (($row['source'] === 'account_unproven') || (($row['status'] === 'refused') && in_array($row['source'], array('signup', 'checkout'), true)));

        // Another double opt-in mail that waits is no answer.
        if (($row['channel'] !== 'email') || (!$unproven && ($row['status'] === 'pending'))) {
            continue;
        }

        // Nor is a yes somebody else typed the address in for.
        if (($row['status'] === 'granted') && in_array($row['source'], array('signup', 'checkout'), true) && ((int) $row['user_id'] !== (int) $user_id)) {
            continue;
        }

        $held = $kept[$row['purpose']] ?? null;
        $order = array((int) $row['created_at'], (int) $row['id']);

        if (($held === null) || ($order > $held['order'])) {
            $kept[$row['purpose']] = array('order' => $order, 'unproven' => $unproven, 'yes' => ($row['status'] !== 'refused'));
        }
    }

    return array_map(function ($last) {
        return $last['yes'];
    }, array_filter($kept, function ($last) {
        return $last['unproven'];
    }));
}

/**
 * The consent log's rows of an address, whoever they are of.
 *
 * @param string $email
 * @return array[]
 */
function pg_email_answers_rows($email)
{
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');
    $marked = pg_person_marks_sql($email);

    if (($marked === '') || !pg_consent_log_ready()) {
        return array();
    }

    $rows = db_items("SELECT id, created_at, user_id, channel, purpose, status, source FROM consent_log WHERE (" . $marked . ") AND (channel = 'email')");

    return is_array($rows) ? $rows : array();
}

/**
 * Keeps an answer for the time the account proves the address. The row says
 * pending for a yes, which nobody reads as a consent, and refused for a no.
 *
 * @param int    $user_id
 * @param int    $contact_id
 * @param string $email
 * @param string $purpose marketing or group:<id>
 * @param bool   $yes
 * @return void
 */
function pg_email_answer_keep($user_id, $contact_id, $email, $purpose, $yes)
{
    // What staff tick while signed in as the member is no answer of the member.
    if (((int) $user_id <= 0) || !pg_consent_log_ready() || pg_consent_staff_session($_SESSION['software'] ?? null)) {
        return;
    }

    $kept = pg_email_answers_kept(pg_email_answers_rows($email), $user_id);

    if (($kept[$purpose] ?? null) === (bool) $yes) {
        return;
    }

    // The contact does not change here, so nothing is announced.
    pg_consent_log_record(array(
        'channel'    => 'email',
        'purpose'    => $purpose,
        'status'     => $yes ? 'pending' : 'refused',
        'email'      => $email,
        'user_id'    => (int) $user_id,
        'contact_id' => (int) $contact_id,
        'announce'   => false,
        'source'     => 'account_unproven',
    ));
}

/**
 * Whether the address of a membership activation is proven: by the link mailed
 * to it, or by the provider that vouched for it.
 *
 * @param array  $opts  pg_member_activate()
 * @param string $email
 * @return bool
 */
function pg_email_sign_up_proven(array $opts, $email)
{
    return !empty($opts['email_proven'])
        || (is_array($opts['provider'] ?? null) && pg_email_address_matches((string) ($opts['provider']['email'] ?? ''), $email));
}

/**
 * Records the answers of a sign-up; a yes that was kept back waits for the
 * proof instead.
 *
 * @param object $form
 * @param array  $opts   pg_member_register()
 * @param mixed  $opt_in the e-mail box's value
 * @param bool   $kept   pg_email_unproven_opt_in()
 * @param array  $person pg_consent_log_answers(): email, user_id, contact_id
 * @return void
 */
function pg_email_sign_up_answers($form, array $opts, $opt_in, $kept, array $person)
{
    if ($kept) {
        $opts['opt_in_asked'] = false;
    }

    pg_consent_log_answers($person, pg_member_consent_answers($form, $opts, $opt_in, $person['contact_id']), 'signup');

    if ($kept) {
        pg_email_answer_keep($person['user_id'], $person['contact_id'], $person['email'], 'marketing', true);
    }
}

/**
 * Applies what an account answered before it proved its address, as the
 * newest word of the address's owner: called once the proof is stored. A
 * proof given again finds nothing, the answers written here are newer.
 *
 * @param int $user_id
 * @return void
 */
function pg_email_answers_kept_apply($user_id)
{
    $user_id = (int) $user_id;
    $account = db_item("SELECT user_email, user_contact FROM user WHERE user_id = '" . $user_id . "'");
    $email = is_array($account) ? trim((string) $account['user_email']) : '';
    $contact_id = is_array($account) ? (int) $account['user_contact'] : 0;

    if (($email === '') || ($contact_id <= 0)) {
        return;
    }

    $kept = pg_email_answers_kept(pg_email_answers_rows($email), $user_id);

    if (!$kept) {
        return;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_preference_lists.php');

    $answers = array();

    if (isset($kept['marketing'])) {
        pg_email_opt_in_write(pg_email_contacts_where($contact_id, $email, true), $kept['marketing']);
        $answers['marketing'] = $kept['marketing'];
    }

    // A list the person asked for; a list left is written at once, to the
    // person's own contact.
    if ((int) db_value("SELECT opt_in FROM contacts WHERE id = '" . $contact_id . "'") === 1) {
        foreach ($kept as $purpose => $yes) {
            $group_id = (strpos($purpose, 'group:') === 0) ? (int) substr($purpose, 6) : 0;

            if ($yes && ($group_id > 0) && pg_email_list_join($contact_id, $group_id)) {
                $answers[$purpose] = true;
            }
        }
    }

    // Written even where the last row says the same: that one was the
    // answer of an address nobody had proven.
    foreach ($answers as $purpose => $yes) {
        pg_consent_log_record(array(
            'channel'    => 'email',
            'purpose'    => $purpose,
            'status'     => $yes ? 'granted' : 'refused',
            'email'      => $email,
            'user_id'    => $user_id,
            'contact_id' => $contact_id,
            'source'     => 'account',
        ));
    }

    if (in_array(true, $answers, true) && function_exists('pg_mail_bounce_clear')) {
        pg_mail_bounce_clear($email);
    }
}

/**
 * Whether a refusal recorded for an address counts for a contact of it: one on
 * the contact itself does, one given elsewhere when its address was proven.
 *
 * @param array  $row        consent_log row: contact_id, user_id, source
 * @param int    $contact_id
 * @param string $email      the contact's address
 * @return bool
 */
function pg_email_refusal_counts(array $row, $contact_id, $email)
{
    // At these doors anyone can type any address in. The others are a mailed
    // link, the confirmed account, staff, IYS or the provider.
    if (((int) $row['contact_id'] === (int) $contact_id)
        || !in_array($row['source'], array('account_unproven', 'signup', 'checkout', 'form'), true)) {
        return true;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php');

    return pg_email_address_proven_by($row['user_id'], $email);
}

/**
 * Whether marketing e-mail was refused after a moment, for a contact: on the
 * contact itself, or anywhere for its address by somebody who has proven it.
 *
 * @param int    $contact_id
 * @param string $email  the contact's address
 * @param int    $since  Unix time
 * @return bool
 */
function pg_email_refused_since($contact_id, $email, $since)
{
    if (((int) $contact_id <= 0) || !pg_consent_log_ready()) {
        return false;
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/person_marks.php');
    $marked = pg_person_marks_sql($email);
    $rows = db_items(
        "SELECT DISTINCT contact_id, user_id, source FROM consent_log
        WHERE ((contact_id = '" . (int) $contact_id . "')" . (($marked !== '') ? " OR (" . $marked . ")" : '') . ")
            AND (channel = 'email') AND (status = 'refused') AND (created_at > '" . (int) $since . "')");

    foreach (is_array($rows) ? $rows : array() as $row) {
        if (pg_email_refusal_counts($row, $contact_id, $email)) {
            return true;
        }
    }

    return false;
}

/**
 * Writes one marketing answer to contacts, with an audit line for each that
 * changes.
 *
 * @param string $where an SQL condition on contacts, its values escaped
 * @param bool   $yes
 * @return void
 */
function pg_email_opt_in_write($where, $yes)
{
    $answer = $yes ? '1' : '0';
    $rows = db_items("SELECT id FROM contacts WHERE (" . $where . ") AND ((opt_in <> '" . $answer . "')" . (pg_contact_unasked_ready() ? " OR (opt_in_unasked = '1')" : '') . ")");
    $ids = array_map('intval', array_column(is_array($rows) ? $rows : array(), 'id'));

    foreach ($ids as $id) {
        $before = pg_audit_fetch('contacts', $id);
        db("UPDATE contacts SET opt_in = '" . $answer . "'" . pg_contact_answered_sql() . ", timestamp = UNIX_TIMESTAMP() WHERE id = '" . $id . "'");
        pg_audit_site_record('update', 'contacts', $id, $before);
    }
}

/**
 * Puts a contact on a mailing list it asked for.
 *
 * @param int $contact_id
 * @param int $group_id
 * @return bool  false for a list that is one no more
 */
function pg_email_list_join($contact_id, $group_id)
{
    $contact_id = (int) $contact_id;
    $group_id = (int) $group_id;

    if (!db_value("SELECT COUNT(*) FROM contact_groups WHERE (id = '" . $group_id . "') AND (email_subscription = '1') AND (email_subscription_type = 'open')")) {
        return false;
    }

    pg_audience_door_join($contact_id, $group_id);
    $mine = "(contact_id = '" . $contact_id . "') AND (contact_group_id = '" . $group_id . "')";

    if (db_value("SELECT COUNT(*) FROM opt_in WHERE " . $mine)) {
        db("UPDATE opt_in SET opt_in = '1' WHERE " . $mine);
    } else {
        db("INSERT INTO opt_in (contact_id, contact_group_id, opt_in) VALUES ('" . $contact_id . "', '" . $group_id . "', '1')");
    }

    return true;
}

/**
 * The boxes an account that has not proven its address cannot use yet: the
 * unticked ones, which it could only switch on, or all of them while the
 * contact it holds is not known to be its own. Pure.
 *
 * @param bool   $held   the page speaks for no contact
 * @param bool   $opt_in the first box stands ticked
 * @param bool[] $lists  whether each list's box stands ticked, by contact group id
 * @return string[] control names
 */
function pg_email_boxes_locked($held, $opt_in, array $lists)
{
    $locked = $held ? array('opt_in_sms') : array();

    if ($held || !$opt_in) {
        $locked[] = 'opt_in';
    }

    foreach ($lists as $id => $on) {
        if ($held || !$on) {
            $locked[] = 'contact_group_' . $id;
        }
    }

    return $locked;
}

/**
 * Draws boxes of a rendered page as ones that cannot be used, a site's own
 * layout too. pg_email_preferences_script() leaves them so. Pure.
 *
 * @param string   $html
 * @param string[] $names control names
 * @return string
 */
function pg_email_boxes_lock($html, array $names)
{
    if (!$names) {
        return (string) $html;
    }

    return (string) preg_replace_callback('/<input\b[^>]*>/i', function ($box) use ($names) {
        $named = preg_match('/\sname\s*=\s*(["\']?)([a-z0-9_]+)\1(?=[\s\/>])/i', $box[0], $name) && in_array($name[2], $names, true)
            && preg_match('/\stype\s*=\s*["\']?checkbox/i', $box[0]);

        return $named ? '<input disabled data-pg-locked' . substr($box[0], 6) : $box[0];
    }, (string) $html);
}

/**
 * What stands above locked boxes: why they are, and the button that sends the
 * confirmation. Staff signed in as the member get the sentence alone.
 *
 * @param int      $user_id
 * @param string[] $locked pg_email_boxes_locked()
 * @param bool     $held   the page speaks for no contact
 * @param string   $look   as pg_confirm_address_block() takes it
 * @return string HTML, '' with no box locked
 */
function pg_email_boxes_locked_note($user_id, array $locked, $held, $look = 'site')
{
    if (!$locked) {
        return '';
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/fn/confirm_address.php');

    $line = $held ? lang('Confirm your e-mail address to change these.') : lang('Confirm your e-mail address to switch these on.');
    $block = pg_confirm_address_block((int) $user_id, 'preferences', '', $look, $line);

    return ($block !== '') ? $block : '<p class="pg-confirm-address">' . h($line) . '</p>';
}

/**
 * Takes the form out of a drawn block that has to stand inside another form:
 * its button stays and names the form, which goes beside the outer one. Pure.
 *
 * @param string $html pg_email_boxes_locked_note()
 * @return array 'inside', 'form' ('' where the block has none)
 */
function pg_email_note_apart($html)
{
    $html = (string) $html;

    if (!preg_match('/<form\b([^>]*)>(.*?)(<button\b)([^>]*>.*?<\/button>)<\/form>/s', $html, $part)) {
        return array('inside' => $html, 'form' => '');
    }

    return array(
        'inside' => str_replace($part[0], $part[3] . ' form="pg-confirm-address-form"' . $part[4], $html),
        'form' => '<form id="pg-confirm-address-form"' . $part[1] . '>' . $part[2] . '</form>');
}

/**
 * Puts the note into a preferences tree, above the opt-in box and outside
 * the line that holds it; after the messages where no place is found. Pure.
 *
 * @param array  $tree changed in place
 * @param string $html
 * @return void
 */
function pg_email_note_place(&$tree, $html)
{
    $new = array('type' => 'content', 'props' => array('contentType' => 'custom_html', 'html' => $html), 'children' => array());

    // How many levels above the box this is, 0 when not found, -1 when placed.
    $place = function (&$node) use (&$place, $new) {
        if (_pg_member_control_name($node) === 'opt_in') {
            return 1;
        }

        foreach ((isset($node['children']) && is_array($node['children'])) ? $node['children'] : array() as $i => $child) {
            $level = is_array($child) ? $place($node['children'][$i]) : 0;

            if ($level === 0) {
                continue;
            }

            $holds = !in_array($node['type'] ?? '', array('row', 'loop_area'), true)
                && !in_array(strtolower((string) ($node['props']['tag'] ?? '')), array('p', 'span', 'label', 'ul', 'ol', 'table', 'tbody', 'tr'), true)
                && !preg_match('/(^|\s)(row|d-(inline-)?flex|input-group|list-group)(\s|$)/', (string) ($node['props']['cssClass'] ?? ''));

            if (($level > 1) && $holds) {
                array_splice($node['children'], $i, 0, array($new));

                return -1;
            }

            return ($level > 0) ? $level + 1 : $level;
        }

        return 0;
    };

    if ($place($tree) !== -1) {
        _pg_inject_html_after_messages($tree, $html);
    }
}
