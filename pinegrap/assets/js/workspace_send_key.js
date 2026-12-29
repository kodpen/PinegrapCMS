/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a write whose answer was lost, sent again as the same write.
 * A line that drops after the server has done the work leaves the screen
 * without an answer; the write is then sent once more by itself, and again
 * whenever the person sends the same thing. Each of these carries the same
 * send_key, so the server answers what it answered the first time
 * (includes/panel/sent_once.php) and makes no second message, task or note.
 *
 *   PGWsSendKey.keeper(options) -> { send(sign, request) }
 *     sign      what makes two writes the same one, as text
 *     request   function (key) that makes the request and returns a promise;
 *               it rejects with error.lost when no answer came
 *
 * A key is kept only while its answer is missing: the same words sent on
 * purpose after an answer are a new message. A refusal of a write that was
 * lost before does not end it: the sign-in or the form token may have been
 * refused before the server looked for the key, and a refused write is
 * really tried again under the same one.
 *
 * The File Manager's upload queue (view_folders.php), the talks with an
 * assistant (pg_assistant_talk.js) and the Page Design Studio's Assistant
 * tab (designer_ai.js), the chat (chat_backend.src.js) and the E-mails
 * screen's mails (workspace_mail.js) send through it too.
 * Also loaded by Node in tests/workspace_send_key_test.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function (root) {
    'use strict';

    // The wait before the write is sent again by itself.
    var AGAIN_MS = 1500;

    // How long a lost write is taken for the same one; shorter than the
    // server keeps its answer (PG_PANEL_SENT_ONCE_TTL).
    var LOST_MS = 600000;

    // The actions the server keeps an answer for (pg_panel_sent_once_actions()).
    var ACTIONS = ['ws_mail_new', 'ws_mail_reply', 'ws_sms_reply', 'ws_whatsapp_reply',
        'ai_ask', 'assistant_talk_attach', 'assistant_talk_send', 'chat_attach', 'chat_send',
        'explorer_upload', 'ws_approval_create', 'ws_attach', 'ws_channel_create', 'ws_event_save', 'ws_file_office_copy', 'ws_file_office_new', 'ws_file_office_save', 'ws_file_text_save', 'ws_guest_send', 'ws_library_attach', 'ws_memory_save', 'ws_note_file',
        'ws_note_save', 'ws_personal_plan_save', 'ws_poll_create', 'ws_record_create', 'ws_saved_reply_save', 'ws_scheduled_message_save', 'ws_send',
        'ws_task_approval_create', 'ws_task_item_add', 'ws_task_note_add', 'ws_task_save', 'ws_task_time_add',
        'ws_channel_customer_followup', 'ws_contact_followup', 'ws_flow_create', 'ws_forward', 'ws_poll_again', 'ws_template_apply'];

    function newKey() {
        var bytes = new Uint8Array(16);

        (root.crypto || globalThis.crypto).getRandomValues(bytes);

        return Array.prototype.map.call(bytes, function (byte) {
            return ('0' + byte.toString(16)).slice(-2);
        }).join('');
    }

    function keeper(options) {
        var settings = options || {};
        var again = (settings.again === undefined) ? AGAIN_MS : settings.again;
        var now = settings.now || Date.now;
        var lost = {};

        function send(sign, request) {
            var kept = lost[sign];
            var since = (kept && (now() - kept.at < LOST_MS)) ? kept.at : null;
            var key = (since !== null) ? kept.key : newKey();

            delete lost[sign];

            function missed(error) {
                if (error && error.lost) {
                    since = now();
                }

                if (since !== null) {
                    lost[sign] = { key: key, at: since };
                }

                throw error;
            }

            return request(key).catch(function (error) {
                if (!error || !error.lost) {
                    throw error;
                }

                since = now();

                return new Promise(function (resolve) {
                    setTimeout(resolve, again);
                }).then(function () {
                    return request(key);
                });
            }).catch(missed);
        }

        return { send: send };
    }

    var parts = { keeper: keeper, takes: function (action) { return ACTIONS.indexOf(action) !== -1; } };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = parts;
    } else {
        root.PGWsSendKey = parts;
    }
}(typeof window !== 'undefined' ? window : this));
