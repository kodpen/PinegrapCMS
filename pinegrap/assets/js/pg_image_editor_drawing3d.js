/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: a 3D drawing as a picture layer. Its pixels are a free
 * photo's; the layer's field drawing3d keeps what they were made from:
 *
 *   { scene, kind, id, name, items, free, beside, want }
 *
 * scene is the recipe's JSON text, kind the size shown (draft or final), id
 * the drawing shown, name its first thing's name by language, items, free
 * and beside where its things and its empty sides are, want the id of a
 * full size still to come. A draft is drawn at once; the full size is
 * ordered when the drawing is left (another layer chosen, the panel closed,
 * the canvas saved or exported) and takes the draft's place in the same
 * layer and the same undo step.
 *
 * The 3D mode of the rail's Photo item stands last: a ready thing searched
 * for and placed as such a drawing.
 *
 * The site is asked (actions drawing3d_order, drawing3d_read and
 * drawing3d_picture, includes/fn/drawing_3d_layer.php, and drawing3d_things,
 * includes/fn/drawing_3d_things.php), never the address.
 * While 3D is not offered (config().drawing3d) nothing here shows or asks
 * and a drawing is a picture layer like any other; what drops a recipe
 * holds all the same.
 *
 * The pure functions stand first and join the model (M). A part of
 * window.PgImageEditor bundled after Shadow's, so its part comes first in a
 * picture's panel (docs/memory/ui/image-editor-drawing-3d.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, el = X.el;
    var t = function (key) { return X.t(key); };

    // ---- the model's part ----

    // The bytes all recipes of a document may take together, places
    // included: the document itself is kept up to 1 MB.
    var DRAWING3D_ROOM = 300 * 1024;

    // The layers of every scene of doc that satisfy test.
    function layersOf(doc, test) {
        var lists = [doc.layers || []], out = [];

        (Array.isArray(doc.scenes) ? doc.scenes : []).forEach(function (s) {
            if (s && Array.isArray(s.layers)) {
                lists.push(s.layers);
            }
        });
        lists.forEach(function (layers) {
            layers.forEach(function (l) {
                if (l && test(l)) {
                    out.push(l);
                }
            });
        });

        return out;
    }

    // A picture layer, or the frame a crop on the canvas made of one, that
    // keeps a recipe.
    function drawing3dOn(l) {
        return !!l && ((l.type === 'image') || (l.type === 'frame')) && !!l.src && !!l.drawing3d && (typeof l.drawing3d.scene === 'string') && !!l.drawing3d.id;
    }

    function drawing3dLayers(doc) {
        return layersOf(doc, drawing3dOn);
    }

    // The UTF-8 bytes of a field as the document keeps it.
    function weight(field) {
        return encodeURIComponent(JSON.stringify(field)).replace(/%[0-9A-F]{2}/g, 'x').length;
    }

    // Whether a drawing with this field may be added to doc.
    function drawing3dFits(doc, field) {
        return drawing3dLayers(doc).reduce(function (sum, l) { return sum + weight(l.drawing3d); }, weight(field)) <= DRAWING3D_ROOM;
    }

    // The drawings of doc before a change, for drawing3dKeep().
    function drawing3dSeen(doc) {
        var seen = {};

        drawing3dLayers(doc).forEach(function (l) { seen[l.id] = { src: l.src, id: l.drawing3d.id }; });

        return seen;
    }

    // After a change: a layer whose pixels are no longer its drawing's
    // (another picture in its place, its background removed, a frame
    // emptied) lets its recipe go and is an ordinary picture. A copy keeps
    // it while the document has room for it.
    function drawing3dKeep(seen, doc) {
        layersOf(doc, function (l) { return !!l.drawing3d; }).forEach(function (l) {
            var was = seen[l.id];

            if (!drawing3dOn(l) || (was && (was.id === l.drawing3d.id) && (was.src !== l.src))) {
                delete l.drawing3d;
            }
        });

        drawing3dLayers(doc).filter(function (l) { return !seen[l.id]; }).reverse().forEach(function (l) {
            var field = l.drawing3d;

            delete l.drawing3d;

            if (drawing3dFits(doc, field)) {
                l.drawing3d = field;
            }
        });
    }

    // A layer with a drawing's new pixels, no file of the site yet, and
    // their field; its place, turn and looks stay.
    function drawing3dLaid(l, made) {
        l.src = made.src;
        l.drawing3d = M.clone(made.field);
        delete l.fileId;

        if (made.name) {
            l.fileName = made.name;
        }

        return l;
    }

    // What became of the full sizes, put into doc. ended: the draft's id
    // => { src, field, name } once drawn, or { want: id } while it is
    // awaited, '' when it will not come. How many layers changed.
    function drawing3dSettle(doc, ended) {
        var n = 0;

        drawing3dLayers(doc).forEach(function (l) {
            var d = l.drawing3d, e = ((d.kind !== 'final') && Object.prototype.hasOwnProperty.call(ended, d.id)) ? ended[d.id] : null;

            if (!e) {
                return;
            }

            if (e.src) {
                drawing3dLaid(l, e);
                n++;
            } else if ((d.want || '') !== (e.want || '')) {
                if (e.want) {
                    d.want = e.want;
                } else {
                    delete d.want;
                }

                n++;
            }
        });

        return n;
    }

    // A drawing's name in the panel's language, else in English, else in
    // whatever language it has; '' without one.
    function drawing3dName(field, lang) {
        var names = (field && field.name && (typeof field.name === 'object')) ? field.name : {};
        var own = names[lang] || names[String(lang || '').split('-')[0]] || names.en || names[Object.keys(names)[0]];

        return (typeof own === 'string') ? own : '';
    }

    Object.assign(M, {
        DRAWING3D_ROOM: DRAWING3D_ROOM, drawing3dOn: drawing3dOn, drawing3dLayers: drawing3dLayers, drawing3dFits: drawing3dFits, drawing3dSeen: drawing3dSeen,
        drawing3dKeep: drawing3dKeep, drawing3dLaid: drawing3dLaid, drawing3dSettle: drawing3dSettle, drawing3dName: drawing3dName
    });

    // ---- asking the site ----

    // The most a save waits for full sizes, how long a drawing is asked
    // after at all, and the longest pause before the address is asked again
    // (ms).
    var HOLD = 20000;
    var PATIENCE = 600000;
    var PAUSE = 3600000;

    X.icons.drawing3d = 'M12 3l7.8 4.4v9.2L12 21l-7.8-4.4V7.4zM4.2 7.4L12 11.8l7.8-4.4M12 11.8V21';

    function pause(ms) {
        return new Promise(function (resolve) { setTimeout(resolve, ms); });
    }

    // One action: a promise of how the drawing stands
    // (pg_drawing_3d_told()), never rejected.
    function ask(body) {
        return X.post(body).then(function (r) {
            return r.json();
        }).then(function (answer) {
            if (!answer || (answer.status !== 'success') || !answer.drawing) {
                throw new Error('refused');
            }

            return answer.drawing;
        }).catch(function () {
            return { id: '', state: 'away', wait: 0, message: t('drawing3dAway'), details: '' };
        });
    }

    // Asked again until it has ended; first(d) hears the first answer.
    function follow(self, body, first) {
        var until = Date.now() + PATIENCE, step = function (d) {
            var asked = Date.now();

            if ((d.state !== 'running') || self.finished) {
                return d;
            }

            if (asked > until) {
                return { id: d.id, state: 'away', wait: 0, message: t('drawing3dAway'), details: '' };
            }

            // The site waits for the end itself; an answer that comes at
            // once is not asked for again at once.
            return ask({ action: 'drawing3d_read', id: d.id }).then(function (next) {
                return ((next.state === 'running') && (Date.now() - asked < 1000)) ? pause(1000).then(function () { return next; }) : next;
            }).then(step);
        };

        return ask(body).then(function (d) {
            if (first) {
                first(d);
            }

            return step(d);
        });
    }

    // A finished drawing's pixels as the canvas keeps a photo's: a promise
    // of { src, field, name }, the picture loaded.
    function pixels(self, d) {
        return X.post({ action: 'drawing3d_picture', id: d.id }).then(function (r) {
            if (!r.ok || !/^image\//.test(r.headers.get('Content-Type') || '')) {
                throw new Error('refused');
            }

            return r.blob();
        }).then(function (blob) {
            return self.readPicture(blob);
        }).then(function (pic) {
            return self.picture(pic.src).then(function () {
                return { src: pic.src, field: d.field, name: drawing3dName(d.field, self.drawing3dLang()) };
            });
        });
    }

    Editor.prototype.drawing3dLang = function () {
        return (X.config().drawing3d || {}).lang || 'en';
    };

    // Whether 3D is offered here: the site says so and nothing has said
    // since that the licence no longer has it.
    Editor.prototype.drawing3dOffered = function () {
        return !!X.config().drawing3d && !!this.drawing3d && !this.drawing3d.off;
    };

    // ---- the full size ----

    // The full size of layer l's draft, ordered once: a promise that is
    // over when it is drawn, refused or must wait. again asks once more for
    // one that failed.
    Editor.prototype.drawing3dFinal = function (l, again) {
        var self = this, st = this.drawing3d, from = l.drawing3d.id, job = st.jobs[from];

        if (!this.drawing3dOffered() || (l.drawing3d.kind === 'final')) {
            return Promise.resolve();
        }

        if (job && (!again || (job.state === 'running'))) {
            return job.promise;
        }

        job = st.jobs[from] = { state: 'running', message: '', details: '' };
        job.promise = follow(this, { action: 'drawing3d_order', kind: 'final', scene: l.drawing3d.scene }, function (d) {
            // Its id stands in the document from the order on: a canvas
            // saved meanwhile asks for it when it is opened again.
            if (d.id && (d.state !== 'refused') && (d.state !== 'failed') && (d.state !== 'off')) {
                st.ended[from] = { want: d.id };
                self.drawing3dShow();
            }
        }).then(function (d) {
            if (d.state !== 'done') {
                return d;
            }

            return pixels(self, d).then(function (made) {
                st.ended[from] = made;

                return d;
            }, function () {
                return { id: d.id, state: 'failed', wait: 0, message: t('drawing3dFailed'), details: '' };
            });
        }).then(function (d) {
            job.state = d.state;
            job.message = d.message || '';
            job.details = d.details || '';

            if (d.state === 'off') {
                st.off = true;
            } else if ((d.state === 'refused') || (d.state === 'failed')) {
                st.ended[from] = { want: '' };
            } else if (((d.state === 'away') || (d.state === 'busy')) && (d.wait > 0)) {
                // Asked again once the address may be.
                pause(Math.min(d.wait * 1000, PAUSE)).then(function () {
                    var now = drawing3dLayers(self.doc).filter(function (o) { return o.drawing3d.id === from; })[0];

                    if (!self.finished && now && (st.jobs[from] === job)) {
                        self.drawing3dFinal(now, true);
                    }
                });
            }

            self.drawing3dShow();
        });
        this.drawing3dShow();

        return job.promise;
    };

    // ---- a draft ----

    // Layer id drawn anew as a draft: o.scene (the recipe, else the
    // layer's own), o.change (what changes in it), o.key (the undo step's).
    // What stood there stays, faded, until the draft takes its place as one
    // undo step. A promise of whether it was drawn; a later draft of the
    // layer makes an earlier one count for nothing.
    Editor.prototype.drawing3dDraw = function (id, o) {
        var self = this, st = this.drawing3d, l = this.layer(id), body, job;

        o = o || {};

        if (!this.drawing3dOffered() || !drawing3dOn(l)) {
            return Promise.resolve(false);
        }

        body = { action: 'drawing3d_order', kind: 'draft', scene: o.scene || l.drawing3d.scene };

        if (o.change) {
            body.change = o.change;
        }

        job = st.drafts[id] = { state: 'running', message: '', details: '', redo: o };
        job.promise = follow(this, body).then(function (d) {
            return (d.state === 'done') ? pixels(self, d).then(function (made) { return { state: 'done', made: made }; }, function () {
                return { state: 'failed', message: t('drawing3dFailed') };
            }) : d;
        }).then(function (d) {
            return self.drawing3dFree().then(function () { return d; });
        }).then(function (d) {
            if (self.finished || (st.drafts[id] !== job)) {
                return false;
            }

            if ((d.state !== 'done') || !self.layer(id)) {
                job.state = d.state;
                job.message = d.message || '';
                job.details = d.details || '';
                st.off = st.off || (d.state === 'off');
                self.drawing3dShow();

                return false;
            }

            delete st.drafts[id];
            self.change(function (doc) {
                drawing3dLaid(X.find(doc, id), d.made);
            }, o.key);

            // Drawn while another layer was at hand: it has been left.
            if (!st.shown || (st.shown.id !== id)) {
                self.drawing3dLeave(id);
            }

            return true;
        });
        this.drawing3dShow();

        return job.promise;
    };

    // The drawing of layer id is left: its full size is ordered, unless a
    // draft is still being drawn for it or its last try ended without one.
    Editor.prototype.drawing3dLeave = function (id) {
        var l = this.layer(id), draft = this.drawing3d.drafts[id];

        if (drawing3dOn(l) && !(draft && (draft.state === 'running'))) {
            this.drawing3dFinal(l);
        }
    };

    // "Draw again" after a failure: the draft that failed, else the full
    // size.
    Editor.prototype.drawing3dAgain = function (l) {
        var draft = this.drawing3d.drafts[l.id];

        if (draft) {
            this.drawing3dDraw(l.id, draft.redo);
        } else {
            this.drawing3dFinal(l, true);
        }
    };

    // ---- the document while a save runs ----

    // A save sends the document and then points its pictures at the files
    // it became, so nothing is laid into it meanwhile. A promise of the
    // moment it is free.
    Editor.prototype.drawing3dFree = function () {
        var st = this.drawing3d;

        return (!this.saving || st.holding) ? Promise.resolve() : new Promise(function (resolve) { st.waiting.push(resolve); });
    };

    var setSaving = Editor.prototype.setSaving;

    Editor.prototype.setSaving = function (on) {
        setSaving.apply(this, arguments);

        if (!on && this.drawing3d) {
            this.drawing3dApply();
            this.drawing3d.waiting.splice(0).forEach(function (go) { go(); });
        }
    };

    // What became of the full sizes, into the document. No undo step: every
    // redraw does it, so an undo that brings a draft back shows its full
    // size.
    Editor.prototype.drawing3dApply = function () {
        var st = this.drawing3d;

        if (this.ready && (!this.saving || st.holding) && drawing3dSettle(this.doc, st.ended)) {
            this.layersDirty = true;
            this.settleDirty();
        }
    };

    // The stage, and the panel where a drawing's state shows in it.
    Editor.prototype.drawing3dShow = function () {
        if (this.finished || !this.ready) {
            return;
        }

        this.drawing3dApply();

        if (this.layersOpen || this.selected().some(drawing3dOn)) {
            this.render();
        } else {
            this.renderView();
        }
    };

    // Before a save or an export: the drafts still being drawn, then every
    // draft's full size, for at most HOLD; null when there is nothing to
    // wait for. Afterwards a draft goes as it is and keeps its want.
    Editor.prototype.drawing3dHold = function () {
        var self = this, st = this.drawing3d, drafts, open;

        if (!this.drawing3dOffered()) {
            return null;
        }

        drafts = Object.keys(st.drafts).map(function (id) { return st.drafts[id]; }).filter(function (job) { return job.state === 'running'; });
        open = function () {
            return drawing3dLayers(self.doc).filter(function (l) {
                var job = st.jobs[l.drawing3d.id];

                return (l.drawing3d.kind !== 'final') && (!job || (job.state === 'running'));
            });
        };

        if (!drafts.length && !open().length) {
            return null;
        }

        return Promise.race([pause(HOLD), Promise.all(drafts.map(function (job) { return job.promise; })).then(function () {
            return Promise.all(open().map(function (l) { return self.drawing3dFinal(l); }));
        })]);
    };

    ['save', 'saveToFiles', 'sendTo', 'downloadCanvas', 'startAnimation'].forEach(function (name) {
        var own = Editor.prototype[name];

        if (!own) {
            return;
        }

        Editor.prototype[name] = function () {
            var self = this, args = arguments, st = this.drawing3d, hold = (st && this.ready && !this.saving) ? this.drawing3dHold() : null;

            if (!hold) {
                return own.apply(this, args);
            }

            st.holding = true;
            this.hideMessage();
            this.setSaving(true);
            this.labelSave(t('drawing3dFinal'), t('drawing3dFinal'));
            hold.then(function () {
                if (self.finished) {
                    return;
                }

                self.setSaving(false);
                st.holding = false;

                // Save animation's dialog may have been closed meanwhile.
                if ((name !== 'startAnimation') || self.animBox) {
                    own.apply(self, args);
                }
            });
        };
    });

    // ---- what keeps a recipe ----

    var change = Editor.prototype.change;

    Editor.prototype.change = function (mutate, key, viewOnly) {
        return change.call(this, function (doc) {
            var seen = drawing3dSeen(doc);

            mutate(doc);
            drawing3dKeep(seen, doc);
        }, key, viewOnly);
    };

    // ---- the stage ----

    // Before the layers are drawn: a layer brought back from an older copy
    // (an undo, a paste) takes the full size it has had since. On the first
    // redraw the full sizes the document still waits for are asked for.
    // Then whether a drawing was left: another layer chosen, or its panel
    // closed.
    Editor.views.unshift(function () {
        var self = this, st = this.drawing3d, picked, open, was;

        if (!st || !this.ready) {
            return;
        }

        this.drawing3dApply();

        if (!this.drawing3dOffered()) {
            return;
        }

        if (!st.started) {
            st.started = true;
            drawing3dLayers(this.doc).filter(function (l) { return !!l.drawing3d.want; }).forEach(function (l) {
                pause(0).then(function () { self.drawing3dFinal(l); });
            });
        }

        picked = (((this.tool === 'select') || (this.tool === 'drawing3d')) && !this.layersOpen) ? this.selected() : [];
        open = ((picked.length === 1) && drawing3dOn(picked[0])) ? picked[0].id : '';
        was = st.shown;
        st.shown = open ? { id: open, sheet: !!this.sheetOpen } : null;

        if (was && ((was.id !== open) || (was.sheet && !this.sheetOpen))) {
            pause(0).then(function () {
                if (!self.finished) {
                    self.drawing3dLeave(was.id);
                }
            });
        }
    });

    // A layer whose draft is awaited stands faded under a small spinner.
    Editor.views.push(function () {
        var self = this, st = this.drawing3d, v = this.view, vr;

        if (!st || !this.stage || !this.ready) {
            return;
        }

        if (st.spins && st.spins.parentNode) {
            st.spins.parentNode.removeChild(st.spins);
        }

        st.spins = null;

        if (this.cropping()) {
            return;
        }

        vr = this.viewRect();
        Object.keys(st.drafts).forEach(function (id) {
            var l = self.layer(id), g = (self.layerGroups || {})[id], on = !!l && !l.hidden && (st.drafts[id].state === 'running');

            if (g) {
                g.classList.toggle('pgie-d3wait', on);
            }

            if (on) {
                st.spins = st.spins || self.stage.appendChild(el('div', { class: 'pgie-d3spins', role: 'status', 'aria-label': t('drawing3dDrawing') }));
                st.spins.appendChild(el('span', { class: 'pgie-d3spin', style: 'left: ' + (v.x + (l.x + l.w / 2 - vr.x) * v.k) + 'px; top: ' + (v.y + (l.y + l.h / 2 - vr.y) * v.k) + 'px' }, [
                    el('span', { class: 'pgie-followspin' })
                ]));
            }
        });
    });

    // ---- the layers list ----

    // Its row: the box, and the drawing's name.
    var layerIcon = Editor.prototype.layerIcon;

    Editor.prototype.layerIcon = function (l) {
        return (drawing3dOn(l) && this.drawing3dOffered()) ? 'drawing3d' : layerIcon.apply(this, arguments);
    };

    // ---- the panel ----

    // The part "3D drawing": how the drawing stands, then what kept it from
    // being drawn.
    Editor.prototype.drawing3dPanel = function (l) {
        var self = this, st = this.drawing3d, draft = st.drafts[l.id], final = (l.drawing3d.kind === 'final');
        var full = final ? null : (st.jobs[l.drawing3d.id] || null), going = function (job) { return !!job && (job.state === 'running'); };
        var runs = going(draft) || going(full), job = going(draft) ? null : (draft || (going(full) ? null : full)), rows;
        var state = t(going(draft) ? 'drawing3dDrawing' : (going(full) ? 'drawing3dFinal' : (final ? 'drawing3dFull' : 'drawing3dDraft')));

        rows = [el('p', { class: 'pgie-d3state', role: 'status' }, (runs ? [el('span', { class: 'pgie-followspin', 'aria-hidden': 'true' })] : []).concat([el('span', { text: state })]))];

        if (job && job.message) {
            rows.push(el('p', { class: 'pgie-note', role: 'status', text: job.message }));

            if (job.details) {
                rows.push(el('button', { type: 'button', class: 'pgie-fold', 'aria-expanded': st.details ? 'true' : 'false', onclick: function () {
                    st.details = !st.details;
                    self.renderPanel();
                } }, [el('span', { text: t('drawing3dDetails') }), X.icon('chev')]));

                if (st.details) {
                    rows.push(el('p', { class: 'pgie-note pgie-d3why', lang: 'en', text: job.details }));
                }
            }

            if (['failed', 'away', 'busy'].indexOf(job.state) >= 0) {
                rows.push(el('button', { type: 'button', class: 'pgie-rowbtn', onclick: function () { self.drawing3dAgain(l); } }, [
                    el('span', { text: t('drawing3dAgain') }), X.icon('rotr')
                ]));
            }
        }

        return X.part(t('drawing3dPart'), rows);
    };

    ['image', 'frame'].forEach(function (type) {
        var own = Editor.layerTypes[type], panel = own ? own.panel : null, name = own ? own.name : null;

        if (!own) {
            return;
        }

        own.name = function (l) {
            return (drawing3dOn(l) && this.drawing3dOffered() && drawing3dName(l.drawing3d, this.drawing3dLang())) || (name ? name.apply(this, arguments) : '');
        };

        own.panel = function (body, layers) {
            if (panel) {
                panel.apply(this, arguments);
            }

            if ((layers.length === 1) && drawing3dOn(layers[0]) && this.drawing3dOffered()) {
                body.insertBefore(this.drawing3dPanel(layers[0]), body.firstChild);
            }
        };
    });

    Editor.inits.push(function () {
        // jobs: the full sizes asked for, by their draft's id; ended: what
        // became of them (drawing3dSettle()); drafts: by layer; shown: the
        // drawing whose panel is open; waiting: what a running save holds
        // up.
        this.drawing3d = { off: false, started: false, jobs: {}, ended: {}, drafts: {}, shown: null, holding: false, waiting: [], details: false, spins: null };
    });
    // ---- the 3D mode ----

    // A mode of the rail's Photo item, the Photos mode's panel part by part:
    // a person searches the catalogue's ready things (action
    // drawing3d_things, includes/fn/drawing_3d_things.php) and presses one.
    // Until its draft comes the tile's picture stands on the stage, faded:
    // it is no layer, so a refusal, an undo or a closed canvas leaves
    // nothing behind. The draft then becomes a chosen picture layer in one
    // undo step.

    // The pixels of a placed thing's full size (a side), and the most of the
    // board it takes.
    var THING_SIDE = 1200;
    var THING_SHARE = 0.4;

    // The recipe of one ready thing alone: a cut-out.
    function drawing3dThing(name) {
        return JSON.stringify({ size: [THING_SIDE, THING_SIDE], stage: { transparent: true }, items: [{ id: 'thing', object: name, at: [0, 0] }] });
    }

    // The side of a thing placed on a board of w x h.
    function drawing3dSide(w, h) {
        return Math.min(THING_SIDE, THING_SHARE * w, THING_SHARE * h);
    }

    // Where a thing of this side goes, moved on by step until no other thing
    // stands exactly there: place(n) gives the n-th place, taken the places
    // already used.
    function drawing3dSpot(place, taken) {
        var n = 0, at = place(0), next, used = function (p) {
            return taken.some(function (q) { return (Math.abs(q.x - p.x) < 1) && (Math.abs(q.y - p.y) < 1); });
        };

        while (used(at) && (n < 50)) {
            next = place(++n);

            // Against the board's edge no step goes further.
            if ((next.x === at.x) && (next.y === at.y)) {
                break;
            }

            at = next;
        }

        return at;
    }

    // A finished thing (pixels()) as a picture layer in its box, the
    // picture's own shape kept.
    function drawing3dLayer(made, box) {
        var k = Math.min(box.w / made.w, box.h / made.h), w = made.w * k, h = made.h * k;
        var l = { type: 'image', src: made.src, x: box.x + (box.w - w) / 2, y: box.y + (box.h - h) / 2, w: w, h: h, rot: 0, opacity: 1, drawing3d: M.clone(made.field) };

        if (made.name) {
            l.fileName = made.name;
            l.alt = made.name;
        }

        return l;
    }

    Object.assign(M, { drawing3dThing: drawing3dThing, drawing3dSide: drawing3dSide, drawing3dSpot: drawing3dSpot, drawing3dLayer: drawing3dLayer });

    // While 3D is not offered no list of tools has the mode.
    var resolveTools = M.resolveTools;

    M.resolveTools = function () {
        var tools = resolveTools.apply(this, arguments), list = tools.list.filter(function (id) { return id !== 'drawing3d'; });

        return X.config().drawing3d ? tools : Object.assign({}, tools, { list: list.length ? list : ['select'] });
    };

    // The licence no longer has it: the mode goes from this page's canvases.
    Editor.prototype.drawing3dGone = function () {
        X.config().drawing3d = null;

        if (this.finished || (this.tools.list.indexOf('drawing3d') < 0)) {
            return;
        }

        this.tools = Object.assign({}, this.tools, { list: this.tools.list.filter(function (id) { return id !== 'drawing3d'; }) });

        if (this.tool === 'drawing3d') {
            this.tool = (this.tools.list.indexOf('photos') >= 0) ? 'photos' : 'select';
        }

        this.renderTools();
        this.render();
    };

    // ---- its things ----

    // A page of things for the search and the group asked: the first
    // replaces the tiles, a next one adds to them. An answer to an older
    // search is dropped; one had before is not asked for again.
    Editor.prototype.drawing3dLoad = function (page) {
        var self = this, st = this.d3things, serial = ++st.serial, key = JSON.stringify([st.search.trim(), st.group, page]);
        var take = function (a) {
            st.things = (page === 1) ? a.things : st.things.concat(a.things);
            st.more = !!a.more;
            st.groups = a.groups;
            st.page = page;
            st.status = st.things.length ? '' : 'drawing3dNone';
        };

        st.started = true;
        st.wanted = page;

        if (st.answers[key]) {
            take(st.answers[key]);
            this.drawing3dTiles();
            return;
        }

        st.status = 'drawing3dLoading';
        this.drawing3dTiles();
        X.post({ action: 'drawing3d_things', q: st.search.trim(), group: st.group, page: page }).then(function (r) {
            return r.json();
        }).catch(function () {
            return null;
        }).then(function (a) {
            var ok = !!a && (a.status === 'success') && Array.isArray(a.things), last = -1, tile;

            if (self.finished) {
                return;
            }

            if (a && (a.code === 'off')) {
                self.drawing3d.off = true;
                self.showMessage(a.message || t('drawing3dAway'), true);
                self.drawing3dGone();
                return;
            }

            // One whose pictures did not all come is asked for anew the
            // next time.
            if (ok && a.things.every(function (o) { return !!o.picture; })) {
                st.answers[key] = a;
            }

            if (ok) {
                self.drawing3dHeld(a.held);
            }

            if (serial !== st.serial) {
                return;
            }

            if (ok) {
                last = ((page > 1) && !a.more && !!st.moreBtn && (document.activeElement === st.moreBtn)) ? st.things.length : -1;
                take(a);
            } else {
                st.status = 'drawing3dThingsError';
            }

            self.drawing3dTiles();

            // No more to come: the focus goes from the hidden button to the
            // first of the new tiles.
            tile = (last >= 0) ? st.grid.querySelectorAll('[data-thing]')[last] : null;

            if (tile) {
                tile.focus();
            }
        });
    };

    // What keeps a person from drawing now (the day used up, nobody who
    // draws), until its time is over; null for nothing.
    Editor.prototype.drawing3dHeld = function (told) {
        var self = this, st = this.d3things;

        st.held = (told && (told.wait > 0)) ? told : null;

        if (st.held) {
            pause(Math.min(told.wait * 1000, PAUSE)).then(function () {
                if (!self.finished && (st.held === told)) {
                    st.held = null;
                    self.drawing3dTiles();
                }
            });
        }
    };

    // Whether a thing is being drawn.
    function drawn(self, name) {
        return self.d3things.places.some(function (p) { return p.name === name; });
    }

    // The tiles, More things, the groups and the words over them, wherever
    // the panel shows them.
    Editor.prototype.drawing3dTiles = function () {
        var self = this, st = this.d3things, grid = st.grid, at = document.activeElement, note, held, kept;

        if (!grid) {
            return;
        }

        at = (at && at.getAttribute && grid.contains(at)) ? at.getAttribute('data-thing') : null;

        grid.textContent = '';
        grid.setAttribute('aria-busy', (st.status === 'drawing3dLoading') ? 'true' : 'false');
        held = st.held || st.told;

        if (held && held.message) {
            grid.appendChild(el('p', { class: 'pgie-note', text: held.message }));

            if (held.details) {
                grid.appendChild(el('button', { type: 'button', class: 'pgie-fold pgie-d3fold', 'aria-expanded': st.details ? 'true' : 'false', onclick: function () {
                    st.details = !st.details;
                    self.drawing3dTiles();
                    grid.querySelector('.pgie-d3fold').focus();
                } }, [el('span', { text: t('drawing3dDetails') }), X.icon('chev')]));

                if (st.details) {
                    grid.appendChild(el('p', { class: 'pgie-note pgie-d3why', lang: 'en', text: held.details }));
                }
            }
        }

        if (st.status) {
            note = el('p', { class: 'pgie-note', text: t(st.status) });
        }

        if (note && (st.wanted === 1)) {
            grid.appendChild(note);
        }

        st.things.forEach(function (o) {
            var busy = drawn(self, o.name);
            var tile = el('button', { type: 'button', class: 'pgie-stkfile pgie-ovtile pgie-d3tile' + (busy ? ' pgie-busy' : ''), title: o.label, 'aria-label': o.label, 'aria-busy': busy ? 'true' : 'false', 'data-thing': o.name,
                onclick: function () { self.drawing3dPlace(o); } }, [
                o.picture ? el('img', { src: o.picture, alt: '', decoding: 'async', draggable: 'false' }) : el('span', { class: 'pgie-d3blank' }, [X.icon('drawing3d')]),
                el('span', { class: 'pgie-ovname', text: o.label })
            ]);

            tile.disabled = !!st.held;
            grid.appendChild(tile);
        });

        if (note && (st.wanted > 1)) {
            grid.appendChild(note);
        }

        // It stays while its page is loaded, so the focus stays on it.
        st.moreBtn.hidden = !st.more || (!!st.status && (st.wanted === 1));

        if (st.pick.options.length !== st.groups.length + 1) {
            st.pick.textContent = '';
            [{ key: '', label: t('drawing3dAllGroups') }].concat(st.groups).forEach(function (g) {
                st.pick.appendChild(el('option', { value: g.key, text: g.label }));
            });
        }

        st.pick.value = st.group;

        // The focus stood on a tile: its new copy takes it, else the stage,
        // where the editor's keys arrive.
        if (at !== null) {
            kept = Array.prototype.filter.call(grid.querySelectorAll('[data-thing]'), function (b) { return (b.getAttribute('data-thing') === at) && !b.disabled; })[0];
            (kept || this.stage).focus({ preventScroll: true });
        }
    };

    // The tiles' marks alone, the focus kept: which are being drawn.
    function markTiles(self) {
        Array.prototype.forEach.call(self.d3things.grid ? self.d3things.grid.querySelectorAll('[data-thing]') : [], function (b) {
            var busy = drawn(self, b.getAttribute('data-thing'));

            b.classList.toggle('pgie-busy', busy);
            b.setAttribute('aria-busy', busy ? 'true' : 'false');
        });
    }

    Editor.panels.drawing3d = function (body) {
        var self = this, st = this.d3things, timer = null, rows;
        var find = el('input', { type: 'search', class: 'pgie-input pgie-stkfind pgie-ovfind', value: st.search, maxlength: '100', placeholder: t('drawing3dFind'), 'aria-label': t('drawing3dFind') });

        find.addEventListener('input', function () {
            clearTimeout(timer);
            st.search = find.value;
            timer = setTimeout(function () { self.drawing3dLoad(1); }, 300);
        });
        // The editor's letters stay out of the field.
        find.addEventListener('keydown', function (e) { e.stopPropagation(); });

        st.pick = el('select', { class: 'pgie-select pgie-d3groups', 'aria-label': t('drawing3dGroups') });
        st.pick.addEventListener('change', function () {
            clearTimeout(timer);
            st.group = st.pick.value;
            self.drawing3dLoad(1);
        });
        st.grid = el('div', { class: 'pgie-stkfiles pgie-ovgrid', 'aria-live': 'polite' });
        st.moreBtn = el('button', { type: 'button', class: 'pgie-rowbtn pgie-ovmore', hidden: 'hidden', onclick: function () {
            if (st.status !== 'drawing3dLoading') {
                self.drawing3dLoad(st.page + 1);
            }
        } }, [el('span', { text: t('drawing3dMore') }), X.icon('plus')]);
        rows = [find, st.pick, st.grid, st.moreBtn];

        body.classList.add('pgie-parts');
        body.appendChild(X.part(t('drawing3dThings'), rows));

        if (this.assistOffered && this.assistOffered()) {
            body.appendChild(X.part(null, [el('button', { type: 'button', class: 'pgie-rowbtn', onclick: function () { self.assistShow('assistant'); } }, [
                el('span', { text: t('drawing3dAsk') }), X.icon('bubble')
            ])]));
        }

        // The first opening asks for the first page; a later one draws what
        // was found, or asks again for a refused page and for a page whose
        // pictures did not all come.
        if (st.left && ((st.status === 'drawing3dThingsError') || st.things.some(function (o) { return !o.picture; }))) {
            st.started = false;
        }

        st.left = false;

        if (!st.started) {
            this.drawing3dLoad(1);
        } else {
            this.drawing3dTiles();
        }
    };

    // The selection keeps its handles and its press, as in Photos.
    Editor.selectTools.push('drawing3d');
    Editor.pointers.drawing3d = Editor.pointers.select;

    // ---- a thing placed ----

    // Whether the open scene is the one a thing was pressed in. A canvas of
    // one page names none; that page is the first once there are more.
    function sceneOf(self, p) {
        return p.on || (self.doc.scene ? ((self.doc.scenes || [])[0] || {}).id : '');
    }

    function onScene(self, p) {
        return sceneOf(self, p) === (self.doc.scene || '');
    }

    // The boxes the drawings of the open scene and those awaited stand in.
    function takenSpots(self) {
        return self.doc.layers.filter(drawing3dOn).concat(self.d3things.places.map(function (p) { return p.box; }));
    }

    // A tile pressed: the thing ordered as a draft for the middle of what is
    // seen, or for the point its tile was dropped at. The same thing pressed
    // again while it is being drawn adds nothing.
    Editor.prototype.drawing3dPlace = function (o) {
        var self = this, st = this.d3things, vr = this.viewRect(), side = drawing3dSide(vr.w, vr.h), drop = this.takeTileDrop(), scene, place, at;

        if (!this.drawing3dOffered() || st.held || drawn(this, o.name)) {
            return;
        }

        scene = drawing3dThing(o.name);
        st.told = null;

        if (!drawing3dFits(this.doc, { scene: scene, more: st.places.map(function (p) { return p.scene; }) })) {
            this.drawing3dTold({ message: t('drawing3dNoRoom') });
            return;
        }

        at = drawing3dSpot(function (n) { return self.dropPlace({ at: drop ? drop.at : null, n: n }, side, side); }, takenSpots(this));
        place = { name: o.name, picture: o.picture, scene: scene, on: this.doc.scene || '', box: { x: at.x, y: at.y, w: side, h: side }, made: null, promise: null };
        st.places.push(place);
        place.promise = follow(this, { action: 'drawing3d_order', kind: 'draft', scene: scene }).then(function (d) {
            return (d.state === 'done') ? pixels(self, d).then(function (made) {
                return self.picture(made.src).then(function (img) {
                    place.made = Object.assign({ w: img.naturalWidth || 1, h: img.naturalHeight || 1 }, made);
                });
            }).catch(function () {
                place.told = { state: 'failed', message: t('drawing3dFailed') };
            }) : (place.told = d);
        }).then(function () {
            self.drawing3dLand();
        });
        this.drawing3dTiles();
        this.renderView();
    };

    // What a person is told when a thing was not drawn: on the stage, as the
    // tiles may be scrolled, and over the tiles, where it stays.
    Editor.prototype.drawing3dTold = function (told) {
        var st = this.d3things;

        if ((told.state === 'used') || (told.state === 'away') || (told.state === 'busy')) {
            this.drawing3dHeld(told);
        }

        st.told = st.held ? null : told;

        this.showMessage(told.message || t('drawing3dAway'), true);
        this.drawing3dTiles();
    };

    // The things drawn meanwhile become layers, each one undo step in the
    // scene it was pressed in; those that were not drawn go. Nothing lands
    // while a save runs, a crop or a language's view is open: the next
    // redraw after it lays them in.
    Editor.prototype.drawing3dLand = function () {
        var self = this, st = this.d3things, ended;

        if (this.finished || !this.ready || this.lv || this.cropping() || (this.layerCropping && this.layerCropping()) || (this.saving && !this.drawing3d.holding)) {
            return;
        }

        ended = st.places.filter(function (p) { return p.made || p.told; });

        if (!ended.length) {
            return;
        }

        st.places = st.places.filter(function (p) { return ended.indexOf(p) < 0; });
        ended.forEach(function (p) {
            var on = sceneOf(self, p);

            if (p.told) {
                if (p.told.state === 'off') {
                    self.drawing3d.off = true;
                    self.showMessage(p.told.message || t('drawing3dAway'), true);
                } else {
                    self.drawing3dTold(p.told);
                }
            } else if (!drawing3dFits(self.doc, p.made.field)) {
                self.drawing3dTold({ message: t('drawing3dNoRoom') });
            } else if (onScene(self, p)) {
                self.addLayers([drawing3dLayer(p.made, p.box)], 0);
            } else if ((self.doc.scenes || []).some(function (s) { return s.id === on; })) {
                // Another page is open now: it lands on its own. One whose
                // page is gone is placed nowhere.
                self.change(function (doc) {
                    var s = doc.scenes.filter(function (o) { return o.id === on; })[0], l = drawing3dLayer(p.made, p.box);

                    // A new list: the page's small picture is kept as long
                    // as its list of layers is the same one.
                    l.id = M.newId({ layers: s.layers || [] });
                    s.layers = (s.layers || []).concat([l]);
                });
            }
        });
        markTiles(this);
        this.renderView();

        if (this.drawing3d.off) {
            this.drawing3dGone();
        }
    };

    // An undo while a thing is being drawn takes that thing back, the one
    // pressed last first.
    var undo = Editor.prototype.undo;

    Editor.prototype.undo = function () {
        var self = this, st = this.d3things, mine = st ? st.places.filter(function (p) { return onScene(self, p); }) : [];

        if (!mine.length) {
            return undo.apply(this, arguments);
        }

        st.places.splice(st.places.indexOf(mine[mine.length - 1]), 1);
        markTiles(this);
        this.render();
    };

    // A save waits for the things being drawn too.
    var holdDrawings = Editor.prototype.drawing3dHold;

    Editor.prototype.drawing3dHold = function () {
        var self = this, places = this.d3things.places;

        if (!places.length) {
            return holdDrawings.call(this);
        }

        return Promise.race([pause(HOLD), Promise.all(places.map(function (p) { return p.promise; })).then(function () {
            return holdDrawings.call(self);
        })]);
    };

    // The awaited things over the stage: the tile's picture, faded, under a
    // small spinner.
    Editor.views.push(function () {
        var self = this, st = this.d3things, v = this.view, vr, mine;

        if (!st || !this.stage || !this.ready) {
            return;
        }

        st.left = st.left || (this.tool !== 'drawing3d');

        if (this.drawing3d.off && (this.tools.list.indexOf('drawing3d') >= 0)) {
            pause(0).then(function () { self.drawing3dGone(); });
        }

        if (st.places.some(function (p) { return p.made || p.told; })) {
            pause(0).then(function () { self.drawing3dLand(); });
        }

        if (st.ghosts && st.ghosts.parentNode) {
            st.ghosts.parentNode.removeChild(st.ghosts);
        }

        st.ghosts = null;
        mine = (this.cropping() || this.lv) ? [] : st.places.filter(function (p) { return onScene(self, p); });

        if (this.undoBtn) {
            this.undoBtn.disabled = !mine.length && !this.history.canUndo();
        }

        if (!mine.length) {
            return;
        }

        vr = this.viewRect();
        st.ghosts = this.stage.appendChild(el('div', { class: 'pgie-d3spins', role: 'status', 'aria-label': t('drawing3dDrawing') }));
        mine.forEach(function (p) {
            var b = p.box, side = b.w * v.k;

            st.ghosts.appendChild(el('span', { class: 'pgie-d3ghost', style: 'left: ' + (v.x + (b.x - vr.x) * v.k) + 'px; top: ' + (v.y + (b.y - vr.y) * v.k) + 'px; width: ' + side + 'px; height: ' + side + 'px' }, [
                p.picture ? el('img', { class: 'pgie-d3wait', src: p.picture, alt: '' }) : null,
                el('span', { class: 'pgie-d3spin' }, [el('span', { class: 'pgie-followspin' })])
            ].filter(Boolean)));
        });
    });

    Editor.inits.push(function () {
        // The mode's search, group and answers; the tiles shown; held: what
        // keeps a person from drawing, told: why the last thing was not
        // drawn; places: the things being drawn.
        this.d3things = { search: '', group: '', page: 1, wanted: 1, serial: 0, started: false, left: false, things: [], groups: [], more: false, status: '', answers: {}, held: null, told: null, details: false, places: [],
            ghosts: null, grid: null, moreBtn: null, pick: null };
    });
}(window.PgImageEditor.parts));
