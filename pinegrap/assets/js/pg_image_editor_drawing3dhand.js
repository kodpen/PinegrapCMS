/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: a 3D drawing changed by hand. Under the part "3D drawing" of
 * a chosen drawing's panel stand its things, their colours, how a thing is
 * turned, room for words, and the scene's ground, light and camera.
 *
 * A touch is an ordinary change of the document: the layer's field
 * drawing3d gets change, the JSON text of what differs from its recipe
 * (scene), while its pixels are still the old ones. A moment after the last
 * touch each recipe awaited like that is ordered as a draft, known by its
 * recipe and its change; drawn, it takes the place of what stood there
 * without an undo step of its own. So an undo, a save or another page needs
 * nothing of its own, and an older draft never lands over a newer one.
 *
 * What the things can take comes from the site (action drawing3d_about,
 * includes/fn/drawing_3d_hand.php), which reads it from the kept catalogue.
 *
 * The pure functions stand first and join the model (M). A part of
 * window.PgImageEditor bundled after pg_image_editor_drawing3d.js
 * (docs/memory/ui/image-editor-drawing-3d-hand.md).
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

    var LIGHTS = ['day', 'warm', 'cool', 'evening', 'night'];

    // The camera's height of a recipe that names none, in degrees, and the
    // most the slider gives: a view from above.
    var ABOVE = 4.5;
    var ABOVE_MOST = 78;

    // The slider of each angle: its place in a thing's turn [x, y, z] and
    // the most it gives to either side.
    var ANGLES = [['drawing3dTurn', 2, 180], ['drawing3dTilt', 0, 90], ['drawing3dLean', 1, 45]];

    function isObject(v) {
        return !!v && (typeof v === 'object') && !Array.isArray(v);
    }

    // JSON text as an object; an empty one for anything else.
    function parsed(text) {
        var v = null;

        try {
            v = (typeof text === 'string') ? JSON.parse(text) : null;
        } catch (err) {
            v = null;
        }

        return isObject(v) ? v : {};
    }

    function hex(v) {
        return ((typeof v === 'string') && /^#[0-9a-f]{6}$/i.test(v)) ? v.toLowerCase() : null;
    }

    // Change more on top of change, both JSON text: a thing's fields one by
    // one, null taking the thing away; the scene's as they are.
    function drawing3dJoined(change, more) {
        var out = parsed(change), add = parsed(more), items = Object.assign({}, out.items);

        Object.keys(isObject(add.items) ? add.items : {}).forEach(function (id) {
            items[id] = (isObject(add.items[id]) && isObject(items[id])) ? Object.assign({}, items[id], add.items[id]) : add.items[id];
        });
        Object.assign(out, add);

        if (Object.keys(items).length) {
            out.items = items;
        }

        return JSON.stringify(out);
    }

    // The recipe of a field with its change in it, as an object.
    function drawing3dWanted(field) {
        var scene = parsed(field.scene), change = parsed(field.change), items = isObject(change.items) ? change.items : {}, out = Object.assign({}, scene, change);

        out.items = (Array.isArray(scene.items) ? scene.items : []).filter(function (o) {
            return isObject(o) && (items[o.id] !== null);
        }).map(function (o) {
            return isObject(items[o.id]) ? Object.assign({}, o, items[o.id]) : o;
        });

        return out;
    }

    // A thing's turn as [x, y, z]: a number alone turns its front.
    function turnOf(turn) {
        var list = Array.isArray(turn) ? turn : [0, 0, (turn === undefined) ? 0 : turn];

        return [0, 1, 2].map(function (i) {
            var v = list[i];

            if (v === undefined) {
                return 0;
            }

            return ((typeof v === 'number') && isFinite(v)) ? v - 360 * Math.floor((v + 180) / 360) : null;
        });
    }

    function heightOf(camera) {
        var v = (camera === undefined) ? ABOVE : (isObject(camera) ? ((camera.height === undefined) ? ABOVE : camera.height) : null);

        return ((typeof v === 'number') && (v >= 0) && (v <= ABOVE_MOST)) ? v : null;
    }

    // What the controls show of a drawing: its things that can be named in
    // a change (id, object), and of the thing item (the first without one)
    // and the scene each value, null where no control has it. about: what
    // the catalogue says of each object.
    function drawing3dShown(field, item, about) {
        var r = drawing3dWanted(field), things = r.items.filter(function (o) { return (typeof o.id === 'string') && !!o.id; });
        var own = things.filter(function (o) { return o.id === item; })[0] || things[0] || null;
        var known = (own && (typeof own.object === 'string') && Object.prototype.hasOwnProperty.call(about || {}, own.object)) ? about[own.object] : null;
        var colors = (own && isObject(own.colors)) ? own.colors : {};

        return {
            things: things.map(function (o) { return { id: o.id, object: (typeof o.object === 'string') ? o.object : '' }; }),
            item: own ? own.id : '',
            // No colours for a thing built of shapes: null.
            colors: (own && known && known.places.length) ? known.places.map(function (p) {
                // One colour for the whole thing covers its places.
                return { place: p.place, color: (colors[p.place] !== undefined) ? hex(colors[p.place]) : ((own.color !== undefined) ? null : p.color) };
            }) : null,
            turn: turnOf(own ? own.turn : 0).map(function (v, i) {
                return ((v === null) || (Math.abs(v) > ANGLES.filter(function (a) { return a[1] === i; })[0][2])) ? null : v;
            }),
            bars: !!(known && known.bars),
            blank: !!(own && own.blank),
            ground: (isObject(r.stage) && (r.stage.transparent === true)) ? 'transparent' : hex(r.stage),
            light: (r.light === undefined) ? 'day' : ((LIGHTS.indexOf(r.light) >= 0) ? r.light : null),
            above: heightOf(r.camera)
        };
    }

    // The change of a field once a control gives a value, JSON text, '' when
    // nothing differs from what is drawn. what: color (with place and own,
    // the colour the thing has by itself), turn (with axis), blank, ground,
    // light or above; item: the thing's id for the first three.
    function drawing3dTouch(field, touch) {
        var scene = parsed(field.scene), wanted = drawing3dWanted(field), change = parsed(field.change), items = isObject(change.items) ? Object.assign({}, change.items) : {};
        var find = function (r) { return (Array.isArray(r.items) ? r.items : []).filter(function (o) { return isObject(o) && (o.id === touch.item); })[0]; };
        var same = function (a, b) { return JSON.stringify(a) === JSON.stringify(b); };
        var was = find(scene), now = find(wanted), slot, value;
        var put = function (to, key, v, drawn) {
            if (drawn) {
                delete to[key];
            } else {
                to[key] = v;
            }
        };

        if (['color', 'turn', 'blank'].indexOf(touch.what) >= 0) {
            if (!was || !now) {
                return field.change || '';
            }

            slot = isObject(items[touch.item]) ? Object.assign({}, items[touch.item]) : {};

            if (touch.what === 'color') {
                value = Object.assign({}, isObject(now.colors) ? now.colors : {});
                value[touch.place] = touch.value;

                // Its own colour again: as if never named.
                if ((touch.value === touch.own) && (was.color === undefined) && !(isObject(was.colors) && (was.colors[touch.place] !== undefined))) {
                    delete value[touch.place];
                }

                put(slot, 'colors', value, same(value, isObject(was.colors) ? was.colors : {}));
            } else if (touch.what === 'turn') {
                value = turnOf(now.turn).map(function (v, i) { return (i === touch.axis) ? touch.value : (v || 0); });
                put(slot, 'turn', value, same(value, turnOf(was.turn)));
            } else {
                put(slot, 'blank', !!touch.value, !!touch.value === !!was.blank);
            }

            if (Object.keys(slot).length) {
                items[touch.item] = slot;
            } else {
                delete items[touch.item];
            }
        } else if (touch.what === 'ground') {
            value = (touch.value === 'transparent') ? { transparent: true } : touch.value;
            put(change, 'stage', value, same(value, scene.stage));
        } else if (touch.what === 'light') {
            put(change, 'light', touch.value, touch.value === ((scene.light === undefined) ? 'day' : scene.light));
        } else if (touch.what === 'above') {
            // The camera's other words stay: a change may replace it whole.
            value = Object.assign({}, isObject(scene.camera) ? scene.camera : {}, { height: touch.value });
            put(change, 'camera', value, touch.value === heightOf(scene.camera));
        }

        put(change, 'items', items, !Object.keys(items).length);

        return Object.keys(change).length ? JSON.stringify(change) : '';
    }

    // The thing of drawing l that lies at x, y of the canvas, the smallest
    // box first: a small one stands before a large one. '' for none.
    function drawing3dThingAt(l, x, y) {
        var pic = (l.type === 'frame') ? (M.deviceKind(l) ? null : M.frameFit(l)) : l, items = isObject(l.drawing3d.items) ? l.drawing3d.items : {};
        var a = -(Number(l.rot) || 0) * Math.PI / 180, dx = x - l.x - l.w / 2, dy = y - l.y - l.h / 2, px, py, best = '', least = Infinity;

        if (!pic || !(pic.w > 0) || !(pic.h > 0)) {
            return '';
        }

        px = (l.x + l.w / 2 + dx * Math.cos(a) - dy * Math.sin(a) - pic.x) / pic.w * 100;
        py = (l.y + l.h / 2 + dx * Math.sin(a) + dy * Math.cos(a) - pic.y) / pic.h * 100;

        if (l.mirror && (l.type === 'image')) {
            px = 100 - px;
        }

        Object.keys(items).forEach(function (id) {
            var b = isObject(items[id]) ? items[id].box : null, size = Array.isArray(b) ? (b[2] - b[0]) * (b[3] - b[1]) : 0;

            if ((size > 0) && (size < least) && (px >= b[0]) && (px <= b[2]) && (py >= b[1]) && (py <= b[3])) {
                best = id;
                least = size;
            }
        });

        return best;
    }

    Object.assign(M, { drawing3dJoined: drawing3dJoined, drawing3dWanted: drawing3dWanted, drawing3dShown: drawing3dShown, drawing3dTouch: drawing3dTouch, drawing3dThingAt: drawing3dThingAt });

    // ---- the drafts awaited ----

    // How long after the last touch a draft is ordered (ms).
    var REST = 600;

    function waits(l) {
        return !!l.drawing3d.change;
    }

    // What a draft is known by.
    function keyOf(l) {
        return l.drawing3d.scene + '\n' + l.drawing3d.change;
    }

    // Whether pixels may be laid into the document now.
    function free(self) {
        return !self.lv && !self.cropping() && !(self.layerCropping && self.layerCropping()) && (!self.saving || self.drawing3d.holding);
    }

    // Before the layers are drawn: the drafts that have come go into their
    // layers, one nobody waits for any more is stopped, and what is newly
    // awaited is ordered once no touch has come for a moment.
    Editor.prototype.drawing3dAsk = function () {
        var self = this, st = this.d3hand, wanted = {}, missing;

        if (!st || !this.ready || !this.drawing3dOffered()) {
            return;
        }

        if (free(this)) {
            this.drawing3dTake();
        }

        M.drawing3dLayers(this.doc).filter(waits).forEach(function (l) { wanted[keyOf(l)] = l.drawing3d; });
        Object.keys(st.asks).forEach(function (key) {
            var job = st.asks[key];

            if ((job.state === 'running') && !wanted[key]) {
                delete st.asks[key];
                X.post({ action: 'drawing3d_stop', scene: job.scene, change: job.change }).catch(function () {});
            } else if ((job.wait > 0) && !self.d3things.held) {
                // What kept it from being drawn is over.
                delete st.asks[key];
            }
        });

        missing = this.d3things.held ? [] : Object.keys(wanted).filter(function (key) { return !st.asks[key]; });

        if (missing.join('\n') === st.missing) {
            return;
        }

        st.missing = missing.join('\n');
        clearTimeout(st.timer);

        if (missing.length) {
            st.timer = setTimeout(function () { self.drawing3dOrder(); }, REST);
        }
    };

    // Every recipe awaited and not asked for yet, ordered now.
    Editor.prototype.drawing3dOrder = function () {
        var self = this, st = this.d3hand;

        clearTimeout(st.timer);
        st.missing = '';

        if (this.finished || !this.drawing3dOffered() || this.d3things.held) {
            return;
        }

        M.drawing3dLayers(this.doc).filter(waits).forEach(function (l) {
            var key = keyOf(l), job;

            if (st.asks[key]) {
                return;
            }

            job = st.asks[key] = { state: 'running', wait: 0, message: '', details: '', scene: l.drawing3d.scene, change: l.drawing3d.change, made: null };
            job.promise = X.drawing3d.follow(self, { action: 'drawing3d_order', kind: 'draft', scene: job.scene, change: job.change }).then(function (d) {
                return (d.state !== 'done') ? d : X.drawing3d.pixels(self, d).then(function (made) {
                    job.made = made;

                    return d;
                }, function () {
                    return { state: 'failed', message: t('drawing3dFailed') };
                });
            }).then(function (d) {
                if (self.finished || (st.asks[key] !== job)) {
                    return;
                }

                job.state = d.state;
                job.message = d.message || '';
                job.details = d.details || '';

                if (d.state === 'off') {
                    self.drawing3d.off = true;
                } else if (['used', 'away', 'busy'].indexOf(d.state) >= 0) {
                    job.wait = Number(d.wait) || 0;

                    if (job.wait > 0) {
                        self.drawing3dHeld(d);
                    }
                }

                self.drawing3dAsk();
                self.drawing3dShow();
            });
        });
        this.drawing3dShow();
    };

    // The drafts that have come, into every layer that waits for them, with
    // the words on their things; no undo step, as with a full size. A
    // refused change goes: the controls show what is drawn.
    Editor.prototype.drawing3dTake = function () {
        var self = this, st = this.d3hand, landed = [], n = 0, before, past, open;
        var jobOf = function (l) {
            var job = (M.drawing3dOn(l) && waits(l)) ? st.asks[keyOf(l)] : null;

            return (job && (job.made || (job.state === 'refused'))) ? job : null;
        };
        var into = function (layers) {
            layers.forEach(function (l) {
                var job = jobOf(l);

                if (!job) {
                    return;
                }

                n++;

                if (job.made) {
                    M.drawing3dLaid(l, job.made);
                    landed.push(l);
                } else {
                    delete l.drawing3d.change;
                    st.told = { of: l.drawing3d.id, job: job };
                }
            });
        };

        if (!M.drawing3dLayers(this.doc).some(jobOf)) {
            return;
        }

        before = M.clone(this.doc);
        into(this.doc.layers);
        this.drawing3dRefit(before);
        (this.doc.scenes || []).forEach(function (s) {
            var was, seen = n;

            if (!Array.isArray(s.layers)) {
                return;
            }

            was = M.clone(s.layers);
            into(s.layers);

            if (n !== seen) {
                // A new list: the page's small picture is drawn anew.
                s.layers = s.layers.slice();
                self.drawing3dRefitClosed(was, s.layers);
            }
        });

        // A refused touch leaves no undo step that does nothing.
        past = this.history.past;

        while (past.length && M.sameDocument(past[past.length - 1], this.doc)) {
            past.pop();
            this.history.key = null;
        }

        if (this.undoBtn) {
            this.undoBtn.disabled = !this.history.canUndo();
        }

        this.layersDirty = true;
        this.settleDirty();

        // Drawn after the drawing was left: its full size is ordered. A copy
        // of the one at hand gets it with that one.
        open = this.drawing3d.shown ? this.layer(this.drawing3d.shown.id) : null;
        landed.filter(function (l) { return !M.drawing3dOn(open) || (open.drawing3d.id !== l.drawing3d.id); }).forEach(function (l) {
            X.drawing3d.pause(0).then(function () {
                if (!self.finished) {
                    self.drawing3dFinal(l);
                }
            });
        });
    };

    // How the draft of layer l stands: its change's, what keeps everything
    // from being drawn, or why its last change was not.
    var jobOfLayer = Editor.prototype.drawing3dJob;

    Editor.prototype.drawing3dJob = function (l) {
        var st = this.d3hand, job = jobOfLayer.apply(this, arguments), held = this.d3things.held;

        if (job && (job.state === 'running')) {
            return job;
        }

        job = waits(l) ? (st.asks[keyOf(l)] || null) : job;

        if (job && (job.state === 'running')) {
            return job;
        }

        if (held) {
            return { state: 'held', message: held.message, details: held.details || '' };
        }

        return job || ((!waits(l) && st.told && (st.told.of === l.drawing3d.id)) ? st.told.job : null);
    };

    // "Draw again" of a change that was not drawn.
    var again = Editor.prototype.drawing3dAgain;

    Editor.prototype.drawing3dAgain = function (l) {
        if (!waits(l)) {
            return again.apply(this, arguments);
        }

        delete this.d3hand.asks[keyOf(l)];
        this.drawing3dOrder();
    };

    // A save and an export: what is awaited is ordered at once and waited
    // for before the full sizes are.
    var hold = Editor.prototype.drawing3dHold;

    Editor.prototype.drawing3dHold = function () {
        var self = this, st = this.d3hand, going;

        if (!this.drawing3dOffered() || !M.drawing3dLayers(this.doc).some(waits)) {
            return hold.call(this);
        }

        this.drawing3dOrder();
        going = Object.keys(st.asks).map(function (key) { return st.asks[key]; }).filter(function (job) { return job.state === 'running'; });

        return !going.length ? hold.call(this) : Promise.race([X.drawing3d.pause(X.drawing3d.HOLD), Promise.all(going.map(function (job) { return job.promise; })).then(function () {
            return hold.call(self);
        })]);
    };

    // ---- what the things can take ----

    // Asked of the site once a thing, with what keeps a person from drawing.
    Editor.prototype.drawing3dAbout = function (l) {
        var self = this, st = this.d3hand, names = M.drawing3dWanted(l.drawing3d).items.map(function (o) { return o.object; }).filter(function (name, i, all) {
            return (typeof name === 'string') && !!name && (all.indexOf(name) === i) && !Object.prototype.hasOwnProperty.call(st.about, name);
        });

        if (st.asking || st.missed || (st.heard && !names.length)) {
            return;
        }

        st.asking = true;
        X.post({ action: 'drawing3d_about', things: names }).then(function (r) {
            return r.json();
        }).catch(function () {
            return null;
        }).then(function (a) {
            st.asking = false;

            if (self.finished) {
                return;
            }

            if (a && (a.code === 'off')) {
                self.drawing3d.off = true;
                self.drawing3dGone();
                self.render();
                return;
            }

            if (a && (a.status === 'success') && a.things) {
                st.heard = true;
                names.forEach(function (name) { st.about[name] = a.things[name] || { label: '', bars: false, places: [] }; });

                if (a.held) {
                    self.drawing3dHeld(a.held);
                }
            } else {
                st.missed = true;
            }

            self.drawing3dShow();
        });
    };

    // ---- a touch ----

    // One control of layer id's drawing moved: live while a slider or the
    // colour field moves, one undo step a drag.
    Editor.prototype.drawing3dHand = function (id, touch, live) {
        var l = this.layer(id), change = l ? M.drawing3dTouch(l.drawing3d, touch) : '';

        if (!l) {
            return;
        }

        this.d3hand.told = null;

        if (change !== (l.drawing3d.change || '')) {
            this.change(function (doc) {
                var d = doc.layers.filter(function (o) { return o.id === id; })[0].drawing3d;

                if (change) {
                    d.change = change;
                } else {
                    delete d.change;
                }
            }, ['drawing3d', id, touch.what, touch.item || '', touch.place || touch.axis || ''].join('-'), live);
        } else if (!live) {
            this.render();
        }

        if (!live) {
            this.history.key = null;
        }
    };

    // The drawing as it was when its panel opened, kept up with its files
    // and its full size while the recipe is the same.
    function base(self) {
        var st = self.d3hand, b = st.base, sheet = !!self.sheetOpen, open = self.drawing3dOffered() && !self.layersOpen && (['select', 'drawing3d'].indexOf(self.tool) >= 0);
        var picked = open ? self.selected() : [], l = ((picked.length === 1) && M.drawing3dOn(picked[0])) ? picked[0] : null;
        var fresh = l && (!b || (b.id !== l.id) || (b.scene !== (self.doc.scene || '')) || (sheet && !b.sheet));

        if (!l) {
            st.base = null;
            st.missed = false;
        } else if (fresh || (!waits(l) && !b.layer.drawing3d.change && (l.drawing3d.scene === b.layer.drawing3d.scene) && (l.src !== b.layer.src))) {
            st.base = { id: l.id, scene: self.doc.scene || '', sheet: sheet, layer: M.clone(l) };
        } else {
            b.sheet = sheet;
        }
    }

    // Reset: the recipe and the picture from then, one undo step.
    Editor.prototype.drawing3dReset = function () {
        var b = this.d3hand.base, l = b ? this.layer(b.id) : null;

        if (!l) {
            return;
        }

        this.d3hand.told = null;
        this.change(function (doc) {
            var o = doc.layers.filter(function (x) { return x.id === b.id; })[0];

            // The same drawing with a change taken back: its picture stays.
            if (o.drawing3d.id !== b.layer.drawing3d.id) {
                ['src', 'fileId', 'fileName'].forEach(function (k) {
                    if (b.layer[k] === undefined) {
                        delete o[k];
                    } else {
                        o[k] = b.layer[k];
                    }
                });
            }

            o.drawing3d = M.clone(b.layer.drawing3d);
        });
    };

    // ---- the panel ----

    X.icons.d3light_day = 'M12 8a4 4 0 1 0 0 8a4 4 0 1 0 0-8M12 2.8v2M12 19.2v2M2.8 12h2M19.2 12h2M5.5 5.5l1.4 1.4M17.1 17.1l1.4 1.4M5.5 18.5l1.4-1.4M17.1 6.9l1.4-1.4';
    X.icons.d3light_warm = 'M12 3c.6 3.4 5.5 5.3 5.5 10.6a5.5 5.5 0 0 1-11 0c0-2.4 1.2-3.7 2.1-4.7c.3 1.3.9 2 1.7 2.4C10 8.3 10.6 5.2 12 3z';
    X.icons.d3light_cool = 'M12 3v18M4.2 7.5l15.6 9M19.8 7.5l-15.6 9M9.8 4.5L12 6.5l2.2-2M9.8 19.5l2.2-2l2.2 2';
    X.icons.d3light_evening = 'M3 18.5h18M6 18.5a6 6 0 0 1 12 0M12 9V5M9.5 7L12 9.5L14.5 7M4.5 12.5l1.5 1M19.5 12.5l-1.5 1';
    X.icons.d3light_night = 'M19.5 14.2A8 8 0 1 1 9.8 4.5a6.3 6.3 0 0 0 9.7 9.7z';

    function odd() {
        return el('p', { class: 'pgie-note', text: t('drawing3dByAssistant') });
    }

    // What a person reads of each thing ({ id, object }), by its id: the
    // catalogue's name, several of one name numbered.
    Editor.prototype.drawing3dThingNames = function (things) {
        var about = this.d3hand.about, own = things.map(function (o) { return (about[o.object] || {}).label || o.id; }), out = {};

        things.forEach(function (o, i) {
            var many = own.filter(function (name) { return name === own[i]; }).length > 1;

            out[o.id] = own[i] + (many ? ' ' + own.slice(0, i + 1).filter(function (name) { return name === own[i]; }).length : '');
        });

        return out;
    };

    // The controls of layer l's drawing, each a part.
    Editor.prototype.drawing3dHandParts = function (l) {
        var self = this, st = this.d3hand, d = l.drawing3d, off = !!this.d3things.held, v, names, picked, own, out = [], tiles;
        var hand = function (touch, live) { self.drawing3dHand(l.id, Object.assign({ item: v.item }, touch), live); };
        var slide = function (label, min, max, value, touch, o) {
            var row = self.slide(label, min, max, (value === null) ? 0 : Math.round(value), function (n, live) { hand(Object.assign({ value: n }, touch), live); }, Object.assign({ unit: '°', off: off }, o));

            if (value !== null) {
                return [row];
            }

            // Its place says nothing: a screen reader hears so too.
            row.querySelector('input').setAttribute('aria-valuetext', t('drawing3dByAssistant'));

            return [row, odd()];
        };

        this.drawing3dAbout(l);
        v = M.drawing3dShown(d, st.item, st.about);

        if (v.things.length > 1) {
            names = this.drawing3dThingNames(v.things);
            out.push(X.part(t('drawing3dThing'), [el('select', { class: 'pgie-select', 'aria-label': t('drawing3dThing') }, v.things.map(function (o) {
                return el('option', { value: o.id, text: names[o.id], selected: o.id === v.item });
            }))]));
            out[0].querySelector('select').addEventListener('change', function (e) {
                st.item = e.target.value;
                self.render();
            });
        }

        if (v.colors) {
            picked = v.colors.filter(function (c) { return c.place === st.place; })[0] || v.colors[0];
            own = st.about[v.things.filter(function (o) { return o.id === v.item; })[0].object].places.filter(function (p) { return p.place === picked.place; })[0].color;
            out.push(X.part(t('drawing3dColors'), [X.arrowKeys(el('div', { class: 'pgie-colors-row', role: 'group', 'aria-label': t('drawing3dColors') }, v.colors.map(function (c, i) {
                var on = (c.place === picked.place), label = t('drawing3dColor').replace('{n}', String(i + 1)) + ': ' + (c.color || t('drawing3dByAssistant'));

                return el('button', { type: 'button', class: 'pgie-dot' + (on ? ' on' : '') + (c.color ? '' : ' pgie-d3odd'), style: c.color ? 'background: ' + c.color : null, 'aria-pressed': on ? 'true' : 'false', 'aria-label': label, title: label,
                    onclick: function () {
                        st.place = c.place;
                        self.render();
                    } });
            })))]));
            out.push(X.swatches(t('drawing3dColor').replace('{n}', String(v.colors.indexOf(picked) + 1)), picked.color || '', function (color, live) {
                hand({ what: 'color', place: picked.place, value: color.toLowerCase(), own: own }, live);
            }));

            if (!picked.color) {
                out[out.length - 1].appendChild(odd());
            }
        } else if (v.item) {
            out.push(X.part(t('drawing3dColors'), [st.asking ? el('p', { class: 'pgie-note', text: t('drawing3dLoading') })
                : (st.missed ? el('p', { class: 'pgie-note', text: t('drawing3dThingsError') }) : odd())]));
        }

        if (v.item) {
            out.push(X.part(null, ANGLES.reduce(function (rows, a) {
                return rows.concat(slide(t(a[0]), -a[2], a[2], v.turn[a[1]], { what: 'turn', axis: a[1] }, { signed: true }));
            }, [])));
        }

        if (v.bars) {
            tiles = el('input', { type: 'checkbox' });
            tiles.checked = v.blank;
            tiles.addEventListener('change', function (e) { hand({ what: 'blank', value: e.target.checked }); });
            out.push(X.part(null, [el('label', { class: 'pgie-check' }, [tiles, el('span', { text: t('drawing3dBlank') })])]));
        }

        out.push(X.part(null, [el('button', { type: 'button', class: 'pgie-fold pgie-d3scene', 'aria-expanded': st.scene ? 'true' : 'false', onclick: function () {
            st.scene = !st.scene;
            self.render();
        } }, [el('span', { text: t('drawing3dScene') }), X.icon('chev')])]));

        if (st.scene) {
            out.push(X.swatches(t('drawing3dGround'), v.ground || '', function (color, live) { hand({ what: 'ground', value: color.toLowerCase() }, live); }, { transparent: true }));

            if (!v.ground) {
                out[out.length - 1].appendChild(odd());
            }

            tiles = X.ratioTiles(t('drawing3dLight'), LIGHTS.map(function (key) {
                return self.iconTile('d3light_' + key, t('drawing3dLight_' + key), v.light === key, function () { hand({ what: 'light', value: key }); });
            }));
            tiles.classList.add('pgie-d3lights');
            out.push(X.part(t('drawing3dLight'), [tiles], v.light ? t('drawing3dLight_' + v.light) : t('drawing3dByAssistant')));
            out.push(X.part(null, slide(t('drawing3dAbove'), 0, ABOVE_MOST, v.above, { what: 'above' }, { zero: ABOVE })));
        }

        out.forEach(function (part) {
            if (part.querySelector('.pgie-slide')) {
                part.classList.add('pgie-d3slides');
            }

            Array.prototype.forEach.call(off ? part.querySelectorAll('button:not(.pgie-fold), input') : [], function (n) { n.disabled = true; });
        });

        return out;
    };

    // While a slider is held or a code is typed the panel is not built anew:
    // busy from its first input to its change.
    function watch(self, node) {
        var st = self.d3hand, over = function () {
            st.busy = false;

            if (st.stale) {
                st.stale = false;
                X.drawing3d.pause(0).then(function () {
                    if (!self.finished && !st.busy) {
                        self.render();
                    }
                });
            }
        };

        node.addEventListener('pointerdown', function (e) { st.busy = (e.target.type === 'range') && !e.target.disabled; });
        node.addEventListener('input', function (e) { st.busy = /^(range|color|text)$/.test(e.target.type); });
        ['pointerup', 'pointercancel', 'change', 'focusout'].forEach(function (type) { node.addEventListener(type, over, true); });
    }

    // For the parts bundled after this one.
    Editor.prototype.drawing3dWatch = function (node) {
        watch(this, node);
    };

    var show = Editor.prototype.drawing3dShow;

    Editor.prototype.drawing3dShow = function () {
        var st = this.d3hand, l = (this.drawing3d.shown && st.head && st.head.parentNode) ? this.layer(this.drawing3d.shown.id) : null, head;

        if (this.finished || !this.ready || !st.busy || !l || !M.drawing3dOn(l) || !this.drawing3dOffered()) {
            return show.apply(this, arguments);
        }

        st.stale = true;
        this.drawing3dApply();
        this.renderView();
        head = this.drawing3dPanel(l);
        st.head.parentNode.replaceChild(head, st.head);
        st.head = head;
    };

    // Under the part "3D drawing", which comes first.
    ['image', 'frame'].forEach(function (type) {
        var own = Editor.layerTypes[type], panel = own ? own.panel : null;

        if (!own) {
            return;
        }

        own.panel = function (body, layers) {
            var self = this, next;

            panel.apply(this, arguments);

            if ((layers.length !== 1) || !M.drawing3dOn(layers[0]) || !this.drawing3dOffered()) {
                return;
            }

            this.d3hand.busy = this.d3hand.stale = false;
            this.d3hand.head = body.firstChild;
            next = body.firstChild.nextSibling;
            this.drawing3dHandParts(layers[0]).forEach(function (part) {
                watch(self, part);
                body.insertBefore(part, next);
            });
        };
    });

    var selectPanel = Editor.panels.select;

    Editor.panels.select = function (body) {
        var self = this, picked = this.selected(), b, bar;

        selectPanel.apply(this, arguments);

        if ((picked.length !== 1) || !M.drawing3dOn(picked[0]) || !this.drawing3dOffered()) {
            return;
        }

        // The panel is drawn before the stage's views.
        base(this);
        b = this.d3hand.base.layer.drawing3d;
        bar = X.footBar({ reset: function () { self.drawing3dReset(); } });
        bar.querySelector('button').title = t('reset') + ': ' + t('drawing3dPart');
        bar.querySelector('button').disabled = (b.scene === picked[0].drawing3d.scene) && ((b.change || '') === (picked[0].drawing3d.change || '')) && ((b.turn || {}).item === (picked[0].drawing3d.turn || {}).item);
        body.appendChild(bar);
    };

    // ---- the stage ----

    // A click on a thing in a chosen drawing chooses the thing too.
    var P = Editor.pointers.select, up = P.up;

    P.up = function (e) {
        var d = this.drag, picked, item;

        up.apply(this, arguments);

        if (!d || (d.kind !== 'move') || !d.click || !e || (e.type !== 'pointerup') || !this.drawing3dOffered()) {
            return;
        }

        picked = this.selected();
        item = ((picked.length === 1) && M.drawing3dOn(picked[0])) ? M.drawing3dThingAt(picked[0], d.at[0], d.at[1]) : '';

        if (item && (item !== this.d3hand.item)) {
            this.d3hand.item = item;
            this.renderPanel();
        }
    };

    // After the drawings' own first view, which says whose panel is open.
    Editor.views.splice(1, 0, function () {
        if (this.d3hand && this.ready) {
            base(this);
            this.drawing3dAsk();
        }
    });

    Editor.inits.push(function () {
        // asks: the drafts by what they are known by, missing: those a
        // timer waits to order; told: the last refusal and its drawing's id;
        // about: the things by name, asking, heard and missed how that
        // question stands; item, place, scene: what the panel has chosen and
        // open; base: Reset's; busy: a control is held, stale: the panel is
        // drawn anew after it; head: the part "3D drawing".
        this.d3hand = { asks: {}, missing: '', timer: 0, told: null, about: {}, asking: false, heard: false, missed: false, item: '', place: '', scene: false, base: null, busy: false, stale: false, head: null };
    });
}(window.PgImageEditor.parts));
