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
 * the same talk draws the answer but never runs it. They run at once on the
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
 * an Openverse one with the addresses its pixels are read from, as a pick
 * of the Photos panel reads them, so it is kept as the site's file on
 * Save. The job waits for those pixels before it runs.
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

        // The picture of the whole open scene, also with Selection: the
        // layers chosen are read against it.
        if (this.assistPic) {
            outline.picture = this.assistPic;
        }

        return { canvas: JSON.stringify(outline) };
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
        var self = this, doc = this.doc, view, box, size, turn;

        if (!this.ready || !doc || (typeof this.renderFrame !== 'function')) {
            return;
        }

        view = (M.sceneCount(doc) > 1) ? M.sceneView(doc, M.sceneIndex(doc)) : doc;
        box = M.saveBox(view);
        size = M.assistPictureSize(box);
        turn = this.assistPicTurn = (this.assistPicTurn || 0) + 1;

        this.assistPictureBase().then(function (base) {
            var lent = self.animBase;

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
        }).catch(function () {
            // A picture that cannot be read (a foreign image) is left out;
            // the line goes with its outline.
            if (turn === self.assistPicTurn) {
                self.assistPic = null;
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
                extra: function () { return self.assistExtra(); },
                // The lines this canvas sent: only their answers run here.
                sent: function (id) {
                    if (id > 0) {
                        self.assistSent[id] = true;
                    }
                },
                // Lines asked in the panel, the Studio or the Workspace fold.
                here: 'canvas',
                // Under an answer: the steps it ran on this canvas.
                under: function (item) { return self.assistUnder(item); },
                onPick: function (key) {
                    self.assistChosen = key;

                    if (self.assistTalk) {
                        self.assistTalk.pause();
                    }

                    self.assistTalk = null;
                    self.assistLoad();
                }
            });

            if (self.assistTalk && (self.assistTab === 'assistant')) {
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

    // ---- the answer's steps on the canvas ----

    // The most operations one answer runs (the server keeps as many).
    var JOB_MAX = 60;

    // A row's words: what was done, or why not.
    var DID = { add: 'assistDidAdd', remove: 'assistDidRemove', text: 'assistDidText', box: 'assistDidBox', style: 'assistDidStyle', order: 'assistDidOrder',
        name: 'assistDidName', lock: 'assistDidLock', unlock: 'assistDidUnlock', size: 'assistDidSize', background: 'assistDidBackground', scene: 'assistDidScene',
        look: 'assistDidLook' };
    var WHY = { gone: 'assistGone', outside: 'assistOutside', locked: 'assistLocked', nottext: 'assistNotText', noboard: 'assistNoBoard', nofit: 'assistNoFit' };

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

    // Whether a step is an Openverse photo whose pixels are still to read.
    function photoWaits(op) {
        return !!(op && op.photo && (op.photo.source === 'openverse') && !op.src && !op.photoFailed);
    }

    // Whether a picture step came without its size (a file whose size was
    // never stored, #16579): the canvas measures it first.
    function sizeWaits(op) {
        return !!(op && (op.op === 'add') && (op.type === 'image') && (typeof op.src === 'string') && op.src && !Array.isArray(op.natural) && !op.sizeFailed);
    }

    function stepWaits(op) {
        return photoWaits(op) || sizeWaits(op);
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

    // An Openverse photo's pixels, its full size else its thumbnail, as a
    // picture of the canvas: a promise of { src, w, h }.
    Editor.prototype.assistPhotoPixels = function (photo) {
        var self = this, get = function (url) {
            if ((typeof url !== 'string') || (url.indexOf('https://') !== 0)) {
                return Promise.reject(new Error('pixels'));
            }

            return window.fetch(url, { credentials: 'omit' }).then(function (r) {
                if (!r.ok) {
                    throw new Error('pixels');
                }

                return r.blob();
            }).then(function (blob) {
                if (!/^image\//.test(blob.type || '')) {
                    throw new Error('pixels');
                }

                return blob;
            });
        };

        return get(photo.full).catch(function () { return get(photo.thumb); }).then(function (blob) {
            return self.readPicture(blob);
        });
    };

    // The answer's steps with every Openverse photo's pixels read: a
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

            if (!photoWaits(op)) {
                return op;
            }

            copy = M.clone(op);

            return self.assistPhotoPixels(op.photo).then(function (pic) {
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
        var key = r.ok ? DID[r.did] : WHY[r.reason];

        return t(key || 'assistRefused').replace('{name}', r.name || t('assistLayer'));
    }

    // Runs an answer's operations on the document as it stands now, each one
    // undo step; a refused one changes nothing and the rest go on. Answers
    // the job: its rows, how many ran and the history's last step then.
    Editor.prototype.assistRun = function (ops) {
        var self = this, request = this.assistAsked || { scope: 'canvas', sel: [] }, rows = [], n = 0;
        var make = { name: function (l) { return self.layerName(l); } };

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

        ops.slice(0, JOB_MAX).forEach(function (op) {
            var r;

            // A photo whose pixels could not be read is not added.
            if (op && op.photo && (!op.src || op.sizeFailed)) {
                rows.push({ ok: false, text: t('assistPhotoFailed') });

                return;
            }

            // A picture whose size could not be read is not added as a dot.
            if (op && (op.op === 'add') && (op.type === 'image') && !Array.isArray(op.natural)) {
                rows.push({ ok: false, text: t('assistPictureFailed') });

                return;
            }

            // Tried on a copy first, so a refused one leaves no empty step.
            r = M.assistApply(M.clone(self.doc), op, request, make);

            if (r.ok) {
                self.change(function (doc) {
                    M.assistApply(doc, op, request, make);

                    if (op.photo) {
                        photoCarry(doc, op);
                    }
                }, null, true);
                n++;
            }

            rows.push({ ok: r.ok, text: rowText(r) });
        });

        if (n) {
            this.keepSelection();
            this.render();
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
        var self = this, id = Number(item && item.id) || 0, job = this.assistJobs[id], box, steps, quiet, undo;

        if (!job && item && Array.isArray(item.canvas) && item.canvas.length && this.assistAsked && (id > this.assistSeen) && this.assistMine(item)) {
            if (item.canvas.some(stepWaits)) {
                // Its photos' pixels and its pictures' sizes first; the job
                // runs once they are read.
                job = this.assistJobs[id] = { waiting: true, box: null };
                this.assistPhotos(item.canvas.slice(0, JOB_MAX)).then(function (ops) {
                    var waited = job.box;

                    if (self.finished) {
                        return;
                    }

                    job = self.assistJobs[id] = self.assistRun(ops);

                    if (waited && waited.parentNode) {
                        var done = self.assistUnder(item);

                        waited.parentNode.replaceChild(done, waited);
                        // The box grew after the talk drew it: its newest
                        // line kept in sight, as the talk's own draw does.
                        talkToEnd(done);
                    }
                });
            } else {
                job = this.assistJobs[id] = this.assistRun(item.canvas);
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
        // What the Layers tab showed at the last panel drawing
        // (assistFollow()).
        this.assistSeenPanel = null;
        // The newest line read when the talk was drawn, the lines this
        // canvas sent (by id) and the jobs run, by their answer's line.
        this.assistSeen = 0;
        this.assistSent = {};
        this.assistJobs = {};
        // The canvas's picture drawn last (assistPictureDraw()), the
        // drawing under way, its timer and the photo's base it drew on.
        this.assistPic = null;
        this.assistPicTurn = 0;
        this.assistPicTimer = 0;
        this.assistBase = null;
    });
}(window.PgImageEditor.parts));
