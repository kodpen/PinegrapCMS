/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: the Photos mode of the Photo rail item, first on every
 * canvas: free photos from Openverse, which needs no key, then the ways a
 * picture of one's own comes in. The part Free photos holds a search
 * field, four topics, the photos as tiles in two columns with their
 * creator's name under each, and More photos. When the mode first opens
 * with an empty field the first topic is pressed and its first eight
 * photos show as examples. Answers are kept in sessionStorage by word and
 * page (M.openverseKeep()), so opening the mode again asks nothing. Only
 * CC0 and public domain photos are asked for and kept (M.openverseList()).
 * Import's Free photos row opens this mode with the focus in its search.
 *
 * A picked photo's pixels are fetched from Openverse's own thumbnail proxy
 * at full size (it answers CORS; the plain thumbnail when the full size
 * fails) and become a picture layer with a data: address, kept by a save as
 * the site's file like any inserted picture. The layer keeps the record's
 * credit (title, creator, licence, original page), shown first in its
 * panel. The browser asks api.openverse.org itself, so the panel's built-in
 * content policy lists that host (waf_csp_policy()).
 *
 * The model's OPENVERSE section holds the addresses, the records, the layer
 * and the credit. A part of window.PgImageEditor bundled after Unsplash's
 * (docs/memory/ui/image-editor-parts.md).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, el = X.el, icon = X.icon;
    var t = function (key) { return X.t(key); };

    // A search's answer read through the model; a refusal names why (busy
    // for Openverse's rate limit).
    function ask(url) {
        return window.fetch(url, { headers: { Accept: 'application/json' }, credentials: 'omit' }).then(function (r) {
            if (!r.ok) {
                throw new Error((r.status === 429) ? 'busy' : 'error');
            }

            return r.json();
        }).then(M.openverseList);
    }

    // The photo's pixels as a picture file: the full size, else the plain
    // thumbnail.
    function pixels(info) {
        var get = function (url) {
            return window.fetch(url, { credentials: 'omit' }).then(function (r) {
                if (!r.ok) {
                    throw new Error('pixels');
                }

                return r.blob();
            }).then(function (blob) {
                if (!/^image\//.test(blob.type || '')) {
                    throw new Error('pixels');
                }

                return blob;
            });
        };

        return get(info.full).catch(function () { return get(info.thumb); });
    }

    X.icons.photos = X.icons.photos || X.icons.image;

    // The session's store of answers; a blocked sessionStorage keeps them
    // for this editor only.
    function store(st) {
        try {
            if (window.sessionStorage) {
                return window.sessionStorage;
            }
        } catch (e) {
            // Blocked site data: the memory below.
        }

        return {
            getItem: function (k) { return st.memory.hasOwnProperty(k) ? st.memory[k] : null; },
            setItem: function (k, v) { st.memory[k] = String(v); }
        };
    }

    // The word asked: the pressed topic, else the typed search.
    function word(st) {
        return st.topic || st.search.trim();
    }

    // Page `page` of the word asked; the first page replaces the tiles, a
    // next one adds to them. A kept answer is used without asking; an answer
    // to an older search is dropped.
    Editor.prototype.loadOpenverse = function (page) {
        var self = this, st = this.openverse, q = word(st), serial = ++st.serial, kept, url = M.openverseListUrl(q, page);

        if (page === 1) {
            st.photos = [];
            st.limit = 0;
            st.more = false;
        }

        st.status = url ? 'searching' : '';

        if (!url) {
            this.drawOpenverse();

            return;
        }

        kept = M.openverseKept(store(st), q, page);

        if (kept) {
            this.showOpenverse(kept, page);

            return;
        }

        this.drawOpenverse();
        ask(url).then(function (list) {
            M.openverseKeep(store(st), q, page, list);

            if (serial === st.serial) {
                self.showOpenverse(list, page);
            }
        }, function (e) {
            if (serial === st.serial) {
                st.status = (e && (e.message === 'busy')) ? 'openverseBusy' : 'openverseError';
                self.drawOpenverse();
            }
        });
    };

    // An answer joins the tiles: a topic's first page shows its first
    // examples, More photos the rest; a search shows its whole page.
    Editor.prototype.showOpenverse = function (list, page) {
        var st = this.openverse;

        st.photos = st.photos.concat(list.photos);
        st.more = list.more;
        st.page = page;
        st.status = st.photos.length ? '' : 'openverseNone';
        st.limit = ((page === 1) && st.topic) ? Math.min(M.OPENVERSE_EXAMPLES, st.photos.length) : st.photos.length;
        this.drawOpenverse();
    };

    // A change of the mode (M.openverseStep()): its fields set, the topics
    // marked, then the page it asks loaded or the state drawn.
    Editor.prototype.stepOpenverse = function (change) {
        var st = this.openverse, next = M.openverseStep(st, change), load = next.load;

        delete next.load;
        Object.keys(next).forEach(function (k) { st[k] = next[k]; });

        if (st.mark) {
            st.mark();
        }

        if (load) {
            this.loadOpenverse(load);
        } else {
            this.drawOpenverse();
        }
    };

    // More photos: the rest of the answer shown, else its next page, asked
    // again after a refusal.
    Editor.prototype.moreOpenverse = function () {
        this.stepOpenverse({ kind: 'more' });
    };

    // The tiles and More photos from the state, wherever the panel shows
    // them: the state's words in the tiles' place while searching, with
    // nothing found or no answer.
    Editor.prototype.drawOpenverse = function () {
        var self = this, st = this.openverse, grid = st.grid;

        if (!grid) {
            return;
        }

        grid.textContent = '';
        grid.setAttribute('aria-busy', (st.status === 'searching') ? 'true' : 'false');

        st.photos.slice(0, st.limit).forEach(function (p) {
            var name = p.creator || t('openverseUnknown'), busy = (st.busy === p.id);

            grid.appendChild(el('button', { type: 'button', class: 'pgie-stkfile pgie-ovtile' + (busy ? ' pgie-busy' : ''), title: p.title || name,
                'aria-label': (p.title ? p.title + ', ' : '') + name, 'aria-busy': busy ? 'true' : 'false', onclick: function () {
                    self.pickOpenverse(p);
                } }, [
                el('img', { src: p.thumb, alt: '', loading: 'lazy', decoding: 'async', draggable: 'false' }),
                el('span', { class: 'pgie-ovname', text: name })
            ]));
        });

        if (st.status) {
            grid.appendChild(el('p', { class: 'pgie-note', text: t((st.status === 'searching') ? 'openverseSearching' : st.status) }));
        }

        st.moreBtn.hidden = !M.openverseMoreOffered(st);
    };

    // A tile pressed: the photo placed and selected, the mode kept; the
    // tile is busy while its full size loads.
    Editor.prototype.pickOpenverse = function (p) {
        var self = this, st = this.openverse;

        // Another photo still loading: a tile pressed meanwhile adds
        // nothing.
        if (st.busy) {
            return;
        }

        st.busy = p.id;
        this.drawOpenverse();
        this.placeOpenverse(p).then(function () {
            st.busy = '';
            self.drawOpenverse();
        });
    };

    // The Photos mode: the part Free photos, then Your pictures.
    Editor.panels.photos = function (body) {
        var self = this, st = this.openverse, timer = null, topics;
        var find = el('input', { type: 'search', class: 'pgie-input pgie-stkfind pgie-ovfind', value: st.search, placeholder: t('openverseFind'), 'aria-label': t('openverseFind') });
        var rows = [];

        // Pressing a topic again keeps it; a typed search lifts it, an
        // emptied field presses it again.
        var mark = function () {
            Array.prototype.forEach.call(topics.children, function (b, i) {
                var on = (M.OPENVERSE_TOPICS[i] === st.topic);

                b.classList.toggle('on', on);
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
        };

        topics = this.wordRow(t('openverseTopics'), M.OPENVERSE_TOPICS.map(function (w) { return [w, t('openverseTopic' + w)]; }), st.topic, function (w) {
            clearTimeout(timer);
            find.value = '';
            self.stepOpenverse({ kind: 'topic', word: w });
        });
        find.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () {
                self.stepOpenverse({ kind: 'search', text: find.value });
            }, 500);
        });
        // The editor's letters stay out of the field.
        find.addEventListener('keydown', function (e) { e.stopPropagation(); });

        st.grid = el('div', { class: 'pgie-stkfiles pgie-ovgrid', 'aria-live': 'polite' });
        st.moreBtn = el('button', { type: 'button', class: 'pgie-rowbtn pgie-ovmore', hidden: 'hidden', onclick: function () { self.moreOpenverse(); } }, [
            el('span', { text: t('openverseMore') }), icon('plus')
        ]);
        st.find = find;
        st.mark = mark;

        body.classList.add('pgie-parts');
        body.appendChild(X.part(t('openversePart'), [find, topics, st.grid, st.moreBtn, el('p', { class: 'pgie-note', text: t('openverseNote') })]));

        rows.push(rowButton(t('importComputer'), 'image', function () { self.pickImports(); }));

        if (this.importApi()) {
            rows.push(rowButton(t('importSite'), 'photos', function () { self.openImportFiles(); }));
        }

        if (this.unsplashOffered && this.unsplashOffered()) {
            rows.push(rowButton(t('unsplashImport'), 'photo', function () { self.openUnsplash(); }));
        }

        body.appendChild(X.part(t('openverseYours'), rows));

        // The first opening with an empty field shows the first topic's
        // examples; later ones draw what was found, or ask a refused page
        // again.
        this.stepOpenverse({ kind: 'open' });
    };

    // A row button of the panel: its label, an icon at its end.
    function rowButton(label, name, onClick) {
        return el('button', { type: 'button', class: 'pgie-rowbtn', onclick: onClick }, [el('span', { text: label }), icon(name)]);
    }

    // Import's Free photos: the Photos mode, the focus in its search.
    Editor.prototype.openOpenverse = function () {
        var st = this.openverse;

        if (this.tool !== 'photos') {
            this.pickTool('photos');
        } else if (!this.sheetOpen || this.layersOpen) {
            // Photos shown already: its sheet opens, the layers list closes.
            this.sheetOpen = true;
            this.layersOpen = false;
            this.render();
        }

        if (st.find && this.root.contains(st.find)) {
            st.find.focus();
        }
    };

    // The picked photo as a selected picture layer in the middle of the
    // view, one undo step; the tool stays. A promise settled once it is
    // placed or refused. A dropped tile's photo lands on its drop point,
    // taken at the press; dropped on a photo frame it fills that frame,
    // credit and all, unless the frame is gone once the photo has loaded.
    Editor.prototype.placeOpenverse = function (info) {
        var self = this, under = this.frameUnderTile ? this.frameUnderTile() : null, drop = this.takeTileDrop();
        var fail = function () {
            if (!self.finished) {
                self.showMessage(t('openversePlaceError'), true);
            }
        };

        return pixels(info).then(function (blob) {
            return self.readPicture(blob);
        }).then(function (pic) {
            return self.picture(pic.src).then(function () { return pic; });
        }).then(function (pic) {
            var l = self.finished ? null : M.openverseLayer(info, pic.src, pic.w, pic.h, self.viewRect());

            if (!l) {
                fail();

                return;
            }

            if (under && self.layer(under.id)) {
                return self.frameFillFrom(under.id, l.src, { fileName: l.fileName, credit: l.credit, alt: l.alt });
            }

            self.addLayers([l], 0, drop);
        }).catch(fail);
    };

    // A photo placed from the panel comes selected with its handles, and a
    // press on the stage is Select's: it selects, moves and resizes a layer
    // while the mode stays, as the Sticker tool does. Without it the mode
    // had no press of its own, so a click on the photo did nothing.
    Editor.selectTools.push('photos');
    Editor.pointers.photos = Editor.pointers.select;

    // Offered where the rail has the Photos mode.
    Editor.importItems.push(function () {
        var self = this;

        return (this.tools.list.indexOf('photos') >= 0) ? [t('openverseImport'), function () { self.openOpenverse(); }] : null;
    });

    Editor.inits.push(function () {
        this.openverse = { search: '', topic: '', page: 1, serial: 0, photos: [], limit: 0, more: false, status: '', busy: '', started: false, before: '', memory: {},
            grid: null, moreBtn: null, find: null, mark: null };
    });

    // A link of the credit, opened beside the editor; plain text without
    // an address.
    function link(href, text) {
        return href ? el('a', { href: href, target: '_blank', rel: 'noopener noreferrer', text: text }) : document.createTextNode(text);
    }

    // "Photo by {creator} via Openverse", then the licence and the original
    // page, each linked where the record gave an address; a photo of
    // another source by its names, the source's linked to the photo's page.
    function creditLine(c) {
        if (c.sourceName) {
            return el('p', { class: 'pgie-note pgie-credit' }, t('photoCredit').split(/(\{var:[12]\})/).map(function (part) {
                return (part === '{var:1}') ? link(c.creatorUrl, c.creator || t('openverseUnknown')) : ((part === '{var:2}') ? link(c.page, c.sourceName) : part);
            }).concat(' · ', link(c.licenseUrl, c.licenseName)).filter(function (part) { return part !== ''; }));
        }

        var words = t('openverseCredit').split('{var:1}');
        var parts = [words[0], link(c.creatorUrl, c.creator || t('openverseUnknown')), words.slice(1).join(''), ' · ',
            link(c.licenseUrl, t((c.license === 'cc0') ? 'openverseCc0' : 'openversePdm'))];

        if (c.page) {
            parts.push(' · ', link(c.page, t('openversePage')));
        }

        return el('p', { class: 'pgie-note pgie-credit' }, parts.filter(function (part) { return part !== ''; }));
    }

    // The credit comes first in the panel of one picture layer that has one,
    // and of the frame a crop on the canvas made of it.
    ['image', 'frame'].forEach(function (type) {
        var own = Editor.layerTypes[type] && Editor.layerTypes[type].panel;

        if (!Editor.layerTypes[type]) {
            return;
        }

        Editor.layerTypes[type].panel = function (body, layers) {
            var credit = (layers.length === 1) ? M.openverseCredit(layers[0]) : null;

            if (credit) {
                body.appendChild(creditLine(credit));
            }

            if (own) {
                own.call(this, body, layers);
            }
        };
    });
}(window.PgImageEditor.parts));
