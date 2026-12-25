/**
 * Pinegrap - Enterprise Website Platform
 *
 * What tests/panel_search_box_test.php adds to the page stand-in
 * (search_window_page.js) to run assets/js/pg_panel_search.js: the header's
 * way in, the document's events, a server whose answers the test gives, the
 * settings dialog and the places a line leads to.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

'use strict';

const door = new PageNode('ul');
const panel = { asked: [], log: [], waiting: [] };

door.className = 'navbar-nav d-none';
document.readyState = 'complete';
document.handlers = {};
document.querySelectorAll = () => (panel.noDoor ? [] : [door]);
document.addEventListener = (name, handler) => { (document.handlers[name] = document.handlers[name] || []).push(handler); };

const place = (name) => ({ set href(url) { panel.log.push(name + ' ' + url); } });

window.location = place('page');
window.parent = { location: place('parent') };
window.pgLang = (key) => key;
window.pg_api_url = () => '/pinegrap/api.php';
window.pgShowShortcuts = () => panel.log.push('shortcuts, box open ' + panel.isOpen());
window.pgSettingsModal = {
    asked: (link) => {
        const hit = !panel.noDialog && /settings_(\w+)\.php(?:#(\w+))?$/.exec(link.getAttribute('href'));

        return hit ? { pane: hit[1], section: hit[2] || '' } : null;
    },
    open: (pane, section) => panel.log.push('settings ' + pane + '/' + section + ', box open ' + panel.isOpen())
};
window.fetch = (url, request) => {
    panel.asked.push(JSON.parse(request.body));

    return new Promise((resolve, reject) => panel.waiting.push({ resolve, reject }));
};

// The box opens and closes with the node's shown and hidden events.
panel.isOpen = () => !!panel.node && panel.node.open;
window.pgUI.dialog.show = (node) => { panel.node = node; node.open = true; node.fire('shown'); };
window.pgUI.dialog.hide = (node) => { node.open = false; node.fire('hidden'); };

panel.press = (more) => {
    const event = Object.assign({ key: 'k', which: 75, ctrlKey: true, stopped: false, preventDefault() { this.stopped = true; } }, more);
    (document.handlers.keydown || []).forEach((handler) => handler(event));

    return event.stopped;
};
panel.click = (hit) => (document.handlers.click || []).forEach((handler) => handler({ target: { closest: (name) => (hit && (name === '[data-pg-search-open]') ? door : null) } }));
panel.all = (name) => panel.node.all(name);
panel.key = (key) => panel.all('pg-search-window-input')[0].fire('keydown', { key });
panel.active = () => { const row = panel.all('active')[0]; return row ? row.textContent : null; };
panel.lines = () => panel.all('pg-search-window-list')[0].children.map((node) => node.textContent);

// Writes the words and searches at once, as Enter before the pause ends.
panel.type = (typed) => {
    const input = panel.all('pg-search-window-input')[0];
    input.value = typed;
    input.fire('input');
    panel.key('Enter');
};
// Settles the last request: an object is the server's JSON, a string a page
// that is none, an Error a request that never arrived.
panel.answer = (data) => {
    const request = panel.waiting.pop();

    if (data instanceof Error) {
        request.reject(data);
    } else {
        request.resolve({ json: () => ((typeof data === 'string') ? Promise.reject(new SyntaxError('Unexpected token')) : Promise.resolve(data)) });
    }

    return new Promise((resolve) => setTimeout(resolve, 0));
};
