/**
 * Pinegrap - Enterprise Website Platform
 *
 * The assistant's talk run in node on small_document.js, its server
 * answered by hand: what a press on a card leaves on the screen when the
 * talk is drawn again before it is answered. Prints one JSON object, a key a
 * scenario; argv: the folder of the scripts.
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

// Timers run by hand: tick() runs those that are due.
var timers = [];
window.setTimeout = function (run, ms) { timers.push({run: run, ms: ms || 0}); return timers.length; };
window.clearTimeout = function (n) { if (timers[n - 1]) { timers[n - 1].run = null; } };
function tick(ms) {
    timers.slice().forEach(function (one) {
        if (one.run && one.ms <= ms) { var run = one.run; one.run = null; run(); }
    });
}

["pg_assistant_ask", "pg_assistant_cards", "pg_assistant_talk"].forEach(function (name) {
    new Function("window", "document", "pgAssistantCards", "setTimeout", "clearTimeout", fs.readFileSync(process.argv[2] + "/" + name + ".js", "utf8"))(
        window, small.document, undefined, window.setTimeout, window.clearTimeout);
});

function settle() { return new Promise(function (done) { setTimeout(done, 5); }); }
function copy(value) { return JSON.parse(JSON.stringify(value)); }

function card(id, status, more) {
    return Object.assign({id: id, status: status, ask: "change", action: "", kind: "Order", name: "Order " + id, rows: [], does: "",
        line: (status === "pending") ? "" : "Applied by Zehra", can_apply: status === "pending", can_dismiss: status === "pending"}, more || {});
}

function answer(id, cards, more) {
    return Object.assign({id: id, mine: false, day: "d", day_label: "Today", html: "Answer " + id, cards: cards, bulk: null, links: [], steps: []}, more || {});
}

// A talk on the page: its lines, what it sent, and its server's answers.
function talk(lines) {
    var holder = new El("div");
    ["about", "talk", "foot"].forEach(function (name) { var part = new El("div"); part.className = "pg-assistant-" + name; holder.appendChild(part); });
    small.document.body.textContent = "";
    small.document.body.appendChild(holder);
    var sent = [];
    var none = {request_id: 0, stamp: "0", total: 0, more: false, items: []};
    var mounted = window.pgAssistantTalk.mount(holder, {assistant: "claude", assistants: [{key: "claude", name: "Claude"}], lines: copy(lines), questions: none, floor: 0,
        words: {apply: "Apply", dismiss: "Dismiss", undo: "Undo", apply_all: "Apply all ({n})", dismiss_all: "Dismiss all", failed: "Failed", leave_ask: "Leave?", leave_line: "All", leave_job: "For this job", leave_no: "No"}}, {
        send: function (request) {
            var one = {request: request, done: [], fail: [], always: []};
            sent.push(one);
            ["done", "fail", "always"].forEach(function (name) {
                one[name + "It"] = one[name];
                one[name] = function (run) { one[name + "It"].push(run); return one; };
            });
            one.answers = function (data) {
                one.doneIt.forEach(function (run) { run(data); });
                one.alwaysIt.forEach(function (run) { run(data); });
            };
            return one;
        }
    });

    return {
        holder: holder,
        sent: sent,
        enter: function () { mounted.resume(); },
        last: function (action) { return sent.filter(function (one) { return one.request.action === action; }).pop(); },
        // The sync under way answers with these lines as they stand.
        sync: function (again, more) {
            this.last("assistant_talk_sync").answers({status: "success", data: Object.assign({floor: 0, running: false, lines: [], again: copy(again), work: [], questions: none}, more || {})});
        },
        press: function (text) { this.button(text).click(); },
        button: function (text) { return holder.querySelectorAll("button").filter(function (b) { return b.textContent === text; })[0]; },
        shows: function (text) { return holder.textContent.indexOf(text) >= 0; }
    };
}

var OTHER = answer(1, [card(5, "pending")]);
var OTHER_AFTER = answer(1, [card(5, "applied")]);

async function run() {
    // Entered with nothing new: the drawn card stays the same node.
    var t = talk([answer(2, [card(12, "pending")])]);
    var node = t.holder.querySelector('[data-change="12"]');
    t.enter();
    t.sync([answer(2, [card(12, "pending")])]);
    out.nothing_new_keeps = node.isConnected;

    // A question that came meanwhile is something new.
    t.enter();
    t.sync([answer(2, [card(12, "pending")])], {questions: {request_id: 3, stamp: "1", total: 1, more: false, items: [{poll_id: 1, message_id: 3}]}});
    out.question_draws = !node.isConnected;

    // Pressed, drawn again, then answered.
    t = talk([OTHER, answer(2, [card(12, "pending")])]);
    node = t.holder.querySelector('[data-change="12"]');
    t.enter();
    node.querySelectorAll("button")[0].click();
    t.sync([OTHER_AFTER, answer(2, [card(12, "pending")])]);
    var fresh = t.holder.querySelector('[data-change="12"]');
    out.drawn_again = !node.isConnected && fresh.isConnected;
    out.buttons_off = fresh.querySelectorAll("button").every(function (b) { return b.disabled; });
    t.last("assistant_talk_decide").answers({status: "success", data: {card: card(12, "applied"), bulk: null}});
    await settle();
    out.applied_shown = t.holder.querySelector('[data-change="12"]').textContent.indexOf("Applied by Zehra") >= 0;
    out.applied_no_button = !t.button("Apply");
    out.focus_on_card = t.holder.querySelector('[data-change="12"]').contains(small.document.activeElement);

    // What its write had to say stays on the applied card, as text, also
    // when the talk is drawn again, and is read with the button in focus.
    t = talk([OTHER, answer(2, [card(31, "pending")])]);
    t.enter();
    t.press("Apply");
    t.last("assistant_talk_decide").answers({status: "success", data: {card: card(31, "applied", {said: [{text: "5 units <b>went</b>."}, {text: "Bookings.", label: "Open", url: "/b"}]}), bulk: null}});
    await settle();
    var lines = function () { return t.holder.querySelector('[data-change="31"]').querySelectorAll("li").map(function (one) { return one.textContent; }).join("|"); };
    out.said_shown = lines();
    out.said_read = !!small.document.activeElement.getAttribute("aria-describedby");
    t.sync([OTHER_AFTER, answer(2, [card(31, "applied")])]);
    out.said_kept = lines();
    t.enter();
    t.sync([OTHER, answer(2, [card(31, "undone")])]);
    out.said_gone_undone = lines();

    // Undone on a page opened since: what undoing it said is read out too,
    // and nothing is where it said nothing.
    var undoes = async function (id, before, after) {
        t = talk([OTHER, answer(2, [card(id, "applied", Object.assign({can_undo: true}, before))])]);
        t.enter();
        t.press("Undo");
        await settle();
        t.last("assistant_talk_decide").answers({status: "success", data: {card: card(id, "undone", after), bulk: null}});
        await settle();
        return small.document.activeElement.getAttribute("aria-describedby") || "";
    };
    out.undo_read = await undoes(33, {}, {said: [{text: "The order stays cancelled."}]});
    out.undo_silent = await undoes(34, {said: [{text: "5 units went."}]}, {});

    // Refused: the sentence stands on the card on the screen.
    t = talk([OTHER, answer(2, [card(12, "pending")])]);
    t.enter();
    t.holder.querySelector('[data-change="12"]').querySelectorAll("button")[1].click();
    t.sync([OTHER_AFTER, answer(2, [card(12, "pending")])]);
    t.last("assistant_talk_decide").answers({status: "error", message: "Not yours"});
    await settle();
    out.refusal_shown = t.shows("Not yours") && !t.button("Apply").disabled;

    // Asked first; drawn again while the question stands, then pressed.
    var yes;
    window.pgConfirm = function () { return new Promise(function (done) { yes = done; }); };
    t = talk([OTHER, answer(2, [card(12, "pending", {confirm: "Sure?"})])]);
    t.enter();
    t.holder.querySelector('[data-change="12"]').querySelectorAll("button")[0].click();
    t.sync([OTHER_AFTER, answer(2, [card(12, "pending", {confirm: "Sure?"})])]);
    yes(true);
    await settle();
    out.asked_off = t.button("Apply").disabled;
    t.last("assistant_talk_decide").answers({status: "success", data: {card: card(12, "applied"), bulk: null}});
    await settle();
    out.asked_shown = !t.button("Apply");

    // Asked with the card's sentence and refused: nothing is sent, and the
    // card waits as before. One with nothing to ask is sent at once.
    var asked = [];
    window.pgConfirm = function (ask) { asked.push([ask.title, ask.message, ask.variant].join("/")); return new Promise(function (done) { yes = done; }); };
    t = talk([answer(2, [card(12, "pending", {confirm: "It cannot be undone.", warning: "It cannot be undone."}), card(13, "pending"), card(14, "pending", {confirm: "All 3?"})])]);
    var both = t.holder.querySelectorAll("button").filter(function (b) { return b.textContent === "Apply"; });
    both[0].click();
    out.asks_sentence = asked.join("|");
    yes(false);
    both[2].click();
    out.asks_bulk = asked[1];
    yes(false);
    await settle();
    out.refused_sends_nothing = !t.last("assistant_talk_decide") && !both[0].disabled;
    both[1].click();
    out.plain_sent_at_once = (asked.length === 2) && !!t.last("assistant_talk_decide");

    // One row of a card of work: asked with the row's own sentence, a no
    // sends nothing; a row with none, and one taken out, go at once.
    var rows = [{row: 1, label: "#1760", to: "Invoice", asks: "It stays issued."}, {row: 2, label: "#1762", to: "Invoice", asks: "It stays issued."}, {row: 3, label: "Task", to: "New"}];
    asked = [];
    t = talk([answer(2, [card(21, "pending", {take_out: true, each: true, rows: rows})])]);
    var takes = t.holder.querySelectorAll("button").filter(function (b) { return !b.textContent; });
    takes[0].click();
    out.row_asks = asked.join("|");
    out.row_waits = !t.last("assistant_talk_decide");
    yes(false);
    await settle();
    out.row_no_sends_nothing = !t.last("assistant_talk_decide") && !takes[0].disabled;
    takes[0].click();
    if (asked.length === 2) {
        yes(true);
    }
    await settle();
    out.row_yes_sends = (t.last("assistant_talk_decide") || {request: {}}).request.decision;
    [[1, "row_out_at_once", 22], [4, "row_plain_at_once", 23]].forEach(function (one) {
        t = talk([answer(2, [card(one[2], "pending", {take_out: true, each: true, rows: rows})])]);
        t.holder.querySelectorAll("button").filter(function (b) { return !b.textContent; })[one[0]].click();
        out[one[1]] = (t.last("assistant_talk_decide") || {request: {}}).request.decision;
    });

    // "Apply all", and the row under a single press.
    var two = answer(2, [card(12, "pending"), card(13, "pending")], {bulk: {apply: 2, dismiss: 2}});
    t = talk([OTHER, two]);
    t.enter();
    t.press("Apply all (2)");
    yes(true);
    await settle();
    t.sync([OTHER_AFTER, two]);
    out.all_off = t.button("Apply all (2)").disabled && t.button("Apply").disabled;
    t.last("assistant_talk_decide").answers({status: "success", data: {cards: [card(12, "applied"), card(13, "applied")], bulk: null, sentence: "2 applied."}});
    await settle();
    out.all_shown = t.shows("2 applied.") && !t.button("Apply") && !t.button("Apply all (2)");

    t = talk([OTHER, two]);
    t.enter();
    t.holder.querySelector('[data-change="12"]').querySelectorAll("button")[0].click();
    t.sync([OTHER_AFTER, two]);
    t.last("assistant_talk_decide").answers({status: "success", data: {card: card(12, "applied"), bulk: null}});
    await settle();
    out.row_follows = !t.button("Apply all (2)") && !!t.button("Apply");

    // A job's leave, refused after a redraw.
    var leave = answer(2, [card(12, "pending")], {leave: {state: "ask", request: 7}});
    t = talk([OTHER, leave]);
    t.enter();
    t.press("For this job");
    t.sync([OTHER_AFTER, leave]);
    out.leave_off = t.button("For this job").disabled;
    t.last("assistant_talk_leave").answers({status: "error", message: "Too late"});
    await settle();
    out.leave_said = t.shows("Too late") && !t.button("For this job").disabled;

    // A bulk change drawn again goes on with its slices, one call at a time.
    var step = answer(2, [card(12, "applied", {step: true, line: "1 of 3"})]);
    t = talk([OTHER, step]);
    t.enter();
    t.sync([OTHER_AFTER, step]);
    tick(800);
    out.slice_asked = t.sent.filter(function (one) { return one.request.decision === "step"; }).length;
    t.enter();
    t.sync([answer(1, [card(5, "undone")]), step]);
    tick(800);
    out.slice_one_call = t.sent.filter(function (one) { return one.request.decision === "step"; }).length;
    t.last("assistant_talk_decide").answers({status: "success", data: {card: card(12, "applied", {step: true, line: "2 of 3"}), bulk: null}});
    await settle();
    tick(800);
    out.slice_next = t.sent.filter(function (one) { return one.request.decision === "step"; }).length;

    console.log(JSON.stringify(out));
}

run().catch(function (error) {
    out.error = error.message;
    console.log(JSON.stringify(out));
});
