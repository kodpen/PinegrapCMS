/**
 * Pinegrap - Enterprise Website Platform
 *
 * The page change box of a channel's answer (designNode() of workspace.js)
 * on small_document.js, its server answered by hand: "Apply to the page"
 * refused. Prints one JSON object; argv: the folder of the scripts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
"use strict";

var small = require("./small_document.js");
var document = small.document;
var source = require("fs").readFileSync(process.argv[2] + "/workspace.js", "utf8");
var from = source.indexOf("        designNode: function (message) {");
var body = source.slice(from, source.indexOf("\n        },\n", from)).replace("designNode: function", "return function") + "\n}";
var out = {sent: 0, told: 0, synced: 0};

function el(tag, className, text) {
    var node = document.createElement(tag);
    node.className = className || "";
    if (text) { node.textContent = text; }
    return node;
}

var designNode = new Function("document", "el", "t", "icon", "button", "ask", "api", "toast", "fail", "proposerText", body)(
    document, el, function (key, count) { return key + (count === undefined ? "" : ":" + count); }, function (name) { return el("i", name); },
    function (className, label) { return el("button", className, label); },
    function () { return Promise.resolve(true); },
    function () { out.sent++; return Promise.reject(new Error("held")); },
    function () {}, function () { out.told++; }, function () { return ""; });

document.body.appendChild(designNode.call({channel: null, sync: function () { out.synced++; }}, {design: [
    {id: 7, status: "pending", can_apply: true, can_dismiss: true, ops_count: 1}, {id: 8, status: "dismissed", ops_count: 3}
]}));
out.counted = document.body.querySelectorAll(".ws-change-type").map(function (one) { return one.textContent; });

var buttons = document.body.querySelectorAll("button");
buttons[0].focus();
buttons[0].click();
// A button switched off loses the focus in a browser.
Promise.resolve().then(function () { document.activeElement = document.body; });

setTimeout(function () {
    out.buttons = buttons.length;
    out.on_again = buttons.every(function (one) { return !one.disabled; });
    out.focus_back = document.activeElement === buttons[0];
    console.log(JSON.stringify(out));
}, 20);
