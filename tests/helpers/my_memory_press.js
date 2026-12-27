/**
 * Pinegrap - Enterprise Website Platform
 *
 * "My memory" of an assistant's window (pg_assistant_memory.js) and the name
 * of a written record on its decided line (pg_assistant_ask.js), run in node
 * on small_document.js. Prints one JSON object, a key a rule that holds;
 * argv: the folder of the scripts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
"use strict";

var fs = require("fs");
var small = require("./small_document.js");
var window = small.window;
var El = small.El;
var out = {};
var heard = {};
var said = [];
var tab = null;

small.document.addEventListener = function (name, run) { (heard[name] = heard[name] || []).push(run); };
small.document.dispatchEvent = function (event) { (heard[event.type] || []).forEach(function (run) { run(event); }); };
window.CustomEvent = function (type, more) { this.type = type; this.detail = more.detail; };
window.BroadcastChannel = function () { tab = this; this.postMessage = function (data) { said.push(data); }; };

["pg_assistant_memory", "pg_assistant_ask"].forEach(function (name) {
    new Function("window", "document", fs.readFileSync(process.argv[2] + "/" + name + ".js", "utf8"))(window, small.document);
});

function menu() {
    var box = new El("div");
    small.document.body.appendChild(box);

    return box;
}

function press(on) {
    small.document.dispatchEvent(new window.CustomEvent("pg-assistant-memory", {detail: {on: on}}));
}

var memory = {on: true, label: "My memory", paused: "Paused", url: "/pinegrap/workspace.php?view=home&panel=memory&tab=mine"};
var head = menu();
window.pgAssistantMemory.attach({menu: head, memory: memory});
var pill = head.querySelector(".pg-pill");
out.on_says_nothing = pill.hidden === true;
out.opens_a_tab_of_its_own = head.querySelector("a").href === memory.url && head.querySelector("a").target === "_blank";

press(false);
out.off_says_paused = pill.hidden === false && pill.textContent === "Paused";
out.other_tabs_told = said.length === 1 && said[0].on === false;

// Drawn again with what the talk was given: still paused, and one link.
window.pgAssistantMemory.attach({menu: head, memory: memory});
out.drawn_again = head.querySelectorAll("a").length === 1 && head.querySelector(".pg-pill").hidden === false;

// Pressed in another tab: followed here, and not sent on again.
tab.onmessage({data: {on: true}});
out.follows_other_tab = head.querySelector(".pg-pill").hidden === true && said.length === 1;

var card = window.pgAssistantAsk.card({kind: "change", id: 1, icon: "bi-journal-bookmark", title: "Memory", decided: {icon: "bi-check2", name: "Short titles", record: "/r", text: "Added to memory", ways: []}});
var link = card.querySelector("a");
out.title_is_a_link = !!link && link.href === "/r" && link.textContent === "Short titles" && link.getAttribute("data-pg-memory") === "";
out.said_once = card.querySelector("p").textContent.split("Short titles").length === 2;

process.stdout.write(JSON.stringify(out));
