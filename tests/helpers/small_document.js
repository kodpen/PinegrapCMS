/**
 * Pinegrap - Enterprise Website Platform
 *
 * A small document for a panel script run in node: elements with children,
 * classes, attributes, listeners and focus, and the simple selectors the
 * scripts use (tag, .class, [attribute="value"], a descendant, a comma).
 * No layout: every size is 0. module.exports = {window, El, plain}.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
"use strict";

var document = {activeElement: null, hidden: false, heard: {}};

function El(tag) {
    this.tagName = String(tag).toUpperCase();
    this.childNodes = [];
    this.parentNode = null;
    this.attributes = {};
    this.heard = {};
    this.style = {setProperty: function () {}};
    this.dataset = {};
    this.className = "";
    this.value = "";
    this.hidden = false;
    this.disabled = false;
    this.scrollTop = this.scrollHeight = this.clientHeight = this.offsetWidth = 0;
    var self = this;
    this.classList = {
        contains: function (name) { return self.className.split(/\s+/).indexOf(name) >= 0; },
        add: function (name) { if (!this.contains(name)) { self.className = (self.className + " " + name).trim(); } },
        remove: function (name) { self.className = self.className.split(/\s+/).filter(function (one) { return one !== name; }).join(" "); },
        toggle: function (name, on) {
            on = (on === undefined) ? !this.contains(name) : on;
            this[on ? "add" : "remove"](name);
            return on;
        }
    };
}

function one(node, part) {
    var left = part;
    var tag = (left.match(/^[a-z][a-z0-9]*/i) || [""])[0];
    left = left.slice(tag.length);
    if (tag && node.tagName !== tag.toUpperCase()) {
        return false;
    }
    while (left) {
        var found = left.match(/^\.([\w-]+)/);
        if (found) {
            if (!node.classList.contains(found[1])) { return false; }
        } else if ((found = left.match(/^\[([\w-]+)(?:="([^"]*)")?\]/))) {
            var held = node.getAttribute(found[1]);
            if (held === null || (found[2] !== undefined && held !== found[2])) { return false; }
        } else {
            return false;
        }
        left = left.slice(found[0].length);
    }
    return true;
}

function matches(node, selector) {
    return selector.split(",").some(function (way) {
        var parts = way.trim().split(/\s+/);
        if (!one(node, parts.pop())) { return false; }
        var up = node.parentNode;
        while (parts.length && up) {
            if (up.attributes && one(up, parts[parts.length - 1])) { parts.pop(); }
            up = up.parentNode;
        }
        return !parts.length;
    });
}

El.prototype = {
    get children() { return this.childNodes.filter(function (n) { return n.tagName; }); },
    get firstChild() { return this.childNodes[0] || null; },
    get isConnected() { var n = this; while (n.parentNode) { n = n.parentNode; } return n === document.body; },
    get textContent() { return this.childNodes.map(function (n) { return n.tagName ? n.textContent : n.text; }).join(""); },
    set textContent(text) {
        this.childNodes.forEach(function (n) { n.parentNode = null; });
        this.childNodes = [];
        if (text) { this.appendChild({text: String(text), parentNode: null}); }
        lose();
    },
    get innerHTML() { return this.textContent; },
    set innerHTML(html) { this.textContent = String(html).replace(/<[^>]*>/g, ""); },
    appendChild: function (n) { return this.insertBefore(n, null); },
    insertBefore: function (n, before) {
        var self = this;
        if (n.fragment) {
            n.childNodes.slice().forEach(function (child) { self.insertBefore(child, before); });
            return n;
        }
        if (n.parentNode) { n.parentNode.removeChild(n); }
        var at = before ? this.childNodes.indexOf(before) : this.childNodes.length;
        this.childNodes.splice(at, 0, n);
        n.parentNode = this;
        return n;
    },
    removeChild: function (n) {
        this.childNodes.splice(this.childNodes.indexOf(n), 1);
        n.parentNode = null;
        lose();
        return n;
    },
    replaceChild: function (fresh, old) {
        this.insertBefore(fresh, old);
        return this.removeChild(old);
    },
    remove: function () { if (this.parentNode) { this.parentNode.removeChild(this); } },
    contains: function (n) { while (n) { if (n === this) { return true; } n = n.parentNode; } return false; },
    setAttribute: function (name, value) { if (name === "class") { this.className = String(value); } this.attributes[name] = String(value); },
    getAttribute: function (name) { return (name in this.attributes) ? this.attributes[name] : null; },
    removeAttribute: function (name) { delete this.attributes[name]; },
    addEventListener: function (name, run) { (this.heard[name] = this.heard[name] || []).push(run); },
    removeEventListener: function (name, run) { this.heard[name] = (this.heard[name] || []).filter(function (other) { return other !== run; }); },
    dispatchEvent: function (event) { event.target = event.target || this; (this.heard[event.type] || []).slice().forEach(function (run) { run(event); }); return true; },
    click: function () { if (!this.disabled) { this.dispatchEvent({type: "click", preventDefault: function () {}, stopPropagation: function () {}}); } },
    focus: function () { if (this.isConnected && !this.disabled) { document.activeElement = this; } },
    // Nothing is laid out here, so there is nothing to bring into sight.
    scrollIntoView: function () {},
    setSelectionRange: function () {},
    closest: function (selector) { var n = this; while (n && n.tagName) { if (matches(n, selector)) { return n; } n = n.parentNode; } return null; },
    matches: function (selector) { return matches(this, selector); },
    querySelectorAll: function (selector) {
        var found = [];
        (function walk(node) {
            (node.childNodes || []).forEach(function (n) {
                if (n.tagName) {
                    if (matches(n, selector)) { found.push(n); }
                    walk(n);
                }
            });
        }(this));
        return found;
    },
    querySelector: function (selector) { return this.querySelectorAll(selector)[0] || null; }
};

// A node taken off the page gives the focus back to the body.
function lose() {
    if (document.activeElement && !document.activeElement.isConnected) { document.activeElement = document.body; }
}

document.body = new El("body");
document.activeElement = document.body;
document.createElement = function (tag) { return new El(tag); };
document.createTextNode = function (text) { return {text: String(text), parentNode: null}; };
document.createDocumentFragment = function () { var f = new El("x"); f.fragment = true; return f; };
document.addEventListener = El.prototype.addEventListener;
document.removeEventListener = El.prototype.removeEventListener;
document.querySelectorAll = function (selector) { return document.body.querySelectorAll(selector); };
document.querySelector = function (selector) { return document.body.querySelector(selector); };
document.getElementById = function (id) { return document.body.querySelectorAll("*").filter(function (n) { return n.id === id; })[0] || null; };

var window = {
    document: document, heard: {}, location: {href: "", pathname: "/", search: "", hash: ""},
    addEventListener: El.prototype.addEventListener, removeEventListener: El.prototype.removeEventListener,
    setTimeout: setTimeout, clearTimeout: clearTimeout, Promise: Promise,
    matchMedia: function () { return {matches: false, addEventListener: function () {}}; }
};

module.exports = {window: window, document: document, El: El};
