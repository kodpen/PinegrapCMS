/**
 * Pinegrap - Enterprise Website Platform
 *
 * The switch "Read my plans" of a person's own talk with Pinegrap AI
 * (window.pgAssistantPlans.attach(), called by pgAssistantTalk.mount()
 * where the talk's data carries `plans`): a checked item with its help line
 * in the head menu of the panel's Assistant column (.pg-assistant-more) and
 * of the talk in the Workspace (.ws-head-assistant), and, while it is on,
 * the pill "Reading my plans" with Stop in the Context row of every place
 * that draws the talk. mount() calls detach() before it draws a talk into a
 * holder again, so the talk before it leaves nothing there.
 *
 * Off until the person turns it on; the session keeps it (api.php
 * assistant_talk_plans, includes/workspace/ai_own_plans.php), so nothing is
 * decided here. Every open tab follows the kept answer (BroadcastChannel
 * "pg_assistant_plans").
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // The talks drawn on this page; one taken off the page is dropped.
    var views = [];
    var tabs = null;

    try {
        tabs = window.BroadcastChannel ? new BroadcastChannel("pg_assistant_plans") : null;
    } catch (e) {
        tabs = null;
    }

    function show(on) {
        views = views.filter(function (view) {
            return view.holder.isConnected && view.current();
        });
        views.forEach(function (view) {
            view.set(on);
        });
    }

    if (tabs) {
        tabs.onmessage = function (event) {
            show(!!(event.data && event.data.on));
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

    // The head's menu: the column's inside the holder, the Workspace's
    // before it; null where the talk has none (the canvas's tab).
    function menuOf(opts) {
        var head = (opts.place === "workspace") && opts.holder.parentNode
            ? opts.holder.parentNode.querySelector(".ws-head-assistant") : null;

        return head ? head.querySelector(".menu") : opts.holder.querySelector(".pg-assistant-more .menu");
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

    // opts: holder, place, plans (on, label, help, reading, stop), send.
    function attach(opts) {
        var words = opts.plans;
        var on = !!words.on;
        var menu = menuOf(opts);
        var item = null;
        var pill = null;

        if (menu) {
            item = el("button", "menu-item");
            item.type = "button";
            item.setAttribute("role", "menuitemcheckbox");
            item.setAttribute("data-pg-assistant-plans", "");
            var content = el("span", "menu-item-content pg-assistant-plans-text");
            content.appendChild(el("span", "", words.label));
            content.appendChild(el("span", "menu-item-description", words.help));
            // The Workspace's menu names each row with an icon, the column's
            // with words alone.
            if (menu.tagName === "UL") {
                item.appendChild(icon("bi-calendar-check align-self-start me-1"));
            }
            item.appendChild(content);
            item.appendChild(icon("bi-check-lg menu-item-check"));
            item.addEventListener("click", function () {
                turn(!on);
            });

            if (menu.tagName === "UL") {
                var line = el("li");
                line.setAttribute("role", "none");
                line.appendChild(item);
                menu.appendChild(line);
            } else {
                menu.appendChild(item);
            }

            // Before the first line the Workspace's menu held nothing to
            // press: it opens for the switch, New conversation still not.
            var toggle = menu.parentNode.querySelector("[data-bs-toggle=menu]");
            if (toggle && toggle.disabled) {
                Array.prototype.forEach.call(menu.querySelectorAll(".menu-item"), function (other) {
                    other.disabled = (other !== item);
                    if (other !== item) {
                        // Its link colour would hide that it is disabled.
                        other.classList.add("disabled");
                        other.classList.remove("pg-link-body-emphasis");
                    }
                });
                toggle.disabled = false;
            }
        }

        function draw() {
            if (item) {
                item.setAttribute("aria-checked", on ? "true" : "false");
                item.classList.toggle("selected", on);
            }
            if (!on) {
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

            var box = rowOf(opts.holder);
            pill = el("div", "pg-assistant-reading-plans");
            pill.appendChild(el("span", "pg-pill pg-tone-teal", words.reading));
            var stop = el("button", "pg-button pg-button-quiet pg-button-sm no-popover", words.stop);
            stop.type = "button";
            stop.setAttribute("aria-label", words.stop + ": " + words.reading);
            stop.addEventListener("click", function () {
                var field = opts.holder.querySelector(".pg-assistant-foot textarea");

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

            show(asked);
            opts.send({action: "assistant_talk_plans", on: asked ? 1 : 0}).done(function (answer) {
                var kept = (answer && answer.status === "success" && answer.data) ? !!answer.data.on : before;

                // A later press has its own answer coming.
                if (on === asked) {
                    show(kept);
                    if (tabs) {
                        tabs.postMessage({on: kept});
                    }
                }
            }).fail(function () {
                if (on === asked) {
                    show(before);
                }
            });
        }

        // The newest talk drawn into a holder is its one (detach()).
        opts.holder.pgAssistantPlans = words;
        views.push({
            holder: opts.holder,
            current: function () {
                return opts.holder.pgAssistantPlans === words;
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
