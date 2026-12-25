<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Send feedback: the account menu's Feedback row opens a window in the panel
 * (pg_vendor_feedback_dialog()) and the panel action feedback_send posts what
 * the person wrote to the Kodpen API, in the person's own request.
 *
 * The request carries Send feedback's own installation id, kept in the
 * problem report's state file (data/problem_report.json) apart from the
 * report's id and made at the first feedback. The site's address goes only when the person ticks "Include this
 * site's address". The text is kept nowhere on the site, and nothing is
 * retried by itself: on any failure the window keeps the text and the person
 * sends again. A 429's wait is kept in the state file and refuses Send until
 * it passes.
 *
 * An assistant only drafts: its card in a person's talk
 * (includes/workspace/ai_feedback.php) is sent by the person, through the
 * same action.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_FUNCTIONS_DIR')) {
    exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/problem_report_send.php');

/** Most letters the text may have. */
define('PG_VENDOR_FEEDBACK_MAX_TEXT', 2000);

/** Most bytes of the body. */
define('PG_VENDOR_FEEDBACK_MAX_BYTES', 16384);

/** Most bytes of a reply address. */
define('PG_VENDOR_FEEDBACK_MAX_EMAIL', 190);

/**
 * Whether the Feedback row and its window are drawn: never under a private
 * label, which does not name the software, and never in demo mode. Pure.
 *
 * @param bool $private_label
 * @param bool $demo
 * @return bool
 */
function pg_vendor_feedback_shown($private_label, $demo)
{
    return !$private_label && !$demo;
}

/**
 * The panel file's name the window was opened on, as the body's screen:
 * [a-z0-9_]+.php, at most 64 bytes, no query string; '' for anything else.
 * Pure.
 *
 * @param mixed $value a name or a path
 * @return string
 */
function pg_vendor_feedback_screen($value)
{
    if (!is_string($value)) {
        return '';
    }

    $slash = strrpos($value, '/');
    $name = ($slash === false) ? $value : substr($value, $slash + 1);

    return ((strlen($name) <= 64) && (preg_match('/\A[a-z0-9_]+\.php\z/', $name) === 1)) ? $name : '';
}

/**
 * The letters of a UTF-8 text. Pure.
 *
 * @param string $text
 * @return int
 */
function pg_vendor_feedback_length($text)
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($text, 'UTF-8');
    }

    return (int) preg_match_all('/./su', $text);
}

/**
 * The body as sent: one JSON object, format 1, the text, and screen,
 * version, language and reply_email only when known. Pure.
 *
 * @param mixed  $text        what the person wrote, trimmed here
 * @param string $screen      pg_vendor_feedback_screen()
 * @param string $version     pg_vendor_api_version()
 * @param string $language    the panel's language code
 * @param mixed  $reply_email the optional address, trimmed here
 * @return array error ('' or text, long, email, size), body (JSON or '')
 */
function pg_vendor_feedback_body($text, $screen, $version, $language, $reply_email)
{
    $text = is_string($text) ? trim(str_replace("\r\n", "\n", $text)) : '';
    $reply_email = is_string($reply_email) ? pg_email_address_pasted(trim($reply_email)) : '';

    if (($text === '') || (preg_match('//u', $text) !== 1)) {
        return array('error' => 'text', 'body' => '');
    }

    if (pg_vendor_feedback_length($text) > PG_VENDOR_FEEDBACK_MAX_TEXT) {
        return array('error' => 'long', 'body' => '');
    }

    if (($reply_email !== '') && ((strlen($reply_email) > PG_VENDOR_FEEDBACK_MAX_EMAIL) || (filter_var($reply_email, FILTER_VALIDATE_EMAIL) === false))) {
        return array('error' => 'email', 'body' => '');
    }

    $body = array('format' => 1, 'text' => $text);
    $fields = array(
        'screen'      => pg_vendor_feedback_screen($screen),
        'version'     => pg_vendor_api_version_value($version),
        'language'    => (is_string($language) && (preg_match('/\A[a-z]{2}(-[A-Za-z]{2})?\z/', $language) === 1)) ? $language : '',
        'reply_email' => $reply_email,
    );

    foreach ($fields as $key => $value) {
        if ($value !== '') {
            $body[$key] = $value;
        }
    }

    $json = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if (!is_string($json) || (strlen($json) > PG_VENDOR_FEEDBACK_MAX_BYTES)) {
        return array('error' => 'size', 'body' => '');
    }

    return array('error' => '', 'body' => $json);
}

/**
 * pg_curl_run()'s options: the installation id always, the site only when
 * the person ticked the check; never an environment, Authorization or
 * cookie. No redirect, 4 s to connect, 20 s in all, the answer's headers
 * kept for Retry-After. Pure.
 *
 * @param string $feedback_id  Send feedback's own installation id, 32 hex
 * @param string $body         pg_vendor_feedback_body()'s body
 * @param string $site         pg_vendor_api_site_value() of the hostname
 * @param bool   $include_site the check "Include this site's address"
 * @param string $version      pg_vendor_api_version()
 * @return array
 */
function pg_vendor_feedback_request_options($feedback_id, $body, $site, $include_site, $version)
{
    $headers = array(
        'Accept: application/json, application/problem+json',
        'Content-Type: application/json',
        'X-Pinegrap-Install: ' . $feedback_id,
    );

    if ($include_site && ((string) $site !== '')) {
        $headers[] = 'X-Pinegrap-Site: ' . $site;
    }

    return array(
        'body'             => (string) $body,
        'headers'          => $headers,
        'user_agent'       => ((string) $version !== '') ? 'Pinegrap/' . $version : 'Pinegrap',
        'timeout'          => 20,
        'connect_timeout'  => 4,
        'follow'           => 0,
        'max_size'         => 65536,
        'response_headers' => true,
    );
}

/**
 * What an answer means for the window. Pure.
 *
 * 202 sent; 400, 403, 413, 422 refused; 429 waiting, with the end of
 * Retry-After's wait (pg_problem_report_retry_after()); anything else or no
 * answer failed. Nothing is retried by itself.
 *
 * @param array $answer pg_curl_run()'s: status (0 for none), headers
 * @param int   $now
 * @return array result, hold_until (0 but for waiting)
 */
function pg_vendor_feedback_answer(array $answer, $now)
{
    $status = isset($answer['status']) ? (int) $answer['status'] : 0;

    if ($status === 202) {
        return array('result' => 'sent', 'hold_until' => 0);
    }

    if (in_array($status, array(400, 403, 413, 422), true)) {
        return array('result' => 'refused', 'hold_until' => 0);
    }

    if ($status === 429) {
        return array('result' => 'waiting', 'hold_until' => (int) $now + pg_problem_report_retry_after(isset($answer['headers']) ? $answer['headers'] : '', $now));
    }

    return array('result' => 'failed', 'hold_until' => 0);
}

/**
 * One send. Tests hand in what a request would ask for itself.
 *
 * @param array $input   text, screen, reply_email, include_site
 * @param array $context (all optional) now; path (the state file); url;
 *                       site; version; language; transport (function
 *                       ($method, $url, $options), pg_curl_run()'s answer)
 * @return array result (sent, refused, waiting, failed, hold, no_address,
 *               or pg_vendor_feedback_body()'s error), hold_until
 */
function pg_vendor_feedback_send(array $input, array $context = array())
{
    $now = isset($context['now']) ? (int) $context['now'] : time();
    $path = isset($context['path']) ? (string) $context['path'] : pg_problem_report_state_path();
    $state = pg_problem_report_state_read($path);

    if ($state['feedback_hold_until'] > $now) {
        return array('result' => 'hold', 'hold_until' => $state['feedback_hold_until']);
    }

    $version = isset($context['version']) ? (string) $context['version'] : pg_vendor_api_version();
    $language = isset($context['language']) ? (string) $context['language'] : (string) lang(array('info' => ''));
    $built = pg_vendor_feedback_body(
        isset($input['text']) ? $input['text'] : '',
        isset($input['screen']) ? $input['screen'] : '',
        $version,
        $language,
        isset($input['reply_email']) ? $input['reply_email'] : ''
    );

    if ($built['error'] !== '') {
        return array('result' => $built['error'], 'hold_until' => 0);
    }

    $url = isset($context['url']) ? (string) $context['url'] : pg_vendor_api_url('/feedback');

    if ($url === '') {
        return array('result' => 'no_address', 'hold_until' => 0);
    }

    // Feedback's own id, made at the first feedback; the report's install_id
    // is never read or written here.
    if ($state['feedback_id'] === '') {
        $state['feedback_id'] = bin2hex(random_bytes(16));
        pg_problem_report_state_write($state, $path);
    }

    $site = isset($context['site']) ? (string) $context['site'] : (defined('HOSTNAME_SETTING') ? HOSTNAME_SETTING : '');
    $options = pg_vendor_feedback_request_options($state['feedback_id'], $built['body'], pg_vendor_api_site_value($site),
        !empty($input['include_site']), $version);

    $answer = isset($context['transport']) ? call_user_func($context['transport'], 'POST', $url, $options) : pg_curl_run('POST', $url, $options);
    $read = pg_vendor_feedback_answer(is_array($answer) ? $answer : array(), $now);

    if ($read['result'] === 'waiting') {
        $state = pg_problem_report_state_read($path);
        $state['feedback_hold_until'] = $read['hold_until'];
        pg_problem_report_state_write($state, $path);
    }

    return $read;
}

/**
 * What the window says about a send. Pure but for lang() and
 * get_absolute_time().
 *
 * @param string $result     pg_vendor_feedback_send()'s result
 * @param int    $hold_until the end of a wait, for waiting and hold
 * @param int    $now
 * @return array status (success or error), message
 */
function pg_vendor_feedback_message($result, $hold_until, $now)
{
    if ($result === 'sent') {
        return array('status' => 'success', 'message' => lang('Thank you, your feedback was sent.'));
    }

    if ((($result === 'waiting') || ($result === 'hold')) && ((int) $hold_until > (int) $now)) {
        $when = function_exists('get_absolute_time') ? get_absolute_time(array('timestamp' => (int) $hold_until, 'format' => 'plain_text')) : gmdate('Y-m-d H:i', (int) $hold_until);

        return array('status' => 'error', 'message' => lang(array('string' => 'Too many messages were sent; you can send again after {var:1}.', 'vars' => array($when))));
    }

    $messages = array(
        'refused'    => lang('Your feedback could not be accepted. Check what you wrote and send it again.'),
        'text'       => lang('Write your feedback first.'),
        'long'       => lang(array('string' => 'Your feedback is longer than {var:1} characters.', 'vars' => array(PG_VENDOR_FEEDBACK_MAX_TEXT))),
        'email'      => lang('The e-mail address is not valid.'),
        'size'       => lang('Your feedback is too long to send.'),
        'no_address' => lang('There is no Kodpen API address.'),
    );

    return array(
        'status'  => 'error',
        'message' => isset($messages[$result]) ? $messages[$result] : lang('Your feedback could not be sent now. Please try again later.'),
    );
}

/**
 * What goes with a feedback, as its window and a talk's card say it. Pure
 * but for lang().
 *
 * @return string
 */
function pg_vendor_feedback_sent_with()
{
    return lang('Sent with it: the screen you are on, the software version and the panel\'s language. It is kept for 90 days and no IP address is stored.');
}

/**
 * The Send feedback window: a drawer as the Design examples screen's form
 * drawer, one required text field of at most 2,000 characters with its
 * count, the optional reply address, the unticked check for the site's
 * address and the line of what goes with it. Its script opens it from
 * #feedback_link and posts the panel action feedback_send; on success it
 * closes on a thank-you toast, otherwise it keeps the text and says why.
 *
 * @return string HTML
 */
function pg_vendor_feedback_dialog()
{
    $max = PG_VENDOR_FEEDBACK_MAX_TEXT;

    return '
        <dialog class="drawer drawer-end" id="pg_feedback" aria-labelledby="pg_feedback_title">
            <form id="pg_feedback_form" class="d-flex flex-column h-100" novalidate>
                <div class="drawer-header">
                    <h2 class="drawer-title pg-title-section" id="pg_feedback_title">' . h(lang('Send feedback')) . '</h2>
                    <button type="button" class="pg-icon-button ms-auto" data-bs-dismiss="drawer" aria-label="' . h(lang('Close')) . '" title="' . h(lang('Close')) . '"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                </div>
                <div class="drawer-body">
                    <div class="row g-4">
                        <div class="col-12">
                            <label class="pg-field-label" for="pg_feedback_text">' . h(lang('Your feedback')) . '</label>
                            <textarea class="pg-input" id="pg_feedback_text" name="text" rows="8" maxlength="' . $max . '" required aria-describedby="pg_feedback_count"></textarea>
                            <div class="pg-text-meta text-end" id="pg_feedback_count" aria-live="polite">0 / ' . $max . '</div>
                        </div>
                        <div class="col-12">
                            <label class="pg-field-label" for="pg_feedback_email">' . h(lang('E-mail for an answer')) . ' <span class="fg-2 fw-normal">' . h(lang('optional')) . '</span></label>
                            <input type="email" class="pg-input" id="pg_feedback_email" name="reply_email" maxlength="' . PG_VENDOR_FEEDBACK_MAX_EMAIL . '" autocomplete="email">
                        </div>
                        <div class="col-12">
                            <div class="d-flex align-items-center gap-4 pt-4 border-top">
                                <div class="flex-grow-1 min-w-0">
                                    <label class="pg-list-row-title d-block" for="pg_feedback_site">' . h(lang('Include this site\'s address')) . '</label>
                                    <div class="pg-text-meta">' . h(lang('Without it, your feedback carries no site address.')) . '</div>
                                </div>
                                <input type="checkbox" class="pg-switch" id="pg_feedback_site" name="include_site" value="1">
                            </div>
                        </div>
                        <div class="col-12">
                            <p class="pg-text-meta mb-0">' . h(pg_vendor_feedback_sent_with()) . '</p>
                            <p class="pg-text-meta fg-danger mb-0 mt-3 d-none" id="pg_feedback_error" role="alert"></p>
                        </div>
                    </div>
                </div>
                <div class="drawer-footer">
                    <button type="button" class="pg-button pg-button-ghost" data-bs-dismiss="drawer">' . h(lang('Cancel')) . '</button>
                    <button type="submit" class="pg-button pg-button-fill" id="pg_feedback_send"><span class="pg-btn-label">' . h(lang('Send feedback')) . '</span></button>
                </div>
            </form>
        </dialog>
        <script>
            // Send feedback: #feedback_link opens the drawer; Send posts the
            // panel action and keeps the text on any failure, so the person
            // can send again. Nothing is retried by itself.
            (function () {
                var dialog = document.getElementById("pg_feedback");
                var form = document.getElementById("pg_feedback_form");
                var text = document.getElementById("pg_feedback_text");
                var count = document.getElementById("pg_feedback_count");
                var error = document.getElementById("pg_feedback_error");
                var send = document.getElementById("pg_feedback_send");
                var max = ' . $max . ';
                var busy = false;

                function say(message) {
                    error.textContent = message;
                    error.classList.toggle("d-none", message === "");
                }

                function counted() {
                    count.textContent = text.value.length + " / " + max;
                }

                document.addEventListener("click", function (event) {
                    var link = event.target.closest ? event.target.closest("#feedback_link") : null;

                    if (!link) {
                        return;
                    }

                    event.preventDefault();
                    say("");
                    counted();
                    window.pgUI.drawer.show(dialog);
                });

                text.addEventListener("input", counted);

                form.addEventListener("submit", function (event) {
                    event.preventDefault();

                    if (busy) {
                        return;
                    }

                    if (text.value.trim() === "") {
                        say(' . json_encode(lang('Write your feedback first.')) . ');
                        text.focus();
                        return;
                    }

                    busy = true;
                    send.disabled = true;
                    say("");

                    window.pgTokenFetch({
                        action: "feedback_send",
                        text: text.value,
                        reply_email: document.getElementById("pg_feedback_email").value,
                        include_site: document.getElementById("pg_feedback_site").checked ? 1 : 0,
                        screen: window.location.pathname.split("/").pop()
                    }).then(function (answer) {
                        if (answer && answer.status === "success") {
                            form.reset();
                            counted();
                            // The card of a talk that filled the window in is done too.
                            dialog.dispatchEvent(new CustomEvent("pg:feedback-sent"));
                            window.pgUI.drawer.hide(dialog).then(function () {
                                if (typeof window.pgToast === "function") {
                                    window.pgToast({ message: answer.message, variant: "success" });
                                }
                            });
                            return;
                        }

                        say((answer && answer.message) ? answer.message : ' . json_encode(lang('Your feedback could not be sent now. Please try again later.')) . ');
                    }).catch(function () {
                        say(' . json_encode(lang('Your feedback could not be sent now. Please try again later.')) . ');
                    }).then(function () {
                        busy = false;
                        send.disabled = false;
                    });
                });
            })();
        </script>';
}

/**
 * The Privacy centre's row: what the person writes and the optional reply
 * address go to Kodpen only when they press Send feedback. Pure.
 *
 * @param string $site_country the site's two-letter country, '' unknown
 * @return array
 */
function pg_vendor_feedback_transfer($site_country = '')
{
    $site_country = strtoupper((string) $site_country);

    return array(
        'name'     => 'Pinegrap feedback',
        'group'    => 'other',
        'uses'     => 'Feedback a panel user writes to the software\'s maker',
        'country'  => 'TR',
        'data'     => array('contact', 'messages'),
        'personal' => true,
        'abroad'   => ($site_country !== '') && ($site_country !== 'TR'),
        'unknown'  => false,
        'listed'   => true,
        'note'     => 'Sent to Kodpen only when a panel user presses Send feedback: what they wrote, the reply e-mail they gave and, if they tick it, the site\'s address. Kept 90 days; no IP address is stored.',
    );
}
