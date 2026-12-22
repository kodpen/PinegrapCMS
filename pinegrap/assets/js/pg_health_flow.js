/**
 * Pinegrap - Enterprise Website Platform
 *
 * The System Status gauge's flow (served as pg_health_flow.min.js, loaded by
 * pg_health_gauge_flow_script() in includes/fn/health_gauge.php). The gauge
 * is written by PHP as SVG and stays complete without this script; with it
 * the bar reads as a slit cut in the card, a sheet of lit data drifting
 * under it and its light leaking out round the slit.
 *
 *   • Four canvases go into the dial, under the SVG that holds the hairline:
 *     the squares, and three smaller copies the stylesheet blurs (halo, glow
 *     and bloom, the same three blurs the SVG layers they replace carry).
 *   • The data is one sheet of squares on the gauge's own grid, drifting up
 *     and to the right. Runs of neighbouring squares are lit together, each
 *     one shimmers, and now and then one flares towards white.
 *   • The pace follows the score: 1.0 unit a second at 10, 4.0 at 50 and 9.0
 *     at 100.
 *   • While a security check is failing (data-pg-health-alert on the dial) a
 *     few squares flare red in spells, whatever the score.
 *
 * Colours and strengths are the stylesheet's (--pg-health-s1..s4 and
 * --pg-health-flow-*, backend_health_flow.src.css), so the theme and the
 * score's palette reach the flow without a word here. A dial off screen or
 * under an open window is not drawn, reduced motion gets one still frame, and
 * a browser that cannot draw it keeps the SVG.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    "use strict";

    // A card drawn again brings its loader with it: a second run of this
    // file only looks for dials it has not met.
    if (window.PgHealthFlow) {
        window.PgHealthFlow.mount();
        return;
    }

    var TAU = Math.PI * 2;

    // The dial's drawing space, as pg_health_gauge() writes it: the viewBox,
    // the half ring of radius 52 about (70,70), ten units wide, and the grid
    // its squares sit on.
    var X0 = 8;
    var Y0 = 8;
    var W = 124;
    var H = 72;
    var CX = 70;
    var CY = 70;
    var STEP = 2.6;
    var SIZE = 2.05;
    var HALF = SIZE / 2;
    var RX = 0.45;

    // The sheet drifts up and to the right.
    var DRIFT_X = Math.cos(-0.42);
    var DRIFT_Y = Math.sin(-0.42);

    // About thirty frames a second for the squares, half that for the light
    // round them, which is blurred and cannot show the difference.
    var FRAME_MS = 32;

    // ── Repeatable noise: the same square always carries the same data ──

    function h1(n) {
        n = Math.imul(n ^ 0x9e3779b9, 0x85ebca6b);
        n ^= n >>> 13;
        n = Math.imul(n, 0xc2b2ae35);
        n ^= n >>> 16;
        return (n >>> 0) / 4294967296;
    }

    function h2(a, b) {
        return h1(Math.imul(a, 73856093) ^ Math.imul(b, 19349663));
    }

    function h3(a, b, c) {
        return h1(Math.imul(a, 73856093) ^ Math.imul(b, 19349663) ^ Math.imul(c, 83492791));
    }

    // Value noise along one row of the sheet.
    function vnoise(x, seed) {
        var i = Math.floor(x);
        var f = x - i;
        var u = f * f * (3 - 2 * f);
        return h2(i, seed) * (1 - u) + h2(i + 1, seed) * u;
    }

    function smooth(a, b, x) {
        var t = Math.max(0, Math.min(1, (x - a) / (b - a)));
        return t * t * (3 - 2 * t);
    }

    // The flow's pace for a score, in dial units a second: the curve through
    // 1.0 at 10, 4.0 at 50 and 9.0 at 100, so a healthier site reads as busier.
    function speedFor(score) {
        return score * score / 3600 + score * 7 / 120 + 7 / 18;
    }

    // How bright one square of the data is right now. level() answers with
    // the brightness and leaves the rest of the square here.
    var WHITE = 0;
    var GLINT = 0;
    var RED = 0;

    // The share of squares that may flare red at a spell's height; 0 while no
    // security check is failing. Set for the gauge being drawn.
    var RED_RATE = 0;

    function level(k, row, t) {
        var s = row * 16;
        var packet = smooth(0.4, 0.5, vnoise(k * 0.21, s + 1) * 0.65 + vnoise(k * 0.53, s + 2) * 0.35);
        var dim = 0.1 + 0.14 * h2(k, s + 3);
        var lit = 0.78 + 0.22 * h2(k, s + 4);
        var lv = dim + (lit - dim) * packet;

        // A few stand lit alone, outside any run.
        if (h2(k, s + 5) > 0.94) {
            lv = Math.max(lv, 0.95);
        }

        var shimmer = 0.5 + 0.5 * Math.sin(t * (1.0 + 1.8 * h2(k, s + 6)) + TAU * h2(k, s + 7));
        lv *= 1 - 0.3 * shimmer;

        WHITE = Math.max(0, lv - 0.72) * 0.8;
        GLINT = 0;

        // A flare: decided for its whole length when its slot starts.
        var q = t / 1.2 + h2(k, s + 8);
        var qi = Math.floor(q);

        if (h3(k, s + 9, qi) < 0.012) {
            var e = Math.sin(Math.PI * (q - qi));
            e *= e;
            lv = Math.min(1, lv + e * 0.9);
            WHITE = Math.max(WHITE, 0.8 * e);
            GLINT = e;
        }

        RED = 0;

        if (RED_RATE > 0) {

            // Red comes in spells: a couple of seconds of scattered red
            // flares in every seven, then a pause. A flare is decided for its
            // whole length when it starts, so a spell ending never cuts one
            // short.
            var slot = t / 1.5 + h2(k, s + 10);
            var si = Math.floor(slot);
            var began = (si - h2(k, s + 10)) * 1.5;
            var spell = smooth(0.45, 0.8, 0.5 + 0.5 * Math.sin(TAU * began / 7));

            if (h3(k, s + 11, si) < spell * RED_RATE) {
                var r = Math.sin(Math.PI * (slot - si));
                r *= r;
                lv = Math.min(1, lv + r);
                RED = r;
                WHITE *= 1 - r;
            }
        }

        return lv;
    }

    // ── Shapes ──────────────────────────────────────────────────────────

    function geometry(score) {
        var reach = Math.PI * score / 100;
        var t0 = Math.PI;
        var t1 = Math.PI + reach;

        return {
            score: score,
            reach: reach,
            t0: t0,
            t1: t1,
            p0x: CX + 52 * Math.cos(t0),
            p0y: CY + 52 * Math.sin(t0),
            p1x: CX + 52 * Math.cos(t1),
            p1y: CY + 52 * Math.sin(t1)
        };
    }

    // The slit: the drawn bar as a closed shape, round at both ends.
    function slitPath(ctx, g) {
        ctx.moveTo(CX + 57 * Math.cos(g.t0), CY + 57 * Math.sin(g.t0));
        ctx.arc(CX, CY, 57, g.t0, g.t1, false);
        ctx.arc(g.p1x, g.p1y, 5, g.t1, g.t1 + Math.PI, false);
        ctx.arc(CX, CY, 47, g.t1, g.t0, true);
        ctx.arc(g.p0x, g.p0y, 5, g.t0 + Math.PI, g.t0 + TAU, false);
        ctx.closePath();
    }

    // The groove, the part not filled: square where it meets the bar (the
    // bar's round end is cut out of it afterwards), round at the far end.
    function groovePath(ctx, g) {
        ctx.moveTo(CX + 57 * Math.cos(g.t1), CY + 57 * Math.sin(g.t1));
        ctx.arc(CX, CY, 57, g.t1, TAU, false);
        ctx.arc(CX + 52, CY, 5, 0, Math.PI, false);
        ctx.arc(CX, CY, 47, TAU, g.t1, true);
        ctx.closePath();
    }

    // ── Colours ─────────────────────────────────────────────────────────

    var probe = null;

    // Any CSS colour as three numbers; null when the browser does not take it.
    function rgb(value) {
        if (!probe) {
            probe = document.createElement("canvas").getContext("2d");
        }

        probe.fillStyle = "#000001";
        probe.fillStyle = String(value).trim();

        var read = String(probe.fillStyle);

        if (read === "#000001") {
            return null;
        }

        if (read.charAt(0) === "#") {
            return [parseInt(read.substr(1, 2), 16), parseInt(read.substr(3, 2), 16), parseInt(read.substr(5, 2), 16)];
        }

        var parts = read.match(/[\d.]+/g);

        return (parts && parts.length >= 3) ? [Number(parts[0]), Number(parts[1]), Number(parts[2])] : null;
    }

    function css(c) {
        return "rgb(" + Math.round(c[0]) + "," + Math.round(c[1]) + "," + Math.round(c[2]) + ")";
    }

    function number(style, name, fallback) {
        var value = parseFloat(style.getPropertyValue(name));
        return isNaN(value) ? fallback : value;
    }

    // What the stylesheet says about the dial right now: the four stops of
    // the score's palette and the flow's strengths for this theme.
    function readLook(dial) {
        var style = window.getComputedStyle(dial);
        var fallback = [[34, 211, 238], [129, 140, 248], [192, 132, 252], [232, 121, 249]];
        var stops = [];

        for (var i = 0; i < 4; i++) {
            stops.push(rgb(style.getPropertyValue("--pg-health-s" + (i + 1))) || fallback[i]);
        }

        return {
            stops: stops,
            floor: number(style, "--pg-health-flow-floor", 0),
            shade: number(style, "--pg-health-flow-shade", 0.5),
            rim: number(style, "--pg-health-flow-rim", 0.3),
            flare: number(style, "--pg-health-flow-flare", 1),
            alert: rgb(style.getPropertyValue("--pg-health-flow-alert")) || [255, 59, 59]
        };
    }

    function lookKey(look) {
        return look.stops.map(css).join("|") + "|" + [look.floor, look.shade, look.rim, look.flare].join("|") + "|" + css(look.alert);
    }

    // ── One canvas ──────────────────────────────────────────────────────

    function Layer(canvas) {
        this.c = canvas;
        this.ctx = canvas.getContext("2d");
        this.s = 1;
    }

    // Sizes the canvas to `s` pixels a dial unit.
    Layer.prototype.size = function (s) {
        var w = Math.max(2, Math.round(W * s));
        var h = Math.max(2, Math.round(H * w / W));

        if (this.c.width !== w || this.c.height !== h) {
            this.c.width = w;
            this.c.height = h;
        }

        this.s = w / W;
    };

    Layer.prototype.clear = function () {
        var ctx = this.ctx;

        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.globalAlpha = 1;
        ctx.globalCompositeOperation = "source-over";
        ctx.clearRect(0, 0, this.c.width, this.c.height);
    };

    // Draws in dial units from here on.
    Layer.prototype.base = function () {
        var s = this.s;

        this.ctx.setTransform(s, 0, 0, s, -X0 * s, -Y0 * s);
    };

    function square(ctx, cx, cy, half, rx) {
        if (rx && ctx.roundRect) {
            ctx.beginPath();
            ctx.roundRect(cx - half, cy - half, half * 2, half * 2, rx);
            ctx.fill();
        } else {
            ctx.fillRect(cx - half, cy - half, half * 2, half * 2);
        }
    }

    // A soft white dot, added over a square that flares.
    var spark = null;

    function sparkSprite() {
        if (!spark) {
            spark = document.createElement("canvas");
            spark.width = spark.height = 64;

            var ctx = spark.getContext("2d");
            var gradient = ctx.createRadialGradient(32, 32, 0, 32, 32, 32);

            gradient.addColorStop(0, "rgba(255,255,255,1)");
            gradient.addColorStop(0.25, "rgba(255,255,255,.5)");
            gradient.addColorStop(1, "rgba(255,255,255,0)");
            ctx.fillStyle = gradient;
            ctx.fillRect(0, 0, 64, 64);
        }

        return spark;
    }

    // The shadow a cut edge throws into the shape cut out of the card.
    function innerShadow(ctx, s, path, g, strength) {
        ctx.save();
        ctx.beginPath();
        path(ctx, g);
        ctx.clip();
        ctx.shadowColor = "rgba(0,0,0," + strength + ")";
        ctx.shadowBlur = 1.5 * s;
        ctx.shadowOffsetX = 0;
        ctx.shadowOffsetY = 0.7 * s;
        ctx.beginPath();
        ctx.rect(X0 - 40, Y0 - 40, W + 80, H + 80);
        path(ctx, g);
        ctx.fillStyle = "#000";
        ctx.fill("evenodd");
        ctx.restore();
    }

    // ── A gauge ─────────────────────────────────────────────────────────

    function canvasFor(dial, name, before) {
        var canvas = document.createElement("canvas");

        canvas.className = "pg-health-flow pg-health-flow-" + name;
        canvas.setAttribute("aria-hidden", "true");
        dial.insertBefore(canvas, before);

        return new Layer(canvas);
    }

    function Gauge(dial) {
        var top = dial.querySelector(".pg-health-gauge");
        var score = Math.max(0, Math.min(100, parseInt(dial.getAttribute("data-pg-health-score"), 10) || 0));

        this.dial = dial;
        this.geo = geometry(score);
        this.speed = speedFor(score);

        // About three red flares on the bar at a spell's height, however long
        // the bar is: enough to be noticed, never a red bar.
        this.red = (dial.getAttribute("data-pg-health-alert") === "1") ? Math.min(0.2, 3 / Math.max(12, 2.35 * score)) : 0;

        // Painted in this order, all under the SVG with the hairline.
        this.bloom = canvasFor(dial, "bloom", top);
        this.glow = canvasFor(dial, "glow", top);
        this.halo = canvasFor(dial, "halo", top);
        this.main = canvasFor(dial, "cells", top);

        // What does not move, drawn once and laid over the squares.
        this.plate = new Layer(document.createElement("canvas"));

        this.cells = [];
        this.n = 0;
        this.glints = [];
        this.lut = [];
        this.luts = [];
        this.look = null;
        this.key = "";
        this.k = 0;
        this.dpr = 0;
        this.travel = 0;
        this.seen = true;
        this.stale = true;
        this.fresh = true;
        this.shown = false;
    }

    Gauge.prototype.canvases = function () {
        return [this.bloom.c, this.glow.c, this.halo.c, this.main.c];
    };

    // Takes the dial's width: the canvases' pixels and the three blurs, which
    // are set in dial units like the SVG filters they stand in for.
    Gauge.prototype.resize = function () {
        var w = this.dial.clientWidth;

        if (!w) {
            this.k = 0;
            return;
        }

        var k = w / W;
        var dpr = Math.min(window.devicePixelRatio || 1, 2);

        this.k = k;
        this.dpr = window.devicePixelRatio || 1;
        this.main.size(k * dpr);
        this.plate.size(k * dpr);
        this.halo.size(Math.max(1.2, k * 0.9));
        this.glow.size(Math.max(0.6, k * 0.45));
        this.bloom.size(Math.max(0.4, k * 0.3));
        this.halo.c.style.filter = "blur(" + (2.1 * k).toFixed(2) + "px)";
        this.glow.c.style.filter = "blur(" + (4.5 * k).toFixed(2) + "px)";
        this.bloom.c.style.filter = "blur(" + (9 * k).toFixed(2) + "px)";
        this.stale = true;
        this.fresh = true;
    };

    // Reads the stylesheet again; the palette's 128 steps the squares take
    // their hue from are laid out again when it answers differently. True
    // when it did.
    Gauge.prototype.restyle = function () {
        var look = readLook(this.dial);
        var key = lookKey(look);

        if (key === this.key) {
            return false;
        }

        this.look = look;
        this.key = key;
        this.lut.length = 0;
        this.luts.length = 0;

        for (var i = 0; i < 128; i++) {
            var u = i / 127 * 3;
            var n = Math.min(2, Math.floor(u));
            var f = u - n;
            var a = look.stops[n];
            var b = look.stops[n + 1];
            var c = [a[0] + (b[0] - a[0]) * f, a[1] + (b[1] - a[1]) * f, a[2] + (b[2] - a[2]) * f];

            this.lut.push(c);
            this.luts.push(css(c));
        }

        this.stale = true;
        this.fresh = true;

        return true;
    };

    // The palette laid along the drawn arc, whatever its length.
    Gauge.prototype.sweep = function (ctx) {
        var g = this.geo;
        var luts = this.luts;
        var f = g.reach / TAU;

        if (f < 0.002) {
            return luts[0];
        }

        if (!ctx.createConicGradient) {
            var line = ctx.createLinearGradient(g.p0x, g.p0y, g.p1x, g.p1y);

            line.addColorStop(0, luts[0]);
            line.addColorStop(1 / 3, luts[42]);
            line.addColorStop(2 / 3, luts[85]);
            line.addColorStop(1, luts[127]);

            return line;
        }

        var cone = ctx.createConicGradient(Math.PI, CX, CY);

        cone.addColorStop(0, luts[0]);
        cone.addColorStop(f / 3, luts[42]);
        cone.addColorStop(f * 2 / 3, luts[85]);
        cone.addColorStop(f, luts[127]);
        cone.addColorStop(0.94, luts[127]);
        cone.addColorStop(0.97, luts[0]);
        cone.addColorStop(1, luts[0]);

        return cone;
    };

    // The depth of the cut: the shadow inside the groove and inside the slit
    // and the cut edge catching the light from under it. The groove itself
    // and the hairline are the SVG's.
    Gauge.prototype.drawPlate = function () {
        var L = this.plate;
        var ctx = L.ctx;
        var g = this.geo;
        var look = this.look;

        L.clear();
        L.base();

        if (look.shade > 0) {
            if (g.score < 100) {
                innerShadow(ctx, L.s, groovePath, g, Math.min(1, look.shade * 1.2));

                // The bar's round end, cut out of the groove's shadow.
                ctx.globalCompositeOperation = "destination-out";
                ctx.beginPath();
                ctx.arc(g.p1x, g.p1y, 5, 0, TAU);
                ctx.fillStyle = "#000";
                ctx.fill();
                ctx.globalCompositeOperation = "source-over";
            }

            innerShadow(ctx, L.s, slitPath, g, look.shade);
        }

        if (look.rim > 0) {
            ctx.beginPath();
            slitPath(ctx, g);
            ctx.lineWidth = 0.3;
            ctx.strokeStyle = this.sweep(ctx);
            ctx.globalAlpha = Math.min(1, look.rim);
            ctx.stroke();
            ctx.globalAlpha = 1;
        }

        this.stale = false;
    };

    // A square's colour pulled towards the alert red and towards white.
    Gauge.prototype.tinted = function (index, white, red) {
        var c = this.lut[index];
        var a = this.look.alert;
        var r = c[0] + (a[0] - c[0]) * red;
        var g = c[1] + (a[1] - c[1]) * red;
        var b = c[2] + (a[2] - c[2]) * red;

        return "rgb(" + Math.round(r + (255 - r) * white) + "," + Math.round(g + (255 - g) * white) + "," + Math.round(b + (255 - b) * white) + ")";
    };

    // Which squares of the sheet are under the slit right now, and how
    // bright: six numbers a square (x, y, brightness, white, hue, red).
    Gauge.prototype.collect = function (t) {
        var g = this.geo;
        var c = this.cells;
        var glints = this.glints;
        var n = 0;
        var cap = 0.16;
        var ox = this.travel * DRIFT_X;
        var oy = this.travel * DRIFT_Y;
        var m0 = Math.floor((1 - oy) / STEP) - 1;
        var m1 = Math.ceil((69 - oy) / STEP);
        var k0 = Math.floor((CX - 59 - 6 - ox) / STEP);
        var k1 = Math.ceil((CX + 59 - 6 - ox) / STEP);

        glints.length = 0;
        RED_RATE = this.red;

        for (var m = m0; m <= m1; m++) {
            var cy = 8 + m * STEP + oy + HALF;
            var dy = cy - CY;

            if (dy < -59 || dy > 7) {
                continue;
            }

            for (var k = k0; k <= k1; k++) {
                var cx = 6 + k * STEP + ox + HALF;
                var dx = cx - CX;
                var rr = Math.sqrt(dx * dx + dy * dy);

                if (rr < 45.4 || rr > 58.6) {
                    continue;
                }

                var a = Math.atan2(dy, dx);

                if (a < Math.PI / 2) {
                    a += TAU;
                }

                if (a < g.t0 - cap || a > g.t1 + cap) {
                    continue;
                }

                var lv = level(k, m, t);

                c[n++] = cx;
                c[n++] = cy;
                c[n++] = lv;
                c[n++] = WHITE;
                c[n++] = (g.reach > 0) ? Math.round(Math.max(0, Math.min(1, (a - g.t0) / g.reach)) * 127) : 0;
                c[n++] = RED;

                if (GLINT > 0.05) {
                    glints.push(cx, cy, GLINT);
                }
            }
        }

        this.n = n;
    };

    // One frame at time `t`. The light round the bar is drawn when `lights`
    // says so, and always after a change of size or colour.
    Gauge.prototype.frame = function (t, lights) {
        if (!this.k) {
            return;
        }

        if (!this.look) {
            this.restyle();
        }

        if (this.stale) {
            this.drawPlate();
        }

        this.collect(t);

        var g = this.geo;
        var c = this.cells;
        var n = this.n;
        var look = this.look;
        var luts = this.luts;
        var floor = look.floor;
        var flare = look.flare;
        var i;
        var L = this.main;
        var ctx = L.ctx;

        // The squares themselves, cut by the slit. A light card lifts the
        // dim ones, which would otherwise be lost on it, and takes no white.
        L.clear();
        L.base();
        ctx.save();
        ctx.beginPath();
        slitPath(ctx, g);
        ctx.clip();

        for (i = 0; i < n; i += 6) {
            var white = c[i + 3] * flare;

            ctx.globalAlpha = c[i + 2] + (1 - c[i + 2]) * floor;
            ctx.fillStyle = (white > 0.01 || c[i + 5] > 0.01) ? this.tinted(c[i + 4], Math.min(1, white), c[i + 5]) : luts[c[i + 4]];
            square(ctx, c[i], c[i + 1], HALF, RX);
        }

        // A flare is light, so it is added over the squares round it.
        if (flare > 0 && this.glints.length) {
            var glints = this.glints;
            var sprite = sparkSprite();

            ctx.globalCompositeOperation = "lighter";

            for (i = 0; i < glints.length; i += 3) {
                ctx.globalAlpha = Math.min(1, 0.5 * glints[i + 2] * flare);
                ctx.drawImage(sprite, glints[i] - 3, glints[i + 1] - 3, 6, 6);
            }
        }

        ctx.restore();
        ctx.globalCompositeOperation = "source-over";
        ctx.globalAlpha = 1;
        ctx.setTransform(1, 0, 0, 1, 0, 0);
        ctx.drawImage(this.plate.c, 0, 0);

        if (lights || this.fresh) {
            this.lights(t);
            this.fresh = false;
        }

        // The SVG's own bar gives way only once a frame is on screen.
        if (!this.shown) {
            this.shown = true;
            this.dial.classList.add("is-flowing");
        }
    };

    Gauge.prototype.lights = function (t) {
        var g = this.geo;
        var c = this.cells;
        var n = this.n;
        var luts = this.luts;
        var i;
        var L;
        var ctx;

        // The light between the squares: the same squares, blurred a little.
        L = this.halo;
        L.clear();
        L.base();
        ctx = L.ctx;
        ctx.save();
        ctx.beginPath();
        slitPath(ctx, g);
        ctx.clip();

        for (i = 0; i < n; i += 6) {
            ctx.globalAlpha = c[i + 2];
            ctx.fillStyle = (c[i + 5] > 0.01) ? this.tinted(c[i + 4], 0, c[i + 5]) : luts[c[i + 4]];
            square(ctx, c[i], c[i + 1], HALF, 0);
        }

        ctx.restore();

        // The light that leaks out of the slit: whatever is under it right
        // now, each square spread over its whole cell so the band stays
        // unbroken, and never fully dark so the bar keeps its outline of
        // light. A red flare leaks red. The slow breath of the SVG's glow is
        // kept, here in the paint.
        var breath = 0.9333 - 0.0667 * Math.cos(TAU * (t + 2.4) / 5.1);

        L = this.glow;
        L.clear();
        L.base();
        ctx = L.ctx;
        ctx.save();
        ctx.beginPath();
        slitPath(ctx, g);
        ctx.clip();

        for (i = 0; i < n; i += 6) {
            ctx.globalAlpha = Math.min(1, 0.42 + 0.72 * c[i + 2]) * breath;
            ctx.fillStyle = (c[i + 5] > 0.01) ? this.tinted(c[i + 4], 0, c[i + 5]) : luts[c[i + 4]];
            square(ctx, c[i], c[i + 1], STEP / 2 + 0.06, 0);
        }

        ctx.restore();

        // The wide, faint light: the same picture, blurred further.
        L = this.bloom;
        L.clear();
        L.ctx.globalAlpha = 0.8889 - 0.1111 * Math.cos(TAU * (t + 6.1) / 7.1);
        L.ctx.drawImage(this.glow.c, 0, 0, L.c.width, L.c.height);
    };

    // Hands the dial back to its SVG. A dial that only left the page may be
    // taken again if it comes back; one that failed stays marked.
    Gauge.prototype.remove = function () {
        this.canvases().forEach(function (canvas) {
            if (canvas.parentNode) {
                canvas.parentNode.removeChild(canvas);
            }
        });

        this.dial.classList.remove("is-flowing");

        if (this.dial.getAttribute("data-pg-health-flow") === "on") {
            this.dial.removeAttribute("data-pg-health-flow");
        }
    };

    // ── The page ────────────────────────────────────────────────────────

    var gauges = [];
    var running = false;
    var clock = 0;
    var last = 0;
    var odd = false;
    var motion = window.matchMedia ? window.matchMedia("(prefers-reduced-motion: reduce)") : null;
    var onScreen = null;
    var onResize = null;

    function still() {
        return !!(motion && motion.matches);
    }

    // An open window or drawer lies over the page (pg_ui.js sets the class).
    function covered() {
        return document.documentElement.classList.contains("pg-page-covered");
    }

    function gaugeOf(dial) {
        for (var i = 0; i < gauges.length; i++) {
            if (gauges[i].dial === dial) {
                return gauges[i];
            }
        }

        return null;
    }

    function drop(gauge) {
        var at = gauges.indexOf(gauge);

        if (at !== -1) {
            gauges.splice(at, 1);
        }

        if (onScreen) {
            onScreen.unobserve(gauge.dial);
        }

        if (onResize) {
            onResize.unobserve(gauge.dial);
        }

        gauge.remove();
    }

    // One frame of one gauge. A browser that fails at it gets the SVG back
    // for good.
    function paint(gauge, lights) {
        try {
            gauge.frame(clock, lights);
        } catch (error) {
            gauge.dial.setAttribute("data-pg-health-flow", "off");
            drop(gauge);
        }
    }

    // A dial redrawn by its card leaves the page: its gauge goes with it.
    function prune() {
        for (var i = gauges.length - 1; i >= 0; i--) {
            if (!document.documentElement.contains(gauges[i].dial)) {
                drop(gauges[i]);
            }
        }
    }

    function tick(now) {
        running = false;
        prune();

        var any = false;
        var i;

        for (i = 0; i < gauges.length; i++) {
            any = any || gauges[i].seen;
        }

        // Nothing to draw: the loop ends here and wake() starts it again.
        if (!any || still() || covered()) {
            return;
        }

        running = true;
        window.requestAnimationFrame(tick);

        if (now - last < FRAME_MS - 4) {
            return;
        }

        var dt = Math.min(0.1, Math.max(0, (now - last) / 1000));

        last = now;
        clock += dt;
        odd = !odd;

        for (i = gauges.length - 1; i >= 0; i--) {
            var gauge = gauges[i];

            if (gauge.seen) {

                // A running sum, so the flow never jumps.
                gauge.travel += dt * gauge.speed;
                paint(gauge, odd);
            }
        }
    }

    function wake() {
        if (running || still() || covered() || !gauges.length) {
            return;
        }

        running = true;
        last = window.performance.now();
        window.requestAnimationFrame(tick);
    }

    // A frame now, where the flow stands: a new dial, a change of size or of
    // theme. With reduced motion or under a window it is the only frame there
    // is.
    function redraw(gauge) {
        paint(gauge, true);
        wake();
    }

    function restyleAll() {
        gauges.slice().forEach(function (gauge) {
            if (gauge.restyle()) {
                redraw(gauge);
            }
        });
    }

    function watch() {
        if (!onScreen && ("IntersectionObserver" in window)) {
            onScreen = new IntersectionObserver(function (entries) {
                entries.forEach(function (entry) {
                    var gauge = gaugeOf(entry.target);

                    if (gauge) {
                        gauge.seen = entry.isIntersecting;
                    }
                });

                wake();
            });
        }

        if (!onResize && ("ResizeObserver" in window)) {
            onResize = new ResizeObserver(function (entries) {
                entries.forEach(function (entry) {
                    var gauge = gaugeOf(entry.target);

                    if (gauge) {
                        gauge.resize();
                        redraw(gauge);
                    }
                });
            });
        }
    }

    var listening = false;

    function listen() {
        if (listening) {
            return;
        }

        listening = true;

        // The theme switch writes data-bs-theme on <html>; the palette and
        // the strengths are read again after it. The window that covered the
        // page takes its class off <html> as it goes, and the loop goes on.
        if ("MutationObserver" in window) {
            new MutationObserver(function () {
                restyleAll();
                wake();
            }).observe(document.documentElement, { attributes: true, attributeFilter: ["data-bs-theme", "class"] });
        }

        // A change of zoom or of screen changes the pixels a dial unit takes
        // without changing the dial's size, which is all ResizeObserver sees.
        window.addEventListener("resize", function () {
            var dpr = window.devicePixelRatio || 1;

            gauges.slice().forEach(function (gauge) {
                if (!onResize || gauge.dpr !== dpr) {
                    gauge.resize();
                    redraw(gauge);
                }
            });
        });

        if (motion) {
            var changed = function () {
                gauges.slice().forEach(redraw);
            };

            if (motion.addEventListener) {
                motion.addEventListener("change", changed);
            } else if (motion.addListener) {
                motion.addListener(changed);
            }
        }
    }

    function able() {
        if (!window.requestAnimationFrame || !window.performance || !Math.imul) {
            return false;
        }

        // A forced palette keeps the SVG, which the browser recolours.
        if (window.matchMedia && window.matchMedia("(forced-colors: active)").matches) {
            return false;
        }

        var canvas = document.createElement("canvas");

        return !!(canvas.getContext && canvas.getContext("2d"));
    }

    // Takes over every gauge on the page that has no flow yet.
    function mount() {
        prune();

        var dials = document.querySelectorAll(".pg-health-dial[data-pg-health-score]:not([data-pg-health-flow])");

        if (!dials.length || !able()) {
            return;
        }

        watch();
        listen();

        Array.prototype.forEach.call(dials, function (dial) {
            if (!dial.querySelector(".pg-health-gauge")) {
                return;
            }

            dial.setAttribute("data-pg-health-flow", "on");

            var gauge = new Gauge(dial);

            gauges.push(gauge);

            try {
                gauge.resize();
                gauge.restyle();
            } catch (error) {
                dial.setAttribute("data-pg-health-flow", "off");
                drop(gauge);
                return;
            }

            if (onScreen) {
                onScreen.observe(dial);
            }

            if (onResize) {
                onResize.observe(dial);
            }

            redraw(gauge);
        });
    }

    window.PgHealthFlow = { mount: mount };

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", mount);
    } else {
        mount();
    }
})();
