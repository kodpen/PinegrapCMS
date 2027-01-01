<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A request that waits until its e-mail address is confirmed (table
 * email_confirmations), and what a sign-up does with it while the site does
 * not say whether an address has an account (account_existence.php): one
 * answer for every address, and the account opens from the page behind the
 * link of the e-mail (confirm_sign_up.php).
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/account_existence.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/link_request.php');

// One address gets one e-mail in this many seconds, whatever was asked.
define('PG_EMAIL_CONFIRMATION_PAUSE', 3600);

/**
 * Whether the doors of a sign-up follow the setting: it is on, and the table
 * is there (the files arrive before the upgrade step does).
 *
 * @return bool
 */
function pg_email_confirmation_on()
{
    return pg_account_existence_hidden() && pg_schema_has('email_confirmations');
}

/**
 * An address as the table keeps it: as the sign-in compares it.
 *
 * @param mixed $email
 * @return string
 */
function pg_email_confirmation_address($email)
{
    return pg_email_spellings(array(is_scalar($email) ? trim((string) $email) : ''))[0];
}

/**
 * Whether an address may get an e-mail now, and takes its turn. Two requests
 * at the same moment take one turn.
 *
 * @param string $email
 * @return bool
 */
function pg_email_confirmation_turn($email)
{
    $address = pg_email_confirmation_address($email);
    $lock = 'pg_email_confirmation_' . md5((defined('DB_DATABASE') ? DB_DATABASE : '') . $address);

    if ((int) db_value("SELECT GET_LOCK('" . $lock . "', 5)") !== 1) {
        return false;
    }

    $free = (waf_rate_hold_state($address, 'ecmail', PG_EMAIL_CONFIRMATION_PAUSE)['hits'] === 0);

    if ($free) {
        waf_rate_hold($address, 'ecmail');
    }

    db_value("SELECT RELEASE_LOCK('" . $lock . "')");

    return $free;
}

/**
 * Keeps a request in place of an earlier one for the same address. One that
 * is younger than an hour stays.
 *
 * @param string $kind    'sign_up', 'address' (a member's new address) or
 *                        'form_record' (form_record_account.php)
 * @param int    $user_id the account that asks, 0 for a sign-up
 * @param string $email
 * @param array  $data    what the link's page needs
 * @param string $token   the confirmation link's
 * @param string $refuse  the other link's
 * @return bool
 */
function pg_email_confirmation_save($kind, $user_id, $email, array $data, $token, $refuse)
{
    $now = time();
    $address = pg_email_confirmation_address($email);
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if (!is_string($json) || (strlen($json) > 65535)) {
        return false;
    }

    return pg_link_request_keep('email_confirmations', '(kind = ?) AND (email = ?) AND (user_id = ?) AND (created_at <= ?)',
        array((string) $kind, $address, (int) $user_id, $now - PG_EMAIL_CONFIRMATION_PAUSE), array(
            'kind'        => (string) $kind,
            'user_id'     => (int) $user_id,
            'email'       => $address,
            'data'        => $json,
            'token_hash'  => hash('sha256', (string) $token),
            'refuse_hash' => hash('sha256', (string) $refuse),
            'created_at'  => $now,
            'expires_at'  => $now + PG_LINK_REQUEST_TTL,
        ));
}

/**
 * The request of a kind one of its two links belongs to.
 *
 * @param string $kind
 * @param string $token
 * @return array|null the row, data as an array
 */
function pg_email_confirmation_by_token($kind, $token)
{
    $row = pg_link_request_row('email_confirmations', $token);

    if (($row === null) || ((string) $row['kind'] !== (string) $kind)) {
        return null;
    }

    $data = json_decode((string) $row['data'], true);
    $row['data'] = is_array($data) ? $data : array();

    return $row;
}

/**
 * Hands an e-mail over, in the language of the request.
 *
 * @param string   $to
 * @param bool     $secret it carries a working link
 * @param callable $text   answers subject and body
 * @return void
 */
function pg_email_confirmation_mail($to, $secret, callable $text)
{
    $mail = pg_site_lang($text, true);

    email(array(
        'to'                 => $to,
        'from_name'          => ORGANIZATION_NAME,
        'from_email_address' => EMAIL_ADDRESS,
        'subject'            => $mail['subject'],
        'format'             => 'plain_text',
        'body'               => $mail['body'],
        'source'             => 'account',
        'secret'             => $secret,
        'queue'              => true));
}

/**
 * The site as its e-mails name it.
 *
 * @return string
 */
function pg_email_confirmation_site()
{
    return (defined('ORGANIZATION_NAME') && (ORGANIZATION_NAME !== '')) ? ORGANIZATION_NAME : HOSTNAME_SETTING;
}

/**
 * The full address of a page an e-mail links, in the language of the request.
 *
 * @param string $path root-relative
 * @return string
 */
function pg_email_confirmation_page_url($path)
{
    if (pg_tr_active()) {
        pg_tr_load();
        $path = html_entity_decode(pg_tr_rewrite_url($path, pg_tr_prefix(pg_tr_language()), true), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    return URL_SCHEME . HOSTNAME_SETTING . $path;
}

/**
 * The e-mail to an address that has an account: somebody tried to open
 * another one with it.
 *
 * @param string $site
 * @param string $sign_in_url
 * @param string $forgot_url  '' while the site offers no such link
 * @return array subject, body
 */
function pg_email_confirmation_tried_text($site, $sign_in_url, $forgot_url)
{
    $lines = array(
        lang(array(
            'string' => 'Somebody, probably you, tried to open an account at {var:1} with this e-mail address. The address has an account there already.',
            'vars'   => array($site))),
        lang('Sign in here:'),
        $sign_in_url,
    );

    if ($forgot_url !== '') {
        $lines[] = lang('If you do not remember the password, choose a new one here:');
        $lines[] = $forgot_url;
    }

    $lines[] = lang('If this was not you, there is nothing to do. Nothing was changed.');

    return array(
        'subject' => lang(array('string' => 'Your account at {var:1}', 'vars' => array($site))),
        'body'    => implode("\n\n", $lines) . "\n");
}

/**
 * Tells an address that somebody tried to open an account with it.
 *
 * @param string $email
 * @return void
 */
function pg_email_confirmation_tried_mail($email)
{
    $software = PATH . SOFTWARE_DIRECTORY;
    $sign_in = (string) (get_page_type_url('login') ?: $software . '/');
    $forgot = (FORGOT_PASSWORD_LINK == true) ? (string) (pg_sign_in_screen_url('forgot password', 'forgot_password.php') ?: $software . '/forgot_password.php') : '';

    $sign_in = pg_email_confirmation_page_url($sign_in);
    $forgot = ($forgot === '') ? '' : pg_email_confirmation_page_url($forgot);

    pg_email_confirmation_mail($email, false, function () use ($sign_in, $forgot) {
        return pg_email_confirmation_tried_text(pg_email_confirmation_site(), $sign_in, $forgot);
    });
}

/**
 * The work of a membership request for an address that has an account; runs
 * after the answer.
 *
 * @param string $email
 * @return void
 */
function pg_email_confirmation_tried($email)
{
    pg_link_request_answer_out();

    if (pg_email_confirmation_turn($email)) {
        pg_email_confirmation_tried_mail($email);
    }
}

/*
 * The sign-up.
 */

/**
 * The sentence every checked sign-up ends with, whatever it led to.
 *
 * @return string
 */
function pg_sign_up_sent_message()
{
    return lang('Check your e-mail to finish.');
}

/**
 * What a checked sign-up form leads to. Nothing about the address is looked
 * up before the answer went out, so neither its words nor its time tell
 * whether the address has an account.
 *
 * @param object $form  the 'register' liveform, checked
 * @param array  $opts  pg_member_register()'s; send_to, return_to, widget_id:
 *                      where the page the form stood on leads; app: the name
 *                      of the application that sent it
 * @param string $email the typed address
 * @return array sent
 */
function pg_sign_up_request($form, array $opts, $email)
{
    register_shutdown_function('pg_sign_up_send', $email, pg_sign_up_data($form, $opts, $email));

    $form->remove();
    $form->add_notice(h(pg_sign_up_sent_message()));

    return array('sent' => true);
}

/**
 * What the form asked, as the link's page needs it. No password.
 *
 * @param object $form
 * @param array  $opts
 * @param string $email
 * @return array
 */
function pg_sign_up_data($form, array $opts, $email)
{
    $data = array(
        // As typed: the table's own column is folded for the comparison.
        'address'     => $email,
        'first_name'  => (string) $form->get_field_value('first_name'),
        'last_name'   => (string) $form->get_field_value('last_name'),
        'username'    => (string) $form->get_field_value('username'),
        'opt_in'      => $form->get('opt_in') ? '1' : '',
        'opt_in_sms'  => (string) $form->get_field_value('opt_in_sms'),
        // What the link's page starts Remember Me with.
        'remember'    => (($form->get_field_value('register_remember_me') == 1) || ($form->get_field_value('remember_me') == 1)),
        'answered_at' => time(),
        'language'    => pg_tr_active() ? pg_tr_language() : '',
        'questions'   => pg_sign_up_questions($opts),
        'opts'        => array_intersect_key($opts, array('contact_fields' => 1, 'contact_group_id' => 1, 'opt_in_asked' => 1, 'sms_opt_in_asked' => 1, 'kvkk_consent' => 1)),
    );

    foreach (array('send_to', 'return_to', 'widget_id', 'app') as $name) {
        if (!empty($opts[$name])) {
            $data[$name] = $opts[$name];
        }
    }

    return $data;
}

/**
 * The consent questions the form asked, each in the form's own words, which
 * the link's page shows beside the answer.
 *
 * @param array $opts pg_member_register()'s
 * @return string[] text, keyed by field: opt_in, opt_in_sms, legal_kvkk
 */
function pg_sign_up_questions(array $opts)
{
    $questions = array();
    $asked = array('opt_in' => !empty($opts['opt_in_asked']), 'opt_in_sms' => !empty($opts['sms_opt_in_asked']));
    $tree = null;

    if (((int) ($opts['widget_id'] ?? 0) > 0) && ($asked['opt_in'] || $asked['opt_in_sms'])) {
        $tree = json_decode((string) db_value("SELECT tree_json FROM shared_components WHERE id = '" . (int) $opts['widget_id'] . "'"), true);
    }

    foreach (array_keys(array_filter($asked)) as $name) {
        $text = is_array($tree) ? pg_sign_up_widget_question($tree, $name) : '';
        $questions[$name] = ($text !== '') ? $text : (($name === 'opt_in') ? pg_sign_up_opt_in_label() : pg_sms_opt_in_label());
    }

    // The consent of the personal data notice stands on every sign-up form of
    // the site; an application sends it only when it asked.
    $consent = pg_legal_kvkk_settings()['consent'];

    if (($consent !== '') && (empty($opts['without_browser']) || !empty($opts['kvkk_consent']))) {
        $questions['legal_kvkk'] = $consent;
    }

    return array_map('pg_tr_text', $questions);
}

/**
 * The site's own sentence for the e-mail question (Site Settings).
 *
 * @return string
 */
function pg_sign_up_opt_in_label()
{
    return defined('OPT_IN_LABEL') ? (string) OPT_IN_LABEL : '';
}

/**
 * The words a registration widget puts at a box: its label as the page draws
 * it, '' when it has none.
 *
 * @param array  $tree the widget's tree
 * @param string $name the box's field name
 * @return string
 */
function pg_sign_up_widget_question(array $tree, $name)
{
    // A label bound to the site's own sentence holds a sample text.
    $bound = function (&$node) use (&$bound) {
        if (!is_array($node)) {
            return;
        }

        if (($node['props']['_bindings']['text'] ?? '') === '__opt_in_label') {
            $node['props']['text'] = pg_sign_up_opt_in_label();
        }

        if (!empty($node['children']) && is_array($node['children'])) {
            foreach ($node['children'] as &$child) {
                $bound($child);
            }

            unset($child);
        }
    };

    $bound($tree);
    pg_cf_link_labels($tree);

    foreach (_pg_member_controls($tree) as $control) {
        if (($control['name'] === $name) && ($control['type'] !== 'hidden')) {
            return trim(str_replace(array('^^__opt_in_label^^', '^^__site_name^^'), array(pg_sign_up_opt_in_label(), _pg_member_site_name()),
                _pg_member_control_label($tree, $control['node'])));
        }
    }

    return '';
}

/**
 * The subject and the text of the e-mail that carries the two links.
 *
 * @param string $site
 * @param string $confirm_url
 * @param string $refuse_url
 * @return array subject, body
 */
function pg_sign_up_text($site, $confirm_url, $refuse_url)
{
    return array(
        'subject' => lang(array('string' => 'Your account at {var:1}', 'vars' => array($site))),
        'body'    => implode("\n\n", array(
            lang(array(
                'string' => 'Somebody, probably you, opens an account at {var:1} with this e-mail address.',
                'vars'   => array($site))),
            lang('To open the account, follow the link below and choose a password:'),
            $confirm_url,
            lang('If this was not you, follow this link and the request ends:'),
            $refuse_url,
            lang('Nothing changes until the first link is confirmed. Both links stop working after 24 hours.'))) . "\n");
}

/**
 * Mails the address: the links to one without an account, the note that
 * somebody tried to one with an account. Runs after the answer.
 *
 * @param string $email
 * @param array  $data  pg_sign_up_data()
 * @return void
 */
function pg_sign_up_send($email, array $data)
{
    pg_link_request_answer_out();
    pg_link_request_sweep();

    if (!pg_email_confirmation_turn($email)) {
        return;
    }

    if (pg_link_request_address_known($email)) {
        pg_email_confirmation_tried_mail($email);

        return;
    }

    $token = pg_link_request_token();
    $refuse = pg_link_request_token();

    if (!pg_email_confirmation_save('sign_up', 0, $email, $data, $token, $refuse)) {
        return;
    }

    $url = URL_SCHEME . HOSTNAME_SETTING . PATH . SOFTWARE_DIRECTORY . '/confirm_sign_up.php?t=';

    pg_email_confirmation_mail($email, true, function () use ($url, $token, $refuse, $data) {
        return pg_sign_up_text(pg_email_confirmation_site(), pg_tr_script_url($url . $token, $data['language']), pg_tr_script_url($url . $refuse, $data['language']));
    });
}

/**
 * Whether the username of a request is taken: the one typed on the form, or
 * the one made from the address where the form asked for none. The link's
 * page asks for another one then.
 *
 * @param array $row pg_email_confirmation_by_token()
 * @return bool
 */
function pg_sign_up_username_taken(array $row)
{
    $username = (string) ($row['data']['username'] ?? '');

    if ($username === '') {
        $username = (string) strtok((string) ($row['data']['address'] ?? $row['email']), '@');
    }

    return pg_link_request_address_known($username);
}

/**
 * What was entered on the sign-up form, by the field names of the link's
 * page: the names, the username when the form asked for one, each question
 * with its answer ('1' or ''), and the mobile number an SMS answer is for.
 *
 * @param array $row pg_email_confirmation_by_token()
 * @return string[]
 */
function pg_sign_up_entered(array $row)
{
    $data = $row['data'];
    $entered = array('first_name' => (string) ($data['first_name'] ?? ''), 'last_name' => (string) ($data['last_name'] ?? ''));

    if ((string) ($data['username'] ?? '') !== '') {
        $entered['username'] = (string) $data['username'];
    }

    foreach (array_keys((array) ($data['questions'] ?? array())) as $name) {
        $answer = ($name === 'legal_kvkk') ? !empty($data['opts']['kvkk_consent']) : ((string) ($data[$name] ?? '') === '1');
        $entered[$name] = $answer ? '1' : '';
    }

    if (isset($entered['opt_in_sms'])) {
        $number = $data['opts']['contact_fields']['mobile_phone'] ?? '';
        $entered['mobile_phone'] = is_scalar($number) ? trim((string) $number) : '';
    }

    return $entered;
}

/**
 * The fields of the link's page: what was entered, to be corrected, and the
 * password.
 *
 * @param array  $row
 * @param object $form
 * @param bool   $ask_username the username made from the address is taken
 * @return string HTML
 */
function pg_sign_up_fields_html(array $row, $form, $ask_username)
{
    $entered = pg_sign_up_entered($row);
    $html = '';
    $fields = array(
        'first_name' => array(lang('First Name'), 'given-name', '50', 'text'),
        'last_name'  => array(lang('Last Name'), 'family-name', '50', 'text'),
    );

    if ($ask_username || isset($entered['username'])) {
        $fields['username'] = array(lang('Username'), 'username', '100', 'text');
    }

    // Beside the question it is for.
    if (isset($entered['mobile_phone'])) {
        $fields['mobile_phone'] = array(lang('Mobile Phone'), 'tel', '50', 'tel');
    }

    foreach ($fields as $name => $field) {
        $html .= pg_secure_field_row(h($field[0]) . (($name === 'mobile_phone') ? '' : pg_secure_required_mark()), $name, $form->field(array(
            'type'         => $field[3],
            'id'           => $name,
            'name'         => $name,
            'maxlength'    => $field[2],
            'class'        => 'pg-input',
            'required'     => ($name === 'mobile_phone') ? '' : 'true',
            'autocomplete' => $field[1],
            'spellcheck'   => 'false')));
    }

    foreach ((array) ($row['data']['questions'] ?? array()) as $name => $question) {
        $html .= pg_secure_check_row($name, $form->field(array(
            'type'  => 'checkbox',
            'id'    => $name,
            'name'  => $name,
            'value' => '1',
            'class' => 'pg-checkbox')), nl2br(h($question), false));
    }

    return $html . pg_link_request_password_rows($form, false);
}

/**
 * Checks what stands on the link's page at the button. Marks the form.
 *
 * @param array  $row
 * @param object $form
 * @param bool   $ask_username pg_sign_up_fields_html()'s
 * @return bool
 */
function pg_sign_up_fields_ok(array $row, $form, $ask_username)
{
    $entered = pg_sign_up_entered($row);

    pg_liveform_single_values($form, array('first_name', 'last_name', 'username', 'mobile_phone', 'opt_in', 'opt_in_sms', 'legal_kvkk'));
    $form->validate_required_field('first_name', lang('First Name is required.'));
    $form->validate_required_field('last_name', lang('Last Name is required.'));
    pg_member_text_lengths($form, array('first_name' => 'first_name', 'last_name' => 'last_name', 'username' => 'username'));

    if ($ask_username || isset($entered['username'])) {
        $form->validate_required_field('username', lang('Username is required.'));

        if (!$form->check_field_error('username')) {
            pg_member_username_free($form);
        }
    } else {
        // One the page did not ask for is not read.
        $form->assign_field_value('username', '');
    }

    if (isset($entered['mobile_phone']) && pg_name_too_long($form->get_field_value('mobile_phone'), 50)) {
        $form->mark_error('mobile_phone', lang(array('string' => '{var:1} can be at most {var:2} characters long.', 'vars' => array(lang('Mobile Phone'), 50))));
    }

    // Last: it answers for every mark on the form.
    return pg_link_request_password_ok($form, false);
}

/**
 * What the page holds at the button, compared with what was entered.
 *
 * @param array  $row
 * @param object $form
 * @return array stands (field => value), changed (names of the fields)
 */
function pg_sign_up_stands(array $row, $form)
{
    $entered = pg_sign_up_entered($row);
    $stands = array();

    foreach ($entered as $name => $value) {
        $now = trim((string) $form->get_field_value($name));
        $stands[$name] = isset($row['data']['questions'][$name]) ? (($now === '1') ? '1' : '') : $now;
    }

    return array('stands' => $stands, 'changed' => array_keys(array_diff_assoc($stands, $entered)));
}

/**
 * The confirmation: opens the account with everything the sign-up form does
 * and signs in. What stands on the page at the button counts. The caller has
 * checked the link and the fields.
 *
 * @param array  $row   pg_email_confirmation_by_token()
 * @param string $token
 * @param object $form  pg_sign_up_fields_html()'s fields
 * @return array pg_member_register()'s answer
 */
function pg_sign_up_confirm(array $row, $token, $form)
{
    $data = $row['data'];
    $email = pg_email_address_matches($data['address'] ?? '', $row['email']) ? (string) $data['address'] : (string) $row['email'];

    if (pg_link_request_address_known($email) || pg_email_blocked($email) || !pg_link_request_claim('email_confirmations', $row['id'], $token)) {
        return array('ok' => false, 'user_id' => 0, 'contact_id' => 0);
    }

    $entered = pg_sign_up_entered($row);
    $page = pg_sign_up_stands($row, $form);
    $stands = $page['stands'];
    $opts = is_array($data['opts'] ?? null) ? $data['opts'] : array();

    // The page does not show the other fields the form filled. They are of
    // the person who entered them, so another name or number leaves them out.
    if (array_intersect($page['changed'], array('first_name', 'last_name', 'mobile_phone'))) {
        $opts['contact_fields'] = array();
    }

    if (isset($stands['mobile_phone'])) {
        $opts['contact_fields']['mobile_phone'] = $stands['mobile_phone'];
    }

    $opts['kvkk_consent'] = (($stands['legal_kvkk'] ?? '') === '1');

    // A yes to SMS was given for the number entered with it, for no other.
    $before = array(
        'email:marketing' => (($entered['opt_in'] ?? '') === '1'),
        'sms:marketing'   => (($entered['opt_in_sms'] ?? '') === '1') && !in_array('mobile_phone', $page['changed'], true),
        'contract:kvkk'   => (($entered['legal_kvkk'] ?? '') === '1'),
    );

    $registered = pg_member_register_write($form, array(
        'email_proven'    => true,
        'answered_at'     => (int) ($data['answered_at'] ?? $row['created_at']),
        'answered_before' => $before,
        'changed_at_link' => (count($page['changed']) > 0),
    ) + $opts, $email);

    pg_link_request_forget('email_confirmations', $row['id']);

    if (!empty($data['app']) && $registered['ok']) {
        log_activity(pg_log_lang(array(
            'string' => 'customer account opened through an application ({var:1})',
            'vars'   => array((string) $data['app']))), $_SESSION['sessionusername'] ?? '');
    }

    return $registered;
}

/**
 * "This was not me": ends the request.
 *
 * @param array  $row
 * @param string $token
 * @return bool
 */
function pg_sign_up_refuse(array $row, $token)
{
    if (!pg_link_request_claim('email_confirmations', $row['id'], $token)) {
        return false;
    }

    pg_link_request_forget('email_confirmations', $row['id']);
    log_activity(pg_log_lang('a sign-up was ended from its e-mail'), 'UNKNOWN');

    return true;
}

/**
 * Writes the answers that stood on the link's page at the button. The link
 * proved the address: its owner's answer goes to every contact of the address
 * (pg_email_contacts_where()), over an earlier refusal too, a yes lifts a
 * block a bounce or a complaint left on it, and nothing waits for a later
 * proof.
 *
 * @param object $form
 * @param array  $opts   pg_member_register_write()'s
 * @param string $opt_in '1' or '0', the e-mail answer
 * @param array  $person pg_consent_log_answers()'s
 * @return void
 */
function pg_sign_up_answers($form, array $opts, $opt_in, array $person)
{
    $answers = pg_member_consent_answers($form, $opts, $opt_in, $person['contact_id']);

    if (isset($answers['email:marketing'])) {
        require_once(PG_FUNCTIONS_DIR . '/includes/fn/email_preference_lists.php');
        pg_email_opt_in_write(pg_email_contacts_where($person['contact_id'], $person['email'], true), $answers['email:marketing']);
    }

    if (!empty($opts['kvkk_consent'])) {
        $answers['contract:kvkk'] = true;
    }

    pg_sign_up_consents($person, $answers, $opts['answered_before'], $opts['answered_at']);

    if (!empty($answers['email:marketing'])) {
        pg_mail_bounce_clear($person['email']);
    }
}

/**
 * Records those answers. A yes left standing waits for confirmation from the
 * day it was entered and is given on the day of the link; a no left standing
 * counts from its own day. An answer changed there, and a no that stands
 * against a yes given since, is of the link's day and has the page as its
 * source. The first request's address and browser are not kept.
 *
 * @param array $person      pg_consent_log_answers()'s
 * @param array $answers     "channel:purpose" => bool, at the button
 * @param array $before      the same, as entered on the form
 * @param int   $answered_at when the form was sent
 * @return void
 */
function pg_sign_up_consents(array $person, array $answers, array $before, $answered_at)
{
    // The account was not there yet, so no row of that day names it: a no of
    // an account waits for the proof (pg_email_answers_kept()), which this
    // one had.
    $then = array('created_at' => (int) $answered_at, 'ip' => '', 'user_agent' => '', 'user_id' => 0);
    $origin = function ($source) {
        return pg_consent_answer_origin($source, $_SESSION['software'] ?? null);
    };
    $current = pg_consent_log_current(pg_consent_log_rows($person));

    foreach (pg_consent_log_changes($current, $answers) as $change) {
        $key = $change['channel'] . ':' . $change['purpose'];
        $yes = ($change['status'] === 'granted');

        if (($yes !== !empty($before[$key])) || (!$yes && ((int) ($current[$key]['created_at'] ?? 0) > (int) $answered_at))) {
            pg_consent_log_record($change + $origin('signup_link') + $person);
        } elseif ($yes) {
            pg_consent_log_record(array('status' => 'pending', 'announce' => false, 'source' => 'signup') + $change + $then + $person);
            pg_consent_log_record($change + $origin('signup') + $person);
        } else {
            pg_consent_log_record($change + array('source' => 'signup') + $then + $person);
        }
    }
}

/**
 * Where a visitor goes once the account is open, and the welcome e-mail,
 * when the registration widget names a page for it: the designed page's next
 * page, else that page with the notice its Messages block prints, else the
 * registration confirmation screen.
 *
 * @param array  $registered pg_member_register()'s answer
 * @param object $form       the 'register' liveform, for the notice
 * @param array  $page       send_to, return_to, widget_id
 * @return string root-relative address
 */
function pg_sign_up_done(array $registered, $form, array $page)
{
    $send_to = $page['send_to'] ?? '';
    $return_to = (string) ($page['return_to'] ?? '');
    $widget_id = $page['widget_id'] ?? 0;

    pg_widget_load('account');
    pg_account_email_send_welcome($registered['user_id'], 'registration', ($return_to !== '') ? (int) $widget_id : 0);

    if ($return_to === '') {
        return PATH . SOFTWARE_DIRECTORY . '/registration_confirmation.php' . (($send_to != '') ? '?send_to=' . urlencode($send_to) : '');
    }

    // A page that refused the visitor is followed only when the new account
    // may open it.
    require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_mail_button.php');
    $done_url = pg_safe_redirect_path(pg_sign_in_landing($send_to, $registered['user_id']), '/__none__');

    if ($done_url !== '/__none__') {
        return $done_url;
    }

    $form->add_notice(pg_member_confirmation_notice(
        pg_member_widget_cfg($widget_id, 'registration'),
        lang('Thank you for registering. You are now signed in.')));

    return $return_to;
}
