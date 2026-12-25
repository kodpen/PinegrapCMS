/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: the Fill part of a shape's panel. Four tiles that draw
 * their own fill (No fill, Color, Tint, Gradient) and, for a gradient, the
 * gradient bar, the way row (Linear or Radial, the angle or the centre,
 * Reverse) and the chosen stop's colour and opacity. Draw's and Select's
 * "Shape fill" use it; a radial fill's centre is a point on the shape too.
 *
 * A part of window.PgImageEditor, bundled after pg_image_editor_draw.js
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

    var Editor = X.Editor, M = X.M, t = X.t, el = X.el;

    X.icons.gradLinear = 'M5 19L19 5M12 5h7v7';
    X.icons.gradRadial = 'M3.5 12a8.5 8.5 0 1 0 17 0a8.5 8.5 0 1 0-17 0zM8.8 12a3.2 3.2 0 1 0 6.4 0a3.2 3.2 0 1 0-6.4 0z';
    X.icons.gradReverse = 'M7 8h12l-3-3M17 16H5l3 3';
    X.icons.shuffle = 'M3 7h3c5.5 0 5.5 10 11 10h4M18 14l3 3-3 3M3 17h3c1.6 0 2.8-.9 3.8-2.1M13.2 9.1C14.2 7.9 15.4 7 17 7h4M18 4l3 3-3 3';

    // A knob dragged this far (px) above or below the bar goes when let go.
    var OFF_PX = 24;

    var SVGNS = X.SVGNS, blobIds = 0;

    // A number cut to four decimals, as the model keeps a stop's place.
    function place(v) {
        return Math.round(M.clamp(v, 0, 1) * 10000) / 10000;
    }

    // The Fill part: label is the head ("Shape fill"), shown the layer (or
    // what the tool draws next) with fill, grad and color, set(field, value,
    // live) the panel's setter: 'fill' takes the kind, 'grad' a gradient
    // (blobs too); live keeps the panel while a knob, a letter or a colour
    // moves. opts for a ground or a text's background: kinds ([value, word]
    // of the tiles, else a shape's four) and solid (the colour's part when
    // Color is chosen). Answers the part and, for a gradient, the chosen
    // stop's colour and the ready gradients; for blobs, their colours and
    // softness.
    Editor.prototype.fillPart = function (label, shown, set, opts) {
        var self = this, kind = shown.fill || 'none', color = shown.color || '#000000';
        var grad = (kind === 'gradient') ? (M.gradNorm(shown.grad) || M.clone(M.GRAD_DEFAULT)) : null;
        var blobs = (kind === 'blobs') ? (M.blobsNorm(shown.grad) || M.clone(M.BLOBS_DEFAULT)) : null;
        var kinds = (opts && opts.kinds) || [['none', t('fillNone')], ['solid', t('fillSolid')], ['soft', t('fillSoft')], ['gradient', t('fillGradient')]];
        var tiles, chosen = kinds.filter(function (k) { return k[0] === kind; })[0] || kinds[0], controls, parts;
        var looks = {
            gradient: 'background: ' + M.gradCss(grad || M.gradNorm(shown.grad) || M.GRAD_DEFAULT, false, 8),
            blobs: 'background: ' + M.blobsCss({ w: 26, h: 20 }, blobs || M.blobsNorm(shown.grad) || M.BLOBS_DEFAULT),
            clear: null
        };

        tiles = kinds.map(function (k) {
            var on = (k[0] === kind), look = (k[0] in looks) ? looks[k[0]] : 'color: ' + color;

            return el('button', { type: 'button', class: 'pgie-ratio' + (on ? ' on' : ''), 'aria-pressed': on ? 'true' : 'false', 'data-fill': k[0],
                onclick: function () { if (!on) { set('fill', k[0], false); } } }, [
                el('span', { class: 'pgie-ratio-shape' }, [el('i', { class: 'pgie-fk pgie-fk-' + k[0] + ((k[0] === 'clear') ? ' pgie-checker' : ''), style: look })]),
                el('span', { text: k[1] })
            ]);
        });

        controls = [X.ratioTiles(label, tiles)];
        controls[0].classList.add('pgie-kinds4');

        if (blobs) {
            parts = [X.part(label, controls, chosen[1])].concat(this.blobsParts(blobs, function (next, live) { set('grad', next, live); }));
        } else if (!grad) {
            parts = [X.part(label, controls, chosen[1])];

            if ((kind === 'solid') && opts && opts.solid) {
                parts.push(opts.solid());
            }
        } else {
            this.fillStop = M.clamp(this.fillStop || 0, 0, grad.stops.length - 1);

            var setGrad = function (next, live) {
                grad = next;
                set('grad', next, live);
            };

            controls.push(this.gradBar(grad, setGrad), this.gradWay(grad, setGrad));
            parts = [X.part(label, controls, chosen[1]), this.gradStopColor(grad, setGrad), this.gradReady(grad, setGrad)];
        }

        parts[0].classList.add('pgie-fill');

        return parts;
    };

    // "Ready gradients": six from the site's colours (when it has any),
    // six fixed; a press fills the bar, whose stops can then be changed.
    Editor.prototype.gradReady = function (grad, setGrad) {
        var self = this, site = M.gradFromSite(X.siteColorList ? X.siteColorList() : []);
        var swatch = function (g) {
            var on = M.gradSame(g, grad);

            return el('button', { type: 'button', class: 'pgie-grad' + (on ? ' on' : ''), style: 'background: ' + M.gradCss(g), 'aria-pressed': on ? 'true' : 'false',
                'aria-label': t('readyGradient'), title: t('readyGradient'), onclick: function () {
                    self.fillStop = 0;
                    setGrad(M.clone(M.gradNorm(g)), false);
                } });
        };
        var grid = el('div', { class: 'pgie-grads', role: 'group', 'aria-label': t('readyGradients') }, site.concat(M.GRAD_READY).map(swatch));

        return X.part(t('readyGradients'), [X.arrowKeys(grid)], site.length ? el('span', { class: 'pgie-aside', text: t('readyFirstRow') }) : null);
    };

    // Blobs' parts: their colours (a dot each, the chosen one's colour
    // control under them, a dot to add one and one to take the chosen one
    // out, three to five), then Softness and Shuffle.
    Editor.prototype.blobsParts = function (blobs, setBlobs) {
        var self = this, i = M.clamp(this.blobStop || 0, 0, blobs.colors.length - 1), moved = false;
        var with_ = function (patch) { return Object.assign({}, blobs, patch); };
        var dots = blobs.colors.map(function (c, j) {
            return el('button', { type: 'button', class: 'pgie-dot' + ((j === i) ? ' on' : ''), style: 'background: ' + c, 'aria-pressed': (j === i) ? 'true' : 'false',
                'aria-label': c, title: c, onclick: function () {
                    self.blobStop = j;
                    self.render();
                } });
        });
        var colorPart, soft, scrubbed = false;

        if (blobs.colors.length < M.BLOBS_MAX) {
            dots.push(el('button', { type: 'button', class: 'pgie-dot pgie-plus', 'aria-label': t('addColor'), title: t('addColor'), onclick: function () {
                self.blobStop = blobs.colors.length;
                setBlobs(with_({ colors: blobs.colors.concat([blobs.colors[i]]) }), false);
            } }, [X.icon('plus')]));
        }

        if (blobs.colors.length > M.BLOBS_MIN) {
            dots.push(el('button', { type: 'button', class: 'pgie-dot pgie-plus', 'aria-label': t('removeColor'), title: t('removeColor'), onclick: function () {
                self.blobStop = Math.max(0, i - 1);
                setBlobs(with_({ colors: blobs.colors.filter(function (c, j) { return j !== i; }) }), false);
            } }, [X.icon('minus')]));
        }

        colorPart = X.swatches(t('blobColors'), blobs.colors[i], function (c, live) {
            var next = with_({ colors: blobs.colors.map(function (o, j) { return (j === i) ? c : o; }) });

            if (live) {
                moved = true;
                setBlobs(next, true);
                return;
            }

            self.history.key = null;

            if (moved) {
                moved = false;
                self.render();
                return;
            }

            setBlobs(next, false);
        });

        // The head says how many colours it takes; the dots come first.
        colorPart.firstChild.replaceChild(el('span', { class: 'pgie-aside', text: t('blobsCount') }), colorPart.firstChild.lastChild);
        colorPart.insertBefore(el('div', { class: 'pgie-colors' }, [X.arrowKeys(el('div', { class: 'pgie-colors-row', role: 'group', 'aria-label': t('blobColors') }, dots))]), colorPart.firstChild.nextSibling);

        soft = X.slideRow({ label: t('softness'), min: 0, max: 100, value: blobs.soft, unit: '%',
            input: function (n) {
                scrubbed = true;
                setBlobs(with_({ soft: n }), true);
            },
            change: function () {
                if (scrubbed) {
                    scrubbed = false;
                    self.history.key = null;
                }
            } });

        return [colorPart, X.part(null, [soft, el('button', { type: 'button', class: 'pgie-rowbtn', onclick: function () {
            setBlobs(with_({ seed: M.blobsShuffle(blobs.seed) }), false);
        } }, [el('span', { text: t('shuffle') }), X.icon('shuffle')])])];
    };

    // The gradient bar: the stops painted left to right whatever the angle,
    // a knob (a slider for the keys) per stop. A press on the bar adds a stop
    // in the colour painted there (five at most); a drag moves one; dragged
    // more than OFF_PX off the bar it goes (two always stay). One drag is
    // one undo step.
    Editor.prototype.gradBar = function (grad, setGrad) {
        // drag is set before a pressed knob takes the focus, so its focus
        // event leaves the panel standing.
        var self = this, stops = grad.stops, sel = this.fillStop, drag = null;
        var track = el('div', { class: 'pgie-gbar-track' });
        var ghost = el('i', { class: 'pgie-gstop-new', 'aria-hidden': 'true', hidden: true });
        var bar = el('div', { class: 'pgie-gbar' + ((stops.length >= M.GRAD_MAX) ? ' is-full' : ''), role: 'group', 'aria-label': t('gradStops') }, [track, ghost]);
        var knobs = [];
        var paint = function (list) {
            track.style.background = M.gradCss({ kind: 'linear', stops: list }, true, 8);
        };
        var commit = function (list, index) {
            self.fillStop = index;
            self.fillFocus = true;
            setGrad(Object.assign({}, grad, { stops: list }), false);
        };
        var at = function (e) {
            var r = bar.getBoundingClientRect();

            return M.gradBarAt(e.clientX - r.left, r.width);
        };

        paint(stops);

        stops.forEach(function (s, i) {
            var on = (i === sel);
            var knob = el('button', { type: 'button', role: 'slider', class: 'pgie-gstop' + (on ? ' on' : ''), style: '--at:' + s.at + ';--c:' + s.color,
                'aria-label': t('gradStop') + ' ' + (i + 1), 'aria-valuemin': '0', 'aria-valuemax': '100', 'aria-valuenow': String(Math.round(s.at * 100)),
                'aria-valuetext': Math.round(s.at * 100) + ' %, ' + s.color + ((s.alpha === undefined) ? '' : ', ' + t('drawOpacity') + ' ' + Math.round(s.alpha * 100) + ' %') });

            // Tab walks the knobs; the one focused is the chosen stop, whose
            // colour the part under the bar shows.
            knob.addEventListener('focus', function () {
                if (!drag && (i !== self.fillStop)) {
                    self.fillStop = i;
                    self.fillFocus = true;
                    self.render();
                }
            });

            knob.addEventListener('pointerdown', function (e) {
                if (e.button > 0) {
                    return;
                }

                e.preventDefault();
                e.stopPropagation();
                drag = { id: e.pointerId, i: i, stop: M.clone(s), moved: false, off: false };
                knob.focus();
                knobs.forEach(function (k, j) { k.classList.toggle('on', j === i); });
                bar.classList.add('is-dragging');

                try {
                    knob.setPointerCapture(e.pointerId);
                } catch (err) {
                    // The pointer is already gone.
                }
            });
            knob.addEventListener('pointermove', function (e) {
                if (!drag || (e.pointerId !== drag.id)) {
                    return;
                }

                var r = bar.getBoundingClientRect(), y = e.clientY;
                var off = (stops.length > 2) && ((y < r.top - OFF_PX) || (y > r.bottom + OFF_PX));
                var list = stops.filter(function (o, j) { return j !== i; });

                drag.stop.at = at(e);
                drag.off = off;
                drag.moved = true;
                knob.style.setProperty('--at', drag.stop.at);
                knob.classList.toggle('is-off', off);

                if (!off) {
                    list.push(drag.stop);
                }

                list = M.gradStops(list);
                paint(list);
                setGrad(Object.assign({}, grad, { stops: list }), true);
            });

            var end = function (e) {
                if (!drag || (e.pointerId !== drag.id)) {
                    return;
                }

                var d = drag, list = stops.filter(function (o, j) { return j !== i; }), index = 0;

                drag = null;
                bar.classList.remove('is-dragging');

                if (!d.moved) {
                    // A press without a move chooses the stop.
                    self.fillStop = i;
                    self.fillFocus = true;
                    self.render();
                    return;
                }

                if (!d.off) {
                    list.push(d.stop);
                }

                list = M.gradStops(list);

                if (!d.off) {
                    index = list.indexOf(list.filter(function (o) { return (o.at === place(d.stop.at)) && (o.color === d.stop.color) && (o.alpha === d.stop.alpha); })[0]);
                }

                // The drag's live changes are its one undo step.
                setGrad(Object.assign({}, grad, { stops: list }), true);
                self.history.key = null;
                self.fillStop = Math.max(0, index);
                self.fillFocus = true;
                self.render();
            };

            knob.addEventListener('pointerup', end);
            knob.addEventListener('pointercancel', end);

            // Arrows move the stop 1 %, with Shift 10 %; Home and End to the
            // ends; Delete or Backspace removes it while three or more stay.
            knob.addEventListener('keydown', function (e) {
                var step = e.shiftKey ? 0.1 : 0.01, dir = { ArrowLeft: -1, ArrowDown: -1, ArrowRight: 1, ArrowUp: 1 }[e.key], to = null;
                var list = stops.filter(function (o, j) { return j !== i; }), moved;

                if (e.ctrlKey || e.metaKey || e.altKey) {
                    return;
                }

                if (dir) {
                    to = place(s.at + dir * step);
                } else if ((e.key === 'Home') || (e.key === 'End')) {
                    to = (e.key === 'Home') ? 0 : 1;
                } else if ((e.key === 'Delete') || (e.key === 'Backspace')) {
                    e.preventDefault();
                    e.stopPropagation();

                    if (stops.length > 2) {
                        commit(list, Math.min(i, list.length - 1));
                    }

                    return;
                } else {
                    return;
                }

                e.preventDefault();
                e.stopPropagation();
                moved = Object.assign({}, s, { at: to });
                list.push(moved);
                list = M.gradStops(list);
                commit(list, list.indexOf(list.filter(function (o) { return (o.at === to) && (o.color === s.color) && (o.alpha === s.alpha); })[0]));
            });

            knobs.push(knob);
            bar.appendChild(knob);
        });

        // A press on the bar adds a stop there; the ghost knob shows where.
        track.addEventListener('pointerdown', function (e) {
            var added;

            if ((e.button > 0) || (stops.length >= M.GRAD_MAX)) {
                return;
            }

            e.preventDefault();
            added = M.gradAdd(stops, at(e));

            if (added) {
                commit(added.stops, added.index);
            }
        });
        track.addEventListener('pointermove', function (e) {
            if (drag || (stops.length >= M.GRAD_MAX) || (e.pointerType === 'touch')) {
                return;
            }

            var r = bar.getBoundingClientRect();

            ghost.hidden = false;
            ghost.style.left = (14 + (r.width - 28) * at(e)) + 'px';
        });
        track.addEventListener('pointerleave', function () {
            ghost.hidden = true;
        });

        // After a change the panel is drawn again: the chosen knob keeps the
        // keyboard's focus.
        if (this.fillFocus) {
            this.fillFocus = false;
            window.setTimeout(function () {
                if (knobs[sel] && document.body.contains(knobs[sel])) {
                    knobs[sel].focus();
                }
            }, 0);
        }

        return bar;
    };

    // The way row: Linear or Radial, the angle or for Radial the centre in
    // parts of the box (a letter dragged is one undo step) and Reverse.
    Editor.prototype.gradWay = function (grad, setGrad) {
        var self = this, scrubbed = false;
        var kinds = X.iconRow(t('gradKind'), [
            { icon: 'gradLinear', label: t('gradLinear'), on: grad.kind === 'linear', onClick: function () { if (grad.kind !== 'linear') { setGrad(M.gradNorm(Object.assign({}, grad, { kind: 'linear' })), false); } } },
            { icon: 'gradRadial', label: t('gradRadial'), on: grad.kind === 'radial', onClick: function () { if (grad.kind !== 'radial') { setGrad(Object.assign({}, grad, { kind: 'radial' }), false); } } }
        ]);
        var field = function (o, of) {
            return X.numField(Object.assign({
                live: function (v) {
                    scrubbed = true;
                    setGrad(Object.assign({}, grad, of(v)), true);
                },
                change: function (v) {
                    if (scrubbed) {
                        scrubbed = false;
                        self.history.key = null;
                        self.render();
                        return;
                    }

                    setGrad(Object.assign({}, grad, of(v)), false);
                }
            }, o));
        };
        var side = function (letter, key) {
            return field({ value: Math.round(((grad[key] === undefined) ? 0.5 : grad[key]) * 100), label: t('anchorCenter') + ' ' + letter, letter: letter, unit: '%', min: 0, max: 100 }, function (v) {
                var next = {};

                next[key] = v / 100;

                return next;
            });
        };
        var fields;
        var reverse = X.iconRow(t('gradReverse'), [{ icon: 'gradReverse', label: t('gradReverse'), onClick: function () {
            self.fillStop = grad.stops.length - 1 - (self.fillStop || 0);
            setGrad(M.gradReverse(grad), false);
        } }]);

        if (grad.kind === 'radial') {
            fields = [side('X', 'cx'), side('Y', 'cy')];
        } else {
            fields = [field({ value: grad.angle, label: t('gradAngle'), letter: t('gradAngle'), unit: '°', min: 0, max: 359 }, function (v) { return { angle: v }; })];
            fields[0].classList.add('pgie-num-word');
        }

        return el('div', { class: 'pgie-gway' }, [kinds].concat(fields, [reverse]));
    };

    // The chosen stop's colour, the core's colour control, and its opacity
    // under it: a colour input's drag is one undo step, its closing change
    // adds none; the slider's drag is one too.
    Editor.prototype.gradStopColor = function (grad, setGrad) {
        var self = this, i = this.fillStop, moved = false, scrubbed = false, shown;
        var restop = function (patch) {
            grad = M.gradNorm(Object.assign({}, grad, { stops: grad.stops.map(function (s, j) { return (j === i) ? Object.assign({}, s, patch) : s; }) }));

            return grad;
        };

        shown = X.swatches(t('stopColor'), grad.stops[i].color, function (c, live) {
            if (live) {
                moved = true;
                setGrad(restop({ color: c }), true);
                return;
            }

            self.history.key = null;

            if (moved) {
                moved = false;
                self.render();
                return;
            }

            setGrad(restop({ color: c }), false);
        });

        shown.appendChild(X.slideRow({ label: t('drawOpacity'), min: 0, max: 100, value: Math.round(100 * ((grad.stops[i].alpha === undefined) ? 1 : grad.stops[i].alpha)), unit: '%', zero: 100,
            input: function (v) {
                scrubbed = true;
                setGrad(restop({ alpha: v / 100 }), true);
            },
            change: function () {
                if (scrubbed) {
                    scrubbed = false;
                    self.history.key = null;
                    self.render();
                }
            } }));

        return shown;
    };

    // ---- a radial fill's centre on the shape ----

    // The point on a selected shape that is the centre of its radial fill,
    // a handle beside the shape's own ones. Left out on a shape shown under
    // CENTRE_PX a side, where it would take every press that moves it.
    var CENTRE_PX = 48;

    M.CLOSED_KINDS.concat(['path']).forEach(function (kind) {
        var type = Editor.layerTypes[kind], handles, drag;

        if (!type) {
            return;
        }

        handles = type.handles;
        drag = type.drag;

        type.handles = function (l) {
            var k = this.view.k, at = (Math.min(l.w, l.h) * k >= CENTRE_PX) ? M.gradPoint(l) : null;

            return (handles ? handles.call(this, l) : []).concat(at ? [{ h: 'gradc', x: at.x, y: at.y, title: t('anchorCenter') }] : []);
        };

        type.drag = function (start, h, x, y, e) {
            if (h === 'gradc') {
                return { grad: M.gradPointDrag(start, x, y, 5 / this.view.k) };
            }

            return drag ? drag.call(this, start, h, x, y, e) : {};
        };
    });

    // ---- a ground: a blank canvas's background, a scene's ----

    // Ground a ({ width, height, background, grad }) painted on g in board
    // units: its colour, its gradient (M.gradLine() over the board, the
    // colour under a see-through one) or its blobs (M.gradBlobs(): the
    // base, then each circle as a radial gradient, one over the other).
    // Transparent paints nothing.
    Editor.prototype.paintGroundOn = function (g, a) {
        var grad = M.groundGrad(a), box = { w: a.width, h: a.height }, b;

        if (grad && (grad.kind === 'blobs')) {
            b = M.gradBlobs(box, grad);
            g.fillStyle = b.base;
            g.fillRect(0, 0, box.w, box.h);
            b.circles.forEach(function (o) {
                var paint = g.createRadialGradient(o.x, o.y, 0, o.x, o.y, o.r);

                paint.addColorStop(0, M.hexAlpha(o.color, 1));
                paint.addColorStop(b.hold, M.hexAlpha(o.color, 1));
                paint.addColorStop(1, M.hexAlpha(o.color, 0));
                g.fillStyle = paint;
                g.fillRect(0, 0, box.w, box.h);
            });
        } else if (grad) {
            if (a.background && (a.background !== 'transparent') && M.gradSeeThrough(grad)) {
                g.fillStyle = a.background;
                g.fillRect(0, 0, box.w, box.h);
            }

            g.fillStyle = X.gradPaint(g, box, grad);
            g.fillRect(0, 0, box.w, box.h);
        } else if (a.background && (a.background !== 'transparent')) {
            g.fillStyle = a.background;
            g.fillRect(0, 0, box.w, box.h);
        }
    };

    // The same ground as SVG (a scene's thumbnail, the SVG file): a group of
    // its paint servers and rectangles, or null for transparent.
    X.groundSvg = function (a) {
        var grad = M.groundGrad(a), box = { w: a.width, h: a.height }, g = document.createElementNS(SVGNS, 'g'), b;
        var rect = function (fill) {
            var r = document.createElementNS(SVGNS, 'rect');

            r.setAttribute('width', String(box.w));
            r.setAttribute('height', String(box.h));
            r.setAttribute('fill', fill);
            g.appendChild(r);
        };
        var server = function (n) {
            g.appendChild(n);
            rect('url(#' + n.getAttribute('id') + ')');
        };

        if (grad && (grad.kind === 'blobs')) {
            b = M.gradBlobs(box, grad);
            rect(b.base);
            b.circles.forEach(function (o) {
                var n = document.createElementNS(SVGNS, 'radialGradient');

                n.setAttribute('id', 'pgie-gb-' + (++blobIds));
                n.setAttribute('gradientUnits', 'userSpaceOnUse');
                [['cx', o.x], ['cy', o.y], ['r', o.r]].forEach(function (p) { n.setAttribute(p[0], String(p[1])); });
                [[0, 1], [b.hold, 1], [1, 0]].forEach(function (p) {
                    var stop = document.createElementNS(SVGNS, 'stop');

                    stop.setAttribute('offset', String(p[0]));
                    stop.setAttribute('stop-color', o.color);
                    stop.setAttribute('stop-opacity', String(p[1]));
                    n.appendChild(stop);
                });
                server(n);
            });
        } else if (grad) {
            if (a.background && (a.background !== 'transparent') && M.gradSeeThrough(grad)) {
                rect(a.background);
            }

            server(X.gradNode(box, grad));
        } else if (a.background && (a.background !== 'transparent')) {
            rect(a.background);
        } else {
            return null;
        }

        return g;
    };
}(window.PgImageEditor.parts));
