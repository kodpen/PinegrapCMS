/**
 * Pinegrap - Enterprise Website Platform
 *
 * A small document for tests that run cut-out browser functions under Node:
 * elements, text nodes and the few members those functions use. fromHtml()
 * and toHtml() read and write tags without attributes other than class;
 * toHtml() writes a line break in a text as "\n" so it differs from <br>.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

'use strict';

function Node(type, name) {
    this.nodeType = type;
    this.tagName = name || undefined;
    this.nodeValue = null;
    this.parentNode = null;
    this.childNodes = [];
    this.className = '';
}

function getter(name, read) {
    Object.defineProperty(Node.prototype, name, { get: read });
}

function sibling(node, step) {
    var all = node.parentNode ? node.parentNode.childNodes : [];

    return node.parentNode ? (all[all.indexOf(node) + step] || null) : null;
}

getter('firstChild', function () { return this.childNodes[0] || null; });
getter('lastChild', function () { return this.childNodes[this.childNodes.length - 1] || null; });
getter('nextSibling', function () { return sibling(this, 1); });
getter('previousSibling', function () { return sibling(this, -1); });
getter('children', function () { return this.childNodes.filter(function (one) { return one.nodeType === 1; }); });
getter('textContent', function () {
    return (this.nodeType === 3) ? this.nodeValue : this.childNodes.map(function (one) { return one.textContent; }).join('');
});
getter('classList', function () {
    var names = this.className.split(' ');

    return { contains: function (name) { return names.indexOf(name) !== -1; } };
});

Node.prototype.hasAttribute = function () { return false; };

Node.prototype.remove = function () {
    if (this.parentNode) {
        this.parentNode.childNodes.splice(this.parentNode.childNodes.indexOf(this), 1);
        this.parentNode = null;
    }
};

Node.prototype.insertBefore = function (node, before) {
    node.remove();
    this.childNodes.splice(before ? this.childNodes.indexOf(before) : this.childNodes.length, 0, node);
    node.parentNode = this;

    return node;
};

Node.prototype.appendChild = function (node) { return this.insertBefore(node, null); };

Node.prototype.contains = function (node) {
    for (var at = node; at; at = at.parentNode) {
        if (at === this) {
            return true;
        }
    }

    return false;
};

Node.prototype.cloneNode = function () {
    var copy = new Node(this.nodeType, this.tagName);

    copy.className = this.className;
    copy.nodeValue = this.nodeValue;

    return copy;
};

// Tag names and .class, with commas between; other selectors match nothing.
Node.prototype.querySelector = function (selector) {
    var wanted = selector.split(',').map(function (one) { return one.trim(); });
    var look = function (node) {
        for (var i = 0; i < node.children.length; i++) {
            var child = node.children[i];

            if (wanted.some(function (one) { return (one.charAt(0) === '.') ? child.classList.contains(one.slice(1)) : (child.tagName.toLowerCase() === one); })) {
                return child;
            }

            var found = look(child);

            if (found) {
                return found;
            }
        }

        return null;
    };

    return look(this);
};

function createElement(tag) {
    return new Node(1, tag.toUpperCase());
}

function createTextNode(text) {
    var node = new Node(3);

    node.nodeValue = text;

    return node;
}

function fromHtml(html) {
    var top = createElement('div');
    var at = top;

    (html.match(/<[^>]+>|[^<]+/g) || []).forEach(function (part) {
        var tag = part.match(/^<(\/?)([a-z0-9]+)(?: class="([^"]*)")?>$/);

        if (!tag) {
            at.appendChild(createTextNode(part));
        } else if (tag[1]) {
            at = at.parentNode;
        } else {
            var node = at.appendChild(createElement(tag[2]));

            node.className = tag[3] || '';
            at = (tag[2] === 'br') ? at : node;
        }
    });

    return top;
}

function toHtml(node) {
    return node.childNodes.map(function (one) {
        if (one.nodeType === 3) {
            return one.nodeValue;
        }

        var tag = one.tagName.toLowerCase();

        return '<' + tag + (one.className ? ' class="' + one.className + '"' : '') + '>' + ((tag === 'br') ? '' : toHtml(one) + '</' + tag + '>');
    }).join('');
}

module.exports = { document: { createElement: createElement, createTextNode: createTextNode }, fromHtml: fromHtml, toHtml: toHtml };
