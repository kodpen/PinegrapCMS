/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: presenting a canvas's scenes, and their PDF. Present in the
 * top bar (a canvas with two scenes or more) fills the screen with one scene
 * at a time, letterboxed, playing its motion once and holding its end; a
 * click or tap, Space, the arrow keys, Page Up and Down or a swipe moves on
 * (moving forward plays the transition the scene arrives by), Home and End
 * go to the first and last, Escape leaves. A user who asked for less motion
 * sees each scene at rest.
 *
 * The bar at its foot (Previous, "{n} / {total}", Next, Play or Pause,
 * Options, Close) hides after the pointer rests three seconds and never
 * while one of its buttons has the keyboard's focus; P plays or pauses.
 * Playing holds a scene for its stay (M.presentStay()), a thin line on its
 * lower edge showing the time left, then moves on. The play options live
 * in the document as doc.present (M.presentOptions()): the Options card
 * changes them as one undo step, saved with the canvas.
 *
 * PDF joins Save animation's formats with two scenes or more: a page per
 * scene at rest, each a JPEG at the chosen size on white, written by
 * M.pdfFile() on the page (no worker: a page is one canvas encode).
 *
 * A part of window.PgImageEditor, bundled after pg_image_editor_scenes.js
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

    var Editor = X.Editor, M = X.M, t = X.t, el = X.el, icon = X.icon, button = X.button;
    // A presented scene is drawn at most this many pixels on its longest edge.
    var DRAW_MAX = 2560;
    // The Escape hint shows this long after Present opens.
    var HINT_MS = 3000;
    // A PDF page's JPEG quality; the bytes a page and the file add besides
    // its JPEG, for the estimate.
    var JPEG_QUALITY = 0.9, PDF_HEAD = 400, PDF_PAGE = 420;

    X.icons.p_present = 'M3 4h18v12H3zM12 16v4M8 20h8M10 7.5v5l4-2.5z';
    X.icons.p_prev = 'M15 6l-6 6 6 6';
    X.icons.p_next = 'M9 6l6 6-6 6';
    X.icons.p_options = 'M4 7h10M18 7h2M4 17h4M12 17h8M16 5v4M10 15v4';
    // The thin line's step while playing.
    var LINE_MS = 250;

    function reducedMotion() {
        return !!(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
    }

    // Whether node shows the keyboard's focus: a button clicked with the
    // mouse keeps the focus without showing it, and does not keep the bar.
    function focusShown(node) {
        try {
            return node.matches(':focus-visible');
        } catch (err) {
            return true;
        }
    }

    function now() {
        return (window.performance && performance.now) ? performance.now() : Date.now();
    }

    // ---- Present ----

    Editor.prototype.presentOffered = function () {
        return !!this.doc.artboard && (M.sceneCount(this.doc) > 1);
    };

    Editor.prototype.openPresent = function () {
        var self = this;

        if (!this.ready || this.saving || this.present || this.animBox || !this.presentOffered()) {
            return;
        }

        if (this.playing) {
            this.pause();
        }

        if (this.time !== null) {
            this.stopMotion(true);
        }

        var P = this.present = {
            index: M.sceneIndex(this.doc), count: M.sceneCount(this.doc), forward: false, start: 0, token: 0,
            still: reducedMotion(), back: document.activeElement, press: null, hintTimer: 0,
            playing: false, done: 0, armed: 0, playTimer: 0, lineTimer: 0, restTimer: 0, card: null
        };

        P.canvas = el('canvas', { class: 'pgie-pcanvas', 'aria-hidden': 'true' });
        // The count shows as "3 / 5"; a hidden line says "Scene 3 of 5".
        P.counter = el('span', { class: 'pgie-pcount', 'aria-hidden': 'true' });
        P.say = el('span', { class: 'pgie-psay', 'aria-live': 'polite' });
        P.prev = button('pgie-ibtn', t('presentPrev'), 'p_prev', function () { self.presentAct('prev'); });
        P.next = button('pgie-ibtn', t('presentNext'), 'p_next', function () { self.presentAct('next'); });
        P.play = button('pgie-ibtn', t('presentPlay'), 'play', function () { self.presentAct('play'); });
        P.play.setAttribute('aria-keyshortcuts', 'P');
        P.optionsBtn = button('pgie-ibtn', t('presentOptions'), 'p_options', function () { self.presentOptionsToggle(); });
        P.optionsBtn.setAttribute('aria-expanded', 'false');
        P.hint = el('p', { class: 'pgie-phint', text: t('presentLeave') });
        P.left = el('div', { class: 'pgie-pleft', 'aria-hidden': 'true', hidden: 'hidden' });
        P.bar = el('div', { class: 'pgie-pbar', role: 'group', 'aria-label': t('presentDialog') }, [
            P.prev, P.counter, P.next, P.play, P.optionsBtn, button('pgie-ibtn', t('presentClose'), 'close', function () { self.closePresent(); }), P.say
        ]);
        P.box = el('div', { class: 'pgie-present', role: 'dialog', 'aria-modal': 'true', 'aria-label': t('presentDialog'), tabindex: '-1' }, [P.canvas, P.left, P.hint, P.bar]);

        P.box.addEventListener('keydown', function (e) {
            var action = M.presentKey(e.key), onButton = e.target && (e.target.tagName === 'BUTTON');

            self.presentWake();

            // Tab goes round the bar and the Options card, never to the
            // editor's controls under Present.
            if ((e.key === 'Tab') && !e.ctrlKey && !e.metaKey && !e.altKey && self.trapTab) {
                self.trapTab(e);
                e.stopPropagation();
                return;
            }

            // The Options card keeps its keys; Escape closes it alone.
            if (P.card && P.card.contains(e.target)) {
                if ((e.key === 'Escape') || (e.key === 'Esc')) {
                    e.preventDefault();
                    self.presentOptionsToggle(false);
                }

                e.stopPropagation();
                return;
            }

            // A focused button takes its own Enter and Space.
            if (action && !(onButton && ((e.key === 'Enter') || (e.key === ' '))) && !e.ctrlKey && !e.metaKey && !e.altKey && !(e.repeat && (action === 'play'))) {
                e.preventDefault();

                if ((action === 'close') && P.card) {
                    self.presentOptionsToggle(false);
                } else {
                    self.presentAct(action);
                }
            }

            e.stopPropagation();
        });
        P.box.addEventListener('pointermove', function (e) {
            if (e.pointerType !== 'touch') {
                self.presentWake();
            }
        });
        P.box.addEventListener('focusin', function () { self.presentWake(); });
        // A press on the bar or the card is theirs: it never moves on.
        P.box.addEventListener('pointerdown', function (e) {
            var own = P.bar.contains(e.target) || (P.card && P.card.contains(e.target));

            self.presentWake();

            // A press beside the open card closes it and goes no further.
            if (P.card && !own) {
                self.presentOptionsToggle(false);
                own = true;
            }

            P.press = (e.button === 0) && !own ? { id: e.pointerId, x: e.clientX, y: e.clientY } : null;
        });
        P.box.addEventListener('pointerup', function (e) {
            var press = P.press;

            P.press = null;

            if (press && (press.id === e.pointerId)) {
                var g = M.presentGesture(e.clientX - press.x, e.clientY - press.y);

                if (g) {
                    self.presentAct(g === 'tap' ? 'next' : g);
                }
            }
        });
        P.box.addEventListener('pointercancel', function () { P.press = null; });

        // Leaving the browser's full screen (its own Escape) leaves Present.
        P.onFull = function () {
            if (P.full && (document.fullscreenElement !== P.box)) {
                self.closePresent();
            } else if (document.fullscreenElement === P.box) {
                P.full = true;
            }
        };
        P.onResize = function () { self.presentDraw(P.token); };
        document.addEventListener('fullscreenchange', P.onFull);
        window.addEventListener('resize', P.onResize);

        this.root.appendChild(P.box);
        P.box.focus({ preventScroll: true });

        try {
            if (P.box.requestFullscreen) {
                P.box.requestFullscreen().catch(function () { /* the box fills the window */ });
            }
        } catch (err) {
            // No Fullscreen API: the box fills the window.
        }

        P.hintTimer = setTimeout(function () { P.hint.classList.add('pgie-pgone'); }, HINT_MS);
        this.presentWake();
        this.presentPlayShow();

        function first() {
            if (self.present === P) {
                self.presentShow(P.index, false);

                // With "Play automatically", never for reduced motion.
                if (M.presentAutoStart(self.doc, P.still)) {
                    self.presentPlay(true);
                }
            }
        }

        this.layersReady().then(first, first);
    };

    Editor.prototype.closePresent = function () {
        var P = this.present;

        if (!P) {
            return;
        }

        this.present = null;
        P.token++;
        clearTimeout(P.hintTimer);
        clearTimeout(P.playTimer);
        clearInterval(P.lineTimer);
        clearTimeout(P.restTimer);
        document.removeEventListener('fullscreenchange', P.onFull);
        window.removeEventListener('resize', P.onResize);

        try {
            if ((document.fullscreenElement === P.box) && document.exitFullscreen) {
                document.exitFullscreen().catch(function () { /* already left */ });
            }
        } catch (err) {
            // Nothing to leave.
        }

        P.box.remove();

        // On a phone Present was opened from the head's menu, closed by now:
        // its button takes the focus, which would else fall to the page.
        var more = this.dialog.querySelector('.pg-doc-head-more-button');
        var to = M.presentBackTo(!!(P.back && !P.back.disabled && this.dialog.contains(P.back) && P.back.getClientRects().length),
            !!(more && more.getClientRects().length));

        ((to === 'back') ? P.back : ((to === 'more') ? more : this.stage)).focus({ preventScroll: true });
    };

    // A key, a button or a gesture: next, prev, first, last, play (or
    // pause) or close.
    Editor.prototype.presentAct = function (action) {
        var P = this.present;

        if (!P) {
            return;
        }

        if (action === 'play') {
            this.presentPlay(!P.playing);
            return;
        }

        var to = M.presentGo(P.index, P.count, action);

        if (to < 0) {
            this.closePresent();
        } else if (to !== P.index) {
            this.presentShow(to, to === P.index + 1);
        }
    };

    // Scene index from its start; forward plays the transition it arrives by.
    Editor.prototype.presentShow = function (index, forward) {
        var P = this.present;

        P.index = index;
        P.forward = forward;
        P.start = now();
        P.token++;
        P.counter.textContent = t('presentOf').replace('{n}', index + 1).replace('{total}', P.count);
        P.say.textContent = t('presentCount').replace('{n}', index + 1).replace('{count}', P.count);
        P.prev.disabled = (index === 0);
        P.next.disabled = (index >= P.count - 1);
        P.done = 0;

        if (P.playing) {
            this.presentArm();
        }

        this.presentDraw(P.token);
    };

    // Play (on true) or Pause. Play on the last scene without "Back to the
    // start" begins from the first.
    Editor.prototype.presentPlay = function (on) {
        var P = this.present;

        if (!P || (on === P.playing)) {
            return;
        }

        if (on) {
            var from = M.presentPlayFrom(P.index, P.count, M.presentOptions(this.doc).loop);

            P.playing = true;

            if (from !== P.index) {
                this.presentShow(from, false);
            } else {
                this.presentArm();
            }
        } else {
            P.done += now() - P.armed;
            this.presentStop();
        }

        this.presentPlayShow();
    };

    // The timers of a stay away; the line hidden.
    Editor.prototype.presentStop = function () {
        var P = this.present;

        P.playing = false;
        clearTimeout(P.playTimer);
        clearInterval(P.lineTimer);
        P.left.hidden = true;
    };

    // The Play button as Play or Pause.
    Editor.prototype.presentPlayShow = function () {
        var P = this.present, label = t(P.playing ? 'presentPause' : 'presentPlay');

        P.play.textContent = '';
        P.play.appendChild(icon(P.playing ? 'pause' : 'play'));
        P.play.title = label;
        P.play.setAttribute('aria-label', label);
    };

    // The shown scene's stay from what is done of it: a timer to move on,
    // the line stepping down the time left.
    Editor.prototype.presentArm = function () {
        var self = this, P = this.present, stay = M.presentStay(this.doc, P.index);

        clearTimeout(P.playTimer);
        clearInterval(P.lineTimer);
        P.armed = now();
        P.done = Math.min(P.done, stay);

        function line() {
            P.left.style.transform = 'scaleX(' + M.presentLeft(P.done + now() - P.armed, stay) + ')';
        }

        P.left.hidden = false;
        line();
        P.lineTimer = setInterval(line, LINE_MS);
        P.playTimer = setTimeout(function () {
            if (self.present !== P) {
                return;
            }

            var to = M.presentNext(P.index, P.count, M.presentOptions(self.doc).loop);

            if (to < 0) {
                P.done = 0;
                self.presentStop();
                self.presentPlayShow();
            } else {
                self.presentShow(to, to === P.index + 1);
            }
        }, stay - P.done);
    };

    // A move, a key or a touch brings the bar back; it hides again once
    // the pointer has rested, unless a button of it shows the focus or the
    // Options card is open.
    Editor.prototype.presentWake = function () {
        var self = this, P = this.present, woke = now();

        if (!P) {
            return;
        }

        P.bar.classList.remove('pgie-pgone');
        P.box.classList.remove('pgie-prest');
        clearTimeout(P.restTimer);

        function rest() {
            var active = document.activeElement, held = !!P.card || (P.bar.contains(active) && focusShown(active));

            if (self.present !== P) {
                return;
            }

            if (M.presentBarHides(now() - woke, held)) {
                P.bar.classList.add('pgie-pgone');
                P.box.classList.add('pgie-prest');
            } else {
                P.restTimer = setTimeout(rest, M.PRESENT_BAR_REST);
            }
        }

        P.restTimer = setTimeout(rest, M.PRESENT_BAR_REST);
    };

    // The Options card over the bar: open (on true), closed, or the other.
    Editor.prototype.presentOptionsToggle = function (on) {
        var P = this.present;

        if (!P) {
            return;
        }

        on = (on === undefined) ? !P.card : on;

        if (!on) {
            if (P.card) {
                var had = P.card.contains(document.activeElement);

                P.card.remove();
                P.card = null;
                P.optionsBtn.setAttribute('aria-expanded', 'false');

                if (had) {
                    P.optionsBtn.focus({ preventScroll: true });
                }
            }

            return;
        }

        if (!P.card) {
            P.card = el('div', { class: 'pgie-popts', role: 'dialog', 'aria-label': t('presentOptions') });
            P.box.appendChild(P.card);
            P.optionsBtn.setAttribute('aria-expanded', 'true');
        }

        this.presentOptionsFill();

        var first = P.card.querySelector('input, button');

        if (first) {
            first.focus({ preventScroll: true });
        }
    };

    // The card's three options from the document; a change is a change of
    // the document (one undo step), saved with the canvas's next save.
    Editor.prototype.presentOptionsFill = function () {
        var self = this, P = this.present, o = M.presentOptions(this.doc), card = P.card;
        var stays = el('div', { class: 'pgie-chips', role: 'radiogroup', 'aria-label': t('presentStay') });

        function set(patch) {
            var at = card.querySelector(':focus'), key = at ? at.getAttribute('data-opt') : null;

            self.change(function (doc) { M.presentOptionsSet(doc, patch); });

            if (self.present === P) {
                // A changed stay counts from what is done of the shown one.
                if (P.playing) {
                    P.done += now() - P.armed;
                    self.presentArm();
                }

                self.presentOptionsFill();

                var again = key ? card.querySelector('[data-opt="' + key + '"]') : null;

                if (again) {
                    again.focus({ preventScroll: true });
                }
            }
        }

        function toggle(key, label, note) {
            var box = el('input', { type: 'checkbox', role: 'switch', 'data-opt': key });

            box.checked = o[key];
            box.addEventListener('change', function () {
                var patch = {};

                patch[key] = box.checked;
                set(patch);
            });

            return el('div', { class: 'pgie-poptrow' }, [
                el('label', { class: 'pgie-check' }, [box, el('span', { text: label })]),
                el('p', { class: 'pgie-note', text: note })
            ]);
        }

        M.PRESENT_STAYS.forEach(function (v) {
            var on = (o.stay === v);

            stays.appendChild(el('button', {
                type: 'button', role: 'radio', class: 'pgie-chip' + (on ? ' on' : ''), 'aria-checked': on ? 'true' : 'false', 'data-opt': 'stay-' + v,
                text: (v === 'scene') ? t('presentStayScene') : t('presentStaySec').replace('{n}', v),
                onclick: function () { set({ stay: v }); }
            }));
        });

        card.textContent = '';
        card.appendChild(el('h2', { class: 'pgie-popthead', text: t('presentOptions') }));
        card.appendChild(toggle('auto', t('presentAuto'), t('presentAutoNote')));
        card.appendChild(el('div', { class: 'pgie-poptrow' }, [el('span', { class: 'pgie-poptname', text: t('presentStay') }), stays]));
        card.appendChild(toggle('loop', t('presentLoop'), t('presentLoopNote')));

        if (P.still) {
            card.appendChild(el('p', { class: 'pgie-note', role: 'note', text: t('presentReduced') }));
        }
    };

    // One frame of the shown scene, then the next one on the following
    // animation frame until the scene has reached its end; a resize or a
    // move to another scene starts a new run (token) and drops this one.
    Editor.prototype.presentDraw = function (token) {
        var self = this, P = this.present;

        if (!P || (token !== P.token)) {
            return;
        }

        if (P.busy) {
            P.again = true;
            return;
        }

        var out = M.saveSize(this.doc), box = P.box.getBoundingClientRect();
        var fit = M.presentFit(out.w, out.h, Math.max(1, box.width), Math.max(1, box.height));
        var dpr = Math.min(2, window.devicePixelRatio || 1), k = Math.min(dpr, DRAW_MAX / Math.max(fit.w, fit.h));
        var w = Math.max(1, Math.round(fit.w * k)), h = Math.max(1, Math.round(fit.h * k));
        var at = P.still ? { whole: null, local: null } : M.presentTime(this.doc, P.index, now() - P.start, P.forward);
        var duration = M.sceneList(this.doc)[P.index].duration;

        P.canvas.style.left = fit.x + 'px';
        P.canvas.style.top = fit.y + 'px';
        P.canvas.style.width = fit.w + 'px';
        P.canvas.style.height = fit.h + 'px';
        // The time left runs along the scene's lower edge.
        P.left.style.left = fit.x + 'px';
        P.left.style.top = (fit.y + fit.h - 3) + 'px';
        P.left.style.width = fit.w + 'px';
        P.busy = true;
        P.again = false;

        var drawing = (at.whole !== null) ? this.renderFrame(at.whole, w, h, P.canvas) : this.renderFrame(at.local, w, h, P.canvas, M.sceneView(this.doc, P.index));

        drawing.then(null, function () {}).then(function () {
            P.busy = false;

            if (self.present !== P) {
                return;
            }

            if (P.again || ((token === P.token) && (at.local !== null) && (at.local < duration))) {
                window.requestAnimationFrame(function () { self.presentDraw(P.token); });
            }
        });
    };

    // "Present" in the top bar, on a canvas with scenes.
    Editor.topItems.push(function () {
        var self = this;

        this.presentBtn = el('button', { type: 'button', class: 'pgie-btn pgie-presentbtn', title: t('presentTitle'), 'aria-label': t('presentTitle'), onclick: function () { self.openPresent(); } }, [
            icon('p_present'), el('span', { class: 'pgie-vlabel', text: t('present') })
        ]);
        this.presentBtn.hidden = true;

        return this.presentBtn;
    });

    Editor.views.push(function () {
        if (this.presentBtn) {
            this.presentBtn.hidden = !this.presentOffered();
        }
    });

    // ---- PDF ----

    // Save animation's job for a PDF (animJob() hands it over): every
    // scene at rest at the chosen size, on white, as a JPEG page; estimate
    // true answers the size from the middle scene's page. A canvas of one
    // scene (no doc.scenes) is one page: the Assistant's download offers it.
    Editor.prototype.pdfJob = function (set, estimate, progress) {
        var self = this, doc = this.doc, count = Math.max(1, M.sceneCount(doc)), size = M.animSize(M.saveSize(doc), set.edge, false);
        var canvas = document.createElement('canvas'), flat = document.createElement('canvas'), job = { cancelled: false, enc: null };

        job.cancel = function () {
            job.cancelled = true;

            if (job.reject) {
                job.reject(null);
            }
        };

        function page(i) {
            return self.renderFrame(null, size.w, size.h, canvas, M.sceneView(doc, i)).then(function () {
                var g;

                flat.width = size.w;
                flat.height = size.h;
                g = flat.getContext('2d');
                g.fillStyle = '#ffffff';
                g.fillRect(0, 0, size.w, size.h);
                g.drawImage(canvas, 0, 0);

                return new Promise(function (resolve, reject) {
                    flat.toBlob(function (blob) { return blob ? resolve(blob) : reject(new Error(t('animError'))); }, 'image/jpeg', JPEG_QUALITY);
                });
            }).then(function (blob) {
                return blob.arrayBuffer();
            }).then(function (buf) {
                return { jpeg: new Uint8Array(buf), w: size.w, h: size.h };
            });
        }

        job.promise = new Promise(function (resolve, reject) {
            var pages = [];

            job.reject = reject;
            progress('base', 0, count);

            function next(i) {
                if (job.cancelled) {
                    return null;
                }

                if (i >= count) {
                    progress('encode', count, count);
                    resolve(new Blob([M.pdfFile(pages)], { type: 'application/pdf' }));
                    return null;
                }

                return page(i).then(function (p) {
                    if (job.cancelled) {
                        return null;
                    }

                    pages.push(p);
                    self.animPreview(canvas);
                    progress('frames', i + 1, count);

                    return next(i + 1);
                });
            }

            self.layersReady().then(function () {
                if (estimate) {
                    return page(Math.floor(count / 2)).then(function (p) {
                        resolve({ bytes: M.animEstimate(PDF_HEAD, p.jpeg.length + PDF_PAGE, count), count: count, size: size });
                    });
                }

                progress('frames', 0, count);

                return next(0);
            }).then(null, reject);
        });

        return job;
    };

    Editor.inits.push(function () {
        this.present = null;
        this.presentBtn = null;
    });
}(window.PgImageEditor.parts));
