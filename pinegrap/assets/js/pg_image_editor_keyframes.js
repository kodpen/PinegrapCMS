/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: keyframes. A layer's place, size, turn and opacity at
 * chosen times (anim.keys, the KEYS section of the model), eased between
 * and composed with its entrance, loop and exit by M.motionAt().
 *
 * In the Animate tool: a Path tab beside entrance, loop and exit with the
 * key at the playhead (its fields, its ease, remove) or a button that adds
 * one; dragging a layer on the stage while the playhead stands away from 0
 * sets its place at that moment; a diamond per key on the layer's track
 * (a press seeks to it, a drag moves it, Delete removes it) and the curve
 * of an eased span between two keys behind them; the path the
 * layer's centre takes, drawn over the stage; Attach to, first on one
 * layer's tab, naming the layer or group whose motion the layer takes
 * (M.attachTargets()), and with a group picked a line saying how a layer
 * follows it.
 *
 * A part of window.PgImageEditor, bundled after pg_image_editor.js
 * (pg_js_bundles()); it hangs its code on the editor through
 * PgImageEditor.parts (docs/memory/ui/image-editor-parts.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, SVGNS = X.SVGNS, t = X.t, el = X.el, button = X.button;

    var STILL = ['redact'];
    // A dragged diamond lands on a tenth of a second; Shift on a hundredth.
    var DIAMOND_STEP = 100, DIAMOND_FINE = 10;

    function seconds(ms) {
        return X.decimal(ms / 1000) + ' ' + t('motionSecondsUnit');
    }

    // Where ms sits on a lane of end ms, as a CSS left (X.pct, the
    // panel's percentage label, is another function).
    function lanePos(ms, end) {
        return (100 * Math.max(0, Math.min(end, ms)) / end) + '%';
    }

    // A choice drawn as a select shows its first option when none is
    // chosen, and choosing that one then says nothing: off, it stays empty.
    function unpicked(choice, off) {
        if (off && (choice.selectedIndex >= 0)) {
            choice.selectedIndex = -1;
        }
    }

    Editor.prototype.keyNow = function () {
        return (this.time === null) ? 0 : Math.max(0, Math.min(this.motionEnd(), this.motionNow()));
    };

    // ---- changes ----

    // What the Path tab keys for layers (the selection): the one layer, or
    // a picked group as M.groupKeyLayer() gives it (id 'group:<gid>', its
    // box, its own keys); null otherwise.
    Editor.prototype.keyTarget = function (layers) {
        var gid = (layers.length > 1) ? M.groupPicked(this.doc.layers, layers.map(function (l) { return l.id; })) : '';

        if (gid) {
            return M.groupKeyLayer(this.doc.layers, gid);
        }

        return (layers.length === 1) ? layers[0] : null;
    };

    // The group an id of keyTarget() names; '' for a layer's id.
    function groupOfKey(id) {
        return (String(id).indexOf('group:') === 0) ? String(id).slice(6) : '';
    }

    // The key at ms of layer id (or a group, 'group:<gid>') with patch;
    // key and live as change() takes them.
    Editor.prototype.setKey = function (id, ms, patch, key) {
        var end = this.motionEnd(), gid = groupOfKey(id);

        this.change(function (doc) {
            if (gid) {
                doc.layers = M.groupKeySet(doc.layers, gid, ms, patch, end);
                return;
            }

            doc.layers.forEach(function (l) {
                if (l.id === id) {
                    l.anim = Object.assign({}, l.anim || {}, { keys: M.keySet(l, ms, patch, end) });
                }
            });
        }, key || null, !!key);
    };

    // The keys of layer id (or a group's) through fn(keys); none left
    // removes them.
    Editor.prototype.editKeys = function (id, fn) {
        var gid = groupOfKey(id);

        this.change(function (doc) {
            if (gid) {
                doc.layers = M.groupFxSet(doc.layers, gid, { keys: fn(M.groupFx(doc.layers, gid).keys) });
                return;
            }

            doc.layers.forEach(function (l) {
                if ((l.id !== id) || !l.anim) {
                    return;
                }

                var keys = fn(M.keyList(l));

                if (keys.length) {
                    l.anim.keys = keys;
                } else {
                    delete l.anim.keys;

                    if (!l.anim['in'] && !l.anim.loop && !l.anim.out) {
                        delete l.anim;
                    }
                }
            });
        });
    };

    // ---- the Path tab ----

    // A picked group's keys are its own (keyTarget()): they move its
    // members as one, each keeping its own keys inside it.
    Editor.prototype.keysPanel = function (body, layers) {
        var self = this, l = this.keyTarget(layers), keys, now, i, list, links = [];

        if (!l) {
            body.appendChild(el('p', { class: 'pgie-note', text: t('keysOne') }));
            return;
        }

        keys = M.keyList(l);
        now = this.keyNow();
        i = M.keyIndex(keys, now);

        var intro = X.part(null, [el('p', { class: 'pgie-note', text: groupOfKey(l.id) ? t('keysGroupNote') : t('keysNote') })]);

        body.appendChild(intro);

        if (groupOfKey(l.id)) {
            this.groupOwnLine(intro, groupOfKey(l.id));
            // A group is never attached itself: the line says how a layer
            // is made to follow it.
            intro.appendChild(el('p', { class: 'pgie-note pgie-attgrp', text: t('attachGroupNote') }));
        }

        if (keys.length) {
            list = X.choice(t('keysList'), keys.map(function (k, n) { return [n, seconds(k.t)]; }), i, function (n) {
                self.seek(self.motionStart() + keys[n].t);
                self.renderPanel();
            });
            unpicked(list, i < 0);
            body.appendChild(X.part(t('keysList'), [list]));
        }

        this.keyPanelSig = this.keySig(l);

        if (i < 0) {
            body.appendChild(X.part(null, [el('div', { class: 'pgie-actions' }, [button('pgie-btn', t('keysAdd').replace('{time}', seconds(now)), 'plus', function () {
                var at = self.keyNow();

                self.time = self.motionStart() + at;
                self.setKey(l.id, at, {});
            }, true)])]));
        } else {
            links.push(this.keyFields(body, l, keys[i]));
        }

        if (keys.length > 1) {
            this.keysEaseAll(body, l, keys);
        }

        if (keys.length) {
            links.push(el('button', { type: 'button', class: 'pgie-link', text: t('keysClear'), onclick: function () {
                self.editKeys(l.id, function () { return []; });
            } }));
        }

        // Remove and Clear last, as the panel always had them.
        if (links.length) {
            body.appendChild(X.part(null, [el('div', { class: 'pgie-actions pgie-mstart' }, links)]));
        }
    };

    // One ease for every key of l (a layer or a picked group), one undo
    // step; the one they share is chosen, none while they differ. The first
    // key has nothing before it to ease from: it does not count there.
    Editor.prototype.keysEaseAll = function (body, l, keys) {
        var self = this, now = keys.slice(1).reduce(function (e, k) { return (e === k.ease) ? e : ''; }, keys[1].ease);
        var pick = X.choice(t('keysEaseAll'), M.MOTION_EASES.map(function (ease) { return [ease, t('motionEase_' + ease)]; }), now, function (ease) {
            self.editKeys(l.id, function (list) {
                return list.map(function (k) { return Object.assign({}, k, { ease: ease }); });
            });
        });

        unpicked(pick, !now);
        body.appendChild(X.part(t('keysEaseAll'), [pick]));
    };

    // A picked group whose members move on keys of their own: one line
    // saying so and a quiet button removing those keys (one undo step);
    // nothing otherwise.
    Editor.prototype.groupOwnLine = function (body, gid) {
        var self = this;

        if (!M.groupOwnPaths(this.doc.layers, gid).length) {
            return;
        }

        body.appendChild(el('p', { class: 'pgie-note pgie-grpown' }, [
            el('span', { text: t('keysGroupOwn') }),
            el('button', { type: 'button', class: 'pgie-link', text: t('keysGroupDrop'), onclick: function () {
                self.dropGroupPaths(gid);
            } })
        ]));
    };

    // The members' own keys of group gid removed, one undo step; the
    // group's keys and their other motion stay (M.groupDropPaths()).
    Editor.prototype.dropGroupPaths = function (gid) {
        this.change(function (doc) {
            doc.layers = M.groupDropPaths(doc.layers, gid);
        });
    };

    // Attach to: the layer or group whose move, turn and size layer l
    // takes at every moment (M.attachTargets()); Not attached lets it go
    // where it stands. Nothing when there is nothing to name.
    Editor.prototype.attachField = function (body, l) {
        var self = this, offer = this.attachOffer(), now = M.attachOf(l), pick;

        if (!offer.length && !now) {
            return;
        }

        pick = el('select', { class: 'pgie-select', 'aria-label': t('attachTo') });
        pick.appendChild(el('option', { value: '', text: t('attachNone') }));
        offer.forEach(function (att) {
            pick.appendChild(el('option', { value: att, text: self.attachLabel(att) }));
        });
        pick.value = now;
        pick.addEventListener('change', function () {
            self.attachLayer(l.id, pick.value);
        });
        body.appendChild(X.part(t('attachTo'), [pick, el('p', { class: 'pgie-note', text: t('attachNote') })]));
    };

    // The key at the playhead: its place, size, turn, opacity and ease;
    // answers its Remove link, which the tab puts last.
    Editor.prototype.keyFields = function (body, l, k) {
        var self = this, span = Math.max(M.saveSize(this.doc).w, M.saveSize(this.doc).h), rows = [];

        [
            ['x', t('keysX'), -span, span, 1, k.x, 'px', 1, true],
            ['y', t('keysY'), -span, span, 1, k.y, 'px', 1, true],
            ['scale', t('keysScale'), 5, 400, 1, Math.round(k.scale * 100), '%', 100, false],
            ['rot', t('keysRot'), -360, 360, 1, k.rot, '°', 1, true],
            ['opacity', t('keysOpacity'), 0, 100, 1, Math.round(k.opacity * 100), '%', 100, false]
        ].forEach(function (f) {
            rows.push(X.slideRow({ label: f[1], min: f[2], max: f[3], step: f[4], value: Math.round(f[5]), unit: f[6], signed: f[8],
                input: function (v) {
                    var patch = {};

                    patch[f[0]] = v / f[7];
                    self.setKey(l.id, k.t, patch, 'keys-' + f[0]);
                    self.applyMotion();
                    self.drawKeyPath();
                },
                change: function () {
                    self.history.key = null;
                    self.render();
                } }));
        });

        body.appendChild(X.part(t('keysAt').replace('{time}', seconds(k.t)), rows));

        // The first key has nothing before it to ease from.
        if (k.t > M.keyList(l)[0].t) {
            body.appendChild(X.part(t('keysEase'), [X.choice(t('keysEase'), M.MOTION_EASES.map(function (ease) { return [ease, t('motionEase_' + ease)]; }), k.ease, function (ease) {
                self.setKey(l.id, k.t, { ease: ease });
            })]));
        }

        return el('button', { type: 'button', class: 'pgie-link', text: t('keysRemove'), onclick: function () {
            self.editKeys(l.id, function (keys) { return M.keyDrop(keys, k.t); });
        } });
    };

    // What the Path tab shows for l at the playhead: the key it stands on,
    // or the tenth of a second the Add button names.
    Editor.prototype.keySig = function (l) {
        var keys = M.keyList(l), now = this.keyNow(), i = M.keyIndex(keys, now);

        return l.id + ':' + ((i >= 0) ? 'k' + keys[i].t : 'n' + Math.round(now / 100));
    };

    // The playhead moved: the Path tab follows it, except while playing or
    // recording (pg_image_editor_record.js) and while the scrub in the
    // sheet (a phone) is held, which a new panel would take from under the
    // finger.
    Editor.prototype.keyFollow = function () {
        var l = this.keyTarget(this.selected()), a = document.activeElement;

        this.drawKeyPath();

        if (!l || this.playing || this.recording || (this.tool !== 'motion') || (this.motionTab !== 'keys') || (a && a.classList && a.classList.contains('pgie-mscrub') && this.panel && this.panel.contains(a))) {
            return;
        }

        if (this.keySig(l) !== this.keyPanelSig) {
            this.keyPanelSig = this.keySig(l);
            this.renderPanel();
        }
    };

    // ---- a layer dragged at a moment ----

    // The movable layer drawn under p at the playhead: its keyed place, size
    // and turn, not its rest, is where it shows (M.restPoint()). inset: how
    // far inside its box a press must be, in screen px (a handle: 10). A
    // finger (pointer 'touch', no inset) takes a layer up to its box's edge
    // and a selected one as far as its reach outside (M.touchReach()); a
    // mouse or a pen 4 px inside, as before.
    Editor.prototype.keyHit = function (p, inset, pointer) {
        var end = this.motionEnd(), now = this.motionNow(), k = this.view.k, layers = this.doc.layers, sel = this.sel;
        var finger = !inset && (pointer === 'touch');

        for (var i = layers.length - 1; i >= 0; i--) {
            var l = layers[i];

            if (l.hidden || l.locked || (STILL.indexOf(l.type) >= 0)) {
                continue;
            }

            // A screen px in the layer's px at rest: the view's zoom and the
            // moment's scale.
            var st = M.groupMotionAt(layers, l, now, end), q = M.restPoint(l, st, p[0], p[1]), px = 1 / (k * (st.scale || 1));
            var margin = !finger ? (inset || 4) * px : ((sel.indexOf(l.id) >= 0) ? -M.touchReach(pointer, 4) * px : 0);

            if ((st.opacity > 0) && q && M.insideBox(l, q[0], q[1], margin)) {
                return l;
            }
        }

        return null;
    };

    // With the playhead standing away from 0, a press on a layer (Shift not
    // held) moves it at that moment: a key. A handle resizes or turns at
    // rest, as before, except a box handle pressed well inside the layer:
    // on touch its 44 px target covers a small layer's middle (as
    // startDrag() does).
    Editor.prototype.keyDown = function (e) {
        var p = this.toDoc(e.clientX, e.clientY), h = e.target.getAttribute && e.target.getAttribute('data-h'), hit, k;

        if ((this.time === null) || !(this.motionNow() > 0) || (this.motionNow() > this.motionEnd()) || this.playing || (h === 'rot') || e.shiftKey || (e.button > 0)) {
            return this.motionDown(e);
        }

        hit = h ? this.keyHit(p, 10) : this.keyHit(p, 0, e.pointerType);

        if (!hit) {
            return this.motionDown(e);
        }

        // A member of a picked group moves the group at that moment: its key.
        var group = (this.sel.indexOf(hit.id) >= 0) ? this.keyTarget(this.selected()) : null;

        if (group && groupOfKey(group.id)) {
            this.motionTab = 'keys';
            k = M.keyAt(group, this.motionNow()) || { x: 0, y: 0 };
            this.drag = { kind: 'key', at: p, start: group, t: this.motionNow(), x: k.x, y: k.y };
            this.renderPanel();
            e.preventDefault();

            try {
                this.stage.setPointerCapture(e.pointerId);
            } catch (err) {
                // The pointer is already gone.
            }

            return;
        }

        // The Path tab shows the key the drag sets.
        if ((this.sel.length !== 1) || (this.sel[0] !== hit.id) || (this.motionTab !== 'keys')) {
            this.sel = [hit.id];
            this.motionTab = 'keys';
            this.renderPanel();
        }

        k = M.keyAt(hit, this.motionNow()) || { x: 0, y: 0 };
        this.drag = { kind: 'key', at: p, start: M.clone(hit), t: this.motionNow(), x: k.x, y: k.y };
        e.preventDefault();

        try {
            this.stage.setPointerCapture(e.pointerId);
        } catch (err) {
            // The pointer is already gone.
        }
    };

    Editor.prototype.keyMoveDrag = function (e) {
        var d = this.drag, p, end;

        if (!d || (d.kind !== 'key')) {
            return this.moveDrag(e);
        }

        p = this.toDoc(e.clientX, e.clientY);
        end = this.motionEnd();

        // A group's key keeps its keys as they were at the press (start).
        if (groupOfKey(d.start.id)) {
            this.change(function (doc) {
                doc.layers = M.groupFxSet(doc.layers, groupOfKey(d.start.id), { keys: M.keySet(d.start, d.t, { x: d.x + p[0] - d.at[0], y: d.y + p[1] - d.at[1] }, end) });
            }, 'drag', true);
        } else {
            this.change(function (doc) {
                doc.layers.forEach(function (l) {
                    if (l.id === d.start.id) {
                        l.anim = Object.assign({}, l.anim || {}, { keys: M.keySet(d.start, d.t, { x: d.x + p[0] - d.at[0], y: d.y + p[1] - d.at[1] }, end) });
                    }
                });
            }, 'drag', true);
        }

        this.applyMotion();
        this.drawKeyPath();
    };

    Editor.prototype.keyEndDrag = function () {
        if (this.drag && (this.drag.kind === 'key')) {
            this.drag = null;
            this.history.key = null;
            this.render();
            return;
        }

        this.endDrag();
    };

    // ---- diamonds on the tracks ----

    // The diamond at ms: how it is moved, and the ease of the span that
    // ends at it, for the tooltip and a screen reader.
    function diamondLabel(keys, ms) {
        var span = M.keyEases(keys).filter(function (s) { return s.to === ms; })[0];

        return t(span ? 'keysDiamondEased' : 'keysDiamond').replace('{time}', seconds(ms)).replace('{ease}', span ? t('motionEase_' + span.ease) : '');
    }

    // The eased spans of keys on a lane, each its ease's own curve from key
    // to key (the diamonds name it); an even span has none.
    function drawEases(lane, keys, end, on) {
        (lane.pgEases || []).forEach(function (n) { n.remove(); });

        lane.pgEases = M.keyEases(keys).map(function (s) {
            var svg = document.createElementNS(SVGNS, 'svg'), at = [], i;

            for (i = 0; i <= 40; i++) {
                at.push((i / 40 * 100).toFixed(1) + ',' + (100 - 100 * M.easeAt(s.ease, i / 40)).toFixed(1));
            }

            svg.setAttribute('class', 'pgie-trease' + (on ? ' on' : ''));
            svg.setAttribute('data-ease', s.ease);
            svg.setAttribute('viewBox', '0 0 100 100');
            svg.setAttribute('preserveAspectRatio', 'none');
            svg.setAttribute('aria-hidden', 'true');
            svg.style.left = lanePos(s.from, end);
            svg.style.width = lanePos(s.to - s.from, end);

            // The line on a wider one in the lane's ground: read over a bar.
            ['pgie-trease-bg', 'pgie-trease-line'].forEach(function (c) {
                var line = document.createElementNS(SVGNS, 'polyline');

                line.setAttribute('class', c);
                line.setAttribute('points', at.join(' '));
                svg.appendChild(line);
            });
            lane.appendChild(svg);

            return svg;
        });
    }

    Editor.prototype.keyDiamonds = function (lane, l, end, on) {
        var self = this, keys = M.keyList(l);

        drawEases(lane, keys, end, on);

        keys.forEach(function (k) {
            var label = diamondLabel(keys, k.t);
            var d = el('button', { type: 'button', class: 'pgie-trkey' + (on ? ' on' : ''), style: 'left: ' + lanePos(k.t, end), title: label, 'aria-label': label });

            d.addEventListener('pointerdown', function (e) {
                e.stopPropagation();
                self.diamondDown(e, d, l, k, end);
            });
            d.addEventListener('keydown', function (e) {
                if ((e.key === 'Delete') || (e.key === 'Backspace')) {
                    e.preventDefault();
                    e.stopPropagation();
                    self.editKeys(l.id, function (keys) { return M.keyDrop(keys, k.t); });
                }
            });
            lane.appendChild(d);
        });
    };

    // A press seeks to the key and selects its layer; a drag moves the key
    // in time, one change on release.
    Editor.prototype.diamondDown = function (e, d, l, k, end) {
        var self = this, width = d.parentNode.getBoundingClientRect().width, x0 = e.clientX, to = k.t, moved = false, keys;

        if ((e.button > 0) || !(width > 0)) {
            return;
        }

        e.preventDefault();

        // A group's diamond (its row on the tracks) picks the group.
        var ids = groupOfKey(l.id) ? M.groupMembers(this.doc.layers, groupOfKey(l.id)) : [l.id];

        if ((this.sel.length !== ids.length) || ids.some(function (id) { return self.sel.indexOf(id) < 0; })) {
            this.sel = ids;
        }

        this.motionTab = 'keys';
        this.seek(this.motionStart() + k.t);
        this.trackDragging = true;

        try {
            d.setPointerCapture(e.pointerId);
        } catch (err) {
            // A pointer the browser no longer tracks: the drag still follows moves.
        }

        var move = function (ev) {
            var step = ev.shiftKey ? DIAMOND_FINE : DIAMOND_STEP;

            moved = moved || (Math.abs(ev.clientX - x0) > 2);

            if (!moved) {
                return;
            }

            to = Math.max(0, Math.min(end, Math.round((k.t + (ev.clientX - x0) / width * end) / step) * step));
            d.style.left = lanePos(to, end);
            keys = M.keyMove(M.keyList(l), k.t, to, end);
            d.title = diamondLabel(keys, to);
            drawEases(d.parentNode, keys, end, d.classList.contains('on'));
            self.seek(self.motionStart() + to);
        };

        var up = function () {
            d.removeEventListener('pointermove', move);
            d.removeEventListener('pointerup', up);
            d.removeEventListener('pointercancel', up);
            self.trackDragging = false;

            if (moved && (to !== k.t)) {
                self.editKeys(l.id, function (keys) { return M.keyMove(keys, k.t, to, end); });
            } else {
                self.render();
            }
        };

        d.addEventListener('pointermove', move);
        d.addEventListener('pointerup', up);
        d.addEventListener('pointercancel', up);
    };

    // ---- the path on the stage ----

    // The selected layer's path in the Animate tool: a line through its
    // keyed places, a dot at each key and a ring where it is now.
    Editor.prototype.drawKeyPath = function () {
        var svg = this.keyPathEl, l = this.keyTarget(this.selected()), path, v, vr, k, at, now;

        this.keySelShift();

        if (!svg && this.selEl && this.selEl.parentNode) {
            svg = this.keyPathEl = document.createElementNS(SVGNS, 'svg');
            svg.setAttribute('class', 'pgie-keypath');
            svg.setAttribute('aria-hidden', 'true');
            this.selEl.parentNode.insertBefore(svg, this.selEl);
        }

        if (!svg) {
            return;
        }

        svg.textContent = '';
        path = (this.tool === 'motion') && l && !l.hidden ? M.keyPath(l, 60) : null;

        if (!path) {
            return;
        }

        v = this.view;
        vr = this.viewRect();
        k = v.k;
        at = function (q) { return (v.x + (q[0] - vr.x) * k) + ',' + (v.y + (q[1] - vr.y) * k); };

        var line = document.createElementNS(SVGNS, 'polyline');

        line.setAttribute('points', path.line.map(at).join(' '));
        line.setAttribute('class', 'pgie-keyline');
        svg.appendChild(line);

        path.dots.forEach(function (q) {
            var c = document.createElementNS(SVGNS, 'circle'), xy = at(q).split(',');

            c.setAttribute('cx', xy[0]);
            c.setAttribute('cy', xy[1]);
            c.setAttribute('r', '4');
            c.setAttribute('class', 'pgie-keydot');
            svg.appendChild(c);
        });

        now = M.keyAt(l, this.keyNow());

        if (now) {
            var ring = document.createElementNS(SVGNS, 'circle');
            var xy = at([(Number(l.x) || 0) + (Number(l.w) || 0) / 2 + now.x, (Number(l.y) || 0) + (Number(l.h) || 0) / 2 + now.y]).split(',');

            ring.setAttribute('cx', xy[0]);
            ring.setAttribute('cy', xy[1]);
            ring.setAttribute('r', '7');
            ring.setAttribute('class', 'pgie-keynow');
            svg.appendChild(ring);
        }
    };

    // The selection boxes follow where their layers show at the playhead
    // (renderSelection() draws them at rest, one per selected layer in
    // order): a CSS translate beside the box's own rotate. A moved box
    // hides its handles: they resize and turn the layer at rest, which
    // would jump to the pointer; a press inside it sets a key. A picked
    // group's own box goes round its layers where they show.
    Editor.prototype.keySelShift = function () {
        var self = this, boxes = this.selEl ? this.selEl.querySelectorAll('.pgie-selbox:not(.pgie-grpsel)') : [], picked = this.selected(), end = this.motionEnd();

        Array.prototype.forEach.call(boxes, function (b, i) {
            var l = picked[i], st = (l && (self.time !== null)) ? M.groupMotionAt(self.doc.layers, l, self.motionNow(), end) : null;

            var moved = !!(st && (st.x || st.y));

            b.style.translate = moved ? (st.x * self.view.k) + 'px ' + (st.y * self.view.k) + 'px' : '';
            b.classList.toggle('pgie-selmoved', moved);
        });

        this.keyGroupBox(end);

        // The bar over the object stands over the boxes where they are now;
        // while playing it waits where it was.
        if (!this.playing && this.actWrap && this.actWrap.classList.contains('pgie-actobj') && this.actWrap.classList.contains('on')) {
            this.placeObjectBar();
        }
    };

    Editor.prototype.keyGroupBox = function (end) {
        var d = this.selEl ? this.selEl.querySelector('.pgie-grpsel') : null, gid = d ? M.groupPicked(this.doc.layers, this.sel) : '';
        var at = (gid && (this.time !== null)) ? M.groupBoxAt(this.doc.layers, gid, this.motionNow(), end) : null;
        var b = at || (gid ? M.groupBox(this.doc.layers, gid) : null), v = this.view, vr = this.viewRect();

        if (!b) {
            return;
        }

        d.style.left = (v.x + (b.x - vr.x) * v.k) + 'px';
        d.style.top = (v.y + (b.y - vr.y) * v.k) + 'px';
        d.style.width = (b.w * v.k) + 'px';
        d.style.height = (b.h * v.k) + 'px';
        d.classList.toggle('pgie-selmoved', !!at);
    };

    Editor.inits.push(function () {
        this.keyPathEl = null;
        this.keyPanelSig = '';
    });

    // Attach to for one layer, first on the tab: above Record and the keys
    // the other parts put round keysPanel().
    Editor.prototype.keysTop = function (body, layers) {
        var l = this.keyTarget(layers);

        if (l && !groupOfKey(l.id) && this.attachOffer) {
            this.attachField(body, l);
        }
    };

    Editor.motionPanes.push({
        id: 'keys',
        label: 'keysTab',
        has: function (a) { return !!(a && a.keys && a.keys.length); },
        top: Editor.prototype.keysTop,
        panel: Editor.prototype.keysPanel
    });

    // The path's ring follows the playhead; no rows of its own.
    Editor.motionDocks.push({
        key: function () { return ''; },
        node: function () { return null; },
        update: Editor.prototype.keyFollow,
        note: function () { return null; }
    });

    Editor.trackMarks.push(Editor.prototype.keyDiamonds);
    Editor.views.push(Editor.prototype.drawKeyPath);
    Editor.pointers.motion = { down: Editor.prototype.keyDown, move: Editor.prototype.keyMoveDrag, up: Editor.prototype.keyEndDrag, double: Editor.prototype.editLayer };
}(window.PgImageEditor.parts));
