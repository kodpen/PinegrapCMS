/**
 * Pinegrap - Enterprise Website Platform
 *
 * Image editor: a locked layer in the side panel, a part of
 * window.PgImageEditor bundled after every part that draws in the panel.
 *
 * The lock guards a layer's look as it guards its place. This part goes
 * round the finished panels, so none of their controls asks for the lock
 * itself: with only locked layers selected their controls are off, for the
 * pointer, the keys and a screen reader; with some locked among them the
 * controls take the unlocked ones (lockPick() of the layers part). One line
 * at the panel's top says so, with Unlock beside it. What belongs to the
 * canvas or to the next layer (Add text, the tiles, the whole animation)
 * stays on. docs/memory/ui/image-editor-locked-panel.md
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Erdal Güral. All rights reserved.
 * @license     Proprietary, see license-editors.txt
 */

(function (X) {
    'use strict';

    var Editor = X.Editor, M = X.M, t = X.t, el = X.el, P = Editor.prototype;

    function isLocked(l) {
        return !!l.locked;
    }

    function kids(node) {
        return Array.prototype.slice.call(node.children);
    }

    // Every control in nodes off. A field or a button is disabled; another
    // stop of the Tab key (a ruler) says so and leaves the Tab order; the
    // class keeps the pointer from what is dragged without being either (a
    // number field's letter).
    function turnOff(nodes) {
        nodes.forEach(function (node) {
            node.classList.add('pgie-lockoff');
            [node].concat(Array.prototype.slice.call(node.querySelectorAll('button, input, select, textarea, a[href], [tabindex]'))).forEach(function (n) {
                if ('disabled' in n) {
                    n.disabled = true;
                } else if (n.hasAttribute('href') || n.hasAttribute('tabindex')) {
                    n.setAttribute('aria-disabled', 'true');
                    n.setAttribute('tabindex', '-1');
                }
            });
        });
    }

    // draw() run on body, and what it added turned off when off.
    function drawn(body, off, draw) {
        var was = kids(body), out = draw();

        if (off) {
            turnOff(kids(body).filter(function (n) { return was.indexOf(n) < 0; }));
        }

        return out;
    }

    // ---- the layers' own controls ----

    // Methods that draw the controls of layers (a list or one layer) into
    // body; none given draws those of the next new layer, never locked.
    ['textControls', 'drawStyle', 'redactStyle', 'stickerPanel', 'stickerActs', 'glyphPanel', 'elementPanel', 'tablerPanel', 'layersShadow', 'clipPanel', 'clipFxPanel', 'motionFields'].forEach(function (name) {
        var own = P[name];

        P[name] = function (body, layers) {
            var self = this, args = Array.prototype.slice.call(arguments), list = [].concat(layers || []), take = this.lockPick(list);

            if (take.length < list.length) {
                args[1] = take;
            }

            return drawn(body, take.some(isLocked), function () { return own.apply(self, args); });
        };
    });

    // The ones that answer a node.
    ['pickedActs', 'motionKinds'].forEach(function (name) {
        var own = P[name];

        P[name] = function (layers) {
            var out = own.apply(this, arguments);

            if (this.lockPick([].concat(layers)).some(isLocked)) {
                turnOff([out]);
            }

            return out;
        };
    });

    // ---- the tools' panels ----

    // Select's panel is all the selection's.
    var selectPanel = Editor.panels.select;

    Editor.panels.select = function (body) {
        var self = this, picked = this.selected();

        drawn(body, picked.length && this.lockPick(picked).some(isLocked), function () { selectPanel.call(self, body); });
    };

    // Vector's is a picked path's, unless one is being drawn.
    var vectorPanel = Editor.panels.vector;

    Editor.panels.vector = function (body) {
        var self = this, picked = this.selected(), path = (picked.length === 1) && (picked[0].type === 'path') && !this.vdraft;

        drawn(body, path && this.lockPick(picked).some(isLocked), function () { vectorPanel.call(self, body); });
    };

    // Adjust and Crop on a canvas, Warp and Puppet take no locked layer: one
    // they would take unlocked shows the line alone, not the words that ask
    // for a layer to be selected.
    var picture = function (l) { return (l.type === 'image') || ((l.type === 'frame') && !!l.src); };
    var takes = { adjust: picture, crop: picture, warp: M.warpable, puppet: M.warpable };

    Object.keys(takes).forEach(function (tool) {
        var own = Editor.panels[tool];

        Editor.panels[tool] = function (body) {
            var picked = this.selected(), onPhoto = (takes[tool] === picture) && !!this.doc.source;

            if (onPhoto || (picked.length !== 1) || !picked[0].locked || !takes[tool](picked[0])) {
                return own.apply(this, arguments);
            }

            // A crop under way ends with the lock.
            if ((tool === 'crop') && this.layerCropSync) {
                this.layerCropSync();
            }

            this.lockPick(picked);
            body.classList.add('pgie-parts');
        };
    });

    // ---- Animate ----

    // The selected layers a move is set on, removed from and shown for: the
    // unlocked ones, or the locked ones with their controls off.
    var motionLayers = P.motionLayers;

    P.motionLayers = function () {
        var list = motionLayers.call(this), free = list.filter(function (l) { return !l.locked; });

        return free.length ? free : list;
    };

    var motionPanel = Editor.panels.motion;

    Editor.panels.motion = function (body) {
        this.lockPick(motionLayers.call(this));
        motionPanel.call(this, body);
    };

    var motionHeader = Editor.headers.motion;

    Editor.headers.motion = function () {
        var out = motionHeader.call(this), list = this.motionLayers();

        if (out && list.length && list.every(isLocked)) {
            turnOff([out]);
        }

        return out;
    };

    // A tab whose controls are one layer's or a picked group's (Path): the
    // whole selection's, so off with a locked one in it. Several layers
    // that are no group get its note, as before.
    Editor.motionPanes.forEach(function (pane) {
        ['top', 'panel'].forEach(function (key) {
            var own = pane[key];

            if (!own) {
                return;
            }

            pane[key] = function (body) {
                var self = this, list = motionLayers.call(this);

                drawn(body, list.some(isLocked), function () { own.call(self, body, list); });
            };
        });
    });

    // ---- the line ----

    // "This layer is locked." (or how many of the selected ones are) and
    // Unlock, one undo step as the layers list's lock.
    P.lockNote = function () {
        var self = this, picked = this.selected(), n = picked.filter(isLocked).length;
        var text = (n < picked.length) ? t('lockedSome').replace('{n}', String(n)).replace('{m}', String(picked.length)) : t((n > 1) ? 'lockedAll' : 'lockedOne');

        return el('div', { class: 'pgie-part pgie-locknote', role: 'status' }, [
            X.icon('lock'),
            el('p', { class: 'pgie-note', text: text }),
            X.button('pgie-btn pgie-soft pgie-sm', t('unlock'), 'unlock', function () { self.lockSelected(false); }, true)
        ]);
    };

    // The line stands first in a panel that asked for a locked layer
    // (lockPick()) while it was drawn.
    var renderPanel = P.renderPanel;

    P.renderPanel = function () {
        var body;

        this.lockShown = false;
        renderPanel.apply(this, arguments);
        body = (this.lockShown && this.panel) ? this.panel.querySelector('.pgie-pb') : null;

        if (body) {
            body.insertBefore(this.lockNote(), body.firstChild);
        }
    };

    // ---- the eyedropper ----

    // Its pick was made for the layers as they were locked then: a lock set
    // or taken meanwhile leaves it.
    var eyedropOwn = P.eyedropOwn;

    function locks(self) {
        return self.doc.layers.filter(isLocked).map(function (l) { return l.id; }).join(' ');
    }

    P.eyedropOwn = function () {
        this.lockDrop = locks(this);
        eyedropOwn.apply(this, arguments);
    };

    Editor.views.push(function () {
        if (this.eyedrop && (locks(this) !== this.lockDrop)) {
            this.eyedropStop();
        }
    });

    Editor.inits.push(function () {
        // lockShown: the panel drawn last asked for a locked layer;
        // lockDrop: the locked layers the eyedropper was opened with.
        this.lockShown = false;
        this.lockDrop = '';
    });
}(window.PgImageEditor.parts));
