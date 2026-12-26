/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: the canvas takes an assistant's operations while the
 * assistant still works (includes/workspace/canvas_live.php). A line sent
 * from here says that this canvas can (canvas_live). While its request runs
 * the talk reads itself every few seconds; an answer that names an ask for
 * one of this canvas's own lines (canvas_asks) makes the canvas take the
 * operations (assistant_talk_canvas, do take: only one canvas gets them),
 * run them as an answer's are run (assistRun(): one undo step each, nothing
 * saved) and say what it refused, with the outline, the picture and the
 * document without its pictures as they are then (do done). The talk's own
 * reading is listened to, so the canvas asks nothing by itself.
 *
 * What was run this way is drawn under the answer when it comes, as one job
 * with what the answer itself still carries. An operation of the answer that
 * names an ask run here is passed over. A canvas closed while a request of
 * its lines runs says so (do gone).
 *
 * A part of window.PgImageEditor, bundled after the Assistant tab's part and
 * the notes', whose methods it wraps; it hangs its code on the editor
 * through PgImageEditor.parts (docs/memory/ui/image-editor-parts.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, proto = Editor.prototype;

    // How long the picture after the operations is waited for, how often it
    // is looked for, in milliseconds, and the most characters of the
    // document the server reads (WS_CANVAS_LIVE_DOC).
    var PICTURE_MOST = 6000, PICTURE_EVERY = 50, DOC_MOST = 1500000;

    // A longer value of the document than this is a picture's or a mask's.
    var LONG = 2000;

    function api(request) {
        return window.pgAssistantTalk.send(Object.assign({ action: 'assistant_talk_canvas' }, request));
    }

    function mark() {
        var out = '';

        while (out.length < 16) {
            out += Math.floor(Math.random() * 36).toString(36);
        }

        return out;
    }

    // The document as the check reads it: its layers with their fields but
    // no picture's bytes, a text with its size as the stage draws it. '' when
    // it is too large.
    proto.assistCheckDoc = function (doc) {
        var self = this, json;

        function layers(list) {
            return (list || []).map(function (l) {
                var size = ((l.type === 'text') && self.textLayout) ? self.textLayout(l) : null;

                return size ? Object.assign({}, l, { measured: [size.w, size.h] }) : l;
            });
        }

        json = JSON.stringify({
            artboard: doc.artboard ? { width: doc.artboard.width, height: doc.artboard.height } : null,
            scene: doc.scene,
            scenes: doc.scenes ? doc.scenes.map(function (s) { return { id: s.id, layers: layers((s.id === doc.scene) ? [] : s.layers) }; }) : undefined,
            layers: layers(doc.layers),
            svgDefs: doc.svgDefs,
            svgRootId: doc.svgRootId
        }, function (k, v) {
            return ((typeof v === 'string') && (v.length > LONG) && (['markup', 'text', 'svgDefs'].indexOf(k) < 0)) ? 'x' : v;
        });

        return (json.length <= DOC_MOST) ? json : '';
    };

    // ---- the line ----

    var assistExtra = proto.assistExtra, assistLineSent = proto.assistLineSent, assistUnder = proto.assistUnder, assistRun = proto.assistRun, finish = proto.finish;

    proto.assistExtra = function () {
        var out = assistExtra.apply(this, arguments);

        if (this.assistLive.on) {
            out.canvas_live = 1;
        }

        return out;
    };

    proto.assistLineSent = function (id, line) {
        assistLineSent.apply(this, arguments);

        if ((id > 0) && line) {
            this.assistLive.waits[id] = true;
        }
    };

    // ---- an ask ----

    // Whether the canvas may be changed at this moment: not while something
    // is dragged, in the language view or while the export dialog draws.
    proto.assistLiveFree = function () {
        return !this.finished && this.ready && !this.lv && !this.drag && !this.animBox;
    };

    // The asks a reading of the talk names: those of this canvas's own lines
    // are taken, once each. What was run and could not be said is said again.
    proto.assistLiveAsks = function (asks) {
        var self = this, live = this.assistLive;

        (Array.isArray(asks) ? asks : []).forEach(function (ask) {
            var line = ask && self.assistSent[Number(ask.message) || 0], key = ask && String(ask.key || ''), one = key ? live.asks[key] : null;

            if (!line || !key || (one && one.busy)) {
                return;
            }

            if (one && one.said) {
                self.assistLiveSay(key);
            } else if (self.assistLiveFree()) {
                self.assistLiveTake(key, line, Number(ask.message));
            }
        });
    };

    proto.assistLiveTake = function (key, line, message) {
        var self = this, live = this.assistLive, one = live.asks[key] = { busy: true, said: null };

        live.waits[message] = true;

        api({ do: 'take', key: key, by: live.by }).done(function (answer) {
            var got = (answer && (answer.status === 'success') && answer.data) ? answer.data : null;

            if (!got || !Array.isArray(got.operations)) {
                // Another canvas has it, or it waits no more.
                return;
            }

            // Photos and drawings are read first, as for an answer.
            self.assistPhotos(got.operations).then(function (ops) {
                if (!self.assistLiveFree()) {
                    one.busy = false;

                    return;
                }

                self.assistLiveRun(key, ops, line, !!got.first);
            });
        }).fail(function () {
            // Not heard: the next reading names it again.
            one.busy = false;
        });
    };

    // Runs an ask's operations and says how they went.
    proto.assistLiveRun = function (key, ops, line, first) {
        var self = this, live = this.assistLive, one = live.asks[key], was = first ? this.assistCheckDoc(this.doc) : '', before, job;

        before = this.assistMarks(this.doc).map(function (s) { return { mark: s.mark, ids: Object.keys(s.layers) }; });
        live.ran[key] = true;
        job = assistRun.call(this, ops, line);
        line.live = line.live ? this.assistJobsJoined(line.live, job) : job;
        this.assistLineFollows(line, before);

        this.assistPictureAfter(line).then(function (picture) {
            one.said = {
                rows: job.rows.map(function (r) { return { ok: !!r.ok, text: r.ok ? '' : r.text }; }),
                canvas: self.finished ? '' : self.assistOutlineAfter(line, picture),
                doc: self.finished ? '' : self.assistCheckDoc(self.doc),
                was: was
            };
            self.assistLiveSay(key);
        });
    };

    proto.assistLiveSay = function (key) {
        var one = this.assistLive.asks[key];

        one.busy = true;
        api(Object.assign({ do: 'done', key: key, by: this.assistLive.by }, one.said)).fail(function () {
            one.busy = false;
        });
    };

    // Two jobs of one line as one: undone together while they follow each
    // other in the history; with a step of the person's between them the
    // answer offers no Undo, which would take that step back too.
    proto.assistJobsJoined = function (a, b) {
        var past = this.history.past, follows = !a.n || !b.n || (past[past.length - 1 - b.n] === a.top);

        return { rows: a.rows.concat(b.rows), n: a.n + b.n, top: follows ? (b.n ? b.top : a.top) : null, undone: false };
    };

    // The line's next operations: a scene they added is theirs from here on,
    // and a layer they added is one of the line's own, also when the line
    // was about the layers chosen.
    proto.assistLineFollows = function (line, before) {
        var now = this.assistMarks(this.doc), known = before.map(function (s) { return s.mark; });
        var added = now.filter(function (s) { return known.indexOf(s.mark) < 0; }), scene, old, at;

        if (added.length) {
            scene = added[added.length - 1];
            at = now.indexOf(scene);
            line.scene = scene.mark;
            line.sceneName = M.sceneList(this.doc)[at].name || X.t('sceneName').replace('{n}', String(at + 1));
            old = [];
        } else {
            scene = this.assistScene(line.scene);
            old = (before.filter(function (s) { return s.mark === line.scene; })[0] || { ids: [] }).ids;
        }

        if (!scene) {
            return;
        }

        line.layers = Object.assign({}, line.layers);
        Object.keys(scene.layers).forEach(function (id) {
            if (old.indexOf(id) < 0) {
                line.layers[id] = scene.layers[id];

                if ((line.scope === 'selection') && (line.sel.indexOf(id) < 0)) {
                    line.sel = line.sel.concat([id]);
                }
            }
        });
    };

    // Runs fn while the line's scene is the document's open one, on a copy:
    // the person's own scene stays open. null when the scene is gone.
    proto.assistOnLine = function (line, fn) {
        var live = this.doc, scene = this.assistScene(line.scene), out;

        if (!scene) {
            return null;
        }

        if (!scene.id || (scene.id === live.scene)) {
            return fn(live);
        }

        this.doc = M.clone(live);
        M.sceneOpen(this.doc, scene.id);

        try {
            out = fn(this.doc);
        } finally {
            this.doc = live;
            this.assistMarks(live);
        }

        return out;
    };

    // The canvas as a line sent now would tell it, in the scope of the line
    // the operations came from.
    proto.assistOutlineAfter = function (line, picture) {
        var self = this;

        return this.assistOnLine(line, function (doc) {
            var outline = M.assistOutline(doc, {
                name: (self.opts.fileId && self.nameEl) ? (self.nameEl.textContent || '') : '',
                scope: line.scope,
                // With every layer chosen taken away it is about none of
                // them, not about the whole canvas.
                sel: ((line.scope === 'selection') && !line.sel.length) ? [''] : line.sel.slice(),
                size: M.saveBox(doc),
                layerName: function (l) { return self.layerName(l); },
                notes: []
            });

            if (self.drawing3dLoopKeeps && self.drawing3dLoopKeeps()) {
                outline.files = true;
            }

            if (picture) {
                outline.picture = picture;
            }

            return JSON.stringify(outline);
        }) || '';
    };

    // The picture of the line's scene as it is now: a promise of what
    // assistPictureDraw() makes, null when none comes in time.
    proto.assistPictureAfter = function (line) {
        var self = this, until = Date.now() + PICTURE_MOST, turn = 0;

        if (!this.assistScene(line.scene)) {
            return Promise.resolve(null);
        }

        function draw() {
            clearTimeout(self.assistPicTimer);
            self.assistPic = null;
            self.assistOnLine(line, function () { self.assistPictureDraw(); });
            turn = self.assistPicTurn;
        }

        return new Promise(function (resolve) {
            function look() {
                var pic = (self.assistPic && (self.assistPicScene === line.scene)) ? self.assistPic : null;

                if (!pic && !self.finished && (Date.now() < until)) {
                    // A newer drawing took its place: of another scene, or
                    // dropped with the tab.
                    if (self.assistPicTurn !== turn) {
                        draw();
                    }

                    setTimeout(look, PICTURE_EVERY);

                    return;
                }

                // The scene that shows is drawn again for the next line.
                if (!self.finished && (self.assistSceneMark() !== line.scene)) {
                    self.assistPictureSoon();
                }

                resolve(pic);
            }

            draw();
            setTimeout(look, PICTURE_EVERY);
        });
    };

    // ---- the answer ----

    // What an answer still carries, run under it, stands with what its line's
    // canvas ran before.
    proto.assistRun = function (ops, line) {
        var job = assistRun.apply(this, arguments);

        if (line && line.live) {
            job = this.assistJobsJoined(line.live, job);
            line.live = null;
        }

        return job;
    };

    proto.assistUnder = function (item) {
        var id = Number(item && item.id) || 0, asked = Number(item && item.asked) || 0, line = this.assistSent[asked], ran = this.assistLive.ran, ops;

        if (line && (asked > 0)) {
            delete this.assistLive.waits[asked];

            if (Array.isArray(item.canvas) && item.canvas.some(function (op) { return op && op.ask; })) {
                ops = item.canvas.filter(function (op) { return op && !ran[op.ask]; }).map(function (op) {
                    op = Object.assign({}, op);
                    delete op.ask;

                    return op;
                });
                item = Object.assign({}, item, { canvas: ops });
            }

            // At its first drawing: a line can have a second answer, whose
            // request ran operations of its own.
            if (line.live && !this.assistLive.drawn[id] && !this.assistJobs[id] && (id > this.assistSeen) && !(item.canvas || []).length) {
                this.assistJobs[id] = line.live;
                line.live = null;
            }

            this.assistLive.drawn[id] = true;
        }

        return assistUnder.call(this, item);
    };

    // ---- the editor's life ----

    proto.finish = function () {
        var live = this.assistLive, waits = Object.keys(live.waits).map(Number), was = this.finished, out = finish.apply(this, arguments);

        if (!was && this.finished) {
            if (live.hear) {
                window.jQuery(document).off('ajaxSuccess', live.hear);
            }

            if (waits.length && live.on) {
                api({ do: 'gone', messages: waits });
            }
        }

        return out;
    };

    Editor.inits.push(function () {
        var self = this, $ = window.jQuery;

        // by: this canvas's own mark; waits: its lines with no answer yet;
        // asks: by key, busy while one is under way, said what was told of
        // it; ran: the keys run here; drawn: the answers drawn once.
        this.assistLive = { on: false, by: mark(), waits: {}, asks: {}, ran: {}, drawn: {}, hear: null };

        if (!$ || !$.fn || !window.pgAssistantTalk || !window.pgAssistantTalk.send) {
            return;
        }

        this.assistLive.on = true;
        this.assistLive.hear = function (event, xhr, settings, answer) {
            if (answer && answer.data && answer.data.canvas_asks) {
                self.assistLiveAsks(answer.data.canvas_asks);
            }
        };
        $(document).on('ajaxSuccess', this.assistLive.hear);
    });
}(window.PgImageEditor.parts));
