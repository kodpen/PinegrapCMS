/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: versions: the saves of a file, opened, restored or deleted.
 *
 * A part of window.PgImageEditor, bundled after pg_image_editor.js
 * (pg_js_bundles()); it hangs its code on the editor through
 * PgImageEditor.parts (docs/memory/ui/image-editor-parts.md).
 *
 * Opening a file whose newest save kept its document loads the version that
 * document was drawn on (action picture) with the document, so layers and
 * texts edit again; a save names that version (base). The drawer in the
 * panel lists the versions (action versions): preview, restore, delete.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, t = X.t, el = X.el, button = X.button, config = X.config;

    X.icons.history = 'M4 12a8 8 0 1 0 2.4-5.7M4 4.5v3.8h3.8M12 8v4.5l3 1.8';

    // Bytes of a version's picture as an address the stage can draw (a blob
    // URL is the page's own origin, so a save may read it back from a canvas).
    function fetchPicture(fileId, versionId) {
        var cfg = config();

        return fetch(cfg.api, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ token: cfg.token || '', action: 'picture', file_id: fileId, version_id: versionId })
        }).then(function (res) {
            var type = res.headers.get('Content-Type') || '';

            if (!res.ok || (type.indexOf('image/') !== 0)) {
                throw new Error('picture');
            }

            return res.blob();
        }).then(function (blob) {
            return URL.createObjectURL(blob);
        });
    }

    Editor.inits.push(function () {
        // The version the document is drawn on (0: the file as it is), how
        // many the file has, the drawer, a preview over the stage and the
        // file a restore wrote.
        this.versionBase = 0;
        this.versionCount = 0;
        this.versionsOpen = false;
        this.versionList = null;
        this.versionAsk = 0;
        this.versionPreview = null;
        this.versionUrls = [];
        this.restoredFile = null;
        // The newest version_no the canvas was opened on or last saved as
        // (0: none known, the save goes on over whatever is newest).
        this.fileVersion = 0;
    });

    // A file in the File Manager, saved through the API: the only kind with
    // versions.
    Editor.prototype.hasVersions = function () {
        return !!this.opts.fileId && (this.saveMode !== 'callback') && !this.tools.mini && !!config().api;
    };

    Editor.topItems.push(function () {
        var self = this;

        if (!this.hasVersions()) {
            return null;
        }

        this.versionCountEl = el('span', { class: 'pgie-vcount' });
        this.versionsBtn = el('button', { type: 'button', class: 'pgie-btn pgie-vbtn', 'aria-pressed': 'false', title: t('versions'), onclick: function () { self.toggleVersions(); } }, [
            X.icon('history'), el('span', { class: 'pgie-vlabel', text: t('versions') }), this.versionCountEl
        ]);
        this.renderVersionCount();

        return this.versionsBtn;
    });

    Editor.prototype.renderVersionCount = function () {
        if (this.versionCountEl) {
            this.versionCountEl.textContent = this.versionCount ? String(this.versionCount) : '';
            this.versionCountEl.hidden = !this.versionCount;
        }
    };

    // The open answer: the newest save's document on its version, else the
    // file as it is.
    var openFile = Editor.prototype.openFile;

    Editor.prototype.openFile = function (r) {
        var self = this, doc = (r.base && !this.opts.src) ? M.versionOpenDoc(r.doc, this.opts.fileId) : null;

        this.versionCount = Number(r.versions) || 0;
        this.renderVersionCount();

        if (!doc) {
            this.versionBase = 0;
            openFile.call(this, r);
            return;
        }

        fetchPicture(this.opts.fileId, r.base).then(function (url) {
            self.versionUrls.push(url);
            self.versionBase = Number(r.base);
            self.doc = doc;
            self.layersDirty = true;
            self.loadImage(url);
        }, function () {
            // The version could not be read: the file opens as it is, its
            // layers drawn in.
            self.versionBase = 0;
            openFile.call(self, r);
        });
    };

    Editor.saveHooks.push(function (body, mode) {
        if ((mode === 'replace') || (mode === 'copy')) {
            body.base = this.versionBase;
        }

        // A canvas written over its file names the version it was made
        // against: the server refuses it when another one is newest.
        if ((mode === 'replace') && this.doc.artboard && this.fileVersion) {
            body.after = this.fileVersion;
        }
    });

    // The version a save over the file (or a new file the canvas goes on
    // in) answered is the one the next save is made against. A copy beside
    // it leaves the open file's version as it was.
    Editor.keptHooks.push(function (result, mode) {
        var file = result.file || {};

        if (((mode === 'replace') || (mode === 'new')) && (file.version !== undefined)) {
            this.fileVersion = Number(file.version) || 0;
        }
    });

    // A photo saved over its file with the canvas left open: a save drawn on
    // the file itself (base 0) kept the pixels it wrote over as a version,
    // and the file holds the edits now, so the next save is drawn on that
    // version (the server's open answer names it), else the edits would go
    // in twice. Without one (no versions kept) the saved file opens afresh.
    // A save drawn on a version stays on it.
    Editor.keptHooks.push(function (result, mode) {
        var self = this;

        this.restoredFile = null;

        // The save is a version more: the count and the drawer follow.
        if ((mode === 'replace') && this.versionCountEl && this.hasVersions()) {
            this.loadVersions();
        }

        if ((mode !== 'replace') || this.versionBase || this.doc.artboard || this.svgFileId || this.opts.src || !this.hasVersions()) {
            return;
        }

        this.keepPending = true;
        this.request({ action: 'open', file_id: this.opts.fileId }).then(function (r) {
            if (self.finished) {
                return;
            }

            if (r && (r.status === 'success') && Number(r.base) && r.doc) {
                self.versionBase = Number(r.base);
                self.versionCount = Number(r.versions) || 0;
                self.renderVersionCount();
                self.keptDone();
                return;
            }

            self.keptReopen(r);
        }, function () {
            self.keptReopen(null);
        });
    });

    // The saved file opened afresh: its pixels, a new history.
    Editor.prototype.keptReopen = function (r) {
        if (this.finished) {
            return;
        }

        this.keepPending = false;
        this.setSaving(false);

        if (r && (r.status === 'success') && r.file) {
            this.reopen({ url: r.file.url, versions: r.versions, doc: r.doc, base: r.base });
            this.showMessage(t('saved'));
            return;
        }

        // Not read again: the canvas closes on the save rather than draw
        // the edits twice.
        this.finish(this.savedResult);
    };

    Editor.prototype.toggleVersions = function (open) {
        open = (open === undefined) ? !this.versionsOpen : open;
        this.versionsOpen = open;
        this.versionAsk = 0;
        this.endVersionPreview();

        if (this.versionsBtn) {
            this.versionsBtn.classList.toggle('on', open);
            this.versionsBtn.setAttribute('aria-pressed', open ? 'true' : 'false');
        }

        if (open) {
            this.versionsTool = this.tool;
            this.sheetOpen = true;
            this.loadVersions();
        }

        this.render();
    };

    Editor.prototype.loadVersions = function () {
        var self = this;

        this.versionList = null;
        this.request({ action: 'versions', file_id: this.opts.fileId }).then(function (r) {
            self.versionList = (r && (r.status === 'success')) ? r : { error: (r && r.message) || t('versionsError') };

            if (r && r.versions) {
                self.versionCount = r.versions.length;
                self.renderVersionCount();
            }

            if (self.versionsOpen) {
                self.renderPanel();
            }
        }, function () {
            self.versionList = { error: t('versionsError') };

            if (self.versionsOpen) {
                self.renderPanel();
            }
        });
    };

    // The drawer takes the panel while it is open; picking a tool closes it.
    var renderPanel = Editor.prototype.renderPanel;

    Editor.prototype.renderPanel = function () {
        if (this.versionsOpen && (this.tool !== this.versionsTool)) {
            this.versionsOpen = false;
            this.endVersionPreview();

            if (this.versionsBtn) {
                this.versionsBtn.classList.remove('on');
                this.versionsBtn.setAttribute('aria-pressed', 'false');
            }
        }

        if (!this.versionsOpen || !this.panel) {
            renderPanel.call(this);
            return;
        }

        var self = this, body = el('div', { class: 'pgie-pb pgie-versions' });

        this.panel.textContent = '';
        this.panel.setAttribute('aria-label', t('versions'));
        this.panel.appendChild(el('div', { class: 'pgie-ph' }, [
            el('h2', { text: t('versions') }),
            el('div', { class: 'pgie-grow' }),
            button('pgie-ibtn sm', t('closePanel'), 'close', function () { self.toggleVersions(false); })
        ]));
        body.appendChild(el('p', { class: 'pgie-vintro', text: t('versionsIntro') }));

        if (!this.versionList) {
            body.appendChild(el('p', { class: 'pgie-vnote', role: 'status', text: t('loading') }));
        } else if (this.versionList.error) {
            body.appendChild(el('p', { class: 'pgie-vnote pgie-error', role: 'alert', text: this.versionList.error }));
        } else if (!this.versionList.versions.length) {
            body.appendChild(el('p', { class: 'pgie-vnote', text: t('versionsNone') }));
        } else {
            var list = el('ul', { class: 'pgie-vlist' });

            this.versionList.versions.forEach(function (v) {
                list.appendChild(self.versionRow(v, self.versionList.restore));
            });
            body.appendChild(list);
            body.appendChild(el('p', { class: 'pgie-vnote', text: t('versionsKeep') }));
        }

        this.panel.appendChild(body);
    };

    // Delete as the server allows it, except on the version the open
    // document is drawn on: every save, a copy too, renders from that row,
    // and the server refuses a base that is gone, so the work on the canvas
    // could no longer be saved.
    Editor.prototype.mayDeleteVersion = function (v) {
        return !!v['delete'] && (v.id !== this.versionBase);
    };

    Editor.prototype.versionRow = function (v, mayRestore) {
        var self = this, name = M.versionText(t('versionN'), v.no);
        var previewing = this.versionPreview && (this.versionPreview.id === v.id);
        var actions = el('div', { class: 'pgie-vact' });

        actions.appendChild(el('button', { type: 'button', class: 'pgie-btn sm' + (previewing ? ' on' : ''), 'aria-pressed': previewing ? 'true' : 'false', text: t('versionPreview'), onclick: function () {
            if (previewing) {
                self.endVersionPreview();
                self.renderPanel();
            } else {
                self.previewVersion(v);
            }
        } }));

        if (mayRestore && !v.current) {
            var ask = (this.versionAsk === v.id);

            actions.appendChild(el('button', { type: 'button', class: 'pgie-btn sm' + (ask ? ' pgie-danger' : ''), text: ask ? t('versionRestoreAsk') : t('versionRestore'), onclick: function () {
                if (self.dirty && !ask) {
                    self.versionAsk = v.id;
                    self.renderPanel();
                    return;
                }

                self.restoreVersion(v);
            } }));
        }

        if (this.mayDeleteVersion(v)) {
            actions.appendChild(button('pgie-ibtn sm', t('versionDelete') + ': ' + name, 'trash', function () { self.deleteVersion(v); }));
        }

        return el('li', { class: 'pgie-vrow' + (v.current ? ' pgie-vcur' : '') }, [
            el('div', { class: 'pgie-vhead' }, [
                el('strong', { text: name }),
                v.current ? el('span', { class: 'pgie-vbadge', text: t('versionLatest') }) : null
            ]),
            el('div', { class: 'pgie-vmeta', text: M.versionLine(v, t('versionYou')) }),
            el('div', { class: 'pgie-vkind', text: t(M.versionKindKey(v.kind)) + ' · ' + v.width + ' × ' + v.height + ' px · ' + v.size }),
            actions
        ]);
    };

    // The version's picture over the stage until another one, Back or
    // closing the drawer; the document underneath is left as it is.
    Editor.prototype.previewVersion = function (v) {
        var self = this;

        this.endVersionPreview();
        this.versionPreview = { id: v.id };
        this.renderPanel();

        fetchPicture(this.opts.fileId, v.id).then(function (url) {
            self.versionUrls.push(url);

            if (!self.versionPreview || (self.versionPreview.id !== v.id)) {
                return;
            }

            var back = el('button', { type: 'button', class: 'pgie-btn sm', text: t('versionEndPreview'), onclick: function () {
                self.endVersionPreview();
                self.renderPanel();
            } });

            self.versionPreview.node = el('div', { class: 'pgie-vpreview' }, [
                el('img', { src: url, alt: M.versionText(t('versionPreviewing'), v.no) }),
                el('div', { class: 'pgie-vpbar', role: 'status' }, [el('span', { text: M.versionText(t('versionPreviewing'), v.no) }), back])
            ]);
            self.stage.appendChild(self.versionPreview.node);
        }, function () {
            self.versionPreview = null;
            self.renderPanel();
            self.showMessage(t('versionsError'), true);
        });
    };

    Editor.prototype.endVersionPreview = function () {
        if (this.versionPreview && this.versionPreview.node && this.versionPreview.node.parentNode) {
            this.versionPreview.node.parentNode.removeChild(this.versionPreview.node);
        }

        this.versionPreview = null;
    };

    // The server writes the version back to the file; the editor then opens
    // it afresh: its document on its version, a new history.
    Editor.prototype.restoreVersion = function (v) {
        var self = this;

        if (this.saving) {
            return;
        }

        this.versionAsk = 0;
        this.endVersionPreview();
        this.setSaving(true);
        this.request({ action: 'restore', file_id: this.opts.fileId, version_id: v.id }).then(function (r) {
            if (!r || (r.status !== 'success')) {
                self.setSaving(false);
                self.showMessage((r && r.message) || t('saveError'), true);
                return;
            }

            // The restore is the file now: Close hands it over, not an
            // earlier save.
            self.restoredFile = r.file;
            self.savedResult = null;

            // The restore answer names no canvas (a canvas's document has no
            // base row), so the file is read as opening reads it: a canvas
            // comes back with its layers, not as a flat picture whose next
            // Save would write a photo over the canvas file. When that read
            // fails the restore answer itself is opened.
            var done = function (o) {
                self.setSaving(false);
                self.reopen(o);
                self.showMessage(M.versionText(t('versionRestoredMsg'), r.no));
                self.loadVersions();
            };

            self.request({ action: 'open', file_id: self.opts.fileId }).then(function (o) {
                done((o && (o.status === 'success') && o.file)
                    ? { url: o.file.url, versions: o.versions, doc: o.doc, base: o.base, version: o.version, canvas: o.canvas, template: o.template }
                    : r);
            }, function () {
                done(r);
            });
        }, function () {
            self.setSaving(false);
            self.showMessage(t('saveError'), true);
        });
    };

    // A fresh start on what the server answered (restore): the picture, the
    // document, the history and the selection.
    Editor.prototype.reopen = function (r) {
        if (this.img && this.img.parentNode) {
            this.img.parentNode.removeChild(this.img);
        }

        this.img = null;
        this.ready = false;
        this.sel = [];
        this.doc = M.newDocument(this.opts);
        this.history = new M.History(100);
        this.opening = null;
        this.dirty = false;
        this.layersDirty = true;
        this.render();

        if (r.version !== undefined) {
            this.fileVersion = Number(r.version) || 0;
        }

        this.openFile({ file: { url: r.url }, versions: r.versions, doc: r.doc, base: r.base, canvas: r.canvas, template: r.template });
    };

    // A canvas's Save refused because a newer version came in since it was
    // opened (an agent's edit, a colleague's save): the work stays on the
    // canvas, and the person chooses. newest: { no, by, mine, when }.
    Editor.prototype.saveConflict = function (newest) {
        var self = this;

        if (this.confirmBox) {
            this.closeConfirm();
        }

        this.toggleVersions(false);

        // The newer version is one more in the list: the count follows.
        if (this.hasVersions()) {
            this.loadVersions();
        }

        var line = newest.mine ? t('conflictMine') : (newest.by ? t('conflictBy').replace('{name}', newest.by) : t('conflictWhen'));
        var save = el('button', { type: 'button', class: 'pgie-btn pgie-primary', text: t('conflictSave'), onclick: function () {
            // Saved over the newer one, which stays among the versions.
            self.closeConfirm();
            self.fileVersion = Number(newest.no) || 0;
            self.save('replace');
        } });
        var open = el('button', { type: 'button', class: 'pgie-btn', text: t('conflictOpen'), onclick: function () { self.openNewer(); } });
        var cancel = el('button', { type: 'button', class: 'pgie-btn', text: t('cancel'), onclick: function () { self.closeConfirm(); } });

        this.confirmBox = el('div', { class: 'pgie-confirm', role: 'alertdialog', 'aria-modal': 'true', 'aria-labelledby': 'pgie-confirm-title', 'aria-describedby': 'pgie-confirm-text' }, [
            el('div', { class: 'pgie-confirm-box pgie-conflict-box' }, [
                el('h2', { id: 'pgie-confirm-title', text: t('conflictTitle') }),
                el('p', { id: 'pgie-confirm-text', text: line.replace('{when}', newest.when || '') }),
                el('p', { text: t('conflictKeep') }),
                el('div', { class: 'pgie-confirm-actions' }, [save, open, cancel])
            ])
        ]);
        this.confirmReturn = document.activeElement;
        this.root.appendChild(this.confirmBox);
        save.focus();
    };

    // "Open the newer one": with unsaved changes it asks once more, then
    // the file's newest version opens afresh, a new history.
    Editor.prototype.openNewer = function (sure) {
        var self = this;

        this.closeConfirm();

        if (this.dirty && !sure) {
            var go = el('button', { type: 'button', class: 'pgie-btn pgie-danger', text: t('conflictDiscard'), onclick: function () { self.openNewer(true); } });
            var keep = el('button', { type: 'button', class: 'pgie-btn', text: t('cancel'), onclick: function () { self.closeConfirm(); } });

            this.confirmBox = el('div', { class: 'pgie-confirm', role: 'alertdialog', 'aria-modal': 'true', 'aria-labelledby': 'pgie-confirm-title' }, [
                el('div', { class: 'pgie-confirm-box' }, [
                    el('h2', { id: 'pgie-confirm-title', text: t('conflictOpenAsk') }),
                    el('div', { class: 'pgie-confirm-actions' }, [keep, go])
                ])
            ]);
            this.confirmReturn = document.activeElement;
            this.root.appendChild(this.confirmBox);
            keep.focus();
            return;
        }

        this.setSaving(true);
        this.request({ action: 'open', file_id: this.opts.fileId }).then(function (r) {
            self.setSaving(false);

            if (!r || (r.status !== 'success') || !r.file) {
                self.showMessage((r && r.message) || t('loadError'), true);
                return;
            }

            self.savedResult = null;
            self.reopen({ url: r.file.url, versions: r.versions, doc: r.doc, base: r.base, version: r.version, canvas: r.canvas, template: r.template });
            self.loadVersions();
        }, function () {
            self.setSaving(false);
            self.showMessage(t('loadError'), true);
        });
    };

    Editor.prototype.deleteVersion = function (v) {
        var self = this;

        if (this.versionPreview && (this.versionPreview.id === v.id)) {
            this.endVersionPreview();
        }

        this.request({ action: 'delete_version', file_id: this.opts.fileId, version_id: v.id }).then(function (r) {
            if (!r || (r.status !== 'success')) {
                self.showMessage((r && r.message) || t('versionsError'), true);
                return;
            }

            self.loadVersions();
        }, function () {
            self.showMessage(t('versionsError'), true);
        });
    };

    // A restore wrote the file: closing without a save still tells the
    // caller, so its list shows the restored picture. The document it gets
    // is the restored one (the opening reopen() set up once the picture
    // loaded), not the edits that were just discarded.
    var finish = Editor.prototype.finish;

    Editor.prototype.finish = function (result) {
        this.versionUrls.forEach(function (url) { URL.revokeObjectURL(url); });
        this.versionUrls = [];

        if (!result && this.restoredFile && !this.finished) {
            result = { file: this.restoredFile, doc: M.clone(this.opening || this.doc), fileId: this.restoredFile.id };

            if (typeof this.opts.onSave === 'function') {
                this.opts.onSave(result);
            }
        }

        finish.call(this, result);
    };
}(window.PgImageEditor.parts));
