/**
 * Pinegrap - Enterprise Website Platform
 *
 * "My memory" in the head of a window a person asks an assistant in
 * (window.pgAssistantMemory.attach(), called by pgAssistantTalk.mount() and
 * by the Studio's Assistant tab): a link to the Memory screen on the
 * person's own tab, with "Paused" at its end while "Use my memory" is off.
 * Where the page has the Memory screen (workspace_memory.js) the link opens
 * it in place; elsewhere it is followed in a tab of its own, as the screen
 * may hold unsaved work.
 *
 * The switch is on the Memory screen, which says each press with the
 * document's event "pg-assistant-memory" ({on}); every open tab of this
 * browser follows it over a BroadcastChannel.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // The panel's bundle and the Studio's both carry this file.
    if (window.pgAssistantMemory) {
        return;
    }

    var EVENT = "pg-assistant-memory";
    // What the windows were given, kept as the switch stands: a link drawn
    // again says so too.
    var given = [];
    var pills = [];
    var tabs = null;

    function show(on) {
        given.forEach(function (memory) {
            memory.on = on;
        });
        pills = pills.filter(function (pill) {
            return pill.isConnected;
        });
        pills.forEach(function (pill) {
            pill.hidden = on;
        });
    }

    document.addEventListener(EVENT, function (event) {
        show(event.detail.on);
        if (tabs && !event.detail.heard) {
            tabs.postMessage({on: event.detail.on});
        }
    });

    try {
        tabs = window.BroadcastChannel ? new window.BroadcastChannel("pg_assistant_memory") : null;
    } catch (e) {
        tabs = null;
    }
    if (tabs) {
        tabs.onmessage = function (event) {
            document.dispatchEvent(new window.CustomEvent(EVENT, {detail: {on: !!(event.data && event.data.on), heard: true}}));
        };
    }

    // opts: menu (the head's menu; the opened Context where a window has
    // none; the place of the Studio's switches),
    // memory (on, label, paused, url).
    function attach(opts) {
        var old = opts.menu.querySelector("[data-pg-memory]");
        var link = document.createElement("a");
        var label = document.createElement("span");
        var pill = document.createElement("span");

        if (old) {
            old.remove();
        }

        link.className = "menu-item pg-assistant-memory";
        link.href = opts.memory.url;
        link.setAttribute("data-pg-memory", "");
        link.target = "_blank";
        link.rel = "noopener";
        label.textContent = opts.memory.label;
        pill.className = "pg-pill";
        pill.textContent = opts.memory.paused;
        pill.hidden = opts.memory.on;
        link.appendChild(label);
        link.appendChild(document.createTextNode(" "));
        link.appendChild(pill);
        opts.menu.appendChild(link);
        pills.push(pill);
        if (given.indexOf(opts.memory) < 0) {
            given.push(opts.memory);
        }
    }

    window.pgAssistantMemory = {attach: attach};
})();
