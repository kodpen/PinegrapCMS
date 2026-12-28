/**
 * Pinegrap - Enterprise Website Platform
 *
 * The switch "Read my plans" of a person's own talk with Pinegrap AI
 * (window.pgAssistantPlans.attach(), called by pgAssistantTalk.mount()
 * where the talk's data carries `plans`): a checked item with its help line
 * in the head menu of the panel's Assistant column (.pg-assistant-more),
 * and, while it is on, the pill "Reading my plans" with Stop in the Context row of every place
 * that draws the talk. mount() calls detach() before it draws a talk into a
 * holder again, so the talk before it leaves nothing there. The Page Design
 * Studio's tab (designer_ai.js) names its own places: the switch under
 * Context and the pill below it.
 *
 * Off until the person turns it on; the session keeps it (api.php
 * assistant_talk_plans, includes/workspace/ai_own_plans.php), so nothing is
 * decided here. Every open tab follows the kept answer (BroadcastChannel
 * "pg_assistant_plans").
 *
 * The switch "Look in my past conversations" of every assistant's talk
 * (`past` of the talk's data, includes/workspace/assistant_past.php) is the
 * same item with an action of its own, kept with the person's profile; it
 * has no pill.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // Two bundles of one page may carry this file: one switch, one channel.
    if (window.pgAssistantPlans) {
        return;
    }

    // The talks drawn on this page; one taken off the page is dropped.
    var views = [];
    var tabs = null;
    var PLANS = "assistant_talk_plans";

    try {
        tabs = window.BroadcastChannel ? new BroadcastChannel("pg_assistant_plans") : null;
    } catch (e) {
        tabs = null;
    }

    function show(on, action) {
        views = views.filter(function (view) {
            return view.holder.isConnected && view.current();
        });
        views.forEach(function (view) {
            if (view.action === action) {
                view.set(on);
            }
        });
    }

    if (tabs) {
        tabs.onmessage = function (event) {
            show(!!(event.data && event.data.on), (event.data && event.data.action) || PLANS);
        };
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);

        if (className) {
            node.className = className;
        }
        if (text) {
            node.textContent = text;
        }

        return node;
    }

    function icon(className) {
        var node = el("i", "bi " + className);
        node.setAttribute("aria-hidden", "true");

        return node;
    }

    // The Context row, or one of the pill's own where the talk draws none.
    function rowOf(holder) {
        var row = holder.querySelector(".pg-assistant-context");

        if (!row) {
            row = el("div", "pg-assistant-context");
            row.pgAssistantPlansOwn = true;
            row.hidden = true;
            holder.insertBefore(row, holder.firstChild);
        }

        return row;
    }

    // opts: holder, plans (on, label, help, reading, stop, action), send. The head's
    // menu is the column's; the canvas's tab has none. A holder that is no
    // column gives its places: menu (the switch), row (the pill) and field, and post,
    // a Promise of the answer's data, for send.
    function attach(opts) {
        var words = opts.plans;
        var on = !!words.on;
        var action = words.action || PLANS;
        var menu = opts.menu || opts.holder.querySelector(".pg-assistant-more .menu");
        var item = null;
        var pill = null;

        if (menu) {
            item = el("button", "menu-item");
            item.type = "button";
            item.setAttribute("role", opts.menu ? "switch" : "menuitemcheckbox");
            item.setAttribute("data-pg-assistant-plans", "");
            var content = el("span", "menu-item-content pg-assistant-plans-text");
            content.appendChild(el("span", "", words.label));
            content.appendChild(el("span", "menu-item-description", words.help));
            item.appendChild(content);
            item.appendChild(icon("bi-check-lg menu-item-check"));
            item.addEventListener("click", function () {
                turn(!on);
            });

            menu.appendChild(item);
        }

        function draw() {
            if (item) {
                item.setAttribute("aria-checked", on ? "true" : "false");
                item.classList.toggle("selected", on);
            }
            if (!on || !words.reading) {
                if (pill) {
                    var row = pill.parentNode;
                    pill.remove();
                    pill = null;
                    if (row && !row.firstElementChild) {
                        row.hidden = true;
                    }
                }
                return;
            }
            if (pill) {
                return;
            }

            var box = opts.row || rowOf(opts.holder);
            pill = el("div", "pg-assistant-reading-plans");
            pill.appendChild(el("span", "pg-pill pg-tone-teal", words.reading));
            var stop = el("button", "pg-button pg-button-quiet pg-button-sm no-popover", words.stop);
            stop.type = "button";
            stop.setAttribute("aria-label", words.stop + ": " + words.reading);
            stop.addEventListener("click", function () {
                var field = opts.field || opts.holder.querySelector(".pg-assistant-foot textarea");

                turn(false);
                if (field) {
                    field.focus();
                }
            });
            pill.appendChild(stop);
            box.insertBefore(pill, box.querySelector(".pg-assistant-context-row"));
            box.hidden = false;
        }

        // Drawn at once, then as the session kept it: a keep that failed
        // shows the switch as it was.
        function turn(asked) {
            var before = on;

            show(asked, action);
            var request = {action: action, on: asked ? 1 : 0};

            function came(data) {
                var kept = data ? !!data.on : before;

                // A later press has its own answer coming.
                if (on === asked) {
                    show(kept, action);
                    if (tabs) {
                        tabs.postMessage({on: kept, action: action});
                    }
                }
            }

            function lost() {
                if (on === asked) {
                    show(before, action);
                }
            }

            if (opts.post) {
                opts.post(request).then(came, lost);
                return;
            }
            opts.send(request).done(function (answer) {
                came((answer && answer.status === "success") ? answer.data : null);
            }).fail(lost);
        }

        // The newest talk drawn into a holder is its one (detach()).
        opts.holder.pgAssistantPlans = opts.holder.pgAssistantPlans || {};
        opts.holder.pgAssistantPlans[action] = words;
        views.push({
            action: action,
            holder: opts.holder,
            current: function () {
                return (opts.holder.pgAssistantPlans || {})[action] === words;
            },
            set: function (value) {
                on = value;
                draw();
            }
        });
        draw();
    }

    // The holder is about to be drawn again, perhaps with a talk that has no
    // switch (Claude's): the talk before it follows the switch no more, and
    // its pill goes, with the row made for it.
    function detach(holder) {
        var pill = holder.querySelector(".pg-assistant-reading-plans");
        var row = holder.querySelector(".pg-assistant-context");

        holder.pgAssistantPlans = null;
        if (pill) {
            pill.remove();
        }
        if (row && row.pgAssistantPlansOwn) {
            row.remove();
        }
    }

    window.pgAssistantPlans = {attach: attach, detach: detach};
})();
