<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Parts of a Site Settings pane drawn when they are first opened. A part that
 * holds no posted field (a drawer's list of requests) costs the pane's first
 * request nothing: the pane draws skeleton lines in its place
 * (pg_settings_later_html()), and the script (pg_settings_later_script())
 * reads the part from settings_pane.php?pane=…&part=… the first time its
 * drawer or row is open, then puts it in place. settings_pane.php answers a
 * part behind the same gate as its pane (pg_settings_pane_part()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_SETTINGS_ENTRY')) {
    exit;
}

/**
 * The address a part is read from: its pane, its name, and whether the drawn
 * page (not the dialog) asks, which names the page's settings form. Pure.
 *
 * @param string $pane      the category key
 * @param string $part      the part's name, as the pane's reader parses it
 * @param bool   $in_dialog the Site Settings dialog draws the pane
 * @return string relative to the panel's folder
 */
function pg_settings_later_url($pane, $part, $in_dialog)
{
    return 'settings_pane.php?' . http_build_query(array('pane' => (string) $pane, 'part' => (string) $part) + ($in_dialog ? array() : array('page' => 1)), '', '&');
}

/**
 * What stands in a part's place until it is read: three skeleton lines,
 * busy for assistive technology. No field, so a Save posts nothing from it.
 * Pure but for lang().
 *
 * @param string $url pg_settings_later_url()
 * @return string HTML
 */
function pg_settings_later_html($url)
{
    return '
        <div class="pg-set-later" data-pg-set-later="' . h((string) $url) . '" aria-busy="true">
            <span class="visually-hidden">' . h(lang('Loading…')) . '</span>
            <span class="pg-set-later-bar" aria-hidden="true"></span>
            <span class="pg-set-later-bar" aria-hidden="true"></span>
            <span class="pg-set-later-bar" aria-hidden="true"></span>
        </div>';
}

/**
 * Which panes have parts drawn later, and the function that draws one:
 * given the part's name, the reader and whether the dialog asks, it answers
 * the HTML, or null for a part it does not know or the reader may not see.
 *
 * @return array pane => array(file under includes/, function)
 */
function pg_settings_later_readers()
{
    return array(
        'workspace_assistants' => array('workspace/agents_settings.php', 'ws_settings_agents_later_part'),
    );
}

/**
 * One part of a pane, for settings_pane.php. The caller has asked the pane's
 * gate (pg_settings_may_open()).
 *
 * @param string $pane
 * @param string $part
 * @param array  $user      validate_user()
 * @param bool   $in_dialog
 * @return string|null HTML, null when no such part is there for this reader
 */
function pg_settings_pane_part($pane, $part, $user, $in_dialog)
{
    $readers = pg_settings_later_readers();

    if (!isset($readers[$pane]) || !is_string($part) || ($part === '') || (strlen($part) > 64)) {
        return null;
    }

    if ($pane === 'workspace_assistants') {
        require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
    }

    require_once(PG_FUNCTIONS_DIR . '/includes/' . $readers[$pane][0]);

    $html = call_user_func($readers[$pane][1], $part, $user, $in_dialog);

    return is_string($html) ? $html : null;
}

/**
 * The script that reads each later part the first time the drawer or row
 * holding it is open: a drawer of the dialog opens with .is-open, one of the
 * page with [open], a folded row with .is-open. Delegated to the document
 * once, as the dialog draws its panes again; a failed read leaves a line with
 * "Try again".
 *
 * @return string HTML
 */
function pg_settings_later_script()
{
    $words = array(
        'failed' => lang('This part could not be loaded.'),
        'again'  => lang('Try again'),
    );

    return '
    <script>
    (function () {
        // The dialog drew a pane again: what it drew open is read.
        if (window.pgSettingsLaterBound) {
            setTimeout(window.pgSettingsLaterBound, 0);
            return;
        }

        window.pgSettingsLaterBound = wakeOpen;

        var words = ' . json_encode($words, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ';

        function shown(el) {
            return el.matches(\'.is-open, dialog[open]\');
        }

        function failed(box, message) {
            var line = document.createElement(\'p\');
            var again = document.createElement(\'button\');

            box.textContent = \'\';
            box.removeAttribute(\'aria-busy\');
            box.setAttribute(\'data-pg-set-later-state\', \'failed\');
            line.className = \'pg-text-meta mb-0\';
            line.textContent = (message || words.failed) + \' \';
            again.type = \'button\';
            again.className = \'pg-button pg-button-quiet pg-button-sm\';
            again.textContent = words.again;
            again.addEventListener(\'click\', function () {
                box.removeAttribute(\'data-pg-set-later-state\');
                load(box);
            });
            line.appendChild(again);
            box.appendChild(line);
        }

        function load(box) {
            if (box.hasAttribute(\'data-pg-set-later-state\')) {
                return;
            }

            box.setAttribute(\'data-pg-set-later-state\', \'asked\');

            fetch(box.getAttribute(\'data-pg-set-later\'), { credentials: \'same-origin\', headers: { \'Accept\': \'application/json\' } })
                .then(function (response) {
                    return response.json();
                })
                .then(function (answer) {
                    if (!answer || answer.status !== \'success\' || typeof answer.html !== \'string\') {
                        // The sentence the server gives, when it gives one: a session
                        // that ended says so instead of a bare failure.
                        failed(box, (answer && typeof answer.message === \'string\') ? answer.message : \'\');
                        return;
                    }

                    var holder = document.createElement(\'div\');

                    holder.innerHTML = answer.html;

                    var nodes = Array.prototype.slice.call(holder.childNodes);

                    box.replaceWith.apply(box, nodes);
                    // For a script that follows what the part shows.
                    document.dispatchEvent(new CustomEvent(\'pg-set-later\'));
                })
                .catch(function () {
                    failed(box);
                });
        }

        function wake(el) {
            if (!el || el.nodeType !== 1 || !shown(el)) {
                return;
            }

            Array.prototype.forEach.call(el.querySelectorAll(\'[data-pg-set-later]:not([data-pg-set-later-state])\'), function (box) {
                // Only the boxes of this drawer or row, not of one shut inside it.
                if (box.parentElement.closest(\'.pg-sm-drawer, dialog, .pg-set-fold-item\') === el) {
                    load(box);
                }
            });
        }

        new MutationObserver(function (changes) {
            changes.forEach(function (change) {
                wake(change.target);
            });
        }).observe(document.documentElement, { subtree: true, attributes: true, attributeFilter: [\'class\', \'open\'] });

        // A pane drawn with its row or drawer already open. On the page this
        // script stands before the rows under it, so the whole page is waited for.
        function wakeOpen() {
            Array.prototype.forEach.call(document.querySelectorAll(\'.pg-sm-drawer.is-open, dialog[open], .pg-set-fold-item.is-open\'), wake);
        }

        if (document.readyState === \'loading\') {
            document.addEventListener(\'DOMContentLoaded\', wakeOpen);
        } else {
            setTimeout(wakeOpen, 0);
        }
    })();
    </script>';
}
