/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: the turning object of a 3D drawing, one thing of a cut-out
 * drawing drawn from all sides so that a page can turn it. A switch in the
 * drawing's panel asks for it and nothing else does; the layer's field
 * drawing3d then keeps turn:
 *
 *   { item, of, id, frames, columns, side, src, fileId }
 *
 * item is the thing's id, of what it looks like (drawing3dTurnOf()), id the
 * finished drawing, src and fileId the file the canvas's save made of its
 * views. Views not saved yet are held here, never in the document. They are
 * ordered when the drawing is left, as the full size is, and again only once
 * the thing itself looks different; nothing waits for them.
 *
 * While the slider "Turn" is held it shows these views, so the drawing is
 * made anew only once it is let go.
 *
 * The site is asked with drawing3d_turning, drawing3d_turning_read,
 * drawing3d_turning_views and drawing3d_turning_model
 * (includes/fn/drawing_3d_turning.php). A part of window.PgImageEditor
 * bundled after the drawing's controls
 * (docs/memory/ui/image-editor-drawing-3d-turning.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, el = X.el, ask = X.drawing3d.ask, pause = X.drawing3d.pause;
    var t = function (key) { return X.t(key); };
    var SVGNS = 'http://www.w3.org/2000/svg';

    // How often a turning object is asked after (ms): at first, and once it
    // has taken longer than a minute; how long at all.
    var SOON = 3000, LATER = 10000, MINUTE = 60000, PATIENCE = 600000;

    // ---- the model's part ----

    function isObject(v) {
        return !!v && (typeof v === 'object') && !Array.isArray(v);
    }

    function parsed(text) {
        try {
            text = JSON.parse(text);
        } catch (err) {
            return {};
        }

        return isObject(text) ? text : {};
    }

    function thingOf(recipe, item) {
        return (Array.isArray(recipe.items) ? recipe.items : []).filter(function (o) { return isObject(o) && !!item && (o.id === item); })[0] || null;
    }

    // A value as text with its keys in order and nothing empty in it.
    function plain(v) {
        if (Array.isArray(v)) {
            return '[' + v.map(plain).join() + ']';
        }

        if (!isObject(v)) {
            return JSON.stringify(v);
        }

        return '{' + Object.keys(v).sort().filter(function (k) {
            return (v[k] !== undefined) && (v[k] !== null) && !(isObject(v[k]) && !Object.keys(v[k]).length);
        }).map(function (k) { return JSON.stringify(k) + ':' + plain(v[k]); }).join() + '}';
    }

    // 53 bits of a text, in letters and digits.
    function short(text) {
        var a = 0xdeadbeef, b = 0x41c6ce57, i, c;

        for (i = 0; i < text.length; i++) {
            c = text.charCodeAt(i);
            a = Math.imul(a ^ c, 2654435761);
            b = Math.imul(b ^ c, 1597334677);
        }

        a = Math.imul(a ^ (a >>> 16), 2246822507) ^ Math.imul(b ^ (b >>> 13), 3266489909);
        b = Math.imul(b ^ (b >>> 16), 2246822507) ^ Math.imul(a ^ (a >>> 13), 3266489909);

        return (4294967296 * (2097151 & b) + (a >>> 0)).toString(36);
    }

    var last = { scene: null, item: null, of: '' };

    // What a thing of a recipe looks like: its shape and colours, without
    // its name, place, turn and movement. '' when the recipe has no such thing.
    function drawing3dTurnOf(scene, item) {
        var thing;

        if ((last.scene === scene) && (last.item === item)) {
            return last.of;
        }

        thing = thingOf(parsed(scene), item);

        if (thing) {
            thing = Object.assign({}, thing);
            ['id', 'at', 'turn', 'move'].forEach(function (k) { delete thing[k]; });
        }

        last = { scene: scene, item: item, of: thing ? short(plain(thing)) : '' };

        return last.of;
    }

    // The document's turning objects after its drawings changed: one whose
    // thing looks different by now lets its views go, one whose thing is
    // gone goes, and views that have come (sets: of => { id, frames,
    // columns, side, file }) are named. A change not drawn yet waits. How
    // many changed.
    function drawing3dTurnSettle(doc, sets) {
        var n = 0;

        M.drawing3dLayers(doc).forEach(function (l) {
            var d = l.drawing3d, turn = d.turn, of, set;

            if (!turn || d.change) {
                return;
            }

            of = drawing3dTurnOf(d.scene, turn.item);

            if (!of) {
                delete d.turn;
                n++;

                return;
            }

            if (turn.of !== of) {
                turn = d.turn = { item: turn.item, of: of };
                n++;
            }

            set = Object.prototype.hasOwnProperty.call(sets, of) ? sets[of] : null;

            if (set && ((turn.id !== set.id) || (set.file && (turn.src !== set.file.url)))) {
                d.turn = Object.assign({ item: turn.item, of: of, id: set.id, frames: set.frames, columns: set.columns, side: set.side }, set.file ? { src: set.file.url, fileId: set.file.id } : {});
                n++;
            }
        });

        return n;
    }

    // A thing's turn as the slider has it: upright and by how many degrees,
    // null for one tilted or leaning.
    function upright(turn) {
        var list = Array.isArray(turn) ? turn : [0, 0, turn];

        list = [0, 1, 2].map(function (i) { return (list[i] === undefined) ? 0 : Number(list[i]); });

        return (!list[0] && !list[1] && isFinite(list[2])) ? list[2] : null;
    }

    function viewAt(degrees, frames) {
        return ((Math.round(degrees / 360 * frames) % frames) + frames) % frames;
    }

    // The views that show what the field asks for before it is drawn: when
    // its thing alone is turned, upright: { view, drawn } of frames, the
    // one drawn now too. null when the views do not show it.
    function drawing3dTurnView(d, frames) {
        var turn = d.turn, change = d.change ? parsed(d.change) : null, slot, to, from;

        if (!turn || !change || !(frames > 0) || (Object.keys(change).join() !== 'items') || !isObject(change.items) || (Object.keys(change.items).join() !== turn.item)) {
            return null;
        }

        slot = change.items[turn.item];

        if (!isObject(slot) || (Object.keys(slot).join() !== 'turn')) {
            return null;
        }

        to = upright(slot.turn);
        from = upright((thingOf(parsed(d.scene), turn.item) || {}).turn);

        return ((to === null) || (from === null)) ? null : { view: viewAt(to, frames), drawn: viewAt(from, frames) };
    }

    function seeThrough(d) {
        var stage = M.drawing3dWanted(d).stage;

        return isObject(stage) && (stage.transparent === true);
    }

    Object.assign(M, { drawing3dTurnOf: drawing3dTurnOf, drawing3dTurnSettle: drawing3dTurnSettle, drawing3dTurnView: drawing3dTurnView });

    // ---- drawing it ----

    // Asked after until it has ended; job hears the view being drawn.
    function follow(self, body, job) {
        var from = Date.now(), step = function (d) {
            var gone = Date.now() - from;

            job.step = d.step || null;
            self.drawing3dTurnLine();

            if ((d.state !== 'running') || self.finished) {
                return d;
            }

            if (gone > PATIENCE) {
                return { id: d.id, state: 'away', wait: 0, message: t('drawing3dAway'), details: '' };
            }

            return pause((gone > MINUTE) ? LATER : SOON).then(function () {
                return self.finished ? d : ask({ action: 'drawing3d_turning_read', id: d.id });
            }).then(step);
        };

        return ask(body).then(step);
    }

    // The finished views as they came: a promise of { id, data, show,
    // frames, columns, side }.
    function views(d) {
        return X.post({ action: 'drawing3d_turning_views', id: d.id }).then(function (r) {
            if (!r.ok || ((r.headers.get('Content-Type') || '').indexOf('image/webp') !== 0)) {
                throw new Error('refused');
            }

            return r.blob();
        }).then(function (blob) {
            return new Promise(function (resolve, reject) {
                var reader = new FileReader();

                reader.onerror = reject;
                reader.onload = function () { resolve({ id: d.id, data: reader.result, show: URL.createObjectURL(blob), frames: d.turn.frames, columns: d.turn.columns, side: d.turn.side }); };
                reader.readAsDataURL(blob);
            });
        });
    }

    // Whether layer l still waits for its views.
    function lacks(self, l) {
        var d = l.drawing3d;

        return !!d.turn && !d.change && !d.turn.src && !self.d3turn.sets[d.turn.of] && seeThrough(d);
    }

    // The turning object of layer l ordered, once for a thing that looks as
    // it does; again asks once more for one that was not drawn.
    Editor.prototype.drawing3dTurning = function (l, again) {
        var self = this, st = this.d3turn, d = l.drawing3d, of, job;

        if (!this.drawing3dOffered() || !lacks(this, l)) {
            return;
        }

        of = drawing3dTurnOf(d.scene, d.turn.item);
        job = st.jobs[of];

        if (!of || (job && ((job.state === 'running') || (!again && !(job.until && (Date.now() >= job.until)))))) {
            return;
        }

        job = st.jobs[of] = { state: 'running', step: null, message: '', details: '', until: 0 };
        follow(this, { action: 'drawing3d_turning', scene: d.scene, item: d.turn.item }, job).then(function (r) {
            return (r.state !== 'done') ? r : views(r).then(function (set) {
                st.sets[of] = set;

                return r;
            }, function () {
                return { id: r.id, state: 'failed', wait: 0, message: t('drawing3dFailed'), details: '' };
            });
        }).then(function (r) {
            job.state = r.state;
            job.message = r.message || '';
            job.details = r.details || '';
            job.until = (r.wait > 0) ? Date.now() + r.wait * 1000 : 0;

            if (r.state === 'off') {
                self.drawing3d.off = true;
            } else if (((r.state === 'away') || (r.state === 'busy')) && (r.wait > 0)) {
                pause(Math.min(r.wait * 1000, X.drawing3d.PAUSE)).then(function () {
                    var now = self.finished ? null : M.drawing3dLayers(self.doc).filter(function (o) { return !!o.drawing3d.turn && (o.drawing3d.turn.of === of); })[0];

                    if (now && (st.jobs[of] === job)) {
                        self.drawing3dTurning(now, true);
                    }
                });
            }

            self.drawing3dShow();
        });
        this.drawing3dShow();
    };

    // Ordered wherever a full size is: the drawing left, a draft that came
    // after it was, an assistant's drawing placed. The full size alone is
    // waited for.
    var final = Editor.prototype.drawing3dFinal;

    Editor.prototype.drawing3dFinal = function (l) {
        var over = final.apply(this, arguments);

        if (M.drawing3dOn(l)) {
            this.drawing3dTurning(l);
        }

        return over;
    };

    var apply = Editor.prototype.drawing3dApply;

    Editor.prototype.drawing3dApply = function () {
        apply.apply(this, arguments);

        if (this.ready && (!this.saving || this.drawing3d.holding) && drawing3dTurnSettle(this.doc, this.d3turn.sets)) {
            this.settleDirty();
        }
    };

    // ---- a save ----

    // The views in the document that are no file yet: the save's turns.
    Editor.prototype.drawing3dTurns = function () {
        var self = this, sets = this.d3turn.sets, out = [], seen = {};

        M.drawing3dLayers(this.doc).forEach(function (l) {
            var d = l.drawing3d, turn = d.turn, set = turn ? sets[turn.of] : null, lang = self.drawing3dLang();

            if (set && !set.file && (turn.id === set.id) && !turn.src && !seen[set.id]) {
                seen[set.id] = true;
                out.push({ id: set.id, data: set.data, frames: set.frames, columns: set.columns, name: M.drawing3dName({ name: (d.names || {})[turn.item] }, lang) || M.drawing3dName(d, lang) });
            }
        });

        return out;
    };

    // The files a save made of them.
    Editor.prototype.drawing3dTurnsTaken = function (saved) {
        var sets = this.d3turn.sets;

        if (!saved || (typeof saved !== 'object')) {
            return;
        }

        Object.keys(sets).forEach(function (of) {
            if (Object.prototype.hasOwnProperty.call(saved, sets[of].id) && saved[sets[of].id]) {
                sets[of].file = saved[sets[of].id];
            }
        });
        drawing3dTurnSettle(this.doc, sets);
    };

    var takePictures = Editor.prototype.takePictures;

    Editor.prototype.takePictures = function (saved, turns) {
        if (takePictures) {
            takePictures.apply(this, arguments);
        }

        this.drawing3dTurnsTaken(turns);
    };

    // Beside the pictures of this computer, wherever those go: a copy in
    // another format keeps no document. What is still lacking is ordered and
    // not waited for: the canvas asks after it when it is opened again.
    Editor.saveHooks.push(function (body, mode) {
        var self = this, list;

        if (((mode !== 'replace') && (mode !== 'new') && !this.doc.artboard) || (body.export && (body.mode === 'copy'))) {
            return;
        }

        list = this.drawing3dTurns();

        if (list.length) {
            body.turns = list;
        }

        M.drawing3dLayers(this.doc).filter(function (l) { return lacks(self, l); }).forEach(function (l) { self.drawing3dTurning(l); });
    });

    // ---- the 3D file ----

    // Handed to the person; one the address no longer has is drawn again
    // first, and the panel says so.
    Editor.prototype.drawing3dModel = function (l) {
        var self = this, st = this.d3turn, d = l.drawing3d, of = d.turn.of, job, name;
        var body = { action: 'drawing3d_turning_model', id: st.models[of] || d.turn.id, scene: d.scene, item: d.turn.item };
        var get = function (tries) {
            return X.post(body).then(function (r) {
                if (r.ok && ((r.headers.get('Content-Type') || '').indexOf('model/gltf-binary') === 0)) {
                    return r.blob();
                }

                return r.json().then(function (a) {
                    if (!a || !a.drawing) {
                        throw new Error((a && a.message) || t('drawing3dFailed'));
                    }

                    return a.drawing;
                }).then(function (r) {
                    if ((tries > 0) && ((r.state === 'running') || (r.state === 'done'))) {
                        job.message = t('drawing3dTurningAnew');
                        job.anew = true;
                        self.drawing3dShow();

                        return follow(self, { action: 'drawing3d_turning_read', id: r.id }, job).then(function (r) {
                            if (r.state !== 'done') {
                                throw new Error(r.message || t('drawing3dFailed'));
                            }

                            body.id = st.models[of] = r.id;

                            return get(tries - 1);
                        });
                    }

                    throw new Error(r.message || t('drawing3dFailed'));
                });
            });
        };

        if (st.model && (st.model.state === 'running')) {
            return st.model.promise;
        }

        name = M.drawing3dName({ name: (d.names || {})[d.turn.item] }, this.drawing3dLang()) || M.drawing3dName(d, this.drawing3dLang()) || t('drawing3dPart');
        job = st.model = { of: of, state: 'running', step: null, message: '', anew: false };
        job.promise = get(1).then(function (blob) {
            job.message = '';

            if (!self.finished) {
                self.drawing3dGive(blob, name.replace(/[\\/:*?"<>|]+/g, ' ').trim() + '.glb');
            }
        }).catch(function (err) {
            job.message = (err && err.message) || t('drawing3dFailed');
        }).then(function () {
            job.state = 'over';
            self.drawing3dShow();
        });
        this.drawing3dShow();

        return job.promise;
    };

    // A file into the browser's downloads.
    Editor.prototype.drawing3dGive = function (blob, name) {
        var a = el('a', { href: URL.createObjectURL(blob), download: name });

        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 60000);
    };

    // ---- the panel ----

    function lineText(job) {
        return job.step ? t('drawing3dTurningStep').replace('{n}', String(job.step[0])).replace('{of}', String(job.step[1])) : t('drawing3dTurningDraws');
    }

    // The state line alone, without building the panel anew.
    Editor.prototype.drawing3dTurnLine = function () {
        var line = this.d3turn.line;

        if (line && line.node.isConnected && (line.job.state === 'running')) {
            line.node.textContent = lineText(line.job);
        }
    };

    // Whether the part "3D drawing" above says this already: a day's end
    // keeps the full size and the views alike.
    Editor.prototype.drawing3dTurnSaid = function (l, message) {
        var st = this.drawing3d, draft = this.drawing3dJob(l), full = (l.drawing3d.kind === 'final') ? null : st.jobs[l.drawing3d.id];
        var runs = [draft, full].some(function (job) { return !!job && (job.state === 'running'); });

        return !runs && ((draft || full || {}).message === message);
    };

    // The switch for the chosen thing of a cut-out drawing, and how its
    // views stand; null where there is none.
    Editor.prototype.drawing3dTurningPart = function (l) {
        var self = this, st = this.d3turn, d = l.drawing3d, v = M.drawing3dShown(d, this.d3hand.item, this.d3hand.about), on, box, rows, job, model, runs, there;

        if (!v.item || (v.ground !== 'transparent')) {
            return null;
        }

        on = !!d.turn && (d.turn.item === v.item);
        box = el('input', { type: 'checkbox', role: 'switch', 'aria-describedby': 'pgie-d3turnnote' });
        box.checked = on;
        box.addEventListener('change', function () {
            self.change(function (doc) {
                var field = doc.layers.filter(function (o) { return o.id === l.id; })[0].drawing3d;

                if (box.checked) {
                    field.turn = { item: v.item };
                } else {
                    delete field.turn;
                }
            });
        });
        rows = [el('label', { class: 'pgie-check' }, [box, el('span', { text: t('drawing3dTurning') })]), el('p', { class: 'pgie-note', id: 'pgie-d3turnnote', text: t('drawing3dTurningNote') })];
        st.line = null;

        // Turned on and changed since: its views are drawn after the drawing.
        if (!on || !d.turn.of) {
            return X.part(null, rows);
        }

        there = !!d.turn.src || !!st.sets[d.turn.of];
        job = there ? null : (st.jobs[d.turn.of] || null);
        model = (st.model && (st.model.of === d.turn.of)) ? st.model : null;
        runs = (job && (job.state === 'running')) ? job : ((model && model.anew && (model.state === 'running')) ? model : null);

        if (runs) {
            st.line = { node: el('span', { text: lineText(runs) }), job: runs };
            rows.push(el('p', { class: 'pgie-d3state', role: 'status' }, [el('span', { class: 'pgie-followspin', 'aria-hidden': 'true' }), st.line.node]));
        } else if (there) {
            rows.push(el('p', { class: 'pgie-d3state', role: 'status', text: t('drawing3dTurningThere').replace('{n}', String(d.turn.frames)) }));
        }

        if (job && job.message && !this.drawing3dTurnSaid(l, job.message)) {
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
                rows.push(el('button', { type: 'button', class: 'pgie-rowbtn', onclick: function () { self.drawing3dTurning(l, true); } }, [
                    el('span', { text: t('drawing3dAgain') }), X.icon('rotr')
                ]));
            }
        }

        if (there) {
            rows.push(el('button', { type: 'button', class: 'pgie-rowbtn pgie-d3model', disabled: !!model && (model.state === 'running'), onclick: function () { self.drawing3dModel(l); } }, [
                el('span', { text: t('drawing3dTurningFile') }), X.icon('download')
            ]));

            if (model && model.message) {
                rows.push(el('p', { class: 'pgie-note', role: 'status', text: model.message }));
            }
        }

        return X.part(null, rows);
    };

    // Before the fold "Scene", under what else is asked of the thing.
    var handParts = Editor.prototype.drawing3dHandParts;

    Editor.prototype.drawing3dHandParts = function (l) {
        var parts = handParts.apply(this, arguments), part = this.drawing3dTurningPart(l), at = parts.findIndex(function (p) { return !!p.querySelector('.pgie-d3scene'); });

        if (part) {
            parts.splice((at < 0) ? parts.length : at, 0, part);
        }

        return parts;
    };

    // ---- the slider "Turn" ----

    // The views that stand in for layer l's drawing now: { src, frames,
    // columns, side, view, drawn }; null for none. A picture in a frame or
    // mirrored keeps to its drawing.
    function shown(self, l) {
        var d = l.drawing3d, turn = d.turn, set = turn ? self.d3turn.sets[turn.of] : null, src = set ? set.show : (turn && turn.src), at;

        if (!src || (l.type !== 'image') || l.mirror) {
            return null;
        }

        at = drawing3dTurnView(d, turn.frames);

        return at ? { src: src, frames: turn.frames, columns: turn.columns, side: turn.side, view: at.view, drawn: at.drawn } : null;
    }

    // No draft while the slider is held over the views: it is ordered once
    // the slider is let go.
    var order = Editor.prototype.drawing3dOrder;

    Editor.prototype.drawing3dOrder = function () {
        var self = this;

        if (this.d3hand.busy && this.doc.layers.some(function (l) { return M.drawing3dOn(l) && !!shown(self, l); })) {
            this.d3hand.missing = '';

            return;
        }

        order.apply(this, arguments);
    };

    // The part of one view its thing fills, shares of the view's side; null
    // for an empty view. pixels: the view's RGBA, side by side.
    function filled(pixels, side) {
        var x0 = side, y0 = side, x1 = -1, y1 = -1, x, y;

        for (y = 0; y < side; y++) {
            for (x = 0; x < side; x++) {
                if (pixels[(y * side + x) * 4 + 3] > 24) {
                    x0 = Math.min(x0, x);
                    x1 = Math.max(x1, x);
                    y0 = Math.min(y0, y);
                    y1 = Math.max(y1, y);
                }
            }
        }

        return (x1 < 0) ? null : { x: (x0 + x1 + 1) / 2 / side, y: (y0 + y1 + 1) / 2 / side, h: (y1 - y0 + 1) / side };
    }

    // Where a whole view lies on the canvas so that the thing in it stands
    // where the drawing has it: as high, round the same middle. fill:
    // filled()'s of the view drawn now.
    function placed(l, fill) {
        var b = ((l.drawing3d.items || {})[l.drawing3d.turn.item] || {}).box, ok = Array.isArray(b) && (b[2] > b[0]) && (b[3] > b[1]), side;

        b = ok ? b : [0, 0, 100, 100];
        side = fill ? (b[3] - b[1]) / 100 * l.h / fill.h : Math.min((b[2] - b[0]) / 100 * l.w, (b[3] - b[1]) / 100 * l.h);
        fill = fill || { x: 0.5, y: 0.5 };

        return { x: l.x + (b[0] + b[2]) / 200 * l.w - fill.x * side, y: l.y + (b[1] + b[3]) / 200 * l.h - fill.y * side, side: side };
    }

    Object.assign(M, { drawing3dTurnFilled: filled, drawing3dTurnPlaced: placed });

    // The view's filled part, read once a view; undefined until the picture
    // is here.
    function fillOf(self, s) {
        var st = self.d3turn, key = s.src + '\n' + s.drawn, img = st.pics[s.src], small = Math.min(128, s.side), c, g;

        if (st.fills[key] !== undefined) {
            return st.fills[key];
        }

        if (!img) {
            img = st.pics[s.src] = new Image();
            img.onload = function () {
                if (!self.finished) {
                    self.renderView();
                }
            };
            img.src = s.src;
        }

        if (!img.complete || !(img.naturalWidth > 0)) {
            return undefined;
        }

        c = document.createElement('canvas');
        c.width = c.height = small;
        g = c.getContext('2d', { willReadFrequently: true });
        g.drawImage(img, (s.drawn % s.columns) * s.side, Math.floor(s.drawn / s.columns) * s.side, s.side, s.side, 0, 0, small, small);

        try {
            st.fills[key] = filled(g.getImageData(0, 0, small, small).data, small);
        } catch (err) {
            st.fills[key] = null;
        }

        return st.fills[key];
    }

    function put(n, values) {
        Object.keys(values).forEach(function (k) { n.setAttribute(k, values[k]); });

        return n;
    }

    // After the layers are drawn: the view the slider stands at in the
    // drawing's place; a drawing of several things shows faintly under it.
    Editor.views.push(function () {
        var self = this, st = this.d3turn;

        if (!st || !this.ready) {
            return;
        }

        st.over.splice(0).forEach(function (o) {
            o.group.classList.remove('pgie-d3under', 'pgie-d3away');

            if (o.node.parentNode) {
                o.node.parentNode.removeChild(o.node);
            }
        });

        if (this.cropping() || !this.drawing3dOffered()) {
            return;
        }

        this.doc.layers.filter(M.drawing3dOn).forEach(function (l) {
            var s = l.hidden ? null : shown(self, l), g = s ? (self.layerGroups || {})[l.id] : null, fill = g ? fillOf(self, s) : undefined, p, svg, img, n;

            if (fill === undefined) {
                return;
            }

            p = placed(l, fill);
            img = st.images[s.src] = st.images[s.src] || put(document.createElementNS(SVGNS, 'image'), { href: s.src });
            put(img, { width: s.columns * s.side, height: Math.ceil(s.frames / s.columns) * s.side });
            svg = put(document.createElementNS(SVGNS, 'svg'), {
                x: p.x, y: p.y, width: p.side, height: p.side,
                viewBox: [(s.view % s.columns) * s.side, Math.floor(s.view / s.columns) * s.side, s.side, s.side].join(' ')
            });
            svg.appendChild(img);
            n = put(document.createElementNS(SVGNS, 'g'), { class: 'pgie-d3view' });
            n.appendChild(svg);

            if (l.rot) {
                n.setAttribute('transform', 'rotate(' + l.rot + ' ' + (l.x + l.w / 2) + ' ' + (l.y + l.h / 2) + ')');
            }

            if (l.opacity < 1) {
                n.setAttribute('opacity', l.opacity);
            }

            g.classList.add((M.drawing3dWanted(l.drawing3d).items.length > 1) ? 'pgie-d3under' : 'pgie-d3away');
            g.appendChild(n);
            st.over.push({ group: g, node: n });
        });
    });

    // A canvas opened again whose views had not come when it was saved.
    Editor.views.push(function () {
        var self = this, st = this.d3turn;

        if (!st || !this.ready || st.started || !this.drawing3dOffered()) {
            return;
        }

        st.started = true;
        M.drawing3dLayers(this.doc).filter(function (l) { return lacks(self, l); }).forEach(function (l) {
            pause(0).then(function () {
                if (!self.finished) {
                    self.drawing3dTurning(l);
                }
            });
        });
    });

    Editor.inits.push(function () {
        // jobs: the orders by what the thing looks like, sets: the views that
        // came, with file once a save kept them; models: the drawing whose 3D
        // file is there, where it is not the views'; model: a download that
        // runs or failed; line: the panel's state line; details: the reason
        // is open; pics, fills, images, over: what the slider shows views
        // with; started: the opened canvas was looked through.
        this.d3turn = { jobs: {}, sets: {}, models: {}, model: null, line: null, details: false, pics: {}, fills: {}, images: {}, over: [], started: false };
    });
}(window.PgImageEditor.parts));
