/**
 * Pinegrap - Enterprise Website Platform
 *
 * The panel's search box, on every panel screen: Ctrl+K (⌘K on a Mac) and
 * every button marked data-pg-search-open open it. It finds the panel's
 * screens and settings and, under them, the records the viewer may open
 * (panel action backend_search, includes/panel/search.php), best match
 * first, twenty at a time.
 *
 * The window itself, its keys, marks and states are the panel's search
 * window (assets/js/pg_search_window.js); this file gives it the source and
 * says what a line opens. On a Workspace screen Ctrl+K belongs to the
 * Workspace's own box (assets/js/workspace_palette.js), which takes the key
 * first and finds the same screens through window.pgPanelScreens.
 *
 * Part of assets/js/backend.min.js (includes/asset_lists/js/backend.txt);
 * after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

(function () {
    'use strict';

    // The screens listed at once; the rest open under them, so the records
    // stay in sight.
    var SCREENS_SHOWN = 6;

    // The results of one answer of the server.
    var PAGE = 20;

    var PAGE_ICONS = {
        'content': 'bi-file-earmark-text', 'catalog detail': 'bi-box-seam',
        'search results': 'bi-search', 'blog': 'bi-journal-text',
        'calendar': 'bi-calendar3', 'my account': 'bi-person',
        'membership entrance': 'bi-door-open', 'shopping cart': 'bi-cart',
        'checkout': 'bi-credit-card', 'order receipt': 'bi-receipt',
        'email a friend': 'bi-envelope', 'forgot password': 'bi-key',
        'custom form': 'bi-ui-checks', 'standard': 'bi-file-earmark-text',
        'catalog': 'bi-grid', 'calendar view': 'bi-calendar3'
    };

    var FILE_ICONS = {
        'css': 'bi-filetype-css', 'js': 'bi-filetype-js',
        'jpg': 'bi-file-earmark-image', 'jpeg': 'bi-file-earmark-image',
        'png': 'bi-file-earmark-image', 'gif': 'bi-file-earmark-image',
        'svg': 'bi-file-earmark-image', 'webp': 'bi-file-earmark-image',
        'pdf': 'bi-file-earmark-pdf', 'zip': 'bi-file-earmark-zip',
        'mp4': 'bi-file-earmark-play', 'mp3': 'bi-file-earmark-music'
    };

    var RESULT_ICONS = {
        form: 'bi-ui-checks',
        product: 'bi-box-seam',
        product_group: 'bi-boxes',
        offer: 'bi-percent',
        menu: 'bi-menu-button',
        calendar: 'bi-calendar3',
        email_campaign: 'bi-megaphone',
        style: 'bi-window',
        user: 'bi-person-circle',
        contact: 'bi-person-vcard',
        common_region: 'bi-columns-gap',
        design_region: 'bi-code-square',
        login_region: 'bi-shield-lock',
        short_link: 'bi-link-45deg',
        order: 'bi-receipt',
        booking: 'bi-calendar-check'
    };

    var box = null;

    function t(key) {
        return window.pgLang(key);
    }

    // The window's words.
    function text(key, count) {
        switch (key) {
            case 'label': return t('Search');
            case 'placeholder': return t('Search...');
            case 'hint': return t('↑ ↓ to move, Enter to open, Esc to close');
            case 'nothing': return t('No Search Result');
            case 'count': return t('{var:1} found').replace('{var:1}', count);
            case 'waiting': return t('Searching…');
            default: return t('An error occurred.');
        }
    }

    // ── Screens and settings ──

    // How well a screen answers the words, the smaller the better; -1 when
    // it does not. A key that starts with the words matches. Words that start
    // with a key match only when the key is a whole word of them or at least
    // four letters long: the short abbreviation keys ('ad', 'ip', 'kis')
    // would otherwise match every longer word that begins with them ('adres',
    // 'ipek', 'kisayol'). The screen's own name matches as a key does, from
    // its start: what a menu says is what people type.
    function screenRank(typed, screen) {
        var words = window.pgFoldTR(typed);

        if (words === '') {
            return -1;
        }

        // A settings section reads "Settings - Mail": its name is what
        // follows, or "set" would find every section there is.
        var label = window.pgFoldTR(screen.label);
        var parts = label.split(' - ');
        var name = parts[parts.length - 1];

        if ((name === words) || (label === words)) {
            return 0;
        }

        var starts = (name.indexOf(words) === 0) || ((parts.length > 1) && (words.indexOf(parts[0] + ' ') === 0) && (label.indexOf(words) === 0));
        var found = starts;

        for (var i = 0; i < screen.keys.length; i++) {
            var key = window.pgFoldTR(screen.keys[i]);

            if (key === words) {
                return 1;
            }

            if ((key.indexOf(words) === 0)
                || ((words.indexOf(key) === 0) && ((key.length >= 4) || (words.charAt(key.length) === ' ')))) {
                found = true;
            }
        }

        if (!found) {
            return -1;
        }

        return (starts || (label.indexOf(words) === 0)) ? 2 : 3;
    }

    // The screens the words find, the best first, else in the order the
    // server lists them.
    function screensFound(typed, screens) {
        return screens.map(function (screen, place) {
            return { screen: screen, place: place, rank: screenRank(typed, screen) };
        }).filter(function (entry) {
            return entry.rank !== -1;
        }).sort(function (a, b) {
            return (a.rank - b.rank) || (a.place - b.place);
        }).map(function (entry) {
            return { title: entry.screen.label, icon: entry.screen.icon, url: entry.screen.url, screen: true };
        });
    }

    function screenGroup(typed, screens) {
        var found = screensFound(typed, screens);
        var rest = found.slice(SCREENS_SHOWN);

        return {
            title: t('Screens and settings'),
            icon: 'bi-window-sidebar',
            count: false,
            items: found.slice(0, SCREENS_SHOWN),
            more: rest.length ? {
                label: t('Show all ({var:1})').replace('{var:1}', found.length),
                load: function () { return Promise.resolve({ items: rest }); }
            } : null
        };
    }

    // ── Records ──

    function resultIcon(result) {
        if (result.type === 'page') {
            return PAGE_ICONS[result.page_type] || 'bi-file-earmark';
        }

        if (result.type === 'file') {
            return FILE_ICONS[String(result.name || '').split('.').pop().toLowerCase()] || (result.design ? 'bi-filetype-css' : 'bi-file-earmark');
        }

        return RESULT_ICONS[result.type] || 'bi-file-earmark';
    }

    // One answer's records and the line that asks for those after them.
    function records(typed, answer, offset) {
        return {
            items: (answer.results || []).filter(function (result) {
                return !!result.url;
            }).map(function (result) {
                return { title: result.name, sub: result.sub, kind: result.kind, icon: resultIcon(result), image: result.image, url: result.url };
            }),
            more: answer.has_more ? {
                label: t('Load More'),
                load: function () {
                    return ask(typed, offset + PAGE).then(function (next) {
                        return records(typed, next, offset + PAGE);
                    });
                }
            } : null
        };
    }

    // The server's answer to the words; anything but a success is a failure
    // whose reason, where it has one, the window shows.
    function ask(typed, offset) {
        return window.fetch(window.pg_api_url(), {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'backend_search', search: typed, offset: offset })
        }).then(function (response) {
            // An HTML page in place of an answer has no reason to show.
            return response.json().catch(function () { return null; });
        }).then(function (answer) {
            return (answer && (answer.status === 'success')) ? answer : Promise.reject(answer);
        });
    }

    function source(typed) {
        return ask(typed, 0).then(function (answer) {
            var found = records(typed, answer, 0);

            return {
                query: typed,
                groups: [
                    screenGroup(typed, answer.actions || []),
                    { title: t('Best matches'), icon: 'bi-stars', count: false, items: found.items, more: found.more }
                ]
            };
        });
    }

    // ── A line ──

    // A record's picture; its icon where the picture does not load. The
    // address is whole: a contact's may be another site's.
    function face(item) {
        if (!item.image) {
            return null;
        }

        var holder = document.createElement('span');
        var picture = document.createElement('img');

        holder.className = 'pg-search-window-icon';
        picture.className = 'pg-search-window-picture';
        picture.alt = '';
        picture.addEventListener('error', function () {
            var sign = document.createElement('i');

            sign.className = 'bi ' + item.icon;
            sign.setAttribute('aria-hidden', 'true');
            holder.removeChild(picture);
            holder.appendChild(sign);
        });
        picture.src = item.image;
        holder.appendChild(picture);

        return holder;
    }

    function side(item) {
        if (!item.kind) {
            return null;
        }

        var name = document.createElement('span');

        name.className = 'pg-search-window-type';
        name.textContent = item.kind;

        return name;
    }

    // ── Where a line leads ──

    // The bar over a site page is a frame: an address opened in it would
    // load a whole panel screen into that strip, so the page around it goes
    // there instead.
    function inToolbar() {
        return document.body.classList.contains('toolbar');
    }

    function leave(url) {
        (inToolbar() ? window.parent : window).location.href = url;
    }

    // The bar over a site page prints no settings dialog. The page around it
    // is sent to the dashboard with the category named in the fragment,
    // which pgSettingsModal.fromHash() opens on arrival: the shape
    // pg_settings_return_url() writes. Any other address stays as it is.
    function settingsElsewhere(url) {
        var hit = url.match(/(?:^|\/)settings_([a-z_]+)\.php(?:\?[^#]*)?(?:#([a-z0-9_-]+))?$/i);

        if (!hit) {
            return url;
        }

        return url.replace(/#.*$/, '').replace(/\/[^\/]*$/, '/') + 'welcome.php#settings/' + hit[1].toLowerCase() + (hit[2] ? '/' + hit[2].toLowerCase() : '');
    }

    // What a line does once the window has closed: a dialog it opens (the
    // settings, the keyboard shortcuts) needs this one gone, as two at once
    // leave the page with a backdrop that stays.
    function choose(item) {
        return function () {
            if (!item.screen) {
                leave(item.url);
                return;
            }

            if (item.url === '#keyboard-shortcuts') {
                window.pgShowShortcuts();
                return;
            }

            var link = document.createElement('a');
            link.setAttribute('href', item.url);

            var want = window.pgSettingsModal.asked(link);

            if (want) {
                window.pgSettingsModal.open(want.pane, want.section);
            } else {
                leave(inToolbar() ? settingsElsewhere(item.url) : item.url);
            }
        };
    }

    // ── For another box ──

    // The screens and settings for the Workspace's search box: one list, one
    // match and one way to open a line. list() gives a Promise of those the
    // viewer may open; without words the server searches no record. group()
    // is the group the words find in such a list, choose() what a line of it
    // does once the window has closed.
    window.pgPanelScreens = {
        list: function () {
            return ask('', 0).then(function (answer) { return answer.actions || []; });
        },
        group: screenGroup,
        choose: choose
    };

    // ── Opening ──

    // The field keeps the last words, selected: they are searched again at
    // once, and the first key typed replaces them.
    function toggle() {
        if (!box) {
            box = window.pgSearchWindow({
                id: 'pg-panel-search',
                text: text,
                delay: 280,
                before: function () { return { empty: t('Type for results') }; },
                source: source,
                face: face,
                side: side,
                choose: choose
            });
        }

        if (box.isOpen()) {
            box.close();
        } else {
            box.open();
        }
    }

    // Only where the header draws a way in; it shows once the box can open.
    function start() {
        var doors = document.querySelectorAll('#EnableSearch, .pg-search-enable');

        if (!doors.length) {
            return;
        }

        doors.forEach(function (door) {
            door.classList.remove('d-none');
        });

        document.addEventListener('click', function (event) {
            if (event.target.closest && event.target.closest('[data-pg-search-open]')) {
                toggle();
            }
        });

        // The key as well as the letter: with Caps Lock or Shift it reads
        // 'K', and AltGr (Ctrl+Alt) types a character and is no shortcut.
        document.addEventListener('keydown', function (event) {
            if ((window.pgCtrlShortcut(event) !== '') && (String(event.key).toLowerCase() === 'k')) {
                event.preventDefault();
                toggle();
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
}());
