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
 * purpose after an answer are a new message.
 *
 * The File Manager's upload queue (view_folders.php) sends through it too.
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
    var ACTIONS = ['explorer_upload', 'ws_attach', 'ws_event_save',
        'ws_file_office_copy', 'ws_file_office_new', 'ws_file_office_save', 'ws_file_text_save', 'ws_guest_send', 'ws_library_attach', 'ws_memory_save', 'ws_note_file',
        'ws_note_save', 'ws_personal_plan_save', 'ws_poll_create', 'ws_saved_reply_save', 'ws_scheduled_message_save', 'ws_send', 'ws_task_save'];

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
            var key = (kept && (now() - kept.at < LOST_MS)) ? kept.key : newKey();

            delete lost[sign];

            function missed(error) {
                if (error && error.lost) {
                    lost[sign] = { key: key, at: now() };
                }

                throw error;
            }

            return request(key).catch(function (error) {
                if (!error || !error.lost) {
                    throw error;
                }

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
