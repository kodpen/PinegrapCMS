/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: the right panel's Assistant tab. A tab holder at the
 * panel's top, "Layers" and "Assistant"; "Layers" holds what the panel held
 * before, unchanged. "Assistant" holds the person's talk with their
 * assistant, drawn by window.pgAssistantTalk.mount() (pg_assistant_talk.js)
 * in the panel's width: the Context row, the talk, and above the writing
 * box a segment "Selection" | "Canvas" with its target line ("3 layers
 * chosen" or the canvas's name). Selection is offered only while something
 * is chosen. Lines asked elsewhere fold; a line asked here carries the place
 * canvas[:<file id>] and the outline of the open document in the scope
 * chosen (M.assistOutline(), checked again on the server,
 * includes/workspace/assistant_talk_canvas.php).
 *
 * The tab is offered where the editor's config names a person
 * (pg_image_editor_assistant_config()) and the talk's script is on the page
 * (the panel's top bar prints it for a person who may use an assistant);
 * for a person whose "May use assistants" is off the tab stays and a note
 * stands in place of the box. The tab chosen is kept for the person
 * (localStorage). The talk is read the first time the tab opens and is
 * paused while the tab or the editor is shut.
 *
 * The holder is drawn once and put back into the panel on every redraw, so
 * the talk keeps its field, its scroll and its polling.
 *
 * A part of window.PgImageEditor, bundled after every part that draws the
 * panel and before the context menu (pg_js_bundles()), so its panel wraps
 * every other part's; it hangs its
 * code on the editor through PgImageEditor.parts
 * (docs/memory/ui/image-editor-parts.md, ui/image-editor-assistant.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, t = X.t, el = X.el, config = X.config;

    // Where the tab chosen is kept for the person.
    var KEPT = 'pgie.panelTab';

    function kept() {
        try {
            return (window.localStorage && (window.localStorage.getItem(KEPT) === 'assistant')) ? 'assistant' : 'layers';
        } catch (e) {
            return 'layers';
        }
    }

    function keep(tab) {
        try {
            if (window.localStorage) {
                window.localStorage.setItem(KEPT, tab);
            }
        } catch (e) {
            // A browser that keeps nothing opens on Layers next time.
        }
    }

    // The config's part: null, or off and note.
    function settings() {
        var a = config().assistant;

        return (a && (typeof a === 'object')) ? a : null;
    }

    // Whether the tab holder stands in this editor's panel.
    Editor.prototype.assistOffered = function () {
        var a = settings();

        if (!this.panel || this.mini || this.lv || !a) {
            return false;
        }

        return a.off ? true : !!(window.pgAssistantTalk && window.pgAssistantTalk.mount);
    };

    // The scope a request goes with now (M.assistScope()).
    Editor.prototype.assistScope = function () {
        return M.assistScope(this.assistPick, this.sel);
    };

    // The fields a line sent from here carries: the outline of the open
    // document in the scope chosen. The scope and the layers chosen are
    // kept for the answer's steps.
    Editor.prototype.assistExtra = function () {
        var self = this, scope = this.assistScope();
        var outline = M.assistOutline(this.doc, {
            name: (this.opts.fileId && this.nameEl) ? (this.nameEl.textContent || '') : '',
            scope: scope,
            sel: this.sel.slice(),
            size: M.docSize(this.doc),
            layerName: function (l) { return self.layerName(l); }
        });

        this.assistAsked = { scope: scope, sel: (scope === 'selection') ? this.sel.slice() : [] };

        return { canvas: JSON.stringify(outline) };
    };

    // The holder's parts, made once.
    Editor.prototype.assistParts = function () {
        if (this.assistBox) {
            return this.assistBox;
        }

        var self = this;
        var tabs = el('div', { class: 'pgie-seg pgie-tabs', role: 'tablist', 'aria-label': t('assistTabs') });
        var more = el('span', { class: 'pg-assistant-more' });
        var close = X.button('pgie-ibtn sm pgie-sheet-close', t('closePanel'), 'close', function () {
            self.sheetOpen = false;
            self.render();
        });

        [['layers', 'layers'], ['assistant', 'assistTab']].forEach(function (tab) {
            var b = el('button', { type: 'button', role: 'tab', 'data-tab': tab[0], text: t(tab[1]), onclick: function () {
                self.assistShow(tab[0]);
            } });

            tabs.appendChild(b);
        });

        var head = el('div', { class: 'pgie-tabrow' }, [tabs, more, close]);
        var context = el('div', { class: 'pg-assistant-context', hidden: 'hidden' });
        var about = el('div', { class: 'pg-assistant-about', hidden: 'hidden' });
        var talk = el('div', { class: 'pg-assistant-talk' }, [
            el('p', { class: 'pg-text-meta pg-assistant-loading', role: 'status', text: t('assistLoading') })
        ]);
        var scope = el('div', { class: 'pgie-ascope' });
        var foot = el('div', { class: 'pg-assistant-foot', hidden: 'hidden' });
        var holder = el('div', { class: 'pgie-assist', role: 'tabpanel', 'aria-label': t('assistTab') }, [context, about, talk, scope, foot]);

        // The talk's own Escape (a reply taken off, a menu shut) stays in it.
        holder.addEventListener('keydown', function (e) {
            if ((e.key === 'Escape') && e.defaultPrevented) {
                e.stopPropagation();
            }
        });

        this.assistBox = { head: head, tabs: tabs, more: more, holder: holder, talkBox: talk, scope: scope, foot: foot };

        return this.assistBox;
    };

    // The pressed tab, on both tabs' buttons.
    Editor.prototype.assistMarkTabs = function () {
        var on = this.assistTab;

        Array.prototype.forEach.call(this.assistParts().tabs.children, function (b) {
            var pressed = (b.getAttribute('data-tab') === on);

            b.classList.toggle('on', pressed);
            b.setAttribute('aria-selected', pressed ? 'true' : 'false');
        });
        this.assistParts().more.hidden = (on !== 'assistant');
    };

    Editor.prototype.assistShow = function (tab) {
        if (tab === this.assistTab) {
            return;
        }

        this.assistTab = tab;
        keep(tab);

        if (this.assistTalk) {
            if (tab === 'assistant') {
                this.assistTalk.resume();
            } else {
                this.assistTalk.pause();
            }
        }

        this.renderPanel();

        if ((tab === 'assistant') && this.assistTalk) {
            this.assistTalk.focus();
        }
    };

    // The segment and its target line, drawn again with every change of
    // the selection.
    Editor.prototype.assistScopeRow = function () {
        var self = this, box = this.assistParts().scope, scope = this.assistScope(), n = this.sel.length;
        var seg = el('div', { class: 'pgie-seg pgie-ascopeseg', role: 'group', 'aria-label': t('assistScope') });

        [['selection', 'assistSelection'], ['canvas', 'assistCanvas']].forEach(function (item) {
            var on = (item[0] === scope), b = el('button', { type: 'button', class: on ? 'on' : '', 'aria-pressed': on ? 'true' : 'false', text: t(item[1]), onclick: function () {
                self.assistPick = item[0];
                self.assistScopeRow();
            } });

            if ((item[0] === 'selection') && !n) {
                b.disabled = true;
                b.title = t('assistNoChoice');
            }

            seg.appendChild(b);
        });

        var target = (scope === 'selection')
            ? ((n === 1) ? t('assistChosenOne') : t('assistChosen').replace('{n}', String(n)))
            : ((this.nameEl && this.nameEl.textContent) || t('assistUntitled'));

        box.textContent = '';
        box.appendChild(seg);
        box.appendChild(el('p', { class: 'pgie-atarget', text: target }));
    };

    // For a person whose switch is off: the note in place of the box, and
    // no earlier line.
    Editor.prototype.assistNote = function () {
        var parts = this.assistParts();

        parts.talkBox.textContent = '';
        parts.talkBox.appendChild(el('p', { class: 'pgie-note pgie-anote', text: settings().note || '' }));
        parts.scope.hidden = true;
        parts.foot.hidden = true;
        this.assistState = 'drawn';
    };

    // The talk read and drawn into the holder, the first time the tab opens
    // and after the picker chose another assistant.
    Editor.prototype.assistLoad = function () {
        var self = this, parts = this.assistParts(), request = { action: 'assistant_talk_open' };

        if (settings().off) {
            this.assistNote();
            return;
        }

        if (this.assistChosen) {
            request.assistant = this.assistChosen;
        }

        this.assistState = 'loading';
        parts.holder.setAttribute('aria-busy', 'true');

        window.pgAssistantTalk.send(request).done(function (answer) {
            var data = (answer && (answer.status === 'success')) ? answer.data : null;

            if (!data) {
                self.assistFailed(answer && answer.message);
                return;
            }

            self.assistState = 'drawn';
            self.assistTalk = window.pgAssistantTalk.mount(parts.holder, data, {
                id: 'pgie_assistant',
                place: 'canvas',
                // The saved file names the place; a canvas not saved yet is
                // the canvas alone.
                placeId: function () { return self.opts.fileId || 0; },
                extra: function () { return self.assistExtra(); },
                // Lines asked in the panel, the Studio or the Workspace fold.
                here: 'canvas',
                onPick: function (key) {
                    self.assistChosen = key;

                    if (self.assistTalk) {
                        self.assistTalk.pause();
                    }

                    self.assistTalk = null;
                    self.assistLoad();
                }
            });

            if (self.assistTalk && (self.assistTab !== 'assistant')) {
                self.assistTalk.pause();
            } else if (self.assistTalk) {
                self.assistTalk.focus();
            }
        }).fail(function () {
            self.assistFailed('');
        }).always(function () {
            parts.holder.removeAttribute('aria-busy');
        });
    };

    Editor.prototype.assistFailed = function (message) {
        var parts = this.assistParts();

        this.assistState = 'failed';
        parts.talkBox.textContent = '';
        parts.talkBox.appendChild(el('p', { class: 'pg-text-2 pg-assistant-failed', role: 'alert', text: message || t('assistFailed') }));
    };

    // The panel: the tab holder over Layers' panel as it was, or the
    // holder put back as it stands.
    var renderPanel = Editor.prototype.renderPanel;

    Editor.prototype.renderPanel = function () {
        if (!this.assistOffered()) {
            if (this.panel) {
                this.panel.classList.remove('pgie-assist-on');
            }

            return renderPanel.apply(this, arguments);
        }

        var parts = this.assistParts();

        this.assistMarkTabs();

        if (this.assistTab !== 'assistant') {
            renderPanel.apply(this, arguments);
            this.panel.classList.remove('pgie-assist-on');
            this.panel.insertBefore(parts.head, this.panel.firstChild);
            return;
        }

        this.panel.classList.add('pgie-assist-on');
        this.panel.setAttribute('aria-label', t('assistTab'));

        if ((parts.head.parentNode !== this.panel) || (parts.holder.parentNode !== this.panel) || (this.panel.children.length !== 2)) {
            this.panel.textContent = '';
            this.panel.appendChild(parts.head);
            this.panel.appendChild(parts.holder);
        }

        if (!settings().off) {
            this.assistScopeRow();
        }

        if ((this.assistState === null) || (this.assistState === 'failed')) {
            this.assistLoad();
        }
    };

    // Closed, the talk stops reading.
    var closed = Editor.prototype.onDialogClosed;

    Editor.prototype.onDialogClosed = function () {
        if (this.assistTalk) {
            this.assistTalk.pause();
        }

        return closed.apply(this, arguments);
    };

    Editor.inits.push(function () {
        // The tab shown, the scope the person picked, the talk's state
        // (null before the first reading, then loading, drawn or failed),
        // its handle, the assistant the picker chose and what the last
        // line went with.
        this.assistTab = kept();
        this.assistPick = 'selection';
        this.assistState = null;
        this.assistTalk = null;
        this.assistChosen = '';
        this.assistBox = null;
        this.assistAsked = null;
    });
}(window.PgImageEditor.parts));
