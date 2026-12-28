/**
 * Pinegrap - Enterprise Website Platform
 *
 * QR codes read with the camera, for any screen: a video element in, each
 * new text out; and the code in a picture that is already on the page
 * (PgQrScan.picture() below). pg_qr_scan_script() (includes/fn/qr.php)
 * prints this file.
 *
 *   var scanner = PgQrScan.on(video, {
 *       found: function (code) { ... },
 *       state: function (state, reason) { ... }
 *   });
 *
 *   scanner.start()     Opens the camera and reads until stop().
 *   scanner.stop()      Lets the camera go.
 *   scanner.wanted()    true from start() to stop() or to a failure, also
 *                       while the page is hidden and the camera is let go.
 *   scanner.forget()    What was read counts as new again.
 *   scanner.again(ms)   After ms the code still in view is given once more.
 *
 * Options
 *   found(code)   A new code. One showing is given once, however long it is
 *                 held; out of view for two seconds it is new again. Answers
 *                 false when the screen cannot take it now: it is offered
 *                 again with the next frame.
 *   state(state, reason)
 *                 'opening', 'on', 'waiting' (the page is hidden; the camera
 *                 opens again by itself) or 'off'. An 'off' nobody asked for
 *                 has a reason, the key of its sentence in
 *                 pg_qr_scan_texts(): 'refused', 'missing', 'taken' (another
 *                 app has it), 'lost' (it ended while in use), 'insecure' (a
 *                 page over http), 'unsupported' (this browser gives pages no
 *                 camera), 'reader' (the reader's file did not load) or
 *                 'failed'.
 *   code(raw)     Optional: what of the raw text counts as the code.
 *   several(codes, beside)
 *                 Optional: more than one code is in view, and none of them
 *                 is given. beside: one of them was given just now. Called
 *                 with an empty list once one code is alone in view. Without
 *                 it each code in view is given.
 *
 * The video is square on the screen (object-fit: cover) and carries d-none
 * while there is no picture; a code outside that square middle of the
 * camera's picture is left alone. The browser's own reader (BarcodeDetector)
 * reads where it can, else PgQrRead (pg_qr_read.js), loaded when the camera
 * is first opened. No picture leaves the page.
 *
 *   PgQrScan.picture(source, why).then(function (found) { ... });
 *
 *   source        An image element (one still loading is waited for), a
 *                 canvas or a file (Blob).
 *   found         What PgQrRead.read() gives, { text, corners, ... }, the
 *                 corners in the picture's own pixels (an image's
 *                 naturalWidth and naturalHeight, turned as the browser
 *                 shows it), or null. The promise is never refused.
 *   why(reason)   Optional: called before a null. 'none' (no code was read),
 *                 'origin' (a picture of another site, whose pixels the
 *                 browser keeps), 'broken' (no picture, or one that did not
 *                 load) or 'reader' (the reader's file did not load).
 *
 * It always reads with PgQrRead, so that the answer is the same in every
 * browser. What is transparent counts as white.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function () {
    'use strict';

    // Frames start on places this far apart, with at least a rest between
    // two of them: the page must answer a finger on a slow phone too.
    var PLACE = 200;
    var REST = 40;
    // The side of the picture given to PgQrRead, in pixels.
    var SIDE = 640;
    // Out of view for longer than this, a code is a new showing: when two frames
    // without it were read as well, as one frame can take longer than this.
    var GONE = 2000;
    // A picture holds this many codes at most.
    var MOST = 4;
    // So many frames failing in a row, and the browser's reader is given up.
    var FAILURES = 5;
    var LOAD_LIMIT = 15000;
    // A locked phone ends the camera a moment before it says it is hidden.
    var ENDED_WAIT = 500;
    // A picture is read with this much white around it: one cut out along the
    // edge of its code has no margin of its own, and the reader needs one.
    var MARGIN = 8;
    // With its margin, the longest side PgQrRead reads without reducing it. A
    // larger picture is cut into squares of this side, each lying this far
    // over the next, so that a small code is whole in one of them.
    var CUT = 1400 - (2 * MARGIN);
    var OVER = 450;

    var REASONS = {
        NotAllowedError: 'refused',
        SecurityError: 'refused',
        NotFoundError: 'missing',
        OverconstrainedError: 'missing',
        NotReadableError: 'taken',
        AbortError: 'taken'
    };

    var readerUrl = document.currentScript ? document.currentScript.getAttribute('data-reader') : '';
    var readerLoading = null;

    // Loads PgQrRead once; a load that failed is tried again the next time.
    function loadReader() {
        if (window.PgQrRead) {
            return Promise.resolve();
        }

        readerLoading = readerLoading || new Promise(function (resolve, reject) {
            var script = document.createElement('script');
            var limit = 0;
            var fail = function () {
                window.clearTimeout(limit);
                readerLoading = null;
                reject(new Error('reader'));
            };

            limit = window.setTimeout(fail, LOAD_LIMIT);
            script.onload = function () {
                window.clearTimeout(limit);
                resolve();
            };
            script.onerror = fail;
            script.src = readerUrl;
            document.head.appendChild(script);
        });

        return readerLoading;
    }

    // The browser's own reader, or null where there is none for QR codes.
    function browserReader() {
        var Detector = window.BarcodeDetector;

        if (!Detector) {
            return Promise.resolve(null);
        }

        return Promise.resolve(Detector.getSupportedFormats ? Detector.getSupportedFormats() : ['qr_code']).then(function (formats) {
            return (formats.indexOf('qr_code') === -1) ? null : new Detector({ formats: ['qr_code'] });
        }).catch(function () {
            return null;
        });
    }

    // Paints a code that was read white, a little over its edge, so that the
    // next one in the picture is found.
    function paintOver(pixels, size, corners) {
        var middle = { x: 0, y: 0 };

        corners.forEach(function (corner) {
            middle.x += corner.x / 4;
            middle.y += corner.y / 4;
        });

        var edge = corners.map(function (corner) {
            return { x: middle.x + (corner.x - middle.x) * 1.08, y: middle.y + (corner.y - middle.y) * 1.08 };
        });
        var top = Math.max(0, Math.floor(Math.min(edge[0].y, edge[1].y, edge[2].y, edge[3].y)));
        var bottom = Math.min(size - 1, Math.ceil(Math.max(edge[0].y, edge[1].y, edge[2].y, edge[3].y)));

        for (var y = top; y <= bottom; y++) {
            var from = size;
            var to = -1;

            // Where the row meets the four sides.
            for (var i = 0; i < 4; i++) {
                var a = edge[i];
                var b = edge[(i + 1) % 4];

                if ((a.y <= y) !== (b.y <= y)) {
                    var x = a.x + (y - a.y) * (b.x - a.x) / (b.y - a.y);

                    from = Math.min(from, x);
                    to = Math.max(to, x);
                }
            }

            from = Math.max(0, Math.floor(from));
            to = Math.min(size - 1, Math.ceil(to));

            if (to >= from) {
                pixels.fill(255, (y * size + from) * 4, (y * size + to + 1) * 4);
            }
        }
    }

    function on(video, options) {
        var wanted = false;
        var running = false;
        // Each opening has its number: what an earlier one still brings is
        // dropped.
        var turn = 0;
        var stream = null;
        var detector = null;
        var failures = 0;
        var givenUp = false;
        var canvas = null;
        // The codes in view by when they were last seen: the time, and the
        // number of the frame.
        var held = Object.create(null);
        var frames = 0;
        var againAt = 0;
        var crowd = false;

        function release(media) {
            media.getTracks().forEach(function (track) {
                track.stop();
            });
        }

        function close() {
            turn++;
            running = false;
            crowd = false;
            // Nothing is in view while the camera is off.
            frames += 2;

            if (stream) {
                release(stream);
                stream = null;
            }

            video.srcObject = null;
            video.classList.add('d-none');
        }

        function stop(reason) {
            wanted = false;
            close();
            options.state('off', reason || '');
        }

        // The texts of the square middle of the picture by the browser's
        // reader.
        function readByBrowser() {
            return detector.detect(video).then(function (found) {
                var width = video.videoWidth;
                var height = video.videoHeight;
                var half = Math.min(width, height) / 2;

                failures = 0;

                return found.filter(function (one) {
                    var box = one.boundingBox;

                    return !box || !half || ((Math.abs(box.x + box.width / 2 - width / 2) <= half) && (Math.abs(box.y + box.height / 2 - height / 2) <= half));
                }).map(function (one) {
                    return one.rawValue;
                });
            }, function () {
                failures++;

                if (failures >= FAILURES) {
                    detector = null;
                    givenUp = true;
                }

                return [];
            });
        }

        // The same by PgQrRead, which finds one code a picture.
        function readByOwn() {
            var side = Math.min(video.videoWidth, video.videoHeight);
            var size = Math.min(SIDE, side);
            var texts = [];

            canvas = canvas || document.createElement('canvas');

            if (canvas.width !== size) {
                canvas.width = size;
                canvas.height = size;
            }

            var context = canvas.getContext('2d', { willReadFrequently: true });

            context.drawImage(video, (video.videoWidth - side) / 2, (video.videoHeight - side) / 2, side, side, 0, 0, size, size);

            var pixels = context.getImageData(0, 0, size, size).data;

            while (texts.length < MOST) {
                var found = window.PgQrRead.read(pixels, size, size);

                if (!found) {
                    break;
                }

                texts.push(found.text);
                paintOver(pixels, size, found.corners);
            }

            return texts;
        }

        function read() {
            // The video is still starting.
            if ((video.readyState < 2) || !video.videoWidth) {
                return Promise.resolve([]);
            }

            return detector ? readByBrowser() : loadReader().then(readByOwn);
        }

        function hold(code, now) {
            held[code] = { at: now, frame: frames };
        }

        function isHeld(code, now) {
            var last = held[code];

            return (last !== undefined) && ((now - last.at <= GONE) || (frames - last.frame <= 2));
        }

        function give(texts, mine) {
            var now = Date.now();
            var codes = [];

            texts.forEach(function (text) {
                var code = options.code ? options.code(text) : text;

                if (codes.indexOf(code) === -1) {
                    codes.push(code);
                }
            });

            if (!codes.length) {
                return;
            }

            if (options.several && (codes.length > 1)) {
                var beside = codes.filter(function (code) {
                    return isHeld(code, now);
                });

                beside.forEach(function (code) {
                    hold(code, now);
                });
                crowd = true;
                options.several(codes, beside.length > 0);

                return;
            }

            if (crowd) {
                crowd = false;
                options.several([], false);
            }

            codes.forEach(function (code) {
                // The screen stopped the camera on the code before.
                if (mine !== turn) {
                    return;
                }

                if (isHeld(code, now) && !(againAt && (now >= againAt))) {
                    hold(code, now);

                    return;
                }

                if (options.found(code) === false) {
                    return;
                }

                // Where one code is read at a time the one before it is over.
                if (options.several) {
                    held = Object.create(null);
                }

                hold(code, now);
                againAt = 0;
            });
        }

        function frame(mine) {
            if (mine !== turn) {
                return;
            }

            var began = Date.now();

            frames++;
            read().then(function (texts) {
                if (mine === turn) {
                    give(texts, mine);
                }
            }, function (error) {
                if ((mine === turn) && error && (error.message === 'reader')) {
                    stop('reader');
                }
            }).then(function () {
                if (mine !== turn) {
                    return;
                }

                // The next free place: those that went by are skipped.
                var left = PLACE - ((Date.now() - began) % PLACE);

                window.setTimeout(function () {
                    frame(mine);
                }, (left < REST) ? left + PLACE : left);
            });
        }

        function open() {
            var mine = ++turn;
            var devices = navigator.mediaDevices;

            if (document.hidden) {
                options.state('waiting', '');

                return;
            }

            if (window.isSecureContext === false) {
                stop('insecure');

                return;
            }

            if (!devices || !devices.getUserMedia) {
                stop('unsupported');

                return;
            }

            running = true;
            options.state('opening', '');

            var ready = (givenUp ? Promise.resolve(null) : browserReader()).then(function (found) {
                detector = found;
                failures = 0;

                return found ? null : loadReader();
            });

            // Told below, once the camera has answered.
            ready.catch(function () {});

            devices.getUserMedia({
                video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
                audio: false
            }).then(function (media) {
                if (mine !== turn) {
                    release(media);

                    return null;
                }

                stream = media;
                media.getTracks().forEach(function (track) {
                    track.addEventListener('ended', function () {
                        window.setTimeout(function () {
                            if (mine === turn) {
                                stop('lost');
                            }
                        }, ENDED_WAIT);
                    });
                });
                video.srcObject = media;
                video.classList.remove('d-none');

                return Promise.resolve(video.play()).catch(function () {
                    throw new Error('failed');
                }).then(function () {
                    return ready;
                }).then(function () {
                    if (mine === turn) {
                        options.state('on', '');
                        frame(mine);
                    }
                });
            }).catch(function (error) {
                if (mine === turn) {
                    stop((error.message === 'reader') ? 'reader' : (REASONS[error.name] || 'failed'));
                }
            });
        }

        function pause() {
            if (wanted && running) {
                close();
                options.state('waiting', '');
            }
        }

        function resume() {
            if (wanted && !running && !document.hidden) {
                open();
            }
        }

        document.addEventListener('visibilitychange', function () {
            if (document.hidden) {
                pause();
            } else {
                resume();
            }
        });

        // Left for another page, and back to this one as it was.
        window.addEventListener('pagehide', pause);
        window.addEventListener('pageshow', resume);

        return {
            start: function () {
                if (!wanted) {
                    wanted = true;
                    open();
                }
            },
            stop: function () {
                stop('');
            },
            wanted: function () {
                return wanted;
            },
            forget: function () {
                held = Object.create(null);
                againAt = 0;
            },
            again: function (wait) {
                againAt = Date.now() + wait;
            }
        };
    }

    // An image element that has its picture. One the page has put off until
    // it is scrolled to is fetched now.
    function loaded(image) {
        return new Promise(function (resolve, reject) {
            var over = function () {
                image.removeEventListener('load', over);
                image.removeEventListener('error', over);

                if (image.naturalWidth && image.naturalHeight) {
                    resolve({ from: image, width: image.naturalWidth, height: image.naturalHeight });
                } else {
                    reject(new Error('broken'));
                }
            };

            if (image.complete) {
                over();

                return;
            }

            image.addEventListener('load', over);
            image.addEventListener('error', over);

            if (image.loading === 'lazy') {
                image.loading = 'eager';
            }
        });
    }

    // What can be drawn of a source, with its own size.
    function drawable(source) {
        if (source && (source.naturalWidth !== undefined)) {
            return loaded(source);
        }

        if (source && source.getContext && source.width && source.height) {
            return Promise.resolve({ from: source, width: source.width, height: source.height });
        }

        if (source && source.slice && (source.size !== undefined)) {
            var image = new window.Image();
            var url = window.URL.createObjectURL(source);
            var free = function () {
                window.URL.revokeObjectURL(url);
            };

            image.src = url;

            return loaded(image).then(function (shown) {
                shown.free = free;

                return shown;
            }, function (error) {
                free();
                throw error;
            });
        }

        return Promise.reject(new Error('broken'));
    }

    // Where the cuts of a side begin, spread evenly.
    function cuts(side) {
        var steps = Math.ceil(Math.max(0, side - CUT) / (CUT - OVER));
        var out = [0];

        for (var i = 1; i <= steps; i++) {
            out.push(Math.round((side - CUT) * i / steps));
        }

        return out;
    }

    // Reads one part of the picture, drawn on the canvas at this size with the
    // margin around it.
    function readPart(canvas, shown, part, width, height) {
        var wide = width + (2 * MARGIN);
        var high = height + (2 * MARGIN);

        canvas.width = wide;
        canvas.height = high;

        var context = canvas.getContext('2d', { willReadFrequently: true });

        context.fillStyle = '#ffffff';
        context.fillRect(0, 0, wide, high);
        context.imageSmoothingQuality = 'high';
        // The whole picture, moved so that the part lies on the canvas: browsers
        // do not agree in which pixels a cut of a srcset image is measured.
        context.drawImage(shown.from, MARGIN - (part.x * width / part.width), MARGIN - (part.y * height / part.height),
            shown.width * width / part.width, shown.height * height / part.height);

        var found = window.PgQrRead.read(context.getImageData(0, 0, wide, high).data, wide, high);

        if (found) {
            found.corners = found.corners.map(function (corner) {
                return { x: part.x + ((corner.x - MARGIN) * part.width / width), y: part.y + ((corner.y - MARGIN) * part.height / height) };
            });
        }

        return found;
    }

    // The whole picture, reduced where it is large, then its cuts at full
    // size, with a breath for the page before each.
    function readPicture(shown) {
        var canvas = document.createElement('canvas');
        var scale = Math.min(1, CUT / Math.max(shown.width, shown.height));
        var found = readPart(canvas, shown, { x: 0, y: 0, width: shown.width, height: shown.height },
            Math.max(1, Math.round(shown.width * scale)), Math.max(1, Math.round(shown.height * scale)));

        if (found || (scale === 1)) {
            return found;
        }

        var parts = [];

        cuts(shown.height).forEach(function (y) {
            cuts(shown.width).forEach(function (x) {
                parts.push({ x: x, y: y, width: Math.min(CUT, shown.width), height: Math.min(CUT, shown.height) });
            });
        });

        return new Promise(function (resolve, reject) {
            var next = function () {
                var part = parts.shift();

                try {
                    found = readPart(canvas, shown, part, part.width, part.height);
                } catch (error) {
                    reject(error);

                    return;
                }

                if (found || !parts.length) {
                    resolve(found);
                } else {
                    window.setTimeout(next, 0);
                }
            };

            window.setTimeout(next, 0);
        });
    }

    function picture(source, why) {
        var free = function () {};

        return drawable(source).then(function (shown) {
            free = shown.free || free;

            return loadReader().then(function () {
                return readPicture(shown);
            });
        }).then(function (found) {
            return found || 'none';
        }, function (error) {
            if (error && (error.message === 'reader')) {
                return 'reader';
            }

            return (error && (error.name === 'SecurityError')) ? 'origin' : 'broken';
        }).then(function (found) {
            free();

            if (typeof found !== 'string') {
                return found;
            }

            if (why) {
                why(found);
            }

            return null;
        });
    }

    window.PgQrScan = { on: on, picture: picture };
}());
