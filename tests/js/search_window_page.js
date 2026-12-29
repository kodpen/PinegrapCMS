/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page stand-in tests/search_window_js_test.php runs
 * assets/js/pg_search_window.js over in Node: the few node methods the
 * window uses, pgUI's dialog, and opened(), a window made with the options
 * given and opened on an empty field.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

'use strict';

class PageNode {
    constructor(tag) {
        this.tag = tag;
        this.children = [];
        this.attributes = {};
        this.handlers = {};
        this.className = '';
        this.value = '';
        this.text = '';
        this.disabled = false;
        this.selection = [0, 0];
    }

    get firstChild() { return this.children[0] || null; }

    get textContent() { return this.text + this.children.map((child) => child.textContent).join(''); }

    set textContent(text) { this.children = []; this.text = String(text); }

    get classList() {
        const names = () => this.className.split(' ').filter(Boolean);
        const list = {
            contains: (name) => names().includes(name),
            add: (name) => { if (!list.contains(name)) { this.className = names().concat(name).join(' '); } },
            remove: (name) => { this.className = names().filter((other) => other !== name).join(' '); },
            toggle: (name, on) => (on ? list.add(name) : list.remove(name))
        };

        return list;
    }

    appendChild(node) {
        if (node.tag === '#fragment') {
            node.children.forEach((child) => this.children.push(child));
        } else {
            this.children.push(node);
        }

        return node;
    }

    removeChild(node) { this.children.splice(this.children.indexOf(node), 1); return node; }

    setAttribute(name, value) { this.attributes[name] = String(value); }

    getAttribute(name) { return (name in this.attributes) ? this.attributes[name] : null; }

    removeAttribute(name) { delete this.attributes[name]; }

    addEventListener(name, handler) { (this.handlers[name] = this.handlers[name] || []).push(handler); }

    fire(name, event) { (this.handlers[name] || []).forEach((handler) => handler(Object.assign({ preventDefault() {} }, event))); }

    // A node of a hidden dialog takes no focus, unless it is kept visible.
    focus() { if (!document.hidden) { document.activeElement = this; } }

    select() { this.selection = [0, this.value.length]; }

    setSelectionRange(start, end) { this.selection = [start, end]; }

    all(name) {
        return this.children.reduce((found, child) => found.concat(child.classList.contains(name) ? [child] : [], child.all(name)), []);
    }
}

var document = {
    body: new PageNode('body'),
    activeElement: null,
    hidden: false,
    createElement: (tag) => new PageNode(tag),
    createDocumentFragment: () => new PageNode('#fragment'),
    createTextNode: (text) => { const node = new PageNode('#text'); node.text = String(text); return node; }
};

var window = {
    addEventListener: function () {},
    pgUI: {
        dialog: {
            on: (node, name, handler) => node.addEventListener(name, handler),
            show: (node) => node.fire('shown'),
            hide: (node) => node.fire('hidden')
        }
    }
};

// A letter typed by the person: it replaces the selection of the node that
// has the focus, and is lost where none has.
function letters(typed) {
    const node = document.activeElement;

    if (node) {
        node.value = node.value.slice(0, node.selection[0]) + typed + node.value.slice(node.selection[1]);
        node.selection = [node.selection[0] + typed.length, node.selection[0] + typed.length];
    }
}

// A window over a source whose answers the test gives: page.type() writes
// and searches at once, page.answer() settles a request (the last one, or
// the one of that number).
function opened(options) {
    const requests = [];
    const page = { log: [], asked: [] };

    page.box = window.pgSearchWindow(Object.assign({
        id: 'box',
        text: (key, count) => key + ((count === undefined) ? '' : ' ' + count),
        source: (typed) => {
            page.asked.push(typed);

            return new Promise((resolve, reject) => requests.push({ resolve, reject }));
        },
        choose: () => null
    }, options));
    page.box.open();

    const node = document.body.children[document.body.children.length - 1];

    page.all = (name) => node.all(name);
    page.input = page.all('pg-search-window-input')[0];
    page.list = page.all('pg-search-window-list')[0];
    page.live = () => page.all('visually-hidden')[0].textContent;
    page.active = () => { const row = page.all('active').filter((one) => one.getAttribute('role') === 'option')[0]; return row ? row.textContent : null; };
    page.key = (key, more) => page.input.fire('keydown', Object.assign({ key }, more));
    page.type = (typed) => page.box.query(typed);
    page.pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
    page.answer = (data, number, failed) => {
        requests[(number === undefined) ? requests.length - 1 : number][failed ? 'reject' : 'resolve'](data);

        return page.pause(0);
    };

    return page;
}
