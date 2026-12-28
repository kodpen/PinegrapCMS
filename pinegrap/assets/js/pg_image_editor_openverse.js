/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: the Photos mode of the Photo rail item, first on every
 * canvas: free photos, which need no key, then the ways a picture of one's
 * own comes in. The part Free photos holds a search field, four topics, the
 * photos as tiles in two columns with their creator's name under each (the
 * whole linked credit under one that asks for it), More photos, and "Made
 * using Openverse" while its photos are among them. When the mode first
 * opens with an empty field the first topic is pressed and its first eight
 * photos show as examples. Answers are kept in sessionStorage by word and
 * page (M.openverseKeep()), so opening the mode again asks nothing. A
 * refused search says so and keeps the photos already shown. Import's Free
 * photos row opens this mode with the focus in its search.
 *
 * The site searches (action free_photos) and the tiles show the sources'
 * small pictures. A picked photo is asked of the site by its id (action
 * free_photo). One the site may copy comes as its pixels and becomes a
 * picture layer with a data: address, kept by a save as the site's file
 * like any inserted picture. One to be shown from its own address stays
 * there, as a photo From Unsplash does. The layer keeps the photo's credit,
 * shown first in its panel. The browser asks no photo source itself.
 *
 * The model's OPENVERSE section holds the records, the mode's
 * states, the layer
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

    // A refusal with the site's own words, '' for none.
    function refused(answer) {
        var e = new Error('refused');

        e.told = (answer && (typeof answer.message === 'string')) ? answer.message : '';

        return e;
    }

    // A page of free photos the site found, read through the model.
    function ask(q, page) {
        return X.post({ action: 'free_photos', q: q, page: page }).then(function (r) {
            return r.json();
        }).then(function (answer) {
            if (!answer || (answer.status !== 'success')) {
                throw refused(answer);
            }

            return M.openverseList(answer);
        });
    }

    // A free photo by its id, asked of the site, as a picture of the canvas:
    // a promise of { src, w, h } and, for one shown from its own address,
    // photo, its fresh record.
    Editor.prototype.freePhoto = function (id) {
        var self = this;

        return X.post({ action: 'free_photo', id: id }).then(function (r) {
            if (r.ok && /^image\//.test(r.headers.get('Content-Type') || '')) {
                return r.blob().then(function (blob) { return self.readPicture(blob); });
            }

            return r.json().then(function (answer) {
                var p = (answer && (answer.status === 'success')) ? M.openverseRecord(answer.photo) : null;

                if (!p || !p.full) {
                    throw refused(answer);
                }

                return self.picture(p.full).then(function (img) {
                    return { src: p.full, w: img.naturalWidth || p.width, h: img.naturalHeight || p.height, photo: p };
                });
            });
        });
    };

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

    function set(st, fields) {
        Object.keys(fields).forEach(function (k) { st[k] = fields[k]; });
    }

    // Page `page` of the word asked: the first page replaces the tiles, a
    // next one adds to them. A kept answer is used without asking; an answer
    // to an older search is dropped.
    Editor.prototype.loadOpenverse = function (page) {
        var self = this, st = this.openverse, q = word(st), serial = ++st.serial, kept = M.openverseKept(store(st), q, page);

        set(st, kept ? M.openverseAnswered(st, page, kept) : M.openverseAsked(page));
        this.drawOpenverse();

        if (kept) {
            return;
        }

        ask(q, page).then(function (list) {
            M.openverseKeep(store(st), q, page, list);

            return M.openverseAnswered(st, page, list);
        }, function (e) {
            return M.openverseRefused(e && e.told);
        }).then(function (fields) {
            if (serial === st.serial) {
                set(st, fields);
                self.drawOpenverse();
            }
        });
    };

    // A change of the mode (M.openverseStep()): its fields set, the topics
    // marked, then the page it asks loaded or the state drawn.
    Editor.prototype.stepOpenverse = function (change) {
        var st = this.openverse, next = M.openverseStep(st, change), load = next.load;

        delete next.load;
        set(st, next);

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

    // The tiles, More photos and Openverse's name from the state, wherever
    // the panel shows them. The state's words (searching, nothing found, no
    // answer) stand above the tiles for a new search and below them for a
    // next page.
    Editor.prototype.drawOpenverse = function () {
        var self = this, st = this.openverse, grid = st.grid, had = document.activeElement, inGrid, tiles = {}, held = '', last = null, note;

        if (!grid) {
            return;
        }

        // The tile with the keyboard focus gives it to its new copy.
        inGrid = grid.contains(had);
        held = inGrid ? (had.getAttribute('data-photo') || '') : '';
        grid.textContent = '';
        grid.setAttribute('aria-busy', (st.status === 'searching') ? 'true' : 'false');

        st.photos.slice(0, st.limit).forEach(function (p) {
            var name = p.creator || t('openverseUnknown'), busy = (st.busy === p.id), tile;

            tile = el('button', { type: 'button', class: 'pgie-stkfile pgie-ovtile' + (busy ? ' pgie-busy' : ''), title: p.title || name, 'data-photo': p.id,
                'aria-label': (p.title ? p.title + ', ' : '') + name, 'aria-busy': busy ? 'true' : 'false', onclick: function () {
                    self.pickOpenverse(p);
                } }, [
                el('img', { src: p.thumb, alt: '', loading: 'lazy', decoding: 'async', draggable: 'false' }),
                p.creditRequired ? null : el('span', { class: 'pgie-ovname', text: name })
            ].filter(Boolean));

            tiles[p.id] = last = tile;
            // Its links cannot stand inside the button.
            grid.appendChild(p.creditRequired ? el('div', { class: 'pgie-ovcell' }, [tile, el('p', { class: 'pgie-note pgie-credit' }, credited(p))]) : tile);
        });

        if (st.status) {
            note = el('p', { class: 'pgie-note', text: (st.status === 'searching') ? t('openverseSearching') : (st.message || t(st.status)) });
            grid.insertBefore(note, (st.wanted > 1) ? null : grid.firstChild);
        }

        st.moreBtn.hidden = !M.openverseMoreOffered(st);
        st.madeBy.hidden = !M.openverseNamed(st);

        // More photos hides while the next page is asked: the last tile, just
        // before the new ones, takes its focus.
        if ((inGrid && held) || ((had === st.moreBtn) && st.moreBtn.hidden)) {
            last = tiles[held] || last;

            if (last) {
                last.focus({ preventScroll: true });
            }
        }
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
        var self = this, st = this.openverse, topics;
        // Words typed and not asked yet stand in the state, as a photo that
        // lands draws the panel again under them.
        var find = el('input', { type: 'search', class: 'pgie-input pgie-stkfind pgie-ovfind', value: (st.typed === null) ? st.search : st.typed, placeholder: t('openverseFind'), 'aria-label': t('openverseFind') });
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
            clearTimeout(st.timer);
            st.typed = null;
            find.value = '';
            self.stepOpenverse({ kind: 'topic', word: w });
        });
        find.addEventListener('input', function () {
            clearTimeout(st.timer);
            st.typed = find.value;
            st.timer = setTimeout(function () {
                var text = st.typed;

                st.typed = null;
                self.stepOpenverse({ kind: 'search', text: text });
            }, 500);
        });
        // Escape empties a filled field, as the browser does; every other key
        // reaches the editor, which keeps its letters out of a field itself
        // and saves on Ctrl+S.
        find.addEventListener('keydown', function (e) {
            if ((e.key === 'Escape') && find.value) {
                e.stopPropagation();
            }
        });

        st.grid = el('div', { class: 'pgie-stkfiles pgie-ovgrid', 'aria-live': 'polite' });
        st.moreBtn = el('button', { type: 'button', class: 'pgie-rowbtn pgie-ovmore', hidden: 'hidden', onclick: function () { self.moreOpenverse(); } }, [
            el('span', { text: t('openverseMore') }), icon('plus')
        ]);
        st.madeBy = el('p', { class: 'pgie-note', hidden: 'hidden', text: t('openverseMade') });
        st.find = find;
        st.mark = mark;

        body.classList.add('pgie-parts');
        body.appendChild(X.part(t('openversePart'), [find, topics, st.grid, st.moreBtn, st.madeBy, el('p', { class: 'pgie-note', text: t('openverseNote') })]));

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
        var fail = function (e) {
            if (!self.finished) {
                self.showMessage((e && e.told) || t('openversePlaceError'), true);
            }
        };

        return this.freePhoto(info.id).then(function (pic) {
            return self.picture(pic.src).then(function () { return pic; });
        }).then(function (pic) {
            var l = self.finished ? null : M.openverseLayer(pic.photo || info, pic.src, pic.w, pic.h, self.viewRect());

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
        this.openverse = { search: '', typed: null, timer: null, topic: '', page: 1, wanted: 1, serial: 0, photos: [], limit: 0, more: false, status: '', message: '', busy: '', started: false, before: '', memory: {},
            grid: null, moreBtn: null, madeBy: null, find: null, mark: null };
    });

    // A link of the credit, opened beside the editor; plain text without
    // an address.
    function link(href, text) {
        return href ? el('a', { href: href, target: '_blank', rel: 'noopener noreferrer', text: text }) : document.createTextNode(text);
    }

    // "Photo by {creator} on {source}": the creator linked to their page, the
    // source to the photo's.
    function credited(c) {
        return t('photoCredit').split(/(\{var:[12]\})/).map(function (part) {
            return (part === '{var:1}') ? link(c.creatorUrl, c.creator || t('openverseUnknown')) : ((part === '{var:2}') ? link(c.page, c.sourceName) : part);
        }).filter(function (part) { return part !== ''; });
    }

    // "Photo by {creator} via Openverse", then the licence and the original
    // page, each linked where the record gave an address; a photo of
    // another source by its names (credited()), then its licence.
    function creditLine(c) {
        if (c.sourceName) {
            return el('p', { class: 'pgie-note pgie-credit' }, credited(c).concat(' · ', link(c.licenseUrl, c.licenseName)));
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
