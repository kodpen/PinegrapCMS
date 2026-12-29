/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Rehearse" on the Site keeper's screens (site_keeper.php): starts a
 * rehearsal of a duty and asks now and then how far it is, also one that was
 * under way as the page was opened, until what it found stands in its place.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    var asking = false;

    function show(place, data) {
        place.querySelector('[data-ws-keeper-rehearsal-says]').textContent = data.said;
        place.querySelector('[data-ws-keeper-rehearsal-found]').innerHTML = data.html;
        place.querySelector('[data-ws-keeper-rehearse]').disabled = data.open;

        if (data.open) {
            place.setAttribute('data-job', data.job);
        } else {
            place.removeAttribute('data-job');
        }
    }

    function failed(place, answer) {
        show(place, { said: (answer && answer.message) || place.getAttribute('data-lost'), html: '', open: false });
    }

    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-ws-keeper-rehearse]');
        var place = button && button.closest('[data-ws-keeper-rehearsal]');
        var channel = document.getElementById('ws-keeper-report-channel');

        if (!button) {
            return;
        }

        button.disabled = true;
        window.pgTokenFetch({ action: 'ws_site_keeper_rehearse', key: place.getAttribute('data-ws-keeper-rehearsal'), channel_id: channel ? channel.value : 0 }).then(function (answer) {
            if (answer && (answer.status === 'success')) {
                show(place, answer.data);
            } else {
                failed(place, answer);
            }
        }, function () {
            failed(place, null);
        });
    });

    // One at a time runs, so one place at most is asked for. A look that is
    // lost is made again.
    window.setInterval(function () {
        var place = document.querySelector('[data-ws-keeper-rehearsal][data-job]');

        if (!place || asking || document.hidden) {
            return;
        }

        asking = true;
        window.pgTokenFetch({ action: 'ws_site_keeper_rehearsal', key: place.getAttribute('data-job') }).then(function (answer) {
            asking = false;

            if (!answer) {
                return;
            }

            if (answer.status !== 'success') {
                failed(place, answer);
            } else if (!answer.data.open) {
                show(place, answer.data);
            }
        }, function () {
            asking = false;
        });
    }, 5000);
}());
