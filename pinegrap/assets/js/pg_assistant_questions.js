/**
 * Pinegrap - Enterprise Website Platform
 *
 * The questions an assistant asks its person before a job, as a stack of
 * cards over the writing box of their talk. The cards are the channel's
 * (window.pgQuestionStack, pg_question_stack.js); what is the talk's own
 * stands here: a choice sends nothing and brings the next question, the
 * answers are kept over a reload, and one Send takes them all.
 *
 * window.pgAssistantQuestions(host) answers {take, line, stamp}. host:
 * words, key (the talk's own name on this screen), log (the scrolling
 * talk), foot (the stack stands first in it), field, plain (a
 * line's text without its markup), send (a function given {request_id,
 * answers, skip; watch, place and what was read for a yes to the question
 * about the screen} and answering a jQuery promise), screen (called with that
 * yes, "watch" or "picture", in the press; a promise of {fields, done(on)} or
 * null) and place where the screen has the switch, sent (told the data of a
 * Send the server took) and look (reads the talk again: a refused Send's
 * questions may have been answered elsewhere).
 * take(given, quietly) draws the questions the server gave, null for
 * unchanged; line(item) answers the node of an answered question's line.
 *
 * pg_assistant_talk.js fetches this file the first time a talk has a
 * question or the line of an answer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // The answers not sent yet, by the request that asks, in the tab's own
    // storage.
    var KEPT = "pg-assistant-answers:";
    var words = {};
    var parts = null;
    var uid = 0;

    // Is a question answered: a choice, or words of the person's own? Pure.
    function answered(draft) {
        return !!draft && ((draft.ticks || []).length > 0 || String(draft.words || "").trim() !== "");
    }

    // The next question without an answer after the one in front, going
    // round to the first; 0 when each has one. Pure.
    function nextOpen(ids, front, drafts) {
        var at = ids.indexOf(front);

        return ids.slice(at + 1).concat(ids.slice(0, at + 1)).filter(function (id) {
            return !answered(drafts[id]);
        })[0] || 0;
    }

    // What the one Send carries: each answered question with its choices
    // and, for the person's own words, its "Other". Pure.
    function answersOf(items, drafts) {
        return items.filter(function (item) {
            return answered(drafts[item.poll_id]);
        }).map(function (item) {
            var draft = drafts[item.poll_id];
            var own = String(draft.words || "").trim();
            var other = item.message.poll.options.filter(function (option) {
                return option.other;
            })[0];

            return {
                poll_id: item.poll_id,
                option_ids: (draft.ticks || []).concat((own && other) ? [other.id] : []),
                other_text: own
            };
        });
    }

    // The yes to the question about the screen among the answers going:
    // "watch", "picture", or "". screen: its two option ids. Pure.
    function screenYes(answers, screen) {
        var ticked = (screen && answers[0] && answers[0].option_ids) || [];

        return (screen && ticked.indexOf(screen.picture) >= 0) ? "picture" : ((screen && ticked.indexOf(screen.watch) >= 0) ? "watch" : "");
    }

    // A question's layout here: the click ticks, and the one Send answers, for
    // a question without words of the person's own too. Pure.
    function ticked(layout) {
        layout.direct = false;
        layout.send = layout.can_answer;

        return layout;
    }

    // How high the card may stand in a talk's column, narrower than a
    // channel's: two thirds of it, as the job waits for nothing else. Pure.
    function stackRoom(room) {
        return {max: Math.max(180, Math.min(Math.round(room * .68), room - 110)), folds: room < 330};
    }

    function t(key) {
        var text = Object.prototype.hasOwnProperty.call(words, key) ? words[key] : "";

        Array.prototype.slice.call(arguments, 1).forEach(function (value, index) {
            text = text.split("{" + (index + 1) + "}").join(String(value));
        });

        return text;
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);

        node.className = className || "";
        node.textContent = (text === undefined || text === null) ? "" : String(text);

        return node;
    }

    function icon(name, extra) {
        var node = el("i", "bi " + name + (extra ? " " + extra : ""));

        node.setAttribute("aria-hidden", "true");

        return node;
    }

    // The page's helpers as pg_question_stack.js takes them.
    function kit() {
        return {
            t: t,
            el: el,
            icon: icon,
            button: function (className, label, iconName, title) {
                var node = el("button", className);

                node.type = "button";
                if (iconName) {
                    node.appendChild(icon(iconName));
                }
                node.appendChild(document.createTextNode(label || ""));
                if (title) {
                    node.title = title;
                    node.setAttribute("aria-label", title);
                }

                return node;
            },
            clear: function (node) {
                node.textContent = "";

                return node;
            },
            // The server's markup of a line (ws_render_body()).
            setHtml: function (node, markup) {
                node.innerHTML = markup || "";

                return node;
            },
            nextId: function (prefix) {
                uid += 1;

                return "pg-" + prefix + uid;
            },
            playMotion: function (node, className) {
                if (node) {
                    node.classList.remove(className);
                    void node.offsetWidth;
                    node.classList.add(className);
                }
            },
            viewImages: function (images, start) {
                if (window.pgLightbox && typeof window.pgLightbox.open === "function") {
                    window.pgLightbox.open(images, start || 0);
                } else {
                    window.open(images[start || 0].src, "_blank", "noopener");
                }
            },
            showOffcanvas: function (node) {
                pgUI.drawer.show(node);
            },
            hideOffcanvas: function (node, then) {
                if (!pgUI.drawer.find(node)) {
                    then();
                    return;
                }
                pgUI.drawer.hide(node).then(function () {
                    then();
                });
            },
            touchScreen: function () {
                return !!(window.matchMedia && window.matchMedia("(pointer: coarse)").matches);
            },
            focusIsLost: function () {
                var active = document.activeElement;

                return !active || (active === document.body) || !active.isConnected;
            }
        };
    }

    function stored(id, value) {
        try {
            if (value === undefined) {
                return JSON.parse(window.sessionStorage.getItem(KEPT + id) || "null") || {};
            }
            if (value) {
                window.sessionStorage.setItem(KEPT + id, JSON.stringify(value));
            } else {
                window.sessionStorage.removeItem(KEPT + id);
            }
        } catch (ignore) {
            // Kept for this page only (the drafts themselves).
        }

        return {};
    }

    window.pgAssistantQuestions = function (host) {
        words = host.words || words;
        parts = parts || window.pgQuestionStack(kit());

        var drafts = parts.drafts;
        var sending = false;
        var round = 0;
        var screen = null;
        var view = Object.create(parts.methods);

        function ids() {
            return view.questions.items.map(function (item) {
                return item.poll_id;
            });
        }

        // While the Send is on its way every card is off.
        function busy(on) {
            sending = on;
            ids().forEach(function (id) {
                if (on) {
                    parts.busy[id] = true;
                } else {
                    delete parts.busy[id];
                }
            });
        }

        function keep() {
            var kept = {};
            var any = false;

            ids().forEach(function (id) {
                if (answered(drafts[id])) {
                    kept[id] = {ticks: drafts[id].ticks, words: drafts[id].words};
                    any = true;
                }
            });
            stored(round, any ? kept : null);
        }

        function post(skip) {
            if (sending) {
                return;
            }

            var request = {request_id: round, answers: answersOf(view.questions.items, drafts), skip: skip ? 1 : 0};
            var sent = round;
            var asked = ids();

            view.noteQuestions(null);
            busy(true);
            view.drawQuestions();

            function refused(answer) {
                busy(false);
                view.take(answer && answer.data ? answer.data.questions : null);

                var about = (answer && answer.data && answer.data.poll_id) || view.questions.front;
                var note = view.questionNotes[view.channel.id];

                if (ids().indexOf(about) >= 0) {
                    view.questions.front = about;
                }
                // Words of a question that left stay in the line.
                view.noteQuestions({pollId: about, text: (answer && answer.message) || t("error_generic"), words: note ? note.words : ""});
                view.drawQuestions();
                host.look();
            }

            // watched: told whether the server turned "Watch my screen" on.
            function go(watched) {
                host.send(request).done(function (answer) {
                    var on = !!(answer && (answer.status === "success") && answer.data && answer.data.watch);

                    if (watched) {
                        watched(on);
                    }
                    if (!answer || (answer.status !== "success") || !answer.data) {
                        refused(answer);
                        return;
                    }

                    stored(sent, null);
                    // The questions leave with their answers: nothing is said
                    // about what was ticked in them.
                    view.take(answer.data.questions || {request_id: 0, stamp: "", total: 0, items: []});
                    asked.forEach(function (id) {
                        delete parts.busy[id];
                        delete drafts[id];
                    });
                    busy(false);
                    host.sent(answer.data);
                }).fail(function () {
                    if (watched) {
                        watched(false);
                    }
                    refused(null);
                });
            }

            var yes = skip ? "" : screenYes(request.answers, screen);

            if (yes) {
                $.extend(request, {watch: 1, place: host.place});
            }
            if (!yes || !host.screen) {
                go(null);
                return;
            }
            // Within the press: the browser asks for the tab only there.
            host.screen(yes).then(function (read) {
                if (!read) {
                    busy(false);
                    view.drawQuestions();
                    return;
                }
                $.extend(request, read.fields);
                go(read.done);
            }, function () {
                refused(null);
            });
        }

        view.channel = {id: host.key, direct: false, can_post: true};
        view.tab = "messages";
        view.era = null;
        view.isThread = false;
        view.pane = host.log;
        view.composerWrap = host.foot;
        view.input = host.field;
        view.atEnd = true;
        view.fingerOn = false;
        // The question stands only in the stack: its line opens where it is.
        view.answersHere = true;
        view.questionNotes = {};
        view.questions = {channelId: host.key, stamp: "", items: [], total: 0, front: 0};

        view.questionRoom = stackRoom;

        view.pollLayout = function (poll, picture) {
            return ticked(parts.methods.pollLayout.call(view, poll, picture));
        };

        // Who asks is the talk's own assistant.
        view.questionSaid = function (item) {
            return [item.message.time];
        };

        view.sync = function () {};
        view.findMessage = function () {
            return null;
        };
        view.plain = host.plain;

        // The talk's newest line stays in sight as the stack grows.
        view.fit = function () {
            if (view.atEnd) {
                host.log.scrollTop = host.log.scrollHeight;
            }
        };

        view.insertText = function (text) {
            host.field.value = (host.field.value ? host.field.value + " " : "") + text;
            host.field.dispatchEvent(new Event("input"));
            host.field.focus();
        };

        view.leaveQuestions = function () {
            var plus = host.foot.querySelector(".pg-assistant-add");

            ((window.matchMedia("(pointer: coarse)").matches && plus) || host.field).focus({preventScroll: true});
        };

        // The words of each question that left are kept in the line, one
        // after the other.
        view.questionDropped = function (item, wasFront) {
            var before = view.questionNotes[view.channel.id];

            parts.methods.questionDropped.call(view, item, wasFront);

            var note = view.questionNotes[view.channel.id];

            if (before && before.words && note && (note !== before)) {
                note.words = before.words + (note.words ? "\n" + note.words : "");
            }
        };

        // The card's button: the way to the next question without an answer,
        // and once each has one the Send of them all.
        view.questionKept = function (item, card, ticked) {
            var send = card.querySelector('[data-ws-qs="send"]');
            var count = card.querySelector(".ws-card-count");
            var skip = card.querySelector('[data-ws-qs="skip"]');
            var all = ids();
            var have = all.filter(function (id) {
                return answered(drafts[id]);
            }).length;
            var ready = have === all.length;

            if (send) {
                send.disabled = sending || !answered(drafts[item.poll_id]);
                send.textContent = t((ready || (all.length === 1)) ? "send" : "qs_next");
                send.classList.toggle("pg-button-fill", ready);
                send.classList.toggle("pg-button-quiet", !ready);
            }
            count.textContent = t("qa_count", have, all.length);
            skip.hidden = ready;
            keep();

            if (ticked) {
                if (ready) {
                    view.sayQuestions(t("qa_ready"));
                } else {
                    view.nextQuestion();
                }
            }
        };

        view.nextQuestion = function () {
            var next = nextOpen(ids(), view.questions.front, drafts);

            if (next && (next !== view.questions.front)) {
                view.questions.front = next;
                view.drawQuestions("moved");
                view.sayQuestion();
            }
        };

        view.questionFootNode = function (item, layout, busy) {
            var foot = el("div", "ws-card-foot ws-qs-foot");
            var skip = el("button", "pg-button pg-button-ghost pg-button-sm ws-card-push", t("qa_skip"));

            skip.type = "button";
            skip.disabled = !!busy;
            skip.setAttribute("data-ws-qs", "skip");
            skip.addEventListener("click", function () {
                if (Date.now() >= view.stack.quietUntil) {
                    post(true);
                }
            });
            foot.appendChild(el("span", "ws-card-count"));
            foot.appendChild(skip);

            return foot;
        };

        // The button's press, and Enter in the person's own words.
        view.answerQuestion = function () {
            if (nextOpen(ids(), view.questions.front, drafts)) {
                view.nextQuestion();
            } else {
                post(false);
            }
        };

        view.take = function (given, quietly) {
            if (!given) {
                return;
            }

            // What this tab held of the round before the page was read again.
            if (given.request_id && (given.request_id !== round)) {
                var kept = stored(given.request_id);

                given.items.forEach(function (item) {
                    if (!drafts[item.poll_id] && answered(kept[item.poll_id])) {
                        drafts[item.poll_id] = {ticks: kept[item.poll_id].ticks || [], words: kept[item.poll_id].words || ""};
                    }
                });
            }
            if (round && (given.request_id !== round)) {
                stored(round, null);
            }
            round = given.request_id || 0;
            screen = given.screen || null;

            if (quietly) {
                view.takeQuestions(given);
                view.questions.front = nextOpen(ids(), 0, drafts) || ids()[ids().length - 1] || 0;
                view.drawQuestions();
            } else {
                view.questionsLook(given, []);
            }
        };

        host.log.addEventListener("scroll", function () {
            view.atEnd = (host.log.scrollHeight - host.log.scrollTop - host.log.clientHeight) < 40;
        }, {passive: true});
        view.questionHolder();

        return {
            take: view.take,
            line: function (item) {
                var node = view.answerLineNode({id: item.id, time: item.time || "", answer_line: item.answer});

                node.setAttribute("data-id", item.id);

                return node;
            },
            stamp: function () {
                return view.questions.stamp;
            }
        };
    };
})();
