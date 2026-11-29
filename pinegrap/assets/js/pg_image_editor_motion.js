/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: the Animate tool: a layer's entrance, loop and exit, the
 * whole animation's length, repeat and picture move, and the play bar that
 * previews them on the stage.
 *
 * The playhead (this.time) is null except while playing or scrubbing in this
 * tool, so editing and a still save always see every layer at rest; the
 * editor never plays by itself. Each frame sets the transform, opacity and
 * clip of the layer's <g> (renderLayers()) from M.motionAt(); only a layer
 * whose drawing is cut (draw on, typewriter) is drawn again.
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

    var Editor = X.Editor, M = X.M, SVGNS = X.SVGNS, t = X.t, el = X.el, icon = X.icon, section = X.section, button = X.button;

    X.icons.motion = 'M4 6.5h6M3 12h7M4 17.5h6M13 6l7 6-7 6z';
    X.icons.m_none = 'M12 3.5a8.5 8.5 0 1 0 0 17 8.5 8.5 0 0 0 0-17zM6 18L18 6';
    X.icons.m_fade = 'M4 12h.01M8 12h.01M12 8v8M16 6v12M20 4v16';
    X.icons.m_slide = 'M3 12h11M10 8l4 4-4 4M17 5h3v14h-3z';
    X.icons.m_rise = 'M12 20V9M8 13l4-4 4 4M5 4.5h14';
    X.icons.m_pop = 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4';
    X.icons.m_zoom = 'M10.5 4a6.5 6.5 0 1 0 0 13 6.5 6.5 0 0 0 0-13zM15.5 15.5L20 20M10.5 8v5M8 10.5h5';
    X.icons.m_wipe = 'M4 5h16v14H4zM12 5v14M4 9h8M4 13h8';
    X.icons.m_spin = 'M19.5 12a7.5 7.5 0 1 1-2.2-5.3M19.5 4.5v4h-4';
    X.icons.m_type = 'M5 6V4.5h10V6M10 4.5v15M8 19.5h4M18 9v10';
    X.icons.m_draw = 'M3.5 16c2.5-6 5-6 6.5-2s3.5 4 5.5-1 3-5 5-3';
    X.icons.m_pulse = 'M3 12h4l2-5 4 10 2-5h6';
    X.icons.m_float = 'M12 3.5v4M9.5 6l2.5-2.5L14.5 6M6 13a6 4 0 0 0 12 0M6 13h12M12 20.5v-3';
    X.icons.m_blink = 'M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6zM12 9.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z';
    X.icons.m_wiggle = 'M3 12c1.5-3 3-3 4.5 0s3 3 4.5 0 3-3 4.5 0 3 3 4.5 0';
    X.icons.m_swing = 'M12 3.5v8M12 11.5l-5 7M12 11.5l5 7M9 3.5h6';
    X.icons.m_left = 'M19 12H5M11 6l-6 6 6 6';
    X.icons.m_right = 'M5 12h14M13 6l6 6-6 6';
    X.icons.m_up = 'M12 19V5M6 11l6-6 6 6';
    X.icons.m_down = 'M12 5v14M6 13l6 6 6-6';
    X.icons.play = 'M8 5.5v13l10.5-6.5z';
    X.icons.pause = 'M8 5.5v13M16 5.5v13';
    X.icons.repeat = 'M4 11V9a3 3 0 0 1 3-3h12M16 3l3 3-3 3M20 13v2a3 3 0 0 1-3 3H5M8 21l-3-3 3-3';
    X.icons.clock = 'M12 3.5a8.5 8.5 0 1 0 0 17 8.5 8.5 0 0 0 0-17zM12 7.5V12l3 2';

    // Kinds that move along a direction, and the two that turn one way or
    // the other.
    var DIRECTED = ['slide', 'rise', 'wipe', 'float'];
    var TURNING = ['spin'];
    // Layers that do not move: a redaction moving away would show what it hides.
    var STILL = ['redact'];
    // Layers whose stroke can be drawn on.
    var UNDRAWABLE = ['text', 'image', 'sticker', 'redact', 'video'];
    var PHONE = '(max-width: 599.98px)';
    // How far, in screen px, a press on a layer at the playhead may wander
    // and still be a click that keeps the playhead.
    var HOLD_PX = 3;

    // Rows under the play bar (the tracks part): { key, node, update, note },
    // each called on the editor. key() joins the bar's key, node() is put
    // under the bar (null for none), update() runs with the playhead, note()
    // goes under a phase's fields in the panel (null for none).
    Editor.motionDocks = [];

    // More tabs beside entrance, loop and exit (the keyframes part):
    // { id, label, has(anim), panel(body, layers) }, each called on the
    // editor; panel() fills the tab in place of the kinds.
    Editor.motionPanes = [];

    function seconds(ms) {
        return X.decimal(ms / 1000) + ' ' + t('motionSecondsUnit');
    }

    // The playhead as m:ss.d with the panel's decimal separator.
    function clockText(ms) {
        var tenths = Math.max(0, Math.round(ms / 100)), m = Math.floor(tenths / 600), s = (tenths % 600) / 10;
        var cfg = window.pgImageEditorConfig, sep = (cfg && cfg.decimal) || '.';

        return m + ':' + ((s < 10) ? '0' : '') + s.toFixed(1).replace('.', sep);
    }

    Editor.prototype.motionEnd = function () {
        return M.docMotion(this.doc).duration;
    };

    // The play bar's whole length and where the open document's own time
    // starts on it: the document's length and 0, or every scene back to
    // back (the scenes part). The playhead (this.time) is on that timeline;
    // motionNow() is the open document's own time, which its layers move by.
    Editor.prototype.motionTotal = function () {
        return this.motionEnd();
    };

    Editor.prototype.motionStart = function () {
        return 0;
    };

    Editor.prototype.motionNow = function () {
        return (this.time === null) ? null : this.time - this.motionStart();
    };

    // True when anything plays: a moving layer, the picture's move or
    // another scene to go to.
    Editor.prototype.motionMoves = function () {
        return (M.docMotion(this.doc).base !== 'none') || (M.sceneCount(this.doc) > 1) || this.doc.layers.some(function (l) { return !!l.anim; });
    };

    // The selected layers that may move.
    Editor.prototype.motionLayers = function () {
        return this.selected().filter(function (l) { return STILL.indexOf(l.type) < 0; });
    };

    // Change one phase of the selected layers: null removes it.
    Editor.prototype.setMotion = function (phase, patch, key) {
        var ids = this.motionLayers().map(function (l) { return l.id; });

        this.change(function (doc) {
            doc.layers.forEach(function (l) {
                if (ids.indexOf(l.id) < 0) {
                    return;
                }

                var a = l.anim || {};

                if (patch === null) {
                    delete a[phase];
                } else {
                    a[phase] = Object.assign({}, a[phase] || {}, patch);
                }

                if (a['in'] || a.loop || a.out || (a.keys && a.keys.length)) {
                    l.anim = a;
                } else {
                    delete l.anim;
                }
            });
        }, key || null, !!key);
    };

    Editor.prototype.setDocMotion = function (patch, key) {
        var self = this;

        this.change(function (doc) {
            doc.motion = Object.assign(M.docMotion(doc), patch);
        }, key || null, !!key);

        if (this.time !== null) {
            this.time = Math.min(this.time, self.motionTotal());
        }
    };

    // ---- the panel ----

    Editor.prototype.motionPanel = function (body) {
        var self = this, layers = this.motionLayers();

        if (window.matchMedia && window.matchMedia(PHONE).matches) {
            body.appendChild(this.motionBar());
        }

        if (!layers.length) {
            this.motionEmpty(body);
            this.motionWhole(body);
            return;
        }

        var l = layers[0], a = l.anim || {}, phase = this.motionTab, cur = a[phase] || null;
        var tabs = el('div', { class: 'pgie-seg', role: 'tablist', 'aria-label': t('tool_motion') });

        body.appendChild(el('div', { class: 'pgie-mlayer' }, [
            el('span', { class: 'pgie-mname', text: (layers.length > 1) ? t('motionLayers').replace('{n}', layers.length) : this.layerName(l) })
        ]));

        var panes = Editor.motionPanes, pane = panes.filter(function (p) { return p.id === phase; })[0];

        [['in', t('motionIn')], ['loop', t('motionLoop')], ['out', t('motionOut')]].concat(panes.map(function (p) { return [p.id, t(p.label), p]; })).forEach(function (tab) {
            var on = (phase === tab[0]), has = tab[2] ? tab[2].has.call(self, a) : !!a[tab[0]];

            tabs.appendChild(el('button', { type: 'button', role: 'tab', class: (on ? 'on' : '') + (has ? ' pgie-mhas' : ''), 'aria-selected': on ? 'true' : 'false', text: tab[1], onclick: function () {
                self.motionTab = tab[0];
                self.render();
            } }));
        });

        body.appendChild(tabs);

        if (pane) {
            // What a pane puts first, before what other parts wrap round
            // its panel.
            if (pane.top) {
                pane.top.call(this, body, layers);
            }

            pane.panel.call(this, body, layers);
            this.motionWhole(body);
            return;
        }

        body.appendChild(this.motionKinds(l, phase, cur));

        if (cur) {
            this.motionFields(body, l, phase, cur);
        }

        this.motionWhole(body);
    };

    // The tiles of one phase's kinds, None first, the one in use marked: a
    // pick sets the phase on the selected layers (one undo step) and plays
    // its preview. The panel and the bar's Motion popover both draw them;
    // after(), when given, runs after a pick.
    Editor.prototype.motionKinds = function (l, phase, cur, after) {
        var self = this, kinds = (phase === 'loop') ? M.MOTION_LOOP : M.MOTION_IN;
        var grid = el('div', { class: 'pgie-tiles pgie-mkinds', role: 'group', 'aria-label': t('motion_' + phase + 'Kinds') });

        ['none'].concat(kinds).forEach(function (kind) {
            var on = cur ? (cur.kind === kind) : (kind === 'none');
            var off = ((kind === 'type') && (l.type !== 'text')) || ((kind === 'draw') && (UNDRAWABLE.indexOf(l.type) >= 0));
            var b = X.tile('m_' + kind, t('motion_' + kind), function () {
                if (kind === 'none') {
                    self.setMotion(phase, null);

                    if (after) {
                        after(phase);
                    }

                    return;
                }

                var fresh = M.newMotion(phase, kind);

                if (cur) {
                    fresh.ms = cur.ms;
                    fresh.delay = cur.delay;
                }

                if ((phase === 'out') && !cur) {
                    fresh.dir = 'down';
                }

                self.setMotion(phase, fresh);
                self.motionPreview(phase);

                if (after) {
                    after(phase);
                }
            });

            b.classList.toggle('on', on);
            b.setAttribute('aria-pressed', on ? 'true' : 'false');
            b.disabled = off;

            if (off) {
                b.title = (kind === 'type') ? t('motionTextOnly') : t('motionShapeOnly');
            }

            grid.appendChild(b);
        });

        return grid;
    };

    // ---- Motion from the bar over the object ----

    // A popover at the bar's Motion button (opener): In, Loop and Out, each
    // a row of the panel's own tiles. It stays open after a pick; More
    // options opens the panel on the phase last picked (a video's on the
    // clip panel's Motion tab); Escape or a press outside closes it, the
    // focus going back to Motion. Opens on the bar's side away from the
    // object, so it never covers the object's middle. refind(), when given,
    // answers the opener anew after a redraw replaced it (a track row's
    // button).
    Editor.prototype.openMotionPop = function (opener, refind) {
        var self = this, l = this.motionLayers()[0];

        this.closeMotionPop();

        if (!l) {
            return;
        }

        var pop = el('div', { class: 'pgie-mpop', role: 'dialog', 'aria-label': t('actMotion') });

        this.motionPop = { el: pop, opener: opener, id: l.id, phase: 'in', refind: refind || null };
        ['pointerdown', 'pointerup', 'dblclick', 'wheel'].forEach(function (type) {
            pop.addEventListener(type, function (e) { e.stopPropagation(); });
        });
        pop.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                self.closeMotionPop(true);
            } else if (!/^(Tab|Enter| )$/.test(e.key)) {
                // The stage's keys (arrows nudge, Delete removes) stay out.
                e.stopPropagation();
            }
        });
        this.fillMotionPop();
        this.root.appendChild(pop);
        this.placeMotionPop();

        this.motionPopOutside = function (e) {
            if (self.motionPop && !self.motionPop.el.contains(e.target) && (e.target !== self.motionPop.opener) && !(self.motionPop.opener && self.motionPop.opener.contains(e.target))) {
                self.closeMotionPop();
            }
        };
        document.addEventListener('pointerdown', this.motionPopOutside, true);

        var first = pop.querySelector('button:not(:disabled)');

        if (first) {
            first.focus();
        }
    };

    Editor.prototype.fillMotionPop = function () {
        var self = this, p = this.motionPop, l = p ? this.layer(p.id) : null, a = (l && l.anim) || {}, at = document.activeElement;
        var keep = (at && p && p.el.contains(at)) ? Array.prototype.indexOf.call(p.el.querySelectorAll('button'), at) : -1;

        if (!l) {
            this.closeMotionPop();
            return;
        }

        p.el.textContent = '';
        [['in', 'motionIn'], ['loop', 'motionLoop'], ['out', 'motionOut']].forEach(function (ph) {
            p.el.appendChild(el('div', { class: 'pgie-mpoprow' }, [
                el('span', { class: 'pgie-mpopname', text: t(ph[1]) }),
                self.motionKinds(l, ph[0], a[ph[0]] || null, function (phase) {
                    p.phase = phase;
                    self.fillMotionPop();
                })
            ]));
        });
        p.el.appendChild(el('div', { class: 'pgie-mpopfoot' }, [
            el('button', { type: 'button', class: 'pgie-btn', text: t('actMoreOptions'), onclick: function () {
                var phase = p.phase, video = (l.type === 'video');

                self.closeMotionPop();
                self.motionTab = phase;

                if (video) {
                    self.clipTab = 'motion';
                }

                self.render();
            } })
        ]));

        if (keep >= 0) {
            var bs = p.el.querySelectorAll('button');

            if (bs[keep]) {
                bs[keep].focus();
            }
        }
    };

    // Above the bar when the bar is above the object, below it when the
    // bar is below; the other side when that one has no room; kept inside
    // the window. Opened elsewhere (a track row), above its button.
    Editor.prototype.placeMotionPop = function () {
        var p = this.motionPop, b = p.opener.getBoundingClientRect(), r = p.el.getBoundingClientRect();
        var inBar = !!(this.actBar && this.actBar.contains(p.opener)), gap = 8;
        var below = inBar && this.actWrap.classList.contains('pgie-actbelow');
        var bar = inBar ? this.actBar.getBoundingClientRect() : b;
        var up = bar.top - gap - r.height, down = bar.bottom + gap, y;

        if (below) {
            y = (down + r.height <= window.innerHeight - gap) ? down : up;
        } else {
            y = (up >= gap) ? up : down;
        }

        p.el.style.left = Math.round(Math.max(gap, Math.min(b.left + b.width / 2 - r.width / 2, window.innerWidth - r.width - gap))) + 'px';
        p.el.style.top = Math.round(Math.max(gap, y)) + 'px';
    };

    // focus true takes the focus back to the bar's Motion button.
    Editor.prototype.closeMotionPop = function (focus) {
        var p = this.motionPop;

        if (!p) {
            return;
        }

        this.motionPop = null;
        document.removeEventListener('pointerdown', this.motionPopOutside, true);

        if (p.el.parentNode) {
            p.el.parentNode.removeChild(p.el);
        }

        if (focus && p.opener && p.opener.isConnected) {
            p.opener.focus();
        }
    };

    // Whether the play bar plays: a change's preview (previewEnd set) is
    // not playing, so the bar and its popover stay for the next pick.
    Editor.prototype.playsAll = function () {
        return !!this.playing && (this.previewEnd === null);
    };

    // Closed when its layer is no longer the one selected, outside Animate,
    // or while the bar is hidden (a drag, playing, recording).
    Editor.prototype.renderMotionPop = function () {
        var p = this.motionPop;

        if (p && p.refind && !p.opener.isConnected) {
            p.opener = p.refind() || p.opener;
        }

        if (p && ((this.tool !== 'motion') || (this.sel.length !== 1) || (this.sel[0] !== p.id) || this.drag || this.playsAll() || this.recording || !p.opener.isConnected)) {
            this.closeMotionPop();
        }
    };

    // Nothing that may move is selected: the layers to pick from, or, with
    // none yet, a text or a sticker to add.
    Editor.prototype.motionEmpty = function (body) {
        var self = this, tools = this.tools.list, start = el('div', { class: 'pgie-actions pgie-mstart' });
        var movable = this.doc.layers.some(function (l) { return (STILL.indexOf(l.type) < 0) && !l.hidden; });

        if (this.sel.length) {
            body.appendChild(el('p', { class: 'pgie-note', text: t('motionStill') }));
            return;
        }

        if (movable && this.layerList) {
            body.appendChild(el('p', { class: 'pgie-note', text: t('motionPick') }));
            this.layerList(body);
            return;
        }

        body.appendChild(el('p', { class: 'pgie-note', text: t('motionNothing') }));

        if ((tools.indexOf('text') >= 0) && this.addTextMiddle) {
            start.appendChild(button('pgie-btn', t('textAdd'), 'text', function () { self.addTextMiddle(); }, true));
        }

        if (tools.indexOf('sticker') >= 0) {
            start.appendChild(button('pgie-btn', t('motionAddSticker'), 'sticker', function () { self.pickTool('sticker'); }, true));
        }

        if (start.childNodes.length) {
            body.appendChild(start);
        }
    };

    Editor.prototype.motionFields = function (body, l, phase, cur) {
        var self = this, end = this.motionEnd();

        if ((DIRECTED.indexOf(cur.kind) >= 0) || (TURNING.indexOf(cur.kind) >= 0)) {
            var dirs = el('div', { class: 'pgie-seg', role: 'radiogroup', 'aria-label': t('motionDirection') });
            var list = (TURNING.indexOf(cur.kind) >= 0) ? ['left', 'right'] : M.MOTION_DIRS;
            var now = (list.indexOf(cur.dir) >= 0) ? cur.dir : list[1];

            list.forEach(function (dir) {
                var on = (now === dir), b = el('button', { type: 'button', role: 'radio', class: on ? 'on' : '', 'aria-checked': on ? 'true' : 'false', title: t('motionDir_' + dir), 'aria-label': t('motionDir_' + dir), onclick: function () {
                    self.setMotion(phase, { dir: dir });
                    self.motionPreview(phase);
                } });

                b.appendChild(icon('m_' + dir));
                dirs.appendChild(b);
            });

            body.appendChild(section(t('motionDirection'), dirs));
        }

        body.appendChild(this.motionSlider(phase, 'delay', t('motionDelay'), 0, Math.max(0, end - 100), Number(cur.delay) || 0));

        body.appendChild(this.motionSlider(phase, 'ms', (phase === 'loop') ? t('motionPeriod') : t('motionDuration'), 100, Math.min(10000, end), Number(cur.ms) || 800));

        if (phase !== 'loop') {
            var eases = el('div', { class: 'pgie-chips', role: 'radiogroup', 'aria-label': t('motionEase') });

            M.MOTION_EASES.forEach(function (ease) {
                var on = ((cur.ease || 'linear') === ease);

                eases.appendChild(el('button', { type: 'button', role: 'radio', class: 'pgie-chip' + (on ? ' on' : ''), 'aria-checked': on ? 'true' : 'false', text: t('motionEase_' + ease), onclick: function () {
                    self.setMotion(phase, { ease: ease });
                    self.motionPreview(phase);
                } }));
            });

            body.appendChild(section(t('motionEase'), eases));
        }

        body.appendChild(el('p', { class: 'pgie-note pgie-msays', text: this.motionSays(l) }));

        Editor.motionDocks.forEach(function (d) {
            var n = d.note.call(self);

            if (n) {
                body.appendChild(n);
            }
        });
    };

    // A time slider in steps of a tenth of a second.
    Editor.prototype.motionSlider = function (phase, field, label, min, max, value) {
        var self = this, shown = el('span', { class: 'pgie-val', text: seconds(value) });
        var slider = el('input', { type: 'range', class: 'pgie-range', min: String(min), max: String(Math.max(min, max)), step: '100', value: String(value), 'aria-label': label });

        slider.addEventListener('input', function () {
            var n = Number(slider.value), patch = {};

            shown.textContent = seconds(n);
            patch[field] = n;

            // The exit's delay counts back from the end again: its own end goes.
            if ((phase === 'out') && (field === 'delay')) {
                patch.at = 0;
            }

            self.setMotion(phase, patch, 'motion-' + phase + '-' + field);
        });
        slider.addEventListener('change', function () {
            self.history.key = null;
            self.render();
        });

        return section(label, slider, shown);
    };

    // The timing in a sentence: when each phase runs.
    Editor.prototype.motionSays = function (l) {
        var sp = M.motionSpans(l, this.motionEnd()), parts = [];
        var span = function (key, from, to) {
            return t(key).replace('{from}', seconds(from)).replace('{to}', seconds(to));
        };

        if (sp.inStart !== null) {
            parts.push(span('motionSaysIn', sp.inStart, sp.inEnd));
        }

        if (sp.loopStart !== null) {
            parts.push(span('motionSaysLoop', sp.loopStart, sp.loopEnd));
        }

        if (sp.outStart !== null) {
            parts.push(span('motionSaysOut', sp.outStart, sp.outEnd));
        }

        return parts.join(' · ');
    };

    // The whole animation: its length, its repeat and the picture's move.
    Editor.prototype.motionWhole = function (body) {
        var self = this, m = M.docMotion(this.doc);
        var length = el('input', { type: 'range', class: 'pgie-range', min: String(M.MOTION_MIN), max: String(M.MOTION_MAX), step: '500', value: String(m.duration), 'aria-label': t('motionLength') });
        var shown = el('span', { class: 'pgie-val', text: seconds(m.duration) });
        var repeat = el('select', { class: 'pgie-select', 'aria-label': t('motionRepeatCount') });

        body.appendChild(el('h3', { class: 'pgie-mwhole', text: t('motionWhole') }));

        length.addEventListener('input', function () {
            shown.textContent = seconds(Number(length.value));
            self.setDocMotion({ duration: Number(length.value) }, 'motion-length');
        });
        length.addEventListener('change', function () {
            self.history.key = null;
            self.render();
        });
        body.appendChild(section(t('motionLength'), length, shown));

        [0, 1, 2, 3, 5, 10].forEach(function (n) {
            var o = el('option', { value: String(n), text: n ? t('motionTimes').replace('{n}', n) : t('motionForever') });

            o.selected = (m.loop === n);
            repeat.appendChild(o);
        });
        repeat.addEventListener('change', function () { self.setDocMotion({ loop: Number(repeat.value) }); });
        body.appendChild(section(t('motionRepeatCount'), repeat));

        // WCAG 2.2.2: motion past 5 seconds beside other content needs a way
        // to pause it, which a saved GIF, APNG or WebP has not.
        if (M.motionLong(this.motionTotal(), m.loop) && this.motionMoves()) {
            body.appendChild(el('p', { class: 'pgie-note pgie-mlong', role: 'note', text: t('motionLongNote') }));
        }

        if (this.img) {
            var bases = el('div', { class: 'pgie-chips', role: 'radiogroup', 'aria-label': t('motionBase') });

            M.MOTION_BASES.forEach(function (base) {
                var on = (m.base === base);

                bases.appendChild(el('button', { type: 'button', role: 'radio', class: 'pgie-chip' + (on ? ' on' : ''), 'aria-checked': on ? 'true' : 'false', text: t('motionBase_' + base), onclick: function () {
                    self.setDocMotion({ base: base });
                } }));
            });

            body.appendChild(section(t('motionBase'), bases));
        }
    };

    Editor.prototype.motionHeader = function () {
        var self = this, moving = this.motionLayers().some(function (l) { return !!l.anim; });

        if (!moving) {
            return null;
        }

        return el('button', { type: 'button', class: 'pgie-link', text: t('motionRemove'), onclick: function () {
            var ids = self.motionLayers().map(function (l) { return l.id; });

            self.change(function (doc) {
                doc.layers.forEach(function (l) {
                    if (ids.indexOf(l.id) >= 0) {
                        delete l.anim;
                    }
                });
            });
        } });
    };

    // ---- the play bar ----

    Editor.prototype.motionBar = function () {
        var self = this, end = this.motionTotal(), from = this.motionStart(), now = (this.time === null) ? 0 : this.time;
        var playBtn = button('pgie-mplay', this.playing ? t('motionPause') : t('motionPlay'), this.playing ? 'pause' : 'play', function () { self.togglePlay(); });

        playBtn.setAttribute('aria-keyshortcuts', 'K J L');
        var scrub = el('input', { type: 'range', class: 'pgie-range pgie-mscrub', min: '0', max: String(end), step: '10', value: String(now), 'aria-label': t('motionScrub'), 'aria-valuetext': clockText(now) });
        var ticks = el('div', { class: 'pgie-mticks', 'aria-hidden': 'true' });
        var clock = el('span', { class: 'pgie-mclock' }, [el('strong', { text: clockText(now) }), ' / ' + clockText(end)]);
        var repeat = button('pgie-ibtn sm pgie-mrepeat' + (this.motionRepeat ? ' on' : ''), t('motionRepeat'), 'repeat', function () {
            self.motionRepeat = !self.motionRepeat;
            repeat.classList.toggle('on', self.motionRepeat);
            repeat.setAttribute('aria-pressed', self.motionRepeat ? 'true' : 'false');
        });
        var length = el('span', { class: 'pgie-mlength', title: t('motionLength') }, [icon('clock'), el('span', { text: seconds(end) })]);

        repeat.setAttribute('aria-pressed', this.motionRepeat ? 'true' : 'false');

        // A tick where each moving layer starts.
        this.doc.layers.forEach(function (l) {
            var sp = M.motionSpans(l, self.motionEnd()), at = [sp.inStart, sp.loopStart, sp.outStart].filter(function (n) { return n !== null; })[0];

            if (at !== undefined) {
                ticks.appendChild(el('span', { style: 'left: ' + (100 * (from + at) / end) + '%' }));
            }
        });

        scrub.addEventListener('input', function () { self.seek(Number(scrub.value)); });

        this.motionEls = { play: playBtn, scrub: scrub, clock: clock.firstChild };

        return el('div', { class: 'pgie-mbar', role: 'group', 'aria-label': t('motionBar') }, [
            playBtn, clock, el('div', { class: 'pgie-mtrack' }, [scrub, ticks]), repeat, length
        ]);
    };

    // The bar under the stage, or first in the sheet on a phone. In another
    // tool the dock holds only what stageStripKey() / stageStripNode() give
    // (the scenes part's strip on a canvas), nothing without them.
    Editor.prototype.renderMotion = function () {
        var self = this, onPhone = !!(window.matchMedia && window.matchMedia(PHONE).matches);
        var anim = (this.tool === 'motion') && !onPhone, strip = (!anim && this.stageStripKey) ? this.stageStripKey(onPhone) : '';
        var wanted = anim || !!strip, had = !!this.stageBar;

        if (this.tool !== 'motion') {
            if (this.time !== null) {
                this.stopMotion(true);
            }
        }

        // Drawn again only when what it shows changed: a zoom redraws the
        // view, and a scrub in progress must keep its slider.
        var key = !anim ? strip : [this.motionEnd(), this.motionTotal(), this.motionStart(), this.playing, this.motionRepeat, JSON.stringify(this.doc.layers.map(function (l) { return l.anim || 0; }))].concat(Editor.motionDocks.map(function (d) { return d.key.call(self); })).join('|');

        if (this.stageBar && (key !== this.stageBarKey)) {
            this.stageBar.remove();
            this.stageBar = null;
        }

        if (wanted && !this.stageBar) {
            this.stageBar = el('div', { class: 'pgie-mdock' }, anim ? [this.motionBar()].concat(Editor.motionDocks.map(function (d) { return d.node.call(self); })) : [this.stageStripNode()]);
            // The dock sits on the stage: a press, a double click or a wheel
            // on it is its own, not the stage's (select, drag, zoom).
            ['pointerdown', 'dblclick', 'wheel'].forEach(function (type) {
                self.stageBar.addEventListener(type, function (e) { e.stopPropagation(); });
            });
            this.stageBarKey = key;
            this.stage.appendChild(this.stageBar);
        }

        // A sheet open over the stage's right (a phone held sideways, a
        // window 600-767 px wide) would hide the bar's end: it stops there.
        // A short bar leaves out the length, which the panel shows too.
        if (this.stageBar) {
            var cover = this.panelCover();

            this.stageBar.style.right = cover + 'px';
            this.stageBar.classList.toggle('pgie-mshort', (this.stage.clientWidth - cover) < 480);
            // From 1024 px the bar's buttons show their labels.
            this.stageBar.classList.toggle('pgie-mwide', (this.stage.clientWidth - cover) >= 1024);
        }

        // The bar takes the stage's bottom: a fitted picture moves up.
        var inset = this.stageBar ? this.stageBar.offsetHeight : 0;

        if ((inset !== (this.stageInset || 0)) || (had !== !!this.stageBar)) {
            this.stageInset = inset;

            if (this.fitMode) {
                this.fit();
                return;
            }
        }

        if (this.time !== null) {
            this.applyMotion();
        }
    };

    Editor.prototype.updateBar = function () {
        var e = this.motionEls, now = (this.time === null) ? 0 : this.time;

        if (!e) {
            return;
        }

        e.scrub.value = String(now);
        e.scrub.setAttribute('aria-valuetext', clockText(now));
        e.clock.textContent = clockText(now);

        Editor.motionDocks.forEach(function (d) { d.update.call(this); }, this);
    };

    Editor.prototype.togglePlay = function () {
        this.previewEnd = null;
        this.playDir = 1;

        if (this.playing) {
            this.pause();
        } else {
            this.play();
        }
    };

    Editor.prototype.play = function () {
        var self = this, end = this.motionTotal(), last = null, dir = (this.playDir < 0) ? -1 : 1;

        this.playDir = dir;

        if (dir > 0) {
            if ((this.time === null) || (this.time >= end)) {
                this.time = 0;
            }
        } else if ((this.time === null) || (this.time <= 0)) {
            this.time = end;
        }

        this.playing = true;
        this.render();

        var tick = function (now) {
            if (!self.playing || !self.dialog.open) {
                self.playing = false;
                return;
            }

            if (last !== null) {
                // playDir may flip while playing (J and L): the tick reads it
                // each frame, so a reverse press turns the preview around.
                self.time += (now - last) * ((self.playDir < 0) ? -1 : 1);
            }

            last = now;
            end = self.motionTotal();

            // A preview of one phase ends at rest (motionPreview()).
            if ((self.previewEnd !== null) && (self.time >= self.previewEnd)) {
                self.previewEnd = null;
                self.stopMotion();
                self.render();
                return;
            }

            if (self.time >= end) {
                if (self.motionRepeat) {
                    self.time = (end > 0) ? (self.time % end) : 0;
                } else {
                    self.time = end;
                    self.applyMotion();
                    self.pause();
                    return;
                }
            } else if (self.time <= 0) {
                if (self.motionRepeat) {
                    self.time = (end > 0) ? (((self.time % end) + end) % end) : 0;
                } else {
                    self.time = 0;
                    self.applyMotion();
                    self.pause();
                    return;
                }
            }

            self.applyMotion();
            self.updateBar();
            self.raf = window.requestAnimationFrame(tick);
        };

        this.raf = window.requestAnimationFrame(tick);
    };

    // J and L play backward and forward (K pauses): the video players'
    // transport keys. A press starts playback in that direction, or turns a
    // running preview around; dir is -1 or 1.
    Editor.prototype.shuttle = function (dir) {
        if (this.recording || !this.dialog.open) {
            return;
        }

        this.previewEnd = null;
        this.playDir = (dir < 0) ? -1 : 1;

        if (!this.playing) {
            this.play();
        }
    };

    Editor.prototype.pause = function () {
        this.previewEnd = null;
        this.playing = false;
        window.cancelAnimationFrame(this.raf);
        this.render();
    };

    Editor.prototype.seek = function (ms) {
        this.previewEnd = null;

        if (this.playing) {
            this.playing = false;
            window.cancelAnimationFrame(this.raf);

            if (this.motionEls) {
                this.motionEls.play.replaceWith(this.motionEls.play = button('pgie-mplay', t('motionPlay'), 'play', this.togglePlay.bind(this)));
                this.motionEls.play.setAttribute('aria-keyshortcuts', 'K J L');
            }
        }

        this.time = Math.max(0, Math.min(this.motionTotal(), ms));
        this.applyMotion();
        this.updateBar();
    };

    // Back to rest: every layer as it is edited.
    Editor.prototype.stopMotion = function (quiet) {
        this.playing = false;
        window.cancelAnimationFrame(this.raf);
        this.time = null;
        this.layersDirty = true;

        if (!quiet) {
            this.renderView();
        } else {
            this.renderLayers();
        }
    };

    // A changed phase plays once, from its start to its end (one cycle of a
    // loop), and every layer is then at rest again: the change shows without
    // leaving the layer at a moment before its entrance, where it is hidden.
    // Another change while it plays starts it again; Play, a scrub or Pause
    // end it.
    Editor.prototype.motionPreview = function (phase) {
        var l = this.motionLayers()[0];

        if (!l || (this.playing && (this.previewEnd === null))) {
            return;
        }

        var sp = M.motionSpans(l, this.motionEnd()), a = l.anim || {};
        var from = (phase === 'out') ? sp.outStart : ((phase === 'loop') ? sp.loopStart : sp.inStart);
        var to = (phase === 'out') ? sp.outEnd : ((phase === 'loop') ? Math.min(sp.loopEnd, sp.loopStart + (Number(a.loop && a.loop.ms) || 0)) : sp.inEnd);

        if ((from === null) || (from === undefined) || !(to > from)) {
            return;
        }

        window.cancelAnimationFrame(this.raf);
        this.playing = false;
        this.time = this.motionStart() + from;
        this.previewEnd = this.motionStart() + to;
        this.play();
    };

    // ---- the stage at the playhead ----

    Editor.prototype.applyMotion = function () {
        var self = this, end = this.motionEnd(), groups = this.layerGroups || {};

        this.doc.layers.forEach(function (l) {
            var g = groups[l.id];

            if (g) {
                // Its groups' keys over its own (M.groupMotionAt()).
                self.motionGroup(g, l, M.groupMotionAt(self.doc.layers, l, self.motionNow(), end));
            }
        });

        this.motionBase(end);
    };

    Editor.prototype.motionGroup = function (g, l, st) {
        var cx = (Number(l.x) || 0) + (Number(l.w) || 0) / 2, cy = (Number(l.y) || 0) + (Number(l.h) || 0) / 2;
        var moved = st.x || st.y || st.rot || (st.scale !== 1);
        var cut = ((st.chars !== null) ? 'c' + st.chars : '') + ((st.draw < 1) ? 'd' : '');

        if (moved) {
            g.setAttribute('transform', 'translate(' + (cx + st.x) + ' ' + (cy + st.y) + ') rotate(' + st.rot + ') scale(' + st.scale + ') translate(' + (-cx) + ' ' + (-cy) + ')');
        } else {
            g.removeAttribute('transform');
        }

        if (st.opacity < 1) {
            g.setAttribute('opacity', String(Math.max(0, st.opacity)));
        } else {
            g.removeAttribute('opacity');
        }

        this.motionClip(g, l, st.clip);

        // A typed text or a drawn stroke: the node again, cut.
        if ((g.pgCut || '') !== cut) {
            var copy = (st.chars !== null) ? Object.assign({}, l, { text: Array.from(String(l.text || '')).slice(0, st.chars).join('') }) : l;
            var n = this.layerNode(M.groupLook(copy));

            g.textContent = '';

            if (n) {
                g.appendChild(n);
            }

            g.pgCut = cut;
        }

        if (st.draw < 1) {
            Array.prototype.forEach.call(g.querySelectorAll('path, line, polyline, polygon, rect, ellipse, circle'), function (s) {
                // The eraser's mask (pg_image_editor_draw.js) is not drawn on.
                if (s.closest('mask')) {
                    return;
                }

                s.setAttribute('pathLength', '1');
                s.setAttribute('stroke-dasharray', '1 1');
                s.setAttribute('stroke-dashoffset', String(1 - st.draw));
                s.setAttribute('fill-opacity', String(st.draw));
            });
        }
    };

    // A wipe: the layer's box cut from one side.
    Editor.prototype.motionClip = function (g, l, clip) {
        var svg = this.layersSvg, id = this.fxId + '-m-' + l.id, cp = svg.querySelector('[id="' + id + '"]');

        if (!clip) {
            g.removeAttribute('clip-path');
            return;
        }

        if (!cp) {
            var defs = svg.querySelector('defs') || svg.insertBefore(document.createElementNS(SVGNS, 'defs'), svg.firstChild);

            cp = document.createElementNS(SVGNS, 'clipPath');
            cp.setAttribute('id', id);
            cp.appendChild(document.createElementNS(SVGNS, 'rect'));
            defs.appendChild(cp);
        }

        // A turned layer's box is wider than its own: the cut covers its corners.
        var b = M.bounds([l]), r = cp.firstChild, f = clip.f;
        var x = b.x, y = b.y, w = b.w, h = b.h;

        if (clip.side === 'left') {
            w = b.w * f;
        } else if (clip.side === 'right') {
            x = b.x + b.w * (1 - f);
            w = b.w * f;
        } else if (clip.side === 'top') {
            h = b.h * f;
        } else {
            y = b.y + b.h * (1 - f);
            h = b.h * f;
        }

        r.setAttribute('x', x);
        r.setAttribute('y', y);
        r.setAttribute('width', Math.max(0, w));
        r.setAttribute('height', Math.max(0, h));
        g.setAttribute('clip-path', 'url(#' + id + ')');
    };

    // The picture's slow zoom or pan over the whole animation.
    Editor.prototype.motionBase = function (end) {
        var base = M.docMotion(this.doc).base;

        if (!this.img || (base === 'none')) {
            return;
        }

        var st = M.baseAt(base, this.motionNow(), end), vr = this.viewRect(), k = this.view.k;
        var cx = vr.x + vr.w / 2, cy = vr.y + vr.h / 2;
        var move = M.mul(M.mul(M.translate(cx + st.x * vr.w, cy + st.y * vr.h), M.scale(st.scale)), M.translate(-cx, -cy));
        var m = M.mul(M.mul(M.scale(k), M.translate(-vr.x, -vr.y)), M.mul(move, M.placedMatrix(this.doc)));

        this.img.style.transform = 'matrix(' + m.map(function (n) { return Math.round(n * 1e6) / 1e6; }).join(', ') + ')';
    };

    // ---- keys and pointers ----

    // The timeline's keys in the Animate tool, the video players' transport:
    // K plays and pauses, J and L play backward and forward; Left and Right
    // step the playhead a frame (Shift: a second), Home and End go to the
    // ends (M.timelineKey()), which pauses as a scrub does; I and O trim the
    // selected clip's start and end to the playhead; S splits a clip there
    // (the clip part's clipSplitHere()). In this tool J, K, L, I, O and S are
    // the timeline's, not the Line, Image, Ellipse or Sticker tool letters
    // (the access part lets them through). Up and Down still nudge the
    // selection; Space keeps moving the view. A recording keeps its own clock.
    Editor.prototype.motionKey = function (e, mod, k) {
        var at, low = (typeof k === 'string') ? k.toLowerCase() : '';

        if ((this.tool !== 'motion') || mod || e.altKey || this.recording) {
            return false;
        }

        if (low === 'k') {
            if (!e.repeat) {
                this.togglePlay();
            }

            return true;
        }

        if ((low === 'j') || (low === 'l')) {
            if (!e.repeat && !e.shiftKey) {
                this.shuttle((low === 'j') ? -1 : 1);
            }

            return true;
        }

        if ((low === 'i') || (low === 'o')) {
            if (!e.repeat && !e.shiftKey && this.clipMark) {
                this.clipMark((low === 'i') ? 'start' : 'end');
            }

            return true;
        }

        if (low === 's') {
            if (!e.repeat && !e.shiftKey && this.clipSplitHere) {
                this.clipSplitHere();
            }

            return true;
        }

        at = M.timelineKey(this.time, k, e.shiftKey, this.motionTotal());

        if (at === null) {
            return false;
        }

        this.seek(at);

        return true;
    };

    Editor.prototype.motionEscape = function () {
        if (this.playing) {
            this.pause();
            return true;
        }

        return false;
    };

    // A press on the stage: on a layer where it shows at the playhead it
    // selects the layer (Shift adds or removes it) and the playhead stays,
    // so the panel shows its motion at that moment; only a drag that moves
    // it edits at rest (moveDrag()). A handle or another spot edits at rest.
    Editor.prototype.motionDown = function (e) {
        var h = e.target && e.target.getAttribute && e.target.getAttribute('data-h'), p, hit;

        if ((this.time !== null) && !h && this.keyHit) {
            p = this.toDoc(e.clientX, e.clientY);
            hit = this.keyHit(p, 0, e.pointerType);

            if (hit) {
                if (this.playing) {
                    this.pause();
                }

                e.preventDefault();

                if (e.shiftKey) {
                    this.select((this.sel.indexOf(hit.id) >= 0) ? this.sel.filter(function (id) { return id !== hit.id; }) : this.sel.concat([hit.id]));
                    return;
                }

                if (this.sel.indexOf(hit.id) < 0) {
                    this.select([hit.id]);
                }

                this.drag = {
                    kind: 'move', at: p, click: this.pressClick(e), hold: [e.clientX, e.clientY],
                    start: this.selected().filter(function (l) { return !l.locked && !(Editor.layerTypes[l.type] || {}).fixed; }).map(M.clone)
                };

                try {
                    this.stage.setPointerCapture(e.pointerId);
                } catch (err) {
                    // The pointer is already gone.
                }

                return;
            }
        }

        if (this.time !== null) {
            this.stopMotion();
        }

        return this.startDrag(e);
    };

    // A move held at the playhead (motionDown()) drops it to rest once the
    // pointer leaves the press: the layer then moves at rest, as before.
    var moveDrag = Editor.prototype.moveDrag;

    Editor.prototype.moveDrag = function (e) {
        var d = this.drag;

        if (d && d.hold) {
            if (Math.hypot(e.clientX - d.hold[0], e.clientY - d.hold[1]) <= HOLD_PX) {
                return;
            }

            d.hold = null;

            if (this.time !== null) {
                this.stopMotion(true);
            }
        }

        return moveDrag.call(this, e);
    };

    Editor.inits.push(function () {
        this.time = null;
        this.playing = false;
        this.playDir = 1;
        this.previewEnd = null;
        this.raf = 0;
        this.motionTab = 'in';
        this.motionRepeat = true;
        this.motionEls = null;
        this.stageBar = null;
        this.stageBarKey = '';
        this.stageInset = 0;
        this.motionPop = null;
    });

    Editor.panels.motion = Editor.prototype.motionPanel;
    Editor.headers.motion = Editor.prototype.motionHeader;
    Editor.hints.motion = 'hintMotion';
    Editor.pointers.motion = { down: Editor.prototype.motionDown, move: Editor.prototype.moveDrag, up: Editor.prototype.endDrag, double: Editor.prototype.editLayer };
    // Ctrl or Cmd: Animate's own select press, past keyframes and Record.
    Editor.selectPresses.motion = Editor.pointers.motion;
    Editor.selectTools.push('motion');
    Editor.keys.unshift(Editor.prototype.motionKey);
    Editor.escapes.unshift(Editor.prototype.motionEscape);
    Editor.views.push(Editor.prototype.renderMotion);
    Editor.views.push(Editor.prototype.renderMotionPop);
}(window.PgImageEditor.parts));
