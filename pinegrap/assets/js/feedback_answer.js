/**
 * Pinegrap - Enterprise Website Platform
 *
 * The answer page of a satisfaction survey (feedback.php). Opening a score
 * link writes nothing on the server, so a mail scanner's visit never counts;
 * this script, run by the person's browser, posts the score the link chose.
 * The comment and the extra answers go with the form's own Send button.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    var form = document.getElementById('fb_form');

    if (!form || (form.getAttribute('data-pg-feedback-autosave') !== '1') || !window.fetch || !window.FormData) {
        return;
    }

    var chosen = form.querySelector('input[name="score"]:checked');

    if (!chosen) {
        return;
    }

    var data = new FormData();
    data.append('action', 'score');
    data.append('token', form.elements.token.value);
    data.append('t', form.elements.t.value);
    data.append('score', chosen.value);

    var RETRIES = 8;
    var WAIT = 5000;
    var tries = 0;
    var busy = false;
    var finished = false;
    var timer = null;

    // Quiet: the Send button saves the answer too. A request that found no
    // line is sent again, as the line comes back or a little later each
    // time: most people only press the score in the e-mail and never the
    // button. The server writes the score once, whichever request arrives.
    function save() {
        if (busy || finished) {
            return;
        }

        busy = true;
        tries++;
        window.clearTimeout(timer);
        window.fetch(form.getAttribute('action'), {method: 'POST', body: data, credentials: 'same-origin', keepalive: true}).then(function () {
            busy = false;
            finished = true;
        }, function () {
            busy = false;

            if (tries > RETRIES) {
                finished = true;
            } else if (!finished) {
                timer = window.setTimeout(save, WAIT * tries);
            }
        });
    }

    form.addEventListener('submit', function () {
        finished = true;
        window.clearTimeout(timer);
    });
    window.addEventListener('online', save);
    save();
}());
