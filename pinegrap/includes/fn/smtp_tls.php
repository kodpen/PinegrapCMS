<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * TLS of the SMTP connections email() opens (includes/fn/mail.php): the
 * certificate store every route verifies against, and the repair of a
 * server whose certificate fails on one port while the same host's other
 * secure port verifies (587 with STARTTLS, 465 with implicit TLS).
 *
 * The probe that reads why a certificate failed sends no sign-in and no
 * message; the sibling port is used only when it verifies in full.
 * Verification is never switched off for anything that signs in or sends.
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
 * The stream context options of a verified SMTP connection.
 *
 * @param string $cafile pg_ca_bundle_effective(): a file, or '' for the server's own store
 * @return array PHPMailer's SMTPOptions
 */
function pg_smtp_tls_options($cafile)
{
    $ssl = array(
        'verify_peer'       => true,
        'verify_peer_name'  => true,
        'allow_self_signed' => false,
    );

    if ((string) $cafile !== '') {
        $ssl['cafile'] = (string) $cafile;
    }

    return array('ssl' => $ssl);
}

/**
 * The encryption a port is spoken with: 465 is implicit TLS, every other
 * port STARTTLS.
 *
 * @param int $port
 * @return string 'ssl' | 'tls' (PHPMailer's SMTPSecure values)
 */
function pg_smtp_tls_secure_of($port)
{
    return ((int) $port === 465) ? 'ssl' : 'tls';
}

/**
 * How long a send waits for the SMTP server: 15 seconds for the connection
 * and, in a request somebody waits for, 60 for each answer (PHPMailer
 * doubles it for the answer to the message itself). PHPMailer's own five
 * minutes for each outlast the web server, so a mail server that was down
 * showed an error page to a visitor whose form or sign-up was saved, who
 * then sent it again. A background job keeps the five minutes for an
 * answer: a message accepted after the wait would be sent once more.
 *
 * @param object $mail       PHPMailer; a shorter Timeout already set stays
 * @param bool   $background pg_cron_is_background_run()
 * @return void
 */
function pg_smtp_tls_waits($mail, $background)
{
    $mail->Timeout = min(15, (int) $mail->Timeout);

    if (!$background) {
        $smtp = $mail->getSMTPInstance();
        $smtp->Timelimit = min(60, (int) $smtp->Timelimit);
    }
}

/**
 * Opens the connection of a message a job can send later: ten seconds for
 * the connection and for each answer up to the sign-in, then the waits
 * pg_smtp_tls_waits() set. A server that takes the connection and never
 * greets held the visitor for the whole minute; nothing was handed over by
 * then, so giving up early sends nothing twice.
 *
 * @param object $mail PHPMailer, its message built
 * @return void
 * @throws \PHPMailer\PHPMailer\Exception when the server did not answer in time
 */
function pg_smtp_tls_connect_short($mail)
{
    if ($mail->Mailer !== 'smtp') {
        return;
    }

    $smtp = $mail->getSMTPInstance();
    $limit = $smtp->Timelimit;
    $smtp->Timelimit = min(10, (int) $limit);
    $mail->Timeout = min(10, (int) $mail->Timeout);

    try {
        if (!$mail->smtpConnect($mail->SMTPOptions)) {
            $texts = $mail->getTranslations();

            throw new \PHPMailer\PHPMailer\Exception(isset($texts['smtp_connect_failed']) ? $texts['smtp_connect_failed'] : 'SMTP connect() failed.');
        }
    } finally {
        $smtp->Timelimit = $limit;
    }
}

/**
 * Readies a PHPMailer set to an SMTP server: its connection verifies
 * against $cafile, and port 465 speaks TLS before the greeting. Without
 * that PHPMailer speaks plain text into a TLS socket and times out; 587 and
 * 25 are upgraded with STARTTLS whenever the server offers it. It also
 * bounds the waits (pg_smtp_tls_waits()).
 *
 * @param object $mail   PHPMailer
 * @param string $cafile
 * @return void
 */
function pg_smtp_tls_prepare($mail, $cafile)
{
    $mail->SMTPOptions = pg_smtp_tls_options($cafile);

    if ((int) $mail->Port === 465) {
        $mail->SMTPSecure = 'ssl';
    }

    pg_smtp_tls_waits($mail, function_exists('pg_cron_is_background_run') && pg_cron_is_background_run());
}

/**
 * The same host's other secure port, tried when a port's certificate
 * failed.
 *
 * @param int $port the port that failed
 * @return array|null port, secure; null when the port has no sibling
 */
function pg_smtp_tls_sibling($port)
{
    $port = (int) $port;

    if (($port === 587) || ($port === 25)) {
        return array('port' => 465, 'secure' => 'ssl');
    }

    if ($port === 465) {
        return array('port' => 587, 'secure' => 'tls');
    }

    return null;
}

/**
 * Whether a host setting is one plain name the repair may probe: not a
 * list ("a;b"), no "tls://" prefix and no ":port" of its own, which
 * PHPMailer would read otherwise.
 *
 * @param string $host
 * @return bool
 */
function pg_smtp_tls_plain_host($host)
{
    return (bool) preg_match('/^[A-Za-z0-9](?:[A-Za-z0-9.-]{0,251}[A-Za-z0-9])?$/', trim((string) $host));
}

/**
 * Whether a failed send's error may be a TLS failure worth a probe. The
 * probe itself decides; this keeps a wrong password or a full mailbox from
 * opening another connection. Over implicit TLS PHPMailer says only that
 * it could not connect, so a connect failure there counts too.
 *
 * @param string $error        PHPMailer's ErrorInfo
 * @param string $secure       'ssl' | 'tls'
 * @param string $connect_text PHPMailer's "could not connect" message, in the language it speaks
 * @return bool
 */
function pg_smtp_tls_failure_suspected($error, $secure = 'tls', $connect_text = '')
{
    $error = (string) $error;

    if (preg_match('/certificate|ssl|tls/i', $error)) {
        return true;
    }

    return ($secure === 'ssl') && (trim((string) $connect_text) !== '') && (strpos($error, trim((string) $connect_text)) !== false);
}

/**
 * Whether a failed send's error says the connection itself failed: the port
 * could not be reached, timed out, refused, or did not speak its TLS mode
 * (PHPMailer then says only that it could not connect). A refused sign-in,
 * sender, recipient or message is the server answering: never a port
 * failure, whatever else the error holds.
 *
 * @param string $error PHPMailer's ErrorInfo
 * @param array  $texts PHPMailer's translations (getTranslations()), in the language it speaks
 * @return bool
 */
function pg_smtp_tls_port_failure($error, $texts = array())
{
    $error = (string) $error;

    if (trim($error) === '') {
        return false;
    }

    $english = array(
        'authenticate'        => 'SMTP Error: Could not authenticate.',
        'recipients_failed'   => 'SMTP Error: The following recipients failed:',
        'data_not_accepted'   => 'SMTP Error: data not accepted.',
        'from_failed'         => 'The following From address failed:',
        'connect_host'        => 'SMTP Error: Could not connect to SMTP host.',
        'smtp_connect_failed' => 'SMTP connect() failed.',
    );

    $contains = function ($key) use ($error, $texts, $english) {
        foreach (array(isset($texts[$key]) ? (string) $texts[$key] : '', $english[$key]) as $text) {
            if ((trim($text) !== '') && (stripos($error, trim($text)) !== false)) {
                return true;
            }
        }

        return false;
    };

    foreach (array('authenticate', 'recipients_failed', 'data_not_accepted', 'from_failed') as $key) {
        if ($contains($key)) {
            return false;
        }
    }

    if ($contains('connect_host') || $contains('smtp_connect_failed')) {
        return true;
    }

    return (bool) preg_match('/timed? ?out|connection refused|failed to connect|unable to connect|network is unreachable|no route to host|connection reset/i', $error);
}

/**
 * The names a certificate is issued for: its subjectAltName DNS and IP
 * entries, or the subject's common name when it has none.
 *
 * @param array $cert openssl_x509_parse()
 * @return string[] lower case
 */
function pg_smtp_tls_cert_names($cert)
{
    $names = array();
    $alt = isset($cert['extensions']['subjectAltName']) ? (string) $cert['extensions']['subjectAltName'] : '';

    foreach (explode(',', $alt) as $entry) {
        if (preg_match('/^\s*(?:DNS|IP Address):\s*(\S+)\s*$/i', $entry, $match)) {
            $names[] = strtolower($match[1]);
        }
    }

    if (!$names && isset($cert['subject']['CN'])) {
        foreach ((array) $cert['subject']['CN'] as $name) {
            $names[] = strtolower(trim((string) $name));
        }
    }

    return array_values(array_unique(array_filter($names, 'strlen')));
}

/**
 * Whether a certificate name covers a host: the same name, or a wildcard
 * standing for exactly the host's first label.
 *
 * @param string $host
 * @param string $name
 * @return bool
 */
function pg_smtp_tls_name_covers($host, $name)
{
    $host = strtolower(rtrim(trim((string) $host), '.'));
    $name = strtolower(rtrim(trim((string) $name), '.'));

    if (($host === '') || ($name === '')) {
        return false;
    }

    if ($host === $name) {
        return true;
    }

    if ((substr($name, 0, 2) !== '*.') || filter_var($host, FILTER_VALIDATE_IP)) {
        return false;
    }

    $dot = strpos($host, '.');

    return ($dot !== false) && ($dot > 0) && (substr($host, $dot) === substr($name, 1));
}

/**
 * Why a certificate did not verify for a host, from the certificate the
 * probe read and whether a verified handshake succeeded.
 *
 * @param array|null $cert     openssl_x509_parse() of the peer certificate; null when none was read
 * @param string     $host
 * @param bool       $verified a handshake with full verification succeeded
 * @param int        $now
 * @return array state (fine | expired | not_yet | name | issuer | unknown), expired_on (Y-m-d, '' when not expired),
 *               valid_from (Y-m-d when its validity has not begun, else ''),
 *               names (the certificate's names when none covers the host, else [])
 */
function pg_smtp_tls_reason($cert, $host, $verified, $now)
{
    $reason = array('state' => 'fine', 'expired_on' => '', 'valid_from' => '', 'names' => array());

    if ($verified) {
        return $reason;
    }

    if (!is_array($cert) || !$cert) {
        $reason['state'] = 'unknown';

        return $reason;
    }

    if (isset($cert['validTo_time_t']) && ((int) $cert['validTo_time_t'] > 0) && ((int) $cert['validTo_time_t'] < (int) $now)) {
        $reason['expired_on'] = gmdate('Y-m-d', (int) $cert['validTo_time_t']);
    }

    // Not valid yet: a fresh certificate seen by a server whose clock is
    // behind fails as surely as an expired one.
    if (isset($cert['validFrom_time_t']) && ((int) $cert['validFrom_time_t'] > (int) $now)) {
        $reason['valid_from'] = gmdate('Y-m-d', (int) $cert['validFrom_time_t']);
    }

    $names = pg_smtp_tls_cert_names($cert);
    $covered = false;

    foreach ($names as $name) {
        if (pg_smtp_tls_name_covers($host, $name)) {
            $covered = true;
            break;
        }
    }

    if (!$covered) {
        $reason['names'] = $names;
    }

    if ($reason['expired_on'] !== '') {
        $reason['state'] = 'expired';
    } elseif ($reason['valid_from'] !== '') {
        $reason['state'] = 'not_yet';
    } elseif (!$covered) {
        $reason['state'] = 'name';
    } else {
        $reason['state'] = 'issuer';
    }

    return $reason;
}

/**
 * What is wrong with a certificate, as a clause.
 *
 * @param array  $reason pg_smtp_tls_reason()
 * @param string $host
 * @return string
 */
function pg_smtp_tls_reason_text($reason, $host)
{
    $names = implode(', ', array_slice((array) $reason['names'], 0, 5));

    if (($reason['state'] === 'expired') && $reason['names']) {
        return lang(array('string' => 'its certificate expired on {var:1} and is issued for {var:2}, not {var:3}', 'vars' => array($reason['expired_on'], ($names !== '') ? $names : '?', $host)));
    }

    if ($reason['state'] === 'expired') {
        return lang(array('string' => 'its certificate expired on {var:1}', 'vars' => array($reason['expired_on'])));
    }

    if ($reason['state'] === 'not_yet') {
        return lang(array('string' => 'its certificate is not valid before {var:1}', 'vars' => array($reason['valid_from'])));
    }

    if ($reason['state'] === 'name') {
        return lang(array('string' => 'its certificate is issued for {var:1}, not {var:2}', 'vars' => array(($names !== '') ? $names : '?', $host)));
    }

    if ($reason['state'] === 'issuer') {
        return lang('its certificate is signed by an issuer this server does not know');
    }

    return lang('its certificate could not be verified');
}

/**
 * The sentence for a repair: which port failed and why, and that the site
 * now sends through the other.
 *
 * @param string $host
 * @param int    $failed_port
 * @param array  $reason pg_smtp_tls_reason()
 * @param int    $new_port
 * @return string
 */
function pg_smtp_tls_repaired_sentence($host, $failed_port, $reason, $new_port)
{
    return lang(array('string' => 'Port {var:1} of {var:2} failed: {var:3}. Port {var:4} verified, so the site now sends through port {var:4}.',
        'vars' => array((int) $failed_port, $host, pg_smtp_tls_reason_text($reason, $host), (int) $new_port)));
}

/**
 * The sentence for a send that no port could carry securely: what is wrong
 * with the certificate and what to do.
 *
 * @param string   $host
 * @param int      $port
 * @param array    $reason       pg_smtp_tls_reason()
 * @param int|null $sibling_port    the other port tried, null when none was
 * @param bool     $sibling_reached the other port answered up to its handshake; a host that
 *                                  blocks it outbound never showed its certificate
 * @param bool     $sibling_connected the other port took the connection, though it offered no
 *                                    TLS handshake (no STARTTLS, or no SMTP greeting)
 * @return string
 */
function pg_smtp_tls_failed_sentence($host, $port, $reason, $sibling_port, $sibling_reached = true, $sibling_connected = false)
{
    $sentence = lang(array('string' => 'The mail server {var:1} cannot be reached securely on port {var:2}: {var:3}.',
        'vars' => array($host, (int) $port, pg_smtp_tls_reason_text($reason, $host))));

    if (($sibling_port !== null) && $sibling_reached) {
        $sentence .= ' ' . lang(array('string' => 'Port {var:1} did not verify either.', 'vars' => array((int) $sibling_port)));
    } elseif (($sibling_port !== null) && $sibling_connected) {
        $sentence .= ' ' . lang(array('string' => 'Port {var:1} answered but offers no secure connection.', 'vars' => array((int) $sibling_port)));
    } elseif ($sibling_port !== null) {
        $sentence .= ' ' . lang(array('string' => 'Port {var:1} could not be reached from this server.', 'vars' => array((int) $sibling_port)));
    }

    if ($reason['state'] === 'not_yet') {
        return $sentence . ' ' . lang('Check the date and time of this server; if they are right, ask the mail provider when the certificate starts to be valid.');
    }

    if ($reason['state'] === 'issuer') {
        return $sentence . ' ' . lang('Update the CA bundle in System Status, or ask the mail provider for a certificate from a known issuer.');
    }

    if ($reason['state'] === 'name') {
        return $sentence . ' ' . lang('Enter the host name the certificate is issued for, or ask the mail provider for a certificate for this name.');
    }

    return $sentence . ' ' . lang('Ask the mail provider to renew the server\'s certificate.');
}

/**
 * The sentence told when a port that did not answer was replaced by the
 * same host's other secure port.
 *
 * @param string $host
 * @param int    $failed_port
 * @param int    $new_port
 * @return string
 */
function pg_smtp_tls_unanswered_repaired_sentence($host, $failed_port, $new_port)
{
    return lang(array('string' => 'Port {var:1} of {var:2} did not answer. Port {var:3} verified, so the site now sends through port {var:3}.',
        'vars' => array((int) $failed_port, $host, (int) $new_port)));
}

/**
 * The sentence for a send whose port did not answer and whose sibling port
 * did not verify either: both were tried.
 *
 * @param string $host
 * @param int    $port
 * @param int    $sibling_port
 * @param bool   $sibling_reached the sibling answered up to its handshake, which then failed
 * @return string
 */
function pg_smtp_tls_unanswered_sentence($host, $port, $sibling_port, $sibling_reached = false)
{
    if ($sibling_reached) {
        return lang(array('string' => 'The mail server {var:1} did not answer on port {var:2}.', 'vars' => array($host, (int) $port)))
            . ' ' . lang(array('string' => 'Port {var:1} answered, but its connection could not be verified.', 'vars' => array((int) $sibling_port)));
    }

    return lang(array('string' => 'The mail server {var:1} did not answer on port {var:2} or on port {var:3}.', 'vars' => array($host, (int) $port, (int) $sibling_port)))
        . ' ' . lang('Outgoing mail ports may be closed on this server; ask the hosting provider to open them.');
}

/**
 * Printable text of a mail error. A labelled part that arrived as raw bytes
 * (PHPMailer's "SMTP Detail:" over the TLS bytes of a failed handshake:
 * not UTF-8, or with control characters) goes with its label; elsewhere
 * invalid UTF-8 and control characters are dropped and white space folded.
 *
 * @param string   $text
 * @param string[] $labels the labels PHPMailer puts before parts of the error
 * @return string
 */
function pg_mail_error_printable($text, $labels = array())
{
    $text = (string) $text;
    $labels = array_values(array_filter(array_map(function ($label) {
        return trim((string) $label);
    }, (array) $labels), 'strlen'));

    $raw = function ($part) {
        return !preg_match('//u', $part) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]|\xC2[\x80-\x9F]|\xEF\xBF\xBD/', $part);
    };

    if ($labels) {
        $quoted = implode('|', array_map(function ($label) {
            return preg_quote($label, '/');
        }, $labels));

        $parts = preg_split('/(' . $quoted . ')/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $text = (string) array_shift($parts);

        for ($i = 0; $i + 1 < count($parts); $i += 2) {
            if (!$raw($parts[$i + 1]) && (trim($parts[$i + 1]) !== '')) {
                $text .= $parts[$i] . $parts[$i + 1];
            }
        }
    }

    $valid = '[\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]'
        . '|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2}';

    $text = (string) preg_replace('/(' . $valid . ')|./s', '$1', $text);
    $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]|\xC2[\x80-\x9F]|\xEF\xBF\xBD/', '', $text);

    return trim((string) preg_replace('/\s+/', ' ', $text));
}

/**
 * The repair this request made, for the test screen's sentence.
 *
 * @param string|null $set
 * @return string
 */
function pg_smtp_tls_last_repair($set = null)
{
    static $sentence = '';

    if ($set !== null) {
        $sentence = (string) $set;
    }

    return $sentence;
}

/**
 * Reads one line of an SMTP reply. The text after the code is optional
 * (RFC 5321 4.2), so "220" alone ends a reply as "220 Ready" does; only a
 * hyphen after the code continues it.
 *
 * @param string|false $line fgets() of the reply
 * @return string|null the code when the line ends the reply, '' when it
 *                     continues, null when it is no reply line
 */
function pg_smtp_tls_reply_end($line)
{
    if (!is_string($line) || !preg_match('/^(\d{3})([ -]|\r?\n?$)/', $line, $match)) {
        return null;
    }

    return ($match[2] === '-') ? '' : $match[1];
}

/**
 * One TLS handshake with an SMTP server, nothing signed in or sent: for
 * implicit TLS the handshake right after connecting; for STARTTLS the
 * greeting, EHLO and STARTTLS, then the handshake. The connection is closed
 * at once.
 *
 * @param string $host
 * @param int    $port
 * @param string $secure 'ssl' | 'tls'
 * @param array  $ssl    stream context ssl options
 * @param int    $timeout seconds
 * @return array connected (the TCP connection opened), reached (the server answered up to the
 *               handshake), ok (the handshake succeeded), cert (openssl_x509_parse() of the peer
 *               certificate, when captured)
 */
function pg_smtp_tls_handshake($host, $port, $secure, $ssl, $timeout)
{
    $result = array('connected' => false, 'reached' => false, 'ok' => false, 'cert' => null);

    if (!function_exists('stream_socket_client') || !function_exists('stream_socket_enable_crypto')) {
        return $result;
    }

    $ssl['peer_name'] = $host;
    $context = stream_context_create(array('ssl' => $ssl));
    $errno = 0;
    $errstr = '';
    $socket = @stream_socket_client('tcp://' . $host . ':' . (int) $port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $context);

    if (!$socket) {
        return $result;
    }

    $result['connected'] = true;
    stream_set_timeout($socket, $timeout);

    $reply = function () use ($socket) {
        $text = '';

        for ($i = 0; $i < 50; $i++) {
            $line = fgets($socket, 1024);
            $code = pg_smtp_tls_reply_end($line);

            if ($code === null) {
                return array('code' => '', 'text' => '');
            }

            $text .= $line;

            if ($code !== '') {
                return array('code' => $code, 'text' => $text);
            }
        }

        return array('code' => '', 'text' => '');
    };

    if ($secure !== 'ssl') {
        $greeting = $reply();

        if ($greeting['code'] !== '220') {
            fclose($socket);

            return $result;
        }

        fwrite($socket, "EHLO " . (function_exists('pg_mail_hostname') && (pg_mail_hostname() !== '') ? pg_mail_hostname() : 'localhost') . "\r\n");
        $ehlo = $reply();

        if (($ehlo['code'] !== '250') || (stripos($ehlo['text'], 'STARTTLS') === false)) {
            fclose($socket);

            return $result;
        }

        fwrite($socket, "STARTTLS\r\n");

        if ($reply()['code'] !== '220') {
            fclose($socket);

            return $result;
        }
    }

    $result['reached'] = true;

    $method = STREAM_CRYPTO_METHOD_TLS_CLIENT;

    if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
        $method |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
    }

    if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
        $method |= constant('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT');
    }

    $result['ok'] = (@stream_socket_enable_crypto($socket, true, $method) === true);

    if ($result['ok'] && !empty($ssl['capture_peer_cert']) && function_exists('openssl_x509_parse')) {
        $options = stream_context_get_options($socket);

        if (isset($options['ssl']['peer_certificate'])) {
            $parsed = @openssl_x509_parse($options['ssl']['peer_certificate']);
            $result['cert'] = is_array($parsed) ? $parsed : null;
        }
    }

    fclose($socket);

    return $result;
}

/**
 * Probes a port: a handshake with full verification, and when it fails one
 * without, only to read the certificate. Neither signs in or sends.
 *
 * @param string $host
 * @param int    $port
 * @param string $secure
 * @param string $cafile
 * @param int    $timeout
 * @return array connected, reached, verified, cert
 */
function pg_smtp_tls_probe($host, $port, $secure, $cafile, $timeout)
{
    $options = pg_smtp_tls_options($cafile);
    $verified = pg_smtp_tls_handshake($host, $port, $secure, $options['ssl'], $timeout);

    if ($verified['ok'] || !$verified['reached']) {
        return array('connected' => $verified['connected'], 'reached' => $verified['reached'], 'verified' => $verified['ok'], 'cert' => null);
    }

    // Read only: this connection is closed right after the handshake, before
    // a single byte of sign-in or message.
    $read = pg_smtp_tls_handshake($host, $port, $secure, array(
        'verify_peer'       => false,
        'verify_peer_name'  => false,
        'allow_self_signed' => true,
        'capture_peer_cert' => true,
    ), $timeout);

    return array('connected' => true, 'reached' => true, 'verified' => false, 'cert' => $read['cert']);
}

/**
 * The config.php port defines a repair wrote in this request: the request's
 * constants still hold the old port, and a screen drawn after the test shows
 * the new one.
 *
 * @param string   $key  SYSTEM_SMTP_PORT | CAMPAIGN_SMTP_PORT
 * @param int|null $port the port written
 * @return int|null
 */
function pg_smtp_tls_stored_port($key, $port = null)
{
    static $written = array();

    if ($port !== null) {
        $written[(string) $key] = (int) $port;
    }

    return isset($written[(string) $key]) ? $written[(string) $key] : null;
}

/**
 * The port a message to a host and port is sent through in this request:
 * the sibling a repair moved that host and port to, else the port itself.
 * A batch (the campaign job, the mail queue) reads the settings once, so
 * without it every message failed on the old port and was repaired again:
 * a failed connection, three handshakes, a config.php write and a Site Log
 * line each.
 *
 * @param string   $host
 * @param int      $port
 * @param int|null $moved_to the port a repair moved $host:$port to
 * @return int
 */
function pg_smtp_tls_moved_port($host, $port, $moved_to = null)
{
    static $moved = array();

    $key = strtolower(trim((string) $host)) . ':' . (int) $port;

    if ($moved_to !== null) {
        $moved[$key] = (int) $moved_to;
    }

    return isset($moved[$key]) ? $moved[$key] : (int) $port;
}

/**
 * Stores the port a route now sends through, only while the route still
 * names the same host and the port that failed.
 *
 * @param string $route  system | campaign | mailbox
 * @param int    $box_id the Workspace mailbox (route mailbox)
 * @param string $host
 * @param int    $from_port
 * @param int    $to_port
 * @return bool
 */
function pg_smtp_tls_store_port($route, $box_id, $host, $from_port, $to_port)
{
    if (($route === 'system') || ($route === 'campaign')) {
        $prefix = ($route === 'system') ? 'SYSTEM' : 'CAMPAIGN';
        $stored_host = defined($prefix . '_SMTP_HOSTNAME') ? (string) constant($prefix . '_SMTP_HOSTNAME') : '';
        $stored_port = defined($prefix . '_SMTP_PORT') ? trim((string) constant($prefix . '_SMTP_PORT')) : '';

        if ((strcasecmp(trim($stored_host), $host) !== 0) || ((($stored_port === '') ? 587 : (int) $stored_port) !== (int) $from_port)) {
            return false;
        }

        $content = is_readable(CONFIG_FILE_PATH) ? (string) @file_get_contents(CONFIG_FILE_PATH) : '';

        if (trim($content) === '') {
            return false;
        }

        $content = update_config_define($content, $prefix . '_SMTP_PORT', (string) (int) $to_port, 'string');

        if ((trim($content) === '') || !pg_write_config_file($content)) {
            return false;
        }

        pg_smtp_tls_stored_port($prefix . '_SMTP_PORT', $to_port);

        return true;
    }

    if (($route === 'mailbox') && ((int) $box_id > 0)) {
        $result = db_q("SELECT settings FROM ws_mail_boxes WHERE id = ? LIMIT 1", array((int) $box_id));
        $row = $result ? mysqli_fetch_assoc($result) : null;
        $settings = is_array($row) ? json_decode((string) $row['settings'], true) : null;

        if (!is_array($settings) || (strcasecmp(trim((string) ($settings['smtp_host'] ?? '')), $host) !== 0)
            || ((int) ($settings['smtp_port'] ?? 587) !== (int) $from_port)) {
            return false;
        }

        $settings['smtp_port'] = (int) $to_port;

        return (bool) db_q("UPDATE ws_mail_boxes SET settings = ?, updated_at = ? WHERE id = ?", array(json_encode($settings), time(), (int) $box_id));
    }

    return false;
}

/**
 * Points PHPMailer at the sibling port that verified, stores the port for
 * the route and tells it in the Site Log and on the test screen.
 *
 * @param object $mail
 * @param string $route
 * @param int    $box_id
 * @param string $host
 * @param int    $port     the port that failed
 * @param array  $sibling  pg_smtp_tls_sibling()
 * @param string $sentence
 * @return array repaired, sentence
 */
function pg_smtp_tls_move_to_sibling($mail, $route, $box_id, $host, $port, $sibling, $sentence)
{
    $mail->smtpClose();
    $mail->Port = $sibling['port'];
    $mail->SMTPSecure = $sibling['secure'];
    $mail->SMTPAutoTLS = true;

    // A port that cannot be stored (config.php not writable) is still used
    // for this message; the next send probes again.
    pg_smtp_tls_store_port($route, $box_id, $host, $port, $sibling['port']);
    pg_smtp_tls_moved_port($host, $port, $sibling['port']);
    log_activity($sentence);

    pg_smtp_tls_last_repair($sentence);

    return array('repaired' => true, 'sentence' => $sentence);
}

/**
 * After a send over SMTP failed: when the server's certificate is why, or
 * the port did not answer, readies the same host's sibling port when that
 * verifies, storing it for the route.
 *
 * @param object $mail   PHPMailer, set to the failed server
 * @param string $route  system | campaign | mailbox
 * @param int    $box_id
 * @param string $error  the failed send's error
 * @param string $cafile
 * @return array|null null when it was neither a certificate nor a port failure (the error stands);
 *                    else repaired (bool: $mail now points at the sibling), sentence
 */
function pg_smtp_tls_repair($mail, $route, $box_id, $error, $cafile)
{
    $host = trim((string) $mail->Host);
    $port = (int) $mail->Port;

    $translations = $mail->getTranslations();
    $connect_text = isset($translations['connect_host']) ? (string) $translations['connect_host'] : '';
    $port_failure = pg_smtp_tls_port_failure($error, $translations);

    if ((!$port_failure && !pg_smtp_tls_failure_suspected($error, pg_smtp_tls_secure_of($port), $connect_text)) || !pg_smtp_tls_plain_host($host)) {
        return null;
    }

    // A port that did not answer is probed with a short wait, so a host with
    // both ports closed does not hold the request for two more full timeouts.
    $short = 5;
    $timeout = max($short, min(15, (int) $mail->Timeout));
    $probe = pg_smtp_tls_probe($host, $port, pg_smtp_tls_secure_of($port), $cafile, $port_failure ? $short : $timeout);

    // It verifies now: not the certificate nor the port, the error stands.
    if ($probe['verified']) {
        return null;
    }

    $sibling = pg_smtp_tls_sibling($port);

    if (!$probe['reached']) {
        // The port did not answer, or not in its TLS mode.
        if ($sibling === null) {
            return null;
        }

        $tried = pg_smtp_tls_probe($host, $sibling['port'], $sibling['secure'], $cafile, $short);

        if ($tried['verified']) {
            return pg_smtp_tls_move_to_sibling($mail, $route, $box_id, $host, $port, $sibling,
                pg_smtp_tls_unanswered_repaired_sentence($host, $port, $sibling['port']));
        }

        return array('repaired' => false, 'sentence' => pg_smtp_tls_unanswered_sentence($host, $port, $sibling['port'], $tried['reached']));
    }

    $reason = pg_smtp_tls_reason($probe['cert'], $host, false, time());
    $tried = null;

    if ($sibling !== null) {
        $tried = pg_smtp_tls_probe($host, $sibling['port'], $sibling['secure'], $cafile, $timeout);

        if ($tried['verified']) {
            return pg_smtp_tls_move_to_sibling($mail, $route, $box_id, $host, $port, $sibling,
                pg_smtp_tls_repaired_sentence($host, $port, $reason, $sibling['port']));
        }
    }

    return array('repaired' => false, 'sentence' => pg_smtp_tls_failed_sentence($host, $port, $reason,
        ($sibling !== null) ? $sibling['port'] : null, ($tried !== null) && $tried['reached'], ($tried !== null) && $tried['connected']));
}
