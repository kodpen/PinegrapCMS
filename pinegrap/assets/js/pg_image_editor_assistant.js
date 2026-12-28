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
 * includes/workspace/assistant_talk_canvas.php), with a picture of the
 * open scene (a JPEG of 1024 px at most on its long side, drawn ahead by
 * the editor's own export while the tab shows).
 *
 * The tab is offered where the editor's config names a person
 * (pg_image_editor_assistant_config()) and the talk's script is on the page
 * (the panel's top bar prints it for a person who may use an assistant);
 * for a person whose "May use assistants" is off the tab stays and a note
 * stands in place of the box. The tab chosen is kept for the person
 * (localStorage). The talk is read the first time the tab opens and is
 * paused while the editor is shut; behind the Layers tab it goes on
 * reading a running request, so its answer reaches the canvas.
 *
 * An answer to a line sent from this canvas may carry operations
 * (change_canvas, assistant_talk_canvas.php). Only the canvas that sent
 * the line runs them: the talk tells it each line it sent (opts.sent) and
 * an answer names the line it answers (asked), so a second canvas open on
 * the same talk draws the answer but never runs it. They run with the
 * scope and the layers chosen of that line, on the scene it was sent from:
 * another scene opened meanwhile stays open and as it is, and a scene
 * deleted since refuses them. They run at once on the
 * document as it stands now, each through editor.change() as one undo
 * step (M.assistApply()); nothing is saved until Save, and closing
 * without Save drops them with the person's own. Under the answer each
 * stands as a row of the work list, a refused one (a layer gone, locked
 * or outside the layers chosen) with its reason, and a quiet line
 * "2 changes applied to the canvas · Undo" undoes the job's steps
 * together while they are still the last steps of the history.
 *
 * A free photo comes as a picture step with its credit and alt text
 * (canvas_ai_photos.php): an Unsplash one with the address its API gave,
 * another by its id, by which the site gives its pixels as it does for a
 * pick of the Photos panel, so it is kept as the site's file on Save. The
 * job waits for those pixels before it runs.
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

    // The scope a request goes with now (M.assistScope()); the notes' part
    // makes it Canvas while notes are pinned, but for "Go on" (goOn).
    Editor.prototype.assistScope = function () {
        return M.assistScope(this.assistPick, this.sel);
    };

    // The fields a line sent from here carries: the outline of the open
    // document in the scope chosen. The scope, the layers chosen and the
    // scene are kept for the answer's steps (assistAsked, then by the
    // line's id in assistSent). goOn: "Go on", which carries no notes.
    Editor.prototype.assistExtra = function (goOn) {
        var self = this, scope = this.assistScope(goOn), notes = (!goOn && this.notesTold) ? this.notesTold() : [];
        var outline = M.assistOutline(this.doc, {
            name: (this.opts.fileId && this.nameEl) ? (this.nameEl.textContent || '') : '',
            scope: scope,
            sel: this.sel.slice(),
            size: M.saveBox(this.doc),
            layerName: function (l) { return self.layerName(l); },
            notes: notes
        });

        // Whether it lies in Files: a loop of a 3D drawing is kept there.
        if (this.drawing3dLoopKeeps && this.drawing3dLoopKeeps()) {
            outline.files = true;
        }

        this.assistAsked = this.assistLine(scope);
        this.assistAsked.notes = notes;

        // The picture of the whole open scene, also with Selection: the
        // layers chosen are read against it. One drawn of another scene (a
        // line sent right after a scene opened) is left out.
        if (this.assistPic && (this.assistPicScene === this.assistAsked.scene)) {
            outline.picture = this.assistPic;

            // The notes' numbers on a copy of it, drawn as the line goes, so
            // they are always the ones told beside it.
            if (notes.length) {
                outline.picture = this.notePicture(outline.picture, notes);
            }
        }

        return { canvas: JSON.stringify(outline) };
    };

    // ---- which scene and layers a line meant ----

    // A scene's id and a layer's id are given again once theirs is deleted
    // (a new "s2", a new "l3"), and a document of one scene names none. So
    // each scene and layer has a mark, a number never given twice, kept
    // beside the document and not in it: a WeakMap from a document (the
    // live one and the history's snapshots, so Undo brings the marks back)
    // to [{ id, mark, list, layers: { layer id: mark } }], a scene each.
    // Followed at every change(), one step at a time: within one step an id
    // that stays is the same scene or layer.
    Editor.prototype.assistMarks = function (doc) {
        var self = this, was = this.assistDocs.get(doc) || this.assistMarked, file = this.opts.fileId || 0, now, scenes;

        // A new history with another file is another canvas opened here.
        if ((this.history !== this.assistHistory) && (file !== this.assistFile)) {
            was = [];
        }

        this.assistHistory = this.history;
        this.assistFile = file;
        scenes = M.sceneList(doc);

        now = scenes.map(function (s) {
            var old = was.filter(function (o) { return o.id === s.id; })[0], layers = {};

            // One scene became several or the other way: the scene is known
            // by its list of layers, which moves with it.
            if (!old && ((s.id === '') || ((was.length === 1) && (was[0].id === '')))) {
                old = was.filter(function (o) { return o.list === s.layers; })[0];
            }

            s.layers.forEach(function (l) {
                layers[l.id] = (old && old.layers[l.id]) || ++self.assistMarkLast;
            });

            return { id: s.id, mark: old ? old.mark : ++self.assistMarkLast, list: s.layers, layers: layers };
        });

        this.assistDocs.set(doc, now);
        this.assistMarked = now;

        return now;
    };

    // The marks' entry of the open scene, or of the scene marked mark
    // (null when the document no longer holds it).
    Editor.prototype.assistScene = function (mark) {
        var marks = this.assistMarks(this.doc);

        if (mark === undefined) {
            return marks[Math.max(0, M.sceneIndex(this.doc))];
        }

        return marks.filter(function (s) { return s.mark === mark; })[0] || null;
    };

    Editor.prototype.assistSceneMark = function () {
        return this.assistScene().mark;
    };

    // What a line sent now goes with: its scope, the layers chosen, its
    // scene (mark and name) and the marks of that scene's layers.
    Editor.prototype.assistLine = function (scope) {
        var scene = this.assistScene(), at = Math.max(0, M.sceneIndex(this.doc));

        return {
            scope: scope,
            sel: (scope === 'selection') ? this.sel.slice() : [],
            scene: scene.mark,
            sceneName: M.sceneList(this.doc)[at].name || t('sceneName').replace('{n}', String(at + 1)),
            layers: scene.layers
        };
    };

    // The talk tells a line it sent: its answer runs here, with line.
    Editor.prototype.assistLineSent = function (id, line) {
        if ((id > 0) && line) {
            this.assistSent[id] = line;
        }
    };

    // Every change follows the marks, and its undo step keeps those before
    // it. The language view works on a document and a history of its own.
    var change = Editor.prototype.change;

    Editor.prototype.change = function (mutate, key, viewOnly) {
        var self = this, past = this.history.past, last = past[past.length - 1], was, out, top;

        if (this.lv) {
            return change.apply(this, arguments);
        }

        was = this.assistMarks(this.doc);
        out = change.call(this, function (doc) {
            mutate(doc);
            self.assistMarks(doc);
        }, key, viewOnly);
        top = past[past.length - 1];

        // The same top: the change made no step of its own.
        if (top && (top !== last) && !this.assistDocs.has(top)) {
            this.assistDocs.set(top, was);
        }

        return out;
    };

    // Undo and Redo: the document left, the newest snapshot of the other
    // side, keeps its marks for the way back.
    var restore = Editor.prototype.restore;

    Editor.prototype.restore = function (snapshot) {
        var self = this, was;

        if (snapshot && !this.lv) {
            was = this.assistMarks(this.doc);
            [this.history.past, this.history.future].forEach(function (list) {
                var left = list[list.length - 1];

                if (left && !self.assistDocs.has(left)) {
                    self.assistDocs.set(left, was);
                }
            });
        }

        return restore.apply(this, arguments);
    };

    // ---- the canvas's picture a line carries ----

    // The talk asks for the line's fields at once, and the editor draws a
    // picture in a promise, so the picture is drawn ahead: a moment after
    // the stage was last drawn, while the Assistant tab shows.
    var PICTURE_WAIT = 300;

    Editor.prototype.assistPictureSoon = function () {
        var self = this;

        if (!this.assistOffered() || settings().off) {
            return;
        }

        clearTimeout(this.assistPicTimer);

        // The stage changed behind the Layers tab: the picture drawn before
        // is no longer this canvas. It is dropped, a drawing under way
        // stops, and renderPanel() draws a new one when the tab shows.
        if (this.assistTab !== 'assistant') {
            this.assistPic = null;
            this.assistPicFlat = null;
            this.assistPicTurn = (this.assistPicTurn || 0) + 1;

            return;
        }

        this.assistPicTimer = setTimeout(function () {
            self.assistPictureDraw();
        }, PICTURE_WAIT);
    };

    // A photo's base as the server draws it (fetchBase(): crop, turns,
    // colour, redaction, on the version the document is drawn on), fetched
    // again only when what it is drawn from changed; an artboard has none.
    Editor.prototype.assistPictureBase = function () {
        var self = this, key;

        if (this.doc.artboard) {
            return Promise.resolve(null);
        }

        if (!this.fetchBase || !this.opts.fileId) {
            return Promise.reject(new Error('base'));
        }

        key = JSON.stringify([this.opts.fileId, this.versionBase || 0, Object.assign({}, this.doc, { layers: [], scenes: [] }), this.redactMasks ? this.redactMasks() : null, this.areaMasks ? this.areaMasks() : null]);

        if (this.assistBase && (this.assistBase.key === key)) {
            return Promise.resolve(this.assistBase.img);
        }

        return this.fetchBase(false, '').then(function (img) {
            self.assistBase = { key: key, img: img };

            return img;
        });
    };

    // The open scene at rest, flattened on white (a JPEG has no alpha), by
    // the editor's own export: { data, scale, x, y }, x and y the canvas
    // point at its top left. A newer drawing wins; a failed one leaves none.
    Editor.prototype.assistPictureDraw = function () {
        var self = this, doc = this.doc, view, box, size, turn, scene;

        if (!this.ready || !doc || (typeof this.renderFrame !== 'function')) {
            return;
        }

        view = (M.sceneCount(doc) > 1) ? M.sceneView(doc, M.sceneIndex(doc)) : doc;
        box = M.saveBox(view);
        size = M.assistPictureSize(box);
        turn = this.assistPicTurn = (this.assistPicTurn || 0) + 1;
        scene = this.assistSceneMark();

        Promise.all([this.assistPictureBase(), this.layersLoaded(view, function () {
            if (turn === self.assistPicTurn) {
                self.assistPictureSoon();
            }
        })]).then(function (got) {
            var base = got[0], lent = self.animBase;

            // A newer drawing, or the export dialog (which owns animBase)
            // open: this one stops.
            if ((turn !== self.assistPicTurn) || self.animBox) {
                return null;
            }

            // renderFrame() paints a photo's base from animBase. Given back
            // only while it is still the one lent: the export dialog,
            // opened meanwhile, sets its own.
            self.animBase = base;

            var giveBack = function () {
                if (!self.animBox && (self.animBase === base)) {
                    self.animBase = lent;
                }
            };

            return self.renderFrame(null, size.w, size.h, null, view).then(function (canvas) {
                giveBack();

                return canvas;
            }, function (error) {
                giveBack();

                throw error;
            });
        }).then(function (canvas) {
            var flat = document.createElement('canvas'), g, data;

            if (!canvas || (turn !== self.assistPicTurn)) {
                return;
            }

            flat.width = size.w;
            flat.height = size.h;
            g = flat.getContext('2d');
            g.fillStyle = '#ffffff';
            g.fillRect(0, 0, size.w, size.h);
            g.drawImage(canvas, 0, 0, size.w, size.h);
            data = M.assistPictureFit(function (quality) {
                return flat.toDataURL('image/jpeg', quality);
            });
            self.assistPic = data ? { data: data, scale: size.scale, x: Math.round(box.x || 0), y: Math.round(box.y || 0) } : null;
            // Its pixels and the part of the canvas they show, for the notes'
            // numbers.
            self.assistPicFlat = data ? { canvas: flat, box: box } : null;
            self.assistPicScene = scene;
        }).catch(function () {
            // A picture that cannot be read (a foreign image) is left out;
            // the line goes with its outline.
            if (turn === self.assistPicTurn) {
                self.assistPic = null;
                self.assistPicFlat = null;
            }
        });
    };

    // Every drawing of the stage asks for a new picture.
    var renderView = Editor.prototype.renderView;

    Editor.prototype.renderView = function () {
        var out = renderView.apply(this, arguments);

        this.assistPictureSoon();

        return out;
    };

    // The holder's parts, made once.
    Editor.prototype.assistParts = function () {
        if (this.assistBox) {
            return this.assistBox;
        }

        var self = this;
        var tabs = X.arrowKeys(el('div', { class: 'pgie-tabline pgie-tabs', role: 'tablist', 'aria-label': t('assistTabs') }));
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

        // Behind Layers the talk stays on the page, hidden, and goes on
        // reading a running request (it reads nothing otherwise), so the
        // answer's steps still arrive.
        if (this.assistTalk && (tab === 'assistant')) {
            this.assistTalk.resume();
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

        // An assistant whose model reads no pictures: said before asking.
        if (this.assistBlind) {
            box.appendChild(el('p', { class: 'pgie-note pgie-ablind', text: this.assistBlind }));
        }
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
        var self = this, parts = this.assistParts(), request = { action: 'assistant_talk_open' }, line = null;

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
            self.assistBlind = (data.assistants || []).some(function (one) {
                return (one.key === data.assistant) && (one.pictures === false);
            }) ? ((data.words || {}).no_pictures || '') : '';
            self.assistScopeRow();
            // Only answers that come after this reading run on the canvas.
            self.assistSeen = (data.lines || []).reduce(function (most, item) {
                return Math.max(most, Number(item.id) || 0);
            }, self.assistSeen);
            self.assistTalk = window.pgAssistantTalk.mount(parts.holder, data, {
                id: 'pgie_assistant',
                place: 'canvas',
                // The saved file names the place; a canvas not saved yet is
                // the canvas alone.
                placeId: function () { return self.opts.fileId || 0; },
                extra: function (goOn) {
                    var fields = self.assistExtra(goOn);

                    line = self.assistAsked;

                    return fields;
                },
                // The lines this canvas sent, each with what it went with:
                // only their answers run here. The talk sends one at a time.
                sent: function (id) { self.assistLineSent(id, line); },
                // Lines asked in the panel, the Studio or the Workspace fold.
                here: 'canvas',
                // The notes pinned on the canvas (pg_image_editor_notes.js):
                // enough for a line with no message, why they cannot go now,
                // and those a sent line went with.
                adds: function () { return self.noteList().length > 0; },
                stops: function () { return self.noteStops(); },
                own: function (item) { return self.assistOwn(item); },
                // Under an answer: the steps it ran on this canvas.
                under: function (item) { return self.assistUnder(item); },
                onPick: function (key) {
                    self.assistChosen = key;

                    if (self.assistTalk) {
                        self.assistTalk.leave();
                    }

                    self.assistTalk = null;
                    self.assistLoad();
                }
            });

            if (self.assistTalk && (self.assistTab === 'assistant')) {
                self.assistTalk.focus();

                // Words another part began a line with before the talk was
                // read.
                if (self.assistBegin) {
                    self.assistTalk.begin(self.assistBegin);
                }
            }

            self.assistBegin = '';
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

    // ---- the answer's steps on the canvas ----

    // The most operations one answer runs (the server keeps as many).
    var JOB_MAX = 60;

    // A row's words: what was done, or why not.
    var DID = { add: 'assistDidAdd', remove: 'assistDidRemove', text: 'assistDidText', box: 'assistDidBox', style: 'assistDidStyle', order: 'assistDidOrder',
        name: 'assistDidName', lock: 'assistDidLock', unlock: 'assistDidUnlock', size: 'assistDidSize', background: 'assistDidBackground', scene: 'assistDidScene',
        look: 'assistDidLook' };
    var WHY = { gone: 'assistGone', outside: 'assistOutside', locked: 'assistLocked', nottext: 'assistNotText', noboard: 'assistNoBoard', nofit: 'assistNoFit',
        noplace: 'assistNoPlace', noroom: 'drawing3dNoRoom' };

    // A free photo's step: the picture's own fields the canvas's step does
    // not set, carried onto the layer it added.
    var PHOTO_KEEP = ['credit', 'alt', 'fileName'];

    function photoCarry(doc, op) {
        var l = doc.layers && doc.layers[doc.layers.length - 1];

        if (l && (l.type === 'image')) {
            PHOTO_KEEP.forEach(function (k) {
                if (op[k] !== undefined) {
                    l[k] = M.clone(op[k]);
                }
            });
        }
    }

    // Whether a step is a copied free photo whose pixels are still to read.
    function photoWaits(op) {
        return !!(op && op.photo && (op.photo.source === 'openverse') && !op.src && !op.photoFailed);
    }

    // Whether a picture step came without its size (a file whose size was
    // never stored, #16579): the canvas measures it first.
    function sizeWaits(op) {
        return !!(op && (op.op === 'add') && (op.type === 'image') && (typeof op.src === 'string') && op.src && !Array.isArray(op.natural) && !op.sizeFailed);
    }

    function stepWaits(op) {
        return photoWaits(op) || sizeWaits(op) || drawingWaits(op);
    }

    // Whether a step is a 3D drawing whose pixels are still to read.
    function drawingWaits(op) {
        return !!(op && (op.op === 'add') && (op.type === 'drawing3d') && !op.src && !op.drawingFailed);
    }

    // A picture's own size, as the canvas's "Picture from Files" measures
    // it: a promise of [w, h].
    function assistMeasure(src) {
        return new Promise(function (resolve, reject) {
            var img = new Image();

            img.onload = function () {
                if ((img.naturalWidth > 0) && (img.naturalHeight > 0)) {
                    resolve([img.naturalWidth, img.naturalHeight]);
                } else {
                    reject(new Error('size'));
                }
            };
            img.onerror = reject;
            img.src = src;
        });
    }

    // The answer's steps with every free photo's pixels read: a
    // promise of a copy; a photo that could not be read is marked failed.
    Editor.prototype.assistPhotos = function (ops) {
        var self = this;

        return Promise.all(ops.map(function (op) {
            var copy;

            if (sizeWaits(op)) {
                copy = M.clone(op);

                return assistMeasure(op.src).then(function (size) {
                    copy.natural = size;

                    return copy;
                }, function () {
                    copy.sizeFailed = true;

                    return copy;
                });
            }

            // Its pixels as the canvas keeps a photo's (pg_image_editor_drawing3d.js).
            if (drawingWaits(op)) {
                return self.assistDrawing(op);
            }

            if (!photoWaits(op)) {
                return op;
            }

            copy = M.clone(op);

            return self.freePhoto(op.photo.id).then(function (pic) {
                copy.src = pic.src;
                copy.natural = [pic.w, pic.h];

                return copy;
            }, function () {
                copy.photoFailed = true;

                return copy;
            });
        }));
    };

    // The talk's scroll box holding node, scrolled to its end.
    function talkToEnd(node) {
        for (var at = node && node.parentNode; at && (at.nodeType === 1); at = at.parentNode) {
            var overflow = window.getComputedStyle(at).overflowY;

            if (((overflow === 'auto') || (overflow === 'scroll')) && (at.scrollHeight > at.clientHeight)) {
                at.scrollTop = at.scrollHeight;

                return;
            }
        }
    }

    function rowText(r) {
        var key = r.ok ? DID[r.did] : WHY[r.reason], text = t(key || 'assistRefused').replace('{name}', function () { return r.name || t('assistLayer'); });

        // A look says how many locked layers it left as they are.
        return r.kept ? text + '. ' + ((r.kept === 1) ? t('lookLeftOne') : t('lookLeft').replace('{n}', r.kept)) : text;
    }

    // Runs fn on doc with the scene id open, then opens again the scene that
    // was: the person's scene stays theirs. Answers fn's answer, and in
    // answer.scene the scene open at its end (a new one, when it added one).
    // Without other scenes, or with id open already, doc stays as fn leaves
    // it. The scene gets a new list of layers, by which the strip knows its
    // kept thumbnail is old.
    function onScene(doc, id, fn) {
        var open = doc.scene, away = !!id && (id !== open), out;

        if (away) {
            M.sceneOpen(doc, id);
        }

        out = fn(doc);
        out.scene = doc.scene || '';
        doc.layers = (doc.layers || []).slice();

        if (away) {
            M.sceneOpen(doc, open);
        }

        return out;
    }

    // Runs an answer's operations on the document as it stands now, each one
    // undo step but a 3D drawing's swap; a refused one changes nothing and the rest go on. line is
    // what the line it answers went with (assistLine()): its scope, its
    // chosen layers and its scene, also when another one is open now.
    // Answers the job: its rows, how many ran and the history's last step
    // then.
    Editor.prototype.assistRun = function (ops, line) {
        var self = this, rows = [], n = 0, scene, at, request, top;
        // The steps that put a new 3D drawing in an old one's place are one
        // step of the history (pg_image_editor_drawing3d.js).
        var swaps = M.assistSwaps ? M.assistSwaps(this.doc, ops) : [];
        // drawn: the 3D drawings laid here, by their id, each its layer's id.
        var make = { name: function (l) { return self.layerName(l); }, drawn: {} };

        if (this.newText) {
            make.text = function (x, y) { return self.newText(x, y); };
        }

        if (this.newShape) {
            make.shape = function (kind) { return self.newShape(kind); };
        }

        // A text of a given width is measured as the stage draws it.
        if (this.textLayout) {
            make.layout = function (l) { return self.textLayout(l); };
        }

        // An svg step, cleaned on the server, made a layer as Import makes it.
        if (this.svgLayer) {
            make.svg = function (text) { return self.svgLayer(text, ''); };
        }

        if (this.textEdit && this.endTextEdit) {
            this.endTextEdit();
        }

        this.history.key = null;
        line = line || this.assistLine('canvas');
        scene = this.assistScene(line.scene);
        at = scene ? scene.id : '';

        // Whether the layer the line knew by this id is another one now.
        var other = function (id) {
            var mark = Object.prototype.hasOwnProperty.call(line.layers, id) ? line.layers[id] : 0, entry = self.assistScene(line.scene);

            return !!mark && !!entry && (entry.layers[id] !== undefined) && (entry.layers[id] !== mark);
        };

        ops.slice(0, JOB_MAX).forEach(function (op, i) {
            var r, swap = swaps[i] || 0, live = self.doc, away = !!at && (at !== live.scene);

            // The line's scene was deleted since: nothing else is changed
            // in its place.
            if (!scene) {
                rows.push({ ok: false, text: rowText({ ok: false, reason: 'gone', name: line.sceneName }) });

                return;
            }

            // A photo whose pixels could not be read is not added.
            if (op && op.photo && (!op.src || op.sizeFailed)) {
                rows.push({ ok: false, text: t('assistPhotoFailed') });

                return;
            }

            if (op && (op.type === 'drawing3d') && !op.src) {
                rows.push({ ok: false, text: t('assistDrawingFailed') });

                return;
            }

            // A picture whose size could not be read is not added as a dot.
            if (op && (op.op === 'add') && (op.type === 'image') && !Array.isArray(op.natural)) {
                rows.push({ ok: false, text: t('assistPictureFailed') });

                return;
            }

            // A layer deleted since, its id a new layer's now: not the one
            // meant, nor one of those chosen.
            if (op && op.layer && other(op.layer)) {
                rows.push({ ok: false, text: rowText({ ok: false, reason: 'gone', name: op.layer }) });

                return;
            }

            request = { scope: line.scope, sel: line.sel.filter(function (id) { return !other(id); }) };

            // Tried on a copy first, so a refused one leaves no empty step.
            // The copy is the document meanwhile: a layer's name counts the
            // layers of its kind there.
            self.doc = M.clone(live);

            try {
                r = onScene(self.doc, at, function (doc) { return M.assistApply(doc, op, request, make); });
            } finally {
                self.doc = live;
            }

            if (r.ok) {
                top = self.history.past[self.history.past.length - 1];
                self.change(function (doc) {
                    onScene(doc, at, function () {
                        var before = { scene: doc.scene, layers: M.clone(doc.layers || []) }, did = M.assistApply(doc, op, request, make);

                        if (op.photo) {
                            photoCarry(doc, op);
                        }

                        // change() carries the open scene's followers alone.
                        if (away) {
                            M.attachKeep(before, doc, self.attachFit.bind(self));
                        }

                        return did;
                    });
                }, swap ? 'assist3d-' + swap : null, true);
                // A step already so, or one with the step before it, makes no
                // undo step of its own: Undo counts those made.
                n += (self.history.past[self.history.past.length - 1] === top) ? 0 : 1;

                if (op.type === 'drawing3d') {
                    make.drawn[op.drawing3d.id] = r.layer;
                }

                // The steps after a new scene go on it.
                at = r.scene;
            }

            rows.push({ ok: r.ok, text: rowText(r) });
        });

        this.history.key = null;

        if (n) {
            this.keepSelection();
            this.render();
        }

        if (this.assistDrawn) {
            this.assistDrawn(Object.keys(make.drawn).map(function (id) { return make.drawn[id]; }));
        }

        return { rows: rows, n: n, top: n ? this.history.past[this.history.past.length - 1] : null, undone: false };
    };

    // Whether a job's steps are still the history's last ones.
    Editor.prototype.assistUndoable = function (job) {
        var past = this.history.past;

        return !!job && (job.n > 0) && !job.undone && (past.length >= job.n) && (past[past.length - 1] === job.top);
    };

    // The job's steps undone together, as as many presses of Undo.
    Editor.prototype.assistUndo = function (job) {
        var snap;

        if (!this.assistUndoable(job)) {
            return false;
        }

        snap = M.clone(this.doc);
        this.assistDocs.set(snap, this.assistMarks(this.doc));

        for (var i = 0; i < job.n; i++) {
            snap = this.history.undo(snap);
        }

        job.undone = true;
        this.restore(snap);

        return true;
    };

    // Whether an answer is to a line this canvas sent: another canvas open
    // on the same talk reads the same answer and must not run it.
    Editor.prototype.assistMine = function (item) {
        var asked = Number(item && item.asked) || 0;

        return (asked > 0) && !!this.assistSent[asked];
    };

    // What stands under an answer in the talk: run the first time an
    // answer to a line sent from here is drawn, then its rows and the quiet
    // line, drawn again with every redraw of the talk.
    Editor.prototype.assistUnder = function (item) {
        var self = this, id = Number(item && item.id) || 0, job = this.assistJobs[id], line = this.assistSent[Number(item && item.asked) || 0], box, steps, quiet, undo;

        if (!job && item && Array.isArray(item.canvas) && item.canvas.length && (id > this.assistSeen) && this.assistMine(item)) {
            if (item.canvas.some(stepWaits)) {
                // Its photos' pixels and its pictures' sizes first; the job
                // runs once they are read.
                job = this.assistJobs[id] = { waiting: true, box: null };
                this.assistPhotos(item.canvas.slice(0, JOB_MAX)).then(function (ops) {
                    var waited = job.box;

                    if (self.finished) {
                        return;
                    }

                    job = self.assistJobs[id] = self.assistRun(ops, line);

                    if (waited && waited.parentNode) {
                        var done = self.assistUnder(item);

                        waited.parentNode.replaceChild(done, waited);
                        // The box grew after the talk drew it: its newest
                        // line kept in sight, as the talk's own draw does.
                        talkToEnd(done);
                    }
                });
            } else {
                job = this.assistJobs[id] = this.assistRun(item.canvas, line);
            }
        }

        if (!job) {
            return null;
        }

        if (job.waiting) {
            job.box = el('div', { class: 'pgie-ajob' }, [el('p', { class: 'pg-text-meta pgie-aquiet', role: 'status', text: t('assistPhotoLoading') })]);

            return job.box;
        }

        box = el('div', { class: 'pgie-ajob' });
        steps = (window.pgAssistantCards && window.pgAssistantCards.steps) ? window.pgAssistantCards.steps(job.rows, {}, false) : null;

        if (steps) {
            box.appendChild(steps);
        }

        if (job.n) {
            quiet = el('p', { class: 'pg-text-meta pgie-aquiet', role: 'status' }, [
                el('span', { text: job.undone ? t('assistUndone') : ((job.n === 1) ? t('assistAppliedOne') : t('assistApplied').replace('{n}', String(job.n))) })
            ]);

            if (this.assistUndoable(job)) {
                undo = el('button', { type: 'button', class: 'pgie-alink', text: t('undo'), onclick: function () {
                    self.assistUndo(job);
                    box.parentNode.replaceChild(self.assistUnder(item), box);
                } });
                quiet.appendChild(document.createTextNode(' · '));
                quiet.appendChild(undo);
            }

            box.appendChild(quiet);
        }

        return box;
    };

    // Whether what the Layers tab shows was pressed between two panel
    // drawings: another tool (the rail, a menu item), Versions or the layers
    // list opened, or the panel asked for (Options, a tool's own panel).
    // before, after: { tool, versionsOpen, layersOpen, sheetOpen }. Layers
    // chosen on the stage, a redraw and a closing change nothing.
    Editor.assistLeaves = function (before, after) {
        if (!before || !after) {
            return false;
        }

        return (after.tool !== before.tool) || (after.versionsOpen && !before.versionsOpen) || (after.layersOpen && !before.layersOpen)
            || (after.sheetOpen && !before.sheetOpen);
    };

    // At every panel drawing: while the Assistant tab is open, a press that
    // belongs to the Layers tab brings that tab back, kept for next time.
    // Before, the panel stayed on the talk and the person switched by hand.
    Editor.prototype.assistFollow = function () {
        var now = { tool: this.tool, versionsOpen: !!this.versionsOpen, layersOpen: !!this.layersOpen, sheetOpen: !!this.sheetOpen };
        var leave = (this.assistTab === 'assistant') && Editor.assistLeaves(this.assistSeenPanel, now);

        this.assistSeenPanel = now;

        if (leave) {
            this.assistTab = 'layers';
            keep('layers');
        }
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

        this.assistFollow();
        this.assistMarkTabs();

        if (this.assistTab !== 'assistant') {
            renderPanel.apply(this, arguments);
            this.panel.classList.remove('pgie-assist-on');
            this.panel.insertBefore(parts.head, this.panel.firstChild);

            // A drawn talk stays on the page, hidden: a talk taken off the
            // page stops reading, and a running request's answer must still
            // reach the canvas.
            if (this.assistTalk) {
                parts.holder.hidden = true;
                this.panel.appendChild(parts.holder);
            }

            return;
        }

        parts.holder.hidden = false;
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

        if (!this.assistPic) {
            this.assistPictureSoon();
        }
    };

    // Closed, the talk stops reading, and the Assistant column of the page
    // reads what was said here. With no talk opened here the column still
    // reads once when the file was saved or a version restored: its cards
    // show the design's picture. A window the browser closed by itself is
    // shown again and its talk goes on.
    var closed = Editor.prototype.onDialogClosed;

    Editor.prototype.onDialogClosed = function () {
        var out = closed.apply(this, arguments);

        if (this.finished && this.assistTalk) {
            this.assistTalk.leave();
        } else if (this.finished && (this.savedResult || this.restoredFile) && window.pgAssistantPanel && window.pgAssistantPanel.catchUp) {
            window.pgAssistantPanel.catchUp('');
        }

        return out;
    };

    // A menu or box of the talk goes before anything of the canvas, also when
    // the focus is no longer in it.
    Editor.escapes.unshift(function () {
        return !!this.assistTalk && window.pgAssistantTalk.escapeOpen(this.dialog);
    });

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
        // What the Layers tab showed at the last panel drawing
        // (assistFollow()).
        this.assistSeenPanel = null;
        // The marks of the scenes and layers (assistMarks()): by document,
        // the last ones read, the last number given, and the history and
        // the file they were read with.
        this.assistDocs = new WeakMap();
        this.assistMarked = [];
        this.assistMarkLast = 0;
        this.assistHistory = null;
        this.assistFile = 0;
        // The newest line read when the talk was drawn, what each line this
        // canvas sent went with (by its id) and the jobs run, by their
        // answer's line.
        this.assistSeen = 0;
        this.assistSent = {};
        this.assistJobs = {};
        // The canvas's picture drawn last (assistPictureDraw()) and its
        // scene's mark, the drawing under way, its timer and the photo's base it drew on.
        this.assistPic = null;
        this.assistPicFlat = null;
        this.assistPicScene = 0;
        this.assistPicTurn = 0;
        this.assistPicTimer = 0;
        this.assistBase = null;
    });
}(window.PgImageEditor.parts));
