/**
 * Pinegrap - Enterprise Website Platform
 *
 * Visual Page Editor - the browser check of an assistant's proposal.
 *
 * A script, no model: the page as a proposal leaves it is drawn in a hidden
 * Preview frame of this window, and the runner tries it. With test steps
 * from the assistant it runs them (press, type, wait, read, seen, console),
 * each with a selector and a limit of time; without, it presses every menu,
 * tab, accordion, dialog and slider control once, submits each form empty
 * and measures what is wider than a phone screen. The Console's rows of the
 * page and the files that did not load are gathered beside each step's
 * result, and the whole is one object: the tool result the panel keeps on
 * the proposal (designer_ai.js, api.php designer/ai_check_save).
 *
 * Nothing leaves the page: a form's submit is stopped after the browser's
 * own validation, a link to another address is not followed, window.open,
 * alert, confirm and prompt answer nothing.
 *
 * Memory: docs/memory/designer/studio-assistant-browser-check.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */
(function () {
    'use strict';

    var LIMITS = {
        steps: 40,
        ms: 60000,
        stepMs: 3000,
        stepMaxMs: 10000,
        phone: 390,
        desk: 1280,
        rows: 30,
        loads: 20,
        wide: 6,
        text: 300
    };

    var KINDS = ['press', 'type', 'wait', 'read', 'seen', 'console'];

    // The controls tried without steps, in this order; each control once.
    var TRIES = [
        { kind: 'menu', sel: '.navbar-toggler, [data-bs-toggle="dropdown"]' },
        { kind: 'tab', sel: '[data-bs-toggle="tab"], [data-bs-toggle="pill"], [data-bs-toggle="list"], [role="tab"], '
            + '.nav-tabs a, .nav-tabs button, .nav-pills a, .nav-pills button', take: isTab },
        { kind: 'accordion', sel: '.accordion-button, [data-bs-toggle="collapse"]:not(.navbar-toggler)' },
        { kind: 'dialog', sel: '[data-bs-toggle="modal"], [data-bs-toggle="offcanvas"]' },
        { kind: 'slider', sel: '[data-bs-slide="next"], .carousel-control-next' }
    ];

    function cut(s, n) {
        s = String(s === null || s === undefined ? '' : s).replace(/\s+/g, ' ').trim();
        return s.length > n ? s.slice(0, n - 1) + '…' : s;
    }

    // The assistant's steps as the runner takes them: known kinds only, a
    // selector of at most 200 characters, typed text of at most 500, a
    // limit of time between 100 ms and 10 s, at most 40 steps. Pure.
    function cleanSteps(list) {
        var out = [];

        (Array.isArray(list) ? list : []).forEach(function (s) {
            if (!s || typeof s !== 'object' || out.length >= LIMITS.steps) {
                return;
            }

            var kind = String(s['do'] || s.kind || '');

            if (KINDS.indexOf(kind) === -1) {
                return;
            }

            var sel = cut(s.selector, 200);

            if (sel === '' && kind !== 'wait' && kind !== 'console') {
                return;
            }

            var ms = parseInt(s.ms, 10);
            ms = isNaN(ms) ? LIMITS.stepMs : Math.max(100, Math.min(LIMITS.stepMaxMs, ms));
            var step = { 'do': kind, selector: sel, ms: ms };

            if (kind === 'type') {
                step.text = String(s.text === undefined ? '' : s.text).slice(0, 500);
            }

            out.push(step);
        });

        return out;
    }

    // The script written first into the checked page's head: it keeps the
    // Console's rows and the failed loads apart from the editor's
    // (designer/designer-canvas-console-capture.md) and stops what would
    // leave the page. An element with an empty address asks for no file and
    // is no failed load, as in the Studio's Console (_sdConsoleHook()).
    function hookSource(max) {
        return '(function(){var K=window.__pgAiCheck={rows:[],loads:[],sent:[],links:0};var M=' + (max | 0) + ';' +
            'function s(v){try{return typeof v==="string"?v:(v instanceof Error?v.name+": "+v.message:JSON.stringify(v));}catch(e){return String(v);}}' +
            'function at(){var t=String((new Error()).stack||"").split("\\n");for(var i=0;i<t.length;i++){var m=t[i].match(/([^\\s(@\\/]+:\\d+)(:\\d+)?\\)?$/);if(m&&!/__pgaicheck/.test(t[i]))return m[1];}return "";}' +
            'function row(l,t,w){if(K.rows.length<M)K.rows.push({level:l,text:String(t).slice(0,300),where:w||""});}' +
            '["log","info","warn","error"].forEach(function(l){var o=console[l];console[l]=function(){var a=[];for(var i=0;i<arguments.length;i++)a.push(s(arguments[i]));row(l,a.join(" "),at());return o.apply(console,arguments);};});' +
            'window.addEventListener("error",function(e){var t=e.target;if(t&&t!==window&&t.tagName){var g=t.getAttribute(t.src===undefined?"href":"src");if(!t.currentSrc&&g!==null&&!g.trim())return;if(K.loads.length<M)K.loads.push({url:String(t.src||t.href||"").slice(0,300),status:0});return;}' +
            'row("error",e.message||"Error",(e.filename?String(e.filename).split("/").pop():"")+(e.lineno?":"+e.lineno:""));},true);' +
            'window.addEventListener("unhandledrejection",function(e){row("error",s(e.reason),"");});' +
            'try{new PerformanceObserver(function(l){l.getEntries().forEach(function(x){if(x.responseStatus>=400&&K.loads.length<M)K.loads.push({url:String(x.name).slice(0,300),status:x.responseStatus});});}).observe({type:"resource",buffered:true});}catch(e){}' +
            'window.addEventListener("submit",function(e){e.preventDefault();e.stopImmediatePropagation();K.sent.push(e.target);},true);' +
            'document.addEventListener("click",function(e){var a=e.target&&e.target.closest?e.target.closest("a[href]"):null;if(!a||a.hasAttribute("data-bs-toggle")||a.hasAttribute("data-bs-slide"))return;' +
            'var h=a.getAttribute("href")||"";if(h.charAt(0)!=="#"){e.preventDefault();K.links++;}},true);' +
            'window.open=function(){return null;};window.alert=function(){};window.confirm=function(){return false;};window.prompt=function(){return null;};' +
            '})();\n//# sourceURL=__pgaicheck.js';
    }

    // The page with the hook as its first script. Pure.
    function withHook(html, max) {
        var tag = '<script>' + hookSource(max || LIMITS.rows) + '</script>';
        var m = /<head(\s[^>]*)?>/i.exec(html);

        return m ? html.slice(0, m.index + m[0].length) + tag + html.slice(m.index + m[0].length) : tag + html;
    }

    // What the card and the assistant read: the clicks, and each thing to
    // look at by kind. Pure.
    function summarize(res) {
        var bad = [];

        (res.tries || []).concat(res.steps || []).forEach(function (t) {
            if (t && t.ok === false) {
                bad.push(t);
            }
        });

        var errors = (res.rows || []).filter(function (r) { return r.level === 'error'; }).length;

        return {
            clicks: res.clicks || 0,
            errors: errors,
            failed: bad.length,
            loads: (res.loads || []).length,
            wide: (res.wide || []).length,
            things: bad.length + (errors ? 1 : 0) + ((res.loads || []).length ? 1 : 0) + ((res.wide || []).length ? 1 : 0) + (res.stopped ? 1 : 0)
        };
    }

    // One row a file that did not load: the status the resource list
    // gives is kept over the bare error event of the same address. Pure.
    function uniqueLoads(list) {
        var out = [];
        var at = {};

        (list || []).forEach(function (l) {
            if (at[l.url] === undefined) {
                at[l.url] = out.length;
                out.push(l);
            } else if (l.status && !out[at[l.url]].status) {
                out[at[l.url]] = l;
            }
        });

        return out;
    }

    function sleep(ms) {
        return new Promise(function (resolve) { setTimeout(resolve, ms); });
    }

    // An element's short name for a line: its words, else its label, else
    // its tag and first class.
    function labelOf(el) {
        var words = cut(el.getAttribute('aria-label') || el.textContent || el.getAttribute('title') || '', 40);

        return words || nameOf(el);
    }

    function nameOf(el) {
        var cls = String(el.getAttribute('class') || '').trim().split(/\s+/)[0];

        return el.tagName.toLowerCase() + (el.id ? '#' + el.id : (cls ? '.' + cls : ''));
    }

    function seen(el) {
        if (!el || !el.getClientRects().length) {
            return false;
        }

        var cs = el.ownerDocument.defaultView.getComputedStyle(el);

        return cs.visibility !== 'hidden' && parseFloat(cs.opacity || '1') > 0.01;
    }

    // Is a control of a tab list a tab: not a link that leads to a page or to
    // a place on this one, nor a menu, a slider's dot, a form's button or one
    // that is switched off. Pure but for the element.
    function isTab(el) {
        var toggle = el.getAttribute('data-bs-toggle');

        if (el.disabled || el.getAttribute('aria-disabled') === 'true' || /(^|\s)disabled(\s|$)/.test(el.getAttribute('class') || '')) {
            return false;
        }

        if (toggle) {
            return /^(tab|pill|list)$/.test(toggle);
        }

        if (el.hasAttribute('data-bs-slide-to') || el.hasAttribute('data-bs-slide') || (el.tagName === 'BUTTON' && el.type === 'submit' && el.form)) {
            return false;
        }

        return el.tagName !== 'A' || /^\s*(#?\s*$|javascript:)/i.test(el.getAttribute('href') || '');
    }

    // The element a control acts on: its target, the menu beside it, or
    // the slider it moves.
    function targetOf(el, doc) {
        var sel = el.getAttribute('data-bs-target') || ((el.tagName === 'A') ? el.getAttribute('href') : '') || '';
        var t = null;

        if (sel && sel.charAt(0) === '#' && sel.length > 1) {
            try { t = doc.querySelector(sel); } catch (e) { t = null; }
        }

        if (!t && el.getAttribute('data-bs-toggle') === 'dropdown') {
            t = el.parentElement ? el.parentElement.querySelector('.dropdown-menu') : null;
        }

        if (!t && (el.hasAttribute('data-bs-slide') || el.classList.contains('carousel-control-next'))) {
            t = el.closest('.carousel');
        }

        return t;
    }

    // What a press should change: the control's state, its target's class
    // and display, a slider's active item.
    function stateOf(el, t) {
        var parts = [el.getAttribute('aria-expanded') || '', el.className];

        if (t) {
            var active = t.querySelector('.carousel-item.active');
            parts.push(t.className, t.ownerDocument.defaultView.getComputedStyle(t).display,
                active ? Array.prototype.indexOf.call(active.parentNode.children, active) : -1);
        }

        return JSON.stringify(parts);
    }

    function press(el) {
        try { el.scrollIntoView({ block: 'center' }); } catch (e) {}
        el.click();
    }

    // The frame, drawn hidden from the person beside the editor at a
    // desk's width; sandboxed so it cannot move the editor's window.
    function frameFor(html) {
        return new Promise(function (resolve, reject) {
            var f = document.createElement('iframe');
            var url = URL.createObjectURL(new Blob([html], { type: 'text/html' }));
            var done = false;

            f.setAttribute('sandbox', 'allow-scripts allow-same-origin allow-forms');
            f.setAttribute('aria-hidden', 'true');
            f.setAttribute('tabindex', '-1');
            f.style.cssText = 'position:fixed;left:-12000px;top:0;width:' + LIMITS.desk + 'px;height:900px;border:0;opacity:0;pointer-events:none;';
            f.addEventListener('load', function () {
                if (done) {
                    return;
                }

                done = true;
                URL.revokeObjectURL(url);
                var w = f.contentWindow;
                var fonts = (w && w.document.fonts && w.document.fonts.ready) ? w.document.fonts.ready : Promise.resolve();

                Promise.race([fonts, sleep(3000)]).then(function () { return sleep(300); }).then(function () { resolve(f); });
            });
            setTimeout(function () {
                if (!done) {
                    done = true;
                    reject(new Error('load'));
                }
            }, 15000);
            f.src = url;
            document.body.appendChild(f);
        });
    }

    // A tab whose pane is not on the page, or that no Bootstrap toggle works:
    // it passes when the press changes the page, which the page's own script
    // may do. What changes by itself is watched first and left out. A
    // Bootstrap tab with no pane moves its mark in the list and no more, so
    // for one a change has to be outside its list. One already chosen has
    // nothing to change and is not judged.
    function tryBareTab(el, t, doc, out) {
        var list = el.hasAttribute('data-bs-toggle') ? (el.closest('[role="tablist"], .nav, .list-group') || el) : null;
        var chosen = /(^|\s)active(\s|$)/.test(el.getAttribute('class') || '') || el.getAttribute('aria-selected') === 'true';
        var noise = [];
        var pressed = false;
        var changed = false;
        var label = labelOf(el);
        var watch = new doc.defaultView.MutationObserver(function (rows) {
            rows.forEach(function (m) {
                if (!pressed) {
                    noise.push(m.target);
                } else if (noise.indexOf(m.target) === -1 && !(list && list.contains(m.target))) {
                    changed = true;
                }
            });
        });

        try { el.scrollIntoView({ block: 'center' }); } catch (e) {}
        watch.observe(doc.documentElement, { subtree: true, childList: true, attributes: true, characterData: true });

        return sleep(450).then(function () {
            pressed = true;
            press(el);
            out.clicks++;

            return sleep(450);
        }).then(function () {
            watch.disconnect();

            if (changed || !chosen) {
                out.tries.push({ kind: 'tab', label: label, ok: changed });
            } else if (t) {
                out.tries.push({ kind: 'tab', label: label, ok: seen(t) });
            }
        });
    }

    // One try of a control: pressed, judged by what changed, then put back
    // (a menu or a section closed again, a dialog dismissed).
    function tryOne(kind, el, doc, out) {
        var t = targetOf(el, doc);

        if (kind === 'tab' && (!t || !el.hasAttribute('data-bs-toggle'))) {
            return tryBareTab(el, t || doc.getElementById(el.getAttribute('aria-controls') || ''), doc, out);
        }

        var before = stateOf(el, t);
        // A tab already showing its pane changes nothing when pressed: it
        // passes when the pane is still seen.
        var shown = kind === 'tab' && t && seen(t) && /(^|\s)active(\s|$)/.test(el.className);

        press(el);
        out.clicks++;

        return sleep(kind === 'slider' ? 800 : 450).then(function () {
            var ok = shown ? seen(t) : stateOf(el, t) !== before;
            out.tries.push({ kind: kind, label: labelOf(el), ok: ok });

            if (!ok || kind === 'tab' || kind === 'slider') {
                return null;
            }

            if (kind === 'dialog') {
                var shut = t ? t.querySelector('[data-bs-dismiss]') : null;

                if (shut) {
                    press(shut);
                    out.clicks++;
                } else {
                    doc.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
                }
            } else {
                press(el);
                out.clicks++;
            }

            return sleep(450);
        });
    }

    // Each form submitted as it is drawn, empty: the browser's own
    // validation answers first, the hook stops what it lets through.
    function tryForms(doc, K, out, left) {
        var forms = Array.prototype.slice.call(doc.forms || []).filter(seen).slice(0, Math.max(0, left));

        forms.forEach(function (form) {
            var invalid = Array.prototype.slice.call(form.elements).filter(function (f) { return f.willValidate && !f.checkValidity(); });
            var sent = K.sent.length;

            try {
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
                }
            } catch (e) {}

            var first = invalid[0];
            var name = first ? cut((first.labels && first.labels[0] ? first.labels[0].textContent : '') || first.getAttribute('placeholder') || first.name || first.type, 40) : labelOf(form);

            out.tries.push({ kind: 'form', label: name, ok: true, refused: invalid.length > 0 && K.sent.length === sent });
        });
    }

    // What is wider than the phone's screen once the frame is that narrow:
    // the outermost elements past its right edge, a scroller's inside left
    // out.
    function measureWide(doc, width) {
        var w = doc.defaultView;
        var list = [];

        if (doc.documentElement.scrollWidth <= width + 1) {
            return list;
        }

        var all = doc.body ? doc.body.getElementsByTagName('*') : [];

        for (var i = 0; i < all.length && list.length < LIMITS.wide; i++) {
            var el = all[i];
            var r = el.getBoundingClientRect();

            if (r.right <= width + 1 || r.width === 0 || !seen(el)) {
                continue;
            }

            if (list.some(function (x) { return x.el.contains(el); })) {
                continue;
            }

            var p = el.parentElement;
            var inScroller = false;

            while (p && p !== doc.body) {
                var ox = w.getComputedStyle(p).overflowX;

                if (ox === 'auto' || ox === 'scroll' || ox === 'hidden' || ox === 'clip') {
                    inScroller = true;
                    break;
                }

                p = p.parentElement;
            }

            if (!inScroller && w.getComputedStyle(el).position !== 'fixed') {
                list.push({ el: el, sel: nameOf(el), w: Math.round(r.right) });
            }
        }

        return list.map(function (x) { return { sel: x.sel, w: x.w }; });
    }

    // One of the assistant's steps.
    function runStep(step, doc, K, out) {
        var started = Date.now();
        var line = { 'do': step['do'], selector: step.selector, ok: true, said: '' };
        var find = function () {
            try { return step.selector ? doc.querySelector(step.selector) : null; } catch (e) { return null; }
        };
        var until = function (test) {
            return new Promise(function (resolve) {
                (function look() {
                    if (test()) {
                        resolve(true);
                    } else if (Date.now() - started >= step.ms) {
                        resolve(false);
                    } else {
                        setTimeout(look, 100);
                    }
                })();
            });
        };
        var finish = function () {
            line.ms = Date.now() - started;
            out.steps.push(line);
        };

        if (step['do'] === 'console') {
            line.said = String(K.rows.length);
            finish();
            return Promise.resolve();
        }

        if (step['do'] === 'wait' && !step.selector) {
            return sleep(step.ms).then(finish);
        }

        return until(function () {
            var el = find();
            return step['do'] === 'seen' || step['do'] === 'wait' ? seen(el) : !!el;
        }).then(function (found) {
            var el = find();

            if (!found) {
                line.ok = false;
                line.said = el ? 'not seen' : 'not found';
                return finish();
            }

            if (step['do'] === 'press') {
                press(el);
                out.clicks++;
                return sleep(300).then(finish);
            }

            if (step['do'] === 'type') {
                el.focus();
                el.value = step.text;
                el.dispatchEvent(new Event('input', { bubbles: true }));
                el.dispatchEvent(new Event('change', { bubbles: true }));
                return sleep(150).then(finish);
            }

            if (step['do'] === 'read') {
                line.said = cut(('value' in el && el.tagName !== 'BUTTON') ? el.value : el.textContent, 200);
            }

            return finish();
        });
    }

    // Runs the check. opts: html (the page as the Preview draws it), steps
    // (the assistant's, optional), progress(done, total) (optional), ms (its
    // time when shorter than the usual).
    // Answers the result; it never refuses: a page that could not be drawn
    // answers drawn false.
    function run(opts) {
        var steps = cleanSteps(opts.steps);
        var started = Date.now();
        var out = { v: 1, drawn: false, given: steps.length > 0, clicks: 0, tries: [], steps: [], rows: [], loads: [], wide: [], links: 0, stopped: false, ms: 0 };
        var frame = null;
        var tell = typeof opts.progress === 'function' ? opts.progress : function () {};
        var late = function () { return Date.now() - started > (opts.ms || LIMITS.ms); };

        return frameFor(withHook(String(opts.html || ''), LIMITS.rows)).then(function (f) {
            frame = f;
            out.drawn = true;
            var w = f.contentWindow;
            var doc = w.document;
            var K = w.__pgAiCheck || { rows: [], loads: [], sent: [], links: 0 };
            var jobs = [];

            if (steps.length) {
                steps.forEach(function (s) { jobs.push(function () { return runStep(s, doc, K, out); }); });
            } else {
                var used = [];

                TRIES.forEach(function (kind) {
                    Array.prototype.slice.call(doc.querySelectorAll(kind.sel)).forEach(function (el) {
                        if (used.indexOf(el) === -1 && seen(el) && (!kind.take || kind.take(el))) {
                            used.push(el);
                            jobs.push(function () { return tryOne(kind.kind, el, doc, out); });
                        }
                    });
                });
                jobs = jobs.slice(0, LIMITS.steps - 1);
                jobs.push(function () { tryForms(doc, K, out, LIMITS.steps - jobs.length); return sleep(200); });
            }

            var total = jobs.length;
            var chain = Promise.resolve();

            jobs.forEach(function (job, i) {
                chain = chain.then(function () {
                    if (late()) {
                        out.stopped = true;
                        return null;
                    }

                    tell(i, total);
                    return job();
                });
            });

            return chain.then(function () {
                if (steps.length || late()) {
                    return null;
                }

                f.style.width = LIMITS.phone + 'px';
                return sleep(400).then(function () { out.wide = measureWide(doc, LIMITS.phone); });
            }).then(function () {
                out.rows = K.rows.slice(0, LIMITS.rows);
                out.loads = uniqueLoads(K.loads).slice(0, LIMITS.loads);
                out.links = K.links;
            });
        }).catch(function () {
            out.stopped = out.stopped || late();
        }).then(function () {
            if (frame && frame.parentNode) {
                frame.parentNode.removeChild(frame);
            }

            out.ms = Date.now() - started;
            tell(1, 1);
            return out;
        });
    }

    window.PgAiCheck = { run: run, cleanSteps: cleanSteps, withHook: withHook, summarize: summarize, uniqueLoads: uniqueLoads, LIMITS: LIMITS };
})();
