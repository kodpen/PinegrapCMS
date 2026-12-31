/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: a language's texts written in the Languages list. "Texts" on
 * a row (pg_image_editor_artboard.js, showLanguages()) opens it: each source
 * text beside a box with its translation, one row at a time. "Save texts"
 * sends the changed boxes alone (action picture_language_texts, which stores
 * them as the Translations screen does); a picture whose texts are all
 * translated then and which a page waits for is drawn at once. A refused
 * text keeps its box with the message under it, one changed elsewhere shows
 * the newer words, and leaving a changed box asks once. A reader without the
 * right to translate sees the boxes closed. The row's head, the two columns'
 * names and the help link, stays in sight while a long list scrolls.
 *
 * The open row outlives the list's redraws: its node, the words typed, the
 * focus and the scroll stay when a draw reads the list again. Its boxes
 * follow the texts the list then holds.
 *
 * A part of window.PgImageEditor, bundled after
 * pg_image_editor_langview.js (pg_js_bundles()); it hangs its code on the
 * editor through PgImageEditor.parts (docs/memory/ui/image-editor-parts.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, t = X.t, el = X.el;

    Editor.inits.push(function () {
        // The open row: its language, boxes (M.languageTextBoxes()), nodes
        // and whether its save is on the way; null while none is open.
        this.langTexts = null;
        // "Leave the texts without saving?": the box under it, the control
        // that had the focus and what follows a leave.
        this.langQuestion = null;
    });

    // Text with {language}, {n} and the like put in, words as they are.
    function put(key, values) {
        return Object.keys(values).reduce(function (text, name) {
            return text.replace('{' + name + '}', function () { return String(values[name]); });
        }, t(key));
    }

    // Whether the Languages list is the box in front.
    function listOpen(editor) {
        return !!(editor.confirmBox && editor.langList && editor.confirmBox.contains(editor.langList));
    }

    function mayWrite(editor) {
        return !!(editor.langData && editor.langData.may_write);
    }

    function rowOf(editor, code) {
        return Array.prototype.filter.call(editor.langList.querySelectorAll('[data-lang]'), function (row) {
            return row.getAttribute('data-lang') === code;
        })[0] || null;
    }

    function focusTexts(editor, code) {
        var row = rowOf(editor, code), b = row && row.querySelector('.pgie-langtexts-btn');

        if (b) {
            b.focus({ preventScroll: true });
        }
    }

    // The arrow of "Texts": down closed, up open (the stylesheet turns it).
    function arrow() {
        var ns = 'http://www.w3.org/2000/svg', svg = document.createElementNS(ns, 'svg'), path = document.createElementNS(ns, 'path');

        svg.setAttribute('viewBox', '0 0 12 12');
        svg.setAttribute('aria-hidden', 'true');
        path.setAttribute('d', 'M2 4l4 4 4-4');
        svg.appendChild(path);

        return svg;
    }

    // Each box as tall as its words: all let go, then all read, then all
    // set, so a long list is laid out once.
    function grow(areas) {
        areas = areas.filter(function (area) { return area.isConnected; });
        areas.forEach(function (area) { area.style.height = 'auto'; });
        areas.map(function (area) {
            return area.scrollHeight ? (area.scrollHeight + area.offsetHeight - area.clientHeight) : 0;
        }).forEach(function (height, i) {
            areas[i].style.height = height ? height + 'px' : '';
        });
    }

    // "Texts" on a row of the list; null where a language has none to show.
    Editor.prototype.langTextsButton = function (lang) {
        var self = this, state = M.languageTextsButton(lang, mayWrite(this)), open = !!(this.langTexts && (this.langTexts.code === lang.code));

        return state ? el('button', { type: 'button', class: 'pgie-btn pgie-langtexts-btn' + (state.primary ? ' pgie-primary' : ''), 'data-act': 'texts',
            'aria-label': t('langTexts') + ': ' + lang.name, 'aria-expanded': open ? 'true' : 'false', 'aria-controls': open ? 'pgie-langtexts' : null, onclick: function () {
                if (self.langTexts && (self.langTexts.code === lang.code)) {
                    self.closeLangTexts();
                } else {
                    self.openLangTexts(lang);
                }
            } }, [el('span', { text: t('langTexts') }), arrow()]) : null;
    };

    // The open row's part under its line, for showLanguages(); null for a
    // closed row.
    Editor.prototype.langTextsPart = function (lang) {
        return (this.langTexts && (this.langTexts.code === lang.code)) ? this.langTexts.node : null;
    };

    Editor.prototype.openLangTexts = function (lang) {
        var self = this;

        this.leaveLangTexts(function () {
            var data = self.langData, row, list = self.langList;

            self.langTexts = { code: lang.code, name: lang.name, boxes: M.languageTextBoxes(lang.texts), lines: [], saving: false };
            self.buildLangTexts(data);
            self.showLanguages();
            grow(self.langTexts.lines.map(function (line) { return line.area; }));
            row = rowOf(self, lang.code);
            focusTexts(self, lang.code);

            if (row) {
                row.scrollIntoView({ block: (row.offsetHeight > list.clientHeight) ? 'start' : 'nearest' });
            }
        });
    };

    // The head line's link to the documentation's section on these texts, in
    // a new tab; null on a site that has no documentation address.
    function helpLink() {
        return X.config().helpTexts ? el('a', { class: 'pgie-ibtn sm pgie-langhelp', href: X.config().helpTexts, target: '_blank', rel: 'noopener',
            title: t('help'), 'aria-label': t('help') + ': ' + t('langTexts') }, [X.icon('help')]) : null;
    }

    // The nodes of the open row, made once: a head line, a line a text, the
    // foot.
    Editor.prototype.buildLangTexts = function (data) {
        var self = this, o = this.langTexts, write = mayWrite(this), names = M.languageTextNames(data.doc, data.kind === 'animation'), width = 0;

        o.lines = o.boxes.map(function (box, i) {
            var id = 'pgie-langtext-' + i, line = {};

            line.area = el('textarea', { rows: '1', dir: 'auto', lang: o.code, placeholder: t('langNotTranslated'), 'aria-label': o.name + ': ' + box.source, disabled: !write, oninput: function () {
                self.langTexts.boxes[i].text = line.area.value;
                self.langTextsState();
                grow([line.area]);
            } });
            line.area.value = box.text;
            line.same = write ? el('button', { type: 'button', class: 'pgie-langsame', text: t('langTextSame'), title: t('langTextSameTitle'),
                'aria-label': t('langTextSameTitle') + ': ' + box.source, onclick: function () {
                    self.langTexts.boxes[i].text = line.area.value = box.source;
                    self.langTextsState();
                    grow([line.area]);
                    line.area.focus();
                } }) : null;
            line.note = el('p', { class: 'pgie-note pgie-error', id: id, role: 'alert' });
            line.cell = el('span', { class: 'pgie-langcell' }, [line.area, line.same]);
            line.node = el('div', { class: 'pgie-langtext' }, [
                el('div', { class: 'pgie-langsrc' }, [
                    el('span', { dir: 'auto', text: box.source }),
                    el('small', { text: box.nodes.map(function (node) { return nameOf(names[node]); }).filter(function (name, at, all) { return name && (all.indexOf(name) === at); }).join(', ') })
                ]),
                el('div', { class: 'pgie-langside' }, [line.cell, line.note])
            ]);

            return line;
        });

        o.error = el('p', { class: 'pgie-note pgie-error', role: 'alert' });
        o.cancel = el('button', { type: 'button', class: 'pgie-btn', text: t(write ? 'cancel' : 'close'), onclick: function () { self.closeLangTexts(); } });
        o.save = write ? el('button', { type: 'button', class: 'pgie-btn pgie-primary', text: t('langTextsSave'), 'aria-keyshortcuts': 'Control+Enter Meta+Enter', onclick: function () { self.saveLangTexts(); } }) : null;
        o.node = el('div', { class: 'pgie-langtexts', id: 'pgie-langtexts', role: 'group', tabindex: '-1', 'aria-label': t('langTexts') + ': ' + o.name, onkeydown: function (e) {
            if ((e.key === 'Enter') && (e.ctrlKey || e.metaKey) && !e.isComposing) {
                e.preventDefault();
                e.stopPropagation();
                self.saveLangTexts();
            }
        } }, [el('div', { class: 'pgie-langtexts-head' }, [el('span', { text: put('langTextsSource', { language: data.source_name || '' }) }), el('span', { text: o.name }), helpLink()])]
            .concat(o.lines.map(function (line) { return line.node; }), [
                o.error,
                el('div', { class: 'pgie-langtexts-foot' }, [el('p', { class: 'pgie-note', text: t(write ? 'langTextsShared' : 'langTextsRole') }), o.cancel, o.save])
            ]));

        // Turned or resized: the words wrap elsewhere.
        if (window.ResizeObserver) {
            new ResizeObserver(function () {
                var now = o.node.clientWidth;

                if (now && (now !== width)) {
                    width = now;
                    grow(o.lines.map(function (line) { return line.area; }));
                }
            }).observe(o.node);
        }

        this.langTextsState();
    };

    // What a text is called under its source: its layer's name, else
    // "Text 2", or "Sticker"; in a picture of several scenes after its
    // scene, "Scene 2, Text 1".
    function nameOf(name) {
        return !name ? '' : (name.scene ? put('sceneName', { n: name.scene }) + ', ' : '') + (name.name || (t('layer_' + name.type) + (name.n ? ' ' + name.n : '')));
    }

    // The open row's nodes as its boxes stand: the missing edge, "Same",
    // the messages, and Save, which waits for a change, for its own save and
    // for a draw.
    Editor.prototype.langTextsState = function () {
        var o = this.langTexts, write = mayWrite(this), busy;

        if (!o) {
            return;
        }

        busy = o.saving;
        o.lines.forEach(function (line, i) {
            var box = o.boxes[i], empty = (box.text.trim() === ''), told = box.note || (box.elsewhere ? t('langTextElsewhere') : '');

            if (line.area.value !== box.text) {
                line.area.value = box.text;
            }

            line.area.readOnly = busy;
            line.cell.classList.toggle('pgie-langmiss', empty);

            if (line.same) {
                line.same.hidden = !empty;
                line.same.disabled = busy;
            }

            line.area[box.refused ? 'setAttribute' : 'removeAttribute']('aria-invalid', 'true');
            line.area[told ? 'setAttribute' : 'removeAttribute']('aria-describedby', line.note.id);

            if (line.note.textContent !== told) {
                line.note.textContent = told;
            }
        });

        if (write) {
            o.save.disabled = busy || this.langBusy || !M.languageTextsChanged(o.boxes).length;
        }
    };

    // The open row over a list read again: its boxes are the texts the
    // picture has now (M.languageTextsFresh()). Lines of the same texts stay;
    // others are made anew in their place, the box in hand with its caret.
    Editor.prototype.langTextsFresh = function (data) {
        var o = this.langTexts, from = document.activeElement, hand = null, node, said, boxes;
        var lang = (data.languages || []).filter(function (l) { return l.code === o.code; })[0];

        if (!lang) {
            return;
        }

        boxes = M.languageTextsFresh(o.boxes, lang.texts);

        if (M.languageTextsAlike(boxes, o.boxes)) {
            o.boxes = boxes;
            this.langTextsState();
            grow(o.lines.map(function (line) { return line.area; }));
            return;
        }

        o.lines.forEach(function (line, i) {
            if (line.area === from) {
                hand = { string: o.boxes[i].string, start: from.selectionStart, end: from.selectionEnd };
            }
        });
        node = o.node;
        said = o.error.textContent;
        o.boxes = boxes;
        this.buildLangTexts(data);
        o.error.textContent = said;

        if (!node || !node.parentNode) {
            return;
        }

        said = node.contains(from);
        node.parentNode.replaceChild(o.node, node);
        grow(o.lines.map(function (line) { return line.area; }));

        if (said) {
            node = o.lines.filter(function (line, i) { return hand && (o.boxes[i].string === hand.string); })[0];
            (node ? node.area : o.node).focus({ preventScroll: true });

            if (node) {
                node.area.setSelectionRange(hand.start, hand.end);
            }
        }
    };

    Editor.prototype.closeLangTexts = function () {
        var self = this, code = this.langTexts ? this.langTexts.code : '';

        this.leaveLangTexts(function () {
            self.langTexts = null;
            self.showLanguages();
            focusTexts(self, code);
        });
    };

    // Goes on with then, once: at once where nothing typed is lost, else
    // after "Leave the texts without saving?". A save on its way is waited
    // for.
    Editor.prototype.leaveLangTexts = function (then) {
        var self = this, o = this.langTexts, box, keep, drop;

        if (this.langQuestion || (o && o.saving)) {
            return;
        }

        if (!o || !M.languageTextsChanged(o.boxes).length) {
            this.langTexts = null;
            then();
            return;
        }

        keep = el('button', { type: 'button', class: 'pgie-btn', text: t('keepEditing'), onclick: function () { self.answerLangTexts(false); } });
        drop = el('button', { type: 'button', class: 'pgie-btn pgie-danger', text: t('discard'), onclick: function () { self.answerLangTexts(true); } });
        box = el('div', { class: 'pgie-confirm', role: 'alertdialog', 'aria-modal': 'true', 'aria-labelledby': 'pgie-langtexts-ask' }, [
            el('div', { class: 'pgie-confirm-box' }, [
                el('h2', { id: 'pgie-langtexts-ask', text: t('langTextsLeave') }),
                el('div', { class: 'pgie-confirm-actions' }, [keep, drop])
            ])
        ]);

        // The question is the box in front while it stands, so Tab, Escape
        // and a stray key are its own; the list waits under it.
        this.langQuestion = { box: this.confirmBox, back: this.confirmReturn, from: document.activeElement, then: then, stale: false };
        this.confirmBox.setAttribute('inert', '');
        this.confirmBox = box;
        this.confirmReturn = null;
        this.root.appendChild(box);
        keep.focus();
    };

    Editor.prototype.answerLangTexts = function (leave) {
        var q = this.langQuestion, from = q.from;

        this.langQuestion = null;
        this.confirmBox.parentNode.removeChild(this.confirmBox);
        this.confirmBox = q.box;
        this.confirmReturn = q.back;
        q.box.removeAttribute('inert');

        if (from && this.root.contains(from) && !from.disabled) {
            from.focus({ preventScroll: true });
        } else {
            this.langTexts.node.focus({ preventScroll: true });
        }

        if (leave) {
            this.langTexts = null;
        }

        // A draw ended meanwhile.
        if (q.stale) {
            this.showLanguages();
        }

        if (leave) {
            q.then();
        }
    };

    // "Save texts": the changed boxes alone. The row closes when every text
    // was taken; else it stays open on the first one that was not.
    Editor.prototype.saveLangTexts = function () {
        var self = this, o = this.langTexts, texts = (o && mayWrite(this)) ? M.languageTextsChanged(o.boxes) : [];

        if (!texts.length || o.saving || this.langBusy || this.langQuestion) {
            return;
        }

        var fail = function (r) {
            o.saving = false;
            self.langBusy = false;
            self.langStatus.textContent = '';
            o.error.textContent = (r && r.message) || t('langTextsError');
            self.showLanguages();
            o.error.scrollIntoView({ block: 'nearest' });

            // The list read again holds none of the row's texts.
            if (self.langTexts !== o) {
                self.langStatus.textContent = o.error.textContent;
                self.langStatus.classList.add('pgie-error');
            }
        };

        o.saving = true;
        this.langBusy = true;
        o.error.textContent = '';
        this.langStatus.classList.remove('pgie-error');
        this.langStatus.textContent = t('langTextsSaving');

        // Save is off now and would let the focus go to the page.
        if (document.activeElement === o.save) {
            o.node.focus({ preventScroll: true });
        }

        this.showLanguages();
        this.request({ action: 'picture_language_texts', file_id: this.langFileId, language: o.code, texts: texts }).then(function (r) {
            // The picture was saved with other texts since the list was read:
            // the row shows them, with what was typed for those still there.
            if (r && r.changed) {
                self.loadLanguages().then(function (data) {
                    fail((data && data.words !== 0) ? { message: t('langTextsChanged') } : r);
                });
                return;
            }

            if (!r || (r.status !== 'success') || !r.language) {
                fail(r);
                return;
            }

            self.langTextsSaved(r);
        }, function () {
            // The browser's own words for a lost connection are no message.
            fail(null);
        });
    };

    Editor.prototype.langTextsSaved = function (r) {
        var self = this, o = this.langTexts, taken = M.languageTextsTaken(o.boxes, r.results), left = -1;
        // Another person saved the picture since the list was read: the row
        // answered is stamped with that document, the list holds the earlier
        // one, and a draw of the two together would be kept as up to date.
        var older = !!(this.langData && r.hash && (r.hash !== this.langData.hash));
        var say = function (drawn) {
            return M.languageTextsSaid(taken.count, drawn).map(function (line) { return put(line.key, { language: o.name, n: line.n }); }).join(' ');
        };

        o.saving = false;
        this.langBusy = false;
        o.boxes = taken.boxes;
        o.boxes.forEach(function (box, i) {
            if ((left < 0) && (box.refused || box.elsewhere)) {
                left = i;
            }
        });

        if (this.langData && !older) {
            this.langData.languages = M.languageRowPut(this.langData.languages, r.language);
        }

        if (left < 0) {
            this.langTexts = null;
        }

        this.langStatus.textContent = say(false);
        this.showLanguages();

        if (left < 0) {
            focusTexts(this, o.code);
        } else {
            grow(o.lines.map(function (line) { return line.area; }));
            o.lines[left].area.focus({ preventScroll: true });
            o.lines[left].node.scrollIntoView({ block: 'nearest' });
        }

        // A picture a page waits for is drawn at once; an animation's copy,
        // made for minutes with the window open, waits for Draw.
        var draw = function (rows) {
            if (self.langData && (self.langData.kind !== 'animation') && (M.languagesWaiting(rows).indexOf(o.code) >= 0)) {
                self.drawLanguages([o.code], { drawn: say(true) || t('langDrawn'), failed: say(false) });
            }
        };

        if (!older) {
            draw([r.language]);
            return;
        }

        this.langBusy = true;
        this.showLanguages();
        this.loadLanguages().then(function (data) {
            self.langBusy = false;
            self.showLanguages();
            draw(data ? data.languages : []);
        });
    };

    // ---- the list around an open row ----

    var showLanguagesLt = Editor.prototype.showLanguages, loadLanguagesLt = Editor.prototype.loadLanguages, openLanguagesLt = Editor.prototype.openLanguages;
    var closeConfirmLt = Editor.prototype.closeConfirm, onEscapeLt = Editor.prototype.onEscape, correctLanguageLt = Editor.prototype.correctLanguage;

    Editor.prototype.openLanguages = function () {
        this.langTexts = null;

        return openLanguagesLt.apply(this, arguments);
    };

    // A list that could not be read again keeps the open row's; one that
    // was gives the row its texts.
    Editor.prototype.loadLanguages = function () {
        var self = this, before = this.langData;

        return loadLanguagesLt.apply(this, arguments).then(function (data) {
            if (!data && self.langTexts) {
                self.langData = before;
            } else if (self.langTexts) {
                self.langTextsFresh(data);
            }

            return data;
        });
    };

    // The rows are made anew: the scroll stays, and the focus goes back to
    // the same control, or to its row's "Texts" where that one is off now.
    Editor.prototype.showLanguages = function () {
        var list = this.langList, from = document.activeElement, row, top, code, act, again;

        if (this.langQuestion) {
            this.langQuestion.stale = true;
            return;
        }

        if (!listOpen(this)) {
            return;
        }

        row = list.contains(from) ? from.closest('[data-lang]') : null;
        code = row ? row.getAttribute('data-lang') : '';
        act = row ? from.getAttribute('data-act') : '';
        top = list.scrollTop;
        showLanguagesLt.apply(this, arguments);

        if (this.langTexts && !list.contains(this.langTexts.node)) {
            this.langTexts = null;
        }

        // The notes give their room to the open row.
        this.langNoteEl.hidden = !!this.langTexts;

        if (this.langTexts) {
            this.langTexts.node.closest('[data-lang]').classList.add('pgie-langopen');
            this.langTextsState();
        }

        if (!this.langProgress) {
            list.scrollTop = top;
        }

        if (!row) {
            return;
        }

        if (list.contains(from)) {
            from.focus({ preventScroll: true });
            return;
        }

        row = rowOf(this, code);
        again = (row && act) ? row.querySelector('[data-act="' + act + '"]') : null;

        if (again && !again.disabled) {
            again.focus({ preventScroll: true });
        } else {
            focusTexts(this, code);
        }
    };

    Editor.prototype.closeConfirm = function () {
        var self = this;

        if (this.langQuestion) {
            this.answerLangTexts(false);
            return;
        }

        if (this.langTexts && listOpen(this)) {
            this.leaveLangTexts(function () { self.closeConfirm(); });
            return;
        }

        return closeConfirmLt.apply(this, arguments);
    };

    // Escape closes the open row, then the list.
    Editor.prototype.onEscape = function () {
        if (!this.saving && !this.langQuestion && this.langTexts && listOpen(this)) {
            this.closeLangTexts();
            return;
        }

        return onEscapeLt.apply(this, arguments);
    };

    Editor.prototype.correctLanguage = function (lang) {
        var self = this;

        this.leaveLangTexts(function () { correctLanguageLt.call(self, lang); });
    };

    // A save of the picture (Ctrl+S) or a close of the editor may take the
    // list with it.
    ['save', 'requestClose'].forEach(function (name) {
        var before = Editor.prototype[name];

        Editor.prototype[name] = function () {
            var self = this, args = arguments;

            if (this.langQuestion || (this.langTexts && (this.langTexts.saving || M.languageTextsChanged(this.langTexts.boxes).length))) {
                this.leaveLangTexts(function () {
                    self.showLanguages();
                    before.apply(self, args);
                });
                return;
            }

            return before.apply(this, args);
        };
    });
}(window.PgImageEditor.parts));
