/**
 * Pinegrap - Enterprise Website Platform
 *
 * A small page for the tests of assets/js/pg_assistant_fill.js under Node:
 * elements with the few parts of the DOM the writer uses, a clock that runs
 * as fast as the promises do, and a person's own keys and presses (type(),
 * press()), whose events are trusted as a browser's are. argv: the folder
 * of the assets.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
"use strict";

const assets = process.argv[2];
const listeners = [];
const timers = [];
let clock = 1000;
let made = 0;

// The clock: a timer runs once every promise before it is done.
Date.now = () => clock;
function setTimer(run, wait) {
	timers.push({id: ++made, at: clock + (wait || 0), run: run});
	setImmediate(tick);
	return made;
}
function tick() {
	timers.sort((a, b) => (a.at - b.at) || (a.id - b.id));
	const next = timers.shift();
	if (next) {
		clock = Math.max(clock, next.at);
		next.run();
	}
}

class Event {
	constructor(type, how) {
		this.type = type;
		this.bubbles = !!(how && how.bubbles);
		this.isTrusted = false;
		this.cancelable = true;
	}
	preventDefault() {}
	stopImmediatePropagation() {}
}

function matches(node, selector) {
	return selector.split(",").some((one) => {
		const parts = one.trim().match(/^[a-z][a-z0-9]*|#[\w-]+|\.[\w-]+|\[[^\]]+\]|:[\w-]+/gi);
		return !!parts && (parts.join("") === one.trim()) && parts.every((part) => {
			if (part[0] === "#") { return node.id === part.slice(1); }
			if (part[0] === ".") { return node.classList.contains(part.slice(1)); }
			if (part[0] === ":") { return (part === ":disabled") && !!node.disabled; }
			if (part[0] === "[") {
				const said = /^\[([\w-]+)(?:=['"]?([^'"]*)['"]?)?\]$/.exec(part);
				return !!said && node.hasAttribute(said[1]) && ((said[2] === undefined) || (node.getAttribute(said[1]) === said[2]));
			}
			return node.tagName === part.toUpperCase();
		});
	});
}

class Node {
	constructor(tag, attributes, children) {
		this.nodeType = 1;
		this.tagName = tag.toUpperCase();
		this.attributes = Object.assign({}, attributes);
		this.childNodes = [];
		this.parentNode = null;
		this.own = {};
		this.hidden = false;
		this.className = this.attributes.class || "";
		this.classList = {contains: (name) => this.className.split(" ").indexOf(name) >= 0};
		["id", "name", "type"].forEach((key) => { this[key] = this.attributes[key] || ((key === "type") && (tag === "input") ? "text" : ""); });
		this.kept = this.attributes.value || "";
		this.checked = !!this.attributes.checked;
		if (tag === "select") {
			this.options = (attributes.options || []).map((value) => ({value: value, text: value, textContent: value, selected: false}));
			this.kept = null;
			this.options.forEach((option) => { option.selected = option.value === attributes.value; });
		}
		(children || []).forEach((child) => (typeof child === "string") ? this.childNodes.push({nodeType: 3, textContent: child}) : this.appendChild(child));
	}
	get value() { return this.options ? ((this.options[this.selectedIndex] || {}).value || "") : this.kept; }
	set value(text) {
		const said = this.mask ? this.mask(String(text)) : String(text);
		// A colour and a slider are never empty: a browser puts its own value.
		this.kept = ((this.type === "color") && !/^#[0-9a-f]{6}$/i.test(said)) ? "#000000" : (((this.type === "range") && (said.trim() === "" || isNaN(said))) ? "50" : said);
	}
	get selectedIndex() { return this.options.findIndex((option) => option.selected); }
	set selectedIndex(at) { this.options.forEach((option, index) => { option.selected = index === at; }); }
	get parentElement() { return this.parentNode; }
	get children() { return this.childNodes.filter((node) => node.nodeType === 1); }
	get previousElementSibling() { const all = this.parentNode ? this.parentNode.children : []; return all[all.indexOf(this) - 1] || null; }
	get firstChild() { return this.childNodes[0] || null; }
	get isConnected() { return (this === document.body) || (!!this.parentNode && this.parentNode.isConnected); }
	get form() { return this.closest("form"); }
	get textContent() { return this.childNodes.map((node) => node.textContent).join(""); }
	set textContent(text) { this.childNodes = [{nodeType: 3, textContent: text}]; }
	appendChild(node) { return this.insertBefore(node, null); }
	insertBefore(node, before) {
		if (node.parentNode) { node.remove(); }
		const at = before ? this.childNodes.indexOf(before) : this.childNodes.length;
		this.childNodes.splice(at, 0, node);
		node.parentNode = this;
		return node;
	}
	replaceChild(node, old) { this.insertBefore(node, old); old.remove(); }
	remove() {
		if (this.parentNode) {
			this.parentNode.childNodes = this.parentNode.childNodes.filter((node) => node !== this);
			this.parentNode = null;
		}
	}
	getAttribute(key) { return (key in this.attributes) ? this.attributes[key] : null; }
	setAttribute(key, value) { this.attributes[key] = String(value); }
	hasAttribute(key) { return key in this.attributes; }
	matches(selector) { return matches(this, selector); }
	closest(selector) { return matches(this, selector) ? this : (this.parentNode ? this.parentNode.closest(selector) : null); }
	contains(node) { return !!node && ((node === this) || this.contains(node.parentNode)); }
	querySelectorAll(selector) {
		return this.childNodes.filter((node) => node.nodeType === 1).reduce((all, node) => all.concat(matches(node, selector) ? [node] : [], node.querySelectorAll(selector)), []);
	}
	querySelector(selector) { return this.querySelectorAll(selector)[0] || null; }
	addEventListener(type, run) { (this.own[type] = this.own[type] || []).push(run); }
	dispatchEvent(event) {
		event.target = this;
		listeners.filter((one) => one[0] === event.type).forEach((one) => one[1](event));
		for (let at = this; at; at = event.bubbles ? at.parentNode : null) {
			(at.own[event.type] || []).forEach((run) => run.call(at, event));
		}
	}
	focus() { document.activeElement = this; }
	click() {
		if (this.type === "checkbox") { this.checked = !this.checked; }
		if (this.type === "radio") { this.checked = true; }
		// What a browser says of a box pressed by a script too.
		const by = this.tagName === "INPUT";
		this.dispatchEvent(new Event("click", {bubbles: true}));
		if (by) { hand(this, "input"); hand(this, "change"); }
	}
	cloneNode() { const copy = new Node(this.tagName.toLowerCase(), this.attributes); copy.maxLength = this.maxLength; return copy; }
}

function hand(node, type) {
	const event = new Event(type, {bubbles: true});
	event.isTrusted = true;
	node.dispatchEvent(event);
}

global.Event = Event;
global.CustomEvent = Event;
global.location = {pathname: "/edit_contact.php", search: "?id=5"};
global.document = {
	body: new Node("body", {}),
	title: "T",
	addEventListener: (type, run) => listeners.push([type, run]),
	removeEventListener: (type, run) => { const at = listeners.findIndex((one) => (one[0] === type) && (one[1] === run)); if (at >= 0) { listeners.splice(at, 1); } },
	createElement: (tag) => new Node(tag, {}),
	createTextNode: (text) => ({nodeType: 3, textContent: text}),
	dispatchEvent: () => {},
	querySelector: (selector) => document.body.querySelector(selector),
	querySelectorAll: (selector) => document.body.querySelectorAll(selector),
	getElementById: (id) => id ? document.body.querySelector("#" + id) : null
};
document.activeElement = document.body;

function Form() {}
Form.prototype.submit = function () { return "sent"; };
Form.prototype.requestSubmit = function () { return "sent"; };
global.window = {
	HTMLFormElement: Form,
	setTimeout: setTimer,
	clearTimeout: (id) => { const at = timers.findIndex((one) => one.id === id); if (at >= 0) { timers.splice(at, 1); } },
	open: () => "opened",
	addEventListener: document.addEventListener,
	removeEventListener: document.removeEventListener,
	getComputedStyle: () => ({display: "block"})
};

function shown(node) {
	return !node.closest("[data-gone]");
}
const clean = (text, most) => String(text).replace(/\s+/g, " ").trim().slice(0, most);
// The words of a node without its fields, as told.words() reads them bare.
const said = (node) => (node.childNodes || []).map((one) => (one.nodeType === 3) ? one.textContent : (/^(INPUT|SELECT|TEXTAREA)$/.test(one.tagName) ? "" : " " + said(one) + " ")).join("");
window.pgAssistantWatch = {
	told: {shown: shown, secret: () => false, clean: clean, words: (node, most) => clean(said(node), most), label: (node) => node.getAttribute("aria-label") || node.name, html: clean},
	dialogs: () => [],
	editor: () => null,
	fieldShown: shown
};
require(assets + "/js/pg_assistant_fill.js");

const words = {working: "Filling", undo: "Undo", undone: "UNDONE", unsaved: "UNSAVED", none: "NONE", away: "AWAY", closed: "CLOSED", kept: "KEPT", needed: "NEEDED", stuck: "STUCK", also: "ALSO", row: "Row {n}", empty: "Empty", filled: "FILLED {n}", filled_one: "FILLED 1", left: "LEFT {n}", left_one: "LEFT 1", why: {touched: "touched", value: "value", gone: "gone", choice: "choice", failed: "failed"}};
const cards = new Node("div", {id: "assistant_panel", "data-pg-assistant-screen": "edit_contact.php"});
const form = new Node("form", {method: "post", action: "save.php"}, [new Node("input", {type: "hidden", name: "id", value: "5"})]);
form.childNodes[0].hidden = true;
document.body.appendChild(new Node("div", {class: "software-content"}, [form]));
document.body.appendChild(cards);

let count = 0;
const page = {
	form: form,
	cards: cards,
	clock: () => clock,
	field: (name, value, more) => form.appendChild(new Node((more && more.options) ? "select" : "input", Object.assign({type: "text", name: name, value: value || ""}, more))),
	node: (tag, attributes, children) => new Node(tag, attributes, children),
	look: () => JSON.parse(window.pgAssistantFill.form(cards)),
	// A field's label as the server makes it (ws_ai_fill_label()).
	label: (one) => one.row ? one.label + " (" + one.row.map((part) => (typeof part === "number") ? "Row " + part : part).join(", ") + ")" : one.label,
	// An answer's fill over a look; rows of [key, value, look of its own].
	fill: (look, rows) => {
		const types = {};
		look.fields.forEach((one) => { types[one.key] = Object.assign({}, one, {label: page.label(one)}); });
		const item = {id: "i" + (++count), said: [], fill: {request: count, look: look.look, screen: look.screen, title: look.title, closed: {screens: [], settings: []}, result: null, words: words, fields: rows.map((row) => Object.assign({key: row[0], label: (types[row[0]] || {}).label || row[0], type: (types[row[0]] || {type: "text"}).type, value: row[1]}, row[2] ? {look: row[2]} : {}))}};
		item.box = cards.appendChild(new Node("div", {}));
		item.box.appendChild(window.pgAssistantFill.under(item, cards, (sent) => item.said.push(JSON.parse(sent.report))));
		return item;
	},
	wait: (ms) => new Promise((done) => setTimer(done, ms)),
	// The card once its work is over.
	done: (item) => new Promise((done) => (function look() {
		const busy = item.box.querySelectorAll("button").some((button) => button.disabled) || (item.box.textContent.indexOf("Filling") >= 0);
		busy ? setTimer(look, 20) : done(item.box.textContent.replace(/\u00A0/g, " "));
	})()),
	undo: (item) => {
		const button = item.box.querySelectorAll("button").filter((one) => one.textContent === "Undo")[0];
		if (!button) { return Promise.resolve("no Undo: " + item.box.textContent); }
		button.dispatchEvent(new Event("click"));
		return page.done(item);
	},
	type: (node, text) => {
		hand(node, "mousedown");
		node.focus();
		hand(node, "keydown");
		node.value = text;
		hand(node, "input");
	},
	press: (node) => { hand(node, "pointerdown"); hand(node, "mousedown"); node.focus(); }
};

module.exports = page;
