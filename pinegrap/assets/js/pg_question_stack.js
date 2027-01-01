/**
 * Pinegrap - Enterprise Website Platform
 *
 * The stack of an assistant's questions over a message field: the cards,
 * the phone's line and sheet, the line of an answer, and the parts of a
 * poll these share with the poll's box in a conversation.
 *
 * window.pgQuestionStack(kit) answers {methods, wordsField, drafts, busy}.
 * methods are mixed into the view that holds the stack: the channel
 * (workspace.js) and a talk with an assistant (pg_assistant_questions.js).
 * They read of it channel {id, direct, can_post}, isThread, era, tab, pane
 * (the scrolling conversation), composerWrap, input, atEnd, fingerOn, and
 * call its fit(), sync(), findMessage(), insertText(), jumpTo(),
 * openThread(), plain() and answerQuestion(). kit carries the page's own
 * helpers: el, button, icon, t, clear, setHtml, nextId, playMotion,
 * viewImages, showOffcanvas, hideOffcanvas, touchScreen, focusIsLost.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
window.pgQuestionStack = function (kit) {
    "use strict";

    var el = kit.el;
    var button = kit.button;
    var icon = kit.icon;
    var t = kit.t;
    var clear = kit.clear;
    var setHtml = kit.setHtml;
    var nextId = kit.nextId;
    var playMotion = kit.playMotion;
    var viewImages = kit.viewImages;
    var showOffcanvas = kit.showOffcanvas;
    var hideOffcanvas = kit.hideOffcanvas;
    var touchScreen = kit.touchScreen;
    var focusIsLost = kit.focusIsLost;

    // Who asks a question: an agent or a person, and for a person's question
    // that came through an application they connected, the application too.
    // Pure.
    function askerName(t, message) {
        var name = message.sender ? message.sender.name : '';

        return message.via ? t('qs_via', name, message.via) : name;
    }

    // Whether a key sends the words of a question's "Other" field, as in the
    // message box: Enter, alone or with Ctrl or Cmd. Shift+Enter never does,
    // nor the Enter that ends a word of an input method (Safari marks it by
    // its keyCode alone), nor Enter on a touch screen, where the button
    // sends. Pure.
    function wordsKeySends(event, touch) {
        return (event.key === 'Enter') && !event.shiftKey && !event.isComposing && (event.keyCode !== 229) && !touch;
    }

    // The field of a question's "Other": one line high, growing with its
    // text to four (.ws-words). send runs on the key that sends, once while
    // it is held down.
    function wordsField(value, label, send) {
        var field = el('textarea', 'pg-input pg-input-sm ws-words');
        var width = 0;

        // A browser that sizes no field by its content is told the height.
        function grow() {
            field.style.height = 'auto';
            field.style.height = (field.scrollHeight + field.offsetHeight - field.clientHeight) + 'px';
        }

        field.rows = 1;
        field.maxLength = 255;
        field.value = value;
        field.placeholder = t('poll_other_placeholder');
        field.setAttribute('aria-label', label);
        field.setAttribute('enterkeyhint', touchScreen() ? 'enter' : 'send');
        field.addEventListener('keydown', function (event) {
            if (wordsKeySends(event, touchScreen())) {
                event.preventDefault();

                if (!event.repeat) {
                    send();
                }
            }
        });

        if (window.ResizeObserver && !(window.CSS && CSS.supports && CSS.supports('field-sizing', 'content'))) {
            field.addEventListener('input', grow);
            // Drawn, shown or in a column of another width.
            new ResizeObserver(function () {
                if (field.offsetWidth !== width) {
                    width = field.offsetWidth;
                    grow();
                }
            }).observe(field);
        }

        return field;
    }

    // How high the open card of the question stack may stand, from the
    // conversation's height without the stack (room): half of it, and never
    // leaving the conversation under 160 px. Where not even the head and one
    // row fit in that, the stack starts folded, and opened by hand it takes
    // what the 160 px leave and scrolls as a whole; the layers and the gap
    // under them take 20 px of it. Pure.
    function questionStackRoom(room) {
        var most = room - 180;
        var folds = Math.min(room / 2, most) < 236;

        return { max: Math.round(folds ? Math.max(140, most) : Math.min(room / 2, most)), folds: folds };
    }

    // The stack after a look, an answer or a question taken back. held: {
    // ids (its questions before, oldest first), front }; ids: those waiting
    // now. The card in front stays while it waits; when it left, the one
    // after it comes to the front, or with none after it the one before.
    // fresh: the ones that are new. Pure.
    function questionStackNext(held, ids) {
        var front = held.front || 0;

        if (ids.indexOf(front) < 0) {
            var at = (held.ids || []).indexOf(front);
            var waits = function (id) { return ids.indexOf(id) >= 0; };

            front = (at < 0) ? (ids[0] || 0)
                : (held.ids.slice(at + 1).filter(waits)[0] || held.ids.slice(0, at).filter(waits).pop() || ids[0] || 0);
        }

        return {
            front: front,
            at: Math.max(0, ids.indexOf(front)),
            fresh: ids.filter(function (id) { return (held.ids || []).indexOf(id) < 0; })
        };
    }

    // What a key does in the question stack. state: { words (the focus is in
    // the words field, which keeps its arrows and figures), rtl, rows }.
    // 'fold', 'prev', 'next', a row's number, or null for a key that is not
    // the stack's. Pure.
    function questionStackKey(key, state) {
        if (key === 'Escape') {
            return 'fold';
        }

        if (state.words) {
            return null;
        }

        if ((key === 'ArrowLeft') || (key === 'ArrowRight')) {
            return ((key === 'ArrowRight') !== !!state.rtl) ? 'next' : 'prev';
        }

        return (/^[1-9]$/.test(key) && (parseInt(key, 10) <= state.rows)) ? parseInt(key, 10) : null;
    }

    // How high the sheet of the agent questions may stand on a phone, and how
    // far its foot is lifted off the page's bottom edge. seen, top: the height
    // and the top of what can be seen of the page; whole: the page's own
    // height. The on-screen keyboard takes from seen alone: the sheet stands
    // on it and takes what is left. Pure.
    function questionSheetRoom(seen, whole, top) {
        var under = Math.max(0, Math.round(whole - top - seen));
        var keyboard = (whole - seen) > 120;

        return { max: Math.max(140, Math.round(keyboard ? seen - 16 : seen * .85)), under: keyboard ? under : 0 };
    }

    // From this width the agent questions stand as a stack of cards; under it
    // they are one line, and the card opens as a sheet.
    var QUESTION_STACK_WIDE = '(min-width: 576px)';

    // What was ticked and written in a question not sent yet ({ ticks, words }
    // by poll id), and the questions whose answer is on its way: kept over a
    // look, a fold and a change of channel.
    var questionDrafts = {};
    var questionsBusy = {};

    var methods = {
        // The box's shape. A question with a picture of its own (the
        // question message's image) draws it large beside the options, the
        // options keeping theirs as thumbnails. Otherwise by what the
        // options carry: one large picture beside the options, following the
        // option pointed at, when every option of a single-choice poll has a
        // picture and none is "Other"; a picture on the rows that have one;
        // text alone when none has.
        pollShape: function (poll, picture) {
            var options = poll.options || [];
            var pictured = options.filter(function (option) { return !!(option.picture && option.picture.image); });
            var others = options.filter(function (option) { return !!option.other; });

            if (picture) {
                return 'question';
            }

            if (!pictured.length) {
                return 'text';
            }

            return (!poll.multiple && !others.length && (pictured.length === options.length)) ? 'split' : 'rows';
        },

        // A poll's distinct pictures for the viewer: the question's own
        // ({ src, alt }) first when it has one, then the options' in their
        // order. One file on several options is one entry, captioned with
        // the first of those options' labels; start maps each pictured
        // option's id to its entry.
        pollPictureList: function (poll, question) {
            var images = [];
            var start = {};
            var seen = {};

            if (question) {
                seen[question.src] = images.length;
                images.push({ src: question.src, alt: question.alt, caption: question.alt });
            }

            (poll.options || []).forEach(function (option) {
                if (!option.picture || !option.picture.image) {
                    return;
                }

                var src = option.picture.url;

                if (!Object.prototype.hasOwnProperty.call(seen, src)) {
                    seen[src] = images.length;
                    images.push({ src: src, alt: option.label, caption: option.label });
                }

                start[option.id] = seen[src];
            });

            return { images: images, start: start };
        },

        // Opens the image viewer over the poll's distinct pictures at the
        // asked option's picture, else at the first (the question's own).
        pollPictures: function (poll, optionId, question) {
            var list = this.pollPictureList(poll, question);

            if (list.images.length) {
                viewImages(list.images, Object.prototype.hasOwnProperty.call(list.start, optionId) ? list.start[optionId] : 0);
            }
        },

        // The count mark on a large figure when the poll has two or more
        // distinct pictures; its words go into the figure's name too
        // (pollFigureName()). One picture: no mark.
        pollFigureCount: function (figure, poll, question) {
            var count = this.pollPictureList(poll, question).images.length;

            if (count < 2) {
                return;
            }

            var words = t('poll_pictures_count', count);
            var mark = el('span', 'ws-poll-picture-count');

            mark.setAttribute('aria-hidden', 'true');
            mark.appendChild(icon('bi-images'));
            mark.appendChild(el('span', '', words));
            figure.appendChild(mark);
            figure.setAttribute('data-count-words', words);
        },

        // A large figure's title, and its accessible name with the count.
        pollFigureName: function (figure, name) {
            var words = figure.getAttribute('data-count-words');

            figure.title = name;
            figure.setAttribute('aria-label', words ? name + ', ' + words : name);
        },

        // The question's own picture: the poll message's image file, or null
        // (a deleted message's, or a file of another kind, is not one).
        pollQuestionPicture: function (message) {
            var file = message.file;

            return (message.poll && !message.deleted && file && file.image) ? file : null;
        },

        // How a poll's box is laid out: its shape; which picture stands large
        // ('question', 'option' or none); whether rows show their own
        // thumbnails; for an agent question whether it is answered, whether a
        // click is the answer, whether "Other" is the words field and whether
        // one Send goes under the options.
        pollLayout: function (poll, picture) {
            var shape = this.pollShape(poll, picture);
            var agent = !!poll.agent_question;
            var withdrawn = !!poll.withdrawn;
            var answered = agent && !withdrawn && (!!poll.closed || !!poll.answered_by);
            var canAnswer = agent && !!poll.can_answer && !answered && !withdrawn;
            var hasOther = (poll.options || []).some(function (option) { return !!option.other; });
            var direct = canAnswer && !poll.multiple && !hasOther;
            var otherField = canAnswer && hasOther;

            return {
                shape: shape,
                figure: (shape === 'question') ? 'question' : ((shape === 'split') ? 'option' : ''),
                thumbs: (shape === 'question') || (shape === 'rows'),
                answered: answered,
                withdrawn: withdrawn,
                can_answer: canAnswer,
                direct: direct,
                other_field: otherField,
                other_row: hasOther && !otherField,
                send: canAnswer && !direct
            };
        },

        // The question's picture for the viewer: its address, and its alt
        // from the question's words.
        pollQuestionView: function (message, picture) {
            var words = el('div');

            setHtml(words, message.body || '');

            return { src: picture.url, alt: (words.textContent || '').replace(/\s+/g, ' ').trim() || t('poll_question') };
        },

        // The question's large picture: a button that opens the viewer on it,
        // the options' pictures following.
        pollQuestionFigure: function (poll, question) {
            var self = this;
            var figure = button('ws-poll-figure ws-poll-figure-question');
            var image = el('img');

            image.src = question.src;
            image.alt = question.alt;
            figure.appendChild(image);
            self.pollFigureCount(figure, poll, question);
            self.pollFigureName(figure, t('poll_question_picture_open'));
            figure.addEventListener('click', function () {
                self.pollPictures(poll, 0, question);
            });

            return figure;
        },

        // The large picture beside the options, a button that opens the viewer
        // on the option it shows; show(option) puts another option's there.
        pollOptionFigure: function (poll) {
            var self = this;
            var figure = button('ws-poll-figure');
            var image = el('img');

            figure.appendChild(image);
            self.pollFigureCount(figure, poll, null);
            figure.addEventListener('click', function () {
                self.pollPictures(poll, parseInt(figure.getAttribute('data-option-id') || '0', 10));
            });

            return {
                node: figure,
                show: function (option) {
                    if (!option || !option.picture) {
                        return;
                    }

                    image.src = option.picture.url;
                    image.alt = option.label;
                    figure.setAttribute('data-option-id', String(option.id));
                    self.pollFigureName(figure, t('poll_picture_open', option.label));
                }
            };
        },

        // An option's own picture on its row, or null: it opens the viewer
        // and does not tick the row.
        pollOptionThumb: function (poll, option, question) {
            var self = this;

            if (!option.picture || !option.picture.image) {
                return null;
            }

            var thumb = el('span', 'ws-poll-thumb');
            var image = el('img');

            image.src = option.picture.url;
            image.alt = '';
            image.loading = 'lazy';
            thumb.appendChild(image);
            thumb.title = t('poll_picture_open', option.label);
            thumb.addEventListener('click', function (event) {
                event.preventDefault();
                self.pollPictures(poll, option.id, question);
            });

            return thumb;
        },

        // An option's description, links and, on the "Other" row, the words
        // the voters wrote, under its label; withPill puts the Recommended
        // pill beside the label (the poll box puts it beside the count).
        pollOptionText: function (option, withPill) {
            var text = el('span', 'ws-poll-text');
            var line = el('span', 'ws-poll-line');

            line.appendChild(el('span', 'ws-poll-label', option.label));

            if (withPill && option.recommended) {
                line.appendChild(el('span', 'pg-pill pg-tone-blue', t('poll_recommended')));
            }

            text.appendChild(line);

            if (option.description) {
                text.appendChild(el('span', 'ws-poll-desc', option.description));
            }

            if (option.links && option.links.length) {
                var links = el('span', 'ws-poll-links');

                option.links.forEach(function (link) {
                    var anchor = el('a', '', link.label || link.url);

                    anchor.href = link.url;
                    anchor.target = '_blank';
                    anchor.rel = 'noopener noreferrer';
                    anchor.appendChild(icon('bi-box-arrow-up-right', 'ms-1'));
                    links.appendChild(anchor);
                });

                text.appendChild(links);
            }

            var words = (option.voters || []).filter(function (voter) { return !!voter.text; });

            if (option.other && words.length) {
                var list = el('span', 'ws-poll-words');

                words.forEach(function (voter) {
                    var item = el('span', 'ws-poll-word');

                    item.appendChild(el('span', 'fw-semibold', voter.name + ': '));
                    item.appendChild(document.createTextNode(voter.text));
                    list.appendChild(item);
                });

                text.appendChild(list);
            }

            // An anonymous poll's words stand alone, nobody's name with them.
            if (option.other && option.words && option.words.length) {
                var alone = el('span', 'ws-poll-words');

                option.words.forEach(function (line) {
                    alone.appendChild(el('span', 'ws-poll-word ws-poll-word-alone', line));
                });

                text.appendChild(alone);
            }

            return text;
        },

        // The head the channel's cards share: a round tile in the card's
        // tone, the title, and a quiet line of parts parted by a dot.
        cardHead: function (iconName, title, parts) {
            var head = el('div', 'ws-card-head');
            var tile = el('span', 'ws-card-tile');
            var heading = el('div', 'ws-card-heading');
            var sub = el('div', 'ws-card-sub');

            tile.appendChild(icon(iconName));
            head.appendChild(tile);
            heading.appendChild(el('div', 'ws-card-title', title));

            (parts || []).forEach(function (part) {
                sub.appendChild(el('span', '', part));
            });

            if (sub.firstChild) {
                heading.appendChild(sub);
            }

            head.appendChild(heading);

            return head;
        },

        // ── The stack of agent questions (includes/workspace/agent_question_stack.php) ──

        questionsWide: function () {
            return !window.matchMedia || window.matchMedia(QUESTION_STACK_WIDE).matches;
        },

        // Is the stack this screen's place for the questions asked of the
        // reader? In the channel's own conversation, not in a discussion's
        // panel, a direct message or an earlier version.
        questionsShown: function () {
            var stack = this.questions;

            return !this.isThread && !this.era && !!stack && !!this.channel && (stack.channelId === this.channel.id) && !this.channel.direct
                && (this.tab === 'messages');
        },

        // The stamp a look sends: the stack is asked for only where it is
        // drawn; drawn again, it asks at once (questionHolder()).
        questionsAsked: function () {
            return this.questionsShown() ? this.questions.stamp : undefined;
        },

        // The questions as the server gave them, less those answered here
        // while that answer of the server was on its way.
        takeQuestions: function (given) {
            var self = this;

            if (!given) {
                self.questions = null;
                return;
            }

            self.questionsLeftTab = false;

            var gone = self.questionsGone || {};
            var items = given.items.filter(function (item) { return !gone[item.poll_id]; });

            self.questions = {
                channelId: self.channel.id,
                stamp: given.stamp,
                items: items,
                total: Math.max(items.length, given.total - (given.items.length - items.length)),
                front: (self.questionFronts || {})[self.channel.id] || 0
            };
        },

        // The holder of the stack: the first part of the message box's wrap,
        // so Tab meets it before the box.
        questionHolder: function () {
            var self = this;
            var stack = { host: el('div', 'ws-qs-host'), pane: self.pane, root: null, sheet: null, line: null, signature: '', drawn: null, wide: self.questionsWide(), low: false, held: false, room: 0, scrolledAt: 0, quietUntil: 0, asks: '' };

            self.stack = stack;

            if (self.era || !self.channel.can_post) {
                return;
            }

            self.composerWrap.insertBefore(stack.host, self.composerWrap.firstChild);
            stack.pane.addEventListener('scroll', function () { stack.scrolledAt = Date.now(); }, { passive: true });

            // The conversation's height without the stack decides how high the
            // open card may stand.
            if (window.ResizeObserver) {
                var watch = new ResizeObserver(function () {
                    if (self.stack !== stack) {
                        watch.disconnect();
                        return;
                    }

                    self.fitQuestions();
                });

                watch.observe(stack.pane);
            }

            self.fitQuestions();
            self.drawQuestions();

            // Back on the conversation from another tab: what changed
            // meanwhile was not asked for.
            if (self.questionsLeftTab) {
                self.questionsLeftTab = false;
                window.setTimeout(function () { self.sync(); }, 0);
            }
        },

        // Folded: what the reader chose for the channel in this tab, else as
        // the room allows, and folded for the first question that comes to
        // somebody reading further up (questionsLook()). On a phone always,
        // but for the sheet the reader opened: a question never opens itself.
        questionsFolded: function () {
            var choice = null;

            if (!this.stack.wide) {
                return !this.stack.sheet;
            }

            try {
                choice = window.sessionStorage.getItem('ws-questions-folded:' + this.channel.id);
            } catch (error) {
                choice = (this.questionFolds || {})[this.channel.id] || null;
            }

            return choice ? (choice === '1') : (this.stack.low || this.stack.held);
        },

        foldQuestions: function (folded) {
            var self = this;
            var note = (self.questionNotes || {})[self.channel.id];

            // A word about the question that is put away goes with it.
            if (folded && note && !note.words) {
                self.noteQuestions(null);
            }

            if (!self.stack.wide) {
                if (folded) {
                    self.closeQuestionSheet();
                } else {
                    self.openQuestionSheet();
                }

                return;
            }

            self.questionFolds = self.questionFolds || {};
            self.questionFolds[self.channel.id] = folded ? '1' : '0';

            try {
                window.sessionStorage.setItem('ws-questions-folded:' + self.channel.id, folded ? '1' : '0');
            } catch (error) {
                // Kept for this page only (questionFolds).
            }

            self.stack.held = false;
            self.drawQuestions(folded ? '' : 'moved');
        },

        // The part of the page the stack is used in: the sheet while it is
        // open, else its place over the message box.
        questionsHeld: function () {
            return (this.stack.sheet || this.stack.host).contains(document.activeElement);
        },

        // The phone's card: the stack drawn in a sheet from the bottom over the
        // dimmed page, while its line stays over the message box. to: the part
        // that takes the focus, its data-ws-qs and the caret, else the sheet.
        openQuestionSheet: function (to) {
            var self = this;
            var stack = self.stack;

            if (stack.sheet || !stack.root) {
                return;
            }

            var sheet = el('dialog', 'drawer drawer-bottom ws-qs-sheet pg-round');
            var fit = function () { self.fitQuestionSheet(sheet); };
            var view = window.visualViewport;

            sheet.tabIndex = -1;
            sheet.setAttribute('aria-label', t('qs_title'));
            // The page's own live line is out of reach under an open dialog.
            sheet.appendChild(el('div', 'visually-hidden ws-qs-say'));
            sheet.firstChild.setAttribute('aria-live', 'polite');
            sheet.addEventListener('keydown', function (event) {
                if (stack.sheet === sheet) {
                    self.questionKeys(event);
                }
            });
            sheet.addEventListener('focusin', function () {
                if ((stack.sheet === sheet) && (self.questionsWide() !== stack.wide)) {
                    self.fitQuestions();
                }
            });
            document.body.appendChild(sheet);
            stack.sheet = sheet;
            stack.line = stack.root;
            stack.root = null;
            stack.signature = '';
            fit();
            self.drawQuestions();
            // The second press of a double click on the line is no answer: the
            // sheet slides in under the finger for the first 300 ms of this.
            stack.quietUntil = Date.now() + 500;

            if (view) {
                view.addEventListener('resize', fit);
                view.addEventListener('scroll', fit);
            }

            pgUI.drawer.on(sheet, 'shown', function () {
                if (stack.sheet === sheet) {
                    self.focusQuestions(to);
                }
            });
            // Closed by a press beside it, Escape, Back or its own button.
            pgUI.drawer.on(sheet, 'hidden', function () {
                if (view) {
                    view.removeEventListener('resize', fit);
                    view.removeEventListener('scroll', fit);
                }

                sheet.remove();
                self.leaveQuestionSheet(stack, sheet);

                if ((self.stack === stack) && focusIsLost()) {
                    var line = stack.host.querySelector('.ws-qs-fold');

                    if (line) {
                        line.focus({ preventScroll: true });
                    } else {
                        self.leaveQuestions();
                    }
                }
            });
            showOffcanvas(sheet);
        },

        // The sheet no longer holds the stack: its line does again.
        leaveQuestionSheet: function (stack, sheet) {
            if (stack.sheet !== sheet) {
                return;
            }

            if (stack.root) {
                // On its way down nothing in it answers any more.
                stack.root.inert = true;
            }

            stack.sheet = null;
            stack.root = stack.line;
            stack.line = null;
            stack.signature = '';
            stack.composing = false;
            stack.waits = false;

            if (this.stack === stack) {
                this.drawQuestions();
            }
        },

        // Closes the sheet and runs what comes after it: the page under it is
        // inert until it has gone.
        closeQuestionSheet: function (then) {
            var stack = this.stack;
            var sheet = stack ? stack.sheet : null;

            if (!sheet) {
                if (then) {
                    then();
                }

                return;
            }

            this.leaveQuestionSheet(stack, sheet);
            hideOffcanvas(sheet, function () {
                if (then) {
                    then();
                }
            });
        },

        fitQuestionSheet: function (sheet) {
            var view = window.visualViewport;
            var whole = document.documentElement.clientHeight || window.innerHeight;
            var room = questionSheetRoom(view ? view.height : whole, whole, view ? view.offsetTop : 0);
            var active = document.activeElement;

            sheet.style.setProperty('--ws-qs-max', (room.max - 9) + 'px');
            sheet.style.setProperty('--ws-qs-under', room.under + 'px');

            if ((this.stack || {}).sheet === sheet) {
                this.fadeQuestions();

                // The words being written stay in sight.
                if (/^(INPUT|TEXTAREA)$/.test(active.tagName) && sheet.contains(active)) {
                    active.scrollIntoView({ block: 'nearest' });
                }
            }
        },

        // The focus to a part of the card by its data-ws-qs ({ key, caret }),
        // else to the stack itself.
        focusQuestions: function (to) {
            var stack = this.stack;
            var part = (to && to.key) ? stack.root.querySelector('[data-ws-qs="' + to.key + '"]:not(:disabled)') : null;

            (part || stack.sheet || stack.root).focus({ preventScroll: true });

            if (part && to.caret) {
                part.setSelectionRange(to.caret[0], to.caret[1]);
            }

            // A phone on its side is lower than the page.
            if (part) {
                part.scrollIntoView({ block: 'nearest' });
            }
        },

        // The part of the card that has the focus, as focusQuestions() takes it.
        questionsFocus: function () {
            var active = this.questionsHeld() ? document.activeElement : null;
            var key = active ? (active.getAttribute('data-ws-qs') || '') : '';

            return active ? { key: key, caret: (key === 'words') ? [active.selectionStart, active.selectionEnd] : null } : null;
        },

        // Said to a screen reader, in the sheet while it is open.
        sayQuestions: function (text) {
            var stack = this.stack;
            var line = (stack && stack.sheet) ? stack.sheet.querySelector('.ws-qs-say') : null;

            if (line) {
                line.textContent = '';
                clearTimeout(stack.saying);
                stack.saying = window.setTimeout(function () { line.textContent = text; }, 150);
            } else if (window.pgAnnounce) {
                window.pgAnnounce(text);
            }
        },

        // The question in front, with its place among those that wait.
        sayQuestion: function () {
            var questions = this.questions;
            var at = questions.items.map(function (item) { return item.poll_id; }).indexOf(questions.front);

            if (at >= 0) {
                this.sayQuestions(t('qs_place', at + 1, (questions.total > 99) ? '99+' : questions.total) + '. ' + this.questionWords(questions.items[at]));
            }
        },

        // How high the open card may stand in the room there is, and whether it
        // starts folded.
        questionRoom: function (room) {
            return questionStackRoom(room);
        },

        fitQuestions: function () {
            var self = this;
            var stack = self.stack;

            if (!stack || !stack.host.isConnected) {
                return;
            }

            var wide = self.questionsWide();

            // Crossing the phone's width (the phone turned on its side): a card
            // that is being used stays open in the other form, with the words
            // and the caret. A picture being looked at over the sheet is not
            // taken away: the change waits until it is closed.
            if ((wide !== stack.wide) && !(stack.sheet && stack.sheet.querySelector('.pgl-open'))) {
                var focus = self.questionsFocus();

                stack.wide = wide;

                if (wide && stack.sheet) {
                    self.closeQuestionSheet(function () {
                        if ((self.stack === stack) && stack.root) {
                            self.focusQuestions(focus);
                        }
                    });
                    self.foldQuestions(false);
                } else {
                    stack.signature = '';
                    self.drawQuestions();

                    if (!wide && focus && focus.key && (focus.key !== 'unfold')) {
                        self.openQuestionSheet(focus);
                    }
                }
            }

            var room = stack.pane.clientHeight + stack.host.offsetHeight;

            if (!stack.pane.clientHeight || (room === stack.room)) {
                return;
            }

            var space = self.questionRoom(room);
            var low = stack.low;

            stack.room = room;
            stack.host.style.setProperty('--ws-qs-max', space.max + 'px');

            // Not under the hands of somebody answering.
            if (!stack.host.contains(document.activeElement)) {
                stack.low = space.folds;
            }

            if (stack.low !== low) {
                self.drawQuestions();
            } else {
                self.fadeQuestions();
            }
        },

        // The rows and the question fade at their lower edge while more of
        // them waits past it; a long question that scrolls takes the keyboard too.
        fadeQuestions: function () {
            var root = this.stack ? this.stack.root : null;
            var rows = root ? root.querySelector('.ws-qs-rows') : null;
            var words = root ? root.querySelector('.ws-qs-words') : null;

            [rows, words].forEach(function (part) {
                if (part) {
                    part.classList.toggle('ws-qs-more', (part.scrollHeight - part.clientHeight - part.scrollTop) > 2);
                }
            });

            if (words) {
                if (words.scrollHeight > words.clientHeight + 2) {
                    words.tabIndex = 0;
                } else {
                    words.removeAttribute('tabindex');
                }
            }
        },

        // What a look brings: a stack that moved. The card in front and an
        // answer half written stay; while the conversation is being scrolled
        // the drawing waits, as a pane that changes its height then would
        // take a jump back to the end.
        questionsLook: function (given, messages) {
            var self = this;

            if (!given || !self.stack || !self.questionsShown()) {
                return;
            }

            var before = self.questions.items;
            var held = { ids: before.map(function (item) { return item.poll_id; }), front: self.questions.front };

            self.takeQuestions(given);

            var next = questionStackNext(held, self.questions.items.map(function (item) { return item.poll_id; }));
            var fresh = self.questions.items.filter(function (item) { return next.fresh.indexOf(item.poll_id) >= 0; });
            var last = fresh[fresh.length - 1];

            // Its message is said by the conversation's own line when it came
            // with this look; a discussion's question is said by nobody else.
            var said = !!last && ((messages || []).length <= 3) && (messages || []).some(function (message) { return message.id === last.message_id; });

            if (last && !said) {
                self.sayQuestions(t('qs_new', askerName(t, last.message), self.questionWords(last)));
            }

            // Nothing stood there and the reader is further up: the first
            // question shows its line only, so it covers nothing being read.
            if (!before.length && fresh.length && !self.atEnd) {
                self.stack.held = true;
            }

            before.forEach(function (item) {
                if (self.questions.items.every(function (one) { return one.poll_id !== item.poll_id; })) {
                    self.questionDropped(item, item.poll_id === held.front);
                }
            });
            self.questions.front = next.front;
            self.drawQuestionsQuietly((held.front && (next.front !== held.front)) ? 'moved' : '');
        },

        // The channel opens again: a question whose answer was begun here and
        // that no longer waits left while the reader was elsewhere.
        questionsOpened: function () {
            var self = this;

            if (!self.questions || (self.questions.total > self.questions.items.length)) {
                return;
            }

            Object.keys(questionDrafts).forEach(function (id) {
                var draft = questionDrafts[id];

                if ((draft.channelId === self.channel.id) && self.questions.items.every(function (item) { return item.poll_id !== draft.item.poll_id; })) {
                    self.questionDropped(draft.item, false);
                }
            });
        },

        // A question left without an answer from here. Words half written in
        // it are not thrown away: they stand in the stack's line until the
        // reader takes them or closes it.
        questionDropped: function (item, wasFront) {
            var draft = questionDrafts[item.poll_id];
            var note = (this.questionNotes || {})[this.channel.id];
            var message = this.findMessage(item.message_id);
            var poll = message ? message.poll : null;
            var words = draft ? draft.words.trim() : '';

            // Its answer is on its way: that call's end speaks for it.
            if (questionsBusy[item.poll_id]) {
                return;
            }

            delete questionDrafts[item.poll_id];

            if ((!words && !(wasFront && draft && draft.ticks.length) && !(note && (note.pollId === item.poll_id)))) {
                return;
            }

            var text = (note && (note.pollId === item.poll_id)) ? note.text : t('qs_left');

            if (poll && poll.withdrawn) {
                text = t('aq_taken_back_note');
            } else if (poll && poll.answered_by) {
                text = t('qs_left_by', poll.answered_by.name);
            }

            this.noteQuestions({ pollId: item.poll_id, text: text, words: words });
        },

        // The one line of the channel's stack. The words it holds stay in it,
        // one question's after the other's, whatever is said next: only the
        // reader takes them away (closed).
        noteQuestions: function (note, closed) {
            var notes = this.questionNotes = this.questionNotes || {};
            var held = notes[this.channel.id];

            if (held && held.words && !closed) {
                note = note
                    ? { pollId: note.pollId, text: note.text, words: held.words + (note.words ? '\n' + note.words : ''), about: note.words ? '' : (held.about || held.text) }
                    : { pollId: held.pollId, text: held.about || held.text, words: held.words };
                closed = note.text === held.text;
            }

            notes[this.channel.id] = note;

            if (note && !closed) {
                this.sayQuestions(note.text);
            }
        },

        // Answered here: it leaves at once, the next look only confirms it.
        questionLeaves: function (pollId, motion) {
            var self = this;

            self.questionsGone = self.questionsGone || {};
            self.questionsGone[pollId] = true;
            delete questionDrafts[pollId];

            if (!self.questions || !self.questions.items.some(function (item) { return item.poll_id === pollId; })) {
                return;
            }

            var held = { ids: self.questions.items.map(function (item) { return item.poll_id; }), front: self.questions.front };
            var ids = held.ids.filter(function (id) { return id !== pollId; });

            self.questions.items = self.questions.items.filter(function (item) { return item.poll_id !== pollId; });
            self.questions.total = Math.max(self.questions.items.length, self.questions.total - 1);
            self.questions.front = questionStackNext(held, ids).front;
            self.drawQuestions(motion);
        },

        drawQuestionsQuietly: function (motion) {
            var self = this;
            var stack = self.stack;
            var wait = 250 - (Date.now() - stack.scrolledAt);

            clearTimeout(stack.timer);

            if ((wait > 0) || self.fingerOn) {
                stack.timer = window.setTimeout(function () {
                    if (self.stack === stack) {
                        self.drawQuestionsQuietly(motion);
                    }
                }, Math.max(50, wait));
                return;
            }

            self.drawQuestions(motion);
        },

        // A question's words on one line, for a screen reader.
        questionWords: function (item) {
            return this.plain(item.message.html) || t('poll_question');
        },

        // Does the open card now ask something the reader has not had before
        // them: another question, or the same one in other words?
        questionIsNew: function (item) {
            var asks = item ? item.poll_id + ':' + item.message.poll.words_mark : '';
            var fresh = (asks !== '') && (asks !== this.stack.asks);

            this.stack.asks = asks;
            return fresh;
        },

        // The stack as things stand now: one line while folded, else the card
        // in front over a thin layer for each further question, four in all
        // at most. The card is drawn again only when it changed, so a look
        // takes neither the focus nor the words being written. motion:
        // 'answered' (the next card rises and the layers close up) or 'moved'.
        drawQuestions: function (motion) {
            var self = this;
            var stack = self.stack;

            if (!stack || !stack.host.isConnected || !self.channel) {
                return;
            }

            var shown = self.questionsShown();
            var items = shown ? self.questions.items : [];
            var note = shown ? ((self.questionNotes || {})[self.channel.id] || null) : null;
            var held = self.questionsHeld();

            // With the last question the sheet goes too; what is still said
            // about it stands over the message box.
            if (!items.length && stack.sheet) {
                self.closeQuestionSheet();
                return;
            }

            if (!items.length && !note) {
                if (stack.root) {
                    stack.root.remove();
                    stack.root = null;
                    stack.signature = '';
                    stack.held = false;
                    self.fit();
                }

                if (held) {
                    self.leaveQuestions();
                }

                return;
            }

            // An input method is composing in the words field.
            if (stack.composing) {
                stack.waits = true;
                return;
            }

            var next = questionStackNext({ ids: [], front: self.questions.front }, items.map(function (item) { return item.poll_id; }));
            var item = items[next.at] || null;
            var total = items.length ? self.questions.total : 0;
            var folded = !!item && self.questionsFolded();

            self.questions.front = next.front;
            self.questionFronts = self.questionFronts || {};
            self.questionFronts[self.channel.id] = next.front;

            if (!stack.root) {
                stack.root = el('div', 'ws-qs pg-tone-amber');

                // The sheet has the name, the focus and the keys itself.
                if (!stack.sheet) {
                    stack.root.setAttribute('role', 'group');
                    stack.root.setAttribute('aria-label', t('qs_title'));
                    stack.root.tabIndex = -1;
                    stack.root.addEventListener('keydown', function (event) { self.questionKeys(event); });
                }

                (stack.sheet || stack.host).appendChild(stack.root);
            }

            // The line under the open sheet keeps the count.
            if (stack.line && (stack.lineTotal !== total)) {
                stack.lineTotal = total;
                stack.line.replaceChildren(self.questionFoldNode(total));
            }

            var layers = folded ? 1 : Math.min(Math.max(total, 1), 4);
            var layered = String(layers);
            var signature = JSON.stringify([folded, folded ? total : 0, note, item && !folded ? [item.poll_id, item.thread, !!questionsBusy[item.poll_id], item.message.html, item.message.time,
                item.message.sender ? item.message.sender.name : '', item.message.file ? item.message.file.url : '', item.message.poll.multiple, item.message.poll.options] : 0]);

            if (stack.root.getAttribute('data-ws-layers') !== layered) {
                Array.prototype.forEach.call(stack.root.querySelectorAll('.ws-qs-layer'), function (layer) { layer.remove(); });
                stack.root.setAttribute('data-ws-layers', layered);
                stack.root.style.setProperty('--ws-qs-n', layered);

                for (var k = 1; k < layers; k++) {
                    var layer = el('div', 'ws-qs-layer');

                    layer.style.setProperty('--ws-qs-k', String(k));
                    layer.setAttribute('aria-hidden', 'true');
                    stack.root.insertBefore(layer, stack.root.firstChild);
                }
            }

            var fresh = self.questionIsNew(folded ? null : item);

            if (stack.signature !== signature) {
                var active = held ? document.activeElement : null;
                var key = active ? active.getAttribute('data-ws-qs') : '';
                var same = stack.drawn && item && (stack.drawn === item.poll_id);
                var caret = (same && (key === 'words')) ? [active.selectionStart, active.selectionEnd] : null;
                var rows = same ? stack.root.querySelector('.ws-qs-rows') : null;
                var top = rows ? rows.scrollTop : 0;

                stack.signature = signature;
                stack.drawn = item ? item.poll_id : 0;

                Array.prototype.forEach.call(stack.root.querySelectorAll('.ws-qs-card, .ws-qs-fold'), function (node) { node.remove(); });

                // What is said about a question that left, words taken along,
                // stands over the line as well: nobody opens it to look.
                if (!folded || note) {
                    stack.root.appendChild(self.questionCardNode(folded ? null : item, note));
                }

                if (folded) {
                    stack.root.appendChild(self.questionFoldNode(total));
                }

                if (rows && stack.root.querySelector('.ws-qs-rows')) {
                    stack.root.querySelector('.ws-qs-rows').scrollTop = top;
                }

                if (held) {
                    var to = (same || /^(prev|next)$/.test(key || '')) ? stack.root.querySelector('[data-ws-qs="' + key + '"]:not(:disabled)') : null;

                    (to || stack.sheet || stack.root).focus({ preventScroll: true });

                    if (to && caret) {
                        to.setSelectionRange(caret[0], caret[1]);
                    }
                }
            }

            self.placeQuestions(next.at, total);

            // A card comes under a pointer meant for something else: the next
            // one after an answer (the second press of a double click is not
            // its answer), a new one, or this one in other words.
            if (fresh || motion) {
                stack.quietUntil = Date.now() + 400;
            }

            if (motion) {
                playMotion(stack.root.querySelector('.ws-qs-card, .ws-qs-fold'), 'ws-qs-in');

                if (motion === 'answered') {
                    Array.prototype.forEach.call(stack.root.querySelectorAll('.ws-qs-layer'), function (layer) { playMotion(layer, 'ws-qs-close'); });
                }
            }

            self.fadeQuestions();
            self.fit();
        },

        // The pager's words and the ends it cannot pass; none for one question.
        placeQuestions: function (at, total) {
            var root = this.stack.root;
            var pager = root.querySelector('.ws-qs-pager');

            if (!pager) {
                return;
            }

            var most = this.questions.items.length;
            var prev = pager.querySelector('[data-ws-qs="prev"]');
            var next = pager.querySelector('[data-ws-qs="next"]');
            var lost = (prev === document.activeElement) ? (at === 0) : ((next === document.activeElement) && (at >= most - 1));

            pager.hidden = total < 2;
            pager.querySelector('.ws-qs-place').textContent = t('qs_place_short', at + 1, (total > 99) ? '99+' : total);

            // A button that is switched off would drop the focus.
            if (lost) {
                (this.stack.sheet || root).focus({ preventScroll: true });
            }

            prev.disabled = at === 0;
            next.disabled = at >= most - 1;
        },

        questionFoldNode: function (total) {
            var self = this;
            var node = button('ws-qs-fold', '');
            var tile = el('span', 'ws-card-tile');

            tile.appendChild(icon('bi-robot'));
            node.appendChild(tile);
            node.appendChild(el('span', 'ws-qs-fold-title', t('qs_title')));
            node.appendChild(el('span', 'pg-pill pg-tone-amber', (total === 1) ? t('qs_wait_one') : t('qs_wait', (total > 99) ? '99+' : total)));
            node.appendChild(icon('bi-chevron-up'));
            node.title = t('qs_unfold');
            node.setAttribute('aria-expanded', 'false');

            if (!self.stack.wide) {
                node.setAttribute('aria-haspopup', 'dialog');
            }

            node.setAttribute('data-ws-qs', 'unfold');
            node.addEventListener('click', function () { self.foldQuestions(false); });

            return node;
        },

        // The line a refusal or a question that left leaves behind.
        questionNoteNode: function (note) {
            var self = this;
            var node = el('div', 'ws-qs-note');
            var text = el('div', 'ws-qs-note-text', note.text);
            var close = button('pg-icon-button pg-icon-button-sm', '', 'bi-x-lg', t('close'));

            node.appendChild(icon('bi-info-circle'));

            if (note.words) {
                text.appendChild(el('span', 'ws-qs-note-words', note.words));
            }

            node.appendChild(text);

            if (note.words) {
                var take = button('pg-button pg-button-quiet pg-button-sm', t('qs_take_words'));

                take.setAttribute('data-ws-qs', 'take');
                take.addEventListener('click', function () {
                    self.noteQuestions(null, true);
                    self.closeQuestionSheet(function () {
                        self.insertText(note.words);
                        self.drawQuestions();
                    });
                });
                node.appendChild(take);
            }

            close.setAttribute('data-ws-qs', 'close');
            close.addEventListener('click', function () {
                self.noteQuestions(null, true);
                self.drawQuestions();
            });
            node.appendChild(close);

            return node;
        },

        // The card in front. It shares the box's parts (cardHead(),
        // pollLayout(), pollOptionText(), the pictures) and its rules: with
        // one answer and no "Other" the press is the answer, else the rows
        // tick and one Send goes.
        questionCardNode: function (item, note) {
            var self = this;
            var card = el('div', 'ws-qs-card');

            if (note) {
                card.appendChild(self.questionNoteNode(note));
            }

            if (!item) {
                return card;
            }

            var message = item.message;
            var poll = message.poll;
            var picture = self.pollQuestionPicture(message);
            var question = picture ? self.pollQuestionView(message, picture) : null;
            var layout = self.pollLayout(poll, picture);
            var draft = questionDrafts[poll.id] || { ticks: [], words: '' };
            var busy = !!questionsBusy[poll.id];
            var parts = self.questionSaid(item);

            if (poll.multiple) {
                parts.push(t('poll_multiple'));
            }

            var head = self.cardHead('bi-robot', t('aq_title'), parts);
            var pager = el('div', 'ws-qs-pager');
            var fold = button('pg-icon-button pg-icon-button-sm', '', 'bi-chevron-down', t('qs_fold'));

            // In the sheet the tile and the pill say what it is; the kind's
            // words are left to a screen reader.
            head.querySelector('.ws-card-title').replaceChildren(
                el('span', (self.stack.sheet || self.answersHere) ? 'visually-hidden' : '', t('aq_title')),
                el('span', 'pg-pill pg-tone-amber', t('open_yours'))
            );

            [['prev', 'bi-chevron-left', -1], ['next', 'bi-chevron-right', 1]].forEach(function (one, index) {
                var step = button('pg-icon-button pg-icon-button-sm', '', one[1], t('qs_' + one[0]));

                step.setAttribute('data-ws-qs', one[0]);
                step.addEventListener('click', function () { self.turnQuestion(one[2]); });
                pager.appendChild(step);

                if (!index) {
                    pager.appendChild(el('span', 'ws-qs-place'));
                }
            });
            fold.setAttribute('data-ws-qs', 'fold');
            fold.addEventListener('click', function () { self.foldQuestions(true); });
            head.appendChild(pager);
            head.appendChild(fold);
            card.appendChild(head);

            // The question, its own picture small at its left.
            var asks = el('div', 'ws-qs-asks');
            var words = el('div', 'ws-qs-words ws-msg-body');

            if (question) {
                var figure = self.pollQuestionFigure(poll, question);

                figure.classList.add('ws-qs-picture');
                asks.appendChild(figure);
            }

            setHtml(words, message.html);
            words.addEventListener('scroll', function () { self.fadeQuestions(); }, { passive: true });
            asks.appendChild(words);
            card.appendChild(asks);

            // The rows, beside the large picture where every option has one.
            var rows = el('div', 'ws-poll-options ws-qs-rows');
            var large = (layout.figure === 'option') ? self.pollOptionFigure(poll) : null;
            var other = layout.other_field ? poll.options.filter(function (option) { return option.other; })[0] : null;
            var field = null;
            var number = 0;

            rows.addEventListener('scroll', function () { self.fadeQuestions(); }, { passive: true });

            function paint() {
                Array.prototype.forEach.call(rows.children, function (row) {
                    var on = draft.ticks.indexOf(parseInt(row.getAttribute('data-option-id'), 10)) >= 0;
                    var mark = row.querySelector('.ws-qs-mark');

                    row.classList.toggle('ws-qs-ticked', on);

                    if (!layout.direct) {
                        mark.setAttribute(poll.multiple ? 'aria-checked' : 'aria-pressed', on ? 'true' : 'false');
                    }

                    clear(mark);

                    if (on) {
                        mark.appendChild(icon('bi-check-lg'));
                    } else {
                        mark.textContent = mark.getAttribute('data-ws-number');
                    }
                });
            }

            function keep(ticked) {
                draft.channelId = self.channel.id;
                draft.item = item;
                questionDrafts[poll.id] = draft;

                var said = (self.questionNotes || {})[self.channel.id];

                if (said && (said.pollId === poll.id) && !said.words) {
                    var line = card.querySelector('.ws-qs-note');

                    // Said about the last try; the card itself stays as it is.
                    self.noteQuestions(null);

                    if (line) {
                        line.remove();
                    }
                }

                self.questionKept(item, card, !!ticked);
            }

            poll.options.forEach(function (option) {
                if (option === other) {
                    return;
                }

                number++;

                var row = el('div', 'ws-poll-option ws-qs-row');
                var mark = button('ws-qs-mark', '');
                var text = self.pollOptionText(option, true);
                var thumb = self.pollOptionThumb(poll, option, question);

                row.setAttribute('data-option-id', String(option.id));
                mark.setAttribute('data-ws-number', String(number));
                mark.setAttribute('data-ws-qs', 'row-' + option.id);
                mark.setAttribute('aria-label', option.label + (option.recommended ? ', ' + t('poll_recommended') : ''));
                mark.disabled = busy || !layout.can_answer;

                if (option.description) {
                    var described = text.querySelector('.ws-poll-desc');

                    described.id = nextId('ws-qs-desc-');
                    mark.setAttribute('aria-describedby', described.id);
                }

                if (poll.multiple) {
                    mark.setAttribute('role', 'checkbox');
                }

                row.appendChild(mark);

                if (thumb) {
                    row.appendChild(thumb);
                }

                row.appendChild(text);

                // The whole row is the button; its links and picture are not.
                row.addEventListener('click', function (event) {
                    if (event.target.closest('a, .ws-poll-thumb') || mark.disabled || (Date.now() < self.stack.quietUntil)) {
                        return;
                    }

                    if (layout.direct) {
                        self.answerQuestion(item, [option.id], '');
                        return;
                    }

                    var at = draft.ticks.indexOf(option.id);

                    if (at >= 0) {
                        draft.ticks.splice(at, 1);
                    } else if (poll.multiple) {
                        draft.ticks.push(option.id);
                    } else {
                        draft.ticks = [option.id];

                        // One answer: the tick takes the place of the words.
                        if (field) {
                            field.value = '';
                            draft.words = '';
                        }
                    }

                    paint();
                    keep(!poll.multiple && (at < 0));
                });

                if (large) {
                    row.addEventListener('mouseenter', function () { large.show(option); });
                    row.addEventListener('focusin', function () { large.show(option); });
                }

                rows.appendChild(row);
            });

            // An option taken out of the question meanwhile is not sent.
            draft.ticks = draft.ticks.filter(function (id) {
                return poll.options.some(function (option) { return (option.id === id) && (option !== other); });
            });
            paint();

            if (large) {
                var split = el('div', 'ws-qs-split');

                large.node.classList.add('ws-qs-large');
                large.show(poll.options.filter(function (option) { return option.recommended; })[0] || poll.options[0]);
                split.appendChild(large.node);
                split.appendChild(rows);
                card.appendChild(split);
            } else {
                card.appendChild(rows);
            }

            if (layout.send) {
                var line = el('div', 'ws-qs-send');
                var send = button('pg-button pg-button-fill pg-button-sm', t('send'));

                if (other) {
                    field = wordsField(draft.words, t('poll_other_placeholder'), function () { send.click(); });
                    field.disabled = busy;
                    field.setAttribute('data-ws-qs', 'words');
                    field.addEventListener('input', function () {
                        draft.words = field.value;

                        // One answer: the words take the place of the tick.
                        if (!poll.multiple && field.value.trim() && draft.ticks.length) {
                            draft.ticks = [];
                            paint();
                        }

                        keep();
                        // A field that grew takes its lines from the rows.
                        self.fadeQuestions();
                    });
                    field.addEventListener('compositionstart', function () { self.stack.composing = true; });
                    field.addEventListener('compositionend', function () {
                        self.stack.composing = false;

                        if (self.stack.waits) {
                            self.stack.waits = false;
                            window.setTimeout(function () { self.drawQuestions(); }, 0);
                        }
                    });
                    line.appendChild(field);
                }

                send.disabled = busy;
                send.setAttribute('data-ws-qs', 'send');
                send.addEventListener('click', function () {
                    var ids = draft.ticks.slice();
                    var written = field ? field.value.trim() : '';

                    if (Date.now() < self.stack.quietUntil) {
                        return;
                    }

                    if (written) {
                        ids.push(other.id);
                    }

                    if (!ids.length) {
                        self.noteQuestions({ pollId: poll.id, text: t(other ? 'aq_choose_first' : 'qs_choose_first'), words: '' });
                        self.drawQuestions();
                        return;
                    }

                    self.answerQuestion(item, ids, written);
                });
                line.appendChild(send);
                card.appendChild(line);
            }

            card.appendChild(self.questionFootNode(item, layout, busy));
            card.setAttribute('aria-busy', busy ? 'true' : 'false');
            self.questionKept(item, card, false);

            return card;
        },

        // Under the card's title: who asks, and where or when.
        questionSaid: function (item) {
            var message = item.message;

            return [t('qs_asks_you', askerName(t, message)), item.thread ? t('qs_thread', item.thread.title) : message.time];
        },

        // After the card was drawn, and after each tick and word in it.
        // ticked: one answer was just chosen. A view that sends no answer by
        // itself has its say here (pg_assistant_questions.js).
        questionKept: function () {},

        // The foot of the card: whose answer it is, and the way to the
        // question in its conversation.
        questionFootNode: function (item, layout) {
            var self = this;
            var poll = item.message.poll;
            var foot = el('div', 'ws-card-foot ws-qs-foot');
            var go = button('pg-button pg-button-ghost pg-button-sm ws-card-push', t('qs_open'));

            // The box's sentences: whose answer it is, or that the press is it.
            var names = (poll.asked || []).map(function (person) { return person.name; }).join(', ');

            foot.appendChild(el('span', 'ws-card-count', layout.direct ? t('aq_click_answers') : (names ? t('aq_only', names) : '')));
            go.setAttribute('data-ws-qs', 'open');
            go.addEventListener('click', function () {
                self.closeQuestionSheet(function () {
                    if (item.thread) {
                        self.openThread(item.thread.id, item.message_id);
                    } else {
                        self.jumpTo(item.message_id, true);
                    }
                });
            });
            foot.appendChild(go);

            return foot;
        },

        // The question before or after the one in front, left unanswered.
        turnQuestion: function (step) {
            var self = this;
            var items = self.questions.items;
            var at = items.map(function (item) { return item.poll_id; }).indexOf(self.questions.front) + step;

            if ((at < 0) || (at >= items.length)) {
                return;
            }

            var note = (self.questionNotes || {})[self.channel.id];

            // A word about the question left behind goes with it.
            if (note && !note.words) {
                self.noteQuestions(null);
            }

            self.questions.front = items[at].poll_id;
            self.drawQuestions('moved');
            self.sayQuestion();
        },

        questionKeys: function (event) {
            var self = this;
            var root = self.stack.root;

            if (event.altKey || event.ctrlKey || event.metaKey || event.isComposing || event.defaultPrevented) {
                return;
            }

            var rows = root.querySelectorAll('.ws-qs-row');
            var act = questionStackKey(event.key, {
                words: /^(INPUT|TEXTAREA)$/.test(event.target.tagName),
                rtl: window.getComputedStyle(root).direction === 'rtl',
                rows: rows.length
            });

            if (act === null) {
                return;
            }

            event.preventDefault();
            event.stopPropagation();

            // A key held down answers, or folds, once.
            if (event.repeat && (act !== 'prev') && (act !== 'next')) {
                return;
            }

            if (act === 'fold') {
                var sheet = self.stack.sheet;

                if (!self.questionsFolded()) {
                    self.foldQuestions(true);
                }

                // A sheet gives the focus back to its line.
                if (!sheet) {
                    self.leaveQuestions();
                }
            } else if (typeof act === 'number') {
                rows[act - 1].click();
            } else if (!self.questionsFolded()) {
                self.turnQuestion((act === 'next') ? 1 : -1);
            }
        },

        // The focus goes from the stack to the message box; under a finger,
        // where the field would bring the keyboard up, to the button beside it.
        leaveQuestions: function () {
            var plus = this.composerWrap ? this.composerWrap.querySelector('.ws-composer-plus') : null;

            if (this.input && this.input.isConnected && !touchScreen()) {
                this.input.focus({ preventScroll: true });
            } else if (plus) {
                plus.focus({ preventScroll: true });
            }
        },

        // The line of an answer in the conversation (message.answer_line): who
        // answered, the question quiet on one line, the answer strong at its
        // end. A press goes to the question; the chevron opens the line in
        // place to the whole question and the answer, to be read only. Its
        // own data carries the words, so opening asks nothing. Where the
        // question has no line of its own (answersHere) the press opens it too.
        answerLineNode: function (message) {
            var self = this;
            var line = message.answer_line;
            var node = el('div', 'ws-answered');
            var row = el('div', 'ws-answered-line');
            var go = button('ws-answered-go', '');
            var mark = el('span', 'ws-answered-mark');
            var words = line.answer.map(function (one) { return one.text ? one.label + ': ' + one.text : one.label; });
            var open = button('pg-icon-button pg-icon-button-sm ws-answered-open', '', 'bi-chevron-down', t('qs_line_open'));
            var body = el('div', 'ws-answered-body');

            node.setAttribute('data-ws-message', message.id);
            mark.appendChild(icon('bi-check-lg'));
            go.appendChild(mark);
            go.appendChild(el('span', 'ws-answered-who', t('qs_answered', line.by.name)));
            go.appendChild(el('span', 'ws-answered-question', line.question.replace(/\s+/g, ' ')));
            go.appendChild(el('span', 'ws-answered-answer', words.join(', ').replace(/\s+/g, ' ')));
            go.title = t(self.answersHere ? 'qs_line_open' : 'qs_go') + ' · ' + message.time;
            go.addEventListener('click', function () {
                if (self.answersHere) {
                    show(body.hidden);
                } else {
                    self.jumpTo(line.message_id, true);
                }
            });
            row.appendChild(go);
            row.appendChild(open);
            node.appendChild(row);
            body.id = nextId('ws-answered-');
            open.setAttribute('aria-controls', body.id);
            node.appendChild(body);

            function draw() {
                body.appendChild(el('div', 'ws-answered-whole', line.question));

                line.answer.forEach(function (one, index) {
                    var chosen = el('div', 'ws-poll-answer');
                    var text = el('span', 'ws-poll-text');

                    chosen.appendChild(icon('bi-check-lg'));

                    if (one.picture && one.picture.image) {
                        var thumb = button('ws-poll-thumb', '', '', t('poll_picture_open', one.label));
                        var image = el('img');

                        image.src = one.picture.url;
                        image.alt = '';
                        thumb.appendChild(image);
                        thumb.addEventListener('click', function () { viewImages([{ src: one.picture.url, alt: one.label, caption: one.label }], 0); });
                        chosen.appendChild(thumb);
                    }

                    text.appendChild(el('span', 'ws-poll-label', words[index]));

                    if (one.description) {
                        text.appendChild(el('span', 'ws-poll-desc', one.description));
                    }

                    chosen.appendChild(text);
                    body.appendChild(chosen);
                });

                var foot = el('div', 'ws-answered-foot');

                foot.appendChild(el('span', '', (line.asker ? t('qs_asked', line.asker.name) + ' · ' : '') + message.time + ' · ' + t('qs_final')));

                if (!self.answersHere) {
                    var jump = button('pg-button pg-button-ghost pg-button-sm ws-card-push', t('qs_open'));

                    jump.addEventListener('click', function () { self.jumpTo(line.message_id, true); });
                    foot.appendChild(jump);
                }

                body.appendChild(foot);
            }

            function show(on) {
                self.answersOpen = self.answersOpen || {};
                self.answersOpen[message.id] = on;

                if (on && !body.firstChild) {
                    draw();
                }

                body.hidden = !on;
                node.classList.toggle('ws-answered-on', on);
                open.setAttribute('aria-expanded', on ? 'true' : 'false');
            }

            open.addEventListener('click', function () { show(body.hidden); });
            show(!!(self.answersOpen && self.answersOpen[message.id]));

            return node;
        }
    };

    return { methods: methods, wordsField: wordsField, drafts: questionDrafts, busy: questionsBusy };
};
