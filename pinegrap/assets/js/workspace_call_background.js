/**
 * Pinegrap - Enterprise Website Platform
 *
 * Workspace - a call's "Blur background" and "Remove background" for one's
 * own camera (assets/js/workspace_calls.js draws the buttons and swaps the
 * track it sends).
 *
 * Where the camera blurs by itself (the MediaStreamTrack backgroundBlur
 * constraint, platform effects in Chromium), "Blur background" asks for
 * that and loads nothing. Otherwise the person is cut out of each frame by
 * MediaPipe's Selfie Segmenter (tasks-vision, Apache-2.0): the module, its
 * WASM and the model are served by the site itself
 * (workspace_call_background.php, only while the Calls card's "Background
 * effects" switch is on) and loaded the first time an effect is switched
 * on. The frame, its blurred copy or a plain colour and the person's mask
 * are drawn on a canvas whose own track is what the call sends. Nothing
 * leaves the browser.
 *
 * Served minified inside assets/js/workspace.min.js and
 * assets/js/workspace_guest.min.js (pg_js_bundles(), includes/fn/output.php);
 * after editing run `php tools/build_js.php`.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    // Frames a second drawn on the canvas where the browser cannot follow
    // the camera's own frames, the blur of the background (CSS pixels),
    // the colour behind the person when the background is removed, and the
    // softening of the mask's edge.
    var FPS = 24;
    var BLUR = 14;
    var REMOVED = '#3a3f47';
    var EDGE = 2;

    // The mask's soft threshold: a confidence below LOW is background,
    // above HIGH the person; between them the alpha rises smoothly. Each
    // frame's alpha is MIX of its own and the rest of the frame before, so
    // a figure in a dim room neither shows through nor flickers.
    var LOW = 0.35;
    var HIGH = 0.65;
    var MIX = 0.6;

    // The first frame must be drawn this long after the segmenter is
    // ready; while running and in sight, a frame missing this long
    // rebuilds the segmenter once, missing as long again gives up (ms).
    var START_WAIT = 5000;
    var STALL_WAIT = 2000;
    var WATCH_EVERY = 500;

    // Out of sight but in the document: fixed, 1 px, transparent.
    var HIDDEN = 'position:fixed;left:0;top:0;width:1px;height:1px;opacity:0;pointer-events:none;';

    // The smallest module using a WASM SIMD instruction: the runtime is
    // built for SIMD only.
    var SIMD_PROBE = [0, 97, 115, 109, 1, 0, 0, 0, 1, 5, 1, 96, 0, 1, 123, 3, 2, 1, 0, 10, 10, 1, 8, 0, 65, 0, 253, 15, 253, 98, 11];

    var segmenter = null;

    // ── Pure parts (tests/workspace_calls_background_test.php) ──

    // A stored or asked mode: 'blur', 'remove', or '' for none.
    function modeRead(value) {
        return ((value === 'blur') || (value === 'remove')) ? value : '';
    }

    // Which buttons are drawn, from what this browser and site can do:
    // native (the camera blurs by itself), files (the switch is on and the
    // files are there), simd, canvas (a canvas can be sent as a track),
    // filter (a canvas can blur).
    function offer(can) {
        can = can || {};

        var model = !!(can.files && can.simd && can.canvas);

        return {
            blur: !!can.native || (model && !!can.filter),
            remove: model
        };
    }

    // How a mode runs: 'native', 'model', or '' when it cannot here.
    function route(mode, can) {
        var shown = offer(can);

        if (modeRead(mode) === 'blur') {
            return (can && can.native) ? 'native' : (shown.blur ? 'model' : '');
        }

        if (modeRead(mode) === 'remove') {
            return shown.remove ? 'model' : '';
        }

        return '';
    }

    // The person's share (0-1) of a pixel from its confidence: a
    // smoothstep from LOW to HIGH.
    function softAlpha(confidence) {
        var x = (confidence - LOW) / (HIGH - LOW);

        if (!(x > 0)) {
            return 0;
        }

        if (x >= 1) {
            return 1;
        }

        return x * x * (3 - 2 * x);
    }

    // A pixel's alpha (0-255) from this frame's share (0-1) and the alpha
    // the frame before drew (0-255).
    function alphaMix(share, before) {
        return Math.round(MIX * share * 255 + (1 - MIX) * before);
    }

    // The mask's alpha from the person's confidence (0-1) of each pixel;
    // the colour is white, only the alpha cuts. mixed: rgba still holds
    // the frame before, which is mixed in.
    function alphaFill(rgba, confidence, mixed) {
        for (var i = 0, n = confidence.length; i < n; i++) {
            var share = softAlpha(confidence[i]);

            rgba[i * 4] = 255;
            rgba[i * 4 + 1] = 255;
            rgba[i * 4 + 2] = 255;
            rgba[i * 4 + 3] = mixed ? alphaMix(share, rgba[i * 4 + 3]) : Math.round(share * 255);
        }

        return rgba;
    }

    // What the watch does now, from the times (ms) the segmenter got
    // ready (started), the last frame was drawn (drawn, 0 for none), the
    // page was last seen hidden or the camera dark (shown) and the
    // segmenter was rebuilt (rebuilt, 0 for never): 'wait', 'rebuild' or
    // 'give_up'. Hidden or dark (visible false) it only waits.
    function stallRule(t) {
        if (!t.visible) {
            return 'wait';
        }

        if (!t.drawn) {
            return ((t.now - Math.max(t.started, t.shown || 0)) >= START_WAIT) ? 'give_up' : 'wait';
        }

        // A frame drawn after a rebuild ends that stall: the next one
        // rebuilds again.
        var rebuilt = (t.rebuilt || 0) > t.drawn;
        var since = Math.max(t.drawn, t.shown || 0, rebuilt ? t.rebuilt : 0);

        if ((t.now - since) < STALL_WAIT) {
            return 'wait';
        }

        return rebuilt ? 'give_up' : 'rebuild';
    }

    // Which place starved the picture since the last drawn frame, from
    // its counts: no tick at all ('timer', or 'video' when the helper
    // video has no frame to give), every tick without a ready video
    // ('video'), else the segmenter (refused or answered without a mask).
    function starvedPlace(counts) {
        if (!counts.ticks) {
            return (counts.videoReady === false) ? 'video' : 'timer';
        }

        return (counts.notReady >= counts.ticks) ? 'video' : 'segmenter';
    }

    // A camera that blurs by itself lists true among backgroundBlur's values.
    function nativeFrom(capabilities) {
        var blur = capabilities && capabilities.backgroundBlur;

        return Array.isArray(blur) ? blur.indexOf(true) >= 0 : (blur === true);
    }

    // ── Browser parts ──

    function simd() {
        try {
            return !!(window.WebAssembly && WebAssembly.validate(new Uint8Array(SIMD_PROBE)));
        } catch (error) {
            return false;
        }
    }

    // What this browser can do with this camera track and these files.
    function can(track, files) {
        var caps = null;

        try {
            caps = (track && track.getCapabilities) ? track.getCapabilities() : null;
        } catch (error) {
            caps = null;
        }

        return {
            native: nativeFrom(caps),
            files: !!(files && files.bundle && files.loader && files.wasm && files.model),
            simd: simd(),
            canvas: !!(window.HTMLCanvasElement && HTMLCanvasElement.prototype.captureStream),
            filter: !!(window.CanvasRenderingContext2D && ('filter' in CanvasRenderingContext2D.prototype))
        };
    }

    // One segmenter a page, made the first time it is needed; a failed load
    // is tried again next time.
    function load(files) {
        if (!segmenter) {
            segmenter = import(files.bundle).then(function (vision) {
                return vision.ImageSegmenter.createFromOptions({ wasmLoaderPath: files.loader, wasmBinaryPath: files.wasm }, {
                    baseOptions: { modelAssetPath: files.model, delegate: 'CPU' },
                    runningMode: 'VIDEO',
                    outputCategoryMask: false,
                    outputConfidenceMasks: true
                });
            });
            segmenter.catch(function () { segmenter = null; });
        }

        return segmenter;
    }

    // The page's segmenter is closed and made again on the next load().
    function unload() {
        var old = segmenter;

        segmenter = null;

        if (old) {
            old.then(function (seg) {
                try {
                    seg.close();
                } catch (error) {
                    // Already closed.
                }
            }, function () {});
        }
    }

    function canvas(width, height) {
        var node = document.createElement('canvas');

        node.width = width;
        node.height = height;

        return node;
    }

    function now() {
        return (window.performance && performance.now) ? performance.now() : Date.now();
    }

    // Draws the camera's frames with the effect on a canvas; its track is
    // what the call sends, given at once and without a frame until the
    // first is drawn. ready resolves on that first frame and rejects when
    // none comes (or the effect is stopped first); stalled(info) is called
    // when a running effect is given up. The camera's own track is left
    // running for the caller to stop.
    function pipeline(track, mode, files, stalled) {
        var settings = track.getSettings ? track.getSettings() : {};
        var out = canvas(settings.width || 640, settings.height || 480);
        var person = canvas(out.width, out.height);
        var mask = canvas(1, 1);
        var ctx = out.getContext('2d');
        var pctx = person.getContext('2d');
        var mctx = mask.getContext('2d');
        var video = document.createElement('video');
        var follow = typeof video.requestVideoFrameCallback === 'function';
        var sent = out.captureStream(FPS).getVideoTracks()[0];
        var seg = null;
        var image = null;
        var mixed = false;
        var stopped = false;
        var timer = 0;
        var frameId = 0;
        var watch = 0;
        var last = 0;
        var warned = false;
        var lastError = null;
        var clock = { started: 0, drawn: 0, shown: 0, rebuilt: 0 };
        var counts = { ticks: 0, notReady: 0, refused: 0, empty: 0 };
        var settle = null;
        var ready = new Promise(function (resolve, reject) { settle = { resolve: resolve, reject: reject }; });

        ready.catch(function () {});

        // The helper video and the sent canvas are kept in the document,
        // out of sight (never display: none), as a precaution: one that is
        // not in it may stop advancing or painting in some browsers.
        video.muted = true;
        video.playsInline = true;
        video.srcObject = new MediaStream([track]);
        [video, out].forEach(function (node) {
            node.setAttribute('aria-hidden', 'true');
            node.style.cssText = HIDDEN;
            document.body.appendChild(node);
        });
        video.play().catch(function () {});

        var draw = function (result) {
            var confidence = result && result.confidenceMasks && result.confidenceMasks[0];
            var width = out.width;
            var height = out.height;

            if (!confidence) {
                counts.empty++;
                return;
            }

            if (!image || (image.width !== confidence.width) || (image.height !== confidence.height)) {
                mask.width = confidence.width;
                mask.height = confidence.height;
                image = mctx.createImageData(confidence.width, confidence.height);
                mixed = false;
            }

            alphaFill(image.data, confidence.getAsFloat32Array(), mixed);
            mixed = true;
            mctx.putImageData(image, 0, 0);

            // The person: the mask, softened, then the frame inside it.
            pctx.globalCompositeOperation = 'copy';
            pctx.filter = 'blur(' + EDGE + 'px)';
            pctx.drawImage(mask, 0, 0, width, height);
            pctx.filter = 'none';
            pctx.globalCompositeOperation = 'source-in';
            pctx.drawImage(video, 0, 0, width, height);

            // The background, then the person over it.
            ctx.globalCompositeOperation = 'copy';

            if (mode === 'blur') {
                ctx.filter = 'blur(' + BLUR + 'px)';
                ctx.drawImage(video, 0, 0, width, height);
                ctx.filter = 'none';
            } else {
                ctx.fillStyle = REMOVED;
                ctx.fillRect(0, 0, width, height);
            }

            ctx.globalCompositeOperation = 'source-over';
            ctx.drawImage(person, 0, 0);

            if (!clock.drawn) {
                settle.resolve();
            }

            clock.drawn = now();
            counts = { ticks: 0, notReady: 0, refused: 0, empty: 0 };
        };

        // One segmentation a camera frame where the browser tells of each
        // (requestVideoFrameCallback), else on a timer.
        var schedule = function () {
            if (follow) {
                frameId = video.requestVideoFrameCallback(tick);
            } else {
                timer = setTimeout(tick, 1000 / FPS);
            }
        };

        var tick = function () {
            if (stopped) {
                return;
            }

            schedule();
            counts.ticks++;

            if ((video.readyState < 2) || !video.videoWidth) {
                counts.notReady++;
                return;
            }

            if (!seg) {
                // Being rebuilt.
                counts.empty++;
                return;
            }

            if ((out.width !== video.videoWidth) || (out.height !== video.videoHeight)) {
                out.width = person.width = video.videoWidth;
                out.height = person.height = video.videoHeight;
            }

            // The segmenter wants a timestamp that always grows.
            last = Math.max(last + 1, Math.round(now()));

            try {
                seg.segmentForVideo(video, last, draw);
            } catch (error) {
                counts.refused++;
                lastError = error;

                if (!warned) {
                    warned = true;
                    console.warn('Background effect: the segmenter refused a frame.', error);
                }
            }
        };

        var stop = function () {
            if (stopped) {
                return;
            }

            stopped = true;
            clearTimeout(timer);
            clearInterval(watch);

            if (follow && frameId && video.cancelVideoFrameCallback) {
                video.cancelVideoFrameCallback(frameId);
            }

            sent.stop();
            video.srcObject = null;

            [video, out].forEach(function (node) {
                if (node.parentNode) {
                    node.parentNode.removeChild(node);
                }
            });

            settle.reject(new Error('stopped'));
        };

        var giveUp = function () {
            var info = {
                mode: mode,
                started: !!clock.drawn,
                place: starvedPlace({ ticks: counts.ticks, notReady: counts.notReady, videoReady: video.readyState >= 2 }),
                ticks: counts.ticks,
                notReady: counts.notReady,
                refused: counts.refused,
                empty: counts.empty,
                error: lastError ? String(lastError && (lastError.message || lastError)) : ''
            };

            console.warn('Background effect given up: no frame from the ' + info.place + '.', info);
            settle.reject(new Error('no frame from the ' + info.place));
            stop();

            if (info.started) {
                stalled(info);
            }
        };

        var rebuild = function () {
            seg = null;
            unload();
            load(files).then(function (fresh) {
                if (!stopped) {
                    seg = fresh;
                }
            }, function (error) {
                lastError = error;
            });
        };

        var check = function () {
            var at = now();
            var visible = !document.hidden && track.enabled && (track.readyState !== 'ended');

            if (!visible) {
                clock.shown = at;
            } else if (video.paused) {
                video.play().catch(function () {});
            }

            var step = stallRule({ now: at, started: clock.started, drawn: clock.drawn, shown: clock.shown, rebuilt: clock.rebuilt, visible: visible });

            if (step === 'rebuild') {
                clock.rebuilt = at;
                rebuild();
            } else if (step === 'give_up') {
                giveUp();
            }
        };

        load(files).then(function (loaded) {
            if (stopped) {
                return;
            }

            seg = loaded;
            clock.started = now();
            schedule();
            watch = setInterval(check, WATCH_EVERY);
        }, function (error) {
            if (!stopped) {
                console.warn('Background effect: the segmenter could not be loaded.', error);
                stop();
            }
        });

        return { track: sent, ready: ready, stop: stop };
    }

    // Starts a mode on the camera's track at once: { track, ready, stop },
    // track being the one to send (the camera's own for its own blur, the
    // effect's canvas else), ready resolving once the effect shows and
    // rejecting when it cannot start. stalled(info) is called when a
    // running effect is given up.
    function start(track, mode, files, stalled) {
        var how = route(mode, can(track, files));

        if (how === 'native') {
            var constraints = {};
            var current = track.getConstraints ? track.getConstraints() : {};

            Object.keys(current || {}).forEach(function (name) { constraints[name] = current[name]; });
            constraints.backgroundBlur = true;

            return {
                track: track,
                ready: track.applyConstraints(constraints),
                stop: function () {
                    constraints.backgroundBlur = false;
                    track.applyConstraints(constraints).catch(function () {});
                }
            };
        }

        if (how !== 'model') {
            return { track: null, ready: Promise.reject(new Error('unsupported')), stop: function () {} };
        }

        return pipeline(track, mode, files, stalled || function () {});
    }

    window.PGWsCallBackground = {
        can: can,
        start: start,
        // The pure parts, for the tests.
        modeRead: modeRead,
        offer: offer,
        route: route,
        alphaFill: alphaFill,
        softAlpha: softAlpha,
        alphaMix: alphaMix,
        stallRule: stallRule,
        starvedPlace: starvedPlace,
        nativeFrom: nativeFrom
    };
})();
