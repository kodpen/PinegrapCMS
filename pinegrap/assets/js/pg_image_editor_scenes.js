/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: a canvas's scenes. A strip at the stage's foot in every tool
 * (in the Animate tool under its play bar, first in its sheet on a phone)
 * shows each scene's thumbnail, number and name and a button for its menu;
 * a click opens a scene, the last card adds one. With one scene it folds to
 * a slim row; a fold the person chose is kept in the browser. The Animate
 * tool's strip also shows each scene's duration and the transition between
 * two, and the open scene's panel sets its duration, its transition to the
 * next and that transition's time, and duplicates, deletes or moves it.
 *
 * The open scene's layers are the document's own (M.sceneOpen()), so every
 * tool edits it as before. The play bar's playhead, scrub and clock run
 * over every scene: the stage shows the scene the playhead is in (its
 * layers drawn from the closed scene's entry, never written to the
 * document) and a transition as Save animation draws it, then the open
 * scene again once the preview ends. Save animation draws the scenes one
 * after another (renderFrame() at the whole animation's time), the
 * previous scene's last moment under the next one's first while a
 * transition runs. A card dragged along the strip moves its scene.
 *
 * A part of window.PgImageEditor, bundled after pg_image_editor_render.js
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

    var Editor = X.Editor, M = X.M, SVGNS = X.SVGNS, t = X.t, el = X.el, icon = X.icon, section = X.section, button = X.button;
    var PHONE = '(max-width: 599.98px)';
    // A transition's frame on the stage is drawn at most this many pixels wide.
    var FX_MAX = 1600;
    // A card moved this far is dragged, not clicked.
    var DRAG_PX = 6;
    var TRANSITION_ICONS = { none: 'm_none', fade: 'm_fade', slide: 'm_slide', zoom: 'm_zoom', wipe: 'm_wipe' };
    // The browser's key for the person's fold of the strip: '1' folded, '0' open.
    var FOLD_KEY = 'pgie-scene-strip-folded';

    X.icons.s_earlier = 'M19 12H5M11 6l-6 6 6 6';
    X.icons.s_later = 'M5 12h14M13 6l6 6-6 6';
    X.icons.s_strip = 'M3.5 5.5h17v9h-17zM4 18.5h4M10 18.5h4M16 18.5h4';

    function seconds(ms) {
        return X.decimal(ms / 1000) + ' ' + t('motionSecondsUnit');
    }

    function onPhone() {
        return !!(window.matchMedia && window.matchMedia(PHONE).matches);
    }

    // Where the strip goes for the tool (M.sceneStripPlace()): null on a
    // picture, whose base is one server render.
    Editor.prototype.scenePlace = function () {
        return M.sceneStripPlace(this.doc, this.tool, onPhone());
    };

    Editor.prototype.scenesOffered = function () {
        return this.scenePlace() !== null;
    };

    // ---- the strip's fold ----

    // The person's own fold (true, false), null when none was chosen.
    Editor.prototype.sceneFoldKept = function () {
        var v = null;

        try {
            v = window.localStorage.getItem(FOLD_KEY);
        } catch (err) {
            // No storage: the strip follows the scene count.
        }

        return (v === '1') ? true : ((v === '0') ? false : null);
    };

    Editor.prototype.sceneFolded = function () {
        var kept = this.sceneFoldOpen ? false : this.sceneFoldKept();

        return M.sceneStripFolded(M.sceneCount(this.doc) || 1, (kept === null) ? this.sceneFoldNow : kept);
    };

    Editor.prototype.toggleSceneFold = function () {
        var folded = !this.sceneFolded();

        this.sceneFoldOpen = false;

        try {
            window.localStorage.setItem(FOLD_KEY, folded ? '1' : '0');
        } catch (err) {
            // No storage: the fold lasts until the next render.
            this.sceneFoldNow = folded;
        }

        this.sceneFoldFocus = true;
        this.render();
    };

    // ---- changing the scenes ----

    // Every scene change is one undo step; the selection belongs to the
    // scene that was open, and a preview stops at rest first.
    Editor.prototype.sceneChange = function (mutate) {
        if (this.time !== null) {
            this.stopMotion(true);
        }

        this.sel = [];
        this.sceneFocus = true;
        this.change(mutate);
    };

    Editor.prototype.openScene = function (id) {
        if (id && (id !== this.doc.scene)) {
            this.sceneChange(function (doc) { M.sceneOpen(doc, id); });
        } else {
            this.sel = [];
            this.sceneFocus = true;
            this.render();
        }
    };

    Editor.prototype.addScene = function (copy) {
        if (M.sceneCount(this.doc) >= M.SCENE_MAX) {
            this.showMessage(t('sceneMax').replace('{n}', M.SCENE_MAX), true);
            return;
        }

        this.sceneChange(function (doc) { M.sceneAdd(doc, copy); });
    };

    // ---- the whole timeline ----

    // With two scenes or more the play bar runs over all of them; the open
    // scene's layers move by their own time (motionNow()). sceneShift, while
    // a closed scene is drawn, is where that scene starts.
    var motionTotal = Editor.prototype.motionTotal, motionStart = Editor.prototype.motionStart;

    Editor.prototype.motionTotal = function () {
        return (M.sceneCount(this.doc) < 2) ? motionTotal.call(this) : M.sceneTotal(this.doc);
    };

    Editor.prototype.motionStart = function () {
        if (this.sceneShift !== null) {
            return this.sceneShift;
        }

        return (M.sceneCount(this.doc) < 2) ? motionStart.call(this) : M.sceneStartAt(this.doc, M.sceneIndex(this.doc));
    };

    // The stage at the playhead: the scene it is in, drawn as a document of
    // its own while the open scene's stays as it is; over a transition the
    // frame Save animation would draw.
    var applyMotion = Editor.prototype.applyMotion;

    Editor.prototype.applyMotion = function () {
        if ((this.time === null) || (M.sceneCount(this.doc) < 2)) {
            this.sceneShow(null);
            return applyMotion.call(this);
        }

        var live = this.doc, at = M.sceneAt(live, this.time);

        this.sceneShow(at.index);

        if (this.sceneShown === null) {
            applyMotion.call(this);
        } else {
            this.doc = M.sceneView(live, at.index);
            this.sceneShift = this.time - at.local;

            try {
                applyMotion.call(this);
            } finally {
                this.doc = live;
                this.sceneShift = null;
            }
        }

        this.sceneFx(at.from !== null);
    };

    // Shows scene index on the stage (null or the open one: the document's
    // own layers): its layers, its background; the selection belongs to the
    // open scene and hides meanwhile.
    Editor.prototype.sceneShow = function (index) {
        var live = this.doc, open = M.sceneIndex(live), other = (index !== null) && (index !== open) && (M.sceneCount(live) > 1);

        if (other && ((index !== this.sceneShown) || (this.layerGroups !== this.sceneGroups))) {
            this.doc = M.sceneView(live, index);
            this.layersDirty = true;

            try {
                this.renderLayers();
            } finally {
                this.doc = live;
            }

            this.sceneGroups = this.layerGroups;
        } else if (!other && (this.sceneShown !== null)) {
            this.layersDirty = true;
            this.renderLayers();
        }

        if (!other && (this.sceneShown === null)) {
            return;
        }

        this.sceneShown = other ? index : null;

        if (live.artboard) {
            var bg = other ? M.sceneList(live)[index].background : live.artboard.background;

            this.frame.style.background = (bg === 'transparent') ? '' : bg;
            this.frame.classList.toggle('pgie-checker', bg === 'transparent');
        }

        if (this.selEl) {
            this.selEl.style.visibility = other ? 'hidden' : '';
        }

        if (this.keyPathEl) {
            this.keyPathEl.style.visibility = other ? 'hidden' : '';
        }
    };

    // A transition on the stage: the whole animation's frame at the
    // playhead on a canvas over the frame (the scenes' layers hidden under
    // it once it is drawn). A frame still drawing lets the next moments
    // pass and draws the last one asked for.
    Editor.prototype.sceneFx = function (on) {
        var self = this, fx = this.sceneFxState;

        if (!on) {
            if (fx.el) {
                fx.el.remove();
                fx.el = null;
                this.layersSvg.style.visibility = '';
            }

            fx.want = false;
            return;
        }

        if (!fx.el) {
            fx.el = el('canvas', { class: 'pgie-sfx', 'aria-hidden': 'true' });
            this.frame.appendChild(fx.el);
        }

        if (fx.busy) {
            fx.want = true;
            return;
        }

        var vr = this.viewRect(), k = this.view.k, dpr = Math.min(2, window.devicePixelRatio || 1);
        var s = Math.min(dpr, FX_MAX / (Math.max(vr.w, vr.h) * k)), canvas = fx.el;
        var w = Math.max(1, Math.round(vr.w * k * s)), h = Math.max(1, Math.round(vr.h * k * s));

        fx.busy = true;
        fx.want = false;

        this.renderFrame(this.time, w, h, canvas).then(function () {
            fx.busy = false;

            if (fx.el === canvas) {
                self.layersSvg.style.visibility = 'hidden';

                if (fx.want && (self.time !== null)) {
                    self.sceneFx(true);
                }
            }
        }, function () {
            fx.busy = false;
        });
    };

    // Back to the open scene when the playhead leaves (a press on the
    // stage, another tool, a scene change).
    var stopMotion = Editor.prototype.stopMotion;

    Editor.prototype.stopMotion = function (quiet) {
        this.sceneFx(false);
        stopMotion.call(this, quiet);
        this.sceneShow(null);
    };

    // A preview that played through to the end without repeating ends on
    // the scene that was open, at rest.
    var pause = Editor.prototype.pause;

    Editor.prototype.pause = function () {
        var ended = (M.sceneCount(this.doc) > 1) && (this.time !== null) && (this.time >= this.motionTotal()) && (this.previewEnd === null);

        pause.call(this);

        if (ended && (this.sceneShown !== null)) {
            this.stopMotion();
            this.render();
        }
    };

    // Play first readies every scene's pictures, which a transition paints.
    var play = Editor.prototype.play;

    Editor.prototype.play = function () {
        if (M.sceneCount(this.doc) > 1) {
            this.layersReady();
        }

        return play.apply(this, arguments);
    };

    // Where each scene starts, under the scrub; the open one's span marked.
    var motionBar = Editor.prototype.motionBar;

    Editor.prototype.motionBar = function () {
        var bar = motionBar.call(this), list = M.sceneList(this.doc), total = this.motionTotal(), track = bar.querySelector('.pgie-mtrack');

        if ((list.length < 2) || !track || !(total > 0)) {
            return bar;
        }

        var marks = el('div', { class: 'pgie-mscenes', 'aria-hidden': 'true' }), start = 0;

        list.forEach(function (s) {
            var span = el('span', { class: s.open ? 'on' : '' });

            span.style.left = (100 * start / total) + '%';
            span.style.width = (100 * s.duration / total) + '%';
            marks.appendChild(span);
            start += s.duration;
        });

        track.insertBefore(marks, track.firstChild);

        return bar;
    };

    // ---- the strip ----

    // A scene's look, small: its background and its layers at rest. A
    // closed scene's picture is kept while its layers stay the same array.
    Editor.prototype.sceneThumb = function (s) {
        var a = this.doc.artboard, kept = !s.open && this.sceneThumbs.get(s.layers);

        if (kept && (kept.bg === s.background)) {
            return kept.svg.cloneNode(true);
        }

        var svg = document.createElementNS(SVGNS, 'svg'), self = this;

        svg.setAttribute('viewBox', '0 0 ' + a.width + ' ' + a.height);
        svg.setAttribute('preserveAspectRatio', 'xMidYMid meet');
        svg.setAttribute('class', 'pgie-sthumb');
        svg.setAttribute('aria-hidden', 'true');

        if (s.background && (s.background !== 'transparent')) {
            var bg = document.createElementNS(SVGNS, 'rect');

            bg.setAttribute('width', String(a.width));
            bg.setAttribute('height', String(a.height));
            bg.setAttribute('fill', s.background);
            svg.appendChild(bg);
        }

        s.layers.forEach(function (l) {
            var n = l.hidden ? null : self.layerNode(M.groupLook(l));

            if (n) {
                svg.appendChild(n);
            }
        });

        if (!s.open) {
            this.sceneThumbs.set(s.layers, { bg: s.background, svg: svg.cloneNode(true) });
        }

        return svg;
    };

    // The strip: its head (the count, Add a scene while folded, the fold),
    // then unless folded a card per scene (thumbnail, number, name, a button
    // for its menu), the open one outlined, and last Add a scene (not at
    // SCENE_MAX). In the Animate tool each card shows its duration and a
    // button between two opens the transition. inSheet: the Animate sheet's
    // copy on a phone, cards only.
    Editor.prototype.sceneStrip = function (inSheet) {
        var self = this, list = M.sceneList(this.doc), a = this.doc.artboard, animate = (this.tool === 'motion');
        var folded = !inSheet && this.sceneFolded(), full = list.length >= M.SCENE_MAX;
        var wrap = el('div', { class: 'pgie-sstrip' + (folded ? ' pgie-sfolded' : '') });
        var strip = el('div', { class: 'pgie-scenes', role: 'list', 'aria-label': t('scenesRegion') });
        var addRow = function () { self.addScene(false); };

        wrap.style.setProperty('--pgie-sratio', String(a.width / a.height));

        if (!inSheet) {
            var fold = button('pgie-ibtn sm pgie-sfold', t(folded ? 'scenesUnfold' : 'scenesFold'), 'chev', function () { self.toggleSceneFold(); });

            fold.setAttribute('aria-expanded', folded ? 'false' : 'true');
            wrap.appendChild(el('div', { class: 'pgie-shead' }, [
                icon('s_strip'),
                el('span', { class: 'pgie-scount', text: (list.length === 1) ? t('scenesOne') : t('scenesHead').replace('{n}', list.length) }),
                (folded && !full) ? button('pgie-btn pgie-saddrow', t('sceneAdd'), 'plus', addRow, true) : null,
                fold
            ]));
        }

        if (folded) {
            return wrap;
        }

        list.forEach(function (s, i) {
            var name = t('sceneName').replace('{n}', i + 1), open = s.open && (self.sceneFocus || !animate);

            if (animate && (i > 0)) {
                var tr = list[i - 1].transition, label = t('sceneTransitionTip').replace('{kind}', t('motion_' + tr.kind)).replace('{time}', seconds(tr.ms));

                strip.appendChild(el('div', { class: 'pgie-strans', role: 'listitem' }, [
                    button('pgie-ibtn sm' + ((tr.kind !== 'none') ? ' on' : ''), label, TRANSITION_ICONS[tr.kind], function () { self.openScene(list[i - 1].id); })
                ]));
            }

            var card = el('button', { type: 'button', class: 'pgie-scard' + (open ? ' on' : '') + (s.open ? ' pgie-sopen' : ''), 'data-scene': s.id, title: s.name || name, 'aria-label': (s.name ? name + ', ' + s.name : name) + (animate ? ', ' + seconds(s.duration) : ''), onclick: function () {
                if (!self.sceneDragged) {
                    self.openScene(s.id);
                }

                self.sceneDragged = false;
            } }, [self.sceneThumb(s)]);
            var more = button('pgie-ibtn sm pgie-smore', t('sceneMenu').replace('{n}', i + 1), 'dots', function () { self.sceneMenu(s.id); });

            more.setAttribute('aria-haspopup', 'menu');

            if (list.length > 1) {
                card.addEventListener('pointerdown', function (e) { self.sceneDragStart(e, card, s.id, i); });
            }

            if (s.open) {
                card.setAttribute('aria-current', 'true');
            }

            strip.appendChild(el('div', { class: 'pgie-scene', role: 'listitem' }, [
                card,
                el('div', { class: 'pgie-sfoot' }, [
                    el('span', { class: 'pgie-snum', text: String(i + 1) }),
                    el('span', { class: 'pgie-stitle', text: s.name || '' }),
                    more
                ]),
                animate ? el('span', { class: 'pgie-sdur', 'aria-hidden': 'true' }, [icon('clock'), el('span', { text: seconds(s.duration) })]) : null
            ]));
        });

        if (!full) {
            strip.appendChild(el('div', { class: 'pgie-scene', role: 'listitem' }, [button('pgie-sadd', t('sceneAdd'), 'plus', addRow, !inSheet)]));
        }

        wrap.appendChild(strip);

        return wrap;
    };

    // The card's "…": the scene's menu (Duplicate, Move earlier, Move later,
    // Delete) under its button; a closed scene opens first, as a right click
    // on its card does, since the commands work on the open scene.
    Editor.prototype.sceneMenu = function (id) {
        var more, r;

        if (!this.openMenu) {
            return;
        }

        if (id !== (this.doc.scene || '')) {
            this.openScene(id);
        }

        // The card the strip drew again is in view before its menu is placed.
        this.sceneStripReveal();
        more = this.sceneDock && this.sceneDock.querySelector('.pgie-scene .pgie-sopen + .pgie-sfoot .pgie-smore');

        if (!more) {
            return;
        }

        r = more.getBoundingClientRect();
        this.openMenu({ at: 'scene', scene: this.doc.scene || '', el: more }, r.left, r.top, more);
    };

    // A card dragged along the strip (a mouse or a pen: a finger scrolls the
    // strip, the panel's Move earlier and Move later do it there) follows
    // the pointer and moves its scene where it is let go: one undo step.
    Editor.prototype.sceneDragStart = function (e, card, id, at) {
        var self = this, x0 = e.clientX, moved = false, item = card.parentNode, strip = item.parentNode;

        if ((e.pointerType === 'touch') || (e.button !== 0)) {
            return;
        }

        var items = Array.prototype.filter.call(strip.querySelectorAll('.pgie-scard'), function (c) { return c !== card; });

        try {
            card.setPointerCapture(e.pointerId);
        } catch (err) {
            // A pointer the browser no longer tracks: the drag still follows moves.
        }

        var slot = function (ev) {
            return M.sceneSlot(items.map(function (c) {
                var r = c.getBoundingClientRect();

                return r.left + r.width / 2;
            }), ev.clientX);
        };

        var move = function (ev) {
            moved = moved || (Math.abs(ev.clientX - x0) > DRAG_PX);

            if (moved) {
                item.classList.add('pgie-sdrag');
                item.style.transform = 'translateX(' + (ev.clientX - x0) + 'px)';
            }
        };

        var up = function (ev) {
            card.removeEventListener('pointermove', move);
            card.removeEventListener('pointerup', up);
            card.removeEventListener('pointercancel', up);
            item.classList.remove('pgie-sdrag');
            item.style.transform = '';

            if (!moved) {
                return;
            }

            // The click that follows the release is the drag's, not a pick.
            self.sceneDragged = true;
            window.setTimeout(function () { self.sceneDragged = false; }, 0);

            var to = (ev.type === 'pointerup') ? slot(ev) : at;

            if (to !== at) {
                self.sceneChange(function (doc) { M.sceneMove(doc, id, to - at); });
            }
        };

        card.addEventListener('pointermove', move);
        card.addEventListener('pointerup', up);
        card.addEventListener('pointercancel', up);
    };

    // The strip as a row under the Animate tool's play bar
    // (Editor.motionDocks), and in the other tools the stage's dock alone
    // (stageStripKey() / stageStripNode(), read by renderMotion()).
    Editor.prototype.scenesKey = function () {
        return (this.scenePlace() === 'motion') ? this.sceneStripKey() : '';
    };

    Editor.prototype.scenesNode = function () {
        return (this.scenePlace() === 'motion') ? this.sceneDockNode() : null;
    };

    Editor.prototype.stageStripKey = function () {
        return (this.scenePlace() === 'stage') ? 'scenes|' + this.sceneStripKey() : '';
    };

    Editor.prototype.stageStripNode = function () {
        return this.sceneDockNode();
    };

    Editor.prototype.sceneStripKey = function () {
        return [this.sceneStamp, this.sceneFocus ? 1 : 0, this.doc.scene || '', this.tool, this.sceneFolded() ? 1 : 0].join(':');
    };

    Editor.prototype.sceneDockNode = function () {
        var self = this, focused = !!this.sceneDock && this.sceneDock.contains(document.activeElement), toFold = this.sceneFoldFocus;
        var dock;

        this.sceneFoldFocus = false;
        dock = this.sceneDock = el('div', { class: 'pgie-sdock' }, [this.sceneStrip(false)]);
        this.sceneStripKeep(dock, 'sceneStripAt');

        // A click on a card or the fold draws the strip again: the focus goes
        // to the open scene's new card, or the fold button.
        if (focused || toFold) {
            window.setTimeout(function () {
                var target = self.sceneDock && self.sceneDock.querySelector(toFold ? '.pgie-sfold' : '.pgie-sopen');

                if (target) {
                    target.focus();
                }
            }, 0);
        }

        return this.sceneDock;
    };

    // The strip drawn again is a new row scrolled to its start: it takes
    // back where it was, moved as far as the open scene's card needs to
    // be seen (M.sceneStripScroll()).
    // wrap: the dock's (sceneStripAt) or the Animate sheet's (sceneSheetAt)
    // copy, whose scroll is kept under that name.
    Editor.prototype.sceneStripReveal = function (wrap, at) {
        wrap = wrap || this.sceneDock;
        at = at || 'sceneStripAt';

        var strip = wrap && wrap.querySelector('.pgie-scenes'), card = strip && strip.querySelector('.pgie-sopen');

        if (!strip || !strip.isConnected) {
            return;
        }

        var box = card ? card.getBoundingClientRect() : null, left = box ? box.left - strip.getBoundingClientRect().left + strip.scrollLeft : 0;

        strip.scrollLeft = box ? M.sceneStripScroll(this[at], strip.clientWidth, left, left + box.width) : (this[at] || 0);
        this[at] = strip.scrollLeft;
    };

    // Keeps where the person scrolls wrap's strip under the name at, and
    // once the caller has put it on the page (in the same task, so before
    // it is painted) gives it back that scroll with the open card in view.
    Editor.prototype.sceneStripKeep = function (wrap, at) {
        var self = this, strip = wrap.querySelector('.pgie-scenes');

        if (!strip) {
            return wrap;
        }

        strip.addEventListener('scroll', function () {
            if (strip.isConnected) {
                self[at] = strip.scrollLeft;
            }
        }, { passive: true });

        Promise.resolve().then(function () {
            self.sceneStripReveal(wrap, at);
        });

        return wrap;
    };

    // ---- the open scene's panel ----

    Editor.prototype.scenePanel = function (body) {
        var self = this, list = M.sceneList(this.doc), at = 0;

        list.forEach(function (s, i) {
            if (s.open) {
                at = i;
            }
        });

        var s = list[at], last = (at === list.length - 1), many = list.length > 1;
        var length = el('input', { type: 'range', class: 'pgie-range', min: String(M.MOTION_MIN), max: String(M.MOTION_MAX), step: '500', value: String(s.duration), 'aria-label': t('sceneDuration') });
        var shown = el('span', { class: 'pgie-val', text: seconds(s.duration) });

        body.appendChild(el('h3', { class: 'pgie-sname', text: t('sceneName').replace('{n}', at + 1) }));

        length.addEventListener('input', function () {
            shown.textContent = seconds(Number(length.value));
            self.change(function (doc) { M.sceneSet(doc, s.id, { duration: Number(length.value) }); }, 'scene-duration', true);
        });
        length.addEventListener('change', function () {
            self.history.key = null;
            self.render();
        });
        body.appendChild(section(t('sceneDuration'), length, shown));

        // The last scene has no next one: its transition would never play.
        if (many && !last) {
            var tr = s.transition, kinds = el('div', { class: 'pgie-tiles pgie-skinds', role: 'radiogroup', 'aria-label': t('sceneTransition') });

            M.SCENE_TRANSITIONS.forEach(function (kind) {
                var on = (tr.kind === kind), b = X.tile(TRANSITION_ICONS[kind], t('motion_' + kind), function () {
                    self.change(function (doc) { M.sceneSet(doc, s.id, { transition: { kind: kind } }); });
                });

                b.classList.toggle('on', on);
                b.setAttribute('role', 'radio');
                b.setAttribute('aria-checked', on ? 'true' : 'false');
                kinds.appendChild(b);
            });

            body.appendChild(section(t('sceneTransition'), kinds));

            if (tr.kind !== 'none') {
                var time = el('input', { type: 'range', class: 'pgie-range', min: String(M.SCENE_TRANSITION_MIN), max: String(M.SCENE_TRANSITION_MAX), step: '100', value: String(tr.ms), 'aria-label': t('sceneTransitionTime') });
                var timeShown = el('span', { class: 'pgie-val', text: seconds(tr.ms) });

                time.addEventListener('input', function () {
                    timeShown.textContent = seconds(Number(time.value));
                    self.change(function (doc) { M.sceneSet(doc, s.id, { transition: { ms: Number(time.value) } }); }, 'scene-transition', true);
                });
                time.addEventListener('change', function () {
                    self.history.key = null;
                    self.render();
                });
                body.appendChild(section(t('sceneTransitionTime'), time, timeShown));
            }
        }

        var acts = [
            [t('sceneDuplicate'), 'duplicate', function () { self.addScene(true); }, list.length >= M.SCENE_MAX],
            [t('sceneDelete'), 'trash', function () { self.sceneChange(function (doc) { M.sceneDelete(doc, s.id); }); }, !many],
            [t('sceneEarlier'), 's_earlier', function () { self.sceneChange(function (doc) { M.sceneMove(doc, s.id, -1); }); }, at === 0],
            [t('sceneLater'), 's_later', function () { self.sceneChange(function (doc) { M.sceneMove(doc, s.id, 1); }); }, last]
        ];

        body.appendChild(el('div', { class: 'pgie-tiles pgie-sacts' }, acts.map(function (a) {
            var b = X.tile(a[1], a[0], a[2]);

            b.disabled = a[3];

            return b;
        })));

        body.appendChild(el('p', { class: 'pgie-note', text: t('sceneNote') }));
    };

    // The Animate panel: the open scene's after a click on the strip, until
    // a layer is selected; on a phone the strip comes first in the sheet.
    var motionPanel = Editor.panels.motion;

    Editor.panels.motion = function (body) {
        if (!this.doc.artboard) {
            motionPanel.call(this, body);
            return;
        }

        if (this.selected().length) {
            this.sceneFocus = false;
        }

        if (this.scenePlace() === 'sheet') {
            body.appendChild(this.sceneStripKeep(this.sceneStrip(true), 'sceneSheetAt'));
        }

        if (this.sceneFocus) {
            this.scenePanel(body);
        } else {
            motionPanel.call(this, body);
        }
    };

    // Delete or Backspace while the open scene's panel shows (after a click
    // on its card, no layer selected) deletes that scene as the panel's
    // Delete does; the last one stays.
    Editor.keys.push(function (e, mod, k) {
        var id = this.doc.scene;

        if (mod || ((k !== 'Delete') && (k !== 'Backspace')) || (this.tool !== 'motion') || !this.scenesOffered() || !this.sceneFocus || this.selected().length || (M.sceneCount(this.doc) < 2)) {
            return false;
        }

        this.sceneChange(function (doc) { M.sceneDelete(doc, id); });

        return true;
    });

    // A press on the stage goes back to the layers' motion.
    var motionDown = Editor.pointers.motion.down;

    Editor.pointers.motion.down = function (e) {
        if (this.sceneFocus) {
            this.sceneFocus = false;
            this.render();
        }

        return motionDown.call(this, e);
    };

    // ---- frames across scenes ----

    // The whole animation's moment: the scene playing at its own time, and
    // over the start of a scene the previous one's last moment while the
    // transition runs (M.sceneAt(), M.sceneTransitionAt()).
    var renderFrame = Editor.prototype.renderFrame;

    Editor.prototype.renderFrame = function (time, w, h, canvas, doc) {
        if (doc || (M.sceneCount(this.doc) < 2)) {
            return renderFrame.call(this, time, w, h, canvas, doc);
        }

        var self = this, at = M.sceneAt(this.doc, time), list = M.sceneList(this.doc), show = M.sceneView(this.doc, at.index);

        canvas = canvas || document.createElement('canvas');

        if (at.from === null) {
            return renderFrame.call(this, at.local, w, h, canvas, show);
        }

        var pair = this.scenePair || (this.scenePair = [document.createElement('canvas'), document.createElement('canvas')]);
        var fx = M.sceneTransitionAt(at.kind, at.p, w, h);

        return renderFrame.call(this, list[at.from].duration, w, h, pair[0], M.sceneView(this.doc, at.from)).then(function () {
            return renderFrame.call(self, at.local, w, h, pair[1], show);
        }).then(function () {
            var g = canvas.getContext('2d');

            if ((canvas.width !== w) || (canvas.height !== h)) {
                canvas.width = w;
                canvas.height = h;
            }

            g.setTransform(1, 0, 0, 1, 0, 0);
            g.clearRect(0, 0, w, h);
            paintScene(g, pair[0], fx.from, w, h);
            paintScene(g, pair[1], fx.to, w, h);

            return canvas;
        });
    };

    // A scene's frame onto g as a transition places it.
    function paintScene(g, frame, st, w, h) {
        if (!st || (st.alpha <= 0)) {
            return;
        }

        g.save();
        g.globalAlpha = Math.min(1, st.alpha);

        if (st.clip) {
            g.beginPath();
            g.rect(st.clip.x, st.clip.y, st.clip.w, st.clip.h);
            g.clip();
        }

        g.translate(w / 2 + st.x, h / 2 + st.y);
        g.scale(st.scale, st.scale);
        g.drawImage(frame, -w / 2, -h / 2, w, h);
        g.restore();
    }

    // Before the frames: what every scene's layers need for painting.
    var layersReady = Editor.prototype.layersReady;

    Editor.prototype.layersReady = function () {
        if (M.sceneCount(this.doc) < 2) {
            return layersReady.call(this);
        }

        var self = this, live = this.doc, waits = M.sceneList(live).map(function (s) {
            self.doc = Object.assign({}, live, { layers: s.layers });

            try {
                return layersReady.call(self);
            } finally {
                self.doc = live;
            }
        });

        return Promise.all(waits);
    };

    // Each whole render (a change made, undone or redone, a drag ended)
    // draws the strip again with the open scene's thumbnail; a drag's moves
    // only redraw the view.
    var render = Editor.prototype.render;

    Editor.prototype.render = function () {
        this.sceneStamp++;

        return render.apply(this, arguments);
    };

    // ---- what an output takes ----

    // Whether "All scenes as a PDF…" is offered: two scenes or more where
    // Save animation, which writes the PDF, is.
    Editor.prototype.scenesPdfOffered = function () {
        return M.scenesPdfOffered(this.doc, this.animOffered && this.animOffered());
    };

    // Save animation with PDF chosen: the one place a PDF is written.
    Editor.prototype.openScenesPdf = function () {
        if (this.scenesPdfOffered()) {
            this.openAnimation('pdf');
        }
    };

    // The Save arrow's rows of the outputs (M.saveArrowRows()): the open
    // scene's PNG on a presentation, then the video and the animated GIF
    // through the Save animation dialog, which every scene goes into.
    Editor.prototype.saveArrowRows = function () {
        return M.saveArrowRows({
            artboard: !!this.doc.artboard,
            kind: this.saveKind(this.saveMode),
            files: !!X.config().filesEdit && !!X.config().api,
            offered: !!(this.animOffered && this.animOffered()),
            moves: !!(this.animMoves && this.animMoves())
        });
    };

    var ARROW_ROWS = {
        scenePng: function () { this.openFilesPick('picture'); },
        saveAsVideo: function () { this.openAnimation('mp4'); },
        saveAsGif: function () { this.openAnimation('gif'); }
    };

    ['scenePng', 'saveAsVideo', 'saveAsGif'].forEach(function (key, i) {
        Editor.menuItems.push(Object.assign(function () {
            var self = this;

            if (this.saveArrowRows().indexOf(key) < 0) {
                return null;
            }

            return el('button', { type: 'button', role: 'menuitem', class: 'pgie-saverow', 'data-row': key, text: t(key), onclick: function () {
                self.toggleSaveMenu(false);
                ARROW_ROWS[key].call(self);
            } });
        }, { order: 10 * (i + 1) }));
    });

    // "All scenes as a PDF…" after them, before "Export settings…".
    Editor.menuItems.push(Object.assign(function () {
        var self = this;

        if (!this.scenesPdfOffered()) {
            return null;
        }

        return el('button', { type: 'button', role: 'menuitem', class: 'pgie-scenespdf', text: t('scenesPdf'), onclick: function () {
            self.toggleSaveMenu(false);
            self.openScenesPdf();
        } });
    }, { order: 40 }));

    // A second scene added, the last but one deleted or something set
    // moving: the save menu's chevron is drawn again, as its rows may be
    // its only items (a new canvas not yet saved).
    Editor.views.push(function () {
        var on = (this.scenesPdfOffered() ? 'pdf' : '') + this.saveArrowRows().join(',');

        if ((this.scenesPdfWas !== null) && (on !== this.scenesPdfWas) && this.saveBox && !this.saving) {
            this.renderSave();
        }

        this.scenesPdfWas = on;
    });

    // ---- a presentation's .pptx ----

    // A plain scene's boxes (M.slideBoxes()) with each picture's pixels as
    // a data: address, at its own size up to 4096 px a side: a JPEG source
    // as a JPEG, any other as a PNG, so what is see-through stays so. null
    // when a picture cannot be read (the scene stays its picture).
    Editor.prototype.slideBoxPictures = function (boxes) {
        var self = this;

        if (!boxes) {
            return Promise.resolve(null);
        }

        return Promise.all(boxes.items.map(function (item) {
            if (item.kind !== 'picture') {
                return item;
            }

            return self.picture(item.src).then(function (img) {
                var w = img.naturalWidth || img.width, h = img.naturalHeight || img.height, k = Math.min(1, 4096 / Math.max(w, h, 1));
                var c = document.createElement('canvas'), jpeg = /^data:image\/jpeg|\.jpe?g($|\?)/i.test(item.src), out = Object.assign({}, item);

                c.width = Math.max(1, Math.round(w * k));
                c.height = Math.max(1, Math.round(h * k));
                c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
                out.data = jpeg ? c.toDataURL('image/jpeg', 0.92) : c.toDataURL('image/png');
                delete out.src;

                return out;
            });
        })).then(function (items) {
            return { background: boxes.background, items: items };
        }, function () {
            return null;
        });
    };

    // Every scene at rest at the board's size, on its fill (white where it
    // is transparent: a JPEG has no alpha), as the slides of a presentation's
    // save: [{ name, data, boxes }] in the strip's order, a JPEG at 0.9 each,
    // as the PDF's pages; a plain scene adds its boxes (slideBoxPictures()),
    // which the .pptx writes as PowerPoint's own text boxes and pictures,
    // the JPEG staying for the server to fall back on.
    Editor.prototype.drawSlides = function () {
        var self = this, doc = this.doc, a = doc.artboard, list = M.sceneList(doc);
        var canvas = document.createElement('canvas'), flat = document.createElement('canvas'), slides = [];

        function slide(i) {
            if (i >= list.length) {
                return Promise.resolve(slides);
            }

            return self.renderFrame(null, a.width, a.height, canvas, M.sceneView(doc, i)).then(function () {
                var g;

                flat.width = a.width;
                flat.height = a.height;
                g = flat.getContext('2d');
                g.fillStyle = '#ffffff';
                g.fillRect(0, 0, a.width, a.height);
                g.drawImage(canvas, 0, 0, a.width, a.height);
                slides.push({ name: list[i].name || t('sceneName').replace('{n}', i + 1), data: flat.toDataURL('image/jpeg', 0.9) });

                return self.slideBoxPictures(M.slideBoxes(M.sceneView(doc, i)));
            }).then(function (boxes) {
                if (boxes) {
                    slides[i].boxes = boxes;
                }

                return slide(i + 1);
            });
        }

        return slide(0);
    };

    // "Save as a presentation" from the notice: the .pptx beside the .png
    // canvas, which goes on in it (sent()).
    Editor.prototype.saveAsPresentation = function () {
        if (!this.ready || this.saving || !this.doc.artboard || !this.opts.fileId) {
            return;
        }

        this.asPresentation = true;
        this.save('copy');
    };

    // A still picture of a canvas with two scenes or more says once an
    // editor, in the line its output shows, which scene it is; the last
    // words open the PDF of them all.
    Editor.stillNotes.push(function () {
        var self = this, note = M.sceneStillNote(this.doc), pdf = this.scenesPdfOffered(), line;

        // A presentation's save took every scene; a .png canvas of several
        // scenes saved over its file is told once it may become one.
        if (this.lastSaveKind === 'pptx') {
            return;
        }

        if (!this.lastSaveTo && this.opts.fileId && M.pptxNoticeDue({ file: this.opts.fileName, scenes: M.sceneCount(this.doc), said: this.pptxSaid })) {
            this.pptxSaid = true;
            this.pptxNotice();
            return;
        }

        if (!note || this.sceneStillSaid) {
            return;
        }

        this.sceneStillSaid = true;
        line = el('span', { class: 'pgie-toastnote', text: t('sceneStill').replace('{n}', note.n).replace('{total}', note.total) });

        if (!this.toastEl) {
            this.showMessage('');
        }

        this.toastEl.appendChild(line);

        if (pdf) {
            line.appendChild(document.createTextNode(' ' + t('sceneStillAll') + ' '));
            // The stage under the line takes presses for its tools: this
            // one stays the button's.
            line.appendChild(el('button', { type: 'button', class: 'pgie-toastlink', text: t('scenesPdf').replace(/\u2026$/, '') + '.', onpointerdown: function (e) {
                e.stopPropagation();
            }, onclick: function (e) {
                e.stopPropagation();
                self.hideMessage();
                self.openScenesPdf();
            } }));
        }

        // Long enough to be read and pressed.
        clearTimeout(this.toastTimer);
        this.toastTimer = setTimeout(function () { self.hideMessage(); }, 10000);
    });

    // "This canvas has {n} scenes. Save it as a presentation to keep them in
    // one file." in the saved line, with the button that writes the .pptx.
    Editor.prototype.pptxNotice = function () {
        var self = this, line = el('span', { class: 'pgie-toastnote', text: t('pptxNotice').replace('{n}', M.sceneCount(this.doc)) + ' ' });

        if (!this.toastEl) {
            this.showMessage('');
        }

        this.toastEl.appendChild(line);
        line.appendChild(el('button', { type: 'button', class: 'pgie-toastlink', text: t('pptxSaveAs'), onpointerdown: function (e) {
            e.stopPropagation();
        }, onclick: function (e) {
            e.stopPropagation();
            self.hideMessage();
            self.saveAsPresentation();
        } }));

        clearTimeout(this.toastTimer);
        this.toastTimer = setTimeout(function () { self.hideMessage(); }, 12000);
    };

    Editor.inits.push(function () {
        this.sceneStillSaid = false;
        this.scenesPdfWas = null;
        this.sceneFocus = false;
        this.sceneStamp = 0;
        this.sceneThumbs = new WeakMap();
        this.scenePair = null;
        this.sceneDock = null;
        this.sceneStripAt = 0;
        this.sceneSheetAt = 0;
        this.sceneShown = null;
        this.sceneShift = null;
        this.sceneGroups = null;
        this.sceneFxState = { el: null, busy: false, want: false };
        this.sceneDragged = false;
        this.sceneFoldNow = null;
        // A presentation opens with the strip unfolded, whatever the kept
        // fold, until the person folds it here.
        this.sceneFoldOpen = M.blankStart(!!this.opts.presentation, 0, 0).scenesOpen;
        this.sceneFoldFocus = false;
    });

    Editor.motionDocks.push({ key: Editor.prototype.scenesKey, node: Editor.prototype.scenesNode, update: function () {}, note: function () { return null; } });
}(window.PgImageEditor.parts));
