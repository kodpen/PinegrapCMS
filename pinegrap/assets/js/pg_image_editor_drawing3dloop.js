/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: a 3D drawing that moves. The fold "Movement" of a chosen
 * drawing's panel gives each thing a movement and has a loop of a few
 * seconds made of the whole drawing. The layer's field drawing3d keeps
 *
 *   loop: { move, seconds, of, want, made }
 *
 * move the movement chosen for a thing by its id ('' for none), of the
 * drawing the loop is made of, want the loop still to come (its id; until
 * the site has answered a word of this page's own), made the finished one
 * { id, clear, film, seconds, width, height, fileId, name, url }.
 *
 * The loop is a video layer (loop3d: the drawing's layer) right over the
 * drawing and under its words: locked, so that a press reaches the drawing,
 * always in the drawing's box and with its animation. It is made from the
 * field alone (drawing3dLoopSync()): it goes when the drawing goes or is
 * drawn anew and is back with an undo. The drawing under it is the still.
 *
 * Without a ground the loop is an animated WebP, a picture clip (picture:
 * true). A save lays it beside the canvas as a file; until then its layer's
 * address is loop3d:<id>, whose bytes the site is asked for (action
 * drawing3d_loop_file). The drawing would show through it, so it is not
 * drawn while the film shows (drawing3dFilmOver()), and the film casts its
 * shadow. film marks the ones made for the canvas: one made before there
 * was such a layer stays the file it is.
 *
 * A loop takes minutes, so the site is asked how far it is (actions
 * drawing3d_loop, _read, _stop and _place, includes/fn/drawing_3d_loop.php).
 *
 * The pure functions stand first and join the model (M). A part of
 * window.PgImageEditor bundled after pg_image_editor_drawing3dhand.js
 * (docs/memory/ui/image-editor-drawing-3d-loop.md).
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

    var MOVES = ['float', 'spin', 'sway', 'swing', 'pulse', 'hop'];
    var LEAST = 2, MOST = 8, OWN = 4;
    // Before a loop's id: the address of one that is no file yet.
    var SITE = 'loop3d:';

    // What a drawing may carry and still be shown moving: a video layer
    // cannot be cropped, mirrored or filtered as a picture is; its shadow is
    // drawn by the picture under it.
    var PLAIN = ['id', 'type', 'name', 'locked', 'hidden', 'x', 'y', 'w', 'h', 'rot', 'src', 'fileId', 'fileName', 'alt', 'credit', 'drawing3d', 'anim', 'grp', 'gfx', 'att', 'opacity', 'shadow'];

    function isObject(v) {
        return !!v && (typeof v === 'object') && !Array.isArray(v);
    }

    function has(o, key) {
        return Object.prototype.hasOwnProperty.call(o, key);
    }

    function loopOf(l) {
        return isObject(l.drawing3d.loop) ? l.drawing3d.loop : {};
    }

    function sceneOf(field) {
        try {
            return JSON.parse(field.scene) || {};
        } catch (err) {
            return {};
        }
    }

    // The things of a drawing with their movement: '' for none, null for
    // one no control has.
    function drawing3dMoves(field) {
        var move = (isObject(field.loop) && isObject(field.loop.move)) ? field.loop.move : {};

        return M.drawing3dWanted(field).items.filter(function (o) { return (typeof o.id === 'string') && !!o.id; }).map(function (o) {
            var v = has(move, o.id) ? move[o.id] : ((o.move === undefined) ? '' : o.move);

            return { id: o.id, object: (typeof o.object === 'string') ? o.object : '', move: ((v === '') || (MOVES.indexOf(v) >= 0)) ? v : null };
        });
    }

    // The recipe a loop is ordered with: the drawing's, each movement in it.
    function drawing3dLoopScene(field) {
        var scene = sceneOf(field), move = (isObject(field.loop) && isObject(field.loop.move)) ? field.loop.move : {};

        (Array.isArray(scene.items) ? scene.items : []).forEach(function (o) {
            if (!isObject(o) || !has(move, o.id)) {
                return;
            }

            if (move[o.id]) {
                o.move = move[o.id];
            } else {
                delete o.move;
            }
        });

        return JSON.stringify(scene);
    }

    function drawing3dLoopSeconds(field) {
        var n = Math.round(Number(isObject(field.loop) ? field.loop.seconds : 0) || OWN);

        return Math.max(LEAST, Math.min(MOST, n));
    }

    // Without a ground: the loop is an animated picture, kept as a file too.
    function drawing3dLoopClear(field) {
        var stage = sceneOf(field).stage;

        return isObject(stage) && (stage.transparent === true);
    }

    function drawing3dLoopPlain(l) {
        return (l.type === 'image') && ((l.opacity === undefined) || (l.opacity === 1)) && Object.keys(l).every(function (k) {
            return (PLAIN.indexOf(k) >= 0) || !l[k] || (isObject(l[k]) && !Object.keys(l[k]).length);
        });
    }

    // Whether a drawing's loop, awaited or made, is of what it shows now.
    function drawing3dLoopStands(l) {
        return M.drawing3dOn(l) && !!loopOf(l).of && (loopOf(l).of === l.drawing3d.id) && !l.drawing3d.change;
    }

    // The open page's layers and each closed one's, with their timeline.
    function pages(doc) {
        return [doc].concat((Array.isArray(doc.scenes) ? doc.scenes : []).filter(function (s) { return s && Array.isArray(s.layers); }));
    }

    // The address a finished loop's layer plays from, '' for no layer.
    function filmSource(made) {
        return made.clear ? (made.film ? (made.url || (SITE + made.id)) : '') : (made.url || '');
    }

    // The order of layers and what their loops hold.
    function seen(layers) {
        return layers.map(function (l) { return l.loop3d ? JSON.stringify(l) : l.id; }).join('\n');
    }

    // The video layers of one page as its drawings' loops say it, changed
    // in place; was: the layers before a person's change, by which a loop
    // taken out of the layers list is known. Whether anything changed.
    function drawing3dLoopSync(page, was) {
        var layers = page.layers, before = seen(layers), films = {}, out = [], ids = {};
        var old = (was || []).filter(function (l) { return l && l.loop3d; }).map(function (l) { return l.loop3d; });

        if (!layers.some(function (l) { return l && (l.loop3d || (l.drawing3d && l.drawing3d.loop)); })) {
            return false;
        }

        layers.forEach(function (l) {
            ids[l.id] = true;

            if (l.loop3d) {
                (films[l.loop3d] = films[l.loop3d] || []).push(l);
            }
        });
        layers.forEach(function (l) {
            var made, length, box, own, need, src;

            if (l.loop3d) {
                return;
            }

            out.push(l);
            made = M.drawing3dOn(l) ? loopOf(l).made : null;

            src = made ? filmSource(made) : '';

            if (!src || !drawing3dLoopStands(l) || !drawing3dLoopPlain(l)) {
                return;
            }

            own = films[l.id] || [];

            if (!own.length && (old.indexOf(l.id) >= 0) && was.some(function (o) { return (o.id === l.id) && o.drawing3d && loopOf(o).made && (loopOf(o).made.id === made.id); })) {
                delete l.drawing3d.loop.made;
                delete l.drawing3d.loop.of;
                delete l.drawing3d.loop.want;

                return;
            }

            length = Math.round(made.seconds * 1000);

            if (!own.length) {
                own = [{ id: l.id + '-loop', type: 'video', loop3d: l.id, locked: true, start: 0, speed: 1, volume: 1, muted: true, sound: false, opacity: 1 }];

                while (ids[own[0].id]) {
                    own[0].id += '2';
                }

                ids[own[0].id] = true;
                // A canvas nothing else moves on lasts as long as the loop.
                need = (page.motion && page.motion.duration) || M.hasMotion(page) ? M.docMotion(page).duration : 0;

                if (length > need) {
                    page.motion = Object.assign({}, page.motion || {}, { duration: length });
                }
            }

            box = (Math.abs(made.width / made.height / (l.w / l.h) - 1) < 0.02) ? l : M.clipFit(made.width, made.height, l);
            own.forEach(function (v) {
                if (v.src !== src) {
                    Object.assign(v, { src: src, fileId: made.fileId || 0, name: made.name || '', length: length, width: made.width, height: made.height, from: 0, to: length });
                    delete v.picture;

                    if (made.clear) {
                        v.picture = true;
                    }
                }

                Object.assign(v, { x: box.x, y: box.y, w: box.w, h: box.h, rot: l.rot || 0 });
                ['anim', 'grp', 'gfx', 'att', 'shadow'].forEach(function (k) {
                    if (l[k] && ((k !== 'shadow') || made.clear)) {
                        v[k] = M.clone(l[k]);
                    } else {
                        delete v[k];
                    }
                });
                out.push(v);
            });
        });

        if (seen(out) === before) {
            return false;
        }

        page.layers = out;

        return true;
    }

    // The loop without a ground shown over drawing l at time (ms), null for
    // none: at rest, over a hidden drawing and where its layer is hidden.
    function drawing3dFilmOver(layers, l, time) {
        return (layers || []).filter(function (v) {
            return v && v.picture && (v.loop3d === l.id) && !v.hidden && (M.clipShowAt(layers, v, time).at !== null);
        })[0] || null;
    }

    // What became of the loops awaited, into every page of doc. ended: what
    // is awaited => { id } once the site named it, { made } once it is
    // there, { gone: true } when it will not come. How many drawings.
    function drawing3dLoopTake(doc, ended) {
        var n = 0;

        pages(doc).forEach(function (page) {
            page.layers.forEach(function (l) {
                var loop = M.drawing3dOn(l) ? loopOf(l) : {}, e = (loop.want && has(ended, loop.want)) ? ended[loop.want] : null;

                if (!e || !drawing3dLoopStands(l)) {
                    return;
                }

                n++;

                if (e.id) {
                    loop.want = e.id;
                } else {
                    delete loop.want;

                    if (e.made) {
                        loop.made = M.clone(e.made);
                    } else if (!loop.made) {
                        delete loop.of;
                    }
                }
            });
        });

        return n;
    }

    Object.assign(M, {
        drawing3dMoves: drawing3dMoves, drawing3dLoopScene: drawing3dLoopScene, drawing3dLoopSeconds: drawing3dLoopSeconds, drawing3dLoopClear: drawing3dLoopClear,
        drawing3dLoopPlain: drawing3dLoopPlain, drawing3dLoopStands: drawing3dLoopStands, drawing3dLoopSync: drawing3dLoopSync, drawing3dLoopTake: drawing3dLoopTake,
        drawing3dFilmOver: drawing3dFilmOver
    });

    // After every change: the model's attachment, the last to touch the
    // layers, then the loops over their drawings.
    var attachKeep = M.attachKeep;

    M.attachKeep = function (before, doc, fit) {
        attachKeep(before, doc, fit);
        drawing3dLoopSync(doc, (before && (before.scene === doc.scene)) ? before.layers : null);

        return doc;
    };

    // ---- asking the site ----

    // How often a loop is asked after, in its first minute and then; how
    // long a line may be down, and how long a loop may take at all (ms).
    var OFTEN = 3000, SELDOM = 10000, MINUTE = 60000, DOWN = 120000, PATIENCE = 1800000;

    // The drawings of doc that wait for a loop of what they show.
    function awaiting(doc) {
        return M.drawing3dLayers(doc).filter(function (l) { return !!loopOf(l).want && drawing3dLoopStands(l); });
    }

    // One loop followed to its end. id: the site's, '' for one to be
    // ordered from the recipe.
    function follow(self, l, key, id) {
        var st = self.d3loop, job = st.jobs[key] = { state: 'running', id: id, step: null, message: '', details: '', of: l.drawing3d.id };
        var scene = drawing3dLoopScene(l.drawing3d), seconds = drawing3dLoopSeconds(l.drawing3d), since = Date.now(), heard = since;
        var order = function () { return X.drawing3d.ask({ action: 'drawing3d_loop', scene: scene, seconds: seconds }); };
        var end = function (d, made) {
            job.state = d.state;
            job.message = d.message || '';
            job.details = d.details || '';
            self.drawing3d.off = self.drawing3d.off || (d.state === 'off');

            // Nobody to be had: it is asked for again when the canvas is
            // opened next. This page's own word for a loop and the site's
            // id are one loop.
            if ((d.state !== 'away') && (d.state !== 'busy')) {
                st.ended[key] = made ? { made: made } : { gone: true };
                st.ended[job.id || key] = st.ended[key];
            }

            if (made && !(self.selected().length === 1 && M.drawing3dOn(self.selected()[0]) && (self.selected()[0].drawing3d.id === job.of))) {
                self.showMessage(t(!made.clear ? 'drawing3dLoopReady' : (drawing3dLoopPlain(X.find(self.doc, l.id) || l) ? 'drawing3dLoopLies' : 'drawing3dLoopSave')));
            }

            self.drawing3dShow();
        };
        var hear = function (d) {
            var now = Date.now(), lost;

            if (self.finished || (job.state !== 'running')) {
                return;
            }

            lost = (d.state === 'away') || (d.state === 'busy');

            if ((d.state === 'running') || (lost && (Math.max(now - heard, (d.wait || 0) * 1000) < DOWN))) {
                if (now - since > PATIENCE) {
                    end({ state: 'failed', message: t('drawing3dFailed') });

                    return;
                }

                if (!lost) {
                    heard = now;
                    job.step = d.step || null;

                    if (!job.id) {
                        // Its id stands in the document from now on: a
                        // canvas saved meanwhile asks for it when it is
                        // opened again.
                        job.id = d.id;
                        st.jobs[d.id] = job;
                        st.ended[key] = { id: d.id };
                        self.drawing3dShow();
                    } else if (st.line && st.line.parentNode && (st.line.pgieJob === job)) {
                        st.line.textContent = said(job);
                    }
                }

                X.drawing3d.pause(Math.max((d.wait || 0) * 1000, (now - since < MINUTE) ? OFTEN : SELDOM)).then(function () {
                    if (!self.finished && (job.state === 'running')) {
                        (job.id ? X.drawing3d.ask({ action: 'drawing3d_loop_read', id: job.id }) : order()).then(hear);
                    }
                });

                return;
            }

            if (d.state !== 'done') {
                end(d);
            } else if (d.loop.clear) {
                end(d, { id: d.id, clear: true, film: true, seconds: d.loop.seconds, width: d.loop.width, height: d.loop.height });
            } else {
                place(self, d).then(function (made) { end(d, made); }, function (e) { end({ state: 'failed', message: e.message || t('drawing3dFailed') }); });
            }
        };

        // One known by its id only: long gone, it is ordered anew.
        (id ? X.drawing3d.ask({ action: 'drawing3d_loop_read', id: id }).then(function (d) { return (d.state === 'failed') ? order() : d; }) : order()).then(hear);

        return job;
    }

    // A loop with a ground as a file of the site: what a video layer shows.
    function place(self, d) {
        return X.post({ action: 'drawing3d_loop_place', id: d.id, file_id: self.opts.fileId || 0, folder_id: (self.opts.save && self.opts.save.folderId) || 0,
            name: self.opts.fileName || (self.opts.save && self.opts.save.name) || '' }).then(function (r) {
            return r.json();
        }).then(function (a) {
            if (!a || (a.status !== 'success')) {
                throw new Error((a && a.message) || '');
            }

            return { id: d.id, seconds: d.loop.seconds, width: d.loop.width, height: d.loop.height, fileId: a.id, name: a.name, url: a.url };
        });
    }

    // Whether a loop can be kept: in Files, beside the open file or in the
    // folder of a canvas not saved yet. A canvas of the Workspace has neither.
    Editor.prototype.drawing3dLoopKeeps = function () {
        return !!this.importApi && this.importApi() && !!(this.opts.fileId || (this.opts.save && this.opts.save.folderId));
    };

    // Before the layers are drawn: what has come is laid, what is awaited
    // and not asked for yet is, what nobody awaits any more is stopped.
    Editor.prototype.drawing3dLoops = function () {
        var self = this, st = this.d3loop, wanted, open;

        if (!st || !this.ready) {
            return;
        }

        if ((!this.saving || this.drawing3d.holding) && drawing3dLoopTake(this.doc, st.ended)) {
            pages(this.doc).forEach(function (page) { drawing3dLoopSync(page, null); });
            this.layersDirty = true;
            this.settleDirty();
            // The panel was drawn before the stage's views.
            X.drawing3d.pause(0).then(function () { self.drawing3dShow(); });
        }

        if (!this.drawing3dOffered() || !this.drawing3dLoopKeeps()) {
            return;
        }

        wanted = awaiting(this.doc);
        wanted.forEach(function (l) {
            var want = loopOf(l).want, job = st.jobs[want];

            if (!has(st.ended, want) && (!job || (job.state === 'stopped'))) {
                follow(self, l, want, /^[0-9a-f]{32}$/.test(want) ? want : '');
            }
        });
        open = wanted.map(function (l) { return st.jobs[loopOf(l).want]; });
        Object.keys(st.jobs).forEach(function (key) {
            var job = st.jobs[key];

            if ((job.state === 'running') && (open.indexOf(job) < 0)) {
                job.state = 'stopped';

                // Taken back by an undo it is asked for again.
                Object.keys(st.jobs).filter(function (k) { return st.jobs[k] === job; }).forEach(function (k) { delete st.ended[k]; });

                if (job.id) {
                    X.post({ action: 'drawing3d_loop_stop', id: job.id }).catch(function () {});
                }
            }
        });
    };

    // After the drafts and the full sizes are laid in.
    Editor.views.splice(2, 0, function () { this.drawing3dLoops(); });

    // The files a save laid beside the canvas; false for a loop that is no
    // longer to be had.
    var sent = Editor.prototype.sent;

    Editor.prototype.sent = function (r, to) {
        var loops = (r && (r.status === 'success') && !to && r.loops) || null, st = this.d3loop;

        if (loops) {
            M.drawing3dLayers(this.doc).forEach(function (l) {
                var loop = loopOf(l), made = loop.made;

                if (!made || !has(loops, made.id)) {
                    return;
                }

                if (loops[made.id]) {
                    // The film on the canvas goes on from the bytes it has.
                    if (this.clipSources && this.clipSources[SITE + made.id] && !this.clipFailed[SITE + made.id]) {
                        this.clipSources[loops[made.id].url] = this.clipSources[SITE + made.id];
                        this.clipStills[loops[made.id].url] = this.clipStills[SITE + made.id];
                    }

                    Object.assign(made, { fileId: loops[made.id].id, name: loops[made.id].name, url: loops[made.id].url });
                } else {
                    delete loop.made;
                    delete loop.of;
                    st.told[l.drawing3d.id] = t('drawing3dLoopLost');
                }
            }, this);
            pages(this.doc).forEach(function (page) { drawing3dLoopSync(page, null); });
            this.layersDirty = true;
        }

        return sent.apply(this, arguments);
    };

    // ---- a loop without a ground on the stage and in a frame ----

    // The bytes of one that is no file yet.
    var clipSource = Editor.prototype.clipSource;

    Editor.prototype.clipSource = function (src) {
        var id = (String(src).indexOf(SITE) === 0) ? String(src).slice(SITE.length) : '', entry;

        if (!id || this.clipSources[src]) {
            return clipSource.apply(this, arguments);
        }

        entry = this.clipSources[src] = X.post({ action: 'drawing3d_loop_file', id: id }).then(function (r) {
            if (!r.ok || !/^image\//.test(r.headers.get('Content-Type') || '')) {
                throw new Error('video-broken');
            }

            return r.arrayBuffer();
        }).then(function (bytes) {
            return X.video.open(bytes);
        });
        this.clipOpened(src, entry);

        return entry;
    };

    // The film casts the drawing's shadow while it stands in its place.
    var layerShadow = Editor.prototype.layerShadow;

    Editor.prototype.layerShadow = function (l) {
        return (l && l.loop3d && l.picture && !this.svgFileId) ? M.shadowNorm(l.shadow) : layerShadow.apply(this, arguments);
    };

    // The stage's nodes of the drawings under such a loop. A closed scene's
    // thumbnail and a saved SVG, which nothing plays, show the still alone.
    var layerNode = Editor.prototype.layerNode;

    Editor.prototype.layerNode = function (l, layers) {
        var own = !layers || (layers === this.doc.layers), n;

        if (l.loop3d && l.picture && (!own || this.svgWriting)) {
            return null;
        }

        n = layerNode.apply(this, arguments);

        if (n && own && this.d3loop && M.drawing3dOn(l) && this.doc.layers.some(function (v) { return v.picture && (v.loop3d === l.id); })) {
            this.d3loop.stills.push({ node: n, layer: l });
        }

        return n;
    };

    // The still goes once its film has a picture to show and is back at
    // rest, or where the film cannot be read.
    Editor.prototype.drawing3dStills = function () {
        var self = this, st = this.d3loop, time;

        if (!st || !st.stills.length) {
            return;
        }

        st.stills = st.stills.filter(function (s) { return s.node.isConnected; });
        time = (this.time === null) ? null : this.motionNow();
        st.stills.forEach(function (s) {
            var film = drawing3dFilmOver(self.doc.layers, s.layer, time), state = film ? self.clipStates[film.id] : null;

            s.node.style.visibility = (state && (state.shown !== null)) ? 'hidden' : '';
        });
    };

    ['clipsUpdate', 'clipShow'].forEach(function (name) {
        var own = Editor.prototype[name];

        Editor.prototype[name] = function () {
            var out = own.apply(this, arguments);

            this.drawing3dStills();

            return out;
        };
    });

    // After the layers and the play bar are drawn.
    Editor.views.push(function () { this.drawing3dStills(); });

    // The timeline's docks keep the clips' own update: at each step of the
    // playhead this one, after it. A step may draw no new frame at all.
    Editor.motionDocks.push({ key: function () { return ''; }, node: function () { return null; }, update: Editor.prototype.drawing3dStills, note: function () { return null; } });

    // In a frame of a video: not drawn under the film's picture of then.
    var paint = Editor.layerTypes.image.paint;

    Editor.layerTypes.image.paint = function (g, l) {
        var frames = this.clipFrames, film = (frames && l.drawing3d) ? drawing3dFilmOver(this.doc.layers, l, this.frameTime) : null;

        if (!film || !frames[film.id]) {
            paint.apply(this, arguments);
        }
    };

    // ---- by hand ----

    // One change of layer id's loop.
    function touch(self, id, mutate, key, live) {
        self.d3loop.told = {};
        self.change(function (doc) {
            var d = X.find(doc, id).drawing3d;

            d.loop = isObject(d.loop) ? d.loop : {};
            mutate(d.loop, d);

            if (!Object.keys(d.loop).length) {
                delete d.loop;
            }
        }, key, live);

        if (!live) {
            self.history.key = null;
        }
    }

    Editor.prototype.drawing3dMove = function (id, item, move) {
        touch(this, id, function (loop, d) {
            var own = M.drawing3dWanted(d).items.filter(function (o) { return o.id === item; })[0] || {};

            loop.move = Object.assign({}, loop.move);

            if (move === ((own.move === undefined) ? '' : own.move)) {
                delete loop.move[item];
            } else {
                loop.move[item] = move;
            }

            if (!Object.keys(loop.move).length) {
                delete loop.move;
            }
        }, 'drawing3dmove-' + id + '-' + item);
    };

    Editor.prototype.drawing3dLoopLength = function (id, seconds, live) {
        touch(this, id, function (loop) { loop.seconds = seconds; }, 'drawing3dlength-' + id, live);
    };

    // "Make the loop": the one there stays until the new one comes.
    Editor.prototype.drawing3dLoopMake = function (id) {
        var st = this.d3loop;

        touch(this, id, function (loop, d) {
            // One of an older picture of the drawing goes now.
            if (loop.of !== d.id) {
                delete loop.made;
            }

            loop.of = d.id;
            loop.want = 'new-' + Date.now().toString(36) + '-' + (++st.count);
        });
    };

    // Stopped while it is made; with all, the finished one goes too.
    Editor.prototype.drawing3dLoopDrop = function (id, all) {
        touch(this, id, function (loop) {
            delete loop.want;

            if (all) {
                delete loop.made;
            }

            if (!loop.made) {
                delete loop.of;
            }
        });
    };

    // ---- the panel ----

    function said(job) {
        return job.step ? t('drawing3dLoopStep').replace('{n}', String(job.step[0])).replace('{of}', String(job.step[1])) : t(job.id ? 'drawing3dLoopRuns' : 'drawing3dLoopWaits');
    }

    function note(text) {
        return el('p', { class: 'pgie-note', text: text });
    }

    // What keeps the loop from being ordered, '' for nothing.
    function kept(self, l, moves) {
        if (!self.drawing3dLoopKeeps()) {
            return t('drawing3dLoopNoFiles');
        }

        if (!drawing3dLoopClear(l.drawing3d) && !drawing3dLoopPlain(l)) {
            return t('drawing3dLoopPlain');
        }

        if (l.drawing3d.change || ((self.drawing3dJob(l) || {}).state === 'running')) {
            return t('drawing3dLoopLater');
        }

        return moves.some(function (o) { return o.move !== ''; }) ? '' : t('drawing3dLoopNoMove');
    }

    // The fold "Movement" of layer l's drawing: how its loop stands shows
    // also while it is closed.
    Editor.prototype.drawing3dLoopParts = function (l) {
        var self = this, st = this.d3loop, field = l.drawing3d, moves = drawing3dMoves(field), names = this.drawing3dThingNames(moves), loop = loopOf(l);
        var stands = drawing3dLoopStands(l), job = (stands && loop.want) ? st.jobs[loop.want] : null, runs = !!job && (job.state === 'running');
        var last = Object.keys(st.jobs).map(function (k) { return st.jobs[k]; }).filter(function (j) { return j.of === field.id; }).pop();
        var out = [], rows = [], why = kept(this, l, moves), made = stands ? loop.made : null;
        var film = made ? this.doc.layers.filter(function (v) { return v.loop3d === l.id; })[0] : null;

        out.push(X.part(null, [el('button', { type: 'button', class: 'pgie-fold pgie-d3move', 'aria-expanded': st.open ? 'true' : 'false', onclick: function () {
            st.open = !st.open;
            self.render();
        } }, [el('span', { text: t('drawing3dMove') }), X.icon('chev')])]));

        if (st.open) {
            moves.forEach(function (o) {
                var node = el('select', { class: 'pgie-select', 'aria-label': t('drawing3dMove') + ': ' + names[o.id], disabled: runs }, ((o.move === null) ? [el('option', { value: '-', text: t('drawing3dByAssistant'), selected: true })] : []).concat([''].concat(MOVES).map(function (m) {
                    return el('option', { value: m, text: t('drawing3dMove_' + m), selected: m === o.move });
                })));
                var worded = (o.move !== '') && self.doc.layers.some(function (w) { return w.on && (w.on.layer === l.id) && (w.on.item === o.id) && !w.hidden; });

                node.addEventListener('change', function () { self.drawing3dMove(l.id, o.id, node.value); });
                out.push(X.part(names[o.id], [node].concat(worded ? [note(t('drawing3dMoveWords'))] : [])));
            });
            out.push(X.part(null, [this.slide(t('drawing3dLoopLength'), LEAST, MOST, drawing3dLoopSeconds(field), function (n, live) { self.drawing3dLoopLength(l.id, n, live); }, { unit: t('drawing3dLoopUnit'), off: runs, zero: OWN })]));
            out[out.length - 1].classList.add('pgie-d3slides');
        }

        if (runs) {
            st.line = el('span', { text: said(job) });
            st.line.pgieJob = job;
            rows.push(el('p', { class: 'pgie-d3state' }, [el('span', { class: 'pgie-followspin', 'aria-hidden': 'true' }), st.line]), note(t('drawing3dLoopTab')));
        } else if (made) {
            rows.push(el('p', { class: 'pgie-d3state', role: 'status' }, [el('span', { text: t((!made.clear || (film && made.fileId)) ? 'drawing3dLoopReady' : (film ? 'drawing3dLoopLies' : (made.fileId ? 'drawing3dLoopFile' : 'drawing3dLoopSave'))).replace('{name}', function () { return made.name; }) })]));

            if (film && made.clear && made.fileId) {
                rows.push(note(t('drawing3dLoopFile').replace('{name}', function () { return made.name; })));
            }

            if (film && this.clipStill && this.clipStill(film)) {
                rows.push(el('p', { class: 'pgie-note pgie-warn', text: t('clipPictureStillNote') }));
            }
        } else if (loop.made) {
            rows.push(note(t('drawing3dLoopOld')));
        }

        if (!runs && (st.told[field.id] || (last && last.message))) {
            rows.push(el('p', { class: 'pgie-note', role: 'status', text: st.told[field.id] || last.message }));

            if (!st.told[field.id] && last.details) {
                rows.push(el('p', { class: 'pgie-note pgie-d3why', lang: 'en', text: last.details }));
            }
        }

        if (runs) {
            rows.push(row('drawing3dLoopStop', '', 'close', function () { self.drawing3dLoopDrop(l.id); }));
        } else if (st.open) {
            rows.push(row('drawing3dLoopMake', why || t('drawing3dLoopTakes'), 'play', function () { self.drawing3dLoopMake(l.id); }, !!why));
        }

        if (!runs && loop.made && st.open) {
            rows.push(row('drawing3dLoopRemove', '', 'trash', function () { self.drawing3dLoopDrop(l.id, true); }));
        }

        return rows.length ? out.concat([X.part(null, rows)]) : out;
    };

    function row(key, small, icon, onclick, off) {
        return el('button', { type: 'button', class: 'pgie-rowbtn', disabled: !!off, onclick: onclick }, [el('span', {}, [el('b', { text: t(key) })].concat(small ? [el('small', { text: small })] : [])), X.icon(icon)]);
    }

    // Over the fold "Scene" of the hand's controls.
    ['image', 'frame'].forEach(function (type) {
        var own = Editor.layerTypes[type], panel = own ? own.panel : null;

        if (!own) {
            return;
        }

        own.panel = function (body, layers) {
            var self = this, scene;

            panel.apply(this, arguments);
            scene = ((layers.length === 1) && M.drawing3dOn(layers[0]) && this.drawing3dOffered()) ? body.querySelector('.pgie-d3scene') : null;

            if (scene) {
                this.drawing3dLoopParts(layers[0]).forEach(function (part) {
                    self.drawing3dWatch(part);
                    body.insertBefore(part, scene.parentNode);
                });
            }
        };
    });

    Editor.inits.push(function () {
        // jobs: the loops asked for, by what a drawing awaits; ended: what
        // became of them (drawing3dLoopTake()); told: what a save could not
        // lay beside the canvas, by drawing; line: the state shown; stills: the
        // nodes of the drawings under a loop without a ground.
        this.d3loop = { jobs: {}, ended: {}, told: {}, open: false, count: 0, line: null, stills: [] };
    });
}(window.PgImageEditor.parts));
