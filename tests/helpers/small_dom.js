/**
 * Pinegrap - Enterprise Website Platform
 *
 * A small document for tests that run a panel script under Node: elements
 * with classes, attributes, events and a scroll place, found by simple
 * selectors (tag, class, id, attribute, a space, a comma). As in a browser,
 * a node put in elsewhere loses its own scroll place and those inside it.
 * A box is as high as its lines, 100 each, and shows 200 (clientHeight).
 *
 * Read by a test into its script; defines window, document, Node_ and the
 * timers' list, which only runTimers() lets go.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

'use strict';

function parts(selector) {
    return selector.match(/[.#]?[\w-]+|\[[^\]]+\]/g) || [];
}

function Node_(tag) {
    this.tagName = String(tag).toUpperCase();
    this.nodeType = 1;
    this.attrs = {};
    this.children = [];
    this.parentNode = null;
    this.listeners = {};
    this.style = {};
    this.value = '';
    this.own = '';
    this.scrollLeft = 0;
    this.top_ = 0;
    this.selectionStart = 0;
    this.selectionEnd = 0;
    var node = this;
    this.classList = {
        list: function () { return (node.attrs['class'] || '').split(/\s+/).filter(Boolean); },
        contains: function (name) { return this.list().indexOf(name) !== -1; },
        toggle: function (name, on) {
            var has = this.contains(name);
            on = (on === undefined) ? !has : !!on;
            node.attrs['class'] = this.list().filter(function (one) { return one !== name; }).concat(on ? [name] : []).join(' ');
            return on;
        },
        add: function (name) { this.toggle(name, true); },
        remove: function (name) { this.toggle(name, false); }
    };
}

Node_.prototype = {
    get className() { return this.attrs['class'] || ''; },
    set className(value) { this.attrs['class'] = value; },
    get id() { return this.attrs.id || ''; },
    set id(value) { this.attrs.id = value; },
    get hidden() { return 'hidden' in this.attrs; },
    set hidden(value) { this.toggleAttribute('hidden', !!value); },
    get textContent() { return this.own + this.children.map(function (one) { return one.textContent; }).join(''); },
    set textContent(value) { this.children.forEach(function (one) { one.parentNode = null; }); this.children = []; this.own = String(value); },
    get innerHTML() { return this.textContent; },
    set innerHTML(value) { this.textContent = value; },
    get firstChild() { return this.children[0] || null; },
    get nextSibling() { return this.parentNode ? this.parentNode.children[this.parentNode.children.indexOf(this) + 1] || null : null; },
    get isConnected() { return document.documentElement.contains(this); },
    get offsetParent() { return this.drawn() ? this.parentNode : null; },
    get clientHeight() { return this.drawn() ? 200 : 0; },
    get scrollHeight() { return this.drawn() ? Math.max(200, 100 * (this.tall || this.querySelectorAll('.pg-assistant-line').length)) : 0; },
    get scrollTop() { return this.drawn() ? this.top_ : 0; },
    set scrollTop(value) {
        if (this.drawn()) {
            this.top_ = Math.max(0, Math.min(value, this.scrollHeight - this.clientHeight));
            this.dispatchEvent({type: 'scroll'});
        }
    },
    drawn: function () {
        for (var node = this; node; node = node.parentNode) {
            if (node.hidden) { return false; }
            if (node === document.documentElement) { return true; }
        }
        return false;
    },
    getClientRects: function () { return this.drawn() ? [1] : []; },
    getBoundingClientRect: function () { return {left: 0, top: 0, width: 0, height: 0}; },
    all: function () { return this.children.reduce(function (list, one) { return list.concat([one], one.all()); }, []); },
    contains: function (other) { return (other === this) || this.all().indexOf(other) !== -1; },
    matches: function (selector) {
        var node = this;
        return selector.split(',').some(function (one) {
            var steps = one.trim().replace(/:not\([^)]*\)|:modal/g, '').split(/\s+/);
            var fits = function (at, step) {
                return parts(step).every(function (part) {
                    if (part[0] === '.') { return at.classList.contains(part.slice(1)); }
                    if (part[0] === '#') { return at.id === part.slice(1); }
                    if (part[0] === '[') {
                        var pair = part.slice(1, -1).split('=');
                        return (pair[0] in at.attrs) && ((pair.length < 2) || (String(at.attrs[pair[0]]) === pair[1].replace(/"/g, '')));
                    }
                    return at.tagName === part.toUpperCase();
                });
            };
            if (!fits(node, steps.pop())) { return false; }
            for (var up = node.parentNode; steps.length && up; up = up.parentNode) {
                if (fits(up, steps[steps.length - 1])) { steps.pop(); }
            }
            return !steps.length;
        });
    },
    closest: function (selector) {
        for (var node = this; node; node = node.parentNode) {
            if (node.matches(selector)) { return node; }
        }
        return null;
    },
    querySelectorAll: function (selector) {
        return (selector === '*') ? this.all() : this.all().filter(function (one) { return one.matches(selector); });
    },
    querySelector: function (selector) { return this.querySelectorAll(selector)[0] || null; },
    appendChild: function (node) { return this.insertBefore(node, null); },
    insertBefore: function (node, next) {
        node.remove();
        node.parentNode = this;
        this.children.splice(next ? this.children.indexOf(next) : this.children.length, 0, node);
        return node;
    },
    remove: function () {
        if (!this.parentNode) { return; }
        this.parentNode.children.splice(this.parentNode.children.indexOf(this), 1);
        this.parentNode = null;
        [this].concat(this.all()).forEach(function (one) { one.top_ = 0; one.scrollLeft = 0; });
    },
    setAttribute: function (name, value) { this.attrs[name] = String(value); },
    getAttribute: function (name) { return (name in this.attrs) ? this.attrs[name] : null; },
    hasAttribute: function (name) { return name in this.attrs; },
    removeAttribute: function (name) { delete this.attrs[name]; },
    toggleAttribute: function (name, on) { if (on) { this.attrs[name] = ''; } else { delete this.attrs[name]; } },
    addEventListener: function (name, run) { (this.listeners[name] = this.listeners[name] || []).push(run); },
    removeEventListener: function (name, run) { this.listeners[name] = (this.listeners[name] || []).filter(function (one) { return one !== run; }); },
    dispatchEvent: function (event) {
        event.target = event.target || this;
        event.preventDefault = event.preventDefault || function () {};
        (this.listeners[event.type] || []).forEach(function (run) { run(event); });
        return true;
    },
    setSelectionRange: function (start, end) { this.selectionStart = start; this.selectionEnd = end; },
    focus: function () { document.activeElement = this; },
    click: function () { this.dispatchEvent({type: 'click'}); }
};

var document = new Node_('#document');
document.documentElement = new Node_('html');
document.body = new Node_('body');
document.children.push(document.documentElement);
document.documentElement.appendChild(document.body);
document.activeElement = document.body;
document.readyState = 'complete';
document.hidden = false;
document.hasFocus = function () { return false; };
document.createElement = function (tag) { return new Node_(tag); };
document.createTextNode = function (text) { var node = new Node_('#text'); node.own = text; return node; };
document.getElementById = function (id) { return document.querySelector('#' + id); };

var timers = [];
var window = {
    document: document,
    location: {hash: '', search: '', pathname: ''},
    addEventListener: function () {},
    removeEventListener: function () {},
    setTimeout: function (run) { timers.push(run); return timers.length; },
    clearTimeout: function (id) { if (id) { timers[id - 1] = null; } }
};
function CustomEvent(type, init) { this.type = type; this.detail = init ? init.detail : null; }
function Event(type) { this.type = type; }

function runTimers() {
    timers.splice(0).forEach(function (run) { if (run) { run(); } });
}

// element('div', 'classes', [children], {attributes})
function element(tag, className, children, attributes) {
    var node = new Node_(tag);
    node.className = className || '';
    Object.keys(attributes || {}).forEach(function (name) { node.setAttribute(name, attributes[name]); });
    (children || []).forEach(function (one) { node.appendChild(one); });
    return node;
}

// A request that answers when it is told to, as jQuery's promise does.
var requests = [];
function request(fields) {
    var done = [], fail = [], always = [], one = {fields: fields};
    var promise = {
        done: function (run) { done.push(run); return promise; },
        fail: function (run) { fail.push(run); return promise; },
        always: function (run) { always.push(run); return promise; }
    };
    one.answer = function (data) { done.concat(always).forEach(function (run) { run({status: 'success', data: data}); }); };
    one.breaks = function () { fail.concat(always).forEach(function (run) { run(); }); };
    requests.push(one);
    return promise;
}
