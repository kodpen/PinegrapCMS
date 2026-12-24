<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

// What the last test e-mail was sent with, kept beside its result (config_text
// mail_test_last). "Accepted" speaks for the address, the way and the sign-in
// of that day: after a change of any, Send a test asks for a new one instead.
//
// Loaded by the E-mail sending tab and the test itself, with
// mail_sending_rows.php, which reads and words the result.
if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

/**
 * What a test e-mail is sent with. Pure.
 *
 * @param string $address EMAIL_ADDRESS
 * @param array  $way     pg_mail_way_now() of system e-mail
 * @param array  $login   pg_mail_test_login_read()
 * @return array address, way, short, login (as it is typed: never stored,
 *               pg_mail_test_result_with() keeps a salted hash)
 */
function pg_mail_test_sent_with($address, $way, $login = array())
{
    return array('address' => strtolower(trim((string) $address)), 'way' => (string) $way['way'], 'short' => (string) $way['short'],
        'login' => $login ? hash('sha256', (string) json_encode(array_map('base64_encode', array_map('strval', $login)))) : '');
}

/**
 * What the way of system e-mail signs in with: the connected account, the
 * sending service's fields and key, or the mail server's user and password.
 * The port is left out: the site changes it itself when a certificate only
 * verifies on the other one (includes/fn/smtp_tls.php).
 *
 * @param string $way pg_mail_way_now()'s way
 * @return array
 */
function pg_mail_test_login_read($way)
{
    if ($way === 'service') {
        $settings = pg_mail_transport_settings(pg_mail_transport());

        return array_merge(array_values($settings['values']), array($settings['secret']));
    }

    if ($way === 'server') {
        return array(
            defined('SYSTEM_SMTP_USERNAME') ? (string) SYSTEM_SMTP_USERNAME : '',
            defined('SYSTEM_SMTP_PASSWORD') ? (string) SYSTEM_SMTP_PASSWORD : '',
        );
    }

    $account = pg_mail_connection('system');

    return is_array($account) ? array((string) $account['id']) : array();
}

/**
 * pg_mail_test_sent_with() of the settings in use.
 *
 * @param array $way pg_mail_way_read('system')
 * @return array
 */
function pg_mail_test_sent_with_today($way)
{
    return pg_mail_test_sent_with(EMAIL_ADDRESS, $way, pg_mail_test_login_read($way['way']));
}

/**
 * A result with what it was sent with added, as it is stored: the sign-in
 * only as a salted hash.
 *
 * @param string $result pg_mail_test_result_encode()
 * @param array  $with   pg_mail_test_sent_with()
 * @return string JSON
 */
function pg_mail_test_result_with($result, $with)
{
    $with['login'] = ($with['login'] !== '') ? (string) password_hash($with['login'], PASSWORD_BCRYPT, array('cost' => 10)) : '';

    return (string) json_encode(array('with' => $with) + (array) json_decode($result, true));
}

/**
 * The Send a test row, for today's settings: a test sent with others is
 * neither accepted nor failed, but to be sent again. Pure.
 *
 * @param array  $fold   pg_mail_sending_fold_test() of the stored result
 * @param string $stored the stored result; one kept without what it was sent
 *                       with leaves the row as it is
 * @param array  $today  pg_mail_test_sent_with() of today's settings
 * @return array line, pill, attention, result
 */
function pg_mail_test_fold_today($fold, $stored, $today)
{
    $value = json_decode((string) $stored, true);

    if (empty($value['time']) || !is_array($value['with'] ?? null)) {
        return $fold;
    }

    $with = pg_mail_test_sent_with($value['with']['address'] ?? '', array('way' => $value['with']['way'] ?? '', 'short' => $value['with']['short'] ?? ''));

    $login = (string) ($value['with']['login'] ?? '');
    $same_login = (($login === '') && ($today['login'] === '')) || password_verify($today['login'], $login);

    if ($same_login && ($with === array_merge($today, array('login' => '')))) {
        return $fold;
    }

    $when = pg_short_time_text($value['time']);

    return array(
        'line' => lang(array('string' => 'Last test {var:1} · before the settings changed', 'vars' => array($when))),
        'pill' => array(lang('Test again'), 'pg-tone-amber'),
        'attention' => false,
        'result' => lang(array('string' => 'The last test, {var:1}, was sent from {var:2} through {var:3}. The settings have changed since: send a new one.',
            'vars' => array($when, ($with['address'] !== '') ? $with['address'] : lang('no address'), ($with['short'] !== '') ? $with['short'] : lang('nothing')))),
    );
}
